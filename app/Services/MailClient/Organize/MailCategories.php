<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailCategories.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Organize;

use App\Enums\MailClient\{MailCategoryKind, MailRight};
use App\Models\MailClient\{MailAccount, MailCategory, MailMessage};
use App\Models\Platform\User;
use App\Services\MailClient\Exceptions\{MailMessageNotFoundException, MailProviderException};
use App\Services\MailClient\{MailAccountAccess, MailProviderRegistry};
use App\Services\MailClient\Organize\Contracts\MailCategorySync;
use App\Services\MailClient\Organize\Exceptions\MailCategoryRefusedException;
use CommonToolkit\Helper\Data\{ColorHelper, StringHelper};
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Kategorien je Postfach (Feature 209, MVP-2088).
 *
 * Lokale Kategorien leben nur in workDiary. Anbieterkategorien spiegeln die
 * Namen, die der Anbieter an der Nachricht führt: Der Abgleich übernimmt sie
 * ({@see applyRemote()}), eine Zuordnung in workDiary ändert zuerst den
 * Anbieter und erst danach den Zwischenspeicher. Dabei wird der aktuelle
 * Stand beim Anbieter gelesen, damit Namen, die ein anderes Mailprogramm
 * gesetzt hat, erhalten bleiben.
 *
 * Sehen setzt Lesen voraus, jede Änderung Bearbeiten — wie Merker, denn
 * eine Kategorie ändert das Postfach für alle Mitglieder. Zugeordnet wird
 * über Konto und stabilen Schlüssel; Verschieben und Aufbewahrung ersetzen
 * Zeilen, die Kategorie bleibt. Wie bei den Merkern kein Journal.
 */
final class MailCategories {
    public const int MAX_PER_ACCOUNT = 200;

    private const int MAX_NAME = 255;

    private const string PIVOT = 'mail_message_categories';

    public function __construct(
        private readonly MailProviderRegistry $providers,
        private readonly MailAccountAccess $access,
    ) {}

