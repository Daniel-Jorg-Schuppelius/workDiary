#!/usr/bin/env bash
#
# Deploy-Skript für WorkDiary
# ---------------------------------------
# Richtet das Repo auf origin/main aus (robust auch nach History-Rewrites),
# sichert den Lizenz-Signierschlüssel, migriert und re-sealt die lizenz-
# relevanten Dateien. Re-Sealing ist hier ein FESTER Schritt – damit muss der
# Seal NICHT ins Git (siehe storage/app/private/license-seal.php = gitignored).
#
# Enthält KEINE Secrets: der Public Key wird aus der .env (config) gelesen,
# der Private Key liegt ausschließlich in der gitignored storage/license-keys.env.
#
# Aufruf auf dem Server:  ./deploy.sh
#
# PHP: gesucht wird das Binary passend zu require.php der composer.json
# (php8.5 vor php, siehe scripts/lib/php-bin.sh) — die CLI-Vorgabe des Servers
# darf also eine ältere Version sein. PHP_BIN=<pfad> gibt eines vor.
#
set -euo pipefail

cd "$(dirname "$0")"

# Release-Prozess (Vollscan 2026-08-23, J5 — WorkDiary-Architecture/betrieb/release-prozess.md §3/§4):
# Backup VOR der Migration, Wartungsmodus während des Umbaus, system:health als
# harter Exit-Check, Wartungsmodus erst danach beenden. Abschaltbar für
# Sonderfälle: DEPLOY_SKIP_BACKUP=1 (z. B. direkt nach einem frischen Backup),
# DEPLOY_SKIP_MAINTENANCE=1 (z. B. Erstinstallation ohne Nutzer),
# DEPLOY_BACKUP_DIR=<pfad> (anderes Ziel), DEPLOY_BACKUP_KEEP_DAYS=<n>
# (Aufbewahrung der Pre-Deploy-Stände; Default 7 Tage — kürzer als beim
# Cron-Backup, weil diese Sicherungen im Webspace liegen und je Deploy anfallen).
MAINTENANCE_ON=0
# Der ERR-Trap meldet IMMER, an welchem Schritt es klemmte: früher schwieg er,
# solange der Wartungsmodus noch nicht an war — ein Abbruch in den ersten
# Schritten (Backup, artisan down) sah damit aus, als hätte der Deploy einfach
# nur ein Backup gemacht und sich dann kommentarlos beendet.
# Das `exit` am Ende ist Pflicht: `set +e` im ERR-Trap schaltet errexit für das
# ganze Skript ab — ohne exit liefe der Deploy nach jedem Fehler weiter, bis
# hin zu `artisan up` über einem halb migrierten Stand.
finish_maintenance() {
    local rc=$? line="${1:-?}" cmd="${2:-?}"
    set +e  # nach dem Sichern von $?: sonst kann der Trap mitten in der Meldung abbrechen
    echo "✗ Deploy ABGEBROCHEN in Zeile $line (Exit-Code $rc): $cmd" >&2
    if [ "$MAINTENANCE_ON" = "1" ]; then
        echo "⚠ Die Anwendung bleibt im WARTUNGSMODUS (halb migrierter Stand darf nicht online)." >&2
        echo "  Nach Klärung manuell: $PHP_BIN artisan up" >&2
    fi
    exit "$rc"
}
trap 'finish_maintenance "$LINENO" "$BASH_COMMAND"' ERR

# shellcheck source=scripts/lib/php-bin.sh
source scripts/lib/php-bin.sh
PHP_BIN_WISH="${PHP_BIN:-}"
PHP_BIN="$(resolve_php_bin . "$PHP_BIN_WISH")"
echo "→ PHP-Binary: $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"

# Systemwerkzeuge der Toolkits: installscript/install-dependencies.sh liest
# config/executables.json (App-eigene Pakete) und die *executables.json unter
# vendor/ und installiert fehlende apt-Pakete, JARs und Installer — dafür ruft
# es sudo auf, auch als root. Fehlende Werkzeuge schalten im Betrieb nur ihre
# Funktion ab (OCR, Textextraktion, Validierung), deshalb bricht der Deploy
# ihretwegen nie ab. DEPLOY_SKIP_TOOLS=1 überspringt den Schritt (Container
# mit eigenem Image), DEPLOY_TOOLS_ALL=1 nimmt auch optionale Werkzeuge mit
# (LibreOffice, ffmpeg …).
TOOLS_INSTALLER="installscript/install-dependencies.sh"
TOOLS_ARGS=()
if [ "${DEPLOY_TOOLS_ALL:-0}" = "1" ]; then
    TOOLS_ARGS+=(--all)
