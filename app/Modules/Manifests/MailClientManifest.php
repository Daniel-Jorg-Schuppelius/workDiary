<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailClientManifest.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Modules\Manifests;

use App\Enums\Modules\ModuleKind;
use App\Enums\User\PermissionGroup;
use App\Modules\Manifest;

/**
 * Modul „E-Mail“ (Feature 209, MVP-2034): persönliche und gemeinsame
 * Postfächer über austauschbare Anbieter. Kernadapter (IMAP/SMTP) trägt sich
 * hier unter `MailProviderAdapter` ein, Plugins über `ModuleRegistry::contribute()`.
 * Bei Änderungen `php artisan modules:check`.
 */
final class MailClientManifest extends Manifest {
    public function code(): string {
        return 'mailclient';
    }

    public function kind(): ModuleKind {
        return ModuleKind::Feature;
    }

    public function label(): string {
        return 'E-Mail';
    }

    public function licenseCode(): string {
        return 'module.mailclient';
    }

    public function description(): string {
        return 'Persönliche und gemeinsame Postfächer lesen, beantworten und in die Fachakte übernehmen; Zugriff nur über Mitgliedschaften.';
    }

    /** @return list<string> */
    public function folders(): array {
        return [
            'MailClient',
        ];
    }

    /** @return list<string> */
    public function tables(): array {
        return [
            'mail_account_events',
            'mail_account_members',
            'mail_accounts',
            'mail_attachments',
            'mail_categories',
            'mail_dispatches',
            'mail_draft_attachments',
            'mail_drafts',
            'mail_folders',
            'mail_followup_links',
            'mail_invitation_links',
            'mail_message_bodies',
            'mail_message_categories',
            'mail_message_handlings',
            'mail_message_invitations',
            'mail_messages',
            'mail_migration_items',
            'mail_migration_runs',
            'mail_rule_applications',
            'mail_rules',
            'mail_template_attachments',
        ];
    }

    /** @return list<string> */
    public function routePatterns(): array {
        return [
            'mailclient.*',
        ];
    }

    /** @return list<PermissionGroup> */
    public function permissionGroups(): array {
        return [
            PermissionGroup::MailClient,
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function extensions(): array {
        return [
            \App\Services\MailClient\Contracts\MailProviderAdapter::class => [
                \App\Services\MailClient\Imap\ImapMailProviderAdapter::class,
            ],
            \App\Services\WorkQueue\Contracts\WorkItemSource::class => [
                \App\Services\MailClient\WorkQueue\MailHandlingWorkItemSource::class,
            ],
            // Treffergruppe „E-Mails“ nur aus Postfächern mit Mitgliedschaft (MVP-2088).
            \App\Services\Search\Contracts\SearchDomain::class => [
                \App\Services\MailClient\Search\MailMessageSearchDomain::class,
            ],
            \App\Services\Integration\Contracts\StalledOutbox::class => [\App\Services\MailClient\Send\MailDispatchStalledOutbox::class],
            // Mail-Import beim Anbieter (MVP-2091): IMAP APPEND; Graph ohne belegten Weg.
            \App\Services\MailClient\Contracts\MailMessageImporter::class => [
                \App\Services\MailClient\Migration\Imap\ImapMailMessageImporter::class,
            ],
            // Austritt (MVP-2045): eigene Postfächer trennen und bereinigen, gemeinsame übergeben oder pausieren;
            // offene Umstiegsläufe samt Rohdateien löschen (MVP-2091).
            \App\Services\Org\Contracts\OffboardingStep::class => [
                \App\Services\MailClient\Lifecycle\MailClientOffboardingStep::class,
                \App\Services\MailClient\Migration\MailMigrationOffboardingStep::class,
            ],
            \App\Services\Org\Contracts\OffboardingHandover::class => [
                \App\Services\MailClient\Lifecycle\MailClientOffboardingHandover::class,
            ],
        ];
    }

    /** @return array{sections: list<string>, items: list<string>, groups: list<string>} */
    public function navigation(): array {
        return [
            'sections' => [],
            'items' => [
                'mailclient.index',
            ],
            'groups' => [],
        ];
    }

    /** @return array<class-string, list<class-string>> */
    public function listeners(): array {
        return [
            // Regeln werten nach jedem Abgleich die neuen Mails im Posteingang aus (MVP-2089).
            \App\Events\MailClient\MailAccountSynced::class => [
                \App\Listeners\MailClient\ApplyMailRulesAfterSync::class,
            ],
        ];
    }
}
