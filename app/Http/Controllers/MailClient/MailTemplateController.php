<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTemplateController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Enums\Invoicing\{TextBlockDocument, TextBlockSlot};
use App\Http\Controllers\Attachments\MailAttachmentController;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\MailClient\SaveMailTemplateRequest;
use App\Models\Invoicing\TextBlock;
use App\Models\MailClient\{MailAccount, MailTemplateAttachment};
use App\Models\Platform\User;
use App\Services\Invoicing\TextBlocks\TextPlaceholders;
use App\Services\MailClient\Compose\{MailDraftFiles, MailDraftService};
use App\Services\MailClient\Compose\Templates\MailTemplates;
use CommonToolkit\Helper\Data\{NumberHelper, StringHelper};
use CommonToolkit\Helper\FileSystem\File;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\Support\Facades\{Gate, Storage};
use Symfony\Component\HttpFoundation\{HeaderUtils, StreamedResponse};

/**
 * Mailvorlagen verwalten (Feature 209, MVP-2090). Jede Person pflegt ihre
 * persönlichen Vorlagen; gemeinsame pflegt, wer Textbausteine pflegt. Eine
 * fremde persönliche Vorlage antwortet wie eine unbekannte (404).
 */
class MailTemplateController extends Controller {
    use ResolvesCurrentOrganization;

    private const int PER_PAGE = 50;

    public function __construct(private readonly MailTemplates $templates) {}

    public function index(): View {
        $user = $this->mailUser();
        $templates = $this->templates->query($user, $this->organizationId(), false)->paginate(self::PER_PAGE)->withQueryString();

        return view('mailclient.compose.templates.index', [
            'templates' => $templates,
            'attachmentCounts' => MailTemplateAttachment::query()->withoutGlobalScopes()
                ->whereIn('text_block_id', $templates->getCollection()->pluck('id')->all())
                ->selectRaw('text_block_id, count(*) as aggregate')
                ->groupBy('text_block_id')
                ->pluck('aggregate', 'text_block_id')
                ->map(static fn (mixed $count): int => (int) $count)
                ->all(),
            'editable' => $templates->getCollection()->filter(fn (TextBlock $t): bool => $this->templates->canEdit($user, $t))->pluck('id')->flip()->all(),
            'canShare' => $user->canManageBilling(),
        ]);
    }

    public function create(): View {
        $user = $this->mailUser();

        return $this->dialog($user, null);
    }

    public function store(SaveMailTemplateRequest $request): RedirectResponse {
        $user = $this->mailUser();
        $this->templates->save($user, $this->organizationId(), null, (string) $request->validated('name'), $request->cleanHtml(), $request->shared(), $request->uploads());

        return redirect()->route('mailclient.templates.index')->with('success', (string) __('mailclient_templates.flash.created'));
    }

    public function edit(string $template): View {
        $user = $this->mailUser();

        return $this->dialog($user, $this->editable($user, $template));
    }

    public function update(SaveMailTemplateRequest $request, string $template): RedirectResponse {
        $user = $this->mailUser();
        $model = $this->editable($user, $template);
        $shared = $model->isPersonal() ? $request->shared() : true;
        $this->templates->save($user, $this->organizationId(), $model, (string) $request->validated('name'), $request->cleanHtml(), $shared, $request->uploads());

        return redirect()->route('mailclient.templates.index')->with('success', (string) __('mailclient_templates.flash.updated'));
    }

    public function destroy(string $template): RedirectResponse {
        $user = $this->mailUser();
        $this->templates->delete($this->editable($user, $template));

        return redirect()->route('mailclient.templates.index')->with('success', (string) __('mailclient_templates.flash.deleted'));
    }

    public function download(string $template, MailTemplateAttachment $attachment): StreamedResponse {
        $user = $this->mailUser();
        $model = $this->templates->find($user, $this->organizationId(), $template);
        abort_unless($model !== null && (int) $attachment->text_block_id === (int) $model->id, 404);
        abort_unless(Storage::disk(MailDraftFiles::DISK)->exists($attachment->storage_path), 404);
        $name = $attachment->filename;

        return Storage::disk(MailDraftFiles::DISK)->download($attachment->storage_path, $name, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, File::sanitizeFilename(StringHelper::toAscii($name), true) ?: 'attachment'),
            'Content-Security-Policy' => MailAttachmentController::DOWNLOAD_CSP,
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroyAttachment(Request $request, string $template, MailTemplateAttachment $attachment): JsonResponse|RedirectResponse {
        $user = $this->mailUser();
        $model = $this->editable($user, $template);
        abort_unless((int) $attachment->text_block_id === (int) $model->id, 404);
        $this->templates->removeAttachment($attachment);

        if ($request->expectsJson()) {
            return response()->json(['removed' => true]);
        }

        return redirect()->back(302, [], route('mailclient.templates.index'))->with('success', (string) __('mailclient_templates.flash.attachment_removed'));
    }

    private function dialog(User $user, ?TextBlock $template): View {
        $placeholders = [];
        foreach (TextPlaceholders::available(TextBlockDocument::Email, TextBlockSlot::Mail) as $name => $label) {
            $placeholders['{{' . $name . '}}'] = $label;
        }

        return view('mailclient.compose.templates._dialog', [
            'template' => $template,
            'html' => $template !== null ? $this->templates->html($template) : '',
            'attachments' => $template !== null ? $this->templates->attachments($template) : collect(),
            'placeholders' => $placeholders,
            'canShare' => $user->canManageBilling(),
            'maxAttachment' => NumberHelper::formatBytes(MailDraftService::maxAttachmentBytes(), 0),
            'maxAttachments' => MailTemplates::MAX_ATTACHMENTS,
        ]);
    }

    private function mailUser(): User {
        Gate::authorize('viewAny', MailAccount::class);

        return $this->authUser();
    }

    private function organizationId(): int {
        return (int) $this->currentOrganization()->id;
    }

    /** Sichtbar und bearbeitbar; eine nur sichtbare gemeinsame Vorlage ergibt 403. */
    private function editable(User $user, string $sqid): TextBlock {
        $template = $this->templates->find($user, $this->organizationId(), $sqid);
        abort_if($template === null, 404);
        abort_unless($this->templates->canEdit($user, $template), 403);

        return $template;
    }
}
