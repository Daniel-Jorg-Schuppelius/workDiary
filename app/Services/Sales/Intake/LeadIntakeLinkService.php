<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : LeadIntakeLinkService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Sales\Intake;

use App\Enums\Notification\NotificationEvent;
use App\Mail\CommunicationNoteReplyMail;
use App\Models\Attachments\Attachment;
use App\Models\Platform\{Organization, User};
use App\Models\Sales\{Lead, LeadIntake, LeadIntakeLink};
use App\Services\Attachments\FileAttacher;
use App\Services\DocumentDesign\IssuerIdentity;
use App\Services\Fields\{FieldExtensionRegistry, FieldSchema, FieldValidator, FieldValues};
use App\Services\Licensing\ModuleStatusResolver;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Sales\WebInquiry\WebInquiryIntake;
use App\Support\{CarbonFmt, DocumentLocale, Tz};
use CommonToolkit\Helper\Data\{CryptoHelper, EmailHelper, WebLinkHelper};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\{Carbon, Str};
use Illuminate\Support\Facades\{DB, Mail, URL, Validator};
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Befristeter Link zum Aufnahmebogen (Feature 219, MVP-2075): Die Kanzlei
 * legt ihn an der Akte an (je Akte ist höchstens einer offen), der
 * Interessent füllt darüber die freigegebenen Felder der aktiven Prüfpakete
 * aus ({@see ExternalIntakeForm}) und lädt Unterlagen hoch. Widerrufen,
 * abgelaufen, abgeschlossen oder die Akte entschieden: Der Link zeigt nichts
 * mehr. Der Abschluss meldet sich bei der zuständigen Person — ohne Inhalt.
 * Prüfung und Entscheidung bleiben intern.
 */
final class LeadIntakeLinkService {
    public const int DEFAULT_DAYS = 14;

    public const int MAX_DAYS = 60;

    public const int TOKEN_LENGTH = 48;

    public const int UPLOAD_MAX_KB = 10240;

    /** @var list<string> */
    public const array UPLOAD_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public const int MAX_FILES_PER_DOCUMENT = 5;

    public const int MAX_FILES = 20;

    public function __construct(
        private readonly ExternalIntakeForm $form,
        private readonly FileAttacher $files,
        private readonly FieldValidator $validator,
        private readonly FieldExtensionRegistry $extensions,
        private readonly NotificationDispatcher $notifications,
        private readonly ModuleStatusResolver $modules,
    ) {}

    /**
     * Link anlegen; ein offener Link derselben Akte wird dabei widerrufen.
     *
     * @return array{link: LeadIntakeLink, url: string}
     */
    public function create(LeadIntake $intake, User $actor, int $days = self::DEFAULT_DAYS): array {
        if (! $intake->acceptsFieldAutosave()) {
            throw new RuntimeException((string) __('lead_intake.error.closed'));
        }
        if ($this->form->keys($intake) === []) {
            throw new RuntimeException((string) __('web_inquiry.link.error.nothing_external'));
        }
        $days = max(1, min(self::MAX_DAYS, $days));
        $token = Str::random(self::TOKEN_LENGTH);

        $link = DB::transaction(function () use ($intake, $actor, $days, $token): LeadIntakeLink {
            foreach ($this->openLinks($intake) as $open) {
                $this->revokeLocked($open, $actor);
            }
            $link = LeadIntakeLink::query()->create([
                'organization_id' => $intake->organization_id,
                'lead_intake_id' => $intake->id,
                'token_hash' => CryptoHelper::hash($token),
                'expires_at' => Carbon::now()->addDays($days),
                'created_by' => $actor->id,
            ]);
            $intake->audit('lead_intake.link_created', ['link' => $link->id, 'expires_at' => $link->expires_at->toIso8601String()]);

            return $link;
        });

        return ['link' => $link, 'url' => $this->url($link, $token)];
    }

    /** Einstieg: signiert und nur bis zum Ablauf des Links gültig. */
    public function url(LeadIntakeLink $link, string $token): string {
        return URL::temporarySignedRoute('lead-intake-form.show', $link->expires_at, ['token' => $token]);
    }

