<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailListScope.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Organize;

use App\Models\MailClient\{MailAccount, MailCategory, MailFolder};

/**
 * Was die Postfachliste zeigt (MVP-2038, MVP-2088): ein Ordner, alle Ordner
 * eines Postfachs oder alle lesbaren Postfächer, dazu die Filter. Gespeicherte
 * Filter und Suchordner sind genau diese Werte als Adressparameter
 * ({@see \App\Models\Platform\UserFilterPreset}, Bereich `mailclient.index`).
 */
final readonly class MailListScope {
    /** Adresswert für „alle Ordner“ bzw. „alle Postfächer“. */
    public const string ALL = 'all';

    public function __construct(
        public ?MailAccount $account,
        public ?MailFolder $folder,
        public bool $allAccounts = false,
        public bool $allFolders = false,
        public ?string $term = null,
        public bool $unread = false,
        public bool $flagged = false,
        public ?MailCategory $category = null,
    ) {}

    /** Mehrere Ordner: jede Nachricht nur einmal je Postfach. */
    public function spansFolders(): bool {
        return $this->allAccounts || $this->allFolders;
    }

    public function hasFilters(): bool {
        return $this->term !== null || $this->unread || $this->flagged || $this->category !== null;
    }

    /**
     * Adressparameter der Ansicht ohne Filter (Ordnerwechsel, Zurücksetzen).
     *
     * @return array<string, string>
     */
    public function location(): array {
        if ($this->allAccounts) {
            return ['account' => self::ALL];
        }

        return array_filter([
            'account' => $this->account?->sqid,
            'folder' => $this->allFolders ? self::ALL : $this->folder?->sqid,
        ], static fn (?string $value): bool => $value !== null && $value !== '');
    }
}
