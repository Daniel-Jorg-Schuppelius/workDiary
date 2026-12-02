<?php
/*
 * Created on   : Sat May 23 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : OpenIssue.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Models\Diary;

use App\Enums\OpenIssue\{OpenIssueEventType, OpenIssueSeverity, OpenIssueSource, OpenIssueStatus, OpenIssueVisibility};
use App\Enums\User\Permission;
use App\Models\Attachments\Attachment;
use App\Models\Communication\Comment;
use App\Models\Concerns\{Auditable, BelongsToOrganization, HasAttachments, HasJournal, HasSqid};
use App\Models\Contracts\GuardsAttachments;
use App\Models\Platform\User;
use App\Support\MorphMap;
use Database\Factories\Diary\OpenIssueFactory;
use Illuminate\Database\Eloquent\{Builder, Model, SoftDeletes};
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, MorphMany, MorphTo};

/**
 * @property int $id
 * @property int $organization_id
 * @property string $subject_type
 * @property int $subject_id
 * @property OpenIssueSource $source_type
 * @property int|null $source_ref_id
 * @property string $title
 * @property string|null $description
 * @property string|null $category
 * @property OpenIssueSeverity $severity
 * @property OpenIssueStatus $status
 * @property int|null $assignee_user_id
 * @property \Illuminate\Support\Carbon|null $due_at
 * @property OpenIssueVisibility $visibility
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property int|null $closed_by_user_id
 * @property string|null $closed_reason
 * @property int $created_by_user_id
 */
class OpenIssue extends Model implements GuardsAttachments {
    use Auditable;
    use HasJournal;

    /** @var class-string<OpenIssueEvent> Journal des Trägers (MVP-864) */
    protected static string $journalClass = OpenIssueEvent::class;

    use BelongsToOrganization;
    use HasAttachments;
    /** @use HasFactory<OpenIssueFactory> */
    use HasFactory;
    use HasSqid;

    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'subject_type',
        'subject_id',
        'source_type',
        'source_ref_id',
        'title',
        'description',
        'category',
        'severity',
        'status',
        'assignee_user_id',
        'due_at',
        'visibility',
        'closed_at',
        'closed_by_user_id',
        'closed_reason',
        'created_by_user_id',
    ];

    protected $casts = [
        'source_type' => OpenIssueSource::class,
        'severity' => OpenIssueSeverity::class,
        'status' => OpenIssueStatus::class,
        'visibility' => OpenIssueVisibility::class,
        'due_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    /**
     * Punkte, die der Nutzer sehen darf: alle mit `openIssue.viewAny`, sonst
     * eigene, zugewiesene und die an Aufträgen, an denen er beteiligt ist
     * (Konzept „Offene Punkte“ §7).
     *
     * @param  Builder<OpenIssue>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void {
        if ($user->isAdmin() || $user->can(Permission::OpenIssueViewAny->value)) {
            return;
        }
        if (! $user->can(Permission::OpenIssueView->value)) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(static function (Builder $visible) use ($user): void {
            $visible->where('assignee_user_id', $user->id)
                ->orWhere('created_by_user_id', $user->id)
                ->orWhere(static function (Builder $orders) use ($user): void {
                    $orders->where('subject_type', MorphMap::alias(DiaryEntry::class))
                        ->whereIn('subject_id', DiaryEntry::query()->withParticipant($user)->select('id'));
                });
        });
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /**
     * Folgeaufträge (Feature 139, beliebig viele seit MVP-991), älteste zuerst.
     *
     * @return BelongsToMany<DiaryEntry, $this>
     */
    public function followUps(): BelongsToMany {
        return $this->belongsToMany(DiaryEntry::class, 'open_issue_follow_ups')->withPivot(['organization_id', 'created_by'])->withTimestamps()->orderBy('open_issue_follow_ups.id');
    }

    /** @return MorphMany<Comment, $this> */
    public function comments(): MorphMany {
        /** @var MorphMany<Comment, $this> $relation */
        $relation = $this->morphMany(Comment::class, 'commentable')->orderBy('created_at');

        return $relation;
    }

    /** Ein geschlossener Punkt ist Nachweis: Anhänge kommen weder dazu noch weg. */
    public function attachmentsLocked(?Attachment $attachment = null): bool {
        return $this->status->isClosed();
    }

    public function attachmentAdded(Attachment $attachment, ?User $actor): void {
        $this->record(OpenIssueEventType::AttachmentAdded, ['attachment_id' => $attachment->id, 'name' => $attachment->original_name], $actor);
    }

    public function attachmentRemoved(Attachment $attachment, ?User $actor): void {
        $this->record(OpenIssueEventType::AttachmentRemoved, ['attachment_id' => $attachment->id, 'name' => $attachment->original_name], $actor);
    }
}
