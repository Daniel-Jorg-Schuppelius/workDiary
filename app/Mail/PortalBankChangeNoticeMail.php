<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : PortalBankChangeNoticeMail.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Content, Envelope};

/**
 * Hinweis an die bisherige Adresse des Kunden, nachdem eine Bankänderung aus
 * dem Portal übernommen wurde (Feature 218, MVP-2097): Wer das Portalkonto
 * übernommen hat, liest diese Adresse nicht mit. Nur Werte, kein Modell — die
 * IBAN erscheint mit den letzten vier Stellen.
 */
class PortalBankChangeNoticeMail extends Mailable {
    use Queueable;

    public function __construct(
        public string $organizationName,
        public string $ibanLast4,
        public string $adoptedOn,
        public string $contactPhone = '',
        public string $contactEmail = '',
    ) {}

    public function envelope(): Envelope {
        return new Envelope(subject: (string) __('portal_changes.bank_changed_mail.subject', ['org' => $this->organizationName]));
    }

    public function content(): Content {
        return new Content(markdown: 'mail.portal-bank-change-notice', with: [
            'org' => $this->organizationName,
            'last4' => $this->ibanLast4,
            'date' => $this->adoptedOn,
            'phone' => $this->contactPhone,
            'email' => $this->contactEmail,
        ]);
    }
}
