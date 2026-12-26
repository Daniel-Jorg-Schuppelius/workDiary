<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapResponseLine.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Protocol;

/**
 * Eine logische Antwortzeile (samt Literalen), zerlegt. Statuszeilen
 * (OK/NO/BAD/BYE/PREAUTH) tragen Status und Antwortcode, der freie Text
 * danach wird verworfen; Datenzeilen tragen ihre Tokens hinter dem Tag.
 * Ein Token ist ein String, null (NIL) oder eine Liste von Tokens.
 */
final readonly class ImapResponseLine {
    public const string UNTAGGED = '*';
    public const string CONTINUATION = '+';

    /**
     * @param list<mixed> $codeArgs Tokens im Antwortcode hinter dem Namen
     * @param list<mixed> $data Tokens einer Datenzeile
     */
    public function __construct(
        public string $tag,
        public ?string $status = null,
        public ?string $code = null,
        public array $codeArgs = [],
        public array $data = [],
    ) {}
}