fi
tools_can_install() {
    command -v sudo >/dev/null 2>&1 || return 1
    [ "$(id -u)" = "0" ] || sudo -n true 2>/dev/null
}
# Prüfung mit der Pfadauflösung der Toolkits (config-toolkit); Exit 1 = es fehlt etwas.
tools_report() {
    "$PHP_BIN" scripts/check-tools.php ${TOOLS_ARGS[@]+"${TOOLS_ARGS[@]}"}
}
tools_install() {
    if ! bash "$TOOLS_INSTALLER" ${TOOLS_ARGS[@]+"${TOOLS_ARGS[@]}"}; then
        echo "  ⚠ Installer fehlgeschlagen — Ausgabe oben; nachholen: sudo bash $PWD/$TOOLS_INSTALLER" >&2
        return 0
    fi
    # JARs mit relativem Ziel (KoSIT-Validator des erechnung-toolkit) legt der
    # Installer per sudo root-eigen unter vendor/ ab — das nächste composer
    # install könnte das Paket dann nicht mehr ersetzen.
    local vendor_owner
    vendor_owner="$(stat -c '%U:%G' vendor)"
    if [ "$vendor_owner" != "root:root" ]; then
        find vendor -user root -print0 | xargs -0 -r sudo chown -h "$vendor_owner" \
            || echo "  ⚠ root-eigene Dateien unter vendor/ — manuell: sudo chown -R $vendor_owner vendor" >&2
    fi
}

# Als root gestartet (sudo ./deploy.sh): die Anwendungsschritte laufen als
# Eigentümer von storage/ (wie scripts/artisan.sh) — root-eigene Dateien im
# Webspace brächen den nächsten Deploy (install-webspace.sh --chown). root
# übernimmt danach nur die Systemwerkzeuge (apt braucht ihn) und startet die
# Worker neu, weil laufende Prozesse die Werkzeuge beim Start aufgelöst haben.
if [ "$(id -u)" = "0" ] && [ -z "${DEPLOY_AS_OWNER:-}" ]; then
    DEPLOY_OWNER="$(stat -c %U storage)"
    if [ "$DEPLOY_OWNER" = "root" ]; then
        echo "ABBRUCH: storage/ gehört root — Deploy als Betriebs-User starten oder Eigentümer korrigieren (scripts/install-webspace.sh --chown=USER:GROUP)." >&2
        exit 1
    fi
    echo "→ Als root gestartet: Deploy läuft als $DEPLOY_OWNER, die Systemwerkzeuge installiert root im Anschluss"
    DEPLOY_AS_OWNER=1 DEPLOY_TOOLS_BY_ROOT=1 runuser -u "$DEPLOY_OWNER" -- bash "$0" "$@" || exit $?
    if [ "${DEPLOY_SKIP_TOOLS:-0}" = "1" ]; then
        exit 0
    fi
    echo "→ Systemwerkzeuge der Toolkits als root installieren"
    if [ ! -f "$TOOLS_INSTALLER" ]; then
        echo "  ⚠ $TOOLS_INSTALLER fehlt (Submodul nicht geladen) — nur Prüfung." >&2
    elif ! command -v sudo >/dev/null 2>&1; then
        echo "  ⚠ sudo fehlt — der Installer ruft es auch als root auf (apt install sudo); nur Prüfung." >&2
    else
        tools_install
        runuser -u "$DEPLOY_OWNER" -- "$PHP_BIN" artisan queue:restart || true
    fi
    runuser -u "$DEPLOY_OWNER" -- "$PHP_BIN" scripts/check-tools.php ${TOOLS_ARGS[@]+"${TOOLS_ARGS[@]}"} \
        || echo "  ⚠ Es fehlen weiterhin Werkzeuge (Paket nicht verfügbar?) — siehe Bericht." >&2
    # GiroCodes nachlesen, die beim Eingang am fehlenden zbarimg scheiterten.
    runuser -u "$DEPLOY_OWNER" -- "$PHP_BIN" artisan incoming-invoices:read-girocodes || true
    exit 0
