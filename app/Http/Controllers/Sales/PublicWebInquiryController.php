<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PublicWebInquiryController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Concerns\ChecksTenantPublicSurfaces;
use App\Http\Controllers\Controller;
use App\Http\Middleware\Sales\PublicLeadSurfaceHeaders;
use App\Models\Platform\Organization;
use App\Models\Sales\WebInquiryForm;
use App\Services\DocumentDesign\IssuerIdentity;
use App\Services\Sales\WebInquiry\{WebInquiryFormState, WebInquiryForms, WebInquiryIntake};
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\{CryptoHelper, IPHelper};
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\{RateLimiter, Validator, View as ViewFactory};
use Illuminate\Support\ViewErrorBag;

/**
 * Öffentliches Anfrageformular (Feature 219, MVP-2074) — ohne Sitzung und
 * Cookies, damit es auch eingebettet funktioniert. Schutz ohne Dienst
 * Dritter: verstecktes Feld, verschlüsselter Zeitstempel (mindestens drei
 * Sekunden, je Zustand ein Eingang) und Drosselung je Adresse und je
 * Formular. Ein Bot bekommt dieselbe Dankeseite wie ein Mensch, nur ohne Lead.
 * Das Formularbudget zählt nur angelegte Leads: Zählten Fehlversuche mit,
 * könnten wenige Bot-Anfragen das Formular für Menschen schließen.
 */
final class PublicWebInquiryController extends Controller {
    use ChecksTenantPublicSurfaces;

    /** Versteckte Falle: Menschen sehen das Feld nicht und lassen es leer. */
    public const string HONEYPOT = 'website';

    public const int PER_ADDRESS_MINUTE = 5;

    public const int PER_ADDRESS_HOUR = 20;

    public const int PER_FORM_HOUR = 60;

    public function __construct(private readonly WebInquiryIntake $intake) {}

    public function show(Request $request, string $key): Response {
        $form = $this->form($request, $key);

        return $this->formPage($form, [], new ViewErrorBag);
    }

    public function submit(Request $request, string $key): Response {
        $form = $this->form($request, $key);
        if (! $this->withinLimits($request, $form)) {
            return response()->view('public.web-inquiry.limited', $this->page($form), 429);
        }

        if ($this->looksAutomated($request, $form)) {
            return $this->thanks($form);
        }

        $validator = Validator::make($request->all(), $this->intake->rules($form), [], $this->intake->attributeNames($form));
        if ($validator->fails()) {
            return $this->formPage($form, $request->except(['form_state', self::HONEYPOT]), (new ViewErrorBag)->put('default', $validator->errors()), 422);
        }
        $this->intake->submit($form, $validator->validated());
        RateLimiter::hit($this->formKey($form), 3600);

        return $this->thanks($form);
    }

    /** Falle ausgefüllt, Zustand fehlt, ist fremd, zu jung, zu alt oder schon verbraucht. */
    private function looksAutomated(Request $request, WebInquiryForm $form): bool {
        $trap = $request->input(self::HONEYPOT);
        if ($trap !== null && (! is_string($trap) || trim($trap) !== '')) {
            return true;
        }
        $state = $request->input('form_state');

        return ! is_string($state) || ! WebInquiryFormState::accept($state, (int) $form->id, now()->getTimestamp());
    }

    private function form(Request $request, string $key): WebInquiryForm {
        $form = $this->intake->resolve($key) ?? abort(404);
        $this->assertTenantPublicSurfacesAvailable((int) $form->organization_id);
        $request->attributes->set(PublicLeadSurfaceHeaders::FRAME_ANCESTORS, WebInquiryForms::origins((string) $form->embed_origins));

        return $form;
    }

    /** @param  array<string, mixed>  $old */
    private function formPage(WebInquiryForm $form, array $old, ViewErrorBag $errors, int $status = 200): Response {
        // Ohne Sitzung teilt ShareErrorsFromSession nichts — die Feldkomponenten erwarten $errors.
        ViewFactory::share('errors', $errors);

        return response()->view('public.web-inquiry.form', [
            ...$this->page($form),
            'core' => $this->intake->coreSchema($form),
            'old' => $old,
            'formState' => WebInquiryFormState::issue((int) $form->id, now()->getTimestamp()),
        ], $status);
    }

    private function thanks(WebInquiryForm $form): Response {
        return response()->view('public.web-inquiry.thanks', $this->page($form));
    }

    /** @return array{form: WebInquiryForm, company: string} */
    private function page(WebInquiryForm $form): array {
        $organization = Organization::query()->withoutGlobalScopes()->find($form->organization_id);

        return ['form' => $form, 'company' => (string) IssuerIdentity::for($organization)['name']];
    }

    /** Je Adresse (Minute, Stunde) zählt jeder Versuch; das Formularbudget nur angelegte Leads. */
    private function withinLimits(Request $request, WebInquiryForm $form): bool {
        $address = 'web-inquiry:ip:' . CryptoHelper::hash(self::addressBucket((string) $request->ip()), HashAlgorithm::SHA1);
        $limits = [
            [$address . ':m', self::PER_ADDRESS_MINUTE, 60],
            [$address . ':h', self::PER_ADDRESS_HOUR, 3600],
        ];
        foreach ([...$limits, [$this->formKey($form), self::PER_FORM_HOUR, 3600]] as [$limitKey, $max]) {
            if (RateLimiter::tooManyAttempts($limitKey, $max)) {
                return false;
            }
        }
        foreach ($limits as [$limitKey, , $decay]) {
            RateLimiter::hit($limitKey, $decay);
        }

        return true;
    }

    /** IPv6 je /64: Ein Anschluss erhält meist ein ganzes Netz und wechselt sonst die Adresse je Anfrage. */
    public static function addressBucket(string $ip): string {
        return IPHelper::isIPv6($ip) ? IPHelper::getNetworkAddress($ip, 64) . '/64' : $ip;
    }

    private function formKey(WebInquiryForm $form): string {
        return 'web-inquiry:form:' . $form->id;
    }
}
