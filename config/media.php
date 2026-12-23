<?php
/*
 * Created on   : Sun Aug 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : media.php
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Medienverarbeitung (Feature 150).
 *
 * **Warum das nicht in config/ai.php steht:** die KI-Registry dort beschreibt
 * Einsatzstellen, die Daten an einen Anbieter geben — mit Sensibilität,
 * Datenklassen, Budget und Datenfluss-Anzeige (Feature 016/025). Whisper und
 * ffmpeg laufen auf demselben Rechner wie die Anwendung; es verlässt kein
 * Byte den Server, es gibt keine Anbieterverbindung und kein Budget. Die
 * OCR-Strecke (Tesseract) ist aus demselben Grund dort nicht registriert.
 */
return [
    /*
     * Spracherkennung für Untertitel (Whisper, lokal).
     *
     * `model`: tiny|base|small|medium|large — größer heißt genauer und
     * deutlich langsamer. `base` ist der Kompromiss für CPU-Betrieb.
     * `model_dir`: Ablage der Modellgewichte; leer = Whisper-Standard
     * (~/.cache/whisper). Auf einem Webserver ohne Home-Verzeichnis muss
     * das gesetzt sein, sonst lädt jeder Lauf das Modell erneut.
     */
    'transcription' => [
        'model' => (string) env('WHISPER_MODEL', 'base'),
        'model_dir' => (string) env('WHISPER_MODEL_DIR', ''),
        'device' => (string) env('WHISPER_DEVICE', 'cpu'),
        // Diktat (MVP-1060): Obergrenzen je Aufnahme.
        'dictation_timeout' => (int) env('DICTATION_TIMEOUT', 300),
        'dictation_max_kb' => (int) env('DICTATION_MAX_KB', 20480),
    ],

    /*
     * Pixelgrenze je Seite für jedes Rastern von PDFs im pdf-toolkit
     * (RasterLimit, gemessen an der größeren von MediaBox und CropBox):
     * Vorschau, Seitenbilder, Barcodes, OCR. Vorgabe ≈ eine Seite mit
     * 2000 pt Kantenlänge bei 300 dpi (Sicherheitsprüfung Feature 208, H1).
     */
    'pdf_raster_max_pixels' => (int) env('PDF_RASTER_MAX_PIXELS', 70_000_000),

    /*
     * Textgewinnung für Suche und KI ({@see \App\Services\Document\DocumentTextExtractor}):
     * dieselben Grenzen für Dokumente im DMS und Anhänge abgelegter Mails
     * (MVP-2081). Größere Dateien werden nicht gelesen; PDFs mit mehr Seiten
     * nur über ihre Textebene, ohne OCR — ein langer Scan hielte sonst die
     * Medien-Warteschlange bis zum Zeitlimit fest.
     */
    'text_extraction' => [
        'max_bytes' => (int) env('TEXT_EXTRACTION_MAX_MB', 50) * 1024 * 1024,
        'max_ocr_pages' => (int) env('TEXT_EXTRACTION_MAX_OCR_PAGES', 100),
    ],
];
