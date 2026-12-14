{{--
  Created on   : Mon Dec 14 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _document_text.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Einleitung, Bedingungen oder Schluss auf einem Beleg-PDF (Feature 186). Variablen: $document (DocumentTextHolder), $slot. --}}
@if (($documentText = $document->documentText($slot)) !== null)
    <p class="document-text" data-text="{{ $slot->value }}" style="margin: 12px 0;">{!! nl2br(e($documentText)) !!}</p>
@endif