fi

# Liest einen Wert aus einer .env-artigen Datei. Fehlende Datei und fehlender
# Schlüssel sind KEIN Fehler, sondern leere Ausgabe: unter `set -o pipefail`
# reicht sonst der grep-Exit (1 = kein Treffer, 2 = Datei fehlt) durch die
# Pipeline bis in die Zuweisung, und `set -e` beendet den Deploy mitten im
# Lauf. Genau daran brach der Deploy am Schritt "Public Key ermitteln" ab,
# obwohl für den fehlenden Schlüssel ein Fallback vorgesehen war.
# `tail -1` ist Absicht (nicht head): bei doppeltem Schlüssel in derselben
# Datei gewinnt auch bei phpdotenv der letzte Eintrag — die Prüfung soll das
# sehen, was Laravel später wirklich lädt.
env_value() {
    local key="$1" file="$2"
    [ -r "$file" ] || return 0
    grep -E "^[[:space:]]*${key}=" "$file" 2>/dev/null | tail -1 | cut -d= -f2- | tr -d "[:space:]\"'" || true
}

# Das Pre-Deploy-Backup bleibt beim Webspace: der Deploy läuft als Web-User
# (ISPConfig: web141/web143 …), das systemweite /var/backups/workdiary aus der
# conf gehört dagegen root und ist für ihn nicht beschreibbar. Backup.sh gibt
# einer ausdrücklich gesetzten Umgebungsvariablen Vorrang vor der conf, deshalb
# setzt sich das hier gewählte Ziel durch.
#
# Bevorzugt wird das private/ neben dem Docroot: bei einem ISPConfig-verwalteten
# Web gehört es dem Web-User und ist per HTTP grundsätzlich nicht erreichbar.
# storage/app/private ist demgegenüber nur durch die .htaccess geschützt (die
# mit AllowOverride/mod_rewrite/Apache steht und fällt) und liegt in genau dem
# Baum, den tar gerade sichert. Erkannt wird die Site-STRUKTUR, nicht der
# Servername — und jede Bedingung muss passen, sonst bleibt es beim Webspace.
ispconfig_private_dir() {
    local here parent marker m
    here="$(pwd -P)"
    parent="$(dirname "$here")"
    # Docroot heißt web/, daneben ein private/ …
    [ "$(basename "$here")" = "web" ] || return 1
    [ -d "$parent/private" ] || return 1
    # … zusammen mit mindestens einem weiteren Marker der Site-Struktur …
    marker=0
    for m in log ssl tmp cgi-bin; do
        if [ -d "$parent/$m" ]; then marker=1; break; fi
    done
    [ "$marker" = "1" ] || return 1
    # … und wir dürfen dort schreiben. Sonst ist der bessere Ort knapp verfehlt —
    # das darf nicht als "kein ISPConfig-Web" durchgehen.
    if [ ! -w "$parent/private" ]; then
        echo "  ⚠ $parent/private gefunden, aber für $(id -un) nicht beschreibbar — weiche in den Webspace aus." >&2
        return 1
    fi
    printf '%s' "$parent/private/predeploy-backups"
}

if [ -n "${DEPLOY_BACKUP_DIR:-}" ]; then
    PRE_BACKUP_DIR="$DEPLOY_BACKUP_DIR"
    PRE_BACKUP_NOTE="Vorgabe aus DEPLOY_BACKUP_DIR"
elif PRE_BACKUP_DIR="$(ispconfig_private_dir)"; then
    PRE_BACKUP_NOTE="ISPConfig-Site erkannt — außerhalb des Docroots, per HTTP nicht erreichbar"
else
    PRE_BACKUP_DIR="$PWD/storage/app/private/predeploy-backups"
    PRE_BACKUP_NOTE="Rückfallebene: im Webspace, gesperrt nur über die .htaccess"
fi
echo "→ Backup vor dem Update (DB + Dateien) → $PRE_BACKUP_DIR"
echo "  ($PRE_BACKUP_NOTE)"
if [ "${DEPLOY_SKIP_BACKUP:-0}" = "1" ]; then
    echo "  ⚠ DEPLOY_SKIP_BACKUP=1 — Backup übersprungen."
