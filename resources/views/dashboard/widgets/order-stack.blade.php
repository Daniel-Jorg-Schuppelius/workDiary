{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : order-stack.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html

  Kachel „Zu vergeben“ (Feature 212) — Daten: OrderStackWidget ($counts).
--}}
<x-card :title="__('order_stack.widget.title')" icon="move_to_inbox">
    <x-slot:actions>
        <x-button href="{{ route('diary.stack.index') }}" tone="ghost" size="xs">{{ __('order_stack.widget.open') }}</x-button>
    </x-slot:actions>

    <div class="grid gap-3 sm:grid-cols-2">
        <x-kpi-tile :label="__('order_stack.kpi.total')" :value="$counts['total']" tone="primary" :href="route('diary.stack.index')" />
        <x-kpi-tile :label="__('order_stack.kpi.ready')" :value="$counts['ready']" tone="success" :href="route('diary.stack.index', ['readiness' => 'ready'])" />
    </div>
</x-card>