    /** @return Collection<int, MailCategory> */
    public function forAccount(User $user, MailAccount $account): Collection {
        return MailCategory::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Read)
            ->where('mail_account_id', $account->getKey())
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Kategorien aller lesbaren Postfächer (Filter über alle Postfächer).
     *
     * @return Collection<int, MailCategory>
     */
    public function forUser(User $user): Collection {
        return MailCategory::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Read)
            ->with('account:id,name')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Kategorie aus einer Sqid, nur wenn die Person das Postfach liest.
     */
    public function accessible(User $user, ?int $id): ?MailCategory {
        return $id === null ? null : MailCategory::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Read)
            ->whereKey($id)
            ->first();
    }

    /**
     * Kategorien je Nachricht in einer Abfrage, nur aus lesbaren Postfächern.
     *
     * @param  iterable<MailMessage>  $messages
     * @return array<int, list<MailCategory>> Nachricht → Kategorien nach Name
     */
    public function forMessages(User $user, iterable $messages): array {
        $keys = [];
        foreach ($messages as $message) {
            $keys[(int) $message->mail_account_id][(string) $message->stable_key][] = (int) $message->getKey();
        }
        if ($keys === []) {
            return [];
        }

        $rows = MailCategory::query()->withoutGlobalScopes()
            ->accessibleTo($user, MailRight::Read)
            ->join(self::PIVOT . ' as mmc', 'mmc.mail_category_id', '=', 'mail_categories.id')
            ->whereColumn('mmc.mail_account_id', 'mail_categories.mail_account_id')
            ->where(static function (Builder $match) use ($keys): void {
                foreach ($keys as $accountId => $byKey) {
                    $match->orWhere(static fn (Builder $q) => $q->where('mmc.mail_account_id', $accountId)->whereIn('mmc.stable_key', array_map('strval', array_keys($byKey))));
                }
            })
            ->orderBy('mail_categories.name')
            ->get(['mail_categories.*', 'mmc.stable_key as assigned_key']);

        $out = [];
        foreach ($rows as $category) {
            foreach ($keys[(int) $category->mail_account_id][(string) $category->getAttribute('assigned_key')] ?? [] as $messageId) {
                $out[$messageId][] = $category;
            }
        }

        return $out;
    }

    /**
     * Nachrichten mit der Kategorie (Unterabfrage für Liste, Suchordner und Zähler).
     *
     * @param  Builder<MailMessage>  $query
     */
    public function constrain(Builder $query, MailCategory $category): void {
        $query->whereExists(static fn (QueryBuilder $pivot) => $pivot->selectRaw('1')
            ->from(self::PIVOT)
            ->where(self::PIVOT . '.mail_category_id', $category->getKey())
            ->whereColumn(self::PIVOT . '.mail_account_id', 'mail_messages.mail_account_id')
            ->whereColumn(self::PIVOT . '.stable_key', 'mail_messages.stable_key'));
    }

    /** Anbieter, der für dieses Postfach Kategorien an der Nachricht führt; sonst null. */
    public function providerSync(MailAccount $account): ?MailCategorySync {
        $adapter = $this->providers->forAccount($account);

        return $adapter instanceof MailCategorySync && $adapter->capabilities($account)->supportsCategories ? $adapter : null;
    }

    /**
     * Neue Kategorie. Eine Anbieterkategorie gibt es nur in Postfächern, deren
     * Anbieter Kategorien führt; sie erscheint dort, sobald sie zugeordnet ist.
     *
     * @throws MailCategoryRefusedException
     */
    public function create(User $actor, MailAccount $account, string $name, ?string $color, MailCategoryKind $kind): MailCategory {
        $this->assertEditable($actor, $account);
        if ($kind === MailCategoryKind::Provider && $this->providerSync($account) === null) {
            throw new MailCategoryRefusedException('provider_unsupported');
        }
        $name = self::name($name);

        return DB::transaction(function () use ($actor, $account, $name, $color, $kind): MailCategory {
            $locked = MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $this->assertUnique($locked, $name, null);
            if (MailCategory::query()->withoutGlobalScopes()->where('mail_account_id', $locked->getKey())->count() >= self::MAX_PER_ACCOUNT) {
                throw new MailCategoryRefusedException('limit');
            }

            return MailCategory::query()->withoutGlobalScopes()->create([
                'organization_id' => $locked->organization_id,
                'mail_account_id' => $locked->getKey(),
                'kind' => $kind,
                'name' => $name,
                'color' => ColorHelper::normalizeHex($color),
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);
        });
    }

    /**
     * Lokale Kategorien dürfen umbenannt werden; eine Anbieterkategorie nur
     * die Farbe, denn ihr Name steht beim Anbieter an jeder Nachricht.
     *
     * @throws MailCategoryRefusedException
     */
    public function update(User $actor, MailCategory $category, string $name, ?string $color): MailCategory {
        $account = $this->accountOf($category);
        $this->assertEditable($actor, $account);
        $name = self::name($name);

        return DB::transaction(function () use ($actor, $category, $account, $name, $color): MailCategory {
            MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $locked = MailCategory::query()->withoutGlobalScopes()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();
            if ($name !== $locked->name) {
                if ($locked->kind === MailCategoryKind::Provider) {
                    throw new MailCategoryRefusedException('provider_rename');
                }
                $this->assertUnique($account, $name, (int) $locked->getKey());
            }
            $locked->forceFill(['name' => $name, 'color' => ColorHelper::normalizeHex($color), 'updated_by' => $actor->getKey()])->save();

            return $locked;
        });
    }

    /**
     * Entfernt die Kategorie samt Zuordnungen. Eine Anbieterkategorie, die
     * eine abgeglichene Nachricht noch trägt, bliebe beim Anbieter und käme
     * mit dem nächsten Abgleich zurück — sie wird erst von den Nachrichten
     * genommen.
     *
     * @throws MailCategoryRefusedException
     */
    public function delete(User $actor, MailCategory $category): void {
        $account = $this->accountOf($category);
        $this->assertEditable($actor, $account);

        DB::transaction(function () use ($category, $account): void {
            MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $locked = MailCategory::query()->withoutGlobalScopes()->whereKey($category->getKey())->lockForUpdate()->first();
            if ($locked === null) {
                return;
            }
            if ($locked->kind === MailCategoryKind::Provider && $this->carriers($locked) > 0) {
                throw new MailCategoryRefusedException('in_use');
            }
            $locked->delete();
        });
    }

    /** Abgeglichene, beim Anbieter vorhandene Nachrichten mit der Kategorie. */
    public function carriers(MailCategory $category): int {
        $query = MailMessage::query()->withoutGlobalScopes()->present()->where('mail_messages.mail_account_id', $category->mail_account_id);
        $this->constrain($query, $category);

        return $query->count();
    }

    /**
     * Nachrichten je Kategorie eines Postfachs (Verwaltungsseite), nur
     * abgeglichene und beim Anbieter vorhandene. Zuordnungen hängen am stabilen
     * Schlüssel und überdauern das Kürzen des Zwischenspeichers.
     *
     * @return array<int, int>
     */
    public function usage(MailAccount $account): array {
        return DB::table(self::PIVOT)
            ->where(self::PIVOT . '.mail_account_id', $account->getKey())
            ->whereExists(static fn (QueryBuilder $message) => $message->selectRaw('1')
                ->from('mail_messages')
                ->whereColumn('mail_messages.mail_account_id', self::PIVOT . '.mail_account_id')
                ->whereColumn('mail_messages.stable_key', self::PIVOT . '.stable_key')
                ->whereNull('mail_messages.remote_deleted_at'))
            ->groupBy(self::PIVOT . '.mail_category_id')
            ->selectRaw(self::PIVOT . '.mail_category_id, COUNT(*) AS used')
            ->pluck('used', 'mail_category_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * Setzt die Kategorien einer Nachricht. Fremde oder unbekannte IDs fallen
     * weg. Ändern sich Anbieterkategorien, gilt erst die Antwort des
     * Anbieters; scheitert er, ändert sich gar nichts.
     *
     * @param  list<int>  $categoryIds
     *
     * @throws MailCategoryRefusedException
     */
    public function assign(User $actor, MailMessage $message, array $categoryIds): void {
        $refusal = DB::transaction(function () use ($actor, $message, $categoryIds): ?string {
            // Wie die Merker: nur die Nachricht sperren, der Abgleich sperrt Konto und Ordner vor ihr.
            $locked = MailMessage::query()->withoutGlobalScopes()->whereKey($message->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->remote_deleted_at !== null || ! $this->access->allowsMessage($actor, $locked, MailRight::Edit)) {
                return 'gone';
            }
            $account = MailAccount::query()->withoutGlobalScopes()->findOrFail($locked->mail_account_id);
            $catalog = [];
            foreach (MailCategory::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->get() as $category) {
                $catalog[(int) $category->getKey()] = $category;
            }
            $wanted = array_values(array_intersect(array_keys($catalog), array_map('intval', $categoryIds)));
            $current = array_values(array_intersect(array_keys($catalog), $this->assignedIds($account, (string) $locked->stable_key)));

            /**
             * @param  list<int>  $ids
             * @return list<string>
             */
            $names = static function (array $ids, MailCategoryKind $kind) use ($catalog): array {
                $out = [];
                foreach ($ids as $id) {
                    if ($catalog[$id]->kind === $kind) {
                        $out[] = (string) $catalog[$id]->name;
                    }
                }

                return $out;
            };
            $add = self::without($names($wanted, MailCategoryKind::Provider), $names($current, MailCategoryKind::Provider));
            $remove = self::without($names($current, MailCategoryKind::Provider), $names($wanted, MailCategoryKind::Provider));
            if ($add !== [] || $remove !== []) {
                $refusal = $this->pushToProvider($account, $locked, $add, $remove);
                if ($refusal !== null) {
                    return $refusal;
                }
            }

            $local = array_values(array_filter($wanted, static fn (int $id): bool => $catalog[$id]->kind === MailCategoryKind::Local));
            $this->replace($account, (string) $locked->stable_key, MailCategoryKind::Local, $local);

            return null;
        });

        if ($refusal !== null) {
            throw new MailCategoryRefusedException($refusal);
        }
    }

    /**
     * Anbieterstand aus dem Abgleich, in dessen Transaktion. Je stabilem
     * Schlüssel die vollständige Namensliste; Unbekanntes wird als
     * Anbieterkategorie angelegt, solange die Grenze je Postfach nicht erreicht
     * ist. Lokale Kategorien bleiben unberührt.
     *
     * @param  array<string, list<string>>  $namesByStableKey
     */
    public function applyRemote(MailAccount $account, array $namesByStableKey): void {
        if ($namesByStableKey === []) {
            return;
        }
        $all = [];
        foreach ($namesByStableKey as $names) {
            array_push($all, ...$names);
        }
        $ids = $this->providerCategoryIds($account, $all);
        foreach ($namesByStableKey as $stableKey => $names) {
            $this->replace($account, (string) $stableKey, MailCategoryKind::Provider, self::idsFor($ids, $names));
        }
    }

    /**
     * Farben aus der Stammliste des Anbieters (MVP-2089, „Outlook-Farben
     * übernehmen“): setzt die Farbe der gleichnamigen Anbieterkategorien und
     * legt fehlende an, soweit die Grenze je Postfach reicht. Lokale
     * Kategorien gleichen Namens bleiben unberührt.
     *
     * @param  array<string, string|null>  $colorsByName  Name → Hex-Farbe
     * @return int Kategorien mit übernommener Farbe
     *
     * @throws MailCategoryRefusedException
     */
    public function adoptProviderColors(User $actor, MailAccount $account, array $colorsByName): int {
        $this->assertEditable($actor, $account);
        if ($this->providerSync($account) === null) {
            throw new MailCategoryRefusedException('provider_unsupported');
        }

        return DB::transaction(function () use ($actor, $account, $colorsByName): int {
            MailAccount::query()->withoutGlobalScopes()->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $names = array_map('strval', array_keys($colorsByName));
            $localNames = MailCategory::query()->withoutGlobalScopes()
                ->where('mail_account_id', $account->getKey())
                ->where('kind', MailCategoryKind::Local->value)
                ->pluck('name')
                ->map(static fn (mixed $name): string => mb_strtolower((string) $name))
                ->all();
            $names = array_values(array_filter($names, static fn (string $name): bool => ! in_array(mb_strtolower($name), $localNames, true)));
            $ids = $this->providerCategoryIds($account, $names);
            $updated = 0;
            foreach ($colorsByName as $name => $color) {
                $id = $ids[mb_strtolower((string) self::cleanName((string) $name))] ?? null;
                if ($id === null) {
                    continue;
                }
                $updated += MailCategory::query()->withoutGlobalScopes()->whereKey($id)
                    ->update(['color' => ColorHelper::normalizeHex($color), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            }

            return $updated;
        });
    }

    /**
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @return string|null Ablehnungsgrund
     */
    private function pushToProvider(MailAccount $account, MailMessage $message, array $add, array $remove): ?string {
        if (! $account->status->allowsSync()) {
            return 'inactive';
        }
        $sync = $this->providerSync($account);
        if ($sync === null) {
            return 'provider_unavailable';
        }

        try {
            $next = self::without($sync->categoriesOf($account, $message), $remove);
            $next = self::unique([...$next, ...$add]);
            $sync->setCategories($account, $message, $next);
        } catch (MailMessageNotFoundException) {
            // Ohne Ausnahme: die Markierung als entfernt soll die Transaktion überstehen.
            $message->forceFill(['remote_deleted_at' => now()])->save();

            return 'gone';
        } catch (MailProviderException $e) {
            return $e->errorCode();
        }

        $this->replace($account, (string) $message->stable_key, MailCategoryKind::Provider, self::idsFor($this->providerCategoryIds($account, $next), $next));

        return null;
    }

    /**
     * Zuordnungen einer Art für einen Schlüssel genau auf `$ids` setzen.
     *
     * @param  list<int>  $ids
     */
    private function replace(MailAccount $account, string $stableKey, MailCategoryKind $kind, array $ids): void {
        $ofKind = MailCategory::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where('kind', $kind->value)
            ->select('id');
        $existing = array_map('intval', DB::table(self::PIVOT)
            ->where('mail_account_id', $account->getKey())
            ->where('stable_key', $stableKey)
            ->whereIn('mail_category_id', $ofKind)
            ->pluck('mail_category_id')
            ->all());

        $stale = array_values(array_diff($existing, $ids));
        if ($stale !== []) {
            DB::table(self::PIVOT)->where('mail_account_id', $account->getKey())->where('stable_key', $stableKey)->whereIn('mail_category_id', $stale)->delete();
        }
        $now = now();
        $missing = array_values(array_diff(array_unique($ids), $existing));
        if ($missing !== []) {
            DB::table(self::PIVOT)->insertOrIgnore(array_map(static fn (int $id): array => [
                'organization_id' => (int) $account->organization_id,
                'mail_account_id' => (int) $account->getKey(),
                'mail_category_id' => $id,
                'stable_key' => $stableKey,
                'created_at' => $now,
                'updated_at' => $now,
            ], $missing));
        }
    }

    /** @return list<int> */
    private function assignedIds(MailAccount $account, string $stableKey): array {
        return array_values(array_map('intval', DB::table(self::PIVOT)
            ->where('mail_account_id', $account->getKey())
            ->where('stable_key', $stableKey)
            ->pluck('mail_category_id')
            ->all()));
    }

    /**
     * Anbieterkategorien zu Namen (ohne Groß-/Kleinschreibung), fehlende
     * angelegt bis zur Grenze je Postfach.
     *
     * @param  list<string>  $names
     * @return array<string, int> kleingeschriebener Name → Kategorie
     */
    private function providerCategoryIds(MailAccount $account, array $names): array {
        $wanted = [];
        foreach ($names as $name) {
            $clean = self::cleanName($name);
            if ($clean !== null) {
                $wanted[mb_strtolower($clean)] ??= $clean;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $known = $this->providerIndex($account);
        $missing = array_diff_key($wanted, $known);
        if ($missing !== []) {
            $room = self::MAX_PER_ACCOUNT - MailCategory::query()->withoutGlobalScopes()->where('mail_account_id', $account->getKey())->count();
            $now = now();
            $rows = [];
            foreach (array_slice($missing, 0, max(0, $room), true) as $name) {
                $rows[] = [
                    'organization_id' => (int) $account->organization_id,
                    'mail_account_id' => (int) $account->getKey(),
                    'kind' => MailCategoryKind::Provider->value,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if ($rows !== []) {
                // Ein gleichzeitiger Abgleich kann denselben Namen anlegen; der eindeutige Index entscheidet.
                MailCategory::query()->withoutGlobalScopes()->insertOrIgnore($rows);
                $known = $this->providerIndex($account);
            }
        }

        return array_intersect_key($known, $wanted);
    }

    /** @return array<string, int> */
    private function providerIndex(MailAccount $account): array {
        $index = [];
        foreach (MailCategory::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->where('kind', MailCategoryKind::Provider->value)
            ->orderBy('id')
            ->get(['id', 'name']) as $category) {
            $index[mb_strtolower((string) $category->name)] ??= (int) $category->getKey();
        }

        return $index;
    }

    /**
     * @param  array<string, int>  $index
     * @param  list<string>  $names
     * @return list<int>
     */
    private static function idsFor(array $index, array $names): array {
        $ids = [];
        foreach ($names as $name) {
            $id = $index[mb_strtolower((string) self::cleanName($name))] ?? null;
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    private function assertEditable(User $actor, MailAccount $account): void {
        if (! $this->access->allows($actor, $account, MailRight::Edit)) {
            throw new MailCategoryRefusedException('gone');
        }
    }

    /** Ein Name je Postfach, gleich welcher Art, ohne Groß-/Kleinschreibung. */
    private function assertUnique(MailAccount $account, string $name, ?int $ignoreId): void {
        $taken = MailCategory::query()->withoutGlobalScopes()
            ->where('mail_account_id', $account->getKey())
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignoreId !== null, static fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();
        if ($taken) {
            throw new MailCategoryRefusedException('duplicate');
        }
    }

    private function accountOf(MailCategory $category): MailAccount {
        return MailAccount::query()->withoutGlobalScopes()->findOrFail($category->mail_account_id);
    }

    private static function name(string $name): string {
        return self::cleanName($name) ?? throw new MailCategoryRefusedException('name');
    }

    private static function cleanName(string $name): ?string {
        return StringHelper::trimToNull(StringHelper::truncate(trim($name), self::MAX_NAME, ''));
    }

    /**
     * `$names` ohne `$drop`, ohne Groß-/Kleinschreibung, erste Schreibweise bleibt.
     *
     * @param  list<string>  $names
     * @param  list<string>  $drop
     * @return list<string>
     */
    private static function without(array $names, array $drop): array {
        $dropped = array_flip(array_map('mb_strtolower', $drop));

        return array_values(array_filter(self::unique($names), static fn (string $name): bool => ! isset($dropped[mb_strtolower($name)])));
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function unique(array $names): array {
        $out = [];
        foreach ($names as $name) {
            $clean = self::cleanName($name);
            if ($clean !== null) {
                $out[mb_strtolower($clean)] ??= $clean;
            }
        }

        return array_values($out);
    }
}
