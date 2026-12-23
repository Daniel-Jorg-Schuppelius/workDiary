<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapResponseReader.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Protocol;

use App\Services\MailClient\Imap\Exceptions\ImapFailure;

/**
 * Liest Antwortzeilen samt Literalen vom Datenstrom. Zeilen und Literale
 * haben Obergrenzen, damit ein fremder Server den Speicher nicht füllt;
 * Zeitüberschreitung und Verbindungsende werden als {@see ImapFailure} gemeldet.
 */
final class ImapResponseReader {
    private const int CHUNK = 65536;
    private const int MAX_LINE_BYTES = 16 * 1024 * 1024;
    private const int DEFAULT_LITERAL_BYTES = 64 * 1024 * 1024;

    private int $maxLiteralBytes = self::DEFAULT_LITERAL_BYTES;

    /** @param resource $stream */
    public function __construct(private readonly mixed $stream) {}

    /** Grenze für jedes einzelne Literal der folgenden Antworten; null = Standard. */
    public function limitLiterals(?int $bytes): void {
        $this->maxLiteralBytes = $bytes ?? self::DEFAULT_LITERAL_BYTES;
    }

    public function read(): ImapResponseLine {
        $buffer = '';
        $literals = [];
        while (true) {
            $line = $this->physicalLine();
            if (preg_match('/\{(\d+)\+?\}\r?\n$/', $line, $match) === 1) {
                $buffer .= rtrim($line, "\r\n");
                $length = (int) $match[1];
                if ($length > $this->maxLiteralBytes) {
                    throw new ImapFailure(ImapFailure::TOO_LARGE);
                }
                $literals[strlen($buffer)] = $length;
                $buffer .= $this->exactly($length);

                continue;
            }
            $buffer .= rtrim($line, "\r\n");

            return (new ImapTokenizer($buffer, $literals))->line();
        }
    }

    private function physicalLine(): string {
        $line = '';
        do {
            $chunk = fgets($this->stream, self::CHUNK + 1);
            if ($chunk === false) {
                throw $this->interrupted();
            }
            $line .= $chunk;
            if (strlen($line) > self::MAX_LINE_BYTES) {
                throw new ImapFailure(ImapFailure::PROTOCOL);
            }
        } while (! str_ends_with($line, "\n"));

        return $line;
    }

    private function exactly(int $length): string {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = stream_get_contents($this->stream, min(self::CHUNK * 16, $length - strlen($data)));
            if ($chunk === false || $chunk === '') {
                throw $this->interrupted();
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function interrupted(): ImapFailure {
        $meta = stream_get_meta_data($this->stream);

        return new ImapFailure($meta['timed_out'] ? ImapFailure::TIMEOUT : ImapFailure::CLOSED);
    }
}
