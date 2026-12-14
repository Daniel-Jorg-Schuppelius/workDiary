<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DocumentTexts.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Invoicing\TextBlocks;

use App\Enums\Contracts\HasLabel;
use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Models\Contracts\DocumentTextHolder;
use App\Models\Customer\Customer;
use App\Models\Invoicing\{Invoice, TextBlock};
use App\Models\Platform\Organization;
use App\Services\Document\DocumentMailService;
use App\Support\DocumentLocale;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Texte am Beleg (Feature 186, MVP-2009–2011): vorbelegen, auflösen,
 * einfrieren. Der Entwurf hält den Text mit Platzhaltern, damit Zahlungsziel
 * oder Leistungszeitraum bis zur Ausstellung mitgehen; danach zählt nur noch
 * der eingefrorene Wortlaut.
 */
final class DocumentTexts {
    public function __construct(
        private readonly TextBlockCatalog $catalog,
        private readonly TextPlaceholders $placeholders,
    ) {}

    /** Standardbausteine in die leeren Textfelder eines neuen Belegs. */
    public function applyDefaults(Model&DocumentTextHolder $document): void {
        $kind = $document->textDocument();
        $organizationId = (int) $document->getAttribute('organization_id');
        if ($kind === null || $organizationId === 0) {
            return;
        }
        $blocks = $this->catalog->for($organizationId, $kind, ...TextBlockSlot::onDocument());
        if ($blocks->isEmpty()) {
            return;
        }
        $locale = $document->documentLocale();
        $fallback = $this->organization($document)?->locale;
        foreach (TextBlockSlot::onDocument() as $slot) {
            $column = (string) $slot->column();
            if (trim((string) $document->getAttribute($column)) === '') {
                $document->setAttribute($column, $this->catalog->defaultText($blocks, $slot, $locale, $fallback));
            }
        }
    }

    /** Wortlaut auf dem Beleg: eingefroren, sonst der Entwurfstext mit heutigen Werten. */
    public function text(Model&DocumentTextHolder $document, TextBlockSlot $slot): ?string {
        $snapshot = $document->getAttribute('text_snapshot');
        if (is_array($snapshot)) {
            return self::orNull((string) ($snapshot[$slot->value] ?? ''));
        }

        return $this->resolve($document, $slot, (string) $document->getAttribute('number'));
    }

    /**
     * Text für die Übertragung an ein Buchhaltungsprogramm, das die Nummer erst
     * vergibt: Eine Entwurfsnummer geht nicht mit hinaus.
     */
    public function forTransfer(Model&DocumentTextHolder $document, TextBlockSlot $slot): ?string {
        return is_array($document->getAttribute('text_snapshot')) ? $this->text($document, $slot) : $this->resolve($document, $slot, '');
    }

    /** Text unter den Positionen für Programme mit einem einzigen Feld: Hinweis des Belegs, Bedingungen, Schluss. */
    public function transferFooter(Model&DocumentTextHolder $document, ?string $note): ?string {
        $parts = [self::orNull((string) $note), $this->forTransfer($document, TextBlockSlot::Terms), $this->forTransfer($document, TextBlockSlot::Closing)];

        return self::orNull(implode("\n\n", array_filter($parts, static fn (?string $part): bool => $part !== null)));
    }

    /**
     * Texte einer Übergabe ans Buchhaltungsprogramm (MVP-2012) aus den
     * Standardbausteinen, in der Belegsprache des Kunden.
     *
     * @return array{intro: string|null, closing: string|null}
     */
    public function transferTexts(Customer $customer, HasLabel $channel, ?CarbonInterface $from, ?CarbonInterface $to): array {
        $blocks = $this->catalog->for((int) $customer->organization_id, TextBlockDocument::BillingTransfer);
        $locale = DocumentLocale::for($customer, $customer->organization);

        return DocumentLocale::run($locale, function () use ($blocks, $customer, $channel, $from, $to, $locale): array {
            $values = $this->placeholders->transfer($customer, $channel->label(), $from, $to);
            $text = fn (TextBlockSlot $slot): ?string => self::orNull(TextPlaceholders::fill((string) $this->catalog->defaultText($blocks, $slot, $locale, $customer->organization?->locale), $values));

            return ['intro' => $text(TextBlockSlot::Intro), 'closing' => $text(TextBlockSlot::Closing)];
        });
    }

