{{--
  Created on   : Sat Jul 11 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : editor.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
@extends('layouts.app')
@section('title', __('document_design.editor.title', ['name' => $profile->name]))
@section('nav-title', __('document_design.editor.title', ['name' => $profile->name]))

@section('content')
@php
    /** @var \App\Models\DocumentDesign\DocumentRenderProfile $profile */
    /** @var \App\Models\DocumentDesign\DocumentRenderProfileVersion $version */
    $editorConfig = [
        'saveUrl' => route('admin.document-design.draft.update', $profile->sqid),
        'layout' => $version->layout,
        'blocks' => $version->block_rules,
        'tableStyle' => $version->table_style,
        'preflight' => $preflight,
        'editable' => $isDraft && $canManage,
        'canInherit' => $canInherit,
        'overrideSections' => $version->override_sections,
        'contentTexts' => $version->content_texts,
        'blockLabels' => collect(\App\Enums\DocumentDesign\InformationBlock::cases())
            ->mapWithKeys(fn ($block) => [$block->value => $block->label()])->all(),
        'previewUrl' => route('admin.document-design.preview-pdf', $profile->sqid),
        'pageW' => $pageFormat->widthMm(),
        'pageH' => $pageFormat->heightMm(),
        // Live-Vorschau der Firmenbogen-Auswahl (sqid → Vorschau-URL).
        'assets' => ['first' => $version->firstAsset?->sqid, 'following' => $version->followingAsset?->sqid],
        'assetPreviews' => $assetPreviews,
        // Name des Basisprofils NICHT in den Alpine-Ausdruck interpolieren:
        // der HTML-Parser dekodiert &#039; zurück, bevor Alpine den Ausdruck
        // liest (Sicherheitsaudit 2026-09-17, alpine-1).
        'baseName' => $baseName ?? null,
    ];
    $blockCases = \App\Enums\DocumentDesign\InformationBlock::cases();
    $stateCases = \App\Enums\DocumentDesign\InformationBlockState::cases();
@endphp

<x-page-shell>
    <div class="space-y-4" x-data="designEditor" data-config="{{ json_encode($editorConfig) }}"
         @pointermove.window="onPointerMove($event)" @pointerup.window="endDrag()" @keydown.window="nudge($event)">

        {{-- Kopf: Versionsstand + Aktionen --}}
        <x-card>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="flex items-center gap-2 font-['Space_Grotesk'] text-lg font-semibold">
                        {{ $profile->name }}
                        <x-status-badge>{{ $pageFormat->label() }}</x-status-badge>
                        @if ($profile->is_default)
                            <x-status-badge tone="primary">{{ __('document_design.profile.base_badge') }}</x-status-badge>
                        @elseif ($canInherit && $version->override_sections !== null)
                            <x-status-badge tone="info">{{ __('document_design.editor.inherits_badge') }}</x-status-badge>
                        @endif
                    </h1>
                    <p class="text-sm text-muted">
                        {{ __('document_design.editor.version_line', ['v' => $version->version, 'status' => $isDraft ? __('Entwurf') : __('Aktiv')]) }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    {{-- Vollaudit 2026-07 (N3): x-page-shell hat keinen actions-Slot —
                         der Zurück-Link gehört in die Kopf-Karte. --}}
                    <x-button :href="route('admin.document-design.index')" tone="ghost">{{ __('Zurück zur Übersicht') }}</x-button>
                    <span class="text-xs text-muted" x-show="dirty">{{ __('document_design.editor.unsaved') }}</span>
                    <template x-if="message && message.tone === 'error'">
                        <x-status-badge tone="error" x-text="message.text"></x-status-badge>
                    </template>
                    @if ($isDraft && $canManage)
                        <x-button @click="save()" ::disabled="saving">
                            {{ __('document_design.editor.save_draft') }}
                        </x-button>
                        <x-action-form :action="route('admin.document-design.activate', $profile->sqid)" method="POST"
                              :confirm="($preflight['warnings'] ?? []) !== []
                                  ? __('document_design.editor.activate_confirm_warnings', ['n' => count($preflight['warnings'])])
                                  : __('document_design.editor.activate_confirm')"
                              :confirm-label="__('document_design.editor.activate')">
                            @if (($preflight['warnings'] ?? []) !== [])
                                {{-- Feinschliff: Warnungen werden mit der Dialog-Bestätigung bewusst quittiert. --}}
                                <input type="hidden" name="confirm_warnings" value="1">
                            @endif
                            <x-button type="submit" tone="success">{{ __('document_design.editor.activate') }}</x-button>
                        </x-action-form>
                    @elseif ($canManage)
                        <x-action-form :action="route('admin.document-design.draft.new', $profile->sqid)" method="POST">
                            <input type="hidden" name="source" value="{{ $version->sqid }}">
                            <x-button type="submit">{{ __('document_design.editor.new_draft') }}</x-button>
                        </x-action-form>
                    @endif
                </div>
            </div>
        </x-card>

        {{-- Preflight-Ergebnis --}}
        <x-card x-show="preflight.errors.length || preflight.warnings.length" x-cloak>
            <h2 class="mb-2 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.preflight') }}</h2>
            <ul class="space-y-1 text-sm">
                <template x-for="issue in preflight.errors" :key="issue.code + (issue.block || '') + (issue.page || '')">
                    <li class="flex items-start gap-2"><x-status-badge tone="error" size="xs" class="mt-1" /><span x-text="issue.message"></span></li>
                </template>
                <template x-for="issue in preflight.warnings" :key="'w' + issue.code + (issue.block || '') + (issue.page || '')">
                    <li class="flex items-start gap-2"><x-status-badge tone="warning" size="xs" class="mt-1" /><span x-text="issue.message"></span></li>
                </template>
            </ul>
        </x-card>

        <div class="grid gap-4 lg:grid-cols-2">
            {{-- Visuelle A4-Vorschau --}}
            <x-card>
                <div class="mb-2 flex items-center justify-between">
                    <h2 class="font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.preview_heading') }}</h2>
                    <div class="join">
                        <x-button tone="plain" size="xs" class="join-item" ::class="page === 'first' ? 'btn-primary' : 'btn-ghost'" @click="page = 'first'">{{ __('Erste Seite') }}</x-button>
                        <x-button tone="plain" size="xs" class="join-item" ::class="page === 'following' ? 'btn-primary' : 'btn-ghost'" @click="page = 'following'">{{ __('Folgeseiten') }}</x-button>
                    </div>
                </div>
                <p class="mb-2 text-xs text-muted">{{ __('document_design.editor.preview_hint') }}</p>

                <div data-page-canvas
                     class="relative mx-auto w-full max-w-105 border border-base-300 bg-white shadow-sm select-none"
                     style="aspect-ratio: {{ $pageFormat->widthMm() }} / {{ $pageFormat->heightMm() }};"
                     role="application" aria-label="{{ __('document_design.editor.preview_heading') }}">
                    {{-- Firmenbogen-Hintergrund: folgt live der Auswahl unter „Aussehen" --}}
                    <template x-if="page === 'first' && assetPreviewSrc('first')">
                        <img :src="assetPreviewSrc('first')" class="absolute inset-0 h-full w-full object-fill" alt="">
                    </template>
                    <template x-if="page === 'following' && assetPreviewSrc('following')">
                        <img :src="assetPreviewSrc('following')" class="absolute inset-0 h-full w-full object-fill" alt="">
                    </template>

                    {{-- Inhaltsbereich --}}
                    <div class="absolute border-2 border-primary/70 bg-primary/5 cursor-move focus:outline-2"
                         :style="styleFor('content')"
                         :class="isSelected('content') ? 'ring-2 ring-primary' : ''"
                         tabindex="0" role="button"
                         aria-label="{{ __('document_design.editor.region.content') }}"
                         @pointerdown="startDrag($event, 'content')"
                         @focus="select('content')">
                        <span class="absolute left-1 top-0 text-[10px] text-primary/80">{{ __('document_design.editor.region.content') }}</span>
                        <span class="absolute bottom-0 right-0 h-3 w-3 cursor-nwse-resize bg-primary/70"
                              @pointerdown.stop="startDrag($event, 'content', null, 'resize')"></span>
                    </div>

                    {{-- Adressfenster + Absenderzeile (nur erste Seite) --}}
                    <template x-if="page === 'first' && layout.address_window">
                        <div class="absolute border-2 border-info/70 bg-info/10 cursor-move"
                             :style="styleFor('address_window')"
                             :class="isSelected('address_window') ? 'ring-2 ring-info' : ''"
                             tabindex="0" role="button"
                             aria-label="{{ __('document_design.editor.region.address') }}"
                             @pointerdown="startDrag($event, 'address_window')"
                             @focus="select('address_window')">
                            <span class="absolute left-1 top-0 text-[10px] text-info/80">{{ __('document_design.editor.region.address') }}</span>
                            <span class="absolute bottom-0 right-0 h-3 w-3 cursor-nwse-resize bg-info/70"
                                  @pointerdown.stop="startDrag($event, 'address_window', null, 'resize')"></span>
                        </div>
                    </template>
                    <template x-if="page === 'first' && layout.sender_line">
                        <div class="absolute border border-dashed border-info/70 cursor-move"
                             :style="styleFor('sender_line')"
                             :class="isSelected('sender_line') ? 'ring-2 ring-info' : ''"
                             tabindex="0" role="button"
                             aria-label="{{ __('document_design.editor.region.sender') }}"
                             @pointerdown="startDrag($event, 'sender_line')"
                             @focus="select('sender_line')">
                            <span class="absolute left-1 top-0 text-[10px] text-info/80">{{ __('document_design.editor.region.sender') }}</span>
                        </div>
                    </template>

                    {{-- Sperrflächen --}}
                    <template x-for="(area, index) in layout.blocked_areas" :key="index">
                        <div x-show="blockedVisible(area)"
                             class="absolute border-2 border-error/70 bg-error/10 cursor-move"
                             :style="styleFor('blocked', index)"
                             :class="isSelected('blocked', index) ? 'ring-2 ring-error' : ''"
                             tabindex="0" role="button"
                             aria-label="{{ __('document_design.editor.region.blocked') }}"
                             @pointerdown="startDrag($event, 'blocked', index)"
                             @focus="select('blocked', index)">
                            <span class="absolute left-1 top-0 text-[10px] text-error/80" x-text="area.label || '{{ __('document_design.editor.region.blocked') }}'"></span>
                            <span class="absolute bottom-0 right-0 h-3 w-3 cursor-nwse-resize bg-error/70"
                                  @pointerdown.stop="startDrag($event, 'blocked', index, 'resize')"></span>
                        </div>
                    </template>
                </div>

                {{-- Eingebettete PDF-Vorschau (#83): dieselbe Render-Pipeline
                     wie die finale Ausgabe, Art und Beispieldaten umschaltbar. --}}
                <x-card class="mt-4">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.pdf_preview_heading') }}</h2>
                        <div class="flex flex-wrap items-center gap-2">
                            <select class="select select-bordered select-xs" x-model="previewKind" aria-label="{{ __('Dokumentart') }}">
                                @foreach ($kinds as $kind)
                                    @if ($kind->isBrandable())
                                        <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                                    @endif
                                @endforeach
                            </select>
                            <select class="select select-bordered select-xs" x-model="previewScenario" aria-label="{{ __('Beispieldaten') }}">
                                @foreach ($scenarios as $scenario)
                                    <option value="{{ $scenario }}">{{ \App\Services\DocumentDesign\SampleDocumentService::scenarioLabel($scenario) }}</option>
                                @endforeach
                            </select>
                            <x-button tone="outline" size="xs" @click="reloadPreview()">{{ __('document_design.editor.pdf_preview_reload') }}</x-button>
                        </div>
                    </div>
                    <p class="mb-2 text-xs text-muted">{{ __('document_design.editor.pdf_preview_hint') }}</p>
                    {{-- Feinschliff: effektive Vererbungsquelle + Briefbogen-Blöcke direkt an der Vorschau. --}}
                    @if ($canInherit)
                        <p class="mb-1 text-xs" x-show="inheritEnabled" x-cloak>
                            <x-status-badge tone="info" size="xs" class="align-middle">{{ __('document_design.editor.inherits_badge') }}</x-status-badge>
                            <span x-text="inheritanceSummary"></span>
                        </p>
                    @endif
                    <p class="mb-2 text-xs text-warning" x-show="letterheadBlockLabels().length" x-cloak>
                        {{ __('document_design.editor.letterhead_blocks_note') }}
                        <span x-text="letterheadBlockLabels().join(', ')"></span>
                    </p>
                    <iframe data-design-preview title="{{ __('document_design.editor.pdf_preview_heading') }}"
                            class="h-160 w-full rounded border border-base-300 bg-white"></iframe>
                </x-card>
            </x-card>

            {{-- Numerische Millimeterwerte + Optionen --}}
            <div class="space-y-4">
                {{-- Vererbung vom CI-Basisdesign (#83) --}}
                @if ($canInherit)
                    <x-card>
                        <h2 class="mb-1 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.inherit_heading') }}</h2>
                        <p class="mb-2 text-xs text-muted">{{ __('document_design.editor.inherit_hint', ['base' => $baseName]) }}</p>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" class="checkbox checkbox-sm" x-model="inheritEnabled" @change="markDirty()" :disabled="!editable">
                            {{ __('document_design.editor.inherit_toggle', ['base' => $baseName]) }}
                        </label>
                        <div class="mt-2 space-y-1" x-show="inheritEnabled" x-cloak>
                            @foreach ([
                                'margins' => __('document_design.editor.section_margins'),
                                'address' => __('document_design.editor.section_address'),
                                'blocked_areas' => __('document_design.editor.section_blocked'),
                                'footer' => __('document_design.editor.section_footer'),
                                'typography' => __('document_design.editor.section_typography'),
                                'assets' => __('document_design.editor.section_assets'),
                                'block_rules' => __('document_design.editor.section_blocks'),
                                'table_style' => __('document_design.editor.section_table'),
                                'content_texts' => __('document_design.editor.section_texts'),
                            ] as $section => $label)
                                <div class="flex items-center justify-between gap-2 text-sm">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" class="checkbox checkbox-xs" x-model="overrides.{{ $section }}" @change="markDirty()" :disabled="!editable">
                                        {{ $label }}
                                    </label>
                                    <x-status-badge tone="plain" size="xs" ::class="overrides.{{ $section }} ? 'badge-warning' : 'badge-ghost'"
                                          x-text="overrides.{{ $section }} ? '{{ __('document_design.editor.overridden') }}' : '{{ __('document_design.editor.inherited') }}'"></x-status-badge>
                                </div>
                            @endforeach
                            <p class="text-xs text-muted">{{ __('document_design.editor.inherit_reset_hint') }}</p>
                        </div>
                    </x-card>
                @endif
                {{-- Reiter: Aussehen | Layout | Inhalte | Freigabe --}}
                <div role="tablist" class="tabs tabs-box tabs-sm" aria-label="{{ __('document_design.editor.tabs_label') }}">
                    @foreach (['appearance' => 'tab_appearance', 'layout' => 'tab_layout', 'content' => 'tab_content', 'release' => 'tab_release'] as $tabKey => $tabLabel)
                        <button type="button" role="tab" class="tab"
                                :class="tab === '{{ $tabKey }}' ? 'tab-active' : ''"
                                :aria-selected="tab === '{{ $tabKey }}' ? 'true' : 'false'"
                                @click="setTab('{{ $tabKey }}')">{{ __('document_design.editor.' . $tabLabel) }}</button>
                    @endforeach
                </div>

                <div class="space-y-4" x-show="tab === 'appearance'">
                    {{-- Firmenbogen-Zuordnung: Auswahl wirkt sofort auf den Canvas, gespeichert mit dem Entwurf --}}
                    <x-card>
                        <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.assets_heading') }}</h2>
                            <x-icon-btn icon="wallpaper" tone="ghost" size="xs" :href="route('admin.document-design.index')" show-label>{{ __('document_design.editor.manage_assets') }}</x-icon-btn>
                        </div>
                        <p class="mb-2 text-xs text-muted">{{ __('document_design.editor.assets_hint') }}</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ([['first', __('Erste Seite'), $assetsFirst, $version->firstAsset], ['following', __('Folgeseiten'), $assetsFollowing, $version->followingAsset]] as [$role, $roleLabel, $options, $current])
                                <label class="form-control">
                                    <span class="label-text text-sm">{{ $roleLabel }}</span>
                                    <select class="select select-bordered select-sm" x-model="assets.{{ $role }}" @change="markDirty()" :disabled="!editable">
                                        <option value="">{{ __('document_design.editor.no_letterhead') }}</option>
                                        @foreach ($options as $asset)
                                            <option value="{{ $asset->sqid }}">{{ $asset->name }}</option>
                                        @endforeach
                                        @if ($current && ! $options->contains('id', $current->id))
                                            <option value="{{ $current->sqid }}">{{ $current->name }}</option>
                                        @endif
                                    </select>
                                </label>
                            @endforeach
                        </div>
                    </x-card>

                    {{-- Tabellenstil --}}
                    <x-card>
                        <h2 class="mb-2 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.table_heading') }}</h2>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.table_preset') }}</span>
                                <select class="select select-bordered select-sm" x-model="tableStyle.preset" @change="markDirty()" :disabled="!editable">
                                    @foreach ($presets as $preset)
                                        <option value="{{ $preset->value }}">{{ $preset->label() }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="flex items-center gap-2 text-sm sm:col-span-2" title="{{ __('document_design.editor.use_brand_colors_hint') }}">
                                <input type="checkbox" class="checkbox checkbox-sm" x-model="tableStyle.use_brand_colors" @change="markDirty()" :disabled="!editable">
                                {{ __('document_design.editor.use_brand_colors') }}
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.accent_color') }}</span>
                                <input type="color" class="input input-bordered input-sm w-full"
                                       x-model="tableStyle.overrides.accent_color" @change="markDirty()" :disabled="!editable || tableStyle.use_brand_colors">
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.header_fill') }}</span>
                                <input type="color" class="input input-bordered input-sm w-full"
                                       x-model="tableStyle.overrides.header_fill" @change="markDirty()" :disabled="!editable || tableStyle.use_brand_colors">
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.font_size') }}</span>
                                <input type="number" min="8" max="14" class="input input-bordered input-sm w-full"
                                       x-model.number="tableStyle.overrides.font_size" @change="markDirty()" :disabled="!editable">
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.grid') }}</span>
                                <select class="select select-bordered select-sm" x-model="tableStyle.overrides.grid" @change="markDirty()" :disabled="!editable">
                                    <option value="horizontal">{{ __('document_design.editor.grid_horizontal') }}</option>
                                    <option value="full">{{ __('document_design.editor.grid_full') }}</option>
                                    <option value="minimal">{{ __('document_design.editor.grid_minimal') }}</option>
                                </select>
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.line_height') }}</span>
                                <input type="number" min="1" max="1.8" step="0.05" class="input input-bordered input-sm w-full"
                                       x-model.number="tableStyle.overrides.line_height" @change="markDirty()" :disabled="!editable">
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.text_color') }}</span>
                                <input type="color" class="input input-bordered input-sm w-full"
                                       x-model="tableStyle.overrides.text_color" @change="markDirty()" :disabled="!editable">
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.header_text_color') }}</span>
                                <input type="color" class="input input-bordered input-sm w-full"
                                       x-model="tableStyle.overrides.header_text_color" @change="markDirty()" :disabled="!editable">
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.zebra_fill') }}</span>
                                <input type="color" class="input input-bordered input-sm w-full"
                                       x-model="tableStyle.overrides.zebra_fill" @change="markDirty()" :disabled="!editable">
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="form-control">
                                    <span class="label-text text-sm">{{ __('document_design.editor.cell_padding_v') }}</span>
                                    <input type="number" min="1" max="10" class="input input-bordered input-sm w-full"
                                           x-model.number="tableStyle.overrides.cell_padding_v" @change="markDirty()" :disabled="!editable">
                                </label>
                                <label class="form-control">
                                    <span class="label-text text-sm">{{ __('document_design.editor.cell_padding_h') }}</span>
                                    <input type="number" min="2" max="12" class="input input-bordered input-sm w-full"
                                           x-model.number="tableStyle.overrides.cell_padding_h" @change="markDirty()" :disabled="!editable">
                                </label>
                            </div>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" class="checkbox checkbox-sm" x-model="tableStyle.overrides.zebra" @change="markDirty()" :disabled="!editable">
                                {{ __('document_design.editor.zebra') }}
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" class="checkbox checkbox-sm" x-model="tableStyle.overrides.repeat_header" @change="markDirty()" :disabled="!editable">
                                {{ __('document_design.editor.repeat_header') }}
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" class="checkbox checkbox-sm" x-model="tableStyle.overrides.highlight_totals" @change="markDirty()" :disabled="!editable">
                                {{ __('document_design.editor.highlight_totals') }}
                            </label>
                        </div>
                    </x-card>

                </div>

                <div class="space-y-4" x-show="tab === 'layout'" x-cloak>
                    <x-card>
                        <h2 class="mb-2 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.margins_heading') }}</h2>
                        @foreach ([['content_first', __('Erste Seite')], ['content_following', __('Folgeseiten')]] as [$key, $label])
                            <fieldset class="mb-3">
                                <legend class="text-sm font-medium">{{ $label }} ({{ __('Ränder in mm') }})</legend>
                                <div class="grid grid-cols-4 gap-2">
                                    @foreach (['top' => __('Oben'), 'right' => __('Rechts'), 'bottom' => __('Unten'), 'left' => __('Links')] as $side => $sideLabel)
                                        <label class="form-control">
                                            <span class="label-text text-xs">{{ $sideLabel }}</span>
                                            <input type="number" step="0.5" min="0" max="297"
                                                   class="input input-bordered input-xs"
                                                   x-model.number="layout.{{ $key }}.{{ $side }}"
                                                   @change="markDirty()"
                                                   :disabled="!editable">
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach

                        <div class="flex flex-wrap gap-2">
                            <x-button tone="outline" size="xs" @click="toggleAddressWindow()" ::disabled="!editable">
                                <span x-text="layout.address_window ? '{{ __('document_design.editor.address_remove') }}' : '{{ __('document_design.editor.address_add') }}'"></span>
                            </x-button>
                            <x-button tone="outline" size="xs" @click="toggleSenderLine()" ::disabled="!editable">
                                <span x-text="layout.sender_line ? '{{ __('document_design.editor.sender_remove') }}' : '{{ __('document_design.editor.sender_add') }}'"></span>
                            </x-button>
                            <x-button tone="outline" size="xs" @click="addBlockedArea()" ::disabled="!editable">{{ __('document_design.editor.blocked_add') }}</x-button>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" class="checkbox checkbox-xs" x-model="layout.footer.page_numbers" @change="markDirty()" :disabled="!editable">
                                {{ __('document_design.editor.page_numbers') }}
                            </label>
                        </div>

                        {{-- Kopf-/Fußzeilen (Feinschliff): kurze per-Seite-Zeilen im Randbereich. --}}
                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            <label class="form-control">
                                <span class="label-text text-xs">{{ __('document_design.editor.header_note') }}</span>
                                <input type="text" maxlength="200" class="input input-bordered input-xs"
                                       x-model="layout.header.note" @change="markDirty()" :disabled="!editable">
                            </label>
                            <label class="form-control">
                                <span class="label-text text-xs">{{ __('document_design.editor.footer_note') }}</span>
                                <input type="text" maxlength="200" class="input input-bordered input-xs"
                                       x-model="layout.footer.note" @change="markDirty()" :disabled="!editable">
                            </label>
                        </div>

                        {{-- Typografie (#83): kuratierte, PDF-fähige Schriften --}}
                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.font_family') }}</span>
                                <select class="select select-bordered select-sm" x-model="layout.typography.font_family" @change="markDirty()" :disabled="!editable">
                                    <option value="">{{ __('document_design.editor.font_default') }}</option>
                                    @foreach (\App\Services\DocumentDesign\RenderProfileService::FONT_FAMILIES as $fontKey => $fontName)
                                        <option value="{{ $fontKey }}">{{ $fontName }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.editor.base_size') }}</span>
                                <input type="number" min="8" max="14" step="0.5" class="input input-bordered input-sm"
                                       x-model.number="layout.typography.base_size_pt" @change="markDirty()" :disabled="!editable">
                            </label>
                        </div>

                        <template x-if="layout.blocked_areas.length">
                            <div class="mt-3 space-y-2">
                                <template x-for="(area, index) in layout.blocked_areas" :key="'row' + index">
                                    <div class="flex flex-wrap items-end gap-2 text-xs">
                                        <input aria-label="{{ __('Bezeichnung') }}" type="text" class="input input-bordered input-xs w-28" x-model="area.label" @change="markDirty()" :disabled="!editable" placeholder="{{ __('Bezeichnung') }}">
                                        <select class="select select-bordered select-xs" x-model="area.page" @change="markDirty()" :disabled="!editable">
                                            <option value="all">{{ __('Alle Seiten') }}</option>
                                            <option value="first">{{ __('Erste Seite') }}</option>
                                            <option value="following">{{ __('Folgeseiten') }}</option>
                                        </select>
                                        <template x-for="field in ['x','y','width','height']" :key="field">
                                            <input type="number" step="0.5" class="input input-bordered input-xs w-16"
                                                   x-model.number="area[field]" @change="markDirty()" :disabled="!editable">
                                        </template>
                                        <x-button tone="ghost" size="xs" class="text-error" :aria-label="__('Entfernen')" @click="removeBlockedArea(index)" ::disabled="!editable">✕</x-button>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </x-card>

                </div>

                <div class="space-y-4" x-show="tab === 'content'" x-cloak>
                    {{-- Informationsblöcke --}}
                    <x-card>
                        <h2 class="mb-1 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.blocks_heading') }}</h2>
                        <p class="mb-2 text-xs text-muted">{{ __('document_design.editor.blocks_hint') }}</p>
                        <div class="space-y-2">
                            @foreach ($blockCases as $block)
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-base-200 pb-1 text-sm">
                                    <span>{{ $block->label() }}</span>
                                    <div class="flex items-center gap-2">
                                        <select class="select select-bordered select-xs"
                                                x-model="blocks['{{ $block->value }}'].state"
                                                @change="markDirty()"
                                                :disabled="!editable">
                                            @foreach ($stateCases as $state)
                                                @if ($state !== \App\Enums\DocumentDesign\InformationBlockState::ProvidedByLetterhead || ! $block->dynamicOnly())
                                                    <option value="{{ $state->value }}">{{ $state->label() }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                        <label class="flex items-center gap-1 text-xs"
                                               x-show="blocks['{{ $block->value }}'].state === 'provided_by_letterhead'" x-cloak>
                                            <input type="checkbox" class="checkbox checkbox-xs"
                                                   x-model="blocks['{{ $block->value }}'].confirmed"
                                                   @change="markDirty()"
                                                   :disabled="!editable">
                                            {{ __('document_design.editor.block_confirmed') }}
                                        </label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </x-card>

                    {{-- Kopf-/Fußtexte (MVP-651, vormals invoice_templates) --}}
                    <x-card>
                        <h2 class="mb-1 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.texts_heading') }}</h2>
                        <p class="mb-2 text-xs text-muted">{{ __('document_design.editor.texts_hint') }}</p>
                        <label class="form-control">
                            <span class="label-text text-sm">{{ __('document_design.editor.header_text') }}</span>
                            <textarea class="textarea textarea-bordered textarea-sm" rows="2" maxlength="2000"
                                      x-model="contentTexts.header_text" @change="markDirty()" :disabled="!editable"></textarea>
                        </label>
                        <label class="form-control mt-2">
                            <span class="label-text text-sm">{{ __('document_design.editor.footer_text') }}</span>
                            <textarea class="textarea textarea-bordered textarea-sm" rows="3" maxlength="2000"
                                      x-model="contentTexts.footer_text" @change="markDirty()" :disabled="!editable"></textarea>
                        </label>
                        <label class="form-control mt-2">
                            <span class="label-text text-sm">{{ __('document_design.editor.confidentiality_text') }}</span>
                            <textarea class="textarea textarea-bordered textarea-sm" rows="2" maxlength="2000"
                                      x-model="contentTexts.confidentiality_text" @change="markDirty()" :disabled="!editable"></textarea>
                            <span class="text-xs text-muted">{{ __('document_design.editor.confidentiality_hint') }}</span>
                        </label>
                    </x-card>

                </div>

                <div class="space-y-4" x-show="tab === 'release'" x-cloak>
                    {{-- Testdokumente --}}
                    <x-card>
                        <h2 class="mb-2 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.test_heading') }}</h2>
                        <p class="mb-2 text-xs text-muted">{{ __('document_design.editor.test_hint') }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($kinds as $kind)
                                <x-button :href="route('admin.document-design.test-pdf', ['profile' => $profile->sqid, 'kind' => $kind->value])"
                                        tone="outline" size="xs">
                                    {{ $kind->label() }}
                                </x-button>
                            @endforeach
                        </div>
                    </x-card>

                    {{-- Zuweisung + Versionen --}}
                    <x-card>
                        <h2 class="mb-2 font-['Space_Grotesk'] text-base font-semibold">{{ __('document_design.editor.assign_heading') }}</h2>
                        <form method="POST" action="{{ route('admin.document-design.assign', $profile->sqid) }}" class="space-y-2">
                            @csrf
                            @foreach ($kinds as $kind)
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="document_kinds[]" value="{{ $kind->value }}" class="checkbox checkbox-sm"
                                           @checked(in_array($kind->value, $profile->document_kinds ?? [], true))>
                                    {{ $kind->label() }}
                                </label>
                            @endforeach
                            <label class="form-control">
                                <span class="label-text text-sm">{{ __('document_design.profile.family') }}</span>
                                <select name="document_family" class="select select-bordered select-sm">
                                    <option value="">{{ __('document_design.profile.family_none') }}</option>
                                    @foreach ($families as $family)
                                        <option value="{{ $family->value }}" @selected($profile->document_family === $family)>{{ $family->label() }}</option>
                                    @endforeach
                                </select>
                                <span class="label-text-alt text-xs text-muted">{{ __('document_design.profile.family_hint') }}</span>
                            </label>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="is_default" value="1" class="checkbox checkbox-sm" @checked($profile->is_default)>
                                {{ __('document_design.profile.set_default') }}
                            </label>
                            <label class="flex items-center gap-2 text-sm" title="{{ __('document_design.profile.customer_specific_hint') }}">
                                <input type="checkbox" name="is_customer_specific" value="1" class="checkbox checkbox-sm" @checked($profile->is_customer_specific)>
                                {{ __('document_design.profile.customer_specific') }}
                            </label>
                            <x-button type="submit" tone="outline">{{ __('document_design.editor.assign_save') }}</x-button>
                        </form>

                        <div class="mt-4">
                            <h3 class="text-sm font-medium">{{ __('document_design.editor.versions_heading') }}</h3>
                            <ul class="mt-1 space-y-1 text-sm">
                                @foreach ($versions as $v)
                                    <li class="flex items-center justify-between gap-2">
                                        <span>
                                            v{{ $v->version }} — {{ $v->status->label() }}
                                            @if ($v->activated_at) · {{ $v->activated_at->orgTz()->fdate() }} @endif
                                        </span>
                                        @if ($canManage && $v->status === \App\Enums\DocumentDesign\RenderProfileVersionStatus::Superseded)
                                            <x-action-form :action="route('admin.document-design.draft.new', $profile->sqid)" method="POST"
                                                  :confirm="__('document_design.editor.rollback_confirm', ['v' => $v->version])"
                                                  :confirm-label="__('document_design.editor.rollback')">
                                                <input type="hidden" name="source" value="{{ $v->sqid }}">
                                                <x-button type="submit" tone="ghost" size="xs">{{ __('document_design.editor.rollback') }}</x-button>
                                            </x-action-form>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </x-card>
                </div>
            </div>
        </div>
    </div>
</x-page-shell>
@endsection