else
    mkdir -p "$PRE_BACKUP_DIR"
    BACKUP_DIR="$PRE_BACKUP_DIR" BACKUP_KEEP_DAYS="${DEPLOY_BACKUP_KEEP_DAYS:-7}" bash scripts/backup.sh
fi

if [ "${DEPLOY_SKIP_MAINTENANCE:-0}" != "1" ]; then
    echo "→ Wartungsmodus (Betreiber-Bypass über den ausgegebenen Secret-Link)"
    DEPLOY_SECRET="$("$PHP_BIN" -r 'echo bin2hex(random_bytes(12));')"
    # --render: die Wartungsseite wird JETZT gerendert und von public/index.php
    # ausgeliefert, bevor Laravel bootet — sonst zeigten Besucher, solange
    # Composer und Vite die Anwendung umbauen, die nackte Standard-503-Seite
    # oder einen Fatal. Der Secret-Bypass (Pfad → Cookie) gilt auch dort.
    # Klassenumzug (MVP-862): Queue-Payloads tragen Klassennamen. Vor dem
    # Wartungsmodus muss die Jobs-Tabelle leer sein, sonst scheitern die
    # wartenden Jobs nach dem Deploy an umgezogenen Klassen.
    # Kein tinker: psysh will ~/.config/psysh anlegen, das ISPConfig-Home ist
    # immutable → Notice auf stdout, Exit 1, der Code läuft gar nicht. Die
    # Sonde bootet Laravel direkt; Exit 0 = leer, 3 = offene Jobs, sonst Fehler.
    # Gezählt wird je Queue (default UND media teilen sich die Tabelle).
    queue_rc=0
    queue_report="$("$PHP_BIN" -r '
        try {
            require "vendor/autoload.php";
            $app = require "bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $cfg = config("queue.connections.database");
            $rows = $app["db"]->connection($cfg["connection"] ?? null)->table($cfg["table"] ?? "jobs")
                ->selectRaw("queue, count(*) as total_jobs, sum(case when available_at > ? then 1 else 0 end) as delayed_jobs", [time()])
                ->groupBy("queue")->orderBy("queue")->get();
        } catch (Throwable $e) {
            echo get_class($e), ": ", $e->getMessage();
            exit(2);
        }
        if ($rows->isEmpty()) { exit(0); }
        echo $rows->map(fn ($r) => $r->queue.": ".$r->total_jobs.((int) $r->delayed_jobs > 0 ? " (davon ".(int) $r->delayed_jobs." verzögert)" : ""))->implode(", ");
        exit(3);
    ')" || queue_rc=$?
    case "$queue_rc" in
        0) ;;
        3)
            echo "Abbruch: offene Queue-Jobs — $queue_report." >&2
            echo "  Erst leerlaufen lassen: $PHP_BIN artisan queue:work --stop-when-empty" >&2
            echo "                          $PHP_BIN artisan queue:work media --queue=media --stop-when-empty" >&2
            echo "  Verzögerte Jobs laufen erst zu ihrem Termin — bis dahin warten oder gezielt löschen." >&2
            exit 1
            ;;
        *)
            echo "Abbruch: Queue-Prüfung fehlgeschlagen (Exit $queue_rc)${queue_report:+: $queue_report}" >&2
            exit 1
            ;;
    esac
    "$PHP_BIN" artisan down --retry=60 --secret="$DEPLOY_SECRET" --render="errors::503"
    MAINTENANCE_ON=1
    DEPLOY_APP_URL="$(env_value APP_URL .env)"
    echo "  Bypass: ${DEPLOY_APP_URL:-<APP_URL>}/$DEPLOY_SECRET"
    echo "  (einmal im Browser öffnen — danach gilt das Bypass-Cookie für diese Sitzung)"
fi

echo "→ Code auf origin/main bringen (Hard-Reset – verwirft lokale Änderungen!)"
# storage/license-keys.env ist gitignored/untracked → reset --hard lässt sie unberührt.
git fetch origin
git reset --hard origin/main
# Der neue Stand kann eine neuere PHP-Version verlangen als der bisherige.
PHP_BIN_NEW="$(resolve_php_bin . "$PHP_BIN_WISH")"
if [ "$PHP_BIN_NEW" != "$PHP_BIN" ]; then
    PHP_BIN="$PHP_BIN_NEW"
    echo "  PHP-Binary für den neuen Stand: $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"
