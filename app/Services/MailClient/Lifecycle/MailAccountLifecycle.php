<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAccountLifecycle.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Lifecycle;

use App\Enums\MailClient\{MailAccountEventKind, MailAccountStatus, MailDispatchStatus};
use App\Models\MailClient\{MailAccount, MailAccountEvent, MailDispatch, MailDraft, MailDraftAttachment, MailFolder, MailMessage};
use App\Models\Platform\User;
use App\Plugins\Support\SerializedBearerAuthentication;
use App\Services\Concerns\AssertsValidatedTransition;
use App\Services\MailClient\Compose\{MailDraftFiles, MailDraftService};
use App\Services\MailClient\Send\{MailDispatchService, SentMimeStore};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lebenszyklus eines Postfachs (Feature 209, MVP-2045): Trennen, Wechsel des
 * Servers, Bereinigen und endgültiges Löschen. Mailinhalt steht nie im
 * Journal; die Nutzlast nennt höchstens Ursache und Anzahlen.
 *
 * Versandaufträge (MVP-2041) werden nur über ihren Status berührt: wartende
 * (`queued`) werden unter der Kontosperre `cancelled` mit Code; ein Auftrag in
 * `sending` läuft beim Anbieter und bleibt. Sperrfolge Konto → Auftrag: der
 * Versand liest das Konto vor dem Anbieteraufruf gesperrt neu und sendet nur
 * im Status `active` und nur aus `queued`.
 */
final class MailAccountLifecycle {
    use AssertsValidatedTransition;

    /** Fehlercode wartender Aufträge, deren Postfach getrennt oder auf einen anderen Server umgestellt wurde. */
    public const string CANCEL_DISCONNECTED = 'account_disconnected';

    /** Fehlercode wartender Aufträge einer ausgetretenen Person. */
    public const string CANCEL_SENDER_REMOVED = 'sender_removed';

    /** Journal-Ursache (`cause`) neben dem Ereignis; Text unter `mailclient_lifecycle.cause.*`. */
    public const string CAUSE_SERVER_CHANGED = 'server_changed';

    public const string CAUSE_OFFBOARDING = 'offboarding';

    public const string CAUSE_HANDOVER = 'handover';

    private const int LOCK_WAIT_SECONDS = 30;

    public function __construct(
        private readonly MailDraftService $drafts,
        private readonly MailDraftFiles $draftFiles,
        private readonly MailDispatchService $dispatches,
        private readonly SentMimeStore $mimes,
    ) {}

    /**
     * Trennen: kein Abgleich und kein Versand mehr, Passwort und Anmeldung
     * beim Anbieter gelöscht, wartende Aufträge abgebrochen, offene Ablagen der
     * Gesendet-Kopie aufgegeben. Zwischenspeicher und Entwürfe bleiben, bis
     * die Aufbewahrung sie entfernt.
     *
     * @return bool false, wenn das Konto schon getrennt war
     */
    public function disconnect(MailAccount $account, ?User $actor, ?string $cause = null): bool {
        // Dieselbe Sperre wie die Token-Erneuerung: ein laufender Refresh schreibt danach keine Tokens zurück.
        $disconnected = (bool) SerializedBearerAuthentication::lock($account)->block(self::LOCK_WAIT_SECONDS, function () use ($account, $actor, $cause): bool {
            return DB::transaction(function () use ($account, $actor, $cause): bool {
                $locked = $this->lock($account);
                if ($locked->status === MailAccountStatus::Disconnected) {
                    return false;
                }
                $this->assertValidatedTransition($locked->status, MailAccountStatus::Disconnected, 'mailclient_accounts.error.invalid_transition');
                $locked->forceFill([
                    'status' => MailAccountStatus::Disconnected,
                    'disconnected_at' => now(),
                    'password' => null,
                    'oauth_access_token' => null,
                    'oauth_refresh_token' => null,
                    'oauth_expires_at' => null,
                    'oauth_scopes' => null,
                    'oauth_user_id' => null,
                    'graph_mailbox_address' => null,
                    'updated_by' => $actor->id ?? $locked->updated_by,
                ])->save();
                $cancelled = $this->cancelQueued((int) $locked->id, null, self::CANCEL_DISCONNECTED);
                $locked->record(MailAccountEventKind::Disconnected, array_filter(['cause' => $cause, 'cancelled_dispatches' => $cancelled]), $actor);
                $account->setRawAttributes($locked->getAttributes())->syncOriginal();

                return true;
            });
        });
        if ($disconnected) {
            // Nach dem Commit: die gesicherten Mails gehören zu einer Anmeldung, die es nicht mehr gibt.
            $this->dispatches->closeForAccount($account, self::CANCEL_DISCONNECTED);
        }

        return $disconnected;
    }

