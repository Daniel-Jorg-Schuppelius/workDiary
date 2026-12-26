<?php
/*
 * Created on   : Mon Aug 24 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SubjectDataExporter.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Enums\DocumentDesign\RenderDocumentKind;
use App\Enums\Notification\NotificationEvent;
use App\Enums\Privacy\DataSubjectKind;
use App\Models\Applications\JobApplication;
use App\Models\Club\ClubMember;
use App\Models\Customer\Customer;
use App\Models\Platform\User;
use App\Models\Privacy\{DataSubjectRequest, PrivacyAttachment};
use App\Models\Sales\Lead;
use App\Models\Supplier\Supplier;
use App\Modules\ModuleRegistry;
use App\Services\DocumentDesign\DocumentDesignRenderer;
use App\Services\Licensing\FeatureFlagResolver;
use App\Services\Notification\NotificationDispatcher;
use App\Services\Privacy\SubjectData\{AddressBookSection,
    AppWishesSection,
    ApplicationRecordsSection,
    AuditTrailSection,
    CalendarSection,
    ClubMemberMasterDataSection,
    ClubRecordsSection,
    CommunicationNotesSection,
    ContactDetailsSection,
    CustomerDeadlineSection,
    CustomerDocumentsSection,
    CustomerMasterDataSection,
    DisclosesPrivateRecords,
    DocumentApprovalsSection,
    JobApplicationMasterDataSection,
    KnowledgeRecordsSection,
    LeadIntakeSection,
    LeadMasterDataSection,
    LearningRecordsSection,
    LocationPointsSection,
    MailCacheSection,
    MailClientSection,
    MailFilingSection,
    MailTrustSection,
    PartyNoticesSection,
    PersonnelFileSection,
    PortalChangeRequestsSection,
    PortalUserMasterDataSection,
    SubjectDataSection,
    SupplierDocumentsSection,
    SupplierMasterDataSection,
    UserMasterDataSection,
    WebInquirySection,
    WorkQueueSection,
    WorkTimeSummarySection
};
use App\Support\Toolkit\CsvFacade;
use CommonToolkit\Helper\Data\JsonHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Auskunftsgenerator je Betroffenenart (Feature 129, Vollscan H2): baut aus
 * den {@see SubjectDataSection}-Abschnitten die echte Betroffenen-Auskunft
 * (Art. 15) als JSON + PDF und die Datenübertragbarkeits-CSV (Art. 20, nur
 * Stammdaten) und legt die Dateien mit dem Fall-DEK verschlüsselt am
 * Betroffenenfall ab — Crypto-Shredding des Falls vernichtet damit auch die
 * erzeugten Auskunftspakete.
 */
class SubjectDataExporter {
    /** Ablage-Präfix der DEK-verschlüsselten Exportdateien (private Disk). */
    public const string STORAGE_PREFIX = 'privacy/exports/';

    public function __construct(private readonly PrivacyEventService $events) {}

