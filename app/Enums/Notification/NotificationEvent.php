<?php
/*
 * Created on   : Wed Jun 10 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : NotificationEvent.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

namespace App\Enums\Notification;

use App\Enums\Concerns\HasOptions;
use App\Enums\Contracts\HasLabel;
use App\Enums\User\UserRole;

/**
 * Ereignistypen-Registry für Benachrichtigungen & Eskalationen (MVP-018).
 *
 * Jeder Case ist im Code real verdrahtet — entweder synchron (Service-Trigger)
 * oder über den Fristen-Scanner (notifications:scan-deadlines). Die
 * default*()-Methoden liefern die Seed-Defaults, die greifen, solange eine
 * Organisation keine eigene NotificationRule-Zeile angelegt hat.
 */
enum NotificationEvent: string implements HasLabel {
    use HasOptions;

    /** Synchron: OpenIssueService::assign()/create() */
    case OpenIssueAssigned = 'openIssue.assigned';
    /** Scanner: OpenIssue mit due_at innerhalb des Vorlaufs */
    case OpenIssueDueSoon = 'openIssue.dueSoon';
    /** Scanner: OpenIssue mit überschrittener due_at */
    case OpenIssueOverdue = 'openIssue.overdue';
    /** Scanner: Kommunikationsnotiz mit fälliger Folgeaktion */
    case CommunicationFollowupDueSoon = 'communication.followupDueSoon';
    /** Scanner: Kommunikationsnotiz mit überfälliger Folgeaktion */
    case CommunicationFollowupOverdue = 'communication.followupOverdue';
    /** Synchron: der Postfachabruf hat eine Rechnungsnachfrage als E-Mail-Notiz beim Kunden erfasst (Befund 2026-10-19). */
    case CommunicationMailReceived = 'communication.mailReceived';
    // Phase 206: KI im Mailweg (Feature 216, MVP-2065)
    /** Synchron: MailToneObserver — eingegangene Mail mit roter Ton-Ampel; nennt nur das Postfach, nie Absender, Betreff oder Grund. */
    case CommunicationMailToneRed = 'communication.mailToneRed';
    /** Scanner: Dokument läuft innerhalb des Vorlaufs ab */
    case DocumentExpiringSoon = 'document.expiringSoon';
    /** Scanner: Dokument ist abgelaufen */
    case DocumentExpired = 'document.expired';
    /** Synchron: TimeCorrectionService::submit() */
    case TimeCorrectionRequested = 'timeCorrection.requested';
    /** Synchron: TimeCorrectionService::approve()/reject() */
    case TimeCorrectionDecided = 'timeCorrection.decided';
    /** Synchron: OvertimeRequestService::submit() (MVP-519) */
    case OvertimeRequested = 'overtime.requested';
    /** Synchron: OvertimeRequestService::approve()/reject() (MVP-519) */
    case OvertimeDecided = 'overtime.decided';
    /** Synchron: VacationController::store() (MVP-538) */
    case VacationRequested = 'vacation.requested';
    /** Synchron: VacationController::approve()/reject() — nur finale Entscheidung (MVP-538) */
    case VacationDecided = 'vacation.decided';
    /** Synchron: AttendancePlausibilityScanService — neuer offener Befund an die betroffene Person (MVP-538) */
    case AttendanceUnclearCase = 'attendance.unclearCase';

    // Abend-Erinnerung bei offener Stempelung (MVP-803).
    case AttendanceOpenReminder = 'attendance.openReminder';
    /** Synchron: MonthClosureService::submit() */
    case MonthClosureSubmitted = 'monthClosure.submitted';
    /** Scanner: ISMS-Zertifikat läuft innerhalb des Vorlaufs (30 Tage) ab */
    case IsmsCertificateExpiring = 'isms.certificateExpiring';
    /** Scanner: ISMS-Korrekturmaßnahme mit überschrittener Fälligkeit (open/inProgress) */
    case IsmsCorrectiveActionOverdue = 'isms.correctiveActionOverdue';
    /** Scanner: jüngste freigegebene Netto-Risikobewertung mit valid_until innerhalb des Vorlaufs (30 Tage) bzw. überschritten */
    case IsmsRiskReviewDue = 'isms.riskReviewDue';
    /** Scanner: ISMS-Schwachstelle mit überschrittener Frist (due_on, Status open/underReview/mitigating) */
    case IsmsVulnerabilityOverdue = 'isms.vulnerabilityOverdue';
    /** Synchron: neuer kritischer ISMS-Sicherheitsvorfall (SecurityIncidentService::create) */
    case IsmsIncidentCritical = 'isms.incidentCritical';
    /** Scanner: ISMS-Lieferantenbewertung mit überschrittenem Review (next_review_on, nicht freigegeben) */
    case IsmsSupplierReviewOverdue = 'isms.supplierReviewOverdue';
    /** Scanner: Service-Ticket mit SLA-Restzeit unter dem Schwellwert (gefährdet) */
    case SlaAtRisk = 'sla.atRisk';
    /** Scanner: Service-Ticket mit überschrittener SLA-Frist (verletzt) */
    case SlaBreached = 'sla.breached';
    /** Scanner: internes Ziel (OLA) des Queue-Teams überschritten — an die Teamleitung des OLA-Teams (MVP-1548) */
    case SlaOlaBreached = 'sla.olaBreached';
    /** Scanner: SLA-Inklusivzeit-Kontingent eines Vertrags erreicht die Warnschwelle (Feature 010 → Rang 44) */
    case SlaQuotaWarning = 'sla.quotaWarning';
    /** Scanner: Asset-Ausgabe mit überschrittener erwarteter Rückgabe (Feature 009) */
    case AssetReturnOverdue = 'asset.returnOverdue';
    /** Scanner: Angebotsfrist einer Ausschreibung rückt näher (Feature 108, MVP-626) */
    case TenderSubmissionDueSoon = 'tender.submissionDueSoon';
    /** Scanner: Angebotsfrist überschritten — nach ihr ist keine Abgabe mehr möglich */
    case TenderSubmissionOverdue = 'tender.submissionOverdue';
    /** Scanner: Bindefrist läuft ab — danach ist der Bieter nicht mehr gebunden */
    case TenderBindingExpiring = 'tender.bindingExpiring';
    /** Scanner: Wartungs-/Prüfplan fällig innerhalb des Vorlaufs (Feature 009) */
    case MaintenanceDueSoon = 'maintenance.dueSoon';
    /** Scanner: Wartungs-/Prüfplan mit überschrittener Fälligkeit (Feature 009) */
    case MaintenanceOverdue = 'maintenance.overdue';
    /** Synchron: neues kritisches Sicherheitsereignis (Unfall/critical) — SafetyEventService::create (Feature 013) */
    case SafetyCriticalEvent = 'safety.criticalEvent';
    /** Scanner: freigegebene Gefährdungsbeurteilung mit Wiedervorlage innerhalb des Vorlaufs bzw. überschritten (Feature 132) */
    case SafetyAssessmentReviewDue = 'safety.assessmentReviewDue';
    /** Scanner: Wiederholungsunterweisung je Teilnehmer fällig/überfällig — jüngster Nachweis je Person+Thema (Feature 132) */
    case SafetyInstructionDue = 'safety.instructionDue';
    /** Scanner: arbeitsmedizinische Vorsorge fällig/überfällig — jüngste Vorsorge je Person+Art (Feature 132) */
    case SafetyCheckupDue = 'safety.checkupDue';
    /** Scanner: Pflichtschulung fällig/überfällig — Soll-Eintrag im Vorlauf des Kurses (Feature 145) */
    case TrainingDue = 'training.due';
    /** Synchron: LearningEnrollmentService::enroll() — Zuweisung an eine Person mit Konto (Feature 149, MVP-780) */
    case LearningEnrolled = 'learning.enrolled';
    /** Scanner: Einschreibung mit due_at innerhalb des Vorlaufs */
    case LearningDueSoon = 'learning.dueSoon';
    /** Scanner: Einschreibung mit überschrittener due_at */
    case LearningOverdue = 'learning.overdue';
    /** Synchron: LearningAssignmentService::submit() — Abgabe wartet auf Bewertung */
    case LearningSubmissionReceived = 'learning.submissionReceived';
    /** Synchron: LearningAssignmentService::grade()/returnForRevision() — Rückmeldung an die lernende Person */
    case LearningGraded = 'learning.graded';
    /** Synchron: LearningCompletionService::issueCertificate() */
    case LearningCertificateIssued = 'learning.certificateIssued';
    /** Synchron: LearningCompletionService::revoke() — an die betroffene Person (MVP-1599) */
    case LearningCertificateRevoked = 'learning.certificateRevoked';
    /** Synchron: LearningQuizService — Prüfung nicht bestanden und keine Versuche mehr (MVP-1266) */
    case LearningFailedFinal = 'learning.failedFinal';
    /** Synchron: LearningEventService::promoteFromWaitlist() */
    case LearningWaitlistPromoted = 'learning.waitlistPromoted';
    /** Synchron: LearningBookingService::confirm()/reject() */
    case LearningBookingDecided = 'learning.bookingDecided';
    /** Scanner: ClubEventReminderScan — angemeldeter Vereinstermin beginnt bald (Feature 159, MVP-845) */
    case ClubEventReminder = 'club.eventReminder';
    /** Synchron: ClubEventService::update() — Vereinstermin verschoben */
    case ClubEventRescheduled = 'club.eventRescheduled';
    /** Synchron: ClubEventService::cancel() — Vereinstermin abgesagt */
    case ClubEventCancelled = 'club.eventCancelled';
    /** Synchron: ClubEventService::cancelRegistration() — Mitglied von der Warteliste nachgerückt */
    case ClubWaitlistPromoted = 'club.waitlistPromoted';
    /** Synchron: ClubHorseService::flagUnavailable() — Pferd gesperrt, betroffene Reitstunde zur Neuplanung (MVP-854) */
    case ClubHorseUnavailable = 'club.horseUnavailable';
    /** Synchron: LearningTimeService::stop() — Lernzeit außerhalb der Arbeitszeit wartet auf Freigabe */
    case LearningTimeApprovalRequested = 'learning.timeApprovalRequested';
    /** Synchron: LearningQuestionService::ask() — Frage einer lernenden Person an Verantwortliche/Trainer (MVP-789) */
    case LearningQuestionAsked = 'learning.questionAsked';
    /** Scanner: Mitarbeiter-Qualifikation/Unterweisung läuft innerhalb des Vorlaufs (30 Tage) ab (Feature 013) */
    case QualificationExpiring = 'qualification.expiring';
    /** Synchron: Schichttausch beantragt (Feature 007) — an Ziel-Kollegen bzw. Teamleitung */
    case ShiftExchangeRequested = 'shiftExchange.requested';
    /** Synchron: Schichttausch freigegeben/abgelehnt (Feature 007) — an Antragsteller */
    case ShiftExchangeDecided = 'shiftExchange.decided';
    /** Synchron: Kunde stellt über Portal/Token eine Rückfrage (Feature 012) — an Verantwortlichen/Teamleitung */
    case CustomerQueryRaised = 'customer.queryRaised';
    // Kundeneingang aus dem Portal (MVP-1074/1075): neu eingereicht bzw. Antwort,
    // Nachreichung, Angebotsentscheidung oder Druckfreigabe des Kunden.
    // Abnahme über Signaturlink oder Portal (MVP-1572): an die Person, die den Link ausgestellt bzw. das Protokoll zur Prüfung gestellt hat.
    case ProtocolCustomerSigned = 'protocol.customerSigned';
    case ProtocolCustomerRejected = 'protocol.customerRejected';
    case CustomerIntakeSubmitted = 'customer.intakeSubmitted';
    case CustomerIntakeActivity = 'customer.intakeActivity';

