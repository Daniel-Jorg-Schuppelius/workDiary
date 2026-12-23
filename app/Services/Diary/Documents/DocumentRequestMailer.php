<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentRequestMailer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Diary\Documents;

use App\Enums\Communication\{CommunicationDirection, CommunicationNoteType};
use App\Enums\Diary\{DocumentRequestStatus, Status};
use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Exceptions\OrderFlowException;
use App\Mail\CommunicationNoteReplyMail;
use App\Models\Communication\CommunicationNote;
use App\Models\Contacts\ContactArea;
use App\Models\Customer\Customer;
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Document\DocumentVersion;
use App\Models\Integration\ExternalReference;
use App\Models\Mail\EmailConnection;
use App\Models\Platform\{Organization, User};
use App\Services\Communication\CommunicationNoteService;
use App\Services\Contacts\ContactAreas;
use App\Services\Diary\OrderService;
use App\Services\DocumentDesign\IssuerIdentity;
use App\Services\Invoicing\TextBlocks\{DocumentTexts, TextPlaceholders};
use App\Services\Mail\{MailIntakeService, MailSignature, OrderMailTag};
use App\Services\Stammdaten\ContactPersons;
use App\Support\DocumentLocale;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\{EmailHelper, WebLinkHelper};
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\Mail;

/**
 * „Unterlagen anfordern“ und „Freundlich erinnern“ (Feature 211, MVP-2050/2051):
 * eine Mail an den Ansprechpartner des gewählten Bereichs (sonst den
 * Hauptkontakt, Feature 217) mit der Liste der fehlenden
 * Positionen, je Auftrag eine ausgehende Notiz als Nachweis. Nur auf Klick —
 * nichts davon läuft automatisch.
 */
final class DocumentRequestMailer {
    public const string EVENT_REQUESTED = 'order.documentsRequested';

    public const string EVENT_REMINDED = 'order.documentsReminded';

    public function __construct(
        private readonly OrderDocumentChecklist $checklist,
        private readonly CommunicationNoteService $notes,
        private readonly MailSignature $signatures,
        private readonly DocumentTexts $texts,
        private readonly OrderService $orders,
        private readonly ContactAreas $areas,
    ) {}

    /**
     * Vorbelegung des Dialogs in der Belegsprache des Kunden: Empfänger
     * (Ansprechpartner des Bereichs, sonst Hauptkontakt; Feature 217) mit
     * dessen Anrede, Betreff, Text aus dem Standardbaustein oder der
     * eingebauten Vorlage und die übrigen Bausteine zur Auswahl.
     *
     * @param Collection<int, DiaryEntry> $orders
     *
     * @return array{to: string|null, subject: string, body: string, options: list<array{key: string, name: string, text: string}>}
     */
    public function draft(TextBlockDocument $kind, Customer $customer, Collection $orders, ?string $area = null): array {
        $organization = $customer->organization;
        $locale = DocumentLocale::for($customer, $organization);
        $person = ContactPersons::recipientFor($customer, $area);

        return DocumentLocale::run($locale, function () use ($kind, $customer, $orders, $organization, $locale, $person): array {
            $values = [
                ...TextPlaceholders::customer($customer, $person),
                'company_name' => IssuerIdentity::for($organization)['name'],
                'order_title' => $orders->map(static fn (DiaryEntry $entry): string => self::orderLabel($entry))->implode(', '),
                'document_list' => $this->documentList($orders, $kind),
            ];
            $form = $this->texts->mailFrom((int) $customer->organization_id, $kind, TextBlockSlot::Mail, $locale, $organization?->locale, static fn (): array => $values);
            $fallback = (string) __('order_flow.mail.' . $kind->value . '_body');
            $body = TextPlaceholders::fill($form['default'] !== '' ? $form['default'] : $fallback, $values);

            return [
                'to' => $person['email'] ?? null,
                'subject' => (string) __('order_flow.mail.' . $kind->value . '_subject', ['title' => $values['order_title']]),
                'body' => $body,
                'options' => $form['options'],
            ];
        });
    }