    /**
     * Abschnitts-Verdrahtung je Betroffenenart (Muster GoBD-Sections).
     *
     * @return list<SubjectDataSection>
     */
    public function sectionsFor(DataSubjectKind $kind): array {
        return match ($kind) {
            DataSubjectKind::User => [
                new UserMasterDataSection,
                new WorkTimeSummarySection,
                new LocationPointsSection,
                new PersonnelFileSection,
                new LearningRecordsSection,
                // Lesebestätigungen und Seitenbesuche der Wissensseiten (Feature 191).
                new KnowledgeRecordsSection,
                // Eigene Wünsche und Stimmen (Feature 206).
                new AppWishesSection,
                // Eigene und betreffende Notizen, auch private (MVP-2087).
                new CommunicationNotesSection,
                // Phase 206: bestätigte Hinweise und Besuche; Fragen, Vertretungen, Tageskurzfassung.
                new PartyNoticesSection,
                new WorkQueueSection,
                new AddressBookSection,
                // Kalender und Mailclient ohne Mailtexte (MVP-2093).
                new CalendarSection,
                new MailClientSection,
                new MailCacheSection,
                // Phase 206: Echtheitsprüfung (Feature 214) — Freigaben und Prüfvermerke.
                new MailTrustSection,
                // Phase 206: Mail-Ablage (Feature 215) — Ablagen an die Person, ihre Schritte und Absender-Regeln.
                new MailFilingSection,
                // Phase 206: Änderungsmeldungen (Feature 218) — eigene Bestätigungen und Entscheidungen.
                new PortalChangeRequestsSection,
                // Phase 206: Freigaben (Feature 218, MVP-2073) — vorgelegt oder aus Mailantwort erfasst.
                new DocumentApprovalsSection,
                new AuditTrailSection,
            ],
            DataSubjectKind::PortalUser => [
                new PortalUserMasterDataSection,
                new LearningRecordsSection,
                new AddressBookSection,
                new MailCacheSection,
                // Phase 208: Terminanfragen über das Portal und die eigene Adresse.
                new CalendarSection,
                // Phase 206: Änderungsmeldungen (Feature 218) — selbst gesendete Meldungen.
                new PortalChangeRequestsSection,
                // Phase 206: Freigaben (Feature 218, MVP-2073) — selbst entschiedene Vorlagen.
                new DocumentApprovalsSection,
                new AuditTrailSection,
            ],
            DataSubjectKind::Customer => [
                new CustomerMasterDataSection,
                new ContactDetailsSection,
                new CommunicationNotesSection,
                // Hinweise an der Partei, auch abgelaufene (Feature 213).
                new PartyNoticesSection,
                new CustomerDocumentsSection,
                // Aufnahmeakten über den Lead (Feature 200): Aufbewahrung und Rechtsgrundlage je Fassung.
                new LeadIntakeSection,
                // Fristmerkmale und Leistungsumfang (Feature 197).
                new CustomerDeadlineSection,
                // Phase 206: Mail-Ablage (Feature 215) — Ablagen beim Kunden und zugeordnete Absender.
                new MailFilingSection,
                new AddressBookSection,
                new MailCacheSection,
                // Phase 208: Terminanfragen über die eigene Adresse.
                new CalendarSection,
                // Phase 206: Echtheitsprüfung (Feature 214) — in Mails genannte Bankverbindungen.
                new MailTrustSection,
                // Phase 206: Änderungsmeldungen (Feature 218) — Meldungen aus dem Portal.
                new PortalChangeRequestsSection,
                // Phase 206: Freigaben (Feature 218, MVP-2073) — Vorlagen mit Frage und Entscheidung.
                new DocumentApprovalsSection,
                // Phase 206: Website-Anfragen (Feature 219) der Leads, aus denen der Kunde hervorging.
                new WebInquirySection,
            ],
            DataSubjectKind::Supplier => [
                new SupplierMasterDataSection,
                new ContactDetailsSection,
                new CommunicationNotesSection,
                // Feature 213
                new PartyNoticesSection,
                new SupplierDocumentsSection,
                new AddressBookSection,
                new MailCacheSection,
                // Phase 208
                new CalendarSection,
                // Phase 206: Echtheitsprüfung (Feature 214)
                new MailTrustSection,
            ],
            DataSubjectKind::Lead => [
                new LeadMasterDataSection,
                new CommunicationNotesSection,
                new LeadIntakeSection,
                // Phase 206: Website-Anfragen (Feature 219)
                new WebInquirySection,
                new AddressBookSection,
                new MailCacheSection,
                // Phase 208
                new CalendarSection,
            ],
            DataSubjectKind::JobApplication => [
                new JobApplicationMasterDataSection,
                new ApplicationRecordsSection,
                new AddressBookSection,
                new MailCacheSection,
                // Phase 208
                new CalendarSection,
            ],
            DataSubjectKind::ClubMember => [
                new ClubMemberMasterDataSection,
                new ContactDetailsSection,
                new ClubRecordsSection,
                new AddressBookSection,
                new MailCacheSection,
                // Phase 208
                new CalendarSection,
            ],
        };
    }

    /**
     * Betroffenenarten, deren Modul die Organisation nutzt — Arten aus Kern
     * und Plattform immer (MVP-1009).
     *
     * @return list<DataSubjectKind>
     */
    public function availableKinds(): array {
        $modules = app(ModuleRegistry::class);
        $features = app(FeatureFlagResolver::class);

        return array_values(array_filter(DataSubjectKind::cases(), static function (DataSubjectKind $kind) use ($modules, $features): bool {
            $class = $kind->modelClass();
            $code = $modules->byTable((new $class)->getTable())?->licenseCode();

            return $code === null || $features->isEnabled($code);
        }));
    }

