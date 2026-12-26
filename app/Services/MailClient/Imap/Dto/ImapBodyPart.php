<?php
/*
 * Created on   : Thu Dec 17 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : ImapBodyPart.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\MailClient\Imap\Dto;

/**
 * Ein Teil aus BODYSTRUCTURE (RFC 3501 7.4.2) mit seiner Abschnittsnummer
 * für `BODY.PEEK[…]`. Welche Teile Text und welche Anhänge sind, entscheidet
 * {@see layout()} nach derselben Regel wie der `EmlMessageParser` des
 * common-toolkit, damit Liste, Lesen und Mail-Datei übereinstimmen.
 */
final readonly class ImapBodyPart {
    private const int MAX_DEPTH = 16;

    /**
     * @param array<string, string> $parameters Content-Type-Parameter, Namen klein
     * @param list<ImapBodyPart> $parts Kinder eines multipart-Teils
     * @param array<string, string> $dispositionParameters Parameter von Content-Disposition, Namen klein
     */
    public function __construct(
        public string $type,
        public string $subtype,
        public string $section,
        public array $parameters = [],
        public ?string $contentId = null,
        public ?string $encoding = null,
        public ?int $size = null,
        public ?string $disposition = null,
        public bool $hasFilename = false,
        public array $parts = [],
        public bool $isRoot = false,
        public array $dispositionParameters = [],
    ) {}

    /** @param list<mixed> $tokens Liste hinter BODYSTRUCTURE */
    public static function fromTokens(array $tokens, string $section = '', int $depth = 0): self {
        $isRoot = $depth === 0;
        if (isset($tokens[0]) && is_array($tokens[0])) {
            $children = [];
            $index = 0;
            while (isset($tokens[$index]) && is_array($tokens[$index])) {
                if ($depth < self::MAX_DEPTH) {
                    /** @var list<mixed> $child */
                    $child = $tokens[$index];
                    $children[] = self::fromTokens($child, ($section === '' ? '' : $section . '.') . ($index + 1), $depth + 1);
                }
                $index++;
            }
            [$disposition] = self::disposition($tokens[$index + 2] ?? null);

            return new self(
                'multipart',
                self::lower($tokens[$index] ?? 'mixed'),
                $section,
                self::parameters($tokens[$index + 1] ?? null),
                disposition: $disposition,
                parts: $children,
                isRoot: $isRoot,
            );
        }

        $type = self::lower($tokens[0] ?? 'text');
        $subtype = self::lower($tokens[1] ?? 'plain');
        $parameters = self::parameters($tokens[2] ?? null);
        $extension = match (true) {
            $type === 'text' => 8,
            $type === 'message' && in_array($subtype, ['rfc822', 'global'], true) => 10,
            default => 7,
        };
        [$disposition, $dispositionParameters] = self::disposition($tokens[$extension + 1] ?? null);
        $contentId = is_string($tokens[3] ?? null) ? trim($tokens[3], " \t<>") : '';
        $size = $tokens[6] ?? null;

        return new self(
            $type,
            $subtype,
            $isRoot ? '1' : $section,
            $parameters,
            $contentId !== '' ? $contentId : null,
            is_string($tokens[5] ?? null) ? strtolower($tokens[5]) : null,
            is_string($size) && ctype_digit($size) ? (int) $size : null,
            $disposition,
            self::named($parameters, 'name') || self::named($dispositionParameters, 'filename'),
            isRoot: $isRoot,
            dispositionParameters: $dispositionParameters,
        );
    }

    public function mimeType(): string {
        return $this->type . '/' . $this->subtype;
    }

    /** Inhaltsabschnitt; bei einer einteiligen Nachricht der Körper der Nachricht. */
    public function contentSection(): string {
        return $this->isRoot ? 'TEXT' : $this->section;
    }

    /** Größe nach dem Dekodieren, geschätzt (Base64 ⇒ drei Viertel). */
    public function decodedSize(): ?int {
        if ($this->size === null) {
            return null;
        }

        return $this->encoding === 'base64' ? intdiv($this->size * 3, 4) : $this->size;
    }

    public function find(string $section): ?self {
        if (! $this->isMultipart() && $this->section === $section) {
            return $this;
        }
        foreach ($this->parts as $part) {
            $found = $part->find($section);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Textteile, HTML-Teile und Anhänge. In multipart/alternative gilt je Art
     * die erste Variante; Text oder HTML mit Dateiname oder `attachment` ist ein Anhang.
     *
     * @return array{text: list<self>, html: list<self>, attachments: list<self>}
     */
    public function layout(): array {
        $text = [];
        $html = [];
        $attachments = [];
        $this->collect($text, $html, $attachments);

        return ['text' => $text, 'html' => $html, 'attachments' => $attachments];
    }

    /** Für die Liste: Anhänge ohne eingebettete Bilder (inline oder mit Content-ID). */
    public function hasAttachments(): bool {
        foreach ($this->layout()['attachments'] as $part) {
            if ($part->disposition !== 'inline' && $part->contentId === null) {
                return true;
            }
        }

        return false;
    }

    private function isMultipart(): bool {
        return $this->type === 'multipart';
    }

    /**
     * @param list<self> $text
     * @param list<self> $html
     * @param list<self> $attachments
     */
    private function collect(array &$text, array &$html, array &$attachments): void {
        if ($this->isMultipart()) {
            foreach ($this->parts as $part) {
                if ($this->subtype !== 'alternative') {
                    $part->collect($text, $html, $attachments);

                    continue;
                }
                $partText = [];
                $partHtml = [];
                $part->collect($partText, $partHtml, $attachments);
                $text = $text === [] ? $partText : $text;
                $html = $html === [] ? $partHtml : $html;
            }

            return;
        }
        if ($this->type === 'text' && in_array($this->subtype, ['plain', 'html'], true) && ! $this->hasFilename && $this->disposition !== 'attachment') {
            if ($this->subtype === 'html') {
                $html[] = $this;
            } else {
                $text[] = $this;
            }

            return;
        }
        $attachments[] = $this;
    }

    /** @return array<string, string> */
    private static function parameters(mixed $tokens): array {
        if (! is_array($tokens)) {
            return [];
        }
        $parameters = [];
        for ($i = 0; $i + 1 < count($tokens); $i += 2) {
            if (is_string($tokens[$i]) && is_string($tokens[$i + 1])) {
                $parameters[strtolower($tokens[$i])] = $tokens[$i + 1];
            }
        }

        return $parameters;
    }

    /** @return array{0: string|null, 1: array<string, string>} */
    private static function disposition(mixed $tokens): array {
        if (! is_array($tokens) || ! is_string($tokens[0] ?? null)) {
            return [null, []];
        }

        return [strtolower($tokens[0]), self::parameters($tokens[1] ?? null)];
    }

    /**
     * Parameter vorhanden, auch in RFC-2231-Form (`filename*`, `filename*0*`).
     *
     * @param array<string, string> $parameters
     */
    private static function named(array $parameters, string $name): bool {
        foreach ($parameters as $key => $value) {
            if (($key === $name || str_starts_with($key, $name . '*')) && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function lower(mixed $token): string {
        return is_string($token) && $token !== '' ? strtolower($token) : 'application';
    }
}