    public function revoke(LeadIntakeLink $link, User $actor): void {
        DB::transaction(function () use ($link, $actor): void {
            $locked = LeadIntakeLink::query()->withoutGlobalScopes()->whereKey($link->id)->lockForUpdate()->firstOrFail();
            $this->revokeLocked($locked, $actor);
        });
    }

    /**
     * Offener Link zum Klartext-Token; sonst null (unbekannt, widerrufen,
     * abgelaufen, abgeschlossen, Akte zu, Lead umgewandelt oder verworfen,
     * Vertrieb abgeschaltet — abgeschaltet heißt auch von außen).
     */
    public function resolve(string $token): ?LeadIntakeLink {
        if (strlen($token) !== self::TOKEN_LENGTH || ! ctype_alnum($token)) {
            return null;
        }
        $link = LeadIntakeLink::findByAccessToken($token);
        if ($link === null || ! $link->isUsable()) {
            return null;
        }
        $intake = $this->intakeOf($link);
        if ($intake === null || ! $intake->acceptsFieldAutosave()) {
            return null;
        }
        $organization = Organization::query()->withoutGlobalScopes()->find($link->organization_id);
        if (! $organization instanceof Organization || ! $this->modules->isActiveFor($organization, WebInquiryIntake::MODULE)) {
            return null;
        }

        return $this->leadAccepts($intake) ? $link : null;
    }

    /** Offene Links aller Akten des Leads widerrufen (Lead umgewandelt oder verworfen). */
    public function closeForLead(Lead $lead, ?User $actor = null): int {
        return DB::transaction(function () use ($lead, $actor): int {
            $links = LeadIntakeLink::query()->withoutGlobalScopes()
                ->where('organization_id', $lead->organization_id)
                ->whereIn('lead_intake_id', LeadIntake::query()->withoutGlobalScopes()->where('lead_id', $lead->id)->select('id'))
                ->whereNull('revoked_at')
                ->whereNull('completed_at')
                ->lockForUpdate()
                ->get();
            foreach ($links as $link) {
                $this->revokeLocked($link, $actor);
            }

            return $links->count();
        });
    }

    public function intakeOf(LeadIntakeLink $link): ?LeadIntake {
        return LeadIntake::query()->withoutGlobalScopes()->where('organization_id', $link->organization_id)->find($link->lead_intake_id);
    }

    /** @return list<LeadIntakeLink> Links der Akte, neueste zuerst */
    public function linksOf(LeadIntake $intake): array {
        return array_values(LeadIntakeLink::query()->withoutGlobalScopes()
            ->where('organization_id', $intake->organization_id)
            ->where('lead_intake_id', $intake->id)
            ->orderByDesc('id')
            ->get()
            ->all());
    }

    /**
     * Ganzen Bogen speichern (ohne JavaScript): nur freigegebene Felder, ohne
     * Pflicht. Enge Angaben zeigt die Seite nicht an — leer gesendet
     * überschreiben sie deshalb nichts.
     *
     * @param  array<array-key, mixed>  $input
     *
     * @throws ValidationException
     */
    public function save(LeadIntakeLink $link, array $input): void {
        DB::transaction(function () use ($link, $input): void {
            [$locked, $intake] = $this->lockOpen($link);
            $schema = $this->editable($intake);
            Validator::make(['values' => $input], $this->validator->rules($schema, 'values'), [], $schema->attributeNames('values'))->validate();
            $candidate = FieldValues::normalize($schema, $input, $this->extensions);
            $normalized = $candidate->toArray();
            $sensitive = $intake->sensitiveMap();
            foreach ($schema as $field) {
                if (isset($sensitive[$field->key]) && $candidate->isEmpty($field)) {
                    unset($normalized[$field->key]);
                }
            }
            $intake->fillValues($intake->fieldDocumentValues()->with($normalized));
            $intake->forceFill(['version' => $intake->version + 1])->saveQuietly();
            $locked->forceFill(['last_used_at' => Carbon::now()])->saveQuietly();
        });
    }

