<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapTokenizer.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Protocol;

/**
 * Zerlegt eine IMAP-Antwort (RFC 3501 9) in Tokens: Atome, Quoted Strings,
 * Literale, Listen, NIL. Eigener Zerleger, weil der von webklex Abschnitte
 * mit Leerzeichen (`BODY[HEADER.FIELDS (DATE FROM)]`) und BODYSTRUCTURE
 * falsch trennt. Ein Atom schließt `[…]` samt Leerzeichen ein. Literale gelten
 * nur an den Stellen, an denen der Leser sie tatsächlich empfangen hat.
 */
final class ImapTokenizer {
    private const array STATUS = ['OK', 'NO', 'BAD', 'BYE', 'PREAUTH'];

    private int $pos = 0;

    private readonly int $length;

    /** @param array<int, int> $literals Beginn der Literaldaten im Puffer → Länge */
    public function __construct(private readonly string $buffer, private readonly array $literals = []) {
        $this->length = strlen($buffer);
    }

    public function line(): ImapResponseLine {
        $tag = $this->word();
        if ($tag === ImapResponseLine::CONTINUATION) {
            return new ImapResponseLine($tag);
        }
        $mark = $this->pos;
        $status = strtoupper($this->word());
        if (! in_array($status, self::STATUS, true)) {
            $this->pos = $mark;

            return new ImapResponseLine($tag, data: $this->tokens());
        }
        $this->skipSpaces();
        if ($this->pos >= $this->length || $this->buffer[$this->pos] !== '[') {
            return new ImapResponseLine($tag, $status);
        }
        $close = strpos($this->buffer, ']', $this->pos);
        $inner = substr($this->buffer, $this->pos + 1, ($close === false ? $this->length : $close) - $this->pos - 1);
        $tokens = (new self($inner))->tokens();
        $name = array_shift($tokens);

        return new ImapResponseLine($tag, $status, is_string($name) ? strtoupper($name) : null, $tokens);
    }

    /** @return list<mixed> */
    public function tokens(): array {
        $tokens = [];
        while ($this->skipSpaces()) {
            if ($this->buffer[$this->pos] === ')') {
                $this->pos++;

                continue;
            }
            $tokens[] = $this->token();
        }

        return $tokens;
    }

    private function token(): mixed {
        $char = $this->buffer[$this->pos];
        if ($char === '(') {
            $this->pos++;
            $list = [];
            while ($this->skipSpaces() && $this->buffer[$this->pos] !== ')') {
                $list[] = $this->token();
            }
            $this->pos++;

            return $list;
        }
        if ($char === '"') {
            return $this->quoted();
        }
        if ($char === '{' && preg_match('/\G\{(\d+)\+?\}/', $this->buffer, $match, 0, $this->pos) === 1) {
            $start = $this->pos + strlen($match[0]);
            if (isset($this->literals[$start])) {
                $this->pos = $start + $this->literals[$start];

                return substr($this->buffer, $start, $this->literals[$start]);
            }
        }

        return $this->atom();
    }

    private function atom(): ?string {
        $start = $this->pos;
        while ($this->pos < $this->length) {
            $char = $this->buffer[$this->pos];
            if ($char === '[') {
                $close = strpos($this->buffer, ']', $this->pos);
                $this->pos = $close === false ? $this->length : $close + 1;

                continue;
            }
            if ($char === ' ' || $char === '(' || $char === ')') {
                break;
            }
            $this->pos++;
        }
        $atom = substr($this->buffer, $start, $this->pos - $start);

        return strcasecmp($atom, 'NIL') === 0 ? null : $atom;
    }

    private function quoted(): string {
        $this->pos++;
        $value = '';
        while ($this->pos < $this->length) {
            $span = strcspn($this->buffer, '"\\', $this->pos);
            $value .= substr($this->buffer, $this->pos, $span);
            $this->pos += $span;
            if ($this->pos >= $this->length) {
                break;
            }
            if ($this->buffer[$this->pos] === '"') {
                $this->pos++;

                return $value;
            }
            $value .= $this->buffer[$this->pos + 1] ?? '';
            $this->pos += 2;
        }

        return $value;
    }

    private function word(): string {
        $this->skipSpaces();
        $span = strcspn($this->buffer, ' ', $this->pos);
        $word = substr($this->buffer, $this->pos, $span);
        $this->pos += $span;

        return $word;
    }

    /** Überspringt Leerzeichen; false am Ende des Puffers. */
    private function skipSpaces(): bool {
        while ($this->pos < $this->length && $this->buffer[$this->pos] === ' ') {
            $this->pos++;
        }

        return $this->pos < $this->length;
    }
}
