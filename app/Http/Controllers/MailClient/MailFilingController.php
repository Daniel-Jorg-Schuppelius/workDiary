<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailFilingController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\MailClient;

use App\Http\Controllers\Concerns\AuthorizesCarrier;
use App\Http\Controllers\Controller;
use App\Http\Requests\MailClient\StoreMailFilingRequest;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Document\Document;
use App\Models\MailClient\{MailAccount, MailAttachment, MailMessage};
use App\Models\Project\Project;
use App\Services\MailClient\Filing\Exceptions\MailFilingRefusedException;
use App\Services\MailClient\Filing\MailFilingService;
use App\Services\MailClient\MailAccountAccess;
use App\Services\MailClient\Reading\{MailReader, MailReading};
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Übernahme einer Nachricht in die Fachakte (Feature 209, MVP-2044). Ohne
 * Leserecht am Postfach antwortet jede Route mit 404; ohne Recht, Notizen
 * anzulegen, oder ohne Sicht auf das Ziel mit 403; ein Ziel eines anderen
 * Mandanten gibt es nicht (404).
 */
class MailFilingController extends Controller {
    use AuthorizesCarrier;

    private const int ORDER_CHOICES = 200;

    private const int PROJECT_CHOICES = 500;

    public function __construct(
        private readonly MailAccountAccess $access,
        private readonly MailFilingService $filing,
        private readonly MailReader $reader,
    ) {}

    /** Dialog „Zuordnen“: Vorschläge, Auswahl, Anhänge, Hinweis zur Sichtbarkeit. */
    public function create(MailMessage $message): View {
        Gate::authorize('viewAny', MailAccount::class);
        $user = $this->authUser();
        abort_unless($message->remote_deleted_at === null && $this->access->allowsMessage($user, $message), 404);
        Gate::authorize('create', CommunicationNote::class);

        $reading = $this->reader->open($user, $message);
        $suggestions = $this->filing->suggestions($message, $reading->body?->body_text);
        $projects = Project::query()->orderBy('name')->limit(self::PROJECT_CHOICES)->get(['id', 'name', 'customer_id', 'foreign_customer_id']);
        // Ein Nummerntreffer bleibt wählbar, auch jenseits der Listengrenze.
        $missing = array_diff(array_map(static fn (Project $p): int => (int) $p->getKey(), $suggestions->projects), $projects->modelKeys());
        if ($missing !== []) {
            $projects = $projects->concat(Project::query()->whereKey($missing)->get(['id', 'name', 'customer_id', 'foreign_customer_id']))->sortBy('name')->values();
        }

        return view('mailclient.filing._dialog', [
            'message' => $message,
            'suggestions' => $suggestions,
            'filings' => $this->filing->filings($user, $message),
            'attachments' => $reading->attachments->reject(static fn (MailAttachment $a): bool => (bool) $a->is_inline)->values(),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'projects' => $projects,
            'orders' => DiaryEntry::query()->open()->visibleInBulkTo($user)->with('customer:id')
                ->orderByDesc('id')->limit(self::ORDER_CHOICES)->get(['id', 'title', 'start_at', 'customer_id']),
            'bodyFailure' => $reading->body === null ? $reading->failureText() : null,
            'canDocuments' => Gate::allows('create', Document::class),
            'canConfidential' => Gate::allows('manageConfidential', CommunicationNote::class),
        ]);
    }

    public function store(StoreMailFilingRequest $request, MailMessage $message): RedirectResponse {
        Gate::authorize('create', CommunicationNote::class);
        $user = $this->authUser();
        [$kind, $id] = $request->targetChoice();
        $target = $this->filing->target((int) $message->organization_id, $kind, $id);
        abort_if($target === null, 404);
        $this->authorizeCarrier($target);

        $toDocuments = $request->toDocuments();
        $confidential = (bool) $request->validated('confidential', false);
        /** @var list<int> $ids */
        $ids = array_map('intval', (array) $request->validated('attachments', []));
        if ($toDocuments && $ids !== []) {
            Gate::authorize('create', Document::class);
        }
        if ($confidential) {
            Gate::authorize('manageConfidential', CommunicationNote::class);
        }

        $attachments = $ids === [] ? [] : array_values(MailAttachment::query()->withoutGlobalScopes()
            ->where('mail_message_id', $message->getKey())
            ->where('is_inline', false)
            ->whereKey($ids)
            ->orderBy('id')
            ->get()
            ->all());
        abort_if(count($attachments) !== count($ids), 404);

        try {
            $result = $this->filing->file($user, $message, $target, $attachments, $toDocuments, $confidential);
        } catch (MailFilingRefusedException $e) {
            throw ValidationException::withMessages([
                $e->reason === MailFilingRefusedException::BODY_UNAVAILABLE ? 'customer_id' : 'attachments' => self::refusal($e),
            ]);
        } catch (LockTimeoutException) {
            return redirect()->route('mailclient.messages.show', $message)->with('warning', __('mailclient_filing.error.busy'));
        }

        $note = $result->note;
        $where = ['kind' => $note->notableKindLabel(), 'target' => $note->notableLabel()];

        return redirect()->route('mailclient.messages.show', $message)->with(
            $result->created ? 'success' : 'info',
            $result->created ? __('mailclient_filing.flash.created', $where) : __('mailclient_filing.flash.existing', $where),
        );
    }

    private static function refusal(MailFilingRefusedException $e): string {
        $text = (string) __('mailclient_filing.error.' . $e->reason, ['name' => (string) $e->attachmentName]);

        return $e->failure !== null ? $text . ' ' . MailReading::textFor($e->failure) : $text;
    }
}