    /** Unterlage hochladen (nur freigegebene, PDF oder Bild, begrenzte Größe und Anzahl). */
    public function upload(LeadIntakeLink $link, string $fieldKey, UploadedFile $file): Attachment {
        Validator::make(['file' => $file], [
            'file' => ['required', 'file', 'mimes:' . implode(',', self::UPLOAD_EXTENSIONS), 'max:' . min(self::UPLOAD_MAX_KB, FileAttacher::maxKb())],
        ], [], ['file' => (string) __('web_inquiry.link.page.file')])->validate();
        $problem = FileAttacher::rejection($file);
        if ($problem !== null) {
            throw ValidationException::withMessages(['file' => $problem]);
        }

        return DB::transaction(function () use ($link, $fieldKey, $file): Attachment {
            [$locked, $intake] = $this->lockOpen($link);
            $allowed = array_map(static fn ($field): string => $field->key, $this->form->documents($intake));
            if (! in_array($fieldKey, $allowed, true)) {
                throw ValidationException::withMessages(['document' => (string) __('lead_intake.error.unknown_document')]);
            }
            $stored = $intake->attachments()->where('meta_type', 'like', IntakeKeys::ATTACHMENT_META . '%')->pluck('meta_type')->all();
            $ofDocument = count(array_filter($stored, static fn (mixed $meta): bool => $meta === IntakeKeys::ATTACHMENT_META . $fieldKey));
            if ($ofDocument >= self::MAX_FILES_PER_DOCUMENT || count($stored) >= self::MAX_FILES) {
                throw ValidationException::withMessages(['file' => (string) __('web_inquiry.link.error.too_many_files')]);
            }
            $attachment = $this->files->store($intake, $file, null, [
                'organization_id' => $intake->organization_id,
                'meta_type' => IntakeKeys::ATTACHMENT_META . $fieldKey,
            ]);
            $intake->fillValues($intake->fieldDocumentValues()->with([$fieldKey => true]));
            $intake->forceFill(['version' => $intake->version + 1])->saveQuietly();
            $intake->attachmentAdded($attachment, null);
            $locked->forceFill(['last_used_at' => Carbon::now()])->saveQuietly();

            return $attachment;
        });
    }

    /**
     * Abschließen: Pflichtfelder der freigegebenen, sichtbaren Felder müssen
     * beantwortet sein. Danach ist der Link verbraucht.
     *
     * @throws ValidationException
     */
    public function complete(LeadIntakeLink $link): void {
        $intake = DB::transaction(function () use ($link): LeadIntake {
            [$locked, $intake] = $this->lockOpen($link);
            $values = $intake->fieldDocumentValues();
            $missing = [];
            foreach ($this->editable($intake, required: true)->visibleFor($values->toArray()) as $field) {
                if ($field->required && $field->type->hasValue() && ! $values->isAnswered($field)) {
                    $missing['values.' . $field->key] = (string) __('validation.required', ['attribute' => $field->label]);
                }
            }
            if ($missing !== []) {
                throw ValidationException::withMessages($missing);
            }
            $locked->forceFill(['completed_at' => Carbon::now(), 'last_used_at' => Carbon::now()])->saveQuietly();
            $intake->audit('lead_intake.link_completed', ['link' => $locked->id]);

            return $intake;
        });
        $this->notifyCompleted($link, $intake);
    }

    /** Link an die E-Mail des Leads senden — die Mail nennt nur Unternehmen, Link und Ablauf. */
    public function mail(LeadIntakeLink $link, string $url): bool {
        $intake = $this->intakeOf($link);
        $lead = $intake !== null ? Lead::query()->withoutGlobalScopes()->where('organization_id', $link->organization_id)->find($intake->lead_id) : null;
        $to = trim((string) $lead?->email);
        if (! EmailHelper::isEmail($to)) {
            return false;
        }
        $organization = Organization::query()->withoutGlobalScopes()->find($link->organization_id);
        [$subject, $body] = DocumentLocale::run(DocumentLocale::for(null, $organization), static function () use ($organization, $link, $url): array {
            $company = IssuerIdentity::for($organization)['name'];

            return [
                (string) __('web_inquiry.link.mail.subject', ['company' => $company]),
                (string) __('web_inquiry.link.mail.body', ['company' => $company, 'url' => $url, 'until' => CarbonFmt::fdate(Tz::day($link->expires_at, $organization))]),
            ];
        });
        $messageId = Str::uuid()->toString() . '@' . (WebLinkHelper::getHost((string) config('app.url')) ?? 'workdiary.local');
        Mail::to($to)->send(new CommunicationNoteReplyMail($subject, $body, $messageId, null));

        return true;
    }

