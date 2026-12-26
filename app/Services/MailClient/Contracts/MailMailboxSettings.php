<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailMailboxSettings.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Contracts;

use App\Enums\MailClient\MailMailboxSettingsState;
use App\Models\MailClient\MailAccount;
use App\Services\MailClient\AutoReply\{MailAutoReplySetting, MailServerRule};
use App\Services\MailClient\Exceptions\MailProviderException;

/**
 * Optionale Fähigkeit eines Mailanbieters (Feature 209, MVP-2089):
 * Einstellungen des Postfachs beim Anbieter — Abwesenheitsnotiz, Liste der
 * Serverregeln, Farben der Kategorien. Ein Anbieter meldet sich über
 * `ModuleRegistry::contribute()`; ohne Beitrag gilt für seine Postfächer
 * „nicht verfügbar“ (IMAP: kein ManageSieve im Bestand).
 *
 * Aufrufe ohne {@see MailMailboxSettingsState::Available} lehnt die
 * Implementierung mit {@see \App\Services\MailClient\Exceptions\MailCapabilityMissingException} ab.
 */
interface MailMailboxSettings {
    /** Schlüssel des Anbieters wie {@see MailProviderAdapter::key()}. */
    public function key(): string;

    public function state(MailAccount $account): MailMailboxSettingsState;

    /**
     * POST-Ziel, das die zusätzliche Zustimmung beim Anbieter anstößt; danach
     * geht es zur genannten Seite zurück (`autoreply` oder `categories`).
     * null, wenn es keinen Zustimmungsweg gibt.
     */
    public function consentAction(MailAccount $account, string $return): ?string;

    /** Setzt eine andere Automatik der Organisation (Urlaub) die Abwesenheit ebenfalls? */
    public function hasCompetingAutomation(MailAccount $account): bool;

    /** @throws MailProviderException */
    public function automaticReplies(MailAccount $account): MailAutoReplySetting;

    /** @throws MailProviderException */
    public function setAutomaticReplies(MailAccount $account, MailAutoReplySetting $setting): void;

    /**
     * Regeln, die beim Anbieter laufen — nur lesend.
     *
     * @return list<MailServerRule>
     *
     * @throws MailProviderException
     */
    public function serverRules(MailAccount $account): array;

    /**
     * Stammliste der Kategorien mit Farbe.
     *
     * @return array<string, string|null> Name → Hex-Farbe (null = ohne Farbe)
     *
     * @throws MailProviderException
     */
    public function masterCategories(MailAccount $account): array;
}
