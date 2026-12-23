<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PartyNoticeDemoBlock.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Customer\Demo;

use App\Enums\Customer\PartyNoticeLevel;
use App\Models\Customer\PartyNotice;
use App\Models\Platform\Organization;
use App\Services\Customer\Notices\PartyNotices;
use App\Services\Demo\Contracts\{DemoBlock, DemoSeedContext};
use App\Support\{Locales, OrganizationContext, Tz};

/**
 * Kundenhinweise zur Vorführung (Feature 213): am Hauptkunden ein Stopp-Hinweis
 * für zwei Wochen und ein unbefristeter Achtung-Hinweis. Der Text ist
 * verschlüsselt; der Reset erkennt die Demo-Hinweise deshalb am entschlüsselten
 * Text in allen Sprachen.
 */
final class PartyNoticeDemoBlock implements DemoBlock {
    private const int STOP_DAYS = 14;

    public function __construct(private readonly PartyNotices $notices) {}

    public function supports(DemoSeedContext $context): bool {
        return $context->mainCustomer !== null;
    }

    public function seed(DemoSeedContext $context): array {
        $customer = $context->mainCustomer;
        if ($customer === null) {
            return [];
        }

        return OrganizationContext::run($context->organization, function () use ($context, $customer): array {
            $this->notices->create($customer, PartyNoticeLevel::Stop, (string) __('party_notice.demo.stop'), Tz::today($context->organization)->addDays(self::STOP_DAYS), $context->actor);
            $this->notices->create($customer, PartyNoticeLevel::Warning, (string) __('party_notice.demo.warning'), null, $context->actor);

            return ['party_notices' => 2];
        });
    }

    public function purge(Organization $organization): void {
        $texts = [];
        foreach (Locales::codes() as $locale) {
            foreach (['stop', 'warning'] as $key) {
                $texts[] = (string) trans('party_notice.demo.' . $key, [], $locale);
            }
        }
        PartyNotice::query()->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->get()
            ->filter(static fn (PartyNotice $notice): bool => in_array($notice->body, $texts, true))
            ->each(static fn (PartyNotice $notice) => $notice->delete());
    }
}
