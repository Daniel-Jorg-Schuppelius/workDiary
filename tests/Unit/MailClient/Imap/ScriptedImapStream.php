<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ScriptedImapStream.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\MailClient\Imap;

/**
 * Stream-Wrapper als IMAP-Gegenstelle ohne Netz: Jeder vollständige Befehl
 * (samt synchronisierender Literale, die mit `+` angefordert werden) wird
 * mitgeschrieben und mit der nächsten vorgegebenen Antwort beantwortet
 * (`{tag}` wird ersetzt). Ohne weitere Antwort endet der Datenstrom.
 */
final class ScriptedImapStream {
    public const string PROTOCOL = 'wdimaptest';

    /** Antwort mit diesem Präfix lehnt ein Literal ab, statt es mit `+` anzufordern. */
    public const string REJECT = 'REJECT:';

    /** @var list<string> */
    public static array $commands = [];

    /** @var resource|null */
    public $context;

    private static string $toClient = '';

    private static string $fromClient = '';

    private static string $current = '';

    private static int $literal = 0;

    /** @var list<string> */
    private static array $replies = [];

    /**
     * @param list<string> $replies je Befehl eine Antwort (mehrere Zeilen mit CRLF)
     * @return resource
     */
    public static function open(array $replies, string $greeting = ''): mixed {
        if (! in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }
        self::$toClient = $greeting;
        self::$fromClient = '';
        self::$current = '';
        self::$literal = 0;
        self::$replies = $replies;
        self::$commands = [];

        $stream = fopen(self::PROTOCOL . '://server', 'r+');
        assert(is_resource($stream));

        return $stream;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
        return true;
    }

    public function stream_read(int $count): string {
        $chunk = substr(self::$toClient, 0, $count);
        self::$toClient = substr(self::$toClient, strlen($chunk));

        return $chunk;
    }

    public function stream_write(string $data): int {
        self::$fromClient .= $data;
        self::process();

        return strlen($data);
    }

    // PHP liest einen Nutzer-Stream nach gemeldetem Ende nie wieder: Ende erst, wenn nichts mehr aussteht.
    public function stream_eof(): bool {
        return self::$toClient === '' && self::$replies === [];
    }

    public function stream_flush(): bool {
        return true;
    }

    public function stream_close(): void {}

    /** @return array<string, int> */
    public function stream_stat(): array {
        return [];
    }

    public function stream_set_option(int $option, int $arg1, ?int $arg2): bool {
        return false;
    }

    private static function process(): void {
        while (true) {
            if (self::$literal > 0) {
                if (strlen(self::$fromClient) < self::$literal) {
                    return;
                }
                self::$current .= substr(self::$fromClient, 0, self::$literal);
                self::$fromClient = substr(self::$fromClient, self::$literal);
                self::$literal = 0;

                continue;
            }
            $end = strpos(self::$fromClient, "\r\n");
            if ($end === false) {
                return;
            }
            $line = substr(self::$fromClient, 0, $end);
            self::$fromClient = substr(self::$fromClient, $end + 2);
            self::$current .= $line;
            if (preg_match('/\{(\d+)\}$/', $line, $match) === 1) {
                self::$literal = (int) $match[1];
                self::$current .= "\r\n";
                if (str_starts_with(self::$replies[0] ?? '', self::REJECT)) {
                    // Ablehnung statt Fortsetzung: der Befehl endet hier.
                    self::$replies[0] = substr(self::$replies[0], strlen(self::REJECT));
                    self::$literal = 0;
                    self::finish();

                    continue;
                }
                self::$toClient .= "+ go\r\n";

                continue;
            }
            self::finish();
        }
    }

    private static function finish(): void {
        $command = self::$current;
        self::$current = '';
        self::$commands[] = $command;
        $reply = array_shift(self::$replies);
        if ($reply !== null) {
            self::$toClient .= str_replace('{tag}', (string) strtok($command, ' '), $reply);
        }
    }
}
