<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : CustomerDeadlineSection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Customer\{Customer, CustomerDeadline, CustomerDeadlineProfile, CustomerService, CustomerTaxNotice};
use App\Services\Fields\FieldExtensionRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;

/**
 * Kundenfristen (Feature 197): Fristmerkmale je Fassung, Leistungsumfang und
 * das Ende der Geschäftsbeziehung, erfasste Bescheide und eigene Fristen. Die Merkmale können Angaben wie den
 * Leistungsbezug der ambulanten Pflege tragen.
 */
class CustomerDeadlineSection extends AbstractSubjectSection {
    public function key(): string {
        return 'customer_deadlines';
    }

    public function title(): string {
        return (string) __('customer_deadline.dsar.title');
    }

    public function portable(): bool {
        return false;
    }

    public function build(Model $subject): array {
        $this->expect($subject, Customer::class);
        /** @var Customer $subject */
        $topic = (string) __('customer_deadline.dsar.column_topic');
        $detail = (string) __('customer_deadline.dsar.column_value');
        $registry = app(FieldExtensionRegistry::class);

        $lists = [];
        $profiles = CustomerDeadlineProfile::query()->withoutGlobalScopes()
            ->where('organization_id', $subject->organization_id)->where('customer_id', $subject->id)
            ->orderBy('rule_set')->orderBy('valid_from')->orderBy('id')->get();
        foreach ($profiles as $profile) {
            $ruleKey = 'customer_deadline.rule_set.' . $profile->rule_set;
            $rows = [
                [$topic => (string) __('customer_deadline.profile.rule_set'), $detail => Lang::has($ruleKey) ? (string) __($ruleKey) : $profile->rule_set],
                [$topic => (string) __('customer_deadline.profile.valid_from'), $detail => $this->date($profile->valid_from)],
                [$topic => (string) __('customer_deadline.service.valid_until'), $detail => $this->date($profile->valid_until)],
            ];
            $values = $profile->traitValues();
            foreach ($profile->traits->schema ?? [] as $field) {
                if ($field->type->hasValue() && ! $values->isEmpty($field)) {
                    $rows[] = [$topic => $field->label, $detail => $values->display($field, $registry)];
                }
            }
            $lists[(string) __('customer_deadline.dsar.profile_list', ['date' => (string) $this->date($profile->valid_from)]) . ' #' . $profile->id] = $rows;
        }

        $services = [];
        $query = CustomerService::query()->withoutGlobalScopes()->with('entryType')
            ->where('organization_id', $subject->organization_id)->where('customer_id', $subject->id)
            ->orderBy('valid_from')->orderBy('id');
        foreach ($query->get() as $service) {
            $services[] = [
                (string) __('customer_deadline.service.entry_type') => (string) $service->entryType?->label,
                (string) __('customer_deadline.service.product_group') => $service->product_group_code,
                (string) __('customer_deadline.service.period_kind') => $service->period_kind->label(),
                (string) __('customer_deadline.service.mandatory') => (string) __($service->is_mandatory ? 'customer_deadline.service.mandatory' : 'customer_deadline.service.optional'),
                (string) __('customer_deadline.profile.valid_from') => $this->date($service->valid_from),
                (string) __('customer_deadline.service.valid_until') => $this->date($service->valid_until),
                (string) __('customer_deadline.dsar.note') => $service->note,
            ];
        }
        if ($services !== []) {
            $lists[(string) __('customer_deadline.service.title')] = $services;
        }

        // Erfasste Bescheide und eigene Fristen (MVP-2070): Notiz und Titel sind Freitext über den Kunden.
        $notices = [];
        $query = CustomerTaxNotice::query()->withoutGlobalScopes()
            ->where('organization_id', $subject->organization_id)->where('customer_id', $subject->id)
            ->orderBy('issued_on')->orderBy('id');
        foreach ($query->get() as $notice) {
            $notices[] = [
                (string) __('customer_deadline.notice.tax') => $notice->product_group_code,
                (string) __('customer_deadline.notice.period') => $notice->period_key->label(),
                (string) __('customer_deadline.notice.issued_on') => $this->date($notice->issued_on),
                (string) __('customer_deadline.notice.posted_on') => $this->date($notice->posted_on),
                (string) __('customer_deadline.notice.notified_on') => $this->date($notice->notified_on),
                (string) __('customer_deadline.dsar.note') => $notice->note,
            ];
        }
        if ($notices !== []) {
            $lists[(string) __('customer_deadline.rule_set.' . CustomerDeadline::RULE_SET_TAX_NOTICE)] = $notices;
        }

        $custom = [];
        $query = CustomerDeadline::query()->withoutGlobalScopes()
            ->where('organization_id', $subject->organization_id)->where('customer_id', $subject->id)
            ->where('rule_set', CustomerDeadline::RULE_SET_CUSTOM)
            ->orderBy('due_on')->orderBy('id');
        foreach ($query->get() as $deadline) {
            $custom[] = [
                (string) __('customer_deadline.custom.field_title') => $deadline->title,
                (string) __('customer_deadline.column.due_on') => $this->date($deadline->due_on),
                (string) __('customer_deadline.column.status') => $deadline->status->label(),
                (string) __('customer_deadline.dsar.note') => $deadline->note,
            ];
        }
        if ($custom !== []) {
            $lists[(string) __('customer_deadline.rule_set.' . CustomerDeadline::RULE_SET_CUSTOM)] = $custom;
        }

        $fields = $subject->relationship_ended_on !== null
            ? ['relationship_ended_on' => $this->field((string) __('customer_deadline.dsar.relationship_ended'), $this->date($subject->relationship_ended_on))]
            : [];

        return ['fields' => $fields, 'lists' => $lists];
    }
}
