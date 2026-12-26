<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : TextPlaceholders.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\TextBlocks;

use App\Enums\Billing\DocumentLineKind;
use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Enums\Stammdaten\ContactSalutation;
use App\Models\Billing\DeliveryNote;
use App\Models\Contracts\DocumentTextHolder;
use App\Models\Customer\Customer;
use App\Models\Invoicing\{Invoice, InvoiceItem, InvoiceMailTemplate};
use App\Models\Platform\Organization;
use App\Models\Project\Project;
use App\Models\Sales\{OrderConfirmation, Quote};
use App\Services\DocumentDesign\IssuerIdentity;
use App\Services\Invoicing\DunningService;
use App\Services\Numbering\NumberSequenceService;
use App\Support\{CarbonFmt, DocumentNumber, Tz};
use Carbon\CarbonInterface;
use CommonToolkit\ValueObjects\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * Platzhalter der Textbausteine (Feature 186, MVP-2008): fester Katalog je
 * Belegart, Schreibweise `{{name}}` wie in den Mail-Vorlagen. Bewusst keine
 * Template-Sprache — ein Text kann nichts ausführen.
 *
 * Ein Wert `null` heißt „steht noch nicht fest“: Nur die Belegnummer eines
 * Entwurfs kann das sein, wenn ein Buchhaltungsprogramm sie vergibt.
 */
final class TextPlaceholders {
    private const string PATTERN = '/\{\{\s*([a-z_]+)\s*\}\}/i';

    private const string FILL_PATTERN = '/(?<space> ?)(?<placeholder>\{\{\s*(?<name>[a-z_]+)\s*\}\})(?=(?<next>[ .,;:!?)]?))/i';

    private const array CUSTOMER = ['salutation', 'customer_name', 'customer_number', 'contact_name'];

    private const array DOCUMENT = ['document_label', 'document_number', 'document_date', 'company_name'];

    /** @var array<string, list<string>> Belegart → Platzhalter */
    private const array CATALOG = [
        'quote' => [...self::CUSTOMER, ...self::DOCUMENT, 'valid_until', 'payment_terms_days', 'total', 'currency', 'project_name'],
        'order_confirmation' => [...self::CUSTOMER, ...self::DOCUMENT, 'reference_number', 'payment_terms_days', 'total', 'currency', 'project_name'],
        'delivery_note' => [...self::CUSTOMER, ...self::DOCUMENT, 'reference_number', 'project_name'],
        'invoice' => [...self::CUSTOMER, ...self::DOCUMENT, 'due_date', 'payment_terms_days', 'service_period', 'service_from', 'service_to', 'total', 'currency', 'project_name'],
        'proforma_invoice' => [...self::CUSTOMER, ...self::DOCUMENT, 'payment_terms_days', 'service_period', 'service_from', 'service_to', 'total', 'currency', 'project_name'],
        'credit_note' => [...self::CUSTOMER, ...self::DOCUMENT, 'reference_number', 'total', 'currency', 'project_name'],
        'dunning' => [...self::CUSTOMER, 'company_name', 'dunning_label', 'level', 'invoice_number', 'invoice_date', 'due_date', 'total', 'open_amount', 'claim_total', 'pay_until', 'currency'],
        'billing_transfer' => [...self::CUSTOMER, 'company_name', 'channel', 'service_period', 'service_from', 'service_to'],
        'purchase_order' => ['supplier_name', ...self::DOCUMENT, 'currency'],
        'construction_obstruction_notice' => ['customer_name', ...self::DOCUMENT, 'document_subject', 'project_name', 'legal_reference'],
        'construction_concern_notice' => ['customer_name', ...self::DOCUMENT, 'document_subject', 'project_name', 'legal_reference'],
        // Mailvorlagen (MVP-2090): Angaben zum Kunden des ersten Empfängers und zum eigenen Unternehmen.
        'email' => [...self::CUSTOMER, 'company_name'],
        // Phase 206: Unterlagen/Parken — Auftrag und Liste der fehlenden Positionen (MVP-2050/2051).
        'document_request' => [...self::CUSTOMER, 'company_name', 'order_title', 'document_list'],
        'document_reminder' => [...self::CUSTOMER, 'company_name', 'order_title', 'document_list'],
        // Phase 206: Website-Anfragen (MVP-2074) — die Bestätigung geht automatisch hinaus und nennt nichts vom
        // Absender (kein Spam-Relais); die Absage schreibt eine Person mit Vorschau und darf ihn anreden.
        'web_inquiry_confirmation' => ['company_name', 'form_name'],
        'web_inquiry_decline' => ['salutation', 'contact_name', 'company_name', 'form_name'],
    ];

