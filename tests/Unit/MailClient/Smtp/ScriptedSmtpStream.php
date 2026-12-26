<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ScriptedSmtpStream.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace Tests\Unit\MailClient\Smtp;

use Symfony\Component\Mailer\Transport\Smtp\Stream\AbstractStream;

/**
 * SMTP-Gegenstelle ohne Netz: Die Antworten liegen der Reihe nach vor, weil
 * der Transport nach jedem Befehl genau eine Antwort liest; alles Gesendete
 * wird mitgeschrieben. Nach der letzten Antwort endet der Datenstrom.
 * `setHost()`, `setPort()` und `disableTls()` ruft der EsmtpTransport im
 * Konstruktor, TLS gilt als bereits aktiv (implizites TLS).
 */
final class ScriptedSmtpStream extends AbstractStream {
    public string $written = '';

    public function __construct(private readonly string $replies) {}

    public function initialize(): void {
        $out = fopen('php://memory', 'r+');
        $in = fopen('php://temp', 'r+');
        assert(is_resource($out) && is_resource($in));
        fwrite($out, $this->replies);
        rewind($out);
        $this->out = $out;
        $this->in = $in;
        $this->stream = $in;
    }

    public function write(string $bytes, bool $debug = true): void {
        $this->written .= $bytes;
        parent::write($bytes, $debug);
    }

    public function setHost(string $host): static {
        return $this;
    }

    public function setPort(int $port): static {
        return $this;
    }

    public function disableTls(): static {
        return $this;
    }

    public function isTLS(): bool {
        return true;
    }

    public function startTLS(): bool {
        return true;
    }

    protected function getReadConnectionDescription(): string {
        return 'smtp.example.test';
    }
}
