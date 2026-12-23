<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTemplates.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Compose\Templates;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Models\Customer\Customer;
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\{MailDraft, MailTemplateAttachment};
use App\Models\Platform\{Organization, User};
use App\Services\Attachments\FileAttacher;
use App\Services\Invoicing\TextBlocks\TextPlaceholders;
use App\Services\MailClient\Compose\Exceptions\MailDraftConflictException;
use App\Services\MailClient\Compose\{MailDraftFiles, MailDraftService};
use App\Services\UI\RichText\PlainTextParagraphs;
use App\Support\SqidEncoder;
use CommonToolkit\Helper\Data\{EmailHelper, NumberHelper};
use CommonToolkit\Helper\Data\HTML\{HTMLSanitizer, HTMLSanitizerPolicy};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Mailvorlagen (Feature 209, MVP-2090) im Katalog `text_blocks`: Belegart
 * {@see TextBlockDocument::Email}, Position Mail, der Text als bereinigtes
 * HTML je Sprache. Persönliche Vorlagen gehören ihrer Eigentümerin, gemeinsame
 * pflegt, wer auch die Textbausteine pflegt (Abrechnung verwalten).
 *
 * Eine Vorlage füllt nur den Text und hängt Kopien ihrer Dateien an; Empfänger
 * und Betreff bleiben, wie sie sind. Platzhalter kommen aus
 * {@see TextPlaceholders} und werden vor dem Einsetzen maskiert, danach wird
 * das Ergebnis erneut bereinigt — eine Vorlage umgeht keine Schutzregel.
 */
final class MailTemplates {
    public const int MAX_NAME_LENGTH = 120;

    public const int MAX_HTML_LENGTH = 50000;

    public const int MAX_ATTACHMENTS = 10;

    public function __construct(
        private readonly MailDraftFiles $files,
        private readonly MailDraftService $drafts,
    ) {}

    /**
     * Gemeinsame und eigene Vorlagen der Organisation, nach Reihenfolge und Name.
     *
     * @return Builder<TextBlock>
     */
    public function query(User $user, int $organizationId, bool $activeOnly = true): Builder {
        return TextBlock::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('slot', TextBlockSlot::Mail->value)
            ->whereJsonContains('document_kinds', TextBlockDocument::Email->value)
            ->where(static fn ($query) => $query->whereNull('owner_user_id')->orWhere('owner_user_id', (int) $user->id))
            ->when($activeOnly, static fn ($query) => $query->where('is_active', true))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id');
    }

    /** @return Collection<int, TextBlock> */
    public function forUser(User $user, int $organizationId, bool $activeOnly = true): Collection {
        return $this->query($user, $organizationId, $activeOnly)->get()->toBase();
    }

    /** Vorlage aus einer Kennung (Sqid), nur wenn die Person sie sehen darf. */
    public function find(User $user, int $organizationId, string $sqid): ?TextBlock {
        $id = app(SqidEncoder::class)->decode(TextBlock::class, $sqid);

        return $id === null ? null : $this->query($user, $organizationId, false)->whereKey($id)->first();
    }

    public function canEdit(User $user, TextBlock $template): bool {
        return $template->isPersonal() ? (int) $template->owner_user_id === (int) $user->id : $user->canManageBilling();
    }

