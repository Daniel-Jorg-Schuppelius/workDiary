#!/usr/bin/env bash
#
# PHP-Pakete der App installieren, mit dem privaten Zusatzmodul
# php-financial-formats, wenn eine composer.local.json es einbindet — dann in
# genau dem Stand, den scripts/financial-formats.pin nennt. Genutzt von
# deploy.sh, install-webspace.sh und der CI.
#
# Nach `source scripts/lib/php-bin.sh` und mit gesetztem PHP_BIN, Aufruf im
# Wurzelverzeichnis der App:
#   install_app_dependencies --no-dev --optimize-autoloader --no-interaction
# Die Argumente gehen an `composer install`.

FINANCIAL_FORMATS_PACKAGE="daniel-jorg-schuppelius/php-financial-formats"
FINANCIAL_FORMATS_PIN_FILE="${FINANCIAL_FORMATS_PIN_FILE:-scripts/financial-formats.pin}"

# financial_formats_pin version|reference
financial_formats_pin() {
    sed -n "s/^$1=//p" "$FINANCIAL_FORMATS_PIN_FILE" | head -1
}

# Commit, auf den die composer.lock das Modul festlegt; leer, wenn es fehlt.
financial_formats_locked_reference() {
    "$PHP_BIN" -r '
        $lock = json_decode((string) file_get_contents("composer.lock"), true);
        foreach ($lock["packages"] ?? [] as $package) {
            if ($package["name"] === $argv[1]) {
                echo $package["source"]["reference"] ?? $package["dist"]["reference"] ?? "";
            }
        }
    ' "$FINANCIAL_FORMATS_PACKAGE"
}

install_app_dependencies() {
    if grep -qsF "\"$FINANCIAL_FORMATS_PACKAGE\"" composer.local.json; then
        echo "  composer.local.json erkannt → privates Zusatzmodul php-financial-formats $(financial_formats_pin version) wird mit installiert"
        install_financial_formats "$@"
    else
        run_composer install "$@"
    fi
}

install_financial_formats() {
    local version reference locked
    version="$(financial_formats_pin version)"
    reference="$(financial_formats_pin reference)"
    if [ -z "$version" ] || [ -z "$reference" ]; then
        echo "FEHLER: $FINANCIAL_FORMATS_PIN_FILE nennt Version oder Commit nicht." >&2
        return 1
    fi

    # composer.local.json liest erst das Merge-Plugin. Frisch installiert, löste
    # es das Modul sofort selbst auf, ohne den Pin zu kennen: beim ersten Mal
    # deshalb ohne Plugins und Skripte installieren.
    if [ ! -f vendor/wikimedia/composer-merge-plugin/composer.json ]; then
        run_composer install --no-plugins --no-scripts "$@" || return $?
    fi

    # Erst auflösen und den Commit vergleichen, dann installieren: Ein
    # verschobenes Tag kommt so gar nicht erst nach vendor/. Ohne
    # --with-all-dependencies bleiben die übrigen Pakete auf dem Stand der Lock.
    run_composer update "$FINANCIAL_FORMATS_PACKAGE" \
        --with "$FINANCIAL_FORMATS_PACKAGE:$version" --no-install --no-interaction || return $?

    # Composer meldet Erfolg, auch wenn es das Modul gar nicht kennt, und
    # entfernte es beim Installieren. Ohne Eintrag in der Lock deshalb abbrechen.
    locked="$(financial_formats_locked_reference)"
    if [ -z "$locked" ]; then
        echo "FEHLER: Composer hat $FINANCIAL_FORMATS_PACKAGE aus der composer.local.json nicht aufgelöst (Vorlage: AGENTS.md §9.1)." >&2
        return 1
    fi
    if [ "$locked" != "$reference" ]; then
        echo "FEHLER: php-financial-formats $version zeigt auf Commit $locked, erwartet ist $reference." >&2
        echo "        Tag im Paket-Repo und $FINANCIAL_FORMATS_PIN_FILE vergleichen." >&2
        return 1
    fi

    run_composer install "$@"
}
