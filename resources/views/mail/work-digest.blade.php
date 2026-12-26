{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : work-digest.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Tageskurzfassung (Feature 179, MVP-2057). Variablen: $recipientName, $dayLabel, $digest. --}}
@component('mail::message')
# {{ __('work_digest.mail.title', ['date' => $dayLabel]) }}

{{ __('work_digest.mail.greeting', ['name' => $recipientName]) }}

{{ trans_choice('work_digest.mail.intro', $digest['total'], ['count' => $digest['total']]) }}

@if ($digest['sources'] !== [])
## {{ __('work_digest.mail.sources') }}

@component('mail::table')
| {{ __('work_digest.mail.source') }} | {{ __('work_digest.mail.count') }} |
|:--|--:|
@foreach ($digest['sources'] as $row)
| {{ $row['label'] }} | {{ $row['count'] }} |
@endforeach
@endcomponent
@endif

@if ($digest['urgent'] !== [])
## {{ __('work_digest.mail.urgent') }}

@foreach ($digest['urgent'] as $item)
- **{{ $item['title'] }}** — {{ $item['source'] }}@if ($item['due'] !== null) · {{ __('work_digest.mail.due', ['date' => $item['due']]) }}@endif @if ($item['on_behalf_of'] !== null) · {{ __('work_digest.mail.on_behalf_of', ['name' => $item['on_behalf_of']]) }}@endif

@endforeach
@endif

@foreach ($digest['blocks'] as $block)
## {{ $block->title }}

@foreach ($block->lines as $line)
- {{ $line }}
@endforeach

@endforeach

@component('mail::button', ['url' => route('work-queue.index')])
{{ __('work_digest.mail.action') }}
@endcomponent

<small>{{ __('work_digest.mail.footer') }}</small>
@endcomponent