fi
# Das Install-Werkzeug der Toolkits liegt als Submodul unter installscript/
# (Composer liefert die Submodule der Toolkit-Pakete nicht mit) und folgt dem
# Stand des Commits. Schlägt das fehl (kein Netz), bleibt der Schritt
# „Systemwerkzeuge" unten eine reine Prüfung.
if ! { git submodule sync --quiet -- installscript && git submodule update --init -- installscript; }; then
    echo "  ⚠ Submodul installscript nicht aktualisiert — Systemwerkzeuge werden unten nur geprüft." >&2
fi

echo "→ Lizenz-Signierschlüssel absichern (falls vorhanden)"
[ -f storage/license-keys.env ] && chmod 600 storage/license-keys.env || true
# Dieselbe Strenge für die .env (S-53): sie trägt APP_KEY, DB-Passwort,
# Backup-Hauptschlüssel und OAuth-Geheimnisse.
[ -f .env ] && chmod 600 .env || true

# Debug-Modus in der Produktion ist ein Ausschlusskriterium, kein Hinweis
# (Sicherheitsscan 2026-08-23, S-66): APP_DEBUG=true liefert Stacktraces samt
# Konfigurationswerten an jeden Besucher. Lieber ein abgebrochenes Deploy als
# eine Instanz, die ihre eigenen Geheimnisse ausgibt.
if [ -f .env ]; then
    _app_env="$(env_value APP_ENV .env)"
    _app_debug="$(env_value APP_DEBUG .env | tr 'A-Z' 'a-z')"
    if [ "$_app_env" = "production" ] && [ "$_app_debug" = "true" ]; then
        echo "ABBRUCH: APP_ENV=production mit APP_DEBUG=true — bitte APP_DEBUG=false setzen." >&2
        exit 1
    fi
fi

echo "→ Composer-Abhängigkeiten (ohne dev)"
# Composer-Cache in die Site legen: das ISPConfig-Home des Web-Users (…/webNNN)
# ist immutable — dort kann Composer sein ~/.cache/composer nicht anlegen
# (die vcs-Klone der Toolkit-Repos brechen sonst hart ab).
export COMPOSER_CACHE_DIR="$PWD/storage/framework/cache/composer"
# Das private Zusatzmodul php-financial-formats ist NICHT Teil der committeten
# composer.lock (siehe AGENTS.md §9.1) — so läuft der Deploy auch für Installationen
# OHNE Zugriff auf das private Repo. Liegt lokal eine composer.local.json (nur
# zahlende Kunden mit Repo-Zugriff), kommt das Modul in genau dem Stand aus
# scripts/financial-formats.pin dazu; sonst reproduzierbarer Install aus der Lock.
# Die Funktionen erst hier laden: Der Hard-Reset oben hat ihren Stand gebracht.
# shellcheck source=scripts/lib/financial-formats.sh
source scripts/lib/financial-formats.sh
install_app_dependencies --no-dev --optimize-autoloader --no-interaction
# Nur ein Hinweis: Ein Abbruch ließe die Site wegen einer frisch gemeldeten
# Lücke im Wartungsmodus stehen — auch beim Deploy, der sie schließen soll.
run_composer audit --locked --no-dev --no-interaction \
    || echo "  ⚠ Sicherheitsmeldungen zu installierten Paketen (oder Abfrage gescheitert) — siehe oben." >&2

echo "→ Systemwerkzeuge der Toolkits (pdftotext, tesseract, ocrmypdf, Java …)"
if [ "${DEPLOY_TOOLS_BY_ROOT:-0}" = "1" ]; then
    echo "  (installiert root nach dem Deploy)"
elif [ "${DEPLOY_SKIP_TOOLS:-0}" = "1" ]; then
    echo "  ⚠ DEPLOY_SKIP_TOOLS=1 — Systemwerkzeuge übersprungen."