    /**
     * Fehlende Positionen anfordern: erwartete werden angefordert, der Auftrag
     * wartet ab jetzt auf den Kunden. Auf Wunsch geht ein Auftrag in Arbeit
     * zusätzlich auf „Wartet auf Kunde“.
     *
     * @param list<int> $positionIds
     */
    public function request(DiaryEntry $entry, User $actor, array $positionIds, string $to, string $subject, string $body, bool $pause = false): CommunicationNote {
        $positions = OrderDocumentRequest::query()->where('diary_entry_id', $entry->id)->whereIn('id', $positionIds)
            ->whereIn('status', DocumentRequestStatus::openValues())->get();
        if ($positions->isEmpty()) {
            throw OrderFlowException::nothingOpen();
        }
        $subject = OrderMailTag::append($subject, $entry);
        $messageId = $this->send(Organization::query()->findOrFail($entry->organization_id), $actor, $to, $subject, $body);

        $note = $this->checklist->onLocked($entry, function (DiaryEntry $locked) use ($positionIds, $actor, $to, $subject, $body, $messageId): CommunicationNote {
            $now = CarbonImmutable::now();
            $positions = OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->whereIn('id', $positionIds)
                ->whereIn('status', DocumentRequestStatus::openValues())->lockForUpdate()->get();
            foreach ($positions as $position) {
                $position->forceFill([
                    'status' => DocumentRequestStatus::Requested,
                    'requested_at' => $position->requested_at ?? $now,
                    'updated_by' => $actor->id,
                ])->save();
            }
            if ($locked->waiting_since === null) {
                $locked->forceFill(['waiting_since' => $now])->save();
            }
            $note = $this->evidence($locked, $actor, $to, $subject, $body, $messageId);
            $this->journal($locked, self::EVENT_REQUESTED, $actor, $note, $positions);

            return $note;
        });

        if ($pause && $entry->refresh()->status === Status::InProgress) {
            $this->orders->pause($entry, $actor, 'customer', (string) __('order_flow.mail.pause_note'));
        }

        return $note;
    }

    /**
     * Erinnern, einzeln oder gesammelt je Kunde: eine Mail für alle Aufträge,
     * an jedem Auftrag ein Nachweis und der Zähler der angeforderten
     * Positionen.
     *
     * @param Collection<int, DiaryEntry> $orders Aufträge desselben Kunden
     *
     * @return list<CommunicationNote>
     */
    public function remind(Customer $customer, Collection $orders, User $actor, string $to, string $subject, string $body): array {
        if ($orders->isEmpty() || $orders->contains(static fn (DiaryEntry $entry): bool => (int) $entry->customer_id !== (int) $customer->id)) {
            throw OrderFlowException::foreignOrder();
        }
        // Eine Kennung nennt genau einen Auftrag; gesammelte Erinnerungen bleiben ohne.
        if ($orders->count() === 1) {
            $subject = OrderMailTag::append($subject, $orders->first());
        }
        $messageId = $this->send(Organization::query()->findOrFail($customer->organization_id), $actor, $to, $subject, $body);

        $evidence = [];
        foreach ($orders as $entry) {
            $evidence[] = $this->checklist->onLocked($entry, function (DiaryEntry $locked) use ($actor, $to, $subject, $body, $messageId): CommunicationNote {
                $now = CarbonImmutable::now();
                $requested = OrderDocumentRequest::query()->where('diary_entry_id', $locked->id)->where('status', DocumentRequestStatus::Requested->value)->lockForUpdate()->get();
                foreach ($requested as $position) {
                    $position->forceFill(['reminded_at' => $now, 'reminder_count' => $position->reminder_count + 1, 'updated_by' => $actor->id])->save();
                }
                $note = $this->evidence($locked, $actor, $to, $subject, $body, $messageId);
                $this->journal($locked, self::EVENT_REMINDED, $actor, $note, $requested);

                return $note;
            });
        }

        return $evidence;
    }

    // Phase 206: Feature 218 (MVP-2073)
    /**
     * Eine Mail zu einem Auftrag mit Kennung im Betreff und Nachweis am
     * Auftrag, wahlweise mit einer DMS-Fassung als Anhang.
     */
    public function sendForOrder(DiaryEntry $entry, User $actor, string $to, string $subject, string $body, ?DocumentVersion $attachment = null): CommunicationNote {
        $subject = OrderMailTag::append($subject, $entry);
        $messageId = $this->send(Organization::query()->findOrFail($entry->organization_id), $actor, $to, $subject, $body, $attachment);

        return $this->checklist->onLocked($entry, fn (DiaryEntry $locked): CommunicationNote => $this->evidence($locked, $actor, $to, $subject, $body, $messageId));
    }
    // Ende Phase 206: Feature 218

    /**
     * Wahl des Bereichs im Dialog: Hauptkontakt und je aktivem Bereich der
     * Empfänger. Ohne Wahl gilt Buchhaltung, wenn es den Bereich gibt; ein
     * Wechsel lädt den Dialog mit Adresse und Anrede des Bereichs neu.
     *
     * @return array{selected: string, hint: string, choices: list<array{key: string, label: string, to: string, hint: string}>}
     */
    public function areaChoices(Customer $customer, ?string $requested = null): array {
        $active = $this->areas->active((int) $customer->organization_id);
        $preferred = $requested ?? ContactArea::ACCOUNTING;
        $selected = $active->contains('key', $preferred) ? $preferred : '';
        $choices = [];
        $hint = '';
        foreach ([null, ...$active->all()] as $area) {
            $key = $area instanceof ContactArea ? $area->key : null;
            $recipient = ContactPersons::recipientFor($customer, $key);
            $choice = [
                'key' => (string) $key,
                'label' => $area instanceof ContactArea ? $area->label : (string) __('contact_areas.main_contact'),
                'to' => (string) ($recipient['email'] ?? ''),
                'hint' => match (true) {
                    $key === null => (string) __('order_flow.mail.to_hint'),
                    ($recipient['area'] ?? null) === $key => $area->label,
                    default => $area->label . ' · ' . __('contact_areas.cockpit.fallback'),
                },
            ];
            $choices[] = $choice;
            if ($choice['key'] === $selected) {
                $hint = $choice['hint'];
            }
        }

        return ['selected' => $selected, 'hint' => $hint, 'choices' => $choices];
    }

