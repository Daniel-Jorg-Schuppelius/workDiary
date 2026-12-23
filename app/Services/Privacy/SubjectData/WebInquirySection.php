<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : WebInquirySection.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy\SubjectData;

use App\Models\Customer\Customer;
use App\Models\Sales\{Lead, WebInquiryForm};
use App\Services\Fields\FieldExtensionRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * Website-Anfragen (Feature 219, MVP-2074): je Anfrage Formular, Eingang und
 * die eingefrorenen Angaben samt bestätigtem Datenschutzhinweis — für den Lead
 * selbst bzw. die Leads, aus denen der Kunde hervorging.
 */
class WebInquirySection extends AbstractSubjectSection {
    public function key(): string {
        return 'web_inquiries';
    }

    public function title(): string {
        return (string) __('web_inquiry.dsar.title');
    }

    public function portable(): bool {
        return true;
    }

    public function build(Model $subject): array {
        $organizationId = $subject->getAttribute('organization_id');
        $query = Lead::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->whereNotNull('inquiry');
        if ($subject instanceof Lead) {
            $query->whereKey($subject->getKey());
        } else {
            $this->expect($subject, Customer::class);
            $query->where('customer_id', $subject->getKey());
        }
        $topic = (string) __('web_inquiry.dsar.column.topic');
        $detail = (string) __('web_inquiry.dsar.column.value');
        $extensions = app(FieldExtensionRegistry::class);

        $lists = [];
        foreach ($query->orderBy('id')->get() as $lead) {
            $inquiry = $lead->inquiry;
            if ($inquiry === null) {
                continue;
            }
            $form = $lead->web_inquiry_form_id !== null
                ? WebInquiryForm::query()->withoutGlobalScopes()->where('organization_id', $organizationId)->find($lead->web_inquiry_form_id)
                : null;
            $rows = [
                [$topic => (string) __('web_inquiry.dsar.form'), $detail => $form?->name],
                [$topic => (string) __('web_inquiry.dsar.received'), $detail => $this->str($lead->created_at)],
            ];
            foreach ($inquiry->schema as $field) {
                if (! $field->type->hasValue() || $inquiry->values->isEmpty($field)) {
                    continue;
                }
                $rows[] = [$topic => $field->label, $detail => $inquiry->values->display($field, $extensions)];
            }
            $consent = $inquiry->schema->get('privacy_consent');
            if ($consent !== null && $consent->help !== null) {
                $rows[] = [$topic => (string) __('web_inquiry.dsar.privacy_notice'), $detail => $consent->help];
            }
            $lists[(string) __('web_inquiry.dsar.list_title', ['date' => (string) $this->str($lead->created_at)])] = $rows;
        }

        return ['lists' => $lists];
    }
}
