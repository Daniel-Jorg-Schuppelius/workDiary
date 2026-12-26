<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : MailToneKeywords.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

declare(strict_types=1);

namespace App\Services\Mail\Tone;

use App\Enums\Mail\MailToneLevel;

/**
 * Stichwort-Rückfall der Ton-Ampel (Feature 216, MVP-2065), wenn keine KI
 * antwortet. Die Sprache der Mail ist unbekannt, deshalb gelten die Listen
 * aller fünf Sprachen. Ein `*` am Ende erlaubt Endungen („kündig*“ trifft
 * „kündige“, „Kündigung“). Mehrdeutige Wörter anderer Sprachen stehen nur als
 * Wendung („sin embargo“ heißt „jedoch“, frz. „court“ heißt „kurz“). Ohne
 * Treffer gibt es keine Ampel, nie „grün“: fehlende Stichwörter belegen keine Routine.
 */
final class MailToneKeywords {
    /** @var array<string, list<string>> Rot: Kündigung, Recht, Behörde, Ärger */
    private const array RED = [
        'cancellation' => [
            'kündig*', 'widerrufe', 'widerrufen', 'widerruf', 'vertrag beenden', 'vertrag auflösen',
            'terminate*', 'termination', 'cancel my contract', 'cancel our contract', 'cancel the contract',
            'rescindir', 'rescisión', 'darme de baja', 'darnos de baja', 'cancelar el contrato',
            'résilier', 'résilie', 'résiliation',
            'disdetta', 'recedere', 'recesso',
        ],
        'legal' => [
            'anwalt*', 'anwält*', 'rechtsanwalt*', 'rechtsanwält*', 'klage', 'klagen', 'gericht', 'gerichtlich*', 'rechtliche schritte', 'mahnbescheid', 'inkasso*',
            'lawyer*', 'attorney*', 'legal action', 'lawsuit', 'court order', 'take you to court', 'small claims',
            'abogado*', 'demanda judicial', 'tribunal*', 'acciones legales', 'acción legal',
            'avocat*', 'procès', 'poursuites', 'mise en demeure',
            'avvocat*', 'causa legale', 'tribunale', 'azioni legali', 'diffida',
        ],
        'authority' => [
            'vollstreckung*', 'pfändung*', 'zwangsgeld*', 'säumniszuschl*', 'bußgeldbescheid*', 'steuerfahndung',
            'enforcement order', 'penalty notice', 'tax authority deadline',
            'providencia de apremio', 'requerimiento de hacienda', 'embargo de cuentas', 'embargo de bienes',
            'huissier*', 'saisie sur salaire', 'saisie-attribution', 'majoration de retard',
            'pignorament*', 'cartella esattoriale', 'ingiunzione',
        ],
        'complaint' => [
            'beschwerde*', 'unverschämt*', 'inakzeptabel', 'frechheit', 'schadensersatz*', 'schadenersatz*',
            'complaint*', 'unacceptable', 'outrageous', 'compensation for damages',
            'queja*', 'reclamación', 'inaceptable', 'indignante',
            'plainte*', 'réclamation*', 'inacceptable', 'scandaleux', 'dommages et intérêts',
            'reclamo', 'reclami', 'lamentela*', 'inaccettabile', 'vergognoso', 'risarcimento',
        ],
    ];

    /** @var array<string, list<string>> Gelb: Nachfrage, Ungeduld, Erinnerung */
    private const array YELLOW = [
        'urgency' => [
            'dringend*', 'eilig*', 'asap', 'urgent*', 'as soon as possible', 'urgente*', 'lo antes posible', 'dès que possible', 'au plus vite', 'al più presto',
        ],
        'waiting' => [
            'immer noch', 'noch immer', 'keine antwort', 'keine rückmeldung', 'warte seit', 'warten seit', 'wann endlich', 'erinnerung', 'nachfrage',
            'still waiting', 'no response', 'no reply', 'reminder', 'follow up', 'follow-up',
            'sigo esperando', 'seguimos esperando', 'sin respuesta', 'recordatorio',
            'toujours pas', 'sans réponse', 'relance', 'rappel',
            'ancora nessuna', 'nessuna risposta', 'sollecito', 'promemoria',
        ],
    ];

    /**
     * Stärkster Treffer im Text: Rot vor Gelb.
     *
     * @return array{level: MailToneLevel, category: string}|null
     */
    public function match(string $text): ?array {
        $text = mb_strtolower($text);
        foreach ([[MailToneLevel::Red, self::RED], [MailToneLevel::Yellow, self::YELLOW]] as [$level, $categories]) {
            foreach ($categories as $category => $keywords) {
                if (preg_match(self::pattern($keywords), $text) === 1) {
                    return ['level' => $level, 'category' => $category];
                }
            }
        }

        return null;
    }

    /** @param list<string> $keywords */
    private static function pattern(array $keywords): string {
        $alternatives = array_map(static function (string $keyword): string {
            $prefix = str_ends_with($keyword, '*');
            $quoted = str_replace(' ', '\s+', preg_quote(rtrim($keyword, '*'), '/'));

            return $quoted . ($prefix ? '\p{L}*' : '');
        }, $keywords);

        // Wortgrenzen über Buchstaben und Ziffern statt \b, damit Umlaute und Akzente zählen.
        return '/(?<![\p{L}\p{N}])(?:' . implode('|', $alternatives) . ')(?![\p{L}\p{N}])/u';
    }
}
