<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : InvitationAttendee.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Invitations\Dto;

use CommonToolkit\Entities\ICalendar\Property;

/** Teilnehmende einer Einladung (ATTENDEE) mit Rolle, Antwort und Art. */
final readonly class InvitationAttendee {
    public const string ROLE_REQUIRED = 'REQ-PARTICIPANT';

    public const string ROLE_OPTIONAL = 'OPT-PARTICIPANT';

    public const string ROLE_CHAIR = 'CHAIR';

    public const string ROLE_NONE = 'NON-PARTICIPANT';

    public function __construct(
        public string $address,
        public ?string $name,
        public string $role,
        public string $partstat,
        public string $kind,
    ) {}

    public static function fromProperty(Property $property): ?self {
        $value = trim($property->getValue());
        $address = mb_strtolower(trim(stripos($value, 'mailto:') === 0 ? substr($value, 7) : $value));
        if ($address === '' || ! str_contains($address, '@')) {
            return null;
        }
        $name = trim((string) $property->getParameter('CN'), " \"");

        return new self(
            $address,
            $name !== '' ? $name : null,
            strtoupper(trim((string) ($property->getParameter('ROLE') ?? self::ROLE_REQUIRED))),
            strtoupper(trim((string) ($property->getParameter('PARTSTAT') ?? 'NEEDS-ACTION'))),
            strtoupper(trim((string) ($property->getParameter('CUTYPE') ?? 'INDIVIDUAL'))),
        );
    }

    /** Räume und Ressourcen sind Teilnehmende ohne Person dahinter. */
    public function isRoom(): bool {
        return in_array($this->kind, ['ROOM', 'RESOURCE'], true);
    }

    public function isOptional(): bool {
        return in_array($this->role, [self::ROLE_OPTIONAL, self::ROLE_NONE], true);
    }

    public function label(): string {
        return $this->name ?? $this->address;
    }
}
