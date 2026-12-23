<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PublicLeadIntakeController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Sales;

use App\Exceptions\FieldDocumentConflictException;
use App\Http\Controllers\Concerns\ChecksTenantPublicSurfaces;
use App\Http\Controllers\Controller;
use App\Models\Platform\Organization;
use App\Models\Sales\LeadIntakeLink;
use App\Services\DocumentDesign\IssuerIdentity;
use App\Services\Fields\FieldAutosaver;
use App\Services\Sales\Intake\{ExternalIntakeForm, IntakeKeys, LeadIntakeLinkService};
use App\Support\{CarbonFmt, OrganizationContext};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request, Response};
use RuntimeException;

/**
 * Aufnahmebogen über den befristeten Link (Feature 219, MVP-2075). Der
 * Einstieg ist signiert; er bindet den Link an die (eigene, anonyme)
 * Sitzung — alle weiteren Schritte verlangen Token und diese Bindung.
 * Widerrufen, abgelaufen, abgeschlossen oder unbekannt: dieselbe leere Seite
 * ohne Daten. Die Seite zeigt nur die freigegebenen Felder, enge Angaben
 * (Ausweis, Gesundheit) nicht wieder an, und keine Unterlagen.
 */
final class PublicLeadIntakeController extends Controller {
    use ChecksTenantPublicSurfaces;

    public const string SESSION_KEY = 'lead_intake_link';

    public function __construct(
        private readonly LeadIntakeLinkService $links,
        private readonly ExternalIntakeForm $form,
        private readonly FieldAutosaver $autosaver,
    ) {}

    /** Signierter Einstieg: bindet den Link an die Sitzung und leitet auf den Bogen (ohne Signatur in der Adresse). */
    public function enter(Request $request, string $token): Response|RedirectResponse {
        $link = $request->hasValidSignature() ? $this->links->resolve($token) : null;
        if ($link === null) {
            return $this->closed();
        }
        $this->assertTenantPublicSurfacesAvailable((int) $link->organization_id);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, (int) $link->id);

        return redirect()->route('lead-intake-form.page', ['token' => $token]);
    }

    public function show(Request $request, string $token): Response {
        $link = $this->bound($request, $token);

        return $link === null ? $this->closed() : $this->page($link, $token);
    }

    public function autosave(Request $request, string $token, string $field): JsonResponse {
        $link = $this->bound($request, $token);
        if ($link === null) {
            return response()->json(['reason' => FieldDocumentConflictException::CLOSED, 'message' => (string) __('web_inquiry.link.page.closed'), 'version' => 0], 409);
        }
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'note' => ['prohibited'],
        ]);
        $input = $request->exists('value') ? ['value' => $request->input('value')] : [];
        try {
            $result = OrganizationContext::run($this->organization($link), fn () => $this->autosaver->save($link, $field, $input, (int) $data['version']));
        } catch (FieldDocumentConflictException $e) {
            return response()->json($e->toArray(), 409);
        }

        return response()->json($result->toArray());
    }

    public function save(Request $request, string $token): Response|RedirectResponse {
        $link = $this->bound($request, $token);
        if ($link === null) {
            return $this->closed();
        }
        try {
            OrganizationContext::run($this->organization($link), fn () => $this->links->save($link, (array) $request->input('values', [])));
        } catch (RuntimeException) {
            return $this->closed();
        }

        return redirect()->route('lead-intake-form.page', ['token' => $token])->with('success', __('web_inquiry.link.page.saved'));
    }

    public function upload(Request $request, string $token): Response|RedirectResponse {
        $link = $this->bound($request, $token);
        if ($link === null) {
            return $this->closed();
        }
        $file = $request->file('file');
        if (! $file instanceof \Illuminate\Http\UploadedFile) {
            return redirect()->route('lead-intake-form.page', ['token' => $token])->withErrors(['file' => __('validation.required', ['attribute' => __('web_inquiry.link.page.file')])]);
        }
        try {
            OrganizationContext::run($this->organization($link), fn () => $this->links->upload($link, (string) $request->input('document', ''), $file));
        } catch (RuntimeException) {
            return $this->closed();
        }

        return redirect()->route('lead-intake-form.page', ['token' => $token])->with('success', __('web_inquiry.link.page.uploaded'));
    }

    public function complete(Request $request, string $token): Response {
        $link = $this->bound($request, $token);
        if ($link === null) {
            return $this->closed();
        }
        try {
            OrganizationContext::run($this->organization($link), fn () => $this->links->complete($link));
        } catch (RuntimeException) {
            return $this->closed();
        }
        $request->session()->forget(self::SESSION_KEY);

        return response()->view('public.lead-intake.done', $this->company($link));
    }

    /** Offener Link, dessen Einstieg in dieser Sitzung lag; sonst null. */
    private function bound(Request $request, string $token): ?LeadIntakeLink {
        $link = $this->links->resolve($token);
        if ($link === null || (int) $request->session()->get(self::SESSION_KEY, 0) !== (int) $link->id) {
            return null;
        }
        $this->assertTenantPublicSurfacesAvailable((int) $link->organization_id);

        return $link;
    }

    private function page(LeadIntakeLink $link, string $token): Response {
        $intake = $this->links->intakeOf($link) ?? abort(404);
        $data = OrganizationContext::run($this->organization($link), function () use ($intake, $link): array {
            $documents = [];
            foreach ($this->form->documents($intake) as $field) {
                $documents[] = [
                    'field' => $field,
                    'count' => $intake->attachments()->where('meta_type', IntakeKeys::ATTACHMENT_META . $field->key)->count(),
                ];
            }

            return [
                'schema' => $this->form->schema($intake),
                'values' => $this->form->visibleValues($intake),
                'answeredSensitive' => $this->form->answeredSensitive($intake),
                'documents' => $documents,
                'expiresAt' => CarbonFmt::fdatetime($link->expires_at),
            ];
        });

        return response()->view('public.lead-intake.form', [
            ...$this->company($link),
            ...$data,
            'token' => $token,
            'autosave' => [
                'url' => route('lead-intake-form.autosave', ['token' => $token, 'field' => '__FIELD__']),
                'version' => (int) $intake->version,
            ],
        ]);
    }

    private function closed(): Response {
        return response()->view('public.lead-intake.closed', [], 404);
    }

    private function organization(LeadIntakeLink $link): Organization {
        return Organization::query()->withoutGlobalScopes()->findOrFail($link->organization_id);
    }

    /** @return array{company: string} */
    private function company(LeadIntakeLink $link): array {
        return ['company' => (string) IssuerIdentity::for($this->organization($link))['name']];
    }
}
