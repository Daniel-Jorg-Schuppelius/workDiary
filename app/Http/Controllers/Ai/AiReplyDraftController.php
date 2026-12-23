<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : AiReplyDraftController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Ai;

use App\Enums\User\Permission;
use App\Http\Controllers\Ai\Concerns\ReadsInstructionChoice;
use App\Http\Controllers\Concerns\ResolvesCurrentOrganization;
use App\Http\Controllers\Controller;
use App\Models\Communication\CommunicationNote;
use App\Models\Customer\CustomerQuery;
use App\Models\MailClient\MailMessage;
use App\Models\ServiceTicket\ServiceTicket;
use App\Services\Ai\Dto\AiInstructedText;
use App\Services\Ai\Exceptions\AiException;
use App\Services\Ai\Suggestions\ReplyDraftService;
use App\Services\Licensing\ModuleStatusResolver;
use App\Services\UI\RichText\PlainTextParagraphs;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Gate;

/**
 * „Entwurf vorschlagen“ in Antworten (Feature 216, MVP-2064): liefert den
 * Entwurf als Text und HTML für den Editor. Gespeichert oder gesendet wird
 * nichts; das geschieht nur über das Antwortformular. `ai_instruction` wählt
 * eine freigegebene Anweisung (MVP-2076), sonst gilt der Standard.
 */
class AiReplyDraftController extends Controller {
    use ReadsInstructionChoice;
    use ResolvesCurrentOrganization;

    public function __construct(private readonly ReplyDraftService $drafts) {}

    public function note(Request $request, CommunicationNote $note): JsonResponse {
        Gate::authorize('reply', $note);

        return $this->respond(fn (): AiInstructedText => $this->drafts->forNote($note, $this->authUser(), $this->instructionChoice($request)));
    }

    public function ticket(Request $request, ServiceTicket $ticket): JsonResponse {
        Gate::authorize(Permission::ServiceTicketUpdate->value);
        Gate::authorize('view', $ticket);

        return $this->respond(fn (): AiInstructedText => $this->drafts->forTicket($ticket, $this->authUser(), $this->instructionChoice($request)));
    }

    /** Gleiche Schranke wie die Antwort auf der Rückfragenliste. */
    public function query(Request $request, CustomerQuery $customerQuery): JsonResponse {
        $user = $this->authUser();
        abort_unless($user->isAdmin() || $user->can(Permission::ProtocolCustomerQueryManage->value), 403);

        return $this->respond(fn (): AiInstructedText => $this->drafts->forQuery($customerQuery, $user, $this->instructionChoice($request)));
    }

    /** Antworten verlangt Bearbeitungsrecht am Postfach, wie der Antwortdialog; die Route liegt außerhalb des Modul-Gates `mailclient.*`. */
    public function mail(Request $request, MailMessage $message, ModuleStatusResolver $modules): JsonResponse {
        abort_unless($modules->isActiveFor($this->currentOrganization(), 'module.mailclient'), 404);
        abort_if($message->remote_deleted_at !== null, 404);
        Gate::authorize('update', $message);

        return $this->respond(fn (): AiInstructedText => $this->drafts->forMail($message, $this->authUser(), $this->instructionChoice($request)));
    }

    /** @param callable(): AiInstructedText $draft */
    private function respond(callable $draft): JsonResponse {
        abort_unless(Gate::allows(Permission::AiUse->value), 403);

        try {
            $result = $draft();
        } catch (AiException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['text' => $result->text, 'html' => PlainTextParagraphs::toHtml($result->text), 'instruction' => $result->instructionLabel !== null ? __('ai_instructions.used', ['label' => $result->instructionLabel]) : null]);
    }
}
