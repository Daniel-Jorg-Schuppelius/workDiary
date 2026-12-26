<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNotices.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Notices;

use App\Enums\Customer\PartyNoticeLevel;
use App\Models\Customer\{Customer, PartyNotice, PartyNoticeAcknowledgement};
use App\Models\Platform\User;
use App\Models\Supplier\Supplier;
use App\Support\{Sqid, Tz};
use Carbon\{CarbonImmutable, CarbonInterface};
use Illuminate\Database\Eloquent\{Collection, Model};
use Illuminate\Support\Facades\{DB, Gate};

/**
 * Hinweise an Kunde und Lieferant (Feature 213, MVP-2054): welche gelten, wer
 * einen Stopp heute schon bestätigt hat, Anlegen und Ändern mit Fassung.
 * Gezeigt wird nur, wer die Partei sehen darf; abgelaufene Hinweise erscheinen
 * nur in der Pflege.
 */
final class PartyNotices {
    /** @var list<class-string<Model>> Parteien mit Hinweisen */
    public const array PARTIES = [Customer::class, Supplier::class];

    /** @return array{party_type: string, party: string} Partei als Routenparameter (Alias und Sqid) */
    public static function partyParams(Model $party): array {
        return ['party_type' => $party->getMorphClass(), 'party' => Sqid::encode($party::class, (int) $party->getKey())];
    }

    /**
     * Partei eines Gegenstands: die Partei selbst oder der Kunde bzw.
     * Lieferant eines Vorgangs (Auftrag, Angebot, Rechnung, Ticket, Projekt).
     */
    public function partyOf(Model $subject): ?Model {
        if (in_array($subject::class, self::PARTIES, true)) {
            return $subject;
        }
        foreach (['customer_id' => Customer::class, 'supplier_id' => Supplier::class] as $column => $class) {
            $id = $subject->getAttribute($column);
            if ($id !== null) {
                return $class::query()->where('organization_id', $subject->getAttribute('organization_id'))->find((int) $id);
            }
        }

        return null;
    }

    /**
     * Gültige Hinweise der Partei, Stopp zuerst, jüngste vorn; leer ohne Leserecht.
     *
     * @return Collection<int, PartyNotice>
     */
    public function activeFor(Model $party, User $viewer): Collection {
        if (! Gate::forUser($viewer)->allows('viewParty', [PartyNotice::class, $party])) {
            return new Collection;
        }

        return PartyNotice::query()->ofParty($party)->activeOn(Tz::today())
            ->with(['creator:id,name', 'editor:id,name'])
            ->get()
            ->sort(static fn (PartyNotice $a, PartyNotice $b): int => [$a->level->rank(), -$a->id] <=> [$b->level->rank(), -$b->id])
            ->values();
    }

    /**
     * Abgelaufene Hinweise — nur für die Pflege, sonst nirgends.
     *
     * @return Collection<int, PartyNotice>
     */
    public function expiredFor(Model $party): Collection {
        return PartyNotice::query()->ofParty($party)->expiredOn(Tz::today())->orderByDesc('valid_until')->get();
    }

    /**
     * Stopp-Hinweise, deren aktuelle Fassung die Person heute noch nicht bestätigt hat.
     *
     * @param  Collection<int, PartyNotice>  $notices
     * @return Collection<int, PartyNotice>
     */
    public function unacknowledgedStops(Collection $notices, User $viewer): Collection {
        $stops = $notices->filter(static fn (PartyNotice $notice): bool => $notice->level->requiresAcknowledgement());
        if ($stops->isEmpty()) {
            return new Collection;
        }
        $acknowledged = $this->acknowledgedToday($stops, $viewer);

        return $stops->reject(static fn (PartyNotice $notice): bool => isset($acknowledged[$notice->id . ':' . $notice->version]))->values();
    }

    /**
     * Heutige Bestätigungen der Person je Hinweis und Fassung.
     *
     * @param  Collection<int, PartyNotice>  $notices
     * @return array<string, CarbonInterface> "id:fassung" → Zeitpunkt
     */
    public function acknowledgedToday(Collection $notices, User $viewer): array {
        if ($notices->isEmpty()) {
            return [];
        }
        $today = Tz::today();
        $acknowledged = [];
        PartyNoticeAcknowledgement::query()
            ->whereIn('party_notice_id', $notices->modelKeys())
            ->where('user_id', $viewer->id)
            ->whereBetween('acknowledged_at', Tz::dayBounds($today, $today))
            ->get(['party_notice_id', 'notice_version', 'acknowledged_at'])
            ->each(static function (PartyNoticeAcknowledgement $ack) use (&$acknowledged): void {
                $acknowledged[$ack->party_notice_id . ':' . $ack->notice_version] = $ack->acknowledged_at;
            });

        return $acknowledged;
    }

    /**
     * „Verstanden“ für alle heute noch offenen Stopp-Hinweise der Partei.
     *
     * @return int Zahl der neuen Bestätigungen
     */
    public function acknowledge(Model $party, User $viewer): int {
        $open = $this->unacknowledgedStops($this->activeFor($party, $viewer), $viewer);
        $now = CarbonImmutable::now();
        foreach ($open as $notice) {
            PartyNoticeAcknowledgement::query()->create([
                'organization_id' => $notice->organization_id,
                'party_notice_id' => $notice->id,
                'user_id' => $viewer->id,
                'notice_version' => $notice->version,
                'acknowledged_at' => $now,
            ]);
        }

        return $open->count();
    }

    public function create(Model $party, PartyNoticeLevel $level, string $body, ?CarbonImmutable $validUntil, User $actor): PartyNotice {
        return PartyNotice::query()->create([
            'organization_id' => $party->getAttribute('organization_id'),
            'party_type' => $party->getMorphClass(),
            'party_id' => $party->getKey(),
            'level' => $level,
            'body' => $body,
            'valid_until' => $validUntil,
            'version' => 1,
            'created_by' => $actor->id,
            'updated_by' => $actor->id,
        ]);
    }

    /** Neue Fassung, sobald sich Stufe, Text oder Ablauf ändern — eine Bestätigung gilt nur für ihre Fassung. */
    public function update(PartyNotice $notice, PartyNoticeLevel $level, string $body, ?CarbonImmutable $validUntil, User $actor): PartyNotice {
        return DB::transaction(static function () use ($notice, $level, $body, $validUntil, $actor): PartyNotice {
            $locked = PartyNotice::query()->lockForUpdate()->findOrFail($notice->id);
            $locked->fill(['level' => $level, 'body' => $body, 'valid_until' => $validUntil]);
            if ($locked->isDirty(['level', 'body', 'valid_until'])) {
                $locked->version = $locked->version + 1;
                $locked->updated_by = $actor->id;
                $locked->save();
            }

            return $locked;
        });
    }

    /**
     * Bestätigungen eines Hinweises, jüngste zuerst — Nachweis für die Pflege.
     *
     * @return Collection<int, PartyNoticeAcknowledgement>
     */
    public function acknowledgements(PartyNotice $notice, int $limit = 20): Collection {
        return $notice->acknowledgements()->with('user:id,name')->latest('acknowledged_at')->latest('id')->limit($limit)->get();
    }
}
