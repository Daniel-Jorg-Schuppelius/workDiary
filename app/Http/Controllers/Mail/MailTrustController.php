<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustController.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Http\Controllers\Mail;

use App\Enums\Mail\MailTrustReason;
use App\Enums\User\Permission;
use App\Events\Mail\SenderBankDetailsVerified;
use App\Http\Controllers\Concerns\{AuthorizesOrganizationManagement, ResolvesCurrentOrganization};
use App\Http\Controllers\Controller;
use App\Models\Integration\IntegrationInboxItem;
use App\Models\Mail\MailTrustEvent;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\{MailAttachmentStore, MailIntakeService};
use App\Services\Mail\Trust\{MailTrustInspector, OrganizationMailDomains, SenderBankFingerprints};
use App\Settings\SettingsRegistry;
use App\Support\SqidEncoder;
use CommonToolkit\Helper\Data\{DomainHelper, EmailHelper};
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Entscheidungen zum Echtheits-Urteil am Inbox-Fall (Feature 214,
 * MVP-2059/2060): gesperrten Anhang freigeben, Bankverbindung als telefonisch
 * geprüft vermerken. Beides steht im Journal; das Urteil bleibt sichtbar.
 * Dazu die weiteren eigenen Domains der Organisation (MVP-2082).
 */
class MailTrustController extends Controller {
    use AuthorizesOrganizationManagement;
    use ResolvesCurrentOrganization;

    private const int MAX_OWN_DOMAINS = 20;

    public function domainsDialog(OrganizationMailDomains $domains): View {
        $this->admin();
        $organization = $this->currentOrganization();
        $configured = OrganizationMailDomains::configuredDomains($organization);
        $known = $domains->for($organization);
        $unicode = static fn (string $domain): string => DomainHelper::toUnicode($domain) ?? $domain;

        return view('admin.mail._own_domains_dialog', [
            'configured' => array_map($unicode, $configured),
            'detected' => array_map($unicode, array_values(array_diff($known['own'], $configured))),
            // Phase 209: A — abgeleitete Domains, die auch eine Partei nutzt (MVP-2103).
            'conflicts' => array_map($unicode, $known['conflicts']),
        ]);
    }