    /**
     * Betroffenen-Datensatz hart org-gescopt auflösen — fremde Organisationen
     * enden im ModelNotFound (404), nie in einer leeren Auskunft.
     */
    public function resolve(DataSubjectKind $kind, int $organizationId, int $id): Model {
        $class = $kind->modelClass();
        $query = $class::query()->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->whereKey($id);
        if ($kind === DataSubjectKind::PortalUser) {
            $query->whereNotNull('customer_id');
        }

        return $query->firstOrFail();
    }

    /**
     * Vollständige Auskunfts-Datenstruktur (JSON-/PDF-/CSV-Quelle).
     *
     * @return array<string, mixed>
     */
    public function build(DataSubjectRequest $request, DataSubjectKind $kind, Model $subject): array {
        $organization = $request->organization;
        $sections = [];
        foreach ($this->sectionsFor($kind) as $section) {
            $sections[] = array_merge([
                'key' => $section->key(),
                'title' => $section->title(),
                'portable' => $section->portable(),
            ], $section->build($subject));
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'organization' => $organization !== null ? (string) $organization->name : '',
            'request_number' => (string) $request->request_number,
            'subject_kind' => $kind->value,
            'subject_kind_label' => $kind->label(),
            'subject_id' => (string) $subject->getAttribute('sqid'),
            'subject_label' => $this->subjectLabel($kind, $subject),
            'sections' => $sections,
        ];
    }

    /** Anzeigename des Betroffenen (nur für Kopf der Auskunft, nie für Events). */
    public function subjectLabel(DataSubjectKind $kind, Model $subject): string {
        $label = match ($kind) {
            DataSubjectKind::User, DataSubjectKind::PortalUser => $subject instanceof User ? $subject->name : null,
            DataSubjectKind::Customer => $subject instanceof Customer ? ($subject->name ?: $subject->company) : null,
            DataSubjectKind::Supplier => $subject instanceof Supplier ? ($subject->name ?: $subject->company) : null,
            DataSubjectKind::Lead => $subject instanceof Lead ? $subject->displayName() : null,
            DataSubjectKind::JobApplication => $subject instanceof JobApplication ? $subject->candidate_name : null,
            DataSubjectKind::ClubMember => $subject instanceof ClubMember ? $subject->fullName() : null,
        };

        return trim((string) $label) !== '' ? (string) $label : '—';
    }

