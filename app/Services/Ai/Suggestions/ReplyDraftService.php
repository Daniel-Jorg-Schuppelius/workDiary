<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ReplyDraftService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Suggestions;

use App\Enums\Ai\{AiContentFinding, AiInstructionCapability};
use App\Enums\Communication\CommunicationVisibility;
use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Enums\ServiceTicket\TicketMessageKind;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\{Customer, CustomerDeadline, CustomerQuery};
use App\Models\Diary\{DiaryEntry, OrderDocumentRequest};
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\MailMessage;
use App\Models\Platform\{Organization, User};
use App\Models\ServiceTicket\{ServiceTicket, ServiceTicketMessage};
use App\Services\Ai\{AiInvocationService, AiMemoryService};
use App\Services\Ai\Dto\{AiInstructedText, AiTextResult, FormulateRequest};
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Instructions\AiInstructionLibrary;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Services\Customer\Deadlines\CustomerDeadlineOverview;
use App\Services\CustomerPortal\PortalQuerySubjects;
use App\Services\Invoicing\TextBlocks\{TextBlockCatalog, TextPlaceholders};
use App\Services\Mail\MailReferenceMatcher;
use App\Services\Mail\Trust\SenderContext;
use App\Services\Stammdaten\ContactPersons;
use App\Support\{CarbonFmt, MorphMap};
use Carbon\CarbonInterface;
use CommonToolkit\Helper\Data\{EmailHelper, StringHelper};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Traits\Localizable;

/**
 * Antwortentwurf mit Vorgangsstand (Feature 216, MVP-2064) für eine Mail,
 * eine Kommunikationsnotiz, ein Ticket oder eine Portal-Rückfrage.
 *
 * In den Prompt gehen die Nachricht und der Stand, den die Person selbst sehen
 * darf: Auftrag samt offener Unterlagen nur mit Leserecht am Auftrag, Fristen
 * nur mit Leserecht an Kundenfristen, Notizen nur sichtbare und nie
 * vertrauliche oder private. Kundennamen sind maskiert; die Anrede setzt
 * workDiary nach dem Aufruf lokal ein. Der Entwurf wird nicht gespeichert.
 *
 * Eine freigegebene Anweisung der Organisation (MVP-2076) ersetzt nur den
 * Stil (Ton, Länge); Aufgabe, Stand-Regel und Anrede-Platzhalter bleiben fest,
 * denn ohne sie sagte der Entwurf Ungeprüftes zu oder die Anrede fehlte.
 */
final class ReplyDraftService {
    use Localizable;

    public const string CAPABILITY = 'communication.reply_draft';

    /** Stelle, an der nach dem Aufruf die Anrede steht. */
    private const string SALUTATION = '[ANREDE]';

    private const int MESSAGE_LIMIT = 4000;

    private const int NOTE_LIMIT = 300;

    private const int NOTES = 3;

    private const int DEADLINES = 5;

    private const int BLOCKS = 3;

    private const int BLOCK_LIMIT = 400;

    /** @var list<string> Feste Regeln, auch mit Anweisung der Organisation */
    private const array RULES = [
        'Schreibe einen Antwortentwurf auf die Nachricht; beantworte sie mit dem Stand des Vorgangs.',
        'Nenne Status, Fälligkeit, fehlende Unterlagen und Fristen nur, wenn sie unter „Stand“ stehen; sage nichts zu, was dort nicht steht.',
        'Beginne mit dem Platzhalter [ANREDE] und einem Komma; dort setzt workDiary die Anrede ein.',
        'Keine Grußformel und keine Signatur am Ende.',
    ];

    /** @var list<string> Eingebauter Stil; eine freigegebene Anweisung tritt an seine Stelle. */
    private const array STYLE = [
        'Förmlich (Sie), freundlich und knapp: höchstens sechs Sätze.',
    ];

    public function __construct(
        private readonly AiInvocationService $invocation,
        private readonly AiMemoryService $memory,
        private readonly CustomerNameMasker $masker,
        private readonly TextBlockCatalog $textBlocks,
        private readonly CustomerDeadlineOverview $deadlines,
        private readonly PortalQuerySubjects $subjects,
        private readonly MailReferenceMatcher $references,
        private readonly AiInstructionLibrary $instructions,
    ) {}

