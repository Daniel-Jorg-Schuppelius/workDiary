<?php
/*
 * Created on   : Sun Nov 29 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : HasDispatchRound.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Models\Contracts;

/**
 * Subjekt einer Fristen-Erinnerung, dessen Termin sich verschieben lässt: jede
 * Terminfassung bekommt im Versandprotokoll eigene Stufen
 * ({@see \App\Models\Notification\NotificationDispatchLog::stageFor()}), die
 * Zeilen der früheren Fassung bleiben unverändert als Nachweis stehen.
 */
interface HasDispatchRound {
    /** 0 = erste Fassung (Stufen ohne Zusatz, wie der Bestand). */
    public function dispatchRound(): int;
}