elif [ ! -f "$TOOLS_INSTALLER" ]; then
    echo "  ⚠ $TOOLS_INSTALLER fehlt (Submodul nicht geladen: git submodule update --init) — nur Prüfung." >&2
    tools_report || true
elif tools_can_install; then
    tools_install
    tools_report || echo "  ⚠ Es fehlen weiterhin Werkzeuge (Paket nicht verfügbar?) — siehe Bericht." >&2
    "$PHP_BIN" artisan incoming-invoices:read-girocodes || true
elif ! tools_report; then
    echo "  ⚠ Installation braucht root: Deploy als root starten (sudo ./deploy.sh — läuft dann als $(id -un) und installiert selbst) oder nachholen:" >&2
    echo "    sudo bash $PWD/$TOOLS_INSTALLER" >&2
fi

echo "→ Frontend-Assets bauen (Vite-Manifest für public/build)"
# Pflicht: ohne gebautes Manifest wirft @vite eine ViteManifestNotFoundException
# (HTTP 500). npm ci nutzt package-lock.json für reproduzierbare Installs.
# npm-Cache in die Site legen: das ISPConfig-Home des Web-Users (…/webNNN)
# ist immutable — dort kann npm sein ~/.npm nicht anlegen.
export npm_config_cache="$PWD/storage/framework/cache/npm"
if [ -f package-lock.json ]; then
    npm ci
else
    npm install
fi
# Die Assets des laufenden Stands bleiben liegen (KEEP_PREVIOUS_ASSETS, siehe
# vite.config.js): Die vorgerenderte Wartungsseite verweist auf ihre
# Hash-Namen. Leerte Vite public/build, fiel die Anfrage nach dem alten CSS
# auf index.php durch und bekam selbst den 503 des Wartungsmodus. Weg kommt
# nur, was der letzte erfolgreiche Build nicht geschrieben hat — Vite schreibt
# bei jedem Lauf alle Dateien neu. Der Stempel rückt erst nach Erfolg nach,
# sonst räumte der Folgelauf nach einem Abbruch genau die Dateien weg, auf die
# die Wartungsseite noch zeigt.
BUILD_STAMP="$PWD/storage/framework/cache/vite-build.stamp"
if [ -f "$BUILD_STAMP" ] && [ -d public/build/assets ]; then
    find public/build/assets -type f ! -newer "$BUILD_STAMP" -delete
fi
touch "$BUILD_STAMP.next"
KEEP_PREVIOUS_ASSETS=1 npm run build
mv "$BUILD_STAMP.next" "$BUILD_STAMP"

echo "→ Storage-Link sicherstellen (public/storage → storage/app/public)"
# Ohne den Symlink sind öffentliche Uploads (Logos, Anhänge) per URL nicht
# erreichbar. Nur anlegen, wenn er fehlt — sonst meldet Laravel einen Fehler
# („link already exists"). Idempotent und still bei vorhandenem Link.
if [ ! -e public/storage ]; then
    "$PHP_BIN" artisan storage:link
else
    echo "  ✓ Storage-Link existiert bereits."
fi

echo "→ Datenbank-Migrationen"
"$PHP_BIN" artisan migrate --force

echo "→ Datenbank-Seeder ausführen"
"$PHP_BIN" artisan db:seed --force

echo "→ Hilfe-Topics indexieren (resources/help/{locale} → help_topics)"
# Ohne diesen Schritt bleibt die Tabelle help_topics leer und die In-App-Hilfe
# (Sidebar) zeigt keine Texte.
"$PHP_BIN" artisan help:reindex

echo "→ Suchindex abgleichen (Tätigkeitsrecherche: fehlende/veraltete Dokumente)"
# Beim ersten Deploy baut der Abgleich den Index vollständig auf; danach nur
# Nachzügler. Ein Fehler bricht den Deploy nicht ab — der nächtliche Lauf
# (search:reconcile, Zeitplan) holt es nach.
"$PHP_BIN" artisan search:reconcile || echo "  ⚠ Suchindex-Abgleich fehlgeschlagen — nachholen: $PHP_BIN artisan search:reconcile" >&2