    /**
     * Offene Positionen als Liste; bei mehreren Aufträgen je Auftrag
     * überschrieben. Beim Erinnern zählen die angeforderten, ohne solche alle offenen.
     *
     * @param Collection<int, DiaryEntry> $orders
     */
    public function documentList(Collection $orders, TextBlockDocument $kind = TextBlockDocument::DocumentReminder): string {
        $blocks = [];
        foreach ($orders as $entry) {
            $open = OrderDocumentRequest::query()->where('diary_entry_id', $entry->id)->whereIn('status', DocumentRequestStatus::openValues())->orderBy('sort_order')->orderBy('id')->get();
            $requested = $open->where('status', DocumentRequestStatus::Requested);
            $rows = $kind === TextBlockDocument::DocumentReminder && $requested->isNotEmpty() ? $requested : $open;
            $lines = $rows->map(static fn (OrderDocumentRequest $row): string => '• ' . $row->title . ($row->note !== null && $row->note !== '' ? ' (' . $row->note . ')' : ''))->all();
            if ($lines === []) {
                continue;
            }
            $blocks[] = ($orders->count() > 1 ? self::orderLabel($entry) . ":\n" : '') . implode("\n", $lines);
        }

        return implode("\n\n", $blocks);
    }

    private static function orderLabel(DiaryEntry $entry): string {
        return $entry->title !== null && $entry->title !== '' ? $entry->title : '#' . $entry->id;
    }

    private function send(Organization $organization, User $actor, string $to, string $subject, string $body, ?DocumentVersion $attachment = null): string {
        if (! EmailHelper::isEmail($to)) {
            throw OrderFlowException::noRecipient();
        }
        $messageId = Str::uuid()->toString() . '@' . (WebLinkHelper::getHost((string) config('app.url')) ?? 'workdiary.local');
        $text = $body . "\n\n" . $this->signatures->blockFor($actor, $organization);
        $mail = new CommunicationNoteReplyMail($subject, $text, $messageId, null, $this->replyTo($organization));
        // Phase 206: Feature 218 — Vorlage zur Freigabe trägt genau die vorgelegte Fassung.
        if ($attachment !== null) {
            $mail->attachFromStorageDisk($attachment->disk, $attachment->path, $attachment->original_name);
        }
        Mail::to($to)->send($mail);

        return $messageId;
    }

    /** Ein aktives Eingangspostfach als Reply-To, damit die Antwort im Mail-Eingang landet. */
    private function replyTo(Organization $organization): ?string {
        $address = EmailConnection::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('active', true)
            ->whereNotNull('mailbox_address')
            ->orderBy('id')
            ->value('mailbox_address');

        return is_string($address) && EmailHelper::isEmail($address) ? $address : null;
    }

    private function evidence(DiaryEntry $locked, User $actor, string $to, string $subject, string $body, string $messageId): CommunicationNote {
        $note = $this->notes->create($locked, $actor, [
            'type' => CommunicationNoteType::Email->value,
            'direction' => CommunicationDirection::Outbound->value,
            'subject' => $subject,
            'body' => $body,
            'occurred_at' => 'now',
        ]);
        ExternalReference::query()->create([
            'organization_id' => $locked->organization_id,
            'plugin_id' => MailIntakeService::PLUGIN_ID,
            'external_type' => MailIntakeService::EXTERNAL_TYPE,
            'referenceable_type' => $note->getMorphClass(),
            'referenceable_id' => $note->getKey(),
            'external_id' => '<' . $messageId . '>',
            'payload' => [
                'direction' => CommunicationDirection::Outbound->value,
                'message_id' => '<' . $messageId . '>',
                'to' => [$to],
                'subject' => $subject,
                'sent_at' => now()->toIso8601String(),
            ],
            'synced_at' => now(),
        ]);

        return $note;
    }

    /** @param EloquentCollection<int, OrderDocumentRequest> $positions */
    private function journal(DiaryEntry $locked, string $event, User $actor, CommunicationNote $note, EloquentCollection $positions): void {
        $titles = $positions->map(static fn (OrderDocumentRequest $position): string => $position->title)->values()->all();
        $locked->record($event, ['note_id' => $note->id, 'positions' => $titles], $actor, extra: [
            'from_status' => $locked->status->slug(),
            'to_status' => $locked->status->slug(),
            'actor_kind' => 'user',
        ]);
    }
}
