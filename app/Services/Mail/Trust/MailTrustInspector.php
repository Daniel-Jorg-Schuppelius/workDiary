<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailTrustInspector.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Enums\Mail\{MailTrustLevel, MailTrustReason};
use App\Models\Mail\EmailConnection;
use App\Models\Platform\Organization;
use App\Services\Mail\Contracts\MailIntakeAnnotator;
use App\Services\Mail\Dto\MailTrustVerdict;
use App\Services\Mail\ParsedMessage;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Echtheits-Urteil einer eingehenden Mail (Feature 214, MVP-2059/2060). Der
 * Mail-Eingang bildet es einmal vor den Handlern; als Annotator schreibt es
 * sich in den `remote_snapshot` des Inbox-Falls. Nichts wird verschoben,
 * kein Dienst außerhalb gefragt. Das Protokoll nennt Domain und Gründe, nie
 * Betreff oder Text.
 */
final class MailTrustInspector implements MailIntakeAnnotator {
    public const string IBANS_KEY = 'trust_ibans';

    public function __construct(
        private readonly MailAuthenticationCheck $authentication,
        private readonly MailIdentityCheck $identity,
        private readonly MailLinkCheck $links,
        private readonly MailAttachmentCheck $attachments,
        private readonly MailIbanExtractor $ibans,
        private readonly SenderBankFingerprints $fingerprints,
    ) {}

    /** @return array<string, mixed> */
    public function annotate(Organization $organization, EmailConnection $connection, ParsedMessage $message): array {
        if ($message->trust === null) {
            $message = $this->inspected($organization, $connection, $message);
        }
        $snapshot = $message->trust?->toSnapshot() ?? [];
        if ($message->trustIbans !== []) {
            $snapshot[self::IBANS_KEY] = $message->trustIbans;
        }

        return $snapshot;
    }

    /** Nachricht mit Urteil; scheitert die Prüfung, ist das Urteil gelb (nie grün). */
    public function inspected(Organization $organization, EmailConnection $connection, ParsedMessage $message): ParsedMessage {
        try {
            [$verdict, $ibans, $domain] = $this->inspect($organization, $connection, $message);
        } catch (Throwable $e) {
            report($e);
            [$verdict, $ibans, $domain] = [new MailTrustVerdict(MailTrustLevel::Yellow, [MailTrustReason::CheckFailed->value], $this->blockedAfterFailure($message)), [], null];
        }
        if ($verdict->level !== MailTrustLevel::Green) {
            Log::log($verdict->level === MailTrustLevel::Red ? 'warning' : 'info', 'Mail-Echtheit: ' . $verdict->level->value, [
                'organization_id' => $organization->id,
                'sender_domain' => $domain,
                'reasons' => $verdict->reasons,
                'blocked_attachments' => count($verdict->blockedAttachments),
            ]);
        }

        return $message->withTrust($verdict, $ibans);
    }

    /**
     * Die Anhangssperre hängt an keiner Datenbank; scheitert auch sie, bleiben
     * alle Anhänge gesperrt, bis jemand sie freigibt.
     *
     * @return list<string>
     */
    private function blockedAfterFailure(ParsedMessage $message): array {
        try {
            return $this->attachments->check($message)['blocked'];
        } catch (Throwable) {
            return array_map('strval', array_keys($message->attachments));
        }
    }

    /** @return array{0: MailTrustVerdict, 1: list<array{fingerprint: string, last4: string, state: string}>, 2: ?string} */
    private function inspect(Organization $organization, EmailConnection $connection, ParsedMessage $message): array {
        $sender = SenderContext::resolve($organization, $message->fromEmail);
        $authentication = $this->authentication->check($connection, $message, $sender);
        $attachments = $this->attachments->check($message);

        $reasons = [...$authentication['reasons'], ...$this->identity->check($message, $sender), ...$attachments['reasons']];
        if ($this->links->mismatches($message->htmlBody)) {
            $reasons[] = MailTrustReason::LinkMismatch;
        }

        $ibans = $this->ibans->fromBody($message);
        if ($sender->attachmentsSpeakForSender()) {
            array_push($ibans, ...$this->ibans->fromAttachments($message));
        }
        $bank = $this->fingerprints->assess($organization, $sender, $ibans, $authentication['confirmed']);
        array_push($reasons, ...$bank['reasons']);

        $keys = array_values(array_unique(array_map(static fn (MailTrustReason $reason): string => $reason->value, $reasons)));

        return [new MailTrustVerdict(MailTrustReason::levelOf($keys), $keys, $attachments['blocked']), $bank['ibans'], $sender->domain];
    }
}
