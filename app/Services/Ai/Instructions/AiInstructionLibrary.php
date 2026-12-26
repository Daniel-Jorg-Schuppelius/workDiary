<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiInstructionLibrary.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Ai\Instructions;

use App\Enums\Ai\{AiInstructionCapability, AiInstructionStatus};
use App\Models\Ai\{AiInstruction, AiInstructionVersion};
use App\Models\Platform\{Organization, User};
use App\Services\Ai\Dto\AiInstructionText;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Support\CustomerNameMasker;
use App\Support\Sqid;
use Illuminate\Support\{Carbon, Collection};
use Illuminate\Support\Facades\DB;

/**
 * Anweisungsbibliothek (Feature 025, MVP-2076): Anweisungen mit Fassungen
 * anlegen, Entwürfe schreiben, freigeben (nie durch die Person, die die
 * Fassung verfasst oder zuletzt bearbeitet hat), zurückziehen und für den
 * Aufruf auflösen. Je Anweisung ist höchstens eine Fassung freigegeben; je
 * Fähigkeit ist genau eine Anweisung mit freigegebener Fassung Standard,
 * solange es eine gibt.
 *
 * Wer freigibt, zurückzieht oder den Standard setzt, sperrt alle Anweisungen
 * der Fähigkeit in Reihenfolge der ID — so wechselt der Standard nie doppelt.
 */
final class AiInstructionLibrary {
    public const int PURPOSE_MAX = 160;

    public const int BODY_MAX = 4000;

    public function __construct(private readonly CustomerNameMasker $masker) {}

    public function create(Organization $organization, User $author, AiInstructionCapability $capability, string $purpose, string $body): AiInstruction {
        return DB::transaction(function () use ($organization, $author, $capability, $purpose, $body): AiInstruction {
            $instruction = AiInstruction::query()->create([
                'organization_id' => $organization->id,
                'capability' => $capability,
                'purpose' => trim($purpose),
                'is_default' => false,
                'created_by' => $author->id,
                'updated_by' => $author->id,
            ]);
            AiInstructionVersion::query()->create([
                'organization_id' => $organization->id,
                'ai_instruction_id' => $instruction->id,
                'version_no' => 1,
                'body' => trim($body),
                'status' => AiInstructionStatus::Draft,
                'created_by' => $author->id,
                'updated_by' => $author->id,
            ]);

            return $instruction;
        });
    }

    /** Den offenen Entwurf ändern oder eine neue Fassung als Entwurf beginnen; die freigegebene bleibt bis zur Freigabe in Gebrauch. */
    public function saveDraft(AiInstruction $instruction, User $editor, string $purpose, string $body): AiInstructionVersion {
        return DB::transaction(function () use ($instruction, $editor, $purpose, $body): AiInstructionVersion {
            $locked = AiInstruction::query()->whereKey($instruction->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->purpose !== trim($purpose)) {
                $locked->forceFill(['purpose' => trim($purpose), 'updated_by' => $editor->id])->save();
            }
            $draft = AiInstructionVersion::query()
                ->where('ai_instruction_id', $locked->id)
                ->where('status', AiInstructionStatus::Draft->value)
                ->lockForUpdate()
                ->first();
            if ($draft !== null) {
                if ($draft->body !== trim($body)) {
                    $draft->forceFill(['body' => trim($body), 'updated_by' => $editor->id])->save();
                }

                return $draft;
            }

            return AiInstructionVersion::query()->create([
                'organization_id' => $locked->organization_id,
                'ai_instruction_id' => $locked->id,
                'version_no' => (int) AiInstructionVersion::query()->where('ai_instruction_id', $locked->id)->max('version_no') + 1,
                'body' => trim($body),
                'status' => AiInstructionStatus::Draft,
                'created_by' => $editor->id,
                'updated_by' => $editor->id,
            ]);
        });
    }

    /** @throws AiException eigene Fassung oder kein Entwurf */
    public function approve(AiInstructionVersion $version, User $approver): AiInstructionVersion {
        return DB::transaction(function () use ($version, $approver): AiInstructionVersion {
            $owner = AiInstruction::query()->whereKey($version->ai_instruction_id)->firstOrFail();
            $siblings = $this->lockCapability($owner);
            $instruction = $siblings->firstWhere('id', $owner->id) ?? $owner;
            $locked = AiInstructionVersion::query()->whereKey($version->getKey())->lockForUpdate()->firstOrFail();
            if (! $locked->status->canTransitionTo(AiInstructionStatus::Approved)) {
                throw new AiException((string) __('ai_instructions.error.not_draft'));
            }
            if ($locked->isWrittenBy($approver)) {
                throw new AiException((string) __('ai_instructions.error.own_version'));
            }

            $previous = AiInstructionVersion::query()
                ->where('ai_instruction_id', $instruction->id)
                ->where('status', AiInstructionStatus::Approved->value)
                ->lockForUpdate()
                ->first();
            if ($previous !== null && $previous->status->canTransitionTo(AiInstructionStatus::Superseded)) {
                $previous->forceFill(['status' => AiInstructionStatus::Superseded])->save();
            }
            $locked->forceFill([
                'status' => AiInstructionStatus::Approved,
                'approved_by' => $approver->id,
                'approved_at' => Carbon::now(),
            ])->save();

            if ($siblings->every(static fn (AiInstruction $sibling): bool => ! $sibling->is_default || (int) $sibling->id === (int) $instruction->id)) {
                $instruction->forceFill(['is_default' => true])->save();
            }

            return $locked;
        });
    }

