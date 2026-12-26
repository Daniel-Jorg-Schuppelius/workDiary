<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquiryIntake.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\WebInquiry;

use App\Enums\Fields\FieldType;
use App\Enums\Notification\NotificationEvent;
use App\Enums\Sales\{LeadSource, LeadStatus};
use App\Models\Platform\{Organization, Team, User};
use App\Models\Sales\{Lead, WebInquiryForm};
use App\Models\Scopes\OrganizationScope;
use App\Services\Fields\{FieldDefinition, FieldDocument, FieldExtensionRegistry, FieldSchema, FieldValidator, FieldValues};
use App\Services\Licensing\ModuleStatusResolver;
use App\Services\Notification\NotificationDispatcher;
use App\Support\OrganizationContext;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Eingang einer Website-Anfrage (Feature 219, MVP-2074): aus der Einsendung
 * wird ein Lead mit Herkunft „Web“, Zielteam und eingefrorener Anfrage (feste
 * Angaben, eigene Felder und der Datenschutzhinweis als Schema, die Werte
 * dazu). Das Zielteam erfährt davon ohne Namen und ohne Inhalt; der Absender
 * bekommt eine Eingangsbestätigung aus dem Textbaustein.
 */
final class WebInquiryIntake {
    public const string MODULE = 'module.vertrieb';

    public const string KEY_PATTERN = '/^[a-z0-9]{32}$/';

    public const int MESSAGE_MAX = 5000;

    public function __construct(
        private readonly FieldValidator $validator,
        private readonly FieldExtensionRegistry $extensions,
        private readonly WebInquiryMailer $mailer,
        private readonly NotificationDispatcher $notifications,
        private readonly ModuleStatusResolver $modules,
    ) {}

    /** Aktives Formular zum öffentlichen Schlüssel — nur mit Datenschutzhinweis und freigeschaltetem Vertrieb. */
    public function resolve(string $key): ?WebInquiryForm {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }
        // TENANT-BYPASS: öffentliches Formular, Auflösung ausschließlich über den nicht erratbaren Schlüssel.
        $form = WebInquiryForm::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('public_key', $key)
            ->where('is_active', true)
            ->first();
        if ($form === null || StringHelper::trimToNull($form->privacy_notice) === null) {
            return null;
        }
        $organization = Organization::query()->withoutGlobalScopes()->find($form->organization_id);

