{{--
  Created on   : Fri Aug 28 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : unit_editor.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Autorenwerkzeug einer Lerneinheit (Feature 149, MVP-736): Inhaltsblöcke
  anlegen, sortieren, entfernen. Blöcke sind strukturiert, nicht freies
  HTML — Text bleibt Text. Einbettungen brauchen einen freigegebenen Host
  (CSP `frame-src`), sonst würde der Kurs sie still blockieren.
--}}
@extends('layouts.app')
@section('title', $unit->title)
@section('nav-title', $unit->title)
@section('content')
<x-page-shell>
    <x-slot:toolbar>
        <x-page-toolbar :subtitle="$course->title" :badge="$unit->kind->label()" badgeTone="info"
                        :back="route('learning.courses.show', $course)" :back-label="__('learning.action.back_to_course')">
        </x-page-toolbar>
    </x-slot:toolbar>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-card>
                <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                    <x-icon name="view_agenda" class="text-muted" /> {{ __('learning.field.blocks') }}
                </h3>

                @forelse ($blocks as $index => $block)
                    @php $kind = \App\Enums\Learning\LearningBlockKind::tryFrom($block['type'] ?? ''); @endphp
                    <div class="mb-3 rounded-box border border-base-300 p-3">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="flex items-center gap-2 text-sm font-medium">
                                <x-icon :name="$kind?->icon() ?? 'help'" class="text-muted" />
                                {{ $kind?->label() ?? ($block['type'] ?? '?') }}
                            </div>
                            <div class="flex gap-1">
                                <form method="POST" action="{{ route('learning.courses.units.blocks.move', [$course, $unit, $index]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="up">
                                    <x-icon-btn icon="arrow_upward" tone="ghost" size="xs" type="submit"
                                                :label="__('learning.action.move_up')" :disabled="$index === 0" />
                                </form>
                                <form method="POST" action="{{ route('learning.courses.units.blocks.move', [$course, $unit, $index]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="down">
                                    <x-icon-btn icon="arrow_downward" tone="ghost" size="xs" type="submit"
                                                :label="__('learning.action.move_down')" :disabled="$index === count($blocks) - 1" />
                                </form>
                                <form method="POST" action="{{ route('learning.courses.units.blocks.destroy', [$course, $unit, $index]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-icon-btn icon="delete" tone="ghost" size="xs" type="submit"
                                                :label="__('learning.action.remove_block')" />
                                </form>
                            </div>
                        </div>

                        {{-- Vorschau mit demselben Bauteil wie der Kurs: sonst
                             sähe der Stoff beim Schreiben anders aus als beim Lernen. --}}
                        @include('learning._blocks', [
                            'blocks' => [$block],
                            'mediaUrl' => fn (int $id): ?string => ($a = $unit->attachments->firstWhere('id', $id))
                                ? route('learning.courses.units.media', [$course->sqid, $unit->sqid, $a->sqid])
                                : null,
                        ])
                    </div>
                @empty
                    <x-empty-state icon="view_agenda" :title="__('learning.empty.blocks')" compact />
                @endforelse
            </x-card>

            <x-card>
                <h3 class="mb-3 flex items-center gap-2 text-sm font-semibold">
                    <x-icon name="add_box" class="text-muted" /> {{ __('learning.action.add_block') }}
                </h3>
                <form method="POST" action="{{ route('learning.courses.units.blocks.store', [$course, $unit]) }}"
                      enctype="multipart/form-data">
                    @csrf
                    <x-form-group :legend="__('learning.field.block')" icon="add_box" tone="primary" cols="2">
                        <x-select-field name="type" :label="__('learning.field.block_kind')" required>
                            @foreach (\App\Enums\Learning\LearningBlockKind::cases() as $case)
                                <option value="{{ $case->value }}" @selected(old('type', 'text') === $case->value)>{{ $case->label() }}</option>
                            @endforeach
                        </x-select-field>
                        <x-select-field name="tone" :label="__('learning.field.block_tone')">
                            <option value="">–</option>
                            @foreach (['info', 'warning', 'success', 'error'] as $tone)
                                <option value="{{ $tone }}" @selected(old('tone') === $tone)>{{ $tone }}</option>
                            @endforeach
                        </x-select-field>
                        <x-textarea-field name="text" :label="__('learning.field.block_text')" rows="4" span="2" maxlength="5000"
                                          :hint="__('learning.help.block_text')" :value="old('text')" />
                        <x-textarea-field name="items" :label="__('learning.field.block_items')" rows="3" span="2" maxlength="5000"
                                          :hint="__('learning.help.block_items')" :value="old('items')" />
                        <x-input-field name="url" type="url" :label="__('learning.field.block_url')" maxlength="2000" :value="old('url')" />
                        <x-input-field name="caption" :label="__('learning.field.block_caption')" maxlength="255" :value="old('caption')" />
                        <x-input-field name="alt" :label="__('learning.field.block_alt')" maxlength="255" :value="old('alt')"
                                       :hint="__('learning.help.block_alt')" />
                        <x-input-field name="require_percent" type="number" min="1" max="100"
                                       :label="__('learning.field.block_require_percent')" :value="old('require_percent')"
                                       :hint="__('learning.help.block_require_percent')" />
                        <x-checkbox-field name="autoplay" :label="__('learning.field.block_autoplay')" :hint="__('learning.help.block_autoplay')" :checked="(bool) old('autoplay')" />
                        <x-checkbox-field name="remember_position" :label="__('learning.field.block_remember_position')" :hint="__('learning.help.block_remember_position')" :checked="(bool) old('remember_position')" />
                        {{-- MVP-806: Felder der Blockarten Code, Akkordeon, Tabelle, Frage, Prozedur, Galerie. --}}
                        <x-input-field name="language" :label="__('learning.field.block_language')" maxlength="40" :value="old('language')"
                                       :hint="__('learning.help.block_language')" />
                        <x-select-field name="procedure_template_id" :label="__('learning.field.block_procedure')">
                            <option value="">–</option>
                            @foreach ($procedureTemplates as $template)
                                <option value="{{ $template->sqid }}" @selected(old('procedure_template_id') === $template->sqid)>{{ $template->name }} ({{ $template->code }})</option>
                            @endforeach
                        </x-select-field>
                        <x-textarea-field name="sections" :label="__('learning.field.block_sections')" rows="4" span="2" maxlength="10000"
                                          :hint="__('learning.help.block_sections')" :value="old('sections')" />
                        <x-textarea-field name="rows" :label="__('learning.field.block_table')" rows="4" span="2" maxlength="10000"
                                          :hint="__('learning.help.block_rows', ['rows' => \App\Services\Learning\LearningContentService::TABLE_MAX_ROWS, 'columns' => \App\Services\Learning\LearningContentService::TABLE_MAX_COLUMNS])" :value="old('rows')" />
                        <x-textarea-field name="explanation" :label="__('learning.field.block_explanation')" rows="2" span="2" maxlength="2000"
                                          :hint="__('learning.help.block_explanation')" :value="old('explanation')" />
                        <div class="sm:col-span-2">
                            {{-- Bild, Datei und Video tragen ihre Quelle als Anhang
                                 der Lerneinheit — ohne Upload bleibt der Block leer. --}}
                            <label class="label" for="block-media"><span class="label-text">{{ __('learning.field.block_media') }}</span></label>
                            {{-- Große Dateien gehen in Teilen und setzen nach einem Abbruch fort (MVP-1265). --}}
                            <input type="file" id="block-media" name="media"
                                   data-chunk-upload="{{ route('learning.courses.units.uploads.start', [$course, $unit]) }}"
                                   data-chunk-threshold="{{ min(\App\Services\Attachments\FileAttacher::effectiveMaxKb() * 1024, 4 * 1024 * 1024) }}"
                                   data-chunk-target="media_upload" data-chunk-status="block-media-status"
                                   data-storage-estimate="block-media-estimate"
                                   data-storage-estimate-factor="{{ app(\App\Services\Media\VideoTranscodingService::class)->estimatedBytes(1_000_000_000, array_keys(\App\Services\Media\VideoTranscodingService::VARIANTS)) / 1_000_000_000 }}"
                                   class="file-input file-input-bordered file-input-sm w-full">
                            <input type="hidden" name="media_upload" value="">
                            <p class="mt-1 text-xs text-muted">{{ __('learning.help.block_media', ['mb' => \App\Services\Attachments\FileAttacher::maxMb()]) }}</p>
                            {{-- Feature 150: der Gesamtbedarf muss vor dem Upload sichtbar sein (MVP-1600). --}}
                            <p id="block-media-estimate" class="mt-1 text-xs text-warning" role="status" aria-live="polite" hidden
                               data-template="{{ __('learning.help.block_media_estimate', ['total' => '__T__', 'original' => '__O__']) }}"></p>
                            <p id="block-media-status" class="mt-1 text-xs" role="status" aria-live="polite"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label" for="block-gallery"><span class="label-text">{{ __('learning.field.block_gallery') }}</span></label>
                            <input type="file" id="block-gallery" name="gallery[]" multiple accept="image/*"
                                   aria-describedby="block-gallery-hint"
                                   class="file-input file-input-bordered file-input-sm w-full">
                            <p id="block-gallery-hint" class="mt-1 text-xs text-muted">{{ __('learning.help.block_gallery', ['max' => \App\Services\Learning\LearningContentService::GALLERY_MAX_IMAGES]) }}</p>
                        </div>
                        <x-textarea-field name="alts" :label="__('learning.field.block_alts')" rows="3" span="2" maxlength="3000"
                                          :hint="__('learning.help.block_alts')" :value="old('alts')" />
                    </x-form-group>
                    <div class="mt-3 flex justify-end">
                        <x-icon-btn icon="add" tone="primary" size="sm" type="submit" show-label>{{ __('learning.action.add_block') }}</x-icon-btn>
                    </div>
                </form>
                <p class="mt-2 text-xs text-muted">{{ __('learning.help.block_fields') }}</p>
            </x-card>
        </div>

        <div class="space-y-4">
            <x-card>
                <h3 class="mb-3 text-sm font-semibold">{{ __('learning.field.unit') }}</h3>
                <form method="POST" action="{{ route('learning.courses.units.update', [$course, $unit]) }}">
                    @csrf
                    @method('PUT')
                    <x-form-group :legend="__('learning.field.unit')" icon="playlist_add" tone="primary" cols="1">
                        <x-input-field name="title" :label="__('learning.field.title')" required minlength="2" maxlength="180" :value="old('title', $unit->title)" />
                        <x-input-field name="duration_minutes" type="number" min="1" max="10000" :label="__('learning.field.duration_minutes')" :value="old('duration_minutes', $unit->duration_minutes)" />
                        <x-input-field name="points" type="number" min="0" max="1000" :label="__('learning.field.points')" :value="old('points', $unit->points)" />
                        <x-input-field name="release_after_days" type="number" min="0" max="3650"
                                       :label="__('learning.field.release_after_days')"
                                       :hint="__('learning.help.release_after_days')"
                                       :value="old('release_after_days', $unit->release_rule['after_days'] ?? null)" />
                        <x-input-field name="release_at" type="date" :label="__('learning.field.release_at')"
                                       :hint="__('learning.help.release_at')"
                                       :value="old('release_at', $unit->release_rule['at'] ?? null)" />
                        <x-select-field name="release_after_unit" :label="__('learning.field.release_after_unit')" :hint="__('learning.help.release_after_unit')">
                            <option value="">–</option>
                            @foreach ($otherUnits as $other)
                                <option value="{{ $other->sqid }}" @selected(old('release_after_unit', ($unit->release_rule['after_unit_id'] ?? null) === $other->id ? $other->sqid : null) === $other->sqid)>{{ $other->title }}</option>
                            @endforeach
                        </x-select-field>
                        <x-select-field name="release_after_event" :label="__('learning.field.release_after_event')" :hint="__('learning.help.release_after_event')">
                            <option value="">–</option>
                            @foreach ($otherUnits->where('kind', \App\Enums\Learning\LearningUnitKind::Event) as $other)
                                <option value="{{ $other->sqid }}" @selected(old('release_after_event', ($unit->release_rule['after_event_unit_id'] ?? null) === $other->id ? $other->sqid : null) === $other->sqid)>{{ $other->title }}</option>
                            @endforeach
                        </x-select-field>
                        <x-input-field name="min_seconds" type="number" min="0" max="86400" :label="__('learning.field.min_seconds')"
                                       :hint="__('learning.help.min_seconds')"
                                       :value="old('min_seconds', $unit->minSeconds() ?: null)" />
                        {{-- Verweis je Art (MVP-1600). --}}
                        @if ($unit->kind === \App\Enums\Learning\LearningUnitKind::Procedure)
                            <x-select-field name="procedure_template" :label="__('learning.field.unit_procedure')" :hint="__('learning.help.unit_procedure_link')" required>
                                <option value="">–</option>
                                @foreach ($procedureTemplates as $template)
                                    <option value="{{ $template->sqid }}" @selected(old('procedure_template', $unit->procedureTemplateId() === $template->id ? $template->sqid : null) === $template->sqid)>{{ $template->name }} ({{ $template->code }})</option>
                                @endforeach
                            </x-select-field>
                        @elseif ($unit->kind === \App\Enums\Learning\LearningUnitKind::Survey)
                            <x-select-field name="survey" :label="__('learning.field.unit_survey')" :hint="__('learning.help.unit_survey_link')" required>
                                <option value="">–</option>
                                @foreach ($surveys as $survey)
                                    <option value="{{ $survey->sqid }}" @selected(old('survey', $unit->surveyId() === $survey->id ? $survey->sqid : null) === $survey->sqid)>{{ $survey->title }}</option>
                                @endforeach
                            </x-select-field>
                        @elseif ($unit->kind === \App\Enums\Learning\LearningUnitKind::External)
                            <x-input-field name="external_url" type="url" :label="__('learning.field.unit_external_url')" maxlength="2000" required
                                           :value="old('external_url', $unit->externalUrl())" />
                            <x-checkbox-field name="proof_required" :label="__('learning.field.unit_proof_required')" :hint="__('learning.help.unit_proof_required')"
                                              :checked="(bool) old('proof_required', $unit->requiresProof())" />
                        @endif
                        <x-checkbox-field name="is_mandatory" :label="__('learning.field.is_mandatory')" :checked="(bool) old('is_mandatory', $unit->is_mandatory)" />
                        <x-checkbox-field name="is_preview" :label="__('learning.field.is_preview')" :hint="__('learning.help.is_preview')" :checked="(bool) old('is_preview', $unit->is_preview)" />
                    </x-form-group>
                    <div class="mt-3 flex justify-end">
                        <x-icon-btn icon="save" tone="primary" size="sm" type="submit" show-label>{{ __('learning.action.save') }}</x-icon-btn>
                    </div>
                </form>
            </x-card>

            @php
                $videos = $unit->attachments->filter(fn ($a) => $a->media_state !== null);
            @endphp
            @if ($videos->isNotEmpty())
                {{-- Videos (Feature 150): Verarbeitungsstand und Untertitel.
                     Untertitel sind beim Verkauf an Verbraucher Pflicht
                     (WCAG 1.2.2), und eine maschinelle Spur zählt erst nach
                     Durchsicht — deshalb Upload von Hand. --}}
                <x-card>
                    <h3 class="mb-2 text-sm font-semibold">{{ __('media.section') }}</h3>

                    @foreach ($videos as $video)
                        <div class="mb-3 rounded-box border border-base-300 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="truncate text-sm">{{ $video->original_name }}</span>
                                <x-status-badge :tone="$video->media_state->tone()" size="sm">
                                    {{ $video->media_state->label() }}
                                </x-status-badge>
                            </div>

                            @if ($video->media_error)
                                <p class="mt-1 text-xs text-error">{{ $video->media_error }}</p>
                            @endif

                            @if ($video->media_duration_seconds)
                                <p class="mt-1 text-xs text-muted">
                                    {{ __('media.field.duration') }}: {{ gmdate('i:s', $video->media_duration_seconds) }}
                                    @if ($video->media_height) · {{ $video->media_width }}×{{ $video->media_height }} @endif
                                </p>
                            @endif

                            <form method="POST" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-end gap-2"
                                  action="{{ route('learning.courses.units.subtitles.store', [$course->sqid, $unit->sqid, $video->sqid]) }}">
                                @csrf
                                <div>
                                    <label class="label" for="vtt-locale-{{ $video->id }}"><span class="label-text">{{ __('learning.field.locale') }}</span></label>
                                    <select class="select select-bordered select-sm" id="vtt-locale-{{ $video->id }}" name="locale" required>
                                        @foreach ((array) config('app.available_locales', ['de']) as $available)
                                            <option value="{{ $available }}">{{ strtoupper($available) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="grow">
                                    <label class="label" for="vtt-file-{{ $video->id }}"><span class="label-text">{{ __('media.field.subtitles') }}</span></label>
                                    <input type="file" id="vtt-file-{{ $video->id }}" name="vtt" accept=".vtt,text/vtt" required
                                           class="file-input file-input-bordered file-input-sm w-full">
                                </div>
                                <x-icon-btn icon="subtitles" tone="primary" size="sm" type="submit"
                                            :label="__('media.field.subtitles')" />
                            </form>
                            <p class="mt-1 text-xs text-muted">{{ __('media.help.subtitle_upload') }}</p>

                            @if ($canTranscribe)
                                {{-- Maschinelle Spur (Feature 150): Whisper läuft
                                     lokal auf demselben Server — es verlässt kein
                                     Byte das Haus. Das Ergebnis ist ein Entwurf. --}}
                                <form method="POST" class="mt-2 flex flex-wrap items-end gap-2"
                                      action="{{ route('learning.courses.units.subtitles.transcribe', [$course->sqid, $unit->sqid, $video->sqid]) }}">
                                    @csrf
                                    <div>
                                        <label class="label" for="auto-locale-{{ $video->id }}"><span class="label-text">{{ __('media.field.transcribe_locale') }}</span></label>
                                        <select class="select select-bordered select-sm" id="auto-locale-{{ $video->id }}" name="locale" required>
                                            @foreach ((array) config('app.available_locales', ['de']) as $available)
                                                <option value="{{ $available }}">{{ strtoupper($available) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <x-icon-btn icon="auto_awesome" tone="ghost" size="sm" type="submit" show-label
                                                :label="__('media.action.transcribe')" />
                                </form>
                                <p class="mt-1 text-xs text-muted">{{ __('media.help.transcribe') }}</p>
                            @endif

                            @php($tracks = ($subtitles[$video->id] ?? collect()))
                            @if ($tracks->isNotEmpty())
                                <ul class="mt-3 space-y-1">
                                    @foreach ($tracks as $track)
                                        <li class="flex flex-wrap items-center gap-2 rounded-box bg-base-200 px-2 py-1">
                                            <span class="font-mono text-xs">{{ strtoupper((string) $track->locale) }}</span>
                                            <x-status-badge :tone="$track->source->tone()" size="sm">{{ $track->source->label() }}</x-status-badge>
                                            @if ($track->awaitsReview())
                                                <span class="text-xs text-warning">{{ __('media.label.awaits_review') }}</span>
                                            @elseif ($track->reviewed_at)
                                                <span class="text-xs text-muted">{{ __('media.label.reviewed_on', ['date' => $track->reviewed_at->orgTz()->isoFormat('L')]) }}</span>
                                            @endif
                                            <span class="grow"></span>
                                            @if ($track->awaitsReview())
                                                <form method="POST" action="{{ route('learning.courses.units.subtitles.review', [$course->sqid, $unit->sqid, $track->sqid]) }}">
                                                    @csrf
                                                    <x-icon-btn icon="done" tone="ghost" size="xs" type="submit"
                                                                :label="__('media.action.mark_reviewed')" />
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('learning.courses.units.subtitles.destroy', [$course->sqid, $unit->sqid, $track->sqid]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <x-icon-btn icon="delete" tone="ghost" size="xs" type="submit"
                                                            :label="__('media.action.remove_subtitle')" />
                                            </form>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </x-card>
            @endif

            @if ($unit->kind === \App\Enums\Learning\LearningUnitKind::Scorm)
                {{-- SCORM-Paket (MVP-743). Der Import entpackt geprüft: keine
                     ausführbaren Dateien, kein Pfad-Ausbruch, Größen-Deckel. --}}
                <x-card>
                    <h3 class="mb-2 text-sm font-semibold">{{ __('learning.field.scorm_package') }}</h3>

                    @if ($unit->scormPackage)
                        <x-detail-grid>
                            <x-detail-grid.row :label="__('learning.field.title')">{{ $unit->scormPackage->title }}</x-detail-grid.row>
                            <x-detail-grid.row :label="__('learning.field.scorm_version')">{{ $unit->scormPackage->version }}</x-detail-grid.row>
                            <x-detail-grid.row :label="__('learning.field.scorm_launch')"><span class="font-mono text-xs">{{ $unit->scormPackage->launch_href }}</span></x-detail-grid.row>
                            <x-detail-grid.row :label="__('learning.field.scorm_files')">{{ $unit->scormPackage->file_count }}</x-detail-grid.row>
                        </x-detail-grid>
                    @else
                        <x-empty-state icon="inventory_2" :message="__('learning.help.scorm_empty')" compact />
                    @endif

                    <form method="POST" action="{{ route('learning.courses.units.scorm.import', [$course, $unit]) }}"
                          enctype="multipart/form-data" class="mt-3">
                        @csrf
                        <label class="label" for="scorm-package"><span class="label-text">{{ __('learning.field.scorm_upload') }}</span></label>
                        <input type="file" id="scorm-package" name="package" required accept=".zip,application/zip"
                               class="file-input file-input-bordered file-input-sm w-full">
                        <p class="mt-1 text-xs text-muted">{{ __('learning.help.scorm_upload') }}</p>
                        <div class="mt-2 flex justify-end">
                            <x-icon-btn icon="upload_file" tone="primary" size="sm" type="submit" show-label>{{ __('learning.action.import_scorm') }}</x-icon-btn>
                        </div>
                    </form>
                </x-card>
            @endif

            @if ($unit->kind === \App\Enums\Learning\LearningUnitKind::Cmi5)
                {{-- cmi5-Kurs (Feature 149): ZIP mit cmi5.xml oder einzelne cmi5.xml
                     mit externen AUs. Die Aktivitäts-IDs vergibt das LMS. --}}
                <x-card>
                    <h3 class="mb-2 text-sm font-semibold">{{ __('learning.field.cmi5_course') }}</h3>

                    @if ($unit->cmi5Package)
                        <x-detail-grid>
                            <x-detail-grid.row :label="__('learning.field.title')">{{ $unit->cmi5Package->title }}</x-detail-grid.row>
                            <x-detail-grid.row :label="__('learning.field.cmi5_units')">
                                <ul class="space-y-1">
                                    @foreach ($unit->cmi5Package->units as $au)
                                        <li>
                                            <span>{{ $au->title }}</span>
                                            <span class="font-mono text-xs text-muted">· {{ __('learning.field.cmi5_move_on') }} {{ $au->move_on }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </x-detail-grid.row>
                            <x-detail-grid.row :label="__('learning.field.scorm_files')">{{ $unit->cmi5Package->file_count }}</x-detail-grid.row>
                        </x-detail-grid>
                    @else
                        <x-empty-state icon="inventory_2" :message="__('learning.help.cmi5_empty')" compact />
                    @endif

                    <form method="POST" action="{{ route('learning.courses.units.cmi5.import', [$course, $unit]) }}"
                          enctype="multipart/form-data" class="mt-3">
                        @csrf
                        <label class="label" for="cmi5-package"><span class="label-text">{{ __('learning.field.cmi5_upload') }}</span></label>
                        <input type="file" id="cmi5-package" name="package" required accept=".zip,.xml,application/zip,application/xml,text/xml"
                               class="file-input file-input-bordered file-input-sm w-full">
                        <p class="mt-1 text-xs text-muted">{{ __('learning.help.cmi5_upload') }}</p>
                        <div class="mt-2 flex justify-end">
                            <x-icon-btn icon="upload_file" tone="primary" size="sm" type="submit" show-label>{{ __('learning.action.import_cmi5') }}</x-icon-btn>
                        </div>
                    </form>
                </x-card>
            @endif

            @if ($unit->kind === \App\Enums\Learning\LearningUnitKind::Lti)
                {{-- LTI-Einheit (Feature 149): Inhalt aus einem registrierten Tool. Ohne
                     Ergebnisrückmeldung (AGS) bestätigen Lernende die Einheit selbst. --}}
                <x-card>
                    <h3 class="mb-2 text-sm font-semibold">{{ __('learning.field.lti_link') }}</h3>

                    @if ($unit->ltiLink)
                        <x-detail-grid>
                            <x-detail-grid.row :label="__('learning.field.lti_tool')">{{ $unit->ltiLink->tool?->name }}</x-detail-grid.row>
                            <x-detail-grid.row :label="__('learning.field.lti_title')">{{ $unit->ltiLink->title ?? '–' }}</x-detail-grid.row>
                            <x-detail-grid.row :label="__('learning.field.lti_url')"><span class="break-all font-mono text-xs">{{ $unit->ltiLink->url ?? $unit->ltiLink->tool?->launch_url }}</span></x-detail-grid.row>
                        </x-detail-grid>
                        <form method="POST" action="{{ route('learning.courses.units.lti.destroy', [$course, $unit]) }}" class="mt-2 flex justify-end">
                            @csrf
                            @method('DELETE')
                            <x-icon-btn icon="link_off" tone="error" size="sm" type="submit" show-label>{{ __('learning.action.lti_unlink') }}</x-icon-btn>
                        </form>
                    @else
                        <x-empty-state icon="link_off" :message="__('learning.help.lti_empty')" compact />
                    @endif

                    @if ($ltiTools->isEmpty())
                        <p class="mt-3 text-sm text-muted">{{ __('learning.help.lti_no_tools') }}</p>
                    @else
                        <form method="POST" action="{{ route('learning.courses.units.lti.deep-linking', [$course, $unit]) }}" class="mt-3">
                            @csrf
                            <x-select-field name="tool" id="lti-select-tool" :label="__('learning.field.lti_tool')" :hint="__('learning.help.lti_deep_linking')" required>
                                @foreach ($ltiTools as $ltiTool)
                                    <option value="{{ $ltiTool->sqid }}" @selected($unit->ltiLink?->learning_lti_tool_id === $ltiTool->id)>{{ $ltiTool->name }}</option>
                                @endforeach
                            </x-select-field>
                            <div class="mt-2 flex justify-end">
                                <x-icon-btn icon="travel_explore" tone="primary" size="sm" type="submit" show-label>{{ __('learning.action.lti_select') }}</x-icon-btn>
                            </div>
                        </form>

                        <form method="POST" action="{{ route('learning.courses.units.lti.store', [$course, $unit]) }}" class="mt-4 space-y-2">
                            @csrf
                            <x-select-field name="tool" id="lti-manual-tool" :label="__('learning.field.lti_tool')" required>
                                @foreach ($ltiTools as $ltiTool)
                                    <option value="{{ $ltiTool->sqid }}" @selected($unit->ltiLink?->learning_lti_tool_id === $ltiTool->id)>{{ $ltiTool->name }}</option>
                                @endforeach
                            </x-select-field>
                            <x-input-field name="title" id="lti-manual-title" :label="__('learning.field.lti_title')" maxlength="255" :value="old('title', $unit->ltiLink?->title)" />
                            <x-input-field name="url" id="lti-manual-url" type="url" :label="__('learning.field.lti_url')" :hint="__('learning.help.lti_manual')" maxlength="2000" :value="old('url', $unit->ltiLink?->url)" />
                            <x-textarea-field name="custom" id="lti-manual-custom" :label="__('learning.field.lti_custom')" :hint="__('learning.help.lti_custom')" rows="3" maxlength="5000" :value="old('custom', $ltiCustom)" />
                            <div class="flex justify-end">
                                <x-icon-btn icon="link" tone="primary" size="sm" type="submit" show-label>{{ __('learning.action.lti_link') }}</x-icon-btn>
                            </div>
                        </form>
                    @endif
                </x-card>
            @endif

            <x-card>
                <h3 class="mb-2 text-sm font-semibold">{{ __('learning.field.embed_hosts') }}</h3>
                @if ($allowedHosts === [])
                    <x-empty-state icon="public_off" :message="__('learning.help.embed_hosts_empty')" compact />
                @else
                    <ul class="list-disc pl-5 text-sm text-base-content/80">
                        @foreach ($allowedHosts as $host)
                            <li class="font-mono">{{ $host }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>
    </div>
</x-page-shell>
@endsection