    case IdeaMapShared = 'ideaMap.shared';

    /** Zustellproblem einer Sendung (Feature 059, MVP-128). */
    case ShipmentDeliveryProblem = 'shipment.deliveryProblem';

    /** Synchron: eingehender Anruf auf die Opt-in-Durchwahl eines Mitarbeiters (Feature 056, MVP-118) — gezielt an genau diese Person. */
    case CtiIncomingCall = 'cti.incomingCall';
        // Helpdesk (Feature 065, P3) — sla.atRisk/breached existieren bereits.
    case TicketAssigned = 'ticket.assigned';
    case TicketCustomerReplied = 'ticket.customerReplied';
    case TicketWaitingExpired = 'ticket.waitingExpired';
    /** Scanner: Wirksamkeitsprüfung eines gelösten Problems/Known Errors überfällig (Feature 065, MVP-156). */
    case ProblemEffectivenessDue = 'problem.effectivenessDue';

        // Betriebsereignisse (Feature 041, MVP-053–058) über den
        // OperationsAlertService — Empfänger sind Adminrollen, nie die
        // „betroffene Person".
    // Feature 070: Krisenalarm an den Krisenstab (überstimmt Ruhezeiten, D7).
    case CrisisAlert = 'crisis.alert';

    // Feature 072: Fristeneskalation überfälliger Reklamationen (MVP-255).
    case ClaimEscalation = 'claim.escalation';
    /** Scanner: gleichartige Reklamationen über der Schwelle (Feature 072, MVP-886). */
    case ClaimPattern = 'claim.pattern';
    /** Synchron: Nachreichung des Kunden im Portal — an den Verantwortlichen des Falls. */
    case ClaimCustomerNote = 'claim.customerNote';
    /** Scanner: Frühwarnung mit Handlungsempfehlung (Feature 002, MVP-889). */
    case ReportWarning = 'report.warning';

    // Feature 026: Prozedur-Abweichung mit Folgeaktion „eskalieren“ (MVP-881).
    case ProcedureDeviationEscalated = 'procedure.deviationEscalated';
    /** Synchron: Vier-Augen-Schritt wartet auf eine zweite Person (MVP-1301). */
    case ProcedureSecondPersonRequested = 'procedure.secondPersonRequested';

    // Feature 073: überfällige Verleih-Rückgabe (MVP-264).
    case RentalReturnOverdue = 'rental.returnOverdue';
    /** Synchron: Portal-Verleihanfrage eingegangen (Feature 073, MVP-714) — an die Leitung zur Entscheidung. */
    case RentalRequested = 'rental.requested';
    /** Synchron: Position eines verliehenen Geräts außerhalb des Einsatzorts (MVP-975). */
    case RentalGeofenceDeviation = 'rental.geofenceDeviation';

    // Feature 087: Terminanfrage und Kunden-Storno aus dem Portal — an die Disposition.
    case AppointmentRequested = 'appointment.requested';
    case AppointmentCanceled = 'appointment.canceled';

    // Personalakte (Feature 141, MVP-987): Kreis und betroffene Person adressiert der PersonnelFileService selbst.
    case HrFileAckRequested = 'hrFile.ackRequested';
    case HrFileSubmissionReceived = 'hrFile.submissionReceived';
    case HrFileSubmissionDecided = 'hrFile.submissionDecided';

    // Feature 074: Leasing-/Vertragsfrist wird fällig (MVP-273/278).
    case AssetFinanceDeadline = 'assetFinance.deadline';

