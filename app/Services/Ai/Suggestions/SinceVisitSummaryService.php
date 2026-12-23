<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SinceVisitSummaryService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Suggestions;

use App\Enums\Ai\{AiContentFinding, AiInstructionCapability};
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Platform\{Organization, User};
use App\Services\Ai\{AiInvocationService, AiMemoryService};
use App\Services\Ai\Dto\{AiInstructedText, AiTextResult, SummarizeRequest};
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Instructions\AiInstructionLibrary;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Services\Timeline\SinceVisit\SinceLastVisit;
use App\Support\Tz;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Model;

/**
 * Kurzfassung von „Neu seit letztem Öffnen“ (Feature 213 + 025, MVP-2076) für
 * Kunde oder Auftrag. Der Bericht entsteht für die Person neu, die klickt —
 * also nur mit dem, was ihr die Quellen zeigen. Gespeichert wird nichts außer
 * dem Aufruf im Audit (`ai.invoked`).
 */
final class SinceVisitSummaryService {
    public const string CAPABILITY = 'timeline.since_visit_summary';

    private const int ITEM_LIMIT = 200;

    /** @var list<string> Feste Regeln, auch mit Anweisung der Organisation */
    private const array RULES = [
        'Fasse zusammen, was seit dem Bezugspunkt neu ist; die Einträge sind nach Bereichen gruppiert.',
        'Nenne nur, was in den Einträgen steht; Zahlen „weitere“ sind nicht gezeigte Einträge desselben Bereichs.',
        'Kein Leistungstext für den Kunden: eine interne Übersicht für Kolleginnen und Kollegen.',
    ];

    /** @var list<string> Eingebauter Stil; eine freigegebene Anweisung tritt an seine Stelle. */
    private const array STYLE = [
        'Höchstens fünf kurze Sätze, Wichtiges zuerst.',
    ];

    public function __construct(
        private readonly AiInvocationService $invocation,
        private readonly AiMemoryService $memory,
        private readonly CustomerNameMasker $masker,
        private readonly SinceLastVisit $sinceLastVisit,
        private readonly AiInstructionLibrary $instructions,
    ) {}

    /**
     * @param  mixed  $choice  Bezugspunkt wie im Panel (`news_since`)
     * @param  string|null  $instruction  gewählte Anweisung (Sqid); nur freigegebene
     *
     * @throws AiException
     */
    public function summarize(Customer|DiaryEntry $subject, User $viewer, mixed $choice = null, ?string $instruction = null): AiInstructedText {
        $organization = Organization::query()->withoutGlobalScopes()->findOrFail((int) $subject->organization_id);
        $report = $this->sinceLastVisit->report($subject, $viewer, $choice);
        if ($report->isEmpty()) {
            throw new AiException((string) __('ai_instructions.since_visit.error.empty'));
        }
        $approved = $this->instructions->resolve($organization, AiInstructionCapability::Summary, $instruction);

        $items = [];
        foreach ($report->groups as $group) {
            $lines = [];
            foreach ($group->items as $item) {
                $lines[] = trim(implode(' · ', array_filter([
                    ($item->dateOnly ? $item->occurredAt : Tz::toLocal($item->occurredAt))?->format('d.m.Y'),
                    $item->title,
                    $item->summary !== null ? StringHelper::truncate($item->summary, self::ITEM_LIMIT) : null,
                ], static fn (?string $part): bool => $part !== null && trim($part) !== '')));
            }
            if ($group->hiddenCount() > 0) {
                $lines[] = $group->hiddenCount() . ' weitere';
            }
            $items[] = $this->masker->mask($organization, $group->label . ' (' . $group->total . "):\n- " . implode("\n- ", $lines));
        }

        $request = new SummarizeRequest(
            items: $items,
            language: app()->getLocale(),
            styleRules: array_merge(
                self::RULES,
                ['Bezugspunkt: ' . Tz::toLocal($report->since)?->format('d.m.Y') . '.'],
                $approved === null ? self::STYLE : [],
                $this->memory->styleRulesFor($organization, self::CAPABILITY),
            ),
            glossary: $this->memory->glossaryFor($organization, self::CAPABILITY),
            instruction: $approved,
        );

        // Kunde oder Auftrag eines Kunden: Kundenbezug, auch wenn kein Name im Text steht.
        $declared = $subject instanceof Customer || $subject->customer_id !== null ? [AiContentFinding::CustomerName] : [];
        $invocation = $this->invocation->invoke($organization, self::CAPABILITY, $request, null, $declared);
        $result = $invocation->result;
        $text = $result instanceof AiTextResult ? trim($result->text) : '';
        if ($text === '') {
            throw new AiException((string) __('ai_instructions.summary.error.failed'));
        }

        return AiInstructedText::of($text, $invocation, $approved);
    }

    public function supports(Model $subject): bool {
        return $this->sinceLastVisit->supports($subject);
    }
}