    /** @return array<string, string>|null */
    public function snapshot(Model&DocumentTextHolder $document): ?array {
        $texts = [];
        foreach (TextBlockSlot::onDocument() as $slot) {
            $text = $this->resolve($document, $slot, (string) $document->getAttribute('number'));
            if ($text !== null) {
                $texts[$slot->value] = $text;
            }
        }

        return $texts === [] ? null : $texts;
    }

    /**
     * Aktive Bausteine zur Auswahl an einem Beleg, Werte eingesetzt. Mit
     * `$keepPlaceholders` bleibt der Text, wie er im Entwurf gespeichert wird.
     *
     * @return list<array{key: string, name: string, text: string}>
     */
    public function options(Model $document, TextBlockDocument $kind, TextBlockSlot $slot, bool $keepPlaceholders = false): array {
        $blocks = $this->catalog->for((int) $document->getAttribute('organization_id'), $kind, $slot);
        if ($blocks->isEmpty()) {
            return [];
        }
        $locale = $this->localeOf($document);

        return $this->optionsOf($blocks, $locale, $this->organization($document)?->locale, $keepPlaceholders ? [] : $this->valuesOf($document, $kind, $locale));
    }

    /**
     * Auswahl und Vorbelegung eines Begleittexts; was erst der Versand kennt
     * (Zahlungslink, noch offene Nummer), bleibt als Platzhalter stehen.
     *
     * @return array{default: string, options: list<array{key: string, name: string, text: string}>}
     */
    public function mail(Model $document, TextBlockDocument $kind, TextBlockSlot $slot = TextBlockSlot::Mail): array {
        $locale = $this->localeOf($document);

        return $this->mailFrom((int) $document->getAttribute('organization_id'), $kind, $slot, $locale, $this->organization($document)?->locale, fn (): array => $this->valuesOf($document, $kind, $locale));
    }

    /**
     * Wie {@see mail()} für Belege, die ein anderes Modul führt und deren Werte es selbst kennt.
     *
     * @param \Closure(): array<string, string|null> $values
     * @return array{default: string, options: list<array{key: string, name: string, text: string}>}
     */
    public function mailFrom(int $organizationId, TextBlockDocument $kind, TextBlockSlot $slot, string $locale, ?string $fallback, \Closure $values): array {
        $blocks = $this->catalog->for($organizationId, $kind, $slot);
        if ($blocks->isEmpty()) {
            return ['default' => '', 'options' => []];
        }
        $filled = $values();
        $default = $this->catalog->defaultText($blocks, $slot, $locale, $fallback);

        return [
            'default' => $default === null ? '' : TextPlaceholders::fill($default, $filled, keepOpen: true),
            'options' => $this->optionsOf($blocks, $locale, $fallback, $filled),
        ];
    }

    /**
     * Vorbelegung des Mahndialogs je Position. Zahlungsziel und Gesamtforderung
     * folgen erst aus den Eingaben und bleiben als Platzhalter stehen.
     *
     * @return array<string, array{default: string, options: list<array{key: string, name: string, text: string}>}>
     */
    public function dunningForm(Invoice $invoice, int $level): array {
        $organizationId = (int) $invoice->organization_id;
        $blocks = $this->catalog->for($organizationId, TextBlockDocument::Dunning)
            ->filter(static fn (TextBlock $block): bool => $block->dunning_level === null || $block->dunning_level === $level);
        $locale = DocumentLocale::for($invoice->customer, $invoice->organization);
        $fallback = $invoice->organization?->locale;
        $values = $blocks->isEmpty() ? [] : DocumentLocale::run($locale, fn (): array => ['pay_until' => null, 'claim_total' => null] + $this->placeholders->dunning($invoice, $level));
        $form = [];
        foreach (TextBlockDocument::Dunning->slots() as $slot) {
            $form[$slot->value] = [
                'default' => TextPlaceholders::fill((string) $this->catalog->defaultText($blocks, $slot, $locale, $fallback, $level), $values, keepOpen: true),
                'options' => $this->optionsOf($blocks->where('slot', $slot), $locale, $fallback, $values),
            ];
        }

        return $form;
    }

