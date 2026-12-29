<?php
/*
 * Created on   : Tue Dec 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : SendHelpCalendarItem.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Plugins\SendHelp\Services;

use App\Plugins\Support\Calendar\{RemoteCalendarEvent, RemoteCalendarItem};
use CommonToolkit\Enums\HashAlgorithm;
use CommonToolkit\Helper\Data\{CryptoHelper, JsonHelper};

/**
 * Ein Termin aus workDiary, wie SendHelp ihn bekommt: der Termin selbst, dazu
 * der Betreuer und der Kunde in der Zählung von SendHelp und die Adresse, die
 * von dort hierher zurückführt.
 *
 * Ohne Betreuer gilt das Element als abgesagt: In SendHelp stehen nur Termine
 * von Leuten, die dort auch arbeiten. Eine frühere Kopie verschwindet damit.
 */
final class SendHelpCalendarItem implements RemoteCalendarItem {
    /** Länger darf eine Kennung in SendHelp nicht sein. */
    private const int ID_LENGTH = 100;

    private const int TITLE_LENGTH = 200;

    /** Länger als einen Tag kennt SendHelp keinen Termin. */
    private const int MAX_MINUTES = 1440;

    public function __construct(
        public readonly RemoteCalendarEvent $event,
        public readonly ?int $supporterId,
        public readonly ?int $customerId,
        public readonly ?string $url,
    ) {}

    public function uid(): string {
        return $this->event->uid();
    }

    public function referenceableType(): string {
        return $this->event->referenceableType();
    }

    public function referenceableId(): int {
        return $this->event->referenceableId();
    }

    public function cancelled(): bool {
        return $this->event->cancelled() || $this->supporterId === null;
    }

    public function fingerprint(): string {
        return CryptoHelper::hash(JsonHelper::encode([$this->event->fingerprint(), $this->supporterId, $this->customerId, $this->url]));
    }

    /** Kennung des Termins in SendHelp: die stabile UID, solange sie dort hineinpasst. */
    public function remoteId(): string {
        $uid = $this->uid();

        return strlen($uid) <= self::ID_LENGTH ? $uid : CryptoHelper::hash($uid, HashAlgorithm::SHA1);
    }

    /**
     * @return array{betreuerId: ?int, kundeId: ?int, beginn: string, minuten: int, titel: string, adresse: ?string}
     */
    public function payload(): array {
        $minutes = (int) round(($this->event->end->getTimestamp() - $this->event->start->getTimestamp()) / 60);

        return [
            'betreuerId' => $this->supporterId,
            'kundeId' => $this->customerId,
            'beginn' => gmdate('Y-m-d\TH:i:s\Z', $this->event->start->getTimestamp()),
            'minuten' => max(1, min(self::MAX_MINUTES, $minutes)),
            'titel' => mb_substr($this->event->title, 0, self::TITLE_LENGTH),
            'adresse' => $this->url,
        ];
    }
}