echo "→ Production-Caches bauen (config/route/event)"
# optimize:clear räumt alte Caches weg, dann werden Production-Caches gebaut
# (schneller + konsistent mit scripts/install-webspace.sh). view:cache bleibt
# bewusst außen vor. Hinweis: spätere .env-Änderungen erst nach erneutem
# config:cache wirksam.
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan event:cache
# Modul-Manifeste (MVP-861): Liste einmal einlesen statt je Request zu suchen.
"$PHP_BIN" artisan modules:cache
# Feature 165 (MVP-1188): neue Katalogmodule bei bewusst begrenzten
# Organisationen deaktiviert halten, bis sie gewählt werden.
"$PHP_BIN" artisan scope:reconcile || echo "  ⚠ Umfangsabgleich fehlgeschlagen — nachholen: $PHP_BIN artisan scope:reconcile" >&2

echo "→ Queue-Worker neu starten (laufende Worker laden den neuen Code)"
# Ohne Restart arbeiten dauerhaft laufende Worker (Supervisor/systemd) mit dem
# alten Code weiter. Idempotent und unkritisch, wenn kein Worker läuft.
"$PHP_BIN" artisan queue:restart || true

echo "→ Public Key ermitteln (license-keys.env, sonst .env)"
PUBKEY="$(env_value LICENSE_PUBLIC_KEY storage/license-keys.env)"
if [ -z "$PUBKEY" ]; then
    PUBKEY="$(env_value LICENSE_PUBLIC_KEY .env)"
fi

echo "→ Lizenzdateien neu sealen"
if [ -n "$PUBKEY" ]; then
    "$PHP_BIN" artisan license:seal --public-key="$PUBKEY"
else
    # Kein Key in license-keys.env/.env: license:seal nimmt die Vorgabe aus
    # config/license.php (eingebauter Herausgeber-Key).
    "$PHP_BIN" artisan license:seal
fi

echo "→ Integritäts-Baseline neu einfrieren (MVP-439)"
# Nach jedem Deploy ist der Code-Stand ein anderer — ohne frische Baseline
# meldet der nächtliche integrity:verify dauerhaft Exit 2 (MissingBaseline)
# bzw. Abweichungen. Der Freeze verankert den soeben deployten Stand.
# --yes: nicht-interaktiv eine vorhandene Baseline überschreiben.
# Ein Fehlschlag bricht den Deploy nicht ab, muss aber sichtbar sein —
# sonst schlägt erst der nächtliche integrity:verify Alarm.
if ! "$PHP_BIN" artisan integrity:freeze --yes; then
    echo "  ⚠ integrity:freeze FEHLGESCHLAGEN — Baseline veraltet/fehlt."
    echo "    Manuell nachholen: $PHP_BIN artisan integrity:freeze --yes && $PHP_BIN artisan integrity:verify"
fi

echo "→ Release-Manifest (Versionen, Prüfsummen; optional signiert)"
# Kein Abbruchgrund: das Manifest ist Nachweis, nicht Betriebsvoraussetzung.
"$PHP_BIN" artisan release:manifest || echo "  ⚠ release:manifest fehlgeschlagen — Nachweis manuell erzeugen."

echo "→ Health-Check nach dem Update (harter Exit-Check)"
# Exit 1 = Problem (DB, offene Migrationen, Storage, Queue, APP_KEY, Mail,
# Lizenz) → Deploy bricht ab, Wartungsmodus bleibt aktiv.
"$PHP_BIN" artisan system:health

echo "→ Kontrolle"
"$PHP_BIN" artisan license:show || true

if [ "$MAINTENANCE_ON" = "1" ]; then
    echo "→ Wartungsmodus beenden"
    "$PHP_BIN" artisan up
    MAINTENANCE_ON=0
fi

echo "→ Blindindizes umrechnen (einmal je Schlüssel, danach übersprungen)"
# Bewusst NACH dem Wartungsmodus: Bis der Lauf durch ist, finden die Abfragen
# über den alten und den neuen Abdruck — die Anwendung ist währenddessen voll
# nutzbar. Ein Fehlschlag bricht den Deploy nicht ab; system:health meldet den
# offenen Rest beim nächsten Update.
if ! "$PHP_BIN" artisan security:rehash-blind-indexes; then
    echo "  ⚠ security:rehash-blind-indexes FEHLGESCHLAGEN — manuell nachholen."
fi

echo "✓ Deploy abgeschlossen"