    /**
     * Anderer IMAP-Server oder Benutzer am gesperrten Konto: Ordner,
     * UIDVALIDITY und Nachrichten gehören zum alten Postfach und fallen weg,
     * wartende Aufträge auch. Ein laufendes Konto geht über „getrennt“ zurück
     * auf „neu“ — erst ein Verbindungstest gibt den Abgleich wieder frei, und
     * ein Abgleich, der noch mit dem alten Server läuft, schreibt unter der
     * Kontosperre nichts mehr. Das gespeicherte Passwort bleibt; Bearbeitungen
     * hängen am stabilen Schlüssel und finden umgezogene Mails wieder.
     */
    public function switchServerLocked(MailAccount $locked, User $actor): void {
        $this->purgeCache($locked);
        if (in_array($locked->status, [MailAccountStatus::Pending, MailAccountStatus::Disconnected], true)) {
            return;
        }
        $this->assertValidatedTransition($locked->status, MailAccountStatus::Disconnected, 'mailclient_accounts.error.invalid_transition');
        $locked->forceFill(['status' => MailAccountStatus::Disconnected, 'disconnected_at' => now(), 'paused_at' => null]);
        $cancelled = $this->cancelQueued((int) $locked->id, null, self::CANCEL_DISCONNECTED);
        $locked->record(MailAccountEventKind::Disconnected, array_filter(['cause' => self::CAUSE_SERVER_CHANGED, 'cancelled_dispatches' => $cancelled]), $actor);
    }

    /**
     * Liegt das Postfach nach den neuen Angaben auf einem anderen IMAP-Server
     * oder unter einem anderen Benutzer? Port, Verschlüsselung und SMTP ändern
     * das Postfach nicht.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function serverChanged(MailAccount $account, array $attributes): bool {
        $host = static fn (mixed $value): string => mb_strtolower(trim((string) $value));
        if (array_key_exists('imap_host', $attributes) && $host($attributes['imap_host']) !== $host($account->imap_host)) {
            return true;
        }

        return array_key_exists('username', $attributes) && trim((string) $attributes['username']) !== trim((string) $account->username);
    }

    /**
     * Ginge das gespeicherte Passwort an einen anderen Server? Dann muss es neu
     * eingegeben werden: sonst könnte ein Mitverwalter es an einen eigenen
     * Server umleiten.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function hostChanged(MailAccount $account, array $attributes): bool {
        foreach (['imap_host', 'smtp_host'] as $column) {
            if (array_key_exists($column, $attributes) && mb_strtolower(trim((string) $attributes[$column])) !== mb_strtolower(trim((string) $account->getAttribute($column)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zwischenspeicher eines Kontos: Ordner und Nachrichten samt Texten und
     * Anhangslisten. Bearbeitungen (Zuständigkeit, Stand) bleiben am stabilen
     * Schlüssel; Entwürfe verlieren nur den Verweis auf die Quelle.
     *
     * @return int entfernte Nachrichten
     */
    public function purgeCache(MailAccount $account): int {
        $removed = MailMessage::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->delete();
        // Erst die Elternverweise lösen: der Selbstbezug darf beim Löschen in einem Zug nicht im Weg stehen.
        MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->update(['parent_id' => null]);
        MailFolder::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->delete();

        return (int) $removed;
    }

    /**
     * Entwürfe samt Dateien; ohne Person alle des Kontos.
     *
     * @return int gelöschte Entwürfe
     */
    public function purgeDrafts(MailAccount $account, ?User $author = null): int {
        $drafts = MailDraft::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->when($author !== null, static fn ($query) => $query->where('author_user_id', $author?->getKey()))
            ->get();
        foreach ($drafts as $draft) {
            $this->drafts->delete($draft);
        }

        return $drafts->count();
    }

    /**
     * Wartende Aufträge abbrechen: eines Kontos, einer Person oder beides.
     *
     * @return int abgebrochene Aufträge
     */
    public function cancelQueued(?int $accountId, ?int $userId, string $code): int {
        if ($accountId === null && $userId === null) {
            return 0;
        }

        return DB::transaction(static function () use ($accountId, $userId, $code): int {
            $queued = MailDispatch::query()->withoutGlobalScopes()
                ->when($accountId !== null, static fn ($q) => $q->where('mail_account_id', $accountId))
                ->when($userId !== null, static fn ($q) => $q->where('user_id', $userId))
                ->where('status', MailDispatchStatus::Queued->value)
                ->lockForUpdate()
                ->get();
            $cancelled = 0;
            foreach ($queued as $dispatch) {
                if (! $dispatch->status->canTransitionTo(MailDispatchStatus::Cancelled)) {
                    continue;
                }
                $dispatch->forceFill(['status' => MailDispatchStatus::Cancelled, 'cancelled_at' => now(), 'error_code' => $code])->save();
                $cancelled++;
            }

            return $cancelled;
        });
    }

