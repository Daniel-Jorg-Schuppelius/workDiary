<?php
/*
 * Created on   : Sun May 03 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : DiaryExportController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Http\Controllers\Diary;

use App\Enums\User\Permission;
use App\Http\Controllers\Controller;
use App\Models\Diary\DiaryEntry;
use App\Services\UI\DateRangeContext;
use App\Support\{CsvExport, Tz};
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiaryExportController extends Controller {
    public function csv(Request $request): StreamedResponse {
        $query = $this->buildQuery($request);

        $filename = 'tagebuch_' . Tz::now()->format('Ymd_His') . '.csv';
        // Eigene Felder der Organisation als Zusatzspalten (MVP-868).
        $customFields = app(\App\Services\Fields\CustomFieldService::class);
        $customColumns = $customFields->exportColumns(DiaryEntry::class, (int) ($request->user()?->getAttribute('organization_id') ?? 0));

        $rows = (function () use ($query, $customFields): \Generator {
            /** @var DiaryEntry $entry */
            foreach ($query->lazy(500) as $entry) {
                // Mehrzeiler flachziehen; Formel-Guard übernimmt CsvExport zentral.
                yield [
                    $entry->id,
                    StringHelper::normalizeWhitespace($entry->statusLabel()),
                    StringHelper::normalizeWhitespace(optional($entry->user)->name ?? ''),
                    Tz::toLocal($entry->start_at)?->format('Y-m-d H:i') ?? '',
                    Tz::toLocal($entry->end_at)?->format('Y-m-d H:i') ?? '',
                    StringHelper::normalizeWhitespace($entry->content ?? ''),
                    StringHelper::normalizeWhitespace($entry->response ?? ''),
                    StringHelper::normalizeWhitespace($entry->tags->pluck('name')->implode(', ')),
                    $entry->is_archived ? '1' : '0',
                    Tz::toLocal($entry->created_at)?->format('Y-m-d H:i') ?? '',
                    ...$customFields->exportRow($entry),
                ];
            }
        })();

        return CsvExport::streamFromRows($filename, [
            __('ID'),
            __('Status'),
            __('Mitarbeiter'),
            __('Von'),
            __('Bis'),
            __('Inhalt'),
            __('Antwort'),
            __('Tags'),
            __('Archiviert'),
            __('Erstellt'),
            ...array_column($customColumns, 'label'),
        ], $rows);
    }

    public function pdf(Request $request): View {
        $query = $this->buildQuery($request);
        $entries = $query->limit(2000)->get();

        return view('diary.export-pdf', [
            'entries' => $entries,
            'filters' => $request->only('status', 'from', 'to', 'mine', 'archived', 'tag', 'q'),
            'generatedAt' => now(),
        ]);
    }

    /** @return Builder<DiaryEntry> */
    private function buildQuery(Request $request): Builder {
        /** @var \App\Models\Platform\User $user */
        $user = Auth::user();
        /** @var Builder<DiaryEntry> $query */
        $query = DiaryEntry::query()
            ->visibleInBulkTo($user)
            ->with(['user:id,name', 'tags:id,name'])
            ->orderByDesc('start_at');
        // Eigene und zugewiesene Aufträge exportiert jeder, fremde nur mit diary.export.
        if (! $user->can(Permission::DiaryExport->value)) {
            $query->where(static fn (Builder $own) => $own->where('user_id', $user->id)->orWhere('assigned_user_id', $user->id));
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', (int) $request->status);
        }

        // Hybrid-Filter: explizite Query-Parameter haben Vorrang, sonst globaler
        // Kontext. Modus-bewusste Overlap-Logik identisch zur Auftragsliste.
        $range = app(DateRangeContext::class)->current();
        $from = $request->filled('from') ? (string) $request->from : $range['from']->toDateString();
        $to = $request->filled('to') ? (string) $request->to : $range['to']->toDateString();
        $query->overlappingDateRange($from, $to);

        if ($request->boolean('mine')) {
            $query->where('user_id', Auth::id());
        }
        if (! $request->boolean('archived')) {
            $query->where('is_archived', false);
        }
        // Die Export-Links reichen die Index-Filter weiter — tag ist dort ein
        // Sqid; integer() ergäbe 0 und der Export ignorierte den Filter still.
        $tagId = \App\Support\Sqid::decodeOrNumeric(\App\Models\Classification\Tag::class, $request->string('tag')->toString());
        if ($tagId !== null && $tagId > 0) {
            $query->whereHas('tags', fn($q) => $q->where('tags.id', $tagId));
        }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->search($q);
        }

        return $query;
    }
}