    // Welle D (CLM): allgemeine Vertragsfrist/-obligation wird fällig.
    case ContractDeadlineDue = 'contract.deadlineDue';
    /** Scanner: Kundenfristen der zuständigen Person rücken in die Vorwarnzeit — gebündelt je Person (Feature 197, MVP-1633). */
    case CustomerDeadlineDueSoon = 'customer.deadlineDueSoon';
    /** Scanner: Kundenfristen sind überfällig — gebündelt je Person (Feature 197, MVP-1633). */
    case CustomerDeadlineOverdue = 'customer.deadlineOverdue';
    /** Scanner: Aufnahmeakten der zuständigen Person sind zu aktualisieren (GwG-Re-Identifizierung u. a., Feature 200, MVP-1643). */
    case LeadIntakeRefreshDue = 'leadIntake.refreshDue';
    // Phase 206: Website-Anfragen (Feature 219, MVP-2074/2075) — Texte ohne Namen und ohne Angaben aus der Anfrage.
    /** Synchron: WebInquiryIntake — neue Anfrage über ein Website-Formular; an jedes Mitglied des Zielteams. */
    case LeadIntakeWebInquiryReceived = 'leadIntake.webInquiryReceived';
    /** Synchron: LeadIntakeLinkService::complete() — Interessent hat den Aufnahmebogen abgeschlossen; an die zuständige Person. */
    case LeadIntakeFormCompleted = 'leadIntake.formCompleted';
    /** Scanner: Wissensseiten der verantwortlichen Person sind zu prüfen bzw. ihre Gültigkeit endet — gebündelt je Person (Feature 191, MVP-1665). */
    case KnowledgePageReviewDue = 'knowledgePage.reviewDue';
    // Phase 206: Wissen (Feature 191, MVP-2077)
    /** Befehl knowledge-pages:remind-readings — befristete Pflichtlektüre ist fällig; einmal je Fassung, gebündelt je Person. */
    case KnowledgePageReadingDue = 'knowledgePage.readingDue';

    // Feature 157 (MVP-822): Unterschrift oder Nachweis zu einer
    // Kundenvereinbarung eingegangen — Nachweise warten auf die Prüfung.
    case ContractSignatureReceived = 'contract.signatureReceived';

    // MVP-952: freigegebener VPI-Stand ergibt einen Anpassungsvorschlag.
    case ContractIndexationProposed = 'contract.indexationProposed';

    // MVP-415: Rechnungsentwurf aus Abrechnungsplan erzeugt (nie Auto-Versand).
    case InvoiceRecurringDraft = 'invoice.recurringDraft';

    // MVP-675: Wiederkehrender Vorgang überfällig — das Original fehlt oder
    // der erzeugte Buchungsentwurf liegt ungeprüft.
    case AccountingRecurringOverdue = 'accounting.recurringOverdue';

    // MVP-686: Steuerliche Meldefrist steht an oder ist überschritten.
    case AccountingFilingDue = 'accounting.filingDue';

    // MVP-417: Führerscheinkontrolle fällig/überfällig (Halterhaftung).
    case DriverLicenseCheckDue = 'fleet.licenseCheckDue';
    /** Synchron: ComplianceFindingRecorder — neuer Lenk-/Ruhezeit-Befund an Fahrer + Disposition (Feature 144, MVP-719) */
    case DrivingTimeViolation = 'drivingTime.violation';

    // MVP-437: Öffentliche Bewerbung eingegangen (an die verantwortliche Person,
    // ohne Bewerberunterlagen im Text).
    case RecruitingApplicationReceived = 'recruiting.applicationReceived';

    // Feature 075: Prüfung fällig/überfällig (MVP-285/288).
    case AssetInspectionDue = 'assetCompliance.inspectionDue';

    // Vollaudit 2026-07 (N4): Entscheidung über die Monatsfreigabe an die
    // betroffene Person (approve/reject/reopen).
    case MonthClosureDecided = 'monthClosure.decided';

    // Vollaudit 2026-07 (H12), Feature 083 Domainverwaltung.
    case DomainExpiring = 'domain.expiring';
    case DomainTransferChanged = 'domain.transferChanged';
    case DomainSyncFailed = 'domain.syncFailed';
    case DomainHighRiskAction = 'domain.highRiskAction';
    /** Scanner: Verlängerungskosten einer Domain über dem Schwellwert der Organisation (MVP-1614) */
    case DomainRenewalCostHigh = 'domain.renewalCostHigh';
    /** Scanner: Guthaben und Kreditrahmen eines Anbieterkontos decken anstehende Verlängerungen nicht (MVP-1614) */
    case DomainBalanceRisk = 'domain.balanceRisk';

    // Vollaudit 2026-07 (M16), Feature 045 Finanzschnittstelle.
    case FinanceTransferFailed = 'finance.transferFailed';
    case FinanceBankImportFailed = 'finance.bankImportFailed';
    case FinanceReconciliationReview = 'finance.reconciliationReview';

    // Vollaudit 2026-07 (M19), Feature 048 E2: MHD-Überwachung.
    case InventoryLotExpiring = 'inventory.lotExpiring';

    // Angebots-Nachfassen (Feature 112, MVP-601).
    case QuoteFollowUpDue = 'quote.followUpDue';
    case QuoteExpiringWithoutReaction = 'quote.expiringWithoutReaction';

    // Sicherheitseinbehalte (Feature 113, MVP-602): Der Einbehalt verjährt
    // zugunsten des Kunden, wenn ihn niemand einfordert.
    case RetentionReleaseDue = 'finance.retentionReleaseDue';

    // Bürgschaftsregister (Feature 114, MVP-603). Zwei getrennte Ereignisse,
    // weil die Risiken gegenläufig sind: Eine GESTELLTE Bürgschaft, die
    // niemand zurückfordert, kostet weiter Avalprovision; eine ERHALTENE, die
    // abläuft, nimmt die Sicherheit.
    case GuaranteeExpiring = 'finance.guaranteeExpiring';
    case GuaranteeReturnDue = 'finance.guaranteeReturnDue';

    // Gewährleistungsfristen (Feature 115, MVP-604).
    case WarrantyExpiring = 'warranty.expiring';
    // Der teure Fall: Die Frist des Subunternehmers endet VOR der eigenen.
    case WarrantySubcontractorEndsFirst = 'warranty.subcontractorEndsFirst';

    // Pflichtnachweise von Subunternehmern (Feature 117, MVP-606).
    case SupplierCredentialExpiring = 'supplier.credentialExpiring';

    // Vollaudit 2026-07 (M31), Feature 069 Investitionen (MVP-209).
    case InvestmentDecisionDue = 'investment.decisionDue';
    /** Neuer Investitionsvorschlag von Mitarbeitenden oder über den öffentlichen Link (MVP-936). */
    case InvestmentProposed = 'investment.proposed';
    case InvestmentDecided = 'investment.decided';
    /** Budgetantrag wartet auf eine Freigabestufe — an die Zuständigen der Stufe (MVP-1522). */
    case InvestmentApprovalRequested = 'investment.approvalRequested';

    case OperationsBackupOverdue = 'operations.backupOverdue';
    case OperationsBackupFailed = 'operations.backupFailed';
    case OperationsRestoreTestOverdue = 'operations.restoreTestOverdue';
    case OperationsUpdateAvailable = 'operations.updateAvailable';
    case OperationsUpdateSecurity = 'operations.updateSecurity';
    case OperationsLicenseExpiring = 'operations.licenseExpiring';
    case OperationsCredentialExpiring = 'operations.credentialExpiring';
    case OperationsConnectionFailing = 'operations.connectionFailing';
    case OperationsComponentEol = 'operations.componentEol';
    case OperationsPluginDisabled = 'operations.pluginDisabled';
    case OperationsSchedulerOverdue = 'operations.schedulerOverdue';
    case OperationsQueueDegraded = 'operations.queueDegraded';
    case OperationsMaintenanceScheduled = 'operations.maintenanceScheduled';
    case OperationsProblemReportReceived = 'operations.problemReportReceived';

