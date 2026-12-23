<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WorkDigest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\WorkQueue\Digest;

use App\Mail\WorkDigestMail;
use App\Models\Platform\{Organization, User};
use App\Models\WorkQueue\WorkDigestDelivery;
use App\Services\Licensing\ModuleExtensions;
use App\Services\WorkQueue\Contracts\WorkDigestSection;
use App\Services\WorkQueue\Dto\{WorkDigestBlock, WorkItem};
use App\Services\WorkQueue\WorkQueue;
use App\Support\{CarbonFmt, Tz};
use App\Support\Query\DateRange;
use Carbon\CarbonImmutable;
use CommonToolkit\Helper\Data\StringHelper;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{App, Mail};
use Throwable;

/**
 * Tageskurzfassung des Arbeitsvorrats per Mail (Feature 179, MVP-2057): je
 * Person einschaltbar (`preferences.notifications.work_digest`), Versand ab
 * der gewählten Ortszeit, höchstens einmal je Ortstag (Versandbuch
 * `work_digest_deliveries`). Inhalt aus dem Sammler, also nur, was die Person
 * im Arbeitsvorrat sähe: Anzahl je Quelle, die dringendsten Vorgänge und die
 * Abschnitte der Module ({@see WorkDigestSection}). Zahlen zu anderen
 * Personen enthält sie nicht.
 */
final class WorkDigest {
    public const string PREF_ENABLED = 'work_digest';

    public const string PREF_AT = 'work_digest_at';

    public const string DEFAULT_AT = '07:30';

    public const int TOP = 5;

    /** Versandbuch: so viele Tage bleiben die Zeilen stehen. */
    public const int KEEP_DAYS = 60;

    public function __construct(
        private readonly WorkQueue $workQueue,
        private readonly ModuleExtensions $extensions,
    ) {}

    public static function enabledFor(User $user): bool {
        return StringHelper::parseBool(self::preferences($user)[self::PREF_ENABLED] ?? false, false) === true;
    }

    /** Versandzeit `H:i` in der Ortszeit der Person. */
    public static function sendAt(User $user): string {
        $at = self::preferences($user)[self::PREF_AT] ?? null;

        return is_string($at) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $at) === 1 ? $at : self::DEFAULT_AT;
    }

    /** Ortstag der Person, wenn die Kurzfassung jetzt fällig ist — sonst null. */
    public function dueDay(User $user, ?CarbonImmutable $now = null): ?CarbonImmutable {
        if (! self::enabledFor($user)) {
            return null;
        }
        $local = ($now ?? CarbonImmutable::now())->setTimezone(Tz::ofUser($user));
        if ($local->format('H:i') < self::sendAt($user)) {
            return null;
        }

        return CarbonImmutable::parse($local->toDateString(), 'UTC');
    }

    /**
     * Versendet die Kurzfassung, wenn sie fällig und heute noch nicht erledigt ist.
     * Ohne offene Vorgänge geht keine Mail hinaus; der Tag gilt trotzdem als erledigt.
     *
     * @return bool true = Mail versendet
     */
    public function sendIfDue(User $user, Organization $organization, ?CarbonImmutable $now = null): bool {
        $day = $this->dueDay($user, $now);
        if ($day === null || $user->email === '' || $this->deliveredOn($user, $day)) {
            return false;
        }
        try {
            $delivery = WorkDigestDelivery::query()->create([
                'organization_id' => (int) $organization->id,
                'user_id' => (int) $user->id,
                'digest_day' => $day,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false; // ein paralleler Lauf hat den Tag schon übernommen
        }

        try {
            $total = $this->deliver($user, $organization, $day);
        } catch (Throwable $e) {
            // Der nächste Lauf versucht es erneut.
            $delivery->delete();

            throw $e;
        }
        if ($total === null) {
            return false;
        }
        $delivery->update(['item_count' => $total, 'sent_at' => now()]);

        return true;
    }

    /**
     * Inhalt der Kurzfassung — nur aus dem Arbeitsvorrat der Person.
     *
     * @return array{total: int, sources: list<array{label: string, count: int}>, urgent: list<array{title: string, source: string, due: ?string, url: ?string, on_behalf_of: ?string}>, blocks: list<WorkDigestBlock>}
     */
    public function build(User $user, Organization $organization): array {
        $sources = $this->workQueue->sourcesFor($user);
        $items = $this->workQueue->itemsFor($user, $organization, $sources);
        $overflow = $this->workQueue->overflowFor($user, $organization, $sources);

        $counts = [];
        foreach ($items as $item) {
            $counts[$item->source] = ($counts[$item->source] ?? 0) + max(1, $item->count);
        }
        foreach ($overflow as $source => $extra) {
            $counts[$source] = ($counts[$source] ?? 0) + $extra;
        }
        arsort($counts);

        $rows = [];
        foreach ($counts as $source => $count) {
            $rows[] = ['label' => isset($sources[$source]) ? $sources[$source]->label() : $source, 'count' => $count];
        }

        $urgent = array_map(fn (WorkItem $item): array => [
            'title' => $item->title,
            'source' => isset($sources[$item->source]) ? $sources[$item->source]->label() : $item->source,
            'due' => $item->dueAt !== null ? CarbonFmt::fdate($item->dueAt->setTimezone(Tz::current())) : null,
            'url' => $item->url,
            'on_behalf_of' => $item->onBehalfOf,
        ], array_slice($items, 0, self::TOP));

        return [
            'total' => array_sum($counts),
            'sources' => $rows,
            'urgent' => $urgent,
            'blocks' => $this->blocks($user, $organization),
        ];
    }

    /** Baut und versendet die Mail in Sprache und Zeitzone der Person; null = nichts zu melden. */
    private function deliver(User $user, Organization $organization, CarbonImmutable $day): ?int {
        $previousLocale = App::getLocale();
        App::setLocale($user->preferredLocale() ?? $previousLocale);
        try {
            $digest = Tz::within(Tz::ofUser($user), fn (): array => $this->build($user, $organization));
            if ($digest['total'] === 0 && $digest['blocks'] === []) {
                return null;
            }
            Mail::to($user)->send(new WorkDigestMail((string) $user->name, CarbonFmt::fdate($day), $digest));

            return $digest['total'];
        } finally {
            App::setLocale($previousLocale);
        }
    }

    /** Alte Zeilen des Versandbuchs entfernen. */
    public function prune(): int {
        return WorkDigestDelivery::query()
            ->where('digest_day', '<', DateRange::day(Tz::latestToday()->subDays(self::KEEP_DAYS)))
            ->delete();
    }

    private function deliveredOn(User $user, CarbonImmutable $day): bool {
        $query = WorkDigestDelivery::query()->where('user_id', (int) $user->id);
        DateRange::whereDateBetween($query, 'digest_day', $day, $day);

        return $query->exists();
    }

    /** @return list<WorkDigestBlock> */
    private function blocks(User $user, Organization $organization): array {
        $blocks = [];
        foreach ($this->extensions->activeFor(WorkDigestSection::class, (int) $organization->id) as $class) {
            try {
                /** @var WorkDigestSection $section */
                $section = app($class);
                $block = $section->section($user, $organization);
            } catch (Throwable $e) {
                // Ein Abschnitt darf die Kurzfassung nicht kippen.
                report($e);

                continue;
            }
            if ($block !== null) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /** @return array<string, mixed> */
    private static function preferences(User $user): array {
        $notifications = ((array) ($user->preferences ?? []))['notifications'] ?? [];

        return is_array($notifications) ? $notifications : [];
    }
}
