{{--
  Created on   : Sat Dec 19 2026
  Author       : Daniel Jörg Schuppelius
  Author Uri   : https://schuppelius.org
  Filename     : _panel.blade.php
  License      : AGPL-3.0-or-later
  License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
--}}
{{-- Kundenfreigaben am Auftrag (Feature 218, MVP-2073): Vorlagen mit Fassung, Prüfsumme und Entscheidung. Erwartet: $diary. --}}
@php
    $approvalService = app(\App\Services\Diary\Documents\DocumentApprovals::class);
    $approvalRows = $diary->customer_id !== null ? $approvalService->forOrder($diary) : collect();
    $approvalCanAct = $diary->customer_id !== null && (auth()->user()?->can('pause', $diary) ?? false);
    // Ohne vorlegbares Dokument am Auftrag bleibt die Seite unverändert.
    $approvalCanPresent = $approvalCanAct && $approvalService->presentable($diary)->isNotEmpty();
@endphp

@if ($approvalRows->isNotEmpty() || $approvalCanPresent)
    <x-card as="section" id="order-approvals" :title="__('portal_flow.approvals.panel.title')" icon="task_alt" :count="$approvalRows->count() ?: null" padding="p-0" class="mb-6">
        @if ($approvalCanPresent)
            <div class="flex flex-wrap items-center justify-end gap-1 border-b border-base-300 px-4 py-2">
                <x-icon-btn icon="send" size="xs" tone="outline" show-label data-entry-modal-trigger :href="route('diary.approvals.create', $diary)">{{ __('portal_flow.approvals.panel.present') }}</x-icon-btn>
            </div>
        @endif
        @error('approval')<p class="px-4 pt-2 text-sm text-error">{{ $message }}</p>@enderror

        @if ($approvalRows->isEmpty())
            <x-empty-state compact icon="task_alt" :message="__('portal_flow.approvals.panel.empty')" />
        @else
            <ul class="divide-y divide-base-300">
                @foreach ($approvalRows as $approval)
                    <li class="flex flex-wrap items-start justify-between gap-2 px-4 py-2 text-sm">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{ $approval->file_name }}</span>
                                <x-status-badge size="xs" :tone="$approval->status->tone()">{{ $approval->status->label() }}</x-status-badge>
                                <x-status-badge size="xs" tone="neutral" outline>{{ $approval->channel->label() }}</x-status-badge>
                            </div>
                            <div class="text-xs text-muted">
                                {{ implode(' · ', array_filter([
                                    __('portal_flow.approvals.panel.version', ['version' => $approval->version_no]),
                                    'SHA-256 ' . substr($approval->sha256, 0, 12) . '…',
                                    __('portal_flow.approvals.panel.presented', ['date' => $approval->created_at?->fdatetime() ?? '—', 'name' => $approval->creator?->name ?? '—']),
                                    $approval->decided_at ? __('portal_flow.approvals.panel.decided', ['date' => $approval->decided_at->fdatetime(), 'name' => $approval->decider?->name ?? '—']) : null,
                                ])) }}
                            </div>
                            @if ($approval->question)
                                <p class="mt-1 whitespace-pre-line text-xs">{{ __('portal_flow.approvals.panel.question') }}: {{ $approval->question }}</p>
                            @endif
                            @if ($approvalCanAct && $approval->isPending() && $approval->channel === \App\Enums\Diary\DocumentApprovalChannel::Mail)
                                @php($approvalReplies = $approvalService->replyCandidates($approval))
                                @foreach ($approvalReplies as $reply)
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                        @if ($approvalService->looksLikeApproval($reply))
                                            <x-status-badge size="xs" tone="success" icon="lightbulb">{{ __('portal_flow.approvals.panel.suggestion') }}</x-status-badge>
                                        @endif
                                        <span>{{ __('portal_flow.approvals.panel.reply', ['date' => $reply->occurred_at?->fdatetime() ?? '—', 'subject' => $reply->subject]) }}</span>
                                        <x-action-form :action="route('diary.approvals.record-mail', [$diary, $approval])"
                                                       :confirm="__('portal_flow.approvals.panel.record_confirm')" :confirm-label="__('portal_flow.approvals.panel.record')">
                                            <input type="hidden" name="reply" value="{{ $reply->sqid }}">
                                            <x-icon-btn type="submit" icon="task_alt" size="xs" tone="success" show-label>{{ __('portal_flow.approvals.panel.record') }}</x-icon-btn>
                                        </x-action-form>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                        @if ($approvalCanAct && $approval->isPending())
                            <x-action-form :action="route('diary.approvals.withdraw', [$diary, $approval])"
                                           :confirm="__('portal_flow.approvals.panel.withdraw_confirm')" :confirm-label="__('portal_flow.approvals.panel.withdraw')">
                                <x-icon-btn type="submit" icon="undo" size="xs" tone="ghost" show-label>{{ __('portal_flow.approvals.panel.withdraw') }}</x-icon-btn>
                            </x-action-form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
@endif
