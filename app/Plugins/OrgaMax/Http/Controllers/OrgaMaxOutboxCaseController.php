<?php
/*
 * Created on   : Mon Nov 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OrgaMaxOutboxCaseController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\OrgaMax\Http\Controllers;

use APIToolkit\Exceptions\ApiException;
use App\Enums\Integration\IntegrationOutboxStatus;
use App\Http\Controllers\Controller;
use App\Models\Integration\{IntegrationInboxItem, IntegrationOutboxEntry};
use App\Plugins\OrgaMax\Models\OrgaMaxConnection;
use App\Plugins\OrgaMax\OrgaMaxPlugin;
use App\Plugins\OrgaMax\Services\OrgaMaxOutboxCases;
use App\Support\ErrorText;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * Entscheidungen an orgaMAX-Fällen des Integrations-Eingangs (MVP-1878):
 * neu prüfen, als ausgeführt markieren, erneut senden. Jede verlangt das
 * Recht der auslösenden Faktura-Aktion und steht im Audit der Verbindung.
 */
class OrgaMaxOutboxCaseController extends Controller {
    public function __construct(private readonly OrgaMaxOutboxCases $cases) {}

    public function recheck(IntegrationInboxItem $item): RedirectResponse {
        [$entry, $connection] = $this->open($item);

        try {
            $outcome = $this->cases->recheck($item, $entry);
        } catch (InvalidArgumentException|RuntimeException|ApiException $e) {
            $connection->audit('orgamax_outbox_rechecked', self::context($entry) + ['outcome' => 'unclear']);

            return back()->with('error', __('orgamax::orgamax.outbox_case.recheck_unclear', ['reason' => ErrorText::for($e)]));
        }

        $connection->audit('orgamax_outbox_rechecked', self::context($entry) + ['outcome' => match ($outcome) {
            true => 'executed',
            false => 'not_executed',
            null => 'nothing_standing',
        }]);

        return match ($outcome) {
            true => back()->with('success', __('orgamax::orgamax.outbox_case.recheck_executed')),
            false => back()->with('warning', __('orgamax::orgamax.outbox_case.recheck_not_executed')),
            null => back()->with('warning', __('orgamax::orgamax.outbox_case.nothing_standing')),
        };
    }

    public function executedForm(IntegrationInboxItem $item): View {
        [$entry] = $this->open($item);
        abort_unless($this->cases->isStanding($entry), 422, (string) __('orgamax::orgamax.outbox_case.nothing_standing'));

        return view('orgamax::admin._outbox_case_executed_dialog', ['item' => $item, 'entry' => $entry]);
    }

    public function markExecuted(Request $request, IntegrationInboxItem $item): RedirectResponse {
        [$entry, $connection] = $this->open($item);

        // Umwandlung: die Rechnungsnummer aus orgaMAX; Zahlung: ausdrückliche Bestätigung.
        $isConversion = (string) $entry->operation === 'invoice.convert';
        $data = $request->validate(
            $isConversion
                ? ['invoice_number' => ['required', 'string', 'max:64']]
                : ['confirmed' => ['accepted']],
            [],
            ['confirmed' => (string) __('orgamax::orgamax.outbox_case.executed_confirmed')],
        );
        $result = $isConversion ? ['invoice_number' => trim((string) $data['invoice_number'])] : [];

        $target = redirect()->route('admin.integration.inbox', ['plugin' => OrgaMaxPlugin::ID]);
        if (! $this->cases->markExecuted($item, $entry, $result)) {
            return $target->with('warning', __('orgamax::orgamax.outbox_case.nothing_standing'));
        }
        $connection->audit('orgamax_outbox_marked_executed', self::context($entry) + $result);

        return $target->with('success', __('orgamax::orgamax.outbox_case.executed_done'));
    }

    public function resend(IntegrationInboxItem $item): RedirectResponse {
        [$entry, $connection] = $this->open($item);

        $standing = $this->cases->isStanding($entry);
        if (! $this->cases->resend($entry)) {
            return back()->with('warning', __('orgamax::orgamax.outbox_case.resend_refused'));
        }
        $connection->audit($standing ? 'orgamax_outbox_marked_not_executed' : 'orgamax_outbox_resent', self::context($entry));

        // Mit synchroner Queue steht das Ergebnis schon fest.
        $entry->refresh();

        return $entry->status === IntegrationOutboxStatus::CompensationRequired
            ? back()->with('error', __('orgamax::orgamax.outbox_case.resend_failed', ['reason' => (string) $entry->last_error]))
            : back()->with('success', __('orgamax::orgamax.outbox_case.resend_done'));
    }

    /**
     * Offener Fall der eigenen Organisation mit entscheidbarem Vorgang und Recht des Nutzers.
     *
     * @return array{0: IntegrationOutboxEntry, 1: OrgaMaxConnection}
     */
    private function open(IntegrationInboxItem $item): array {
        $user = $this->authUser();
        abort_unless($user->organization_id !== null && (int) $item->organization_id === (int) $user->organization_id, 404);

        $entry = $this->cases->entryFor($item);
        abort_unless($entry instanceof IntegrationOutboxEntry, 404);
        abort_unless(OrgaMaxOutboxCases::allowed($user, $entry), 403);
        abort_unless($item->isOpen(), 422);

        $connection = OrgaMaxConnection::query()->where('organization_id', $item->organization_id)->first();
        abort_unless($connection instanceof OrgaMaxConnection, 404);

        return [$entry, $connection];
    }

    /** @return array<string, mixed> */
    private static function context(IntegrationOutboxEntry $entry): array {
        $payload = (array) $entry->payload;

        return array_filter([
            'operation' => (string) $entry->operation,
            'outbox_entry' => (int) $entry->getKey(),
            'order_id' => $payload['order_id'] ?? null,
            'invoice_id' => $payload['invoice_id'] ?? null,
            'amount' => isset($payload['amount']) ? (string) $payload['amount'] : null,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