    /**
     * Platzhalter mit Bezeichnung. Mailtexte kennen zusätzlich die Variablen
     * der Mail-Vorlagen (etwa den Zahlungslink); sie löst der Versand auf.
     *
     * @return array<string, string>
     */
    public static function available(TextBlockDocument $document, ?TextBlockSlot $slot = null): array {
        $names = [];
        foreach (self::CATALOG[$document->value] as $name) {
            $names[$name] = (string) __('textblocks.placeholder.' . $name);
        }
        $kind = RenderDocumentKind::tryFrom($document->value);
        if ($kind !== null && in_array($slot, [TextBlockSlot::Mail, TextBlockSlot::FollowUp], true)) {
            $names += array_map(strval(...), array_diff_key(InvoiceMailTemplate::availableVariables($kind), ['custom_text' => true]));
        }

        return $names;
    }

    /** @return list<string> Platzhalter im Text, die die Belegart an dieser Position nicht kennt */
    public static function unknown(string $text, TextBlockDocument $document, ?TextBlockSlot $slot = null): array {
        preg_match_all(self::PATTERN, $text, $found);

        return array_values(array_unique(array_diff($found[1], array_keys(self::available($document, $slot)))));
    }

    /**
     * Setzt Werte ein. Was noch nicht feststeht (`null`) oder hier unbekannt
     * ist, bleibt auf Wunsch als Platzhalter stehen — der Versand löst es auf.
     *
     * @param array<string, string|null> $values
     */
    public static function fill(string $text, array $values, bool $keepOpen = false): string {
        return (string) preg_replace_callback(
            self::FILL_PATTERN,
            static function (array $match) use ($values, $keepOpen): string {
                $value = $values[$match['name']] ?? ($keepOpen ? $match['placeholder'] : '');

                // Ein leerer Wert nimmt sein Leerzeichen mit: „Angebot {{document_number}} für“ wird „Angebot für“.
                return $value === '' && $match['next'] !== '' ? '' : $match['space'] . $value;
            },
            $text,
        );
    }

    public static function isIn(string $text): bool {
        return preg_match(self::PATTERN, $text) === 1;
    }

    /**
     * Werte eines Belegs in der aktiven Sprache; der Aufrufer stellt die
     * Belegsprache ein.
     *
     * @return array<string, string|null>
     */
    public function values(Model&DocumentTextHolder $document): array {
        $organization = $document->getRelationValue('organization');
        $organization = $organization instanceof Organization ? $organization : null;
        $customer = $document->getRelationValue('customer');
        $customer = $customer instanceof Customer ? $customer : null;
        $number = (string) $document->getAttribute('number');

        $values = [
            ...self::customer($customer),
            'company_name' => IssuerIdentity::for($organization)['name'],
            'document_label' => (string) $document->textDocument()?->label(),
            'document_number' => NumberSequenceService::isDraft($number) ? null : $number,
            'payment_terms_days' => (string) Invoice::paymentTermsDaysFor($customer, $organization),
            'project_name' => $document->getAttribute('project_id') === null ? '' : (string) Project::query()->whereKey($document->getAttribute('project_id'))->value('name'),
        ];

        return [...$values, ...match (true) {
            $document instanceof Invoice => $this->invoice($document, $organization),
            $document instanceof Quote => [
                'document_date' => self::date($document->created_at === null ? Tz::today($organization) : Tz::day($document->created_at, $organization)),
                'valid_until' => self::date($document->valid_until),
                ...self::money($document->total, $document->documentCurrency()->value),
            ],
            $document instanceof OrderConfirmation => [
                'document_date' => self::date($document->confirmed_on ?? Tz::today($organization)),
                'reference_number' => (string) $document->quote?->number,
                ...self::money($document->total, $document->documentCurrency()->value),
            ],
            $document instanceof DeliveryNote => [
                'document_date' => self::date($document->delivered_on ?? Tz::today($organization)),
                'reference_number' => (string) $document->orderConfirmation?->number,
            ],
            default => [],
        }];
    }