    /** Freigegebene Felder ohne Unterlagen; ohne Pflicht zum Zwischenspeichern. */
    private function editable(LeadIntake $intake, bool $required = false): FieldSchema {
        $schema = $this->form->schema($intake);

        return $required ? $schema : new FieldSchema(array_map(static fn ($field) => $field->optional(), $schema->all()));
    }

    /**
     * Link und Akte gesperrt neu lesen (Sperrfolge Link → Akte) und prüfen.
     *
     * @return array{0: LeadIntakeLink, 1: LeadIntake}
     */
    private function lockOpen(LeadIntakeLink $link): array {
        $locked = LeadIntakeLink::query()->withoutGlobalScopes()->whereKey($link->id)->lockForUpdate()->first();
        $intake = $locked !== null
            ? LeadIntake::query()->withoutGlobalScopes()->where('organization_id', $locked->organization_id)->whereKey($locked->lead_intake_id)->lockForUpdate()->first()
            : null;
        if ($locked === null || $intake === null || ! $locked->isUsable() || ! $intake->acceptsFieldAutosave() || ! $this->leadAccepts($intake)) {
            throw new RuntimeException((string) __('web_inquiry.link.page.closed'));
        }

        return [$locked, $intake];
    }

    /** @return list<LeadIntakeLink> */
    private function openLinks(LeadIntake $intake): array {
        return array_values(LeadIntakeLink::query()->withoutGlobalScopes()
            ->where('organization_id', $intake->organization_id)
            ->where('lead_intake_id', $intake->id)
            ->whereNull('revoked_at')
            ->whereNull('completed_at')
            ->lockForUpdate()
            ->get()
            ->all());
    }

    /** Nur ein laufender Lead nimmt Angaben über den Link an. */
    private function leadAccepts(LeadIntake $intake): bool {
        $lead = Lead::query()->withoutGlobalScopes()->where('organization_id', $intake->organization_id)->find($intake->lead_id);

        return $lead instanceof Lead && $lead->anonymized_at === null && ! $lead->status->isFinal();
    }

    private function revokeLocked(LeadIntakeLink $link, ?User $actor): void {
        if ($link->revoked_at !== null) {
            return;
        }
        $link->forceFill(['revoked_at' => Carbon::now(), 'revoked_by' => $actor?->id])->saveQuietly();
        $this->intakeOf($link)?->audit('lead_intake.link_revoked', ['link' => $link->id]);
    }

    private function notifyCompleted(LeadIntakeLink $link, LeadIntake $intake): void {
        $lead = Lead::query()->withoutGlobalScopes()->where('organization_id', $intake->organization_id)->find($intake->lead_id);
        $recipientId = $lead->responsible_user_id ?? $intake->created_by ?? $link->created_by;
        $recipient = $recipientId !== null
            ? User::query()->withoutGlobalScopes()->where('organization_id', $intake->organization_id)->find($recipientId)
            : null;
        if (! $recipient instanceof User || ! $lead instanceof Lead) {
            return;
        }
        $this->notifications->notify(NotificationEvent::LeadIntakeFormCompleted, $intake, $recipient, [
            'title' => (string) __('web_inquiry.notification.completed_title'),
            'title_key' => 'web_inquiry.notification.completed_title',
            'message' => (string) __('web_inquiry.notification.completed_message'),
            'message_key' => 'web_inquiry.notification.completed_message',
            'url' => route('leads.intakes.show', [$lead, $intake]),
            'required_ability' => 'customer.view',
        ]);
    }
}
