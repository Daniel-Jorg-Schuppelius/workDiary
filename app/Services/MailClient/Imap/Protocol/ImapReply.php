<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapReply.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Protocol;

use App\Services\MailClient\Imap\Exceptions\ImapFailure;

/** Abschluss eines Befehls: Status der getaggten Zeile und alle Zeilen ohne Tag davor. */
final readonly class ImapReply {
    /** @param list<ImapResponseLine> $untagged */
    public function __construct(
        public ImapResponseLine $tagged,
        public array $untagged,
    ) {}

    public function ok(): bool {
        return $this->tagged->status === 'OK';
    }

    /** @throws ImapFailure bei NO oder BAD */
    public function assertOk(): self {
        if (! $this->ok()) {
            throw new ImapFailure(ImapFailure::COMMAND, $this->tagged->status, $this->tagged->code);
        }

        return $this;
    }

    /**
     * Datenzeilen eines Typs (`* SEARCH …`, `* LIST …`, `* 12 FETCH (…)`);
     * je Zeile die Tokens hinter dem Typ, bei nummerierten Zeilen samt Nummer vorn.
     *
     * @return list<list<mixed>>
     */
    public function data(string $kind): array {
        $rows = [];
        foreach ($this->untagged as $line) {
            $data = $line->data;
            if (isset($data[0]) && is_string($data[0]) && strcasecmp($data[0], $kind) === 0) {
                $rows[] = array_slice($data, 1);
            } elseif (isset($data[1]) && is_string($data[1]) && strcasecmp($data[1], $kind) === 0) {
                $rows[] = [$data[0], ...array_slice($data, 2)];
            }
        }

        return $rows;
    }

    /**
     * Antwortcodes (`[UIDVALIDITY 7]`, `[COPYUID …]`) aus Status-Zeilen ohne Tag und der getaggten Zeile.
     *
     * @return array<string, list<mixed>> Code → Argumente (der letzte gewinnt)
     */
    public function codes(): array {
        $codes = [];
        foreach ([...$this->untagged, $this->tagged] as $line) {
            if ($line->code !== null) {
                $codes[$line->code] = $line->codeArgs;
            }
        }

        return $codes;
    }
}