    // Cloud-Dokumenteingang (Feature 080, P9; Audit 2026-08, W4.4). Bewusst
    // unter dem `operations.`-Präfix: damit greifen Default-Kanäle,
    // Admin-Empfänger und Aufgaben-Spiegelung ohne Sonderweg — der Alarm ist
    // ein Betriebsereignis, kein Vorgang einer betroffenen Person.
    case OperationsCloudIntakeReauth = 'operations.cloudIntakeReauth';
    case OperationsCloudIntakeQuarantined = 'operations.cloudIntakeQuarantined';
    /** SmsBudgetService::noteUsage(): Warnschwelle bzw. Deckel des SMS-Kontingents im Monat erreicht (MVP-1619). */
    case OperationsSmsBudgetWarning = 'operations.smsBudgetWarning';

    // Sicherheitsereignisse (Feature 095/096): Plattform-Ebene, Versand
    // direkt an Plattform-Admins bzw. den betroffenen Nutzer — nie über
    // Org-Benachrichtigungsregeln.
    case SecurityIntegrity = 'security.integrity';
    case SecurityThreat = 'security.threat';
    case SecurityNewDevice = 'security.newDevice';
    case SecurityLockout = 'security.lockout';
    /** Synchron: OrganizationLockdownService — Notaus der Organisation ausgelöst bzw. aufgehoben (Feature 205, MVP-1657); direkt an alle Org-Admins. */
    case SecurityOrganizationLockdown = 'security.organizationLockdown';
    /** Synchron: TwoFactorChallengeController — Anmeldung per Wiederherstellungscode trotz Passkey-Pflicht (Feature 205, MVP-1656); direkt an Person und Org-Admins. */
    case SecurityPasskeyRecovery = 'security.passkeyRecovery';
    /** Synchron: DeviceApprovalService — ein Gerät fragt die Freigabe für die Anmeldung von außerhalb an (Feature 205, MVP-1655). */
    case AuthDeviceApprovalRequested = 'auth.deviceApprovalRequested';
    /** Synchron: WorkDelegationService — eine Vertretung wurde angelegt (Feature 202, MVP-1648); an die Vertretung, nie mit dem Anlass der Abwesenheit. */
    case DelegationCreated = 'delegation.created';
    /** Synchron: AppWishService — neuer Wunsch an die App (Feature 206, MVP-1658); an die Bearbeitenden der Organisation (Rollen der Regel), nie an die verfassende Person. */
    case WishSubmitted = 'wish.submitted';
    /** Synchron: AppWishService — Antwort auf einen Wunsch von Organisation, Plattformbetrieb oder Hersteller (Feature 206, MVP-1658/1659/1677); an Verfassende und Abstimmende. */
    case WishAnswered = 'wish.answered';

    // Vollscan 2026-08-23 (B7): Legacy-Mail-/PushNotifier abgelöst — Auftrags-
    // buch-, Notdienst-, Stundenzettel- und Chat-Ereignisse laufen über den
    // zentralen Dispatcher (Org-Regeln, Präferenzen und Ruhezeiten greifen).
    /** Synchron: CommentObserver — Kommentar an einem Auftragsbuch-Eintrag. */
    case DiaryCommentCreated = 'diary.commentCreated';
    /** Synchron: DiaryEntryObserver — Eintrag steht auf „Problem". */
    case DiaryProblem = 'diary.problem';
    /** Synchron: DiaryEntryObserver — Eintrag wurde als erledigt markiert. */
    case DiaryCompleted = 'diary.completed';
    /** Synchron: AttachmentObserver — neuer Anhang an einem Eintrag. */
    case DiaryAttachmentAdded = 'diary.attachmentAdded';
    // Phase 206: Unterlagen/Parken (MVP-2046)
    /** Scanner + synchron: ParkedOrderDueScan bzw. Eingang der Position — Wiedervorlage eines geparkten Auftrags fällig; an die zuständige Person. */
    case DiaryParkDue = 'diary.parkDue';
    // Phase 206: Fragen und Übergabe (MVP-2057)
    /** Synchron: WorkQuestionService — interne Frage an eine Person am Vorgang (auch weitergegeben); Text ohne Frage und ohne Kundendaten. */
    case WorkQuestionAsked = 'workQuestion.asked';
    /** Synchron: WorkQuestionService — Antwort auf eine Frage an die fragende Person; Text ohne Antwort und ohne Kundendaten. */
    case WorkQuestionAnswered = 'workQuestion.answered';
    // Phase 206: Änderungsmeldungen (Feature 218, MVP-2071)
    /** Synchron: PortalChangeRequests — Kunde hat Stammdaten im Portal gemeldet; nur an `portal.changes.decide`, Text ohne IBAN. */
    case CustomerPortalChangeSubmitted = 'customer.portalChangeSubmitted';
    // Phase 206: Feature 218 (MVP-2073)
    /** Synchron: DocumentApprovals — Kunde hat ein vorgelegtes Dokument freigegeben; an die vorlegende Person, Text nur mit dem Auftragstitel. */
    case DiaryCustomerApproved = 'diary.customerApproved';
    /** Synchron: EmergencyAssignmentObserver — Notdienst zugewiesen. */
    case EmergencyAssigned = 'emergency.assigned';
    /** Synchron: TimesheetObserver — Stundenzettel vom Kunden signiert. */
    case TimesheetSigned = 'timesheet.signed';
    /** Synchron: ChatNotificationService — Direktnachricht bzw. @-Erwähnung. */
    case ChatMessage = 'chat.message';
    /** Scanner: chat:send-reminders — fällige Chat-Erinnerung. */
    case ChatReminder = 'chat.reminder';
    /** Synchron: MailMessageHandlings — Mail im gemeinsamen Postfach zugewiesen (Feature 209, MVP-2043); ohne Mailinhalt, nie an die Vertretung. */
    case MailClientAssigned = 'mailclient.assigned';
    /** Synchron: SubjectDataExporter — private Einträge der Person stehen in einer Datenschutzauskunft (Feature 209); ohne Inhalt, nie an die Vertretung. */
    case PrivacyPrivateRecordsDisclosed = 'privacy.privateRecordsDisclosed';
    /** Scanner: Wettervorhersage reißt eine Org-Schwelle für einen disponierten Einsatz (Feature 062, MVP-716) */
    case WeatherWarning = 'weather.warning';

    public function label(): string {
        return (string) __('enums.notification.event.' . $this->value);
    }

    /**
     * Default-Kanäle, solange keine Org-Regel existiert.
     *
     * @return list<string>
     */
    public function defaultChannels(): array {
        return match ($this) {
            // Migrierte Push-Ereignisse (B7): Mail bewusst kein Default — der
            // alte MAIL_NOTIFICATIONS_ENABLED-Schalter stand default aus;
            // Orgs schalten den Mail-Kanal je Regel zu.
            self::DiaryCommentCreated,
            self::DiaryProblem,
            self::DiaryAttachmentAdded,
            self::EmergencyAssigned,
            // Abend-Erinnerung: aufs Handy, nicht ins Mailpostfach vom nächsten Morgen.
            self::AttendanceOpenReminder,
            self::TimesheetSigned => [NotificationChannel::InApp->value, NotificationChannel::Push->value],
            // Phase 206: Fragen und Übergabe — kurze Rückfrage, kein Mailpostfach.
            self::WorkQuestionAsked,
            self::WorkQuestionAnswered => [NotificationChannel::InApp->value, NotificationChannel::Push->value],
            // Phase 206: KI im Mailweg — Rot geht sofort hinaus.
            self::CommunicationMailToneRed => [NotificationChannel::InApp->value, NotificationChannel::Push->value],
            self::DiaryCompleted => [NotificationChannel::InApp->value],
            // Chat hat eigene Ungelesen-Zähler — kein In-App-Duplikat.
            self::ChatMessage,
            self::ChatReminder => [NotificationChannel::Push->value],
            default => [NotificationChannel::InApp->value, NotificationChannel::Mail->value],
        };
    }