    /**
     * Weitere eigene Domains (MVP-2082): je Zeile eine Domain oder Adresse, gespeichert als registrierbare
     * Domain. Freemail und Domains von Kunden oder Lieferanten weist die Prüfung ab — sonst gälte jeder
     * Absender dort als eigen und eine Nachahmung bliebe unbemerkt.
     */
    public function updateDomains(Request $request, SettingsRegistry $settings, OrganizationMailDomains $domains): RedirectResponse {
        $this->admin();
        $organization = $this->currentOrganization();
        $data = $request->validate(['domains' => ['nullable', 'string', 'max:4000']]);
        $entries = preg_split('/[\s,;]+/u', (string) ($data['domains'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($entries) > self::MAX_OWN_DOMAINS) {
            throw ValidationException::withMessages(['domains' => (string) __('mail_trust.own_domains.error.too_many', ['max' => self::MAX_OWN_DOMAINS])]);
        }

        OrganizationMailDomains::forget((int) $organization->id);
        $parties = $domains->for($organization)['parties'];
        $accepted = [];
        $errors = [];
        foreach ($entries as $entry) {
            $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', str_contains($entry, '@') ? (string) substr($entry, (int) strrpos($entry, '@') + 1) : $entry);
            $host = explode('/', $host)[0];
            $registrable = DomainHelper::registrableDomain($host);
            if ($registrable === null) {
                $errors[] = (string) __('mail_trust.own_domains.error.invalid', ['domain' => $entry]);
            } elseif (EmailHelper::isFreeEmailProvider('postmaster@' . $registrable) || EmailHelper::isFreeEmailProvider('postmaster@' . DomainHelper::normalize($host))) {
                $errors[] = (string) __('mail_trust.own_domains.error.freemail', ['domain' => $entry]);
            } elseif (in_array($registrable, $parties, true)) {
                $errors[] = (string) __('mail_trust.own_domains.error.party', ['domain' => $entry]);
            } else {
                $accepted[$registrable] = true;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['domains' => $errors]);
        }

        $settings->setServiceManaged(OrganizationMailDomains::OWN_DOMAINS_SETTING, $accepted === [] ? null : array_map('strval', array_keys($accepted)), $organization);
        OrganizationMailDomains::forget((int) $organization->id);

        return back()->with('success', (string) __('mail_trust.own_domains.saved'));
    }

    public function releaseAttachment(Request $request): RedirectResponse {
        abort_unless(Gate::allows(Permission::MailAttachmentsRelease->value), 403);
        $data = $request->validate([
            'item' => ['required', 'string', 'max:64'],
            'attachment' => ['required', 'string', 'max:32'],
        ]);
        $actor = $this->authUser();
        $id = $this->itemId((string) $data['item']);
        $key = (string) $data['attachment'];

        $outcome = DB::transaction(function () use ($id, $key, $actor): string {
            $item = $this->lockedItem($id);
            $snapshot = (array) ($item->remote_snapshot ?? []);
            if (! $item->isOpen()) {
                return 'closed';
            }
            if (! in_array($key, MailAttachmentStore::blockedKeys($snapshot), true)) {
                return 'none';
            }
            $trust = (array) $snapshot[MailTrustVerdict::SNAPSHOT_KEY];
            $trust[MailAttachmentStore::RELEASED_KEY] = array_values(array_unique([...array_filter((array) ($trust[MailAttachmentStore::RELEASED_KEY] ?? []), 'is_string'), $key]));
            $snapshot[MailTrustVerdict::SNAPSHOT_KEY] = $trust;
            $item->forceFill(['remote_snapshot' => $snapshot])->save();

            MailTrustEvent::log($item, MailTrustEvent::ATTACHMENT_RELEASED, [
                'attachment' => $key,
                'reasons' => MailTrustVerdict::fromSnapshot($snapshot)->reasons ?? [],
                'sender_domain' => self::senderDomain($snapshot),
            ], $actor);

            return 'released';
        });

        return match ($outcome) {
            'closed' => back()->with('error', (string) __('mail_trust.flash.closed')),
            'none' => back()->with('error', (string) __('mail_trust.flash.not_blocked')),
            default => back()->with('success', (string) __('mail_trust.flash.released')),
        };
    }

    /** Telefonisch geprüft: die genannte Verbindung gilt für diesen Absender als bekannt. */
    public function verifyBankDetails(Request $request, SenderBankFingerprints $fingerprints): RedirectResponse {
        abort_unless(Gate::allows(Permission::MailBankDetailsVerify->value), 403);
        $data = $request->validate([
            'item' => ['required', 'string', 'max:64'],
            'fingerprint' => ['required', 'string', 'size:64'],
        ]);
        $actor = $this->authUser();
        $organization = $this->currentOrganization();
        $id = $this->itemId((string) $data['item']);
        $print = (string) $data['fingerprint'];

        $outcome = DB::transaction(function () use ($id, $print, $actor, $organization, $fingerprints): string {
            $item = $this->lockedItem($id);
            $snapshot = (array) ($item->remote_snapshot ?? []);
            $ibans = array_values(array_filter((array) ($snapshot[MailTrustInspector::IBANS_KEY] ?? []), 'is_array'));
            $position = null;
            foreach ($ibans as $index => $iban) {
                if (hash_equals((string) ($iban['fingerprint'] ?? ''), $print)) {
                    $position = $index;
                }
            }
            $sender = (string) (((array) ($snapshot['from'] ?? []))['email'] ?? '');
            if ($position === null || $sender === '' || ! in_array($ibans[$position]['state'] ?? null, [SenderBankFingerprints::STATE_FIRST, SenderBankFingerprints::STATE_CHANGED], true)) {
                return 'none';
            }

            $fingerprints->verify($organization, $sender, $print, (string) ($ibans[$position]['last4'] ?? ''), $actor);
            $ibans[$position]['state'] = SenderBankFingerprints::STATE_KNOWN;
            $snapshot[MailTrustInspector::IBANS_KEY] = $ibans;
            $snapshot = self::withBankReasons($snapshot, $ibans);
            $item->forceFill(['remote_snapshot' => $snapshot])->save();

            MailTrustEvent::log($item, MailTrustEvent::IBAN_VERIFIED, [
                'iban_last4' => (string) ($ibans[$position]['last4'] ?? ''),
                'sender_domain' => self::senderDomain($snapshot),
            ], $actor);
            // Phase 209: A — Rechnungen aus dieser Mail verlieren die Zahlsperre mit (MVP-2099).
            SenderBankDetailsVerified::dispatch((int) $item->organization_id, (int) $item->id, (string) ($snapshot['message_id'] ?? $item->external_id ?? ''), $print, (int) $actor->id);

            return 'verified';
        });

        return $outcome === 'verified'
            ? back()->with('success', (string) __('mail_trust.flash.verified'))
            : back()->with('error', (string) __('mail_trust.flash.not_verifiable'));
    }

    private function itemId(string $sqid): int {
        $id = app(SqidEncoder::class)->decode(IntegrationInboxItem::class, $sqid);
        abort_if($id === null, 404);

        return $id;
    }

    private function lockedItem(int $id): IntegrationInboxItem {
        $item = IntegrationInboxItem::query()
            ->whereKey($id)
            ->where('organization_id', $this->currentOrganizationId())
            ->where('plugin_id', MailIntakeService::PLUGIN_ID)
            ->lockForUpdate()
            ->first();
        abort_unless($item instanceof IntegrationInboxItem, 404);

        return $item;
    }

    /**
     * Gründe aus der Bankverbindung neu aus den verbliebenen Zuständen, Stufe
     * neu aus allen Gründen; gesperrte Anhänge bleiben.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  list<array<string, mixed>>  $ibans
     * @return array<string, mixed>
     */
    private static function withBankReasons(array $snapshot, array $ibans): array {
        $verdict = MailTrustVerdict::fromSnapshot($snapshot);
        if ($verdict === null) {
            return $snapshot;
        }
        $reasons = array_values(array_filter($verdict->reasons, static fn (string $key): bool => ! (MailTrustReason::tryFrom($key)?->concernsBankDetails() ?? false)));
        foreach ($ibans as $iban) {
            $reason = match ($iban['state'] ?? null) {
                SenderBankFingerprints::STATE_CHANGED => MailTrustReason::IbanChanged,
                SenderBankFingerprints::STATE_OWN_DOMAIN => MailTrustReason::IbanOwnDomain,
                SenderBankFingerprints::STATE_FIRST => MailTrustReason::IbanFirst,
                default => null,
            };
            if ($reason !== null && ! in_array($reason->value, $reasons, true)) {
                $reasons[] = $reason->value;
            }
        }
        $trust = (array) $snapshot[MailTrustVerdict::SNAPSHOT_KEY];
        $trust['level'] = MailTrustReason::levelOf($reasons)->value;
        $trust['reasons'] = $reasons;
        $snapshot[MailTrustVerdict::SNAPSHOT_KEY] = $trust;

        return $snapshot;
    }

    /** @param array<string, mixed> $snapshot */
    private static function senderDomain(array $snapshot): ?string {
        return OrganizationMailDomains::registrableOf((string) (((array) ($snapshot['from'] ?? []))['email'] ?? ''), false);
    }
}