    /** @return Collection<int, MailTemplateAttachment> */
    public function attachments(TextBlock $template): Collection {
        return MailTemplateAttachment::query()->withoutGlobalScopes()
            ->where('text_block_id', (int) $template->id)
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /**
     * Legt an bzw. schreibt fort. Gemeinsam oder persönlich entscheidet der
     * Aufrufer nach {@see User::canManageBilling()}; neue Dateien verschwinden
     * wieder, wenn etwas scheitert.
     *
     * @param  list<UploadedFile>  $uploads
     *
     * @throws ValidationException
     */
    public function save(User $user, int $organizationId, ?TextBlock $template, string $name, string $html, bool $shared, array $uploads = []): TextBlock {
        $clean = (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean($html);
        $locale = app()->getLocale();
        $stored = [];
        try {
            return DB::transaction(function () use ($user, $organizationId, $template, $name, $clean, $shared, $uploads, $locale, &$stored): TextBlock {
                $block = $template !== null
                    ? TextBlock::query()->withoutGlobalScopes()->whereKey($template->getKey())->lockForUpdate()->firstOrFail()
                    : new TextBlock([
                        'organization_id' => $organizationId,
                        'key' => 'mail_' . Str::lower(Str::random(24)),
                        'slot' => TextBlockSlot::Mail,
                        'document_kinds' => [TextBlockDocument::Email->value],
                        'is_default' => false,
                        'is_active' => true,
                        'sort_order' => 0,
                        'created_by' => (int) $user->id,
                    ]);
                $block->forceFill([
                    'name' => $name,
                    'texts' => [...(array) $block->texts, $locale => $clean],
                    'owner_user_id' => $shared ? null : ($block->owner_user_id ?? (int) $user->id),
                    'updated_by' => (int) $user->id,
                ])->save();

                $this->assertLimits($block, $uploads);
                foreach ($uploads as $file) {
                    $meta = $this->files->storeTemplate($organizationId, $file);
                    $stored[] = $meta['storage_path'];
                    MailTemplateAttachment::query()->withoutGlobalScopes()->forceCreate([
                        ...$meta,
                        'organization_id' => $organizationId,
                        'text_block_id' => (int) $block->id,
                        'created_by' => (int) $user->id,
                    ]);
                }

                return $block;
            });
        } catch (Throwable $e) {
            $this->files->delete($stored);

            throw $e;
        }
    }

    public function removeAttachment(MailTemplateAttachment $attachment): void {
        $path = $attachment->storage_path;
        $attachment->delete();
        $this->files->delete([$path]);
    }

    public function delete(TextBlock $template): void {
        $paths = $this->attachments($template)->pluck('storage_path')->all();
        DB::transaction(static fn (): ?bool => $template->delete());
        $this->files->delete($paths);
    }

    /**
     * Text der Vorlage als bereinigtes HTML: Sprache der Person, sonst der
     * Organisation, sonst der erste. Reiner Text (aus der Textbaustein-
     * Verwaltung) wird maskiert zu Absätzen.
     */
    public function html(TextBlock $template): string {
        $fallback = Organization::query()->whereKey($template->organization_id)->value('locale');
        $text = $template->textFor(app()->getLocale(), is_string($fallback) ? $fallback : null)
            ?? collect((array) $template->texts)->map(static fn (mixed $t): string => trim((string) $t))->first(static fn (string $t): bool => $t !== '');
        if ($text === null) {
            return '';
        }

        // Gespeichert wird immer bereinigtes HTML, das mit einem Block beginnt; alles andere ist Text.
        return preg_match('/^\s*<(?:p|ul|ol)>/', $text) === 1 ? (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean($text) : PlainTextParagraphs::toHtml($text);
    }

    /**
     * Fügt die Vorlage in einen gespeicherten Entwurf ein: Kopien der Dateien
     * als neuer Stand, dazu der Text mit eingesetzten Werten für den ersten
     * Empfänger. Den Text setzt der Editor an der Schreibmarke ein.
     *
     * @return array{draft: MailDraft, html: string}
     *
     * @throws MailDraftConflictException
     * @throws ValidationException
     */
    public function apply(User $user, MailDraft $draft, TextBlock $template, int $expectedVersion): array {
        $copies = [];
        try {
            foreach ($this->attachments($template) as $attachment) {
                $path = $this->files->copyTemplateFile((int) $draft->organization_id, $attachment->storage_path);
                if ($path === null) {
                    throw ValidationException::withMessages(['template' => (string) __('mailclient_templates.error.attachment_missing', ['name' => $attachment->filename])]);
                }
                $copies[] = ['filename' => $attachment->filename, 'mime' => $attachment->mime, 'size_bytes' => (int) $attachment->size_bytes, 'storage_path' => $path];
            }
            $saved = $copies === [] ? $draft : $this->drafts->attachCopies($draft, $expectedVersion, $copies);
        } catch (Throwable $e) {
            $this->files->delete(array_column($copies, 'storage_path'));

            throw $e;
        }
        $organization = Organization::query()->find($draft->organization_id);
        $values = array_map(
            static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8'),
            TextPlaceholders::email($this->recipientCustomer($user, $draft), $organization instanceof Organization ? $organization : null),
        );

        return ['draft' => $saved, 'html' => (new HTMLSanitizer(HTMLSanitizerPolicy::richText()))->clean(TextPlaceholders::fill($this->html($template), $values))];
    }

    /** Kunde zur ersten Adresse in „An“; nur, wer Kunden sehen darf, bekommt deren Angaben. */
    private function recipientCustomer(User $user, MailDraft $draft): ?Customer {
        $address = EmailHelper::normalize((string) ($draft->to_addresses[0]['address'] ?? ''));
        if ($address === '' || ! Gate::forUser($user)->allows('viewAny', Customer::class)) {
            return null;
        }

        return Customer::query()->withoutGlobalScopes()
            ->where('organization_id', (int) $draft->organization_id)
            ->whereNull('archived_at')
            ->withoutCollective()
            ->whereRaw('lower(email) = ?', [$address])
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  list<UploadedFile>  $uploads
     *
     * @throws ValidationException
     */
    private function assertLimits(TextBlock $template, array $uploads): void {
        if ($uploads === []) {
            return;
        }
        $existing = $this->attachments($template);
        $bytes = array_sum(array_map(static fn (UploadedFile $file): int => (int) $file->getSize(), $uploads));
        if ($existing->count() + count($uploads) > self::MAX_ATTACHMENTS) {
            throw ValidationException::withMessages(['attachments' => (string) __('mailclient_compose.error.too_many_attachments', ['max' => self::MAX_ATTACHMENTS])]);
        }
        if ((int) $existing->sum('size_bytes') + $bytes > MailDraftService::MAX_TOTAL_BYTES) {
            throw ValidationException::withMessages(['attachments' => (string) __('mailclient_compose.error.attachments_total', ['size' => NumberHelper::formatBytes(MailDraftService::MAX_TOTAL_BYTES, 0)])]);
        }
        FileAttacher::ensureQuota($bytes, 'attachments', (int) $template->organization_id);
    }
}