    /** Die freigegebene Fassung aus dem Gebrauch nehmen; der Standard geht an die zuletzt freigegebene andere Anweisung. */
    public function withdraw(AiInstruction $instruction, User $actor): void {
        DB::transaction(function () use ($instruction, $actor): void {
            $siblings = $this->lockCapability($instruction);
            $locked = $siblings->firstWhere('id', $instruction->id) ?? throw new AiException((string) __('ai_instructions.error.not_approved'));
            $approved = AiInstructionVersion::query()
                ->where('ai_instruction_id', $locked->id)
                ->where('status', AiInstructionStatus::Approved->value)
                ->lockForUpdate()
                ->first();
            if ($approved === null || ! $approved->status->canTransitionTo(AiInstructionStatus::Withdrawn)) {
                throw new AiException((string) __('ai_instructions.error.not_approved'));
            }
            $approved->forceFill([
                'status' => AiInstructionStatus::Withdrawn,
                'withdrawn_by' => $actor->id,
                'withdrawn_at' => Carbon::now(),
            ])->save();

            if ($locked->is_default) {
                $locked->forceFill(['is_default' => false])->save();
                $this->promoteDefault($siblings->reject(static fn (AiInstruction $sibling): bool => (int) $sibling->id === (int) $locked->id));
            }
        });
    }

    /** Einen Entwurf verwerfen, ohne ihn freizugeben. */
    public function discardDraft(AiInstructionVersion $version, User $actor): void {
        DB::transaction(function () use ($version, $actor): void {
            $locked = AiInstructionVersion::query()->whereKey($version->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== AiInstructionStatus::Draft || ! $locked->status->canTransitionTo(AiInstructionStatus::Withdrawn)) {
                throw new AiException((string) __('ai_instructions.error.not_draft'));
            }
            $locked->forceFill([
                'status' => AiInstructionStatus::Withdrawn,
                'withdrawn_by' => $actor->id,
                'withdrawn_at' => Carbon::now(),
            ])->save();
        });
    }

    public function makeDefault(AiInstruction $instruction): void {
        DB::transaction(function () use ($instruction): void {
            $siblings = $this->lockCapability($instruction);
            $approved = AiInstructionVersion::query()
                ->where('ai_instruction_id', $instruction->id)
                ->where('status', AiInstructionStatus::Approved->value)
                ->exists();
            if (! $approved) {
                throw new AiException((string) __('ai_instructions.error.not_approved'));
            }
            foreach ($siblings as $sibling) {
                $default = (int) $sibling->id === (int) $instruction->id;
                if ($sibling->is_default !== $default) {
                    $sibling->forceFill(['is_default' => $default])->save();
                }
            }
        });
    }

    /**
     * Anweisungen mit freigegebener Fassung, Standard zuerst.
     *
     * @return Collection<int, AiInstruction>
     */
    public function approved(Organization $organization, AiInstructionCapability $capability): Collection {
        return AiInstruction::query()
            ->where('organization_id', $organization->id)
            ->where('capability', $capability->value)
            ->whereHas('approvedVersion')
            ->with('approvedVersion')
            ->orderByDesc('is_default')
            ->orderBy('purpose')
            ->get();
    }

    /**
     * Anweisung für einen Aufruf: die gewählte, sonst der Standard, sonst keine
     * (dann gilt die eingebaute Anweisung). Gewählt werden darf nur eine
     * freigegebene Anweisung derselben Fähigkeit. Kundennamen im Text sind
     * maskiert wie in der Nachricht selbst.
     *
     * @throws AiException gewählte Anweisung unbekannt oder nicht freigegeben
     */
    public function resolve(Organization $organization, AiInstructionCapability $capability, ?string $choice = null): ?AiInstructionText {
        $version = $this->chosenVersion($organization, $capability, $choice);

        return $version !== null
            ? new AiInstructionText((int) $version->id, $this->masker->mask($organization, $version->body), $version->label())
            : null;
    }

    /** Fassung, die ein Aufruf ohne Wahl heute nähme (null = eingebaute Anweisung). */
    public function defaultVersionId(Organization $organization, AiInstructionCapability $capability): ?int {
        $version = $this->chosenVersion($organization, $capability, null);

        return $version !== null ? (int) $version->id : null;
    }

    /** @throws AiException gewählte Anweisung unbekannt oder nicht freigegeben */
    private function chosenVersion(Organization $organization, AiInstructionCapability $capability, ?string $choice): ?AiInstructionVersion {
        $approved = $this->approved($organization, $capability);
        $choice = $choice !== null ? trim($choice) : '';
        if ($choice !== '') {
            $id = Sqid::decode(AiInstruction::class, $choice);
            $instruction = $id !== null ? $approved->firstWhere('id', $id) : null;
            if ($instruction === null) {
                throw new AiException((string) __('ai_instructions.error.not_approved'));
            }
        } else {
            $instruction = $approved->first(static fn (AiInstruction $candidate): bool => $candidate->is_default);
        }
        $version = $instruction?->approvedVersion;
        $version?->setRelation('instruction', $instruction);

        return $version;
    }

    /**
     * Alle Anweisungen der Fähigkeit gesperrt, nach ID.
     *
     * @return Collection<int, AiInstruction>
     */
    private function lockCapability(AiInstruction $instruction): Collection {
        return AiInstruction::query()
            ->where('organization_id', $instruction->organization_id)
            ->where('capability', $instruction->capability->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /** @param Collection<int, AiInstruction> $candidates gesperrt */
    private function promoteDefault(Collection $candidates): void {
        $next = AiInstructionVersion::query()
            ->whereIn('ai_instruction_id', $candidates->pluck('id')->all())
            ->where('status', AiInstructionStatus::Approved->value)
            ->orderByDesc('approved_at')
            ->orderByDesc('id')
            ->first();
        $instruction = $next !== null ? $candidates->firstWhere('id', $next->ai_instruction_id) : null;
        $instruction?->forceFill(['is_default' => true])->save();
    }
}