    /**
     * Geht die Benachrichtigung per Default an die betroffene Person?
     * Bei Workflow-Anträgen (requested/submitted) ist die betroffene Person
     * der Antragsteller selbst — Empfänger sind hier die Entscheider (Rolle).
     */
    public function defaultNotifyAffected(): bool {
        // Betriebs-/Sicherheitsereignisse haben keine „betroffene Person" im
        // Sinne der Org-Regeln (Security-Versand läuft direkt, s. Cases).
        if (str_starts_with($this->value, 'operations.') || str_starts_with($this->value, 'security.')) {
            return false;
        }
        // Freigabeanfrage eines Geräts (Feature 205): Empfänger sind die
        // Freigebenden, nicht die anfragende Person.
        if ($this === self::AuthDeviceApprovalRequested) {
            return false;
        }
        // Neuer Wunsch (Feature 206): Empfänger sind die Bearbeitenden, nicht die verfassende Person.
        if ($this === self::WishSubmitted) {
            return false;
        }
        // Phase 206: KI im Mailweg — eine eingegangene Mail betrifft keine Einzelperson.
        if ($this === self::CommunicationMailToneRed) {
            return false;
        }
        // Phase 206: Änderungsmeldungen — Empfänger sind die Prüfenden, nicht der Kunde.
        if ($this === self::CustomerPortalChangeSubmitted) {
            return false;
        }

        return ! in_array($this, [self::TimeCorrectionRequested, self::OvertimeRequested, self::VacationRequested, self::MonthClosureSubmitted, self::IsmsCertificateExpiring, self::IsmsIncidentCritical, self::SafetyCriticalEvent, self::ProcedureDeviationEscalated, self::ProcedureSecondPersonRequested, self::ClaimPattern, self::ReportWarning, self::SafetyAssessmentReviewDue, self::ShiftExchangeRequested, self::CustomerQueryRaised, self::CustomerIntakeSubmitted, self::RentalRequested, self::AppointmentRequested, self::ShipmentDeliveryProblem, self::SlaQuotaWarning,
            // Domain-/Finanz-/Fristereignisse betreffen keine Einzelperson (Vollaudit 2026-07, W3.2).
            self::DomainExpiring, self::DomainTransferChanged, self::DomainSyncFailed, self::DomainHighRiskAction, self::DomainRenewalCostHigh, self::DomainBalanceRisk,
            self::FinanceTransferFailed, self::FinanceBankImportFailed, self::FinanceReconciliationReview, self::RetentionReleaseDue,
            self::GuaranteeExpiring, self::GuaranteeReturnDue, self::SupplierCredentialExpiring,
            self::InvestmentDecisionDue, self::InvestmentProposed, self::InventoryLotExpiring], true);
    }

