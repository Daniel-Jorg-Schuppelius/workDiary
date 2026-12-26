<?php
/*
 * Created on   : Fri Oct 09 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : privacy.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

return [
    'dsr_extension' => [
        'closed' => 'Le délai ne peut être prolongé que pour une demande ouverte.',
        'first_deadline_passed' => 'Le premier délai est expiré. Une prolongation doit être notifiée à la personne dans ce délai et n\'est plus possible.',
        'not_later' => 'Le nouveau délai doit être postérieur au délai actuel.',
        'too_late' => 'Le délai peut être prolongé de deux mois supplémentaires au plus, soit jusqu\'au :date.',
    ],
    'retention_area' => [
        'privacy_incidents' => 'Violations de données (clôturées)',
        'incoming_invoices_rejected' => 'Factures entrantes refusées',
        'incoming_invoice_mail_text' => 'E-mails d’accompagnement des factures entrantes décidées',
        'incoming_dismissed_files' => 'Fichiers « pas une facture » mémorisés (sans occurrence)',
        'audit_logs' => 'Journal d’audit',
        'exports' => 'Exports de paie et de temps',
        'gobd_financial' => 'Données fiscalement pertinentes',
        'claims' => 'Réclamations (clôturées)',
        'location_trip_suggestions' => 'Suggestions de trajets issues du suivi de localisation (traitées)',
        'location_time_suggestions' => 'Suggestions de temps issues du suivi de localisation (traitées)',
        'appointment_requests' => 'Demandes de rendez-vous (décidées)',
        'marketplace_buyers' => 'Données acheteurs des commandes de places de marché',
        'leads' => 'Leads (non convertis)',
        'lead_intakes' => 'Dossiers d\'admission (après la durée de conservation)',
        'applications' => 'Candidatures (refusées/retirées)',
        'privacy_requests' => 'Demandes des personnes concernées (clôturées)',
        'cti_calls' => 'Métadonnées d’appels CTI',
        'idea_maps' => 'Cartes d’idées (corbeille)',
        'dictations' => 'Dictées vocales (transcriptions)',
        'problem_reports' => 'Signalements de problèmes (clôturés)',
        'driver_license_checks' => 'Contrôles du permis de conduire',
        'documents_invoice' => 'Factures (DMS)',
        'passenger_rides' => 'Dossiers de courses (données de lieu et de passagers)',
        'remote_pending_sessions' => 'Sessions de télémaintenance (reprises/écartées)',
        'employee_records' => 'Données du personnel (salariés sortis)',
        'portal_accounts' => 'Accès au portail (désactivés)',
        'personnel_files' => 'Dossiers du personnel (salariés sortis)',
        'customer_master' => 'Fichier clients (sans opérations)',
        'customer_intakes' => 'Demandes clients (refusées ou retirées)',
        // Phase 209: A (MVP-2101)
        'portal_change_requests' => 'Modifications signalées depuis le portail client (clôturées)',
        'time_records' => 'Données brutes du temps de travail (présences)',
        'location_points' => 'Données brutes de localisation (points GPS)',
        'documents_general' => 'Documents (sans lien avec le droit fiscal ou commercial)',
        'learning_records' => 'Plateforme d’apprentissage (inscriptions, temps d’apprentissage, tentatives)',
        'learning_certificates' => 'Certificats de la plateforme d’apprentissage (pseudonymisation)',
    ],

    'requirement' => [
        'avv_required' => 'Contrat de sous-traitance avec le sous-traitant',
        'avv_current' => 'Contrat de sous-traitance valide (non expiré)',
        'gvv_required' => 'Accord de responsabilité conjointe avec le responsable conjoint',
        'dpia_required' => 'AIPD lorsqu’une AIPD est requise',
        'tom_assigned' => 'TOM par activité de traitement',
        'tom_proof_current' => 'Preuves TOM valides (non expirées)',
    ],
    // Datenkategorien der Datenschutz-Übersicht (Schlüssel == config/privacy.php categories.*.code).
    'category' => [
        'employees' => ['label' => 'Collaborateurs', 'retention' => 'jusqu’à la fin du contrat', 'delete_path' => 'Administrateur de l’organisation → Membres'],
        'working_time' => ['label' => 'Temps de travail', 'retention' => '10 ans (GoBD)', 'delete_path' => 'verrouillé après la clôture, non supprimable'],
        'absences' => ['label' => 'Absences rémunérées', 'retention' => 'selon la convention collective/la loi', 'delete_path' => 'Administrateur de l’organisation après le délai'],
        'diary' => ['label' => 'Registre des commandes', 'retention' => '5 ans (configurable)', 'delete_path' => 'Administrateur de l’organisation'],
        'tours' => ['label' => 'Tournées / sites', 'retention' => '2 ans (proposition)', 'delete_path' => 'suppression automatique'],
        'expenses' => ['label' => 'Frais / frais de déplacement', 'retention' => '10 ans (GoBD)', 'delete_path' => 'verrouillé, archivé'],
        'customers' => ['label' => 'Fichier clients', 'retention' => 'jusqu’à la fin de la relation commerciale + délai', 'delete_path' => 'Administrateur de l’organisation'],
        'attachments' => ['label' => 'Pièces jointes', 'retention' => 'avec l’enregistrement parent', 'delete_path' => 'avec l’enregistrement parent'],
        'signatures' => ['label' => 'Signatures', 'retention' => 'comme la commande', 'delete_path' => 'avec la commande'],
        'qualifications' => ['label' => 'Qualifications', 'retention' => 'jusqu’à la fin du contrat', 'delete_path' => 'Administrateur de l’organisation'],
        'push' => ['label' => 'Abonnements push', 'retention' => 'à la désinscription', 'delete_path' => 'automatiquement à la déconnexion/au nettoyage'],
        'audit' => ['label' => 'Journal d’audit', 'retention' => '24 mois (proposition)', 'delete_path' => 'tâche de rotation du système'],
    ],
    'retention_years' => ':years ans',
    // Befunde der Lückenanalyse (ComplianceAnalysisService, gespeichert in der Sprache der Organisation).
    'gap' => [
        'avv_missing' => 'Sous-traitant « :name » sans accord de sous-traitance',
        'avv_expiring' => 'L’accord de sous-traitance « :name » expire ou a expiré',
        'gvv_missing' => 'Responsable conjoint « :name » sans accord de responsabilité conjointe',
        'dpia_missing' => '« :name » nécessite une AIPD mais n’a pas d’AIPD achevée',
        'tom_missing' => '« :name » sans mesures techniques et organisationnelles attribuées',
        'tom_proof_expiring' => 'Des preuves de mesures techniques et organisationnelles expirent ou ont expiré : :names',
    ],
    'legal_region' => [
        'label' => 'Espace juridique',
        'hint' => 'Détermine les durées de conservation des propositions de suppression et les indications de la documentation des procédures. Une modification s’applique aux futures propositions de suppression.',
    ],
    'tom' => [
        'implementation_status' => 'Statut de mise en œuvre',
        'protection_level' => 'Besoin de protection',
        'protection_level_none' => '— non défini —',
        'state_save' => 'Enregistrer l\'état',
        'state_saved' => 'Statut de mise en œuvre et besoin de protection enregistrés.',
    ],
    'retention' => [
        'years_label' => 'Durée de conservation pour :area en années',
        'years_unit' => 'ans',
        'years_default' => 'Vide = valeur par défaut de la juridiction (:years ans)',
        'years_own' => 'durée propre à l\'organisation',
        'years_saved' => 'Durée de conservation pour « :area » enregistrée.',
    ],
    'disclosure' => [
        'notification_title' => 'Entrées privées dans une réponse au droit d’accès',
        'notification' => 'Une réponse au titre de l’art. 15 RGPD contient des entrées privées vous appartenant (nombre : :count ; carnet d’adresses personnel, notes privées), car elles contiennent des données de la personne concernée. Pour des raisons de protection des données, vous ne saurez pas qui l’a demandée.',
    ],
];
