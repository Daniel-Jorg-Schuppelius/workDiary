<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailAttachmentCheck.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Trust;

use App\Enums\Mail\MailTrustReason;
use App\Services\Mail\ParsedMessage;

/**
 * Gefährliche Anhänge (Feature 214, MVP-2059). Ausführbares und Getarntes
 * (unsichtbare Format- oder Steuerzeichen im Namen, Programmcode unter
 * harmloser Endung) ist rot und gesperrt; Archive, Makro-Dokumente, HTML und OneNote
 * sind gelb. Schlüssel eines Anhangs ist sein Index im Snapshot.
 */
final class MailAttachmentCheck {
    private const array EXECUTABLE = [
        'exe', 'com', 'scr', 'pif', 'bat', 'cmd', 'msi', 'msp', 'mst', 'ps1', 'psm1', 'psd1', 'ps1xml', 'psc1',
        'vb', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'wsc', 'hta', 'jar', 'lnk', 'cpl', 'reg', 'dll', 'scf',
        'inf', 'gadget', 'appx', 'appxbundle', 'msix', 'msixbundle', 'application', 'appref-ms', 'iso', 'img',
        'vhd', 'vhdx', 'url', 'sct', 'chm', 'xll', 'xbap', 'settingcontent-ms', 'library-ms', 'search-ms',
        'diagcab', 'msc', 'mde', 'mda', 'accde', 'ade', 'adp', 'ins', 'isp', 'sys', 'drv', 'ocx', 'apk',
        'sh', 'command', 'app', 'dmg', 'pkg', 'deb', 'rpm', 'run', 'py', 'pyw',
    ];

    private const array ARCHIVE = ['zip', 'zipx', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'tbz', 'xz', 'txz', 'cab', 'ace', 'arj', 'lzh', 'lha', 'z', 'zst', 'uue', 'xxe'];

    private const array MACRO = ['docm', 'dotm', 'xlsm', 'xltm', 'xlam', 'xlsb', 'xla', 'pptm', 'potm', 'ppam', 'ppsm', 'sldm'];

    private const array HTML = ['html', 'htm', 'xhtml', 'xht', 'shtml', 'mht', 'mhtml', 'svg', 'svgz'];

    private const array ONENOTE = ['one', 'onepkg', 'onetoc2'];

    /**
     * Formatzeichen (Bidi, Nullbreite, weiches Trennzeichen) und Steuerzeichen.
     * Die Ablage entfernt sie ({@see \App\Services\Attachments\FileAttacher::displayName()}):
     * aus `rechnung.js<U+200B>` würde dort `rechnung.js`.
     */
    private const string HIDDEN = '/[\p{Cf}\x{00}-\x{1F}\x{7F}-\x{9F}]/u';

    /** @return array{reasons: list<MailTrustReason>, blocked: list<string>} */
    public function check(ParsedMessage $message): array {
        $reasons = [];
        $blocked = [];
        foreach ($message->attachments as $index => $attachment) {
            $reason = $this->classify($attachment->filename, $attachment->content);
            if ($reason === null) {
                continue;
            }
            $reasons[$reason->value] = $reason;
            if (in_array($reason, [MailTrustReason::AttachmentExecutable, MailTrustReason::AttachmentDisguised], true)) {
                $blocked[] = (string) $index;
            }
        }

        return ['reasons' => array_values($reasons), 'blocked' => $blocked];
    }

    /** Name zur Anzeige: Format- und Steuerzeichen sichtbar ersetzt, damit `exe.pdf` nicht als PDF erscheint. */
    public static function visibleName(string $filename): string {
        $name = mb_check_encoding($filename, 'UTF-8') ? $filename : mb_convert_encoding($filename, 'UTF-8', 'UTF-8');

        return (string) preg_replace(self::HIDDEN, "\u{FFFD}", $name);
    }

    public function classify(string $filename, string $content): ?MailTrustReason {
        if (preg_match('//u', $filename) !== 1 || preg_match(self::HIDDEN, $filename) === 1) {
            return MailTrustReason::AttachmentDisguised;
        }
        $extension = self::extension($filename);
        // Den Datenstrom nach dem Doppelpunkt kennt nur Windows; abgelegt und heruntergeladen wird der ganze Name.
        if (in_array($extension, self::EXECUTABLE, true) || in_array(self::extension($filename, keepStream: true), self::EXECUTABLE, true)) {
            return MailTrustReason::AttachmentExecutable;
        }
        if (self::isProgram($content)) {
            return MailTrustReason::AttachmentDisguised;
        }

        return match (true) {
            in_array($extension, self::MACRO, true), self::hasVbaProject($content) => MailTrustReason::AttachmentMacro,
            in_array($extension, self::ARCHIVE, true) => MailTrustReason::AttachmentArchive,
            in_array($extension, self::HTML, true) => MailTrustReason::AttachmentHtml,
            in_array($extension, self::ONENOTE, true) => MailTrustReason::AttachmentOneNote,
            default => null,
        };
    }

    /**
     * Letzte Endung, wie Windows sie liest: Punkte und Leerzeichen am Ende
     * fallen weg (`rechnung.exe.` startet als .exe), ein Datenstrom nach dem
     * Doppelpunkt zählt nicht (außer mit `$keepStream`).
     */
    private static function extension(string $filename, bool $keepStream = false): string {
        $name = basename(str_replace('\\', '/', $filename));
        $name = $keepStream ? $name : (string) preg_replace('/:.*$/s', '', $name);
        $name = rtrim($name, " .\t\0");
        $dot = strrpos($name, '.');

        return $dot === false ? '' : mb_strtolower(trim(substr($name, $dot + 1)));
    }

    /** Windows-Programm (MZ mit PE-Kopf), ELF oder Mach-O, gleich welche Endung. */
    private static function isProgram(string $content): bool {
        $head = substr($content, 0, 4);
        if (str_starts_with($head, 'MZ') && strlen($content) >= 0x40) {
            $offset = (int) (unpack('V', substr($content, 0x3C, 4))[1] ?? 0);
            if ($offset > 0 && substr($content, $offset, 4) === "PE\0\0") {
                return true;
            }
        }

        return $head === "\x7FELF"
            || in_array($head, ["\xFE\xED\xFA\xCE", "\xFE\xED\xFA\xCF", "\xCE\xFA\xED\xFE", "\xCF\xFA\xED\xFE", "\xCA\xFE\xBA\xBE"], true);
    }

    /** Altes Office-Format (OLE) mit VBA-Projekt, auch unter `.doc` oder `.xls`. */
    private static function hasVbaProject(string $content): bool {
        return str_starts_with($content, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")
            && str_contains($content, mb_convert_encoding('_VBA_PROJECT', 'UTF-16LE', 'UTF-8'));
    }
}