    /**
     * Versandaufträge eines getrennten Kontos ohne laufende Übergabe: ihre
     * Nutzlast ist Mailinhalt, und niemand kann sie mehr senden oder ablegen.
     *
     * @return int gelöschte Aufträge
     */
    public function purgeDispatches(MailAccount $account): int {
        $query = MailDispatch::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where('status', '!=', MailDispatchStatus::Sending->value);
        $mimePaths = (clone $query)->whereNotNull('sent_mime_path')->pluck('sent_mime_path')->all();
        $deleted = (int) $query->delete();
        foreach ($mimePaths as $path) {
            $this->mimes->delete((string) $path);
        }

        return $deleted;
    }

    /**
     * Endgültig löschen: nur ein getrenntes Konto und nur ohne laufende
     * Übergabe beim Anbieter. Die Kaskade nimmt Zwischenspeicher, Entwürfe,
     * Aufträge, Bearbeitungen, Mitgliedschaften und Journal mit; das Audit
     * behält den Vorgang. Dateien der Entwürfe und gesicherte gesendete Mails
     * fallen erst nach dem Commit weg, damit kein Datensatz ohne Datei
     * zurückbleibt. In die Fachakte
     * übernommene Mails bleiben dort.
     *
     * @throws ValidationException wenn das Konto nicht getrennt ist oder gerade gesendet wird
     */
    public function delete(MailAccount $account): void {
        [$paths, $mimePaths] = DB::transaction(function () use ($account): array {
            $locked = $this->lock($account);
            if ($locked->status !== MailAccountStatus::Disconnected) {
                throw ValidationException::withMessages(['account' => __('mailclient_accounts.error.delete_connected')]);
            }
            $sending = MailDispatch::query()->withoutGlobalScopes()
                ->where('mail_account_id', $locked->getKey())
                ->where('status', MailDispatchStatus::Sending->value)
                ->exists();
            if ($sending) {
                throw ValidationException::withMessages(['account' => __('mailclient_accounts.error.delete_sending')]);
            }
            $paths = MailDraftAttachment::query()->withoutGlobalScopes()
                ->whereIn('mail_draft_id', MailDraft::query()->withoutGlobalScopes()->where('mail_account_id', $locked->getKey())->select('id'))
                ->pluck('storage_path')
                ->all();
            $mimePaths = MailDispatch::query()->withoutGlobalScopes()
                ->where('mail_account_id', $locked->getKey())
                ->whereNotNull('sent_mime_path')
                ->pluck('sent_mime_path')
                ->all();
            $locked->delete();

            return [$paths, $mimePaths];
        });
        $this->draftFiles->delete($paths);
        foreach ($mimePaths as $path) {
            $this->mimes->delete((string) $path);
        }
    }

    /**
     * Gemeinsames Postfach ohne aktive Verwaltung nach einem Austritt: ein
     * laufender Abruf pausiert, bis jemand übernimmt. Andere Zustände rufen
     * ohnehin nicht ab und bleiben.
     *
     * @return bool ob pausiert wurde
     */
    public function pauseForOffboarding(MailAccount $account, User $member): bool {
        return DB::transaction(static function () use ($account, $member): bool {
            $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== MailAccountStatus::Active || ! $locked->status->canTransitionTo(MailAccountStatus::Paused)) {
                return false;
            }
            $locked->forceFill(['status' => MailAccountStatus::Paused, 'paused_at' => now()])->save();
            $locked->record(MailAccountEventKind::Paused, ['cause' => self::CAUSE_OFFBOARDING, 'user_id' => (int) $member->id]);

            return true;
        });
    }

    /**
     * Gegenstück nach der Übergabe: nur ein Postfach, das der Austritt dieser
     * Person pausiert hat und das seither niemand anders angefasst hat.
     *
     * @return bool ob der Abruf wieder läuft
     */
    public function resumeAfterHandover(MailAccount $account, User $member, User $actor): bool {
        return DB::transaction(static function () use ($account, $member, $actor): bool {
            $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== MailAccountStatus::Paused || ! $locked->status->canTransitionTo(MailAccountStatus::Active)) {
                return false;
            }
            $last = MailAccountEvent::query()->withoutGlobalScopes()
                ->where('mail_account_id', $locked->getKey())
                ->whereIn('event', [MailAccountEventKind::Paused->value, MailAccountEventKind::Resumed->value])
                ->orderByDesc('id')
                ->first();
            $payload = $last?->payloadData() ?? [];
            if ($last?->event !== MailAccountEventKind::Paused || ($payload['cause'] ?? null) !== self::CAUSE_OFFBOARDING || (int) ($payload['user_id'] ?? 0) !== (int) $member->id) {
                return false;
            }
            $locked->forceFill(['status' => MailAccountStatus::Active, 'paused_at' => null, 'updated_by' => $actor->id])->save();
            $locked->record(MailAccountEventKind::Resumed, ['cause' => self::CAUSE_HANDOVER], $actor);

            return true;
        });
    }

    private function lock(MailAccount $account): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
    }
}