        return $organization instanceof Organization && $this->modules->isActiveFor($organization, self::MODULE) ? $form : null;
    }

    /** Feste Angaben jeder Anfrage; die eigenen Felder stehen unter `values`. */
    public function coreSchema(WebInquiryForm $form): FieldSchema {
        return new FieldSchema([
            new FieldDefinition('first_name', FieldType::Text, (string) __('web_inquiry.field.first_name'), required: true, max: 128),
            new FieldDefinition('last_name', FieldType::Text, (string) __('web_inquiry.field.last_name'), required: true, max: 128),
            new FieldDefinition('company', FieldType::Text, (string) __('web_inquiry.field.company'), max: 160),
            new FieldDefinition('email', FieldType::Text, (string) __('web_inquiry.field.email'), required: true, max: 190),
            new FieldDefinition('phone', FieldType::Text, (string) __('web_inquiry.field.phone'), max: 64),
            new FieldDefinition('message', FieldType::Textarea, (string) __('web_inquiry.field.message'), max: self::MESSAGE_MAX),
            new FieldDefinition('privacy_consent', FieldType::Boolean, (string) __('web_inquiry.field.privacy_consent'), required: true, help: (string) $form->privacy_notice),
        ]);
    }

    /** @return array<string, list<mixed>> Regeln der Einsendung (feste Angaben oben, eigene Felder unter `values`) */
    public function rules(WebInquiryForm $form): array {
        return [
            'first_name' => ['required', 'string', 'max:128'],
            'last_name' => ['required', 'string', 'max:128'],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:64', 'regex:/^[0-9+()\/.\s-]*$/'],
            'message' => ['nullable', 'string', 'max:' . self::MESSAGE_MAX],
            'privacy_consent' => ['accepted'],
            'values' => ['nullable', 'array'],
            ...$this->validator->rules($form->fields, 'values'),
        ];
    }

    /** @return array<string, string> */
    public function attributeNames(WebInquiryForm $form): array {
        $names = [];
        foreach ($this->coreSchema($form) as $field) {
            $names[$field->key] = $field->label;
        }

        return $names + $form->fields->attributeNames('values');
    }

    /**
     * Lead aus einer geprüften Einsendung anlegen.
     *
     * @param  array<string, mixed>  $data  validierte Eingaben
     */
    public function submit(WebInquiryForm $form, array $data): Lead {
        $organization = Organization::query()->withoutGlobalScopes()->findOrFail($form->organization_id);

        return OrganizationContext::run($organization, function () use ($form, $data): Lead {
            $core = [
                'first_name' => trim((string) $data['first_name']),
                'last_name' => trim((string) $data['last_name']),
                'company' => StringHelper::trimToNull($data['company'] ?? null),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'phone' => StringHelper::trimToNull($data['phone'] ?? null),
                'message' => StringHelper::trimToNull($data['message'] ?? null),
                'privacy_consent' => true,
            ];
            $own = FieldValues::normalize($form->fields, (array) ($data['values'] ?? []), $this->extensions);
            $schema = new FieldSchema([...$this->coreSchema($form)->all(), ...$form->fields->all()]);
            $teamId = $form->team_id !== null && Team::query()->whereKey($form->team_id)->exists() ? $form->team_id : null;

            $lead = DB::transaction(static fn (): Lead => Lead::query()->create([
                'organization_id' => $form->organization_id,
                'company' => $core['company'],
                'contact_first_name' => $core['first_name'],
                'contact_last_name' => $core['last_name'],
                'email' => $core['email'],
                'phone' => $core['phone'],
                'interest' => $core['message'],
                'source' => LeadSource::Web,
                'status' => LeadStatus::New,
                'team_id' => $teamId,
                'web_inquiry_form_id' => $form->id,
                'inquiry' => new FieldDocument($schema, new FieldValues([...$core, ...$own->toArray()])),
                'last_contact_at' => Carbon::now(),
            ]));

            $this->notifyTeam($form, $lead, $teamId);
            $this->mailer->confirm($form, $lead);

            return $lead;
        });
    }

    /** An jedes Mitglied des Zielteams, ohne Team an die Person, die das Formular angelegt hat. */
    private function notifyTeam(WebInquiryForm $form, Lead $lead, ?int $teamId): void {
        $recipients = collect();
        if ($teamId !== null) {
            $team = Team::query()->with('members')->find($teamId);
            if ($team instanceof Team) {
                $recipients = $team->members->collect();
                if ($team->lead instanceof User) {
                    $recipients->push($team->lead);
                }
                $recipients = $recipients->unique('id');
            }
        } elseif ($form->created_by !== null) {
            $recipients = User::query()->whereKey($form->created_by)->get();
        }
        $params = ['form' => $form->name];
        foreach ($recipients as $user) {
            if (! $user instanceof User || (int) $user->organization_id !== (int) $lead->organization_id) {
                continue;
            }
            $this->notifications->notify(NotificationEvent::LeadIntakeWebInquiryReceived, $lead, $user, [
                'title' => (string) __('web_inquiry.notification.received_title'),
                'title_key' => 'web_inquiry.notification.received_title',
                'message' => (string) __('web_inquiry.notification.received_message', $params),
                'message_key' => 'web_inquiry.notification.received_message',
                'message_params' => $params,
                'url' => route('leads.show', $lead),
                'required_ability' => 'customer.view',
            ]);
        }
    }
}