    /** @throws AiException */
    public function forNote(CommunicationNote $note, User $user, ?string $instruction = null): AiInstructedText {
        // Wie beim Strukturieren: vertrauliche, gelöschte und fremde private Notizen gehen nie an die KI.
        if ($note->confidential) {
            throw new AiException((string) __('ai.error.communication_note_confidential'));
        }
        if ($note->trashed() || ($note->isPrivate() && (int) $note->created_by_user_id !== (int) $user->id)) {
            throw new AiException((string) __('ai.error.suggestion_subject_missing'));
        }
        $notable = $note->notable;
        $order = $notable instanceof DiaryEntry ? $notable : null;
        $facts = [];
        if ($note->hasOpenFollowUp()) {
            $facts[] = 'Folgeaktion: ' . $note->next_action . ($note->next_action_due_at !== null ? ' (fällig ' . $this->day($note->next_action_due_at) . ')' : '');
        }

        return $this->draft(
            user: $user,
            organizationId: (int) $note->organization_id,
            message: (string) $note->body,
            subject: $note->subject,
            customer: $this->customerOf($notable),
            order: $order,
            facts: $facts,
            notesOf: $notable instanceof Model ? $notable : null,
            skipNoteId: (int) $note->id,
            instruction: $instruction,
        );
    }

    /** @throws AiException */
    public function forTicket(ServiceTicket $ticket, User $user, ?string $instruction = null): AiInstructedText {
        $inbound = ServiceTicketMessage::query()
            ->where('service_ticket_id', $ticket->id)
            ->where('kind', TicketMessageKind::PublicReply->value)
            ->where(static fn ($query) => $query->whereNull('author_type')->orWhere('author_type', '!=', MorphMap::alias(User::class)))
            ->latest('id')
            ->first();
        $facts = ['Ticket ' . $ticket->ticket_no . ': ' . $ticket->title, 'Status des Tickets: ' . $ticket->status->label()];
        if ($ticket->resolution_due_at !== null) {
            $facts[] = 'Lösung zugesagt bis: ' . $this->day($ticket->resolution_due_at);
        }
        $order = $ticket->diaryEntry;
        $customer = $ticket->customer;

        return $this->draft(
            user: $user,
            organizationId: (int) $ticket->organization_id,
            message: (string) ($inbound !== null ? $inbound->body : $ticket->description),
            subject: $inbound->subject ?? $ticket->title,
            customer: $customer,
            order: $order,
            facts: $facts,
            notesOf: $order ?? $customer,
            instruction: $instruction,
        );
    }

    /** @throws AiException */
    public function forQuery(CustomerQuery $query, User $user, ?string $instruction = null): AiInstructedText {
        $subject = $query->subject;
        $facts = ['Status der Rückfrage: ' . $query->status->label()];
        if ($subject !== null && ! $subject instanceof DiaryEntry) {
            $facts[] = 'Bezug: ' . $this->subjects->label($subject);
        }
        $order = $subject instanceof DiaryEntry ? $subject : null;
        $customer = $query->customer;

        return $this->draft(
            user: $user,
            organizationId: (int) $query->organization_id,
            message: (string) $query->question,
            subject: null,
            customer: $customer,
            order: $order,
            facts: $facts,
            notesOf: $order ?? $customer,
            instruction: $instruction,
        );
    }

    /** @throws AiException */
    public function forMail(MailMessage $message, User $user, ?string $instruction = null): AiInstructedText {
        $organization = $this->organization((int) $message->organization_id);
        $order = $this->references->order($organization, (string) $message->subject);
        $customer = $order->customer ?? $this->customerBySender((int) $organization->id, (string) $message->from_address);
        $text = $message->body?->body_text;

        return $this->draft(
            user: $user,
            organizationId: (int) $organization->id,
            message: (string) (is_string($text) && trim($text) !== '' ? $text : $message->snippet),
            subject: $message->subject,
            customer: $customer,
            order: $order,
            facts: [],
            notesOf: $order ?? $customer,
            replyTo: (string) $message->from_address,
            instruction: $instruction,
        );
    }