    /**
     * Default-Empfängerrollen (zusätzlich bzw. statt der betroffenen Person).
     *
     * @return list<string>
     */
    public function defaultRecipientRoles(): array {
        // Betriebsereignisse gehen per Default an die Admin-Rolle der Org
        // (MVP-058 führt sie zusätzlich als Aufgabe im Admin-Aufgabencenter).
        if (str_starts_with($this->value, 'operations.')) {
            return [UserRole::Admin->value];
        }

        return match ($this) {
            // Gerätefreigabe (Feature 205, MVP-1655): Org-Admins geben frei.
            self::AuthDeviceApprovalRequested => [UserRole::Admin->value],
            // Wünsche an die App (Feature 206, MVP-1658): wer `wishes.manage` laut Seeder trägt.
            self::WishSubmitted => [UserRole::Admin->value, UserRole::Geschaeftsfuehrung->value],
            // Phase 206: KI im Mailweg (MVP-2065) — an die Rollen, die den Eingang öffnen dürfen (canManageBilling).
            self::CommunicationMailToneRed => [UserRole::Admin->value, UserRole::Buchhaltung->value],
            // Phase 206: Änderungsmeldungen (MVP-2071) — die Rollen mit `portal.changes.decide` laut Seeder.
            self::CustomerPortalChangeSubmitted => [UserRole::Admin->value, UserRole::Buchhaltung->value],
            self::TimeCorrectionRequested,
            self::OvertimeRequested,
            self::VacationRequested,
            self::MonthClosureSubmitted => [UserRole::Teamleitung->value],
            // Zertifikatsablauf betrifft keine einzelne Person — Default an
            // die Leitungs-/Admin-Rollen der Organisation.
            self::IsmsCertificateExpiring => [UserRole::Teamleitung->value, UserRole::Admin->value],
            // Überfällige Korrekturmaßnahme: primär der Verantwortliche
            // (notify_affected), die Teamleitung als Fallback/Mitwisser.
            self::IsmsCorrectiveActionOverdue => [UserRole::Teamleitung->value],
            // Fälliges Risiko-Review: primär der Risikoeigentümer
            // (notify_affected), die Teamleitung als Fallback/Mitwisser.
            self::IsmsRiskReviewDue => [UserRole::Teamleitung->value],
            // Überfällige Schwachstelle: primär der Verantwortliche
            // (notify_affected), die Teamleitung als Fallback/Mitwisser.
            self::IsmsVulnerabilityOverdue => [UserRole::Teamleitung->value],
            // Überfällige Lieferanten-Review: primär der Verantwortliche
            // (notify_affected), die Teamleitung als Fallback/Mitwisser.
            self::IsmsSupplierReviewOverdue => [UserRole::Teamleitung->value],
            // Kritischer Vorfall: betrifft keine einzelne Person — Default an
            // die Leitungs-/Admin-Rollen der Organisation.
            self::IsmsIncidentCritical => [UserRole::Teamleitung->value, UserRole::Admin->value],
            // SLA-Risiko/-Verletzung: primär der Ticket-Verantwortliche
            // (notify_affected), die Teamleitung als Fallback/Eskalationskette.
            self::SlaAtRisk,
            self::SlaBreached => [UserRole::Teamleitung->value],
            // Kontingent-Warnung (Rang 44): betrifft keine Einzelperson —
            // Default an die Teamleitung (Vertrags-/Auftragssteuerung).
            self::SlaQuotaWarning => [UserRole::Teamleitung->value],
            // Überfällige Asset-Rückgabe: primär die ausleihende Person
            // (notify_affected), Fallback/Eskalationskette die Teamleitung.
            self::AssetReturnOverdue => [UserRole::Teamleitung->value],
            // Vergabefristen entscheiden über Teilnahme oder Ausschluss - sie
            // gehen an die Verantwortlichen der Akte, ersatzweise an die
            // Teamleitung.
            self::TenderSubmissionDueSoon,
            self::TenderSubmissionOverdue,
            self::TenderBindingExpiring => [UserRole::Teamleitung->value],
            // Wartungs-/Prüffälligkeit (MVP-336): primär der Asset-
            // Verantwortliche (notify_affected), Teamleitung als Fallback;
            // Überfälligkeit eskaliert zusätzlich (MVP-331).
            self::MaintenanceDueSoon,
            self::MaintenanceOverdue => [UserRole::Teamleitung->value],
            // Kritisches Sicherheitsereignis: betrifft keine einzelne Person —
            // synchron an die Leitungs-/Admin-Rollen der Organisation.
            self::SafetyCriticalEvent => [UserRole::Teamleitung->value, UserRole::Admin->value],
            self::ProcedureDeviationEscalated => [UserRole::Admin->value],
            // Gegenzeichnen dürfen Leitung und Mitarbeitende; vorgegeben ist die Leitung, die Org-Regel erweitert.
            self::ProcedureSecondPersonRequested => [UserRole::Teamleitung->value],
            self::ClaimPattern, self::ReportWarning => [UserRole::Teamleitung->value, UserRole::Admin->value],
            // Arbeitsschutz-Fristen (Feature 132): GBU-Wiedervorlage betrifft keine
            // Einzelperson; Unterweisung/Vorsorge primär die Person (notify_affected),
            // die Teamleitung führt das Register und ist Fallback.
            self::SafetyAssessmentReviewDue,
            self::SafetyInstructionDue,
            self::SafetyCheckupDue,
            // Feature 145: Eskalation der Schulungspflicht an die Teamleitung.
            self::TrainingDue => [UserRole::Teamleitung->value],
            // Lernplattform (Feature 149, MVP-780): überfällig und Lernzeit-
            // Freigabe an die Teamleitung, Abgaben an die bewertende Rolle.
            self::LearningOverdue,
            self::LearningFailedFinal,
            self::LearningTimeApprovalRequested => [UserRole::Teamleitung->value],
            self::LearningSubmissionReceived => [UserRole::Personalverwaltung->value],
            // Ablaufende Qualifikation/Unterweisung: primär die betroffene
            // Person (notify_affected), Default-Fallback die Teamleitung.
            self::QualificationExpiring => [UserRole::Teamleitung->value],
            // Schichttausch-Antrag (Feature 007): Teamleitung (Freigabe);
            // der Ziel-Kollege wird separat im Service adressiert.
            self::ShiftExchangeRequested => [UserRole::Teamleitung->value],
            // Kunden-Rückfrage (Feature 012): betrifft keinen einzelnen
            // Mitarbeiter — Default an die Leitung zur Bearbeitung.
            self::CustomerQueryRaised => [UserRole::Teamleitung->value],
            self::CustomerIntakeSubmitted => [UserRole::Teamleitung->value],
            // Ohne erreichbare Person (ausgeschieden) an die Leitung.
            self::ProtocolCustomerSigned, self::ProtocolCustomerRejected => [UserRole::Teamleitung->value],
            // Aktivität geht an die zuständige Person (affected); ohne Zuständigkeit an die Leitung.
            self::CustomerIntakeActivity => [UserRole::Teamleitung->value],
            // Zustellproblem (Feature 059): betrifft keine Einzelperson —
            // Default an die Leitung, die die Sendung/Auslieferung verantwortet.
            self::ShipmentDeliveryProblem => [UserRole::Teamleitung->value],
            // Überfällige Verleih-Rückgabe (Feature 073): an die Leitung —
            // der Akten-Verantwortliche wird im Service separat adressiert.
            self::RentalReturnOverdue => [UserRole::Teamleitung->value],
            // Portal-Verleihanfrage (MVP-714): Entscheidung ist Leitungsaufgabe.
            self::RentalRequested => [UserRole::Teamleitung->value],
            // Portal-Termine (Feature 087): die Disposition entscheidet; beim Storno
            // zusätzlich die eingeplante Person (affected).
            self::AppointmentRequested,
            self::AppointmentCanceled => [UserRole::Teamleitung->value],
            // Nachreichung: primär der Verantwortliche des Falls, ohne ihn die Leitung.
            self::ClaimCustomerNote => [UserRole::Teamleitung->value],
            // Geofence-Abweichung (MVP-975): Akten-Verantwortlicher plus Leitung.
            self::RentalGeofenceDeviation => [UserRole::Teamleitung->value],
            // Leasingfristen (Feature 074): Vertrags-/Fristensteuerung ist
            // Leitungsaufgabe; der Verantwortliche der Akte via Service.
            self::AssetFinanceDeadline => [UserRole::Teamleitung->value],
            // Allgemeine Vertragsfristen (Welle D, CLM): Vertragssteuerung ist
            // Leitungsaufgabe; der Verantwortliche der Obligation via Service.
            self::ContractDeadlineDue => [UserRole::Teamleitung->value],
            // Kundenvereinbarungen (Feature 157): Prüfung und Gegenzeichnung
            // sind Leitungsaufgabe; der Verantwortliche des Vertrags via Service.
            self::ContractSignatureReceived => [UserRole::Teamleitung->value],
            self::ContractIndexationProposed => [UserRole::Teamleitung->value],
            // Wiederkehrende Rechnungsentwürfe (MVP-415): kaufmännische Prüfung.
            self::InvoiceRecurringDraft => [UserRole::Buchhaltung->value],
            // Belegerwartung/Buchungsvorlage (MVP-675): dieselbe Zielgruppe.
            self::AccountingRecurringOverdue, self::AccountingFilingDue => [UserRole::Buchhaltung->value],
            // Führerscheinkontrolle (MVP-417): Fahrer selbst (notify_affected)
            // plus Teamleitung (Fuhrparkverantwortung).
            self::DriverLicenseCheckDue => [UserRole::Teamleitung->value],
            // Lenk-/Ruhezeit-Befund (Feature 144): Fahrer selbst (notify_affected)
            // plus Disposition/Teamleitung (Fuhrpark- und Tourenverantwortung).
            self::DrivingTimeViolation => [UserRole::Teamleitung->value],
            // Prüffälligkeit (Feature 075): betrifft keine Einzelperson —
            // an die Teamleitung (Prüfmittelverantwortung).
            self::AssetInspectionDue => [UserRole::Teamleitung->value],
            // Fällige Wirksamkeitsprüfung (Feature 065, MVP-156): primär der
            // Problem-Owner (notify_affected), Teamleitung als Fallback.
            self::ProblemEffectivenessDue => [UserRole::Teamleitung->value],
            // Domainverwaltung (H12): Betrieb/Registrar-Themen sind Admin-Sache.
            self::DomainExpiring,
            self::DomainTransferChanged,
            self::DomainSyncFailed,
            self::DomainHighRiskAction,
            self::DomainRenewalCostHigh,
            self::DomainBalanceRisk => [UserRole::Admin->value],
            // Freigabe des Sicherheitseinbehalts (MVP-602): kaufmännische Sache.
            self::RetentionReleaseDue,
            // Bürgschaften (MVP-603): Sicherheiten sind kaufmännische Steuerung.
            self::GuaranteeExpiring,
            self::GuaranteeReturnDue => [UserRole::Buchhaltung->value],
            // Gewährleistung (MVP-604): primär der Verantwortliche der Frist
            // (notify_affected), die Teamleitung als Fallback — eine
            // ablaufende Frist darf nicht an einem Urlaub scheitern.
            self::WarrantyExpiring,
            self::WarrantySubcontractorEndsFirst => [UserRole::Teamleitung->value],
            // Pflichtnachweise (MVP-606): Einkauf/Leitung — der Nachweis muss
            // beim Lieferanten angefordert werden, das ist keine Buchhaltung.
            self::SupplierCredentialExpiring => [UserRole::Teamleitung->value],
            // Finanzschnittstelle (M16): kaufmännische Klärung.
            self::FinanceTransferFailed,
            self::FinanceBankImportFailed,
            self::FinanceReconciliationReview => [UserRole::Buchhaltung->value],
            // Investitionsfristen (M31): Entscheidung ist Leitungs-/Kaufmannssache;
            // die Entscheidung selbst geht an den Antragsteller (notify_affected).
            self::InvestmentDecisionDue => [UserRole::Teamleitung->value, UserRole::Buchhaltung->value],
            self::InvestmentProposed => [UserRole::Geschaeftsfuehrung->value, UserRole::Admin->value],
            // MHD-Überwachung (M19): Lagerverantwortung ist Leitungsaufgabe.
            self::InventoryLotExpiring => [UserRole::Teamleitung->value],
            // Angebots-Nachfassen (MVP-601): primär der zugewiesene Zuständige
            // (notify_affected), die Teamleitung als Fallback — ein Angebot,
            // dessen Zuständiger im Urlaub ist, darf nicht auslaufen.
            self::QuoteFollowUpDue,
            self::QuoteExpiringWithoutReaction => [UserRole::Teamleitung->value],
            // Wetterwarnung: zugewiesene Person + Disposition (Teamleitung).
            self::WeatherWarning => [UserRole::Teamleitung->value],
            // Problem-Eintrag (B7): wie der Legacy-Push an Admin + Callcenter;
            // der Eintrags-Besitzer läuft zusätzlich über notify_affected.
            self::DiaryProblem => [UserRole::Admin->value, UserRole::Callcenter->value],
            default => [],
        };
    }

