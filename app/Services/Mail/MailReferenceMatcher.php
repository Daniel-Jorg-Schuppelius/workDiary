<?php
/*
 * Created on   : Mon Jul 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailReferenceMatcher.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\Customer\Customer;
use App\Models\Diary\DiaryEntry;
use App\Models\Invoicing\Invoice;
use App\Models\Platform\Organization;
use App\Models\Project\Project;
use App\Models\Scopes\OrganizationScope;
use App\Services\Integration\Match\MatchStrategy;
use App\Support\{ReferenceTokens, SqidEncoder};

/**
 * Betreff-/Referenz-Matching für eingehende Mails (Feature 056, MVP-117): sucht
 * in Betreff + Text nach Referenznummern (Kunden-, Rechnungs-, Projektnummer)
 * und nach der Kennung eines Auftrags ({@see OrderMailTag}, MVP-2062) und löst
 * sie auf Kunde bzw. Auftrag auf.
 *
 * Nummern erhöhen nur die Konfidenz eines Vorschlags, denn sie sind erratbar
 * und stehen in zitierten Verläufen. Die Kennung im Betreff ist dagegen ein
 * sicherer Treffer der automatischen Ablage (Feature 215, MVP-2061), wenn sie
 * genau einen Auftrag nennt und ihr Prüfwert passt; ob abgelegt wird,
 * entscheidet die Ablage mit Echtheit, Absender und Einstellung.
 *
 * Mandantengrenze: alle Lookups sind org-gescopt — eine fremde Referenznummer
 * oder Kennung trifft in der eigenen Organisation nie.
 */
class MailReferenceMatcher {
    /** Kappe gegen extrem lange Mails (Signaturen, Verläufe). */
    private const int MAX_TOKENS = 60;

    /**
     * Kunden-Kandidaten aus den im Text gefundenen Referenznummern und
     * Auftragskennungen (auch zitierte — hier nur als Vorschlag).
     *
     * @return list<array{model: Customer, confidence: string, reasons: list<string>}>
     */
    public function customerCandidates(Organization $organization, string $text): array {
        /** @var array<int, list<string>> $reasonsByCustomer */
        $reasonsByCustomer = [];

        foreach ($this->taggedOrders($organization, $text) as $order) {
            if ($order->customer_id !== null) {
                $reasonsByCustomer[(int) $order->customer_id][] = (string) __('mail.reference.order_tag', ['title' => self::orderLabel($order)]);
            }
        }

        $tokens = ReferenceTokens::fromText($text, self::MAX_TOKENS);
        if ($tokens !== []) {
            foreach (Customer::query()->where('organization_id', $organization->id)->whereIn('number', $tokens)->get(['id', 'number']) as $customer) {
                $reasonsByCustomer[(int) $customer->getKey()][] = (string) __('mail.reference.customer_number', ['number' => (string) $customer->number]);
            }
            foreach (Invoice::query()->where('organization_id', $organization->id)->whereNotNull('customer_id')->whereIn('number', $tokens)->get(['id', 'customer_id', 'number']) as $invoice) {
                $reasonsByCustomer[(int) $invoice->customer_id][] = (string) __('mail.reference.invoice_number', ['number' => (string) $invoice->number]);
            }
            foreach (Project::query()->where('organization_id', $organization->id)->whereNotNull('customer_id')->whereIn('number', $tokens)->get(['id', 'customer_id', 'number']) as $project) {
                $reasonsByCustomer[(int) $project->customer_id][] = (string) __('mail.reference.project_number', ['number' => (string) $project->number]);
            }
        }

        if ($reasonsByCustomer === []) {
            return [];
        }

        // Kunden gebündelt und org-gescopt laden (doppelte Mandantengrenze).
        $candidates = [];
        foreach (Customer::query()->where('organization_id', $organization->id)->whereKey(array_keys($reasonsByCustomer))->get() as $customer) {
            $candidates[] = [
                'model' => $customer,
                'confidence' => MatchStrategy::EXACT, // exakte Nummer = starkes Signal
                'reasons' => array_values(array_unique($reasonsByCustomer[(int) $customer->getKey()])),
            ];
        }

        return $candidates;
    }

    /**
     * Projekte, deren Nummer im Text steht — Vorschlag für die Übernahme aus dem
     * Mailclient (MVP-2044), mit derselben Mandantengrenze wie die Kunden.
     *
     * @return list<Project>
     */
    public function projectCandidates(Organization $organization, string $text): array {
        $tokens = ReferenceTokens::fromText($text, self::MAX_TOKENS);
        if ($tokens === []) {
            return [];
        }

        return array_values(Project::query()->where('organization_id', $organization->id)->whereIn('number', $tokens)
            ->orderBy('name')
            ->get(['id', 'name', 'number', 'customer_id', 'foreign_customer_id'])
            ->all());
    }

    /**
     * Der Auftrag hinter der Kennung im Betreff (MVP-2062): nur bei genau
     * einem Auftrag der Organisation mit passendem Prüfwert. Fremde,
     * gefälschte oder mehrere verschiedene Kennungen ergeben null.
     */
    public function order(Organization $organization, string $subject): ?DiaryEntry {
        $orders = $this->taggedOrders($organization, $subject);

        return count($orders) === 1 ? $orders[0] : null;
    }

    /**
     * Aufträge der Organisation, deren Kennung mit gültigem Prüfwert im Text steht.
     *
     * @return list<DiaryEntry>
     */
    private function taggedOrders(Organization $organization, string $text): array {
        $ids = [];
        foreach (OrderMailTag::parse($text) as [$sqid, $mac]) {
            $id = app(SqidEncoder::class)->decode(DiaryEntry::class, $sqid);
            if ($id !== null && OrderMailTag::verify((int) $organization->id, $id, $mac)) {
                $ids[$id] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        return array_values(DiaryEntry::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organization->id)
            ->whereKey(array_keys($ids))
            ->get()
            ->all());
    }

    private static function orderLabel(DiaryEntry $order): string {
        return $order->title !== null && $order->title !== '' ? $order->title : '#' . $order->id;
    }
}