    /**
     * @param  list<string>  $facts  Stand der Quelle (Ticket, Rückfrage, Folgeaktion)
     * @param  string|null  $instruction  gewählte Anweisung (Sqid); nur freigegebene
     *
     * @throws AiException
     */
    private function draft(
        User $user,
        int $organizationId,
        string $message,
        ?string $subject,
        ?Customer $customer,
        ?DiaryEntry $order,
        array $facts,
        ?Model $notesOf,
        ?int $skipNoteId = null,
        ?string $replyTo = null,
        ?string $instruction = null,
    ): AiInstructedText {
        $message = trim(StringHelper::htmlToText($message));
        if ($message === '') {
            throw new AiException((string) __('ai.error.reply_draft_no_message'));
        }
        $organization = $this->organization($organizationId);
        $approved = $this->instructions->resolve($organization, AiInstructionCapability::ReplyDraft, $instruction);
        $gate = Gate::forUser($user);

        if ($order !== null && $gate->allows('view', $order)) {
            $facts = [...$facts, ...$this->orderFacts($order)];
        } elseif ($notesOf instanceof DiaryEntry) {
            $notesOf = $customer;
        }
        if ($customer !== null && $gate->allows('viewAny', CustomerDeadline::class)) {
            $facts = [...$facts, ...$this->deadlineFacts($organization, $customer)];
        }
        if ($notesOf !== null && $gate->allows('viewAny', CommunicationNote::class)) {
            $facts = [...$facts, ...$this->noteFacts($user, $notesOf, $skipNoteId)];
        }

        $text = "Nachricht" . ($subject !== null && trim($subject) !== '' ? ' (Betreff: ' . trim($subject) . ')' : '') . ":\n"
            . StringHelper::truncate($message, self::MESSAGE_LIMIT)
            . ($facts !== [] ? "\n\nStand:\n- " . implode("\n- ", $facts) : "\n\nStand: keine weiteren Angaben.");
        $customerId = $customer !== null ? (int) $customer->id : null;
        $language = $customer !== null && is_string($customer->document_locale) && $customer->document_locale !== '' ? $customer->document_locale : app()->getLocale();

        $request = new FormulateRequest(
            text: $this->masker->mask($organization, $text),
            language: $language,
            styleRules: array_merge(self::RULES, $approved === null ? self::STYLE : [], $this->memory->styleRulesFor($organization, self::CAPABILITY, $customerId)),
            glossary: $this->memory->glossaryFor($organization, self::CAPABILITY, $customerId),
            examples: $this->memory->examplesFor($organization, self::CAPABILITY, $customerId),
            contextHints: ['Antwortentwurf', ...$this->blockHints($organization, $language)],
            instruction: $approved,
        );

        // Eine Antwort an einen bekannten Kunden ist immer ein Kundenfund, auch wenn kein Name im Text steht.
        $declared = $customer !== null ? [AiContentFinding::CustomerName] : [];
        $invocation = $this->invocation->invoke($organization, self::CAPABILITY, $request, null, $declared);
        $result = $invocation->result;
        $body = $result instanceof AiTextResult ? trim($result->text) : '';
        if ($body === '') {
            throw new AiException((string) __('ai.reply_draft.failed'));
        }

        $person = $customer !== null && $replyTo !== null ? $this->contactPersonWith($customer, $replyTo) : null;
        $salutation = $this->withLocale($language, static fn (): string => TextPlaceholders::salutation($customer, $person));

        return AiInstructedText::of(str_contains($body, self::SALUTATION)
            ? str_replace(self::SALUTATION, $salutation, $body)
            : $salutation . ",\n\n" . $body, $invocation, $approved);
    }

    /** @return list<string> */
    private function orderFacts(DiaryEntry $order): array {
        $facts = ['Auftrag: ' . $order->title, 'Status des Auftrags: ' . $order->statusLabel()];
        if ($order->due_date !== null) {
            $facts[] = 'Auftrag fällig am: ' . CarbonFmt::fdate($order->due_date);
        }
        $missing = $order->documentRequests
            ->filter(static fn (OrderDocumentRequest $position): bool => $position->isOpen())
            ->map(static fn (OrderDocumentRequest $position): string => (string) $position->title)
            ->values()
            ->all();
        if ($missing !== []) {
            $facts[] = 'Fehlende Unterlagen: ' . implode('; ', $missing);
        }

        return $facts;
    }