    /** Material-Symbols-Icon für In-App-/Push-Darstellung. */
    public function icon(): string {
        return match ($this) {
            self::LearningEnrolled,
            self::LearningDueSoon,
            self::LearningOverdue,
            self::LearningSubmissionReceived,
            self::LearningGraded,
            self::LearningCertificateIssued,
            self::LearningCertificateRevoked,
            self::LearningFailedFinal,
            self::LearningWaitlistPromoted,
            self::LearningBookingDecided,
            self::LearningTimeApprovalRequested,
            self::LearningQuestionAsked => 'school',
            self::ClubEventReminder,
            self::ClubEventRescheduled,
            self::ClubEventCancelled,
            self::ClubWaitlistPromoted => 'groups',
            self::ClubHorseUnavailable => 'bedroom_baby',
            self::OpenIssueAssigned,
            self::OpenIssueDueSoon,
            self::OpenIssueOverdue => 'assignment_late',
            self::CommunicationFollowupDueSoon,
            self::CommunicationFollowupOverdue => 'forward_to_inbox',
            self::CommunicationMailReceived => 'mark_email_unread',
            // Phase 206: KI im Mailweg
            self::CommunicationMailToneRed => 'sentiment_dissatisfied',
            // Phase 206: Änderungsmeldungen
            self::CustomerPortalChangeSubmitted => 'manage_accounts',
            self::DocumentExpiringSoon,
            self::DocumentExpired => 'folder_open',
            self::TimeCorrectionRequested,
            self::TimeCorrectionDecided => 'edit_calendar',
            self::OvertimeRequested,
            self::OvertimeDecided => 'more_time',
            self::VacationRequested,
            self::VacationDecided => 'beach_access',
            self::AttendanceUnclearCase => 'live_help',
            self::AttendanceOpenReminder => 'alarm',
            self::MonthClosureSubmitted => 'event_available',
            self::IsmsCertificateExpiring => 'workspace_premium',
            self::IsmsCorrectiveActionOverdue => 'fact_check',
            self::IsmsRiskReviewDue => 'crisis_alert',
            self::IsmsVulnerabilityOverdue => 'bug_report',
            self::IsmsSupplierReviewOverdue => 'handshake',
            self::IsmsIncidentCritical => 'report',
            self::SlaAtRisk => 'timer',
            self::SlaBreached => 'timer_off',
            self::SlaOlaBreached => 'groups',
            self::SlaQuotaWarning => 'data_usage',
            self::AssetReturnOverdue => 'assignment_return',
            self::TenderSubmissionDueSoon => 'schedule',
            self::TenderSubmissionOverdue => 'event_busy',
            self::TenderBindingExpiring => 'gavel',
            self::MaintenanceDueSoon,
            self::MaintenanceOverdue => 'handyman',
            self::SafetyCriticalEvent => 'e911_emergency',
            self::SafetyAssessmentReviewDue => 'checklist',
            self::SafetyInstructionDue => 'school',
            self::SafetyCheckupDue => 'medical_services',
            self::TrainingDue => 'school',
            self::CrisisAlert => 'emergency_home',
            self::ClaimEscalation => 'assignment_late',
            self::ProcedureDeviationEscalated => 'report',
            self::ProcedureSecondPersonRequested => 'how_to_reg',
            self::ClaimPattern => 'troubleshoot',
            self::ClaimCustomerNote => 'mark_chat_unread',
            self::ReportWarning => 'crisis_alert',
            self::RentalReturnOverdue => 'forklift',
            self::RentalRequested => 'forklift',
            self::RentalGeofenceDeviation => 'wrong_location',
            self::AppointmentRequested => 'event_available',
            self::AppointmentCanceled => 'event_busy',
            self::HrFileAckRequested, self::HrFileSubmissionReceived, self::HrFileSubmissionDecided => 'badge',
            self::AssetFinanceDeadline => 'request_quote',
            self::ContractDeadlineDue => 'contract',
            self::CustomerDeadlineDueSoon,
            self::CustomerDeadlineOverdue => 'event_upcoming',
            self::LeadIntakeRefreshDue => 'assignment_ind',
            // Phase 206: Website-Anfragen
            self::LeadIntakeWebInquiryReceived => 'contact_mail',
            self::LeadIntakeFormCompleted => 'assignment_turned_in',
            self::KnowledgePageReviewDue => 'fact_check',
            // Phase 206: Wissen (Feature 191)
            self::KnowledgePageReadingDue => 'menu_book',
            self::ContractSignatureReceived => 'draw',
            self::ContractIndexationProposed => 'trending_up',
            self::InvoiceRecurringDraft => 'receipt_long',
            self::AccountingRecurringOverdue => 'event_repeat',
            self::AccountingFilingDue => 'event_available',
            self::DriverLicenseCheckDue => 'badge',
            self::DrivingTimeViolation => 'local_shipping',
            self::RecruitingApplicationReceived => 'work',
            self::AssetInspectionDue => 'rule_settings',
            self::QualificationExpiring => 'workspace_premium',
            self::ShiftExchangeRequested,
            self::ShiftExchangeDecided => 'swap_horiz',
            self::CustomerQueryRaised => 'contact_support',
            self::CustomerIntakeSubmitted => 'move_to_inbox',
            self::ProtocolCustomerSigned => 'draw',
            self::ProtocolCustomerRejected => 'thumb_down',
            self::CustomerIntakeActivity => 'mark_chat_unread',
            // Karten-Freigabe (Feature 054): Payload bewusst nur Titel + Link —
            // die IdeaMapPolicy greift beim Klick.
            self::IdeaMapShared => 'emoji_objects',
            self::MailClientAssigned => 'forward_to_inbox',
            self::PrivacyPrivateRecordsDisclosed => 'privacy_tip',
            self::ShipmentDeliveryProblem => 'local_shipping',
            self::CtiIncomingCall => 'ring_volume',
            self::TicketAssigned => 'confirmation_number',
            self::TicketCustomerReplied => 'mark_email_unread',
            self::TicketWaitingExpired => 'alarm',
            self::ProblemEffectivenessDue => 'troubleshoot',
            self::OperationsBackupOverdue,
            self::OperationsBackupFailed => 'backup',
            self::OperationsRestoreTestOverdue => 'settings_backup_restore',
            self::OperationsUpdateAvailable => 'system_update_alt',
            self::OperationsUpdateSecurity => 'security_update_warning',
            self::OperationsLicenseExpiring => 'key',
            self::OperationsCredentialExpiring => 'password',
            self::OperationsConnectionFailing => 'link_off',
            self::OperationsComponentEol => 'inventory_2',
            self::OperationsPluginDisabled => 'extension_off',
            self::OperationsSchedulerOverdue => 'schedule',
            self::OperationsQueueDegraded => 'pending_actions',
            self::OperationsMaintenanceScheduled => 'engineering',
            self::OperationsProblemReportReceived => 'flag',
            self::OperationsCloudIntakeReauth => 'cloud_off',
            self::OperationsCloudIntakeQuarantined => 'block',
            self::OperationsSmsBudgetWarning => 'sms',
            self::MonthClosureDecided => 'event_available',
            self::DomainExpiring => 'timer',
            self::DomainTransferChanged => 'swap_horiz',
            self::DomainSyncFailed => 'sync_problem',
            self::DomainHighRiskAction => 'gpp_maybe',
            self::DomainRenewalCostHigh => 'payments',
            self::DomainBalanceRisk => 'account_balance_wallet',
            self::FinanceTransferFailed => 'money_off',
            self::FinanceBankImportFailed => 'account_balance',
            self::FinanceReconciliationReview => 'rule',
            self::InvestmentDecisionDue => 'pending_actions',
            self::InvestmentProposed => 'lightbulb',
            self::InvestmentDecided => 'task_alt',
            self::InvestmentApprovalRequested => 'pending_actions',
            self::InventoryLotExpiring => 'hourglass_bottom',
            self::RetentionReleaseDue => 'savings',
            self::GuaranteeExpiring => 'gpp_maybe',
            self::GuaranteeReturnDue => 'assignment_return',
            self::WarrantyExpiring => 'shield_with_heart',
            self::WarrantySubcontractorEndsFirst => 'crisis_alert',
            self::SupplierCredentialExpiring => 'verified_user',
            self::QuoteFollowUpDue => 'phone_forwarded',
            self::QuoteExpiringWithoutReaction => 'running_with_errors',
            self::WeatherWarning => 'thunderstorm',
            self::SecurityIntegrity => 'verified_user',
            self::SecurityThreat => 'gpp_bad',
            self::SecurityNewDevice => 'devices',
            self::SecurityLockout => 'lock_person',
            self::SecurityOrganizationLockdown => 'emergency_home',
            self::SecurityPasskeyRecovery => 'key_off',
            self::AuthDeviceApprovalRequested => 'devices',
            self::DelegationCreated => 'supervisor_account',
            self::WishSubmitted => 'lightbulb',
            self::WishAnswered => 'reply',
            self::DiaryCommentCreated => 'comment',
            self::DiaryProblem => 'report',
            self::DiaryCompleted => 'task_alt',
            self::DiaryAttachmentAdded => 'attach_file',
            // Phase 206: Unterlagen/Parken
            self::DiaryParkDue => 'local_parking',
            // Phase 206: Fragen und Übergabe
            self::WorkQuestionAsked => 'contact_support',
            self::WorkQuestionAnswered => 'mark_chat_read',
            // Phase 206: Feature 218
            self::DiaryCustomerApproved => 'task_alt',
            self::EmergencyAssigned => 'e911_emergency',
            self::TimesheetSigned => 'draw',
            self::ChatMessage => 'chat',
            self::ChatReminder => 'alarm',
        };
    }

