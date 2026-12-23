<?php
/*
 * Created on   : Tue May 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : Task.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Project;

use App\Casts\MoneyCast;
use App\Enums\Task\{TaskPriority, TaskStatus};
use App\Enums\User\Permission;
use App\Models\Concerns\{BelongsToOrganization, HasAttachments, HasSqid, Searchable};
use App\Models\Platform\{Team, User};
use App\Models\Time\TimeEntry;
use Database\Factories\Project\TaskFactory;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int|null $project_id
 * @property int|null $milestone_id
 * @property int|null $parent_task_id
 * @property int|null $created_by
 * @property int|null $assigned_to
 * @property string $title
 * @property string|null $description
 * @property TaskStatus $status
 * @property TaskPriority $priority
 * @property Carbon|null $due_date
 * @property Carbon|null $start_date
 * @property int|null $position
 * @property \CommonToolkit\ValueObjects\Money|null $hourly_rate
 * @property \CommonToolkit\ValueObjects\Money|null $internal_rate
 * @property int|null $time_budget
 * @property \CommonToolkit\ValueObjects\Money|null $budget
 * @property string|null $budget_type
 * @property bool $billable
 * @property bool $is_global
 * @property string|null $color
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Task extends Model {
    use BelongsToOrganization;
    use HasAttachments;

    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    use HasSqid;
    use Searchable;

    protected $fillable = [
        'organization_id',
        'project_id',
        'milestone_id',
        'parent_task_id',
        'created_by',
        'assigned_to',
        'title',
        'description',
        'status',
        'priority',
        'due_date',
        'start_date',
        'position',
        'hourly_rate',
        'internal_rate',
        'time_budget',
        'budget',
        'budget_type',
        'billable',
        'is_global',
        'color',
        'archived_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'due_date' => 'date',
        'start_date' => 'date',
        'archived_at' => 'datetime',
        'hourly_rate' => MoneyCast::class . ':currency,2',
        'internal_rate' => MoneyCast::class . ':currency,2',
        'budget' => MoneyCast::class . ':currency,2',
        'time_budget' => 'integer',
        'billable' => 'boolean',
        'is_global' => 'boolean',
        'status' => TaskStatus::class,
        'priority' => TaskPriority::class,
    ];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Milestone, $this> */
    public function milestone(): BelongsTo {
        return $this->belongsTo(Milestone::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function parent(): BelongsTo {
        return $this->belongsTo(Task::class, 'parent_task_id');
    }

    /** @return HasMany<Task, $this> */
    public function subTasks(): HasMany {
        return $this->hasMany(Task::class, 'parent_task_id');
    }

    /**
     * Primärer Bearbeiter (= erster Eintrag aus {@see assignees()}). Bleibt für
     * API/Reports/Filter erhalten und wird über {@see syncAssignees()} gepflegt.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Alle Bearbeiter dieser Aufgabe (Mehrfach-Zuweisung an Team-Mitglieder).
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<User, $this>
     */
    public function assignees(): \Illuminate\Database\Eloquent\Relations\BelongsToMany {
        return $this->belongsToMany(User::class, 'task_user')->withTimestamps();
    }

    /**
     * Setzt die Bearbeiter (Pivot) und hält den primären `assigned_to` auf dem
     * ersten Eintrag synchron.
     *
     * @param  list<int>  $userIds
     */
    public function syncAssignees(array $userIds): void {
        $ids = array_values(array_unique(array_map('intval', $userIds)));
        $this->assignees()->sync($ids);
        $this->forceFill(['assigned_to' => $ids[0] ?? null])->save();
    }

    /**
     * Was die Person öffnen kann (MVP-2087): mit Projektrecht alle Aufgaben,
     * sonst die globalen und die eigenen (angelegt oder bearbeitet) — wie
     * {@see \App\Policies\Project\TaskPolicy::view()}.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder {
        if ($user->isAdmin() || $user->can(Permission::ProjectView->value)) {
            return $query;
        }

        return $query->where(static fn (Builder $q) => $q->where('is_global', true)
            ->orWhere('created_by', $user->id)
            ->orWhere('assigned_to', $user->id)
            ->orWhereHas('assignees', static fn (Builder $a) => $a->whereKey($user->id)));
    }

    /** Gegenstück zu {@see scopeVisibleTo()} für eine geladene Aufgabe. */
    public function isVisibleTo(User $user): bool {
        if ($user->isAdmin() || $user->can(Permission::ProjectView->value) || $this->is_global) {
            return true;
        }
        if ((int) $this->created_by === (int) $user->id || (int) $this->assigned_to === (int) $user->id) {
            return true;
        }

        return $this->assignees()->whereKey($user->id)->exists();
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany {
        return $this->hasMany(TimeEntry::class);
    }

    public function statusLabel(): string {
        return $this->status->label();
    }

    public function statusTone(): string {
        return $this->status->tone();
    }

    public function priorityLabel(): string {
        return $this->priority->label();
    }

    public function priorityTone(): string {
        return $this->priority->tone();
    }

    public function priorityColor(): string {
        return $this->priority->color();
    }

    /**
     * Agiles Arbeitselement (Feature 064) — Beistelltabelle 1:1; der Task
     * bleibt das führende Aufgabenmodell.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<\App\Models\Agile\AgileWorkItem, $this>
     */
    public function agileWorkItem(): \Illuminate\Database\Eloquent\Relations\HasOne {
        return $this->hasOne(\App\Models\Agile\AgileWorkItem::class, 'task_id');
    }

    /** @return list<string> */
    protected function searchableColumns(): array {
        return ['title', 'description'];
    }
}
