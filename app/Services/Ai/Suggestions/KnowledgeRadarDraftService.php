<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : KnowledgeRadarDraftService.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Suggestions;

use App\Enums\Ai\AiContentFinding;
use App\Models\Knowledge\KnowledgePage;
use App\Models\Platform\Organization;
use App\Services\Ai\AiInvocationService;
use App\Services\Ai\Dto\{AiTextResult, FormulateRequest};
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Services\Knowledge\Radar\Contracts\RadarProposalDrafter;
use App\Support\ErrorText;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Änderungshinweise zu einer Wissensseite aus den Radar-Treffern (MVP-2078):
 * fester Auftrag, Kundennamen maskiert, Anbieter nach der Weiche (MVP-2058).
 */
final class KnowledgeRadarDraftService implements RadarProposalDrafter {
    private const int PAGE_LIMIT = 8000;

    private const int SUMMARY_LIMIT = 600;

    /** @var list<string> Fester Auftrag; keine Anweisungsbibliothek. */
    private const array RULES = [
        'Prüfe die Wissensseite gegen die nummerierten Fachbeiträge und schlage konkrete Änderungen an der Seite vor.',
        'Schlage nur vor, was ein Beitrag belegt, und nenne bei jedem Punkt die Beiträge als [1], [2] usw.; erfinde keine Fakten, Fristen oder Beträge.',
        'Nenne bei jedem Punkt den betroffenen Abschnitt der Seite.',
        'Antworte als Markdown-Liste mit höchstens acht Punkten, ohne Einleitung und ohne Schluss.',
        'Belegen die Beiträge keine Änderung, antworte nur: Keine Änderung nötig.',
    ];

    public function __construct(
        private readonly AiInvocationService $invocation,
        private readonly CustomerNameMasker $masker,
    ) {}

    public function draft(KnowledgePage $page, Collection $hits): string {
        $organization = Organization::query()->findOrFail($page->organization_id);
        $lines = [];
        foreach ($hits->values() as $index => $hit) {
            $lines[] = '[' . ($index + 1) . '] ' . $hit->publisher . ': ' . $hit->title
                . ($hit->summary !== null ? ' — ' . StringHelper::truncate((string) $hit->summary, self::SUMMARY_LIMIT, '…') : '');
        }
        $text = "Wissensseite „" . $page->title . "“:\n" . StringHelper::truncate((string) $page->body, self::PAGE_LIMIT, '…')
            . "\n\nFachbeiträge:\n" . implode("\n", $lines);
        // Ein Kundenname im Seitentext hebt die Stufe über die Weiche, auch wenn er maskiert hinausgeht.
        $declared = $this->masker->contains($organization, $text) ? [AiContentFinding::CustomerName] : [];

        try {
            $invocation = $this->invocation->invoke($organization, self::CAPABILITY, new FormulateRequest(
                text: $this->masker->mask($organization, $text),
                language: app()->getLocale(),
                styleRules: self::RULES,
                contextHints: ['Änderungsvorschlag Wissensseite'],
            ), null, $declared);
        } catch (AiException $e) {
            throw ValidationException::withMessages(['proposal' => ErrorText::for($e)]);
        }
        $result = $invocation->result;

        return $result instanceof AiTextResult ? trim($result->text) : '';
    }
}