    /**
     * Darf dieses Ereignis über den SMS-Kanal gehen (Feature 147, MVP-730)?
     *
     * SMS ist der einzige Kanal ohne Datenverbindung und damit der
     * Alarmierungsweg der Krisen-/Notfalllage (Feature 070) — er kostet aber
     * Geld je Nachricht und trägt die Rufnummer zu einem Gateway. Deshalb ist
     * die Liste bewusst KURZ und hier hart verankert: eine Organisation kann
     * den Kanal in ihrer Regel nur an diesen Ereignissen überhaupt wählen,
     * nicht an den restlichen Fristen-/Workflow-Meldungen.
     */
    public function supportsSms(): bool {
        return in_array($this, [
            // Krisenstab-Alarmierung (Feature 070, D7) — der Anlass des Kanals.
            self::CrisisAlert,
            // Notfalleinsatz an eine konkrete Person (Feature 007/070).
            self::EmergencyAssigned,
            // Unfall/kritisches Sicherheitsereignis (Feature 013).
            self::SafetyCriticalEvent,
            // Kritischer Sicherheitsvorfall im ISMS (Feature 044).
            self::IsmsIncidentCritical,
            // Aktive Bedrohung/Angriff auf die Installation (Feature 095/096).
            self::SecurityThreat,
            // Wetterwarnung für einen disponierten Einsatz (Feature 062) —
            // optional: draußen ohne Datenverbindung ist SMS oft der einzige Weg.
            self::WeatherWarning,
        ], true);
    }

    /**
     * Nur für „überfällig"-Ereignisse ist die Eskalations-Stufe sinnvoll
     * (Original unerledigt nach X Stunden → zusätzlich an Rolle).
     */
    public function supportsEscalation(): bool {
        return in_array($this, [
            self::OpenIssueOverdue,
            self::CommunicationFollowupOverdue,
            self::DocumentExpired,
            self::IsmsCorrectiveActionOverdue,
            self::IsmsVulnerabilityOverdue,
            self::IsmsSupplierReviewOverdue,
            self::SlaBreached,
            self::SlaOlaBreached,
            self::AssetReturnOverdue,
            self::MaintenanceOverdue,
            // Überfällige Wirksamkeitsprüfung (Feature 065, MVP-156).
            self::ProblemEffectivenessDue,
            self::RentalReturnOverdue,
            self::AssetFinanceDeadline,
            self::ContractDeadlineDue,
            // Überfällige Kundenfristen (Feature 197) eskalieren nach der Regel der Organisation.
            self::CustomerDeadlineOverdue,
            self::AssetInspectionDue,
            // Backup-Alarm eskaliert 26 h→72 h (Feature 017, MVP-056).
            self::OperationsBackupOverdue,
            // Überfällige Einschreibung (Feature 149, MVP-780).
            self::LearningOverdue,
        ], true);
    }

    /**
     * Geht dieses Ereignis an die betroffene Person während einer Vertretung
     * zusätzlich an die Vertretung (Feature 202, MVP-1647)? Nur zugewiesene
     * Arbeit — Aufträge, offene Punkte, Tickets, Fristen, Kundenvorgänge. Nie
     * Persönliches (Urlaub, Zeiten, Personalakte, Lernen, Sicherheit, Chat)
     * und nichts, was ein Recht statt einer Zuweisung zustellt. Die Liste ist
     * bewusst eine Positivliste: ein neues Ereignis bleibt persönlich, bis es
     * hier steht.
     */
    public function forwardsToDeputy(): bool {
        return in_array($this, [
            self::OpenIssueAssigned,
            self::OpenIssueDueSoon,
            self::OpenIssueOverdue,
            self::CommunicationFollowupDueSoon,
            self::CommunicationFollowupOverdue,
            self::TicketAssigned,
            self::TicketCustomerReplied,
            self::TicketWaitingExpired,
            self::SlaAtRisk,
            self::SlaBreached,
            self::SlaOlaBreached,
            self::CustomerQueryRaised,
            self::CustomerIntakeSubmitted,
            self::CustomerIntakeActivity,
            self::ProtocolCustomerSigned,
            self::ProtocolCustomerRejected,
            self::DiaryCommentCreated,
            self::DiaryProblem,
            self::DiaryCompleted,
            self::DiaryAttachmentAdded,
            self::ContractDeadlineDue,
            // Kundenfristen der zuständigen Person (Feature 197, Anschluss MVP-1648).
            self::CustomerDeadlineDueSoon,
            self::CustomerDeadlineOverdue,
            // Aktualisierung der Aufnahmeakte (Feature 200).
            self::LeadIntakeRefreshDue,
            // Phase 206: Website-Anfragen — abgeschlossener Aufnahmebogen der zuständigen Person.
            self::LeadIntakeFormCompleted,
            self::QuoteFollowUpDue,
            self::QuoteExpiringWithoutReaction,
            // Phase 206: Unterlagen/Parken — Wiedervorlage eines zugewiesenen Auftrags.
            self::DiaryParkDue,
            // Phase 206: Fragen und Übergabe — Rückfragen landen bei der Vertretung (Feature 202).
            self::WorkQuestionAsked,
            // Phase 206: Feature 218 — Kundenfreigabe eines vorgelegten Dokuments.
            self::DiaryCustomerApproved,
        ], true);
    }
}