    /**
     * Werte eines Mahnschreibens (MVP-2010).
     *
     * @param array{amount: float}|null $interest
     * @return array<string, string|null>
     */
    public function dunning(Invoice $invoice, int $level, ?float $fee = null, ?CarbonInterface $payUntil = null, ?array $interest = null): array {
        $dunning = app(DunningService::class);

        return [
            ...self::customer($invoice->customer),
            'company_name' => IssuerIdentity::for($invoice->organization)['name'],
            'dunning_label' => $level <= 1 ? (string) __('Zahlungserinnerung') : (string) __(':level. Mahnung', ['level' => $level]),
            'level' => (string) $level,
            'invoice_number' => (string) $invoice->number,
            'invoice_date' => self::date($invoice->issued_on),
            'due_date' => self::date($invoice->due_on),
            ...self::money($invoice->total, $invoice->documentCurrency()->value),
            'open_amount' => DocumentNumber::decimal($dunning->openAmount($invoice)->toFloat(), 2),
            'claim_total' => DocumentNumber::decimal($dunning->claimTotal($invoice, $fee, $interest)->toFloat(), 2),
            'pay_until' => self::date($payUntil),
        ];
    }

    /**
     * Werte einer Übergabe ans Buchhaltungsprogramm (MVP-2012).
     *
     * @return array<string, string|null>
     */
    public function transfer(Customer $customer, string $channel, ?CarbonInterface $from, ?CarbonInterface $to): array {
        return [
            ...self::customer($customer),
            'company_name' => IssuerIdentity::for($customer->organization)['name'],
            'channel' => $channel,
            'service_from' => self::date($from) ?: '—',
            'service_to' => self::date($to) ?: '—',
            'service_period' => CarbonFmt::period($from, $to) ?? self::date($to),
        ];
    }

    /**
     * Beispielwerte für die Vorschau in der aktiven Sprache.
     *
     * @return array<string, string>
     */
    public static function sample(TextBlockDocument $document, ?Organization $organization): array {
        $today = Tz::today($organization);
        $customer = (string) __('textblocks.sample.customer');
        $values = [
            'salutation' => (string) __('textblocks.salutation.none'),
            'customer_name' => $customer,
            'supplier_name' => (string) __('textblocks.sample.supplier'),
            'customer_number' => 'K-1001',
            'contact_name' => (string) __('textblocks.sample.contact'),
            'company_name' => IssuerIdentity::for($organization)['name'],
            'document_label' => $document->label(),
            'document_number' => 'TEST-0001',
            'document_date' => self::date($today),
            'document_subject' => (string) __('textblocks.sample.subject'),
            'legal_reference' => '§ 6 VOB/B',
            'reference_number' => 'TEST-0000',
            'valid_until' => self::date($today->addDays(30)),
            'payment_terms_days' => (string) Invoice::paymentTermsDaysFor(null, $organization),
            'due_date' => self::date($today->addDays(Invoice::paymentTermsDaysFor(null, $organization))),
            'service_from' => self::date($today->startOfMonth()),
            'service_to' => self::date($today->endOfMonth()),
            'service_period' => (string) CarbonFmt::period($today->startOfMonth(), $today->endOfMonth()),
            'total' => DocumentNumber::decimal(1190.0, 2),
            'currency' => 'EUR',
            'project_name' => (string) __('textblocks.sample.project'),
            'channel' => (string) __('enums.finance.transfer-channel.time'),
            'dunning_label' => (string) __('Zahlungserinnerung'),
            'level' => '1',
            'invoice_number' => 'TEST-0001',
            'invoice_date' => self::date($today->subDays(30)),
            'open_amount' => DocumentNumber::decimal(1190.0, 2),
            'claim_total' => DocumentNumber::decimal(1195.0, 2),
            'pay_until' => self::date($today->addDays(14)),
            // Phase 206: Unterlagen/Parken
            'order_title' => (string) __('textblocks.sample.order'),
            'document_list' => '• ' . __('textblocks.sample.document_1') . "\n• " . __('textblocks.sample.document_2'),
            // Phase 206: Website-Anfragen
            'form_name' => (string) __('textblocks.sample.form'),
        ];

        return array_intersect_key($values, array_flip(self::CATALOG[$document->value]));
    }

