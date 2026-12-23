<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMessageActionController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\MailClient\{MailActionOutcome, MailMessageAction, MailRight};
use App\Http\Controllers\Controller;
use App\Models\MailClient\{MailAccount, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Actions\{MailActionReport, MailActionResult, MailMessageActions};
use App\Services\MailClient\{MailAccountAccess, MailErrorText};
use App\Support\Sqid;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Gelesen, Markierung, Archiv, Papierkorb und Verschieben (Feature 209,
 * MVP-2042) einzeln aus der Einzelansicht und als Auswahl aus der Liste.
 * Ohne Mitgliedschaft antwortet jede Route wie bei einer unbekannten
 * Nachricht (404); fehlt nur das Bearbeitungsrecht, 403. Die Ansicht sendet
 * den Ordner mit, den sie zeigte — liegt eine Nachricht inzwischen anderswo,
 * meldet die Antwort das, statt eine andere Lage zu ändern.
 */
class MailMessageActionController extends Controller {
    /** Fehlende Fähigkeiten, die das Verschieben betreffen (IMAP, Graph). */
    private const array MOVE_CAPABILITIES = ['move', 'copyuid', 'move_across_accounts'];

    public function __construct(
        private readonly MailMessageActions $actions,
        private readonly MailAccountAccess $access,
    ) {}

    public function update(Request $request, MailMessage $message): RedirectResponse {
        $user = $this->member($message);
        $data = $request->validate([
            'action' => ['required', Rule::enum(MailMessageAction::class)],
            'folder' => ['required', 'string', 'max:64'],
            'target_folder' => ['nullable', 'required_if:action,' . MailMessageAction::Move->value, 'string', 'max:64'],
        ]);
        $action = MailMessageAction::from((string) $data['action']);
        abort_unless($this->access->allowsMessage($user, $message, $action->right()), 403);
        $target = $action === MailMessageAction::Move ? $this->target($user, (int) $message->mail_account_id, (string) $data['target_folder']) : null;

        $report = $this->actions->apply($user, [(int) $message->getKey()], $action, Sqid::decode(MailFolder::class, (string) $data['folder']) ?? 0, $target);

        // Verschoben oder veraltet: die Einzelansicht zeigte einen Stand, den es so nicht mehr gibt.
        $leave = ($action->movesMessage() && $report->succeeded() > 0) || $report->count(MailActionOutcome::Stale, MailActionOutcome::Gone) > 0;

        return $this->flash($leave ? redirect()->toList('mailclient.index') : redirect()->route('mailclient.messages.show', $message), $report);
    }

    /** Auswahl aus der Liste eines Ordners; Nachrichten außerhalb der eigenen Postfächer fallen heraus. */
    public function bulk(Request $request, MailFolder $folder): RedirectResponse {
        $user = $this->folderMember($folder);
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:' . MailMessageActions::MAX_BULK],
            'ids.*' => ['string', 'max:64'],
            'action' => ['required', Rule::enum(MailMessageAction::class)],
            'target_folder' => ['nullable', 'required_if:action,' . MailMessageAction::Move->value, 'string', 'max:64'],
        ]);
        $action = MailMessageAction::from((string) $data['action']);
        abort_unless($this->access->allows($user, $this->account($folder), $action->right()), 403);
        $ids = $this->accessibleIds($user, $data['ids']);
        abort_if($ids === [], 404);
        $target = $action === MailMessageAction::Move ? $this->target($user, (int) $folder->mail_account_id, (string) $data['target_folder']) : null;

        $report = $this->actions->apply($user, $ids, $action, (int) $folder->getKey(), $target);

        return $this->flash(redirect()->toList('mailclient.index'), $report);
    }

    public function moveDialog(MailMessage $message): View {
        $user = $this->member($message);
        abort_unless($this->access->allowsMessage($user, $message, MailRight::Edit), 403);
        $folder = MailFolder::query()->withoutGlobalScopes()->findOrFail($message->mail_folder_id);

        return view('mailclient.actions._move_dialog', [
            'action' => route('mailclient.messages.action', $message),
            'folder' => $folder,
            'ids' => [],
            'count' => 1,
            'targets' => $this->actions->moveTargets($folder),
        ]);
    }

    public function bulkMoveDialog(Request $request, MailFolder $folder): View {
        $user = $this->folderMember($folder);
        abort_unless($this->access->allows($user, $this->account($folder), MailRight::Edit), 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:' . MailMessageActions::MAX_BULK],
            'ids.*' => ['string', 'max:64'],
        ]);
        $ids = $this->accessibleIds($user, $data['ids']);
        abort_if($ids === [], 404);

        return view('mailclient.actions._move_dialog', [
            'action' => route('mailclient.actions.bulk', $folder),
            'folder' => $folder,
            'ids' => array_map(static fn (int $id): string => Sqid::encode(MailMessage::class, $id), $ids),
            'count' => count($ids),
            'targets' => $this->actions->moveTargets($folder),
        ]);
    }

    private function member(MailMessage $message): User {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($this->access->allowsMessage($user, $message), 404);

        return $user;
    }

    private function folderMember(MailFolder $folder): User {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless(MailFolder::query()->accessibleTo($user, MailRight::Read)->whereKey($folder->getKey())->exists(), 404);

        return $user;
    }

    private function account(MailFolder $folder): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->findOrFail($folder->mail_account_id);
    }

    /**
     * @param  array<mixed>  $sqids
     * @return list<int>
     */
    private function accessibleIds(User $user, array $sqids): array {
        $ids = Sqid::decodeMany(MailMessage::class, $sqids);
        if ($ids === []) {
            return [];
        }

        return array_values(MailMessage::query()->accessibleTo($user, MailRight::Read)->whereKey($ids)->pluck('mail_messages.id')
            ->map(static fn (mixed $id): int => (int) $id)->all());
    }

    /** Ziel von „Verschieben“: ein wählbarer Ordner desselben Postfachs. */
    private function target(User $user, int $accountId, string $sqid): MailFolder {
        $id = Sqid::decode(MailFolder::class, $sqid);
        $target = $id === null ? null : MailFolder::query()->accessibleTo($user, MailRight::Edit)
            ->where('mail_folders.mail_account_id', $accountId)
            ->where('mail_folders.is_selectable', true)
            ->whereKey($id)
            ->first();

        return $target ?? throw ValidationException::withMessages(['target_folder' => __('mailclient_actions.error.target')]);
    }

    private function flash(RedirectResponse $redirect, MailActionReport $report): RedirectResponse {
        $succeeded = $report->succeeded();
        if ($succeeded > 0) {
            $awaiting = $report->count(MailActionOutcome::AppliedAwaitingSync);
            $redirect->with('success', trim(trans_choice('mailclient_actions.done.' . $report->action->value, $succeeded)
                . ($awaiting > 0 ? ' ' . trans_choice('mailclient_actions.awaiting_sync', $awaiting) : '')));
        }

        $warnings = [];
        foreach (['stale' => MailActionOutcome::Stale, 'gone' => MailActionOutcome::Gone] as $key => $outcome) {
            $count = $report->count($outcome);
            if ($count > 0) {
                $warnings[] = trans_choice('mailclient_actions.' . $key, $count);
            }
        }
        if ($warnings !== []) {
            $redirect->with('warning', implode(' ', $warnings));
        }

        $failed = $report->failed();
        if ($failed > 0) {
            $redirect->with('error', trans_choice('mailclient_actions.not_applied', $failed, ['reason' => $this->reason($report->failure())]));
        }

        return $redirect;
    }

    /** Grund des ersten Scheiterns; nie Inhalt der Nachricht. */
    private function reason(?MailActionResult $failure): string {
        $code = (string) $failure?->errorCode;

        $key = match ($failure?->outcome) {
            MailActionOutcome::Unsupported => match (true) {
                in_array($code, self::MOVE_CAPABILITIES, true) => 'unsupported_move',
                $code === 'flags' => 'unsupported_flags',
                default => 'unsupported',
            },
            MailActionOutcome::NoFolder => 'no_folder_' . (in_array($code, ['archive', 'trash'], true) ? $code : 'target'),
            MailActionOutcome::Unavailable => $code === 'provider_unavailable' ? 'provider_unavailable' : 'inactive',
            MailActionOutcome::Forbidden => 'forbidden',
            default => null,
        };

        if ($key !== null) {
            return (string) __('mailclient_actions.reason.' . $key);
        }
        $text = MailErrorText::forSync($code);

        // Der Rückfalltext der Kataloge spricht vom Abruf; hier ging es um eine Aktion.
        return $text === (string) __('mailclient.sync_error.unknown') ? (string) __('mailclient_actions.reason.unknown') : $text;
    }
}