    /** @return list<string> */
    private function deadlineFacts(Organization $organization, Customer $customer): array {
        $open = CustomerDeadline::query()
            ->where('customer_id', $customer->id)
            ->open()
            ->orderBy('due_on')
            ->limit(self::DEADLINES)
            ->with('taxNotice:id,product_group_code')
            ->get();

        return $open->isEmpty() ? [] : ['Fristen des Kunden: ' . $open
            ->map(fn (CustomerDeadline $deadline): string => $this->deadlines->title($organization, $deadline) . ' bis ' . CarbonFmt::fdate($deadline->due_on))
            ->implode('; ')];
    }

    /** @return list<string> */
    private function noteFacts(User $user, Model $carrier, ?int $skipNoteId): array {
        return array_values(CommunicationNote::query()
            ->visibleTo($user)
            ->where('notable_type', $carrier->getMorphClass())
            ->where('notable_id', $carrier->getKey())
            ->where('confidential', false)
            ->where('visibility', '!=', CommunicationVisibility::Private->value)
            ->when($skipNoteId !== null, static fn ($query) => $query->whereKeyNot($skipNoteId))
            ->latest('occurred_at')
            ->latest('id')
            ->limit(self::NOTES)
            ->get()
            ->map(fn (CommunicationNote $note): string => 'Notiz vom ' . $this->day($note->occurred_at) . ': ' . $note->excerpt(self::NOTE_LIMIT))
            ->all());
    }

    /**
     * Gemeinsame Mailvorlagen der Organisation als Formulierungshilfe; Platzhalter fallen weg.
     *
     * @return list<string>
     */
    private function blockHints(Organization $organization, string $language): array {
        return array_values($this->textBlocks->for((int) $organization->id, TextBlockDocument::Email, TextBlockSlot::Mail)
            ->sortByDesc(static fn (TextBlock $block): bool => $block->is_default)
            ->take(self::BLOCKS)
            ->map(static fn (TextBlock $block): ?string => $block->textFor($language, 'de'))
            ->filter()
            ->map(fn (string $text): string => 'Formulierung der Organisation: ' . $this->masker->mask(
                $organization,
                StringHelper::truncate(trim(StringHelper::htmlToText(TextPlaceholders::fill($text, []))), self::BLOCK_LIMIT),
            ))
            ->all());
    }

    /**
     * Ansprechpartner mit der Adresse, der geantwortet wird (Feature 217);
     * ohne Treffer bleibt die Anrede beim Hauptkontakt.
     *
     * @return array<string, mixed>|null
     */
    private function contactPersonWith(Customer $customer, string $address): ?array {
        $address = EmailHelper::normalize($address);
        if ($address === '') {
            return null;
        }
        foreach (ContactPersons::normalizeAll($customer->contact_persons ?? []) as $person) {
            if (EmailHelper::normalize((string) ($person['email'] ?? '')) === $address) {
                return $person;
            }
        }

        return null;
    }

    private function customerOf(mixed $notable): ?Customer {
        return match (true) {
            $notable instanceof Customer => $notable,
            $notable instanceof Model && $notable->getAttribute('customer_id') !== null => Customer::query()->find((int) $notable->getAttribute('customer_id')),
            default => null,
        };
    }

    /** Nur ein eindeutiger Treffer über die Stammadresse; sonst bleibt die Anrede neutral. */
    private function customerBySender(int $organizationId, string $address): ?Customer {
        $address = EmailHelper::normalize($address);
        if ($address === '') {
            return null;
        }
        // Auch Adressen der Ansprechpartner zählen (Feature 217); nur ein eindeutiger Kunde.
        $matches = SenderContext::partiesWithAddress(Customer::class, $organizationId, $address);
        $customer = count($matches) === 1 ? reset($matches) : null;

        return $customer instanceof Customer ? $customer : null;
    }

    private function day(CarbonInterface $at): string {
        return CarbonFmt::fdate(CarbonFmt::orgTz($at));
    }

    private function organization(int $id): Organization {
        return Organization::query()->withoutGlobalScopes()->findOrFail($id);
    }
}