    /**
     * Briefanrede mit Titel und Nachname; ohne bekannte Anrede neutral.
     * Mit `$person` (Eintrag aus {@see \App\Services\Stammdaten\ContactPersons::recipientFor()},
     * Feature 217) gilt die Anrede dieses Ansprechpartners statt des Hauptkontakts.
     *
     * @param  array<string, mixed>|null  $person
     */
    public static function salutation(?Customer $customer, ?array $person = null): string {
        if ($person !== null) {
            $salutation = ContactSalutation::tryFrom((string) ($person['salutation'] ?? ''));
            $title = (string) ($person['title'] ?? '');
            $last = trim((string) ($person['last_name'] ?? ''));
            $fullName = (string) ($person['name'] ?? '');
        } else {
            $salutation = $customer?->contact_salutation;
            $title = (string) $customer?->contact_title;
            $last = trim((string) $customer?->contact_last_name);
            $fullName = (string) $customer?->contact_name;
        }
        if (($customer === null && $person === null) || $last === '') {
            return (string) __('textblocks.salutation.none');
        }
        $name = trim(trim($title) . ' ' . $last);

        return match ($salutation) {
            ContactSalutation::Mr, ContactSalutation::Ms => (string) __('textblocks.salutation.' . $salutation->value, ['name' => $name]),
            default => (string) __('textblocks.salutation.named', ['name' => trim($fullName)]),
        };
    }

    /**
     * Werte einer Mailvorlage (MVP-2090): ohne erkannten Kunden neutral.
     *
     * @return array<string, string>
     */
    public static function email(?Customer $customer, ?Organization $organization): array {
        return [...self::customer($customer), 'company_name' => IssuerIdentity::for($organization)['name']];
    }

    /**
     * Angaben zum Kunden, gleich auf jeder Belegart; mit `$person` Anrede und
     * Name des gewählten Ansprechpartners (Feature 217).
     *
     * @param  array<string, mixed>|null  $person
     * @return array<string, string>
     */
    public static function customer(?Customer $customer, ?array $person = null): array {
        return [
            'salutation' => self::salutation($customer, $person),
            'customer_name' => (string) $customer?->name,
            'customer_number' => (string) $customer?->number,
            'contact_name' => $person !== null ? (string) ($person['name'] ?? '') : (string) $customer?->contact_name,
        ];
    }

    /** @return array<string, string> */
    private function invoice(Invoice $invoice, ?Organization $organization): array {
        $issuedOn = $invoice->issued_on ?? Tz::today($organization);
        $terms = $invoice->effectivePaymentTermsDays();
        $lines = $invoice->items->filter(static fn (InvoiceItem $item): bool => $item->lineKind() === DocumentLineKind::Item);
        $from = $lines->map(static fn (InvoiceItem $item): ?CarbonInterface => $item->service_from ?? $item->service_date)->filter()->sortBy(static fn (CarbonInterface $day): string => $day->toDateString())->first();
        $to = $lines->map(static fn (InvoiceItem $item): ?CarbonInterface => $item->service_to ?? $item->service_date ?? $item->service_from)->filter()->sortBy(static fn (CarbonInterface $day): string => $day->toDateString())->last();

        return [
            'document_label' => $invoice->documentLabel(),
            'document_date' => self::date($issuedOn),
            'due_date' => self::date($invoice->due_on ?? $issuedOn->copy()->addDays($terms)),
            'payment_terms_days' => (string) $terms,
            'service_from' => self::date($from),
            'service_to' => self::date($to),
            'service_period' => $from !== null && $to !== null && ! $from->isSameDay($to) ? (string) CarbonFmt::period($from, $to) : self::date($from),
            'reference_number' => (string) $invoice->parent?->number,
            // Ausgestellt gilt der eingefrorene Empfänger, nicht der heutige Kunde.
            'customer_name' => $invoice->recipient()['name'],
            ...self::money($invoice->total, $invoice->documentCurrency()->value),
        ];
    }

    /** @return array{total: string, currency: string} */
    private static function money(?Money $total, string $currency): array {
        return ['total' => DocumentNumber::decimal($total?->toFloat() ?? 0.0, 2), 'currency' => $currency];
    }

    private static function date(?CarbonInterface $day): string {
        return $day === null ? '' : CarbonFmt::fdate($day);
    }
}
