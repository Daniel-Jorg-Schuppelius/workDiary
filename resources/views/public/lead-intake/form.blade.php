{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : form.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{--
  Aufnahmebogen für den Interessenten (Feature 219, MVP-2075): nur die
  freigegebenen Felder der aktiven Prüfpakete, Speichern je Feld (Feature 203),
  Unterlagen hochladen. Enge Angaben erscheinen nicht wieder, hochgeladene
  Unterlagen nur als Anzahl. Erwartet: $company, $token, $schema, $values,
  $answeredSensitive, $documents, $expiresAt, $autosave.
--}}
@php
    use App\Services\Sales\Intake\LeadIntakeLinkService;
    $sensitiveLabels = [];
    foreach ($answeredSensitive as $key) {
        $sensitiveLabels[] = $schema->get($key)?->label ?? $key;
    }
@endphp
<x-public-page :title="__('web_inquiry.link.page.title', ['company' => $company])" referrer="no-referrer" csrf icons
               main="mx-auto flex max-w-3xl flex-col gap-4 p-4">
    <x-card class="flex flex-col gap-1">
        <h1 class="card-title">{{ __('web_inquiry.link.page.title', ['company' => $company]) }}</h1>
        <p class="text-sm text-base-content/80">{{ __('web_inquiry.link.page.intro') }}</p>
        <p class="text-xs text-muted">{{ __('web_inquiry.link.page.valid_until', ['date' => $expiresAt]) }}</p>
    </x-card>

    @if (session('success'))
        <div role="status" class="alert alert-success text-sm">{{ session('success') }}</div>
    @endif
    <x-validation-errors />
    @if ($sensitiveLabels !== [])
        <div role="note" class="alert alert-info text-sm">{{ __('web_inquiry.link.page.sensitive_answered', ['fields' => implode(', ', $sensitiveLabels)]) }}</div>
    @endif

    @if ($schema->count() > 0)
        <form method="POST" action="{{ route('lead-intake-form.save', ['token' => $token]) }}" class="flex flex-col gap-3">
            @csrf
            <input type="hidden" name="draft_version" value="{{ $autosave['version'] }}">
            <x-field-form :schema="$schema" :values="$values" :autosave="$autosave" :title="__('web_inquiry.link.page.section')" :heading-level="2" id-prefix="lif" />
            <div class="flex justify-end">
                <x-button type="submit" icon="save">{{ __('web_inquiry.link.page.save') }}</x-button>
            </div>
        </form>
    @endif

    @if ($documents !== [])
        <x-card as="section" :title="__('web_inquiry.link.page.documents')" icon="folder_open" padding="p-0">
            <p class="px-4 pt-3 text-xs text-muted">{{ __('web_inquiry.link.page.documents_hint', ['types' => strtoupper(implode(', ', LeadIntakeLinkService::UPLOAD_EXTENSIONS)), 'size' => (int) (LeadIntakeLinkService::UPLOAD_MAX_KB / 1024)]) }}</p>
            <ul class="divide-y divide-base-300">
                @foreach ($documents as $document)
                    @php($field = $document['field'])
                    <li class="space-y-2 px-4 py-3 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-medium">{{ $field->label }}@if ($field->required) <span class="text-error" aria-hidden="true">*</span>@endif</span>
                            <span class="text-xs text-muted">{{ trans_choice('web_inquiry.link.page.uploaded_count', $document['count'], ['count' => $document['count']]) }}</span>
                        </div>
                        @if ($field->help)
                            <p class="text-xs text-muted">{{ $field->help }}</p>
                        @endif
                        <form method="POST" action="{{ route('lead-intake-form.upload', ['token' => $token]) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="document" value="{{ $field->key }}">
                            <label class="sr-only" for="lif-doc-{{ $field->key }}">{{ __('web_inquiry.link.page.upload_for', ['document' => $field->label]) }}</label>
                            <input type="file" name="file" id="lif-doc-{{ $field->key }}" required
                                   accept="{{ implode(',', array_map(static fn (string $ext): string => '.' . $ext, LeadIntakeLinkService::UPLOAD_EXTENSIONS)) }}"
                                   class="file-input file-input-sm file-input-bordered">
                            <x-button type="submit" size="sm" icon="upload">{{ __('web_inquiry.link.page.upload') }}</x-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <x-card>
        <form method="POST" action="{{ route('lead-intake-form.complete', ['token' => $token]) }}" class="flex flex-wrap items-center justify-between gap-3">
            @csrf
            <p class="text-sm">{{ __('web_inquiry.link.page.complete_hint') }}</p>
            <x-button type="submit" tone="primary" icon="task_alt">{{ __('web_inquiry.link.page.complete') }}</x-button>
        </form>
    </x-card>
</x-public-page>