    /** @param array<string, mixed> $payload */
    public function toJson(array $payload): string {
        return JsonHelper::encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Art.-20-CSV: NUR die vom Betroffenen bereitgestellten Stammdaten
     * (portable Abschnitte), flach als eine Zeile mit Maschinenschlüsseln.
     *
     * @param array<string, mixed> $payload
     */
    public function toPortabilityCsv(array $payload): string {
        $row = [];
        /** @var list<array<string, mixed>> $sections */
        $sections = $payload['sections'] ?? [];
        foreach ($sections as $section) {
            if (empty($section['portable'])) {
                continue;
            }
            /** @var array<string, array{label: string, value: string|null}> $fields */
            $fields = $section['fields'] ?? [];
            foreach ($fields as $key => $field) {
                // Schlüsselkollision zwischen Abschnitten: Abschnittspräfix.
                $column = array_key_exists($key, $row) ? ($section['key'] ?? 'section') . '_' . $key : $key;
                $row[$column] = $field['value'] ?? '';
            }
        }

        return CsvFacade::buildCsv(array_keys($row), [$row]);
    }

    /**
     * Lesbare Art.-15-Auskunft als PDF (übers pdf-toolkit, Muster DSFA-Bericht).
     *
     * @param array<string, mixed> $payload
     */
    public function renderPdf(array $payload, ?int $organizationId): string {
        return app(DocumentDesignRenderer::class)->renderPdf(
            RenderDocumentKind::Report,
            'privacy.requests.subject-export-pdf',
            ['payload' => $payload],
            $organizationId,
        );
    }

    /**
     * Erzeugt JSON/PDF/CSV, verschlüsselt sie mit dem Fall-DEK und hängt sie
     * als Anhänge an den Fall. Ereignis in der Hash-Kette OHNE Klartext-PII.
     * Für Mitarbeiter (Feature 141) kommen die aktuellen Dateien der
     * Personalakte als weitere DEK-verschlüsselte Anhänge dazu.
     *
     * @param array<string, mixed> $payload
     * @return list<PrivacyAttachment>
     */
    public function attachFiles(DataSubjectRequest $request, DataSubjectKind $kind, array $payload, ?User $actor, ?Model $subject = null): array {
        $dek = $request->recordDek();
        if ($dek === null) {
            throw new RuntimeException('Fall ist kryptografisch geschreddert – Auskunft kann nicht abgelegt werden.');
        }

        $number = (string) $request->request_number;
        $files = [
            ['auskunft-' . $number . '.json', 'application/json', $this->toJson($payload)],
            ['auskunft-' . $number . '.pdf', 'application/pdf', $this->renderPdf($payload, (int) $request->organization_id)],
            ['datenuebertragbarkeit-' . $number . '.csv', 'text/csv', $this->toPortabilityCsv($payload)],
        ];
        if ($kind === DataSubjectKind::User && $subject instanceof User) {
            array_push($files, ...$this->personnelFileContents($subject, $number));
        }

        $crypto = app(DataProtectionCryptoService::class);
        $attachments = [];
        foreach ($files as [$filename, $mime, $bytes]) {
            $path = self::STORAGE_PREFIX . $request->id . '/' . Str::random(40) . '.enc';
            Storage::disk('local')->put($path, $crypto->encryptWithDek($bytes, $dek));

            $attachments[] = PrivacyAttachment::create([
                'organization_id' => $request->organization_id,
                'attachable_type' => $request->getMorphClass(),
                'attachable_id' => $request->getKey(),
                'filename' => $filename,
                'path' => $path,
                'size' => strlen($bytes),
                'mime' => $mime,
                'uploaded_by' => $actor?->id,
            ]);
        }

        $this->events->record($request, 'subject_export_generated', $actor, [
            'kind' => $kind->value,
            'files' => count($attachments),
        ]);
        if ($subject !== null) {
            $this->notifyPrivateRecordOwners($request, $kind, $subject, $actor);
        }

        return $attachments;
    }

    /**
     * Private Einträge anderer stehen mit Inhalt nur in der Auskunft (Feature 209);
     * ihre Eigentümer erfahren es ohne Inhalt und ohne Namen der betroffenen
     * Person, das Fall-Journal hält nur Anzahlen je Abschnitt fest.
     */
    private function notifyPrivateRecordOwners(DataSubjectRequest $request, DataSubjectKind $kind, Model $subject, ?User $actor): void {
        $owners = [];
        $sections = [];
        foreach ($this->sectionsFor($kind) as $section) {
            if (! $section instanceof DisclosesPrivateRecords) {
                continue;
            }
            foreach ($section->privateRecordOwners($subject) as $userId => $count) {
                $owners[$userId] = ($owners[$userId] ?? 0) + $count;
                $sections[$section->key()] = ($sections[$section->key()] ?? 0) + $count;
            }
        }
        if ($owners === []) {
            return;
        }

        $this->events->record($request, 'subject_export_private_records', $actor, ['sections' => $sections, 'owners' => count($owners)]);

        $dispatcher = app(NotificationDispatcher::class);
        $recipients = User::query()->withoutGlobalScopes()
            ->where('organization_id', (int) $request->organization_id)
            ->whereKey(array_keys($owners))
            ->get();
        foreach ($recipients as $owner) {
            $params = ['count' => $owners[(int) $owner->id]];
            // Subjekt ist die Person selbst: die Meldung verweist nicht auf den Fall.
            $dispatcher->notify(NotificationEvent::PrivacyPrivateRecordsDisclosed, $owner, $owner, [
                'title' => (string) __('privacy.disclosure.notification_title'),
                'title_key' => 'privacy.disclosure.notification_title',
                'message' => (string) __('privacy.disclosure.notification', $params),
                'message_key' => 'privacy.disclosure.notification',
                'message_params' => $params,
                'icon' => 'privacy_tip',
            ]);
        }
    }

    /**
     * Aktuelle Version jedes Personalakten-Dokuments als Rohbytes
     * (Feature 141 × Art. 15 Abs. 3 — Kopie der Daten).
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function personnelFileContents(User $member, string $number): array {
        $files = [];
        $documents = \App\Models\Document\Document::query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->personnelFilesOf($member)
            ->with('currentVersion')
            ->orderBy('id')
            ->get();
        foreach ($documents as $index => $document) {
            $version = $document->currentVersion;
            if ($version === null) {
                continue;
            }
            $disk = Storage::disk($version->disk);
            if (! $disk->exists($version->path)) {
                continue;
            }
            $files[] = [
                sprintf('personalakte-%s-%02d-%s', $number, $index + 1, $version->original_name),
                (string) ($version->mime ?: 'application/octet-stream'),
                (string) $disk->get($version->path),
            ];
        }

        return $files;
    }
}