    /**
     * Fertiger Wortlaut einer Mahnung je Position: die Eingaben des Dialogs,
     * ohne Eingabe (Mahnlauf) die Standardbausteine der Stufe.
     *
     * @param array<string, string|null>|null $given Position → Text; null = Standardbausteine
     * @param array{amount: float}|null $interest
     * @return array<string, string>
     */
    public function dunningTexts(Invoice $invoice, int $level, ?array $given, ?float $fee, ?CarbonInterface $payUntil, ?array $interest): array {
        $given ??= array_map(static fn (array $position): string => $position['default'], $this->dunningForm($invoice, $level));
        $given = array_filter(array_map(static fn (?string $text): string => trim((string) $text), $given), static fn (string $text): bool => $text !== '');
        if ($given === []) {
            return [];
        }

        return DocumentLocale::run(DocumentLocale::for($invoice->customer, $invoice->organization), function () use ($invoice, $level, $given, $fee, $payUntil, $interest): array {
            $values = $this->placeholders->dunning($invoice, $level, $fee, $payUntil, $interest);
            $texts = [];
            foreach ($given as $slot => $text) {
                // Der Mailtext kennt zusätzlich die Variablen der Vorlage; die setzt der Versand ein.
                $texts[$slot] = TextPlaceholders::fill($text, $values, keepOpen: $slot === TextBlockSlot::Mail->value);
            }

            return $texts;
        });
    }

    /**
     * @param Collection<int, TextBlock> $blocks
     * @param array<string, string|null> $values
     * @return list<array{key: string, name: string, text: string}>
     */
    private function optionsOf(Collection $blocks, string $locale, ?string $fallback, array $values): array {
        $options = [];
        foreach ($blocks as $block) {
            $text = $block->textFor($locale, $fallback);
            if ($text !== null) {
                $options[] = ['key' => $block->key, 'name' => $block->name, 'text' => TextPlaceholders::fill($text, $values, keepOpen: true)];
            }
        }

        return $options;
    }

    private function resolve(Model&DocumentTextHolder $document, TextBlockSlot $slot, string $openNumber): ?string {
        $text = self::orNull((string) $document->getAttribute((string) $slot->column()));
        if ($text === null || ! TextPlaceholders::isIn($text)) {
            return $text;
        }

        return DocumentLocale::run($document->documentLocale(), function () use ($document, $text, $openNumber): ?string {
            $values = $this->placeholders->values($document);
            $values['document_number'] ??= $openNumber;

            return self::orNull(TextPlaceholders::fill($text, $values));
        });
    }

    /** @return array<string, string|null> */
    private function valuesOf(Model $document, TextBlockDocument $kind, string $locale): array {
        return DocumentLocale::run($locale, function () use ($document, $kind): array {
            $mailKind = RenderDocumentKind::tryFrom($kind->value);

            return match (true) {
                $document instanceof DocumentTextHolder => $this->placeholders->values($document),
                $mailKind !== null => array_diff_key(app(DocumentMailService::class)->variablesFor($document, $mailKind), ['custom_text' => true]),
                default => [],
            };
        });
    }

    private function localeOf(Model $document): string {
        if ($document instanceof DocumentTextHolder) {
            return $document->documentLocale();
        }
        $customer = $document->getRelationValue('customer');

        return DocumentLocale::for($customer instanceof Customer ? $customer : null, $this->organization($document));
    }

    private function organization(Model $document): ?Organization {
        $organization = $document->getRelationValue('organization');

        return $organization instanceof Organization ? $organization : null;
    }

    private static function orNull(string $text): ?string {
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
