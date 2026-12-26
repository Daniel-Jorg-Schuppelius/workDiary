// Bildexport der Ideenkarten: Farben und PNG. Das SVG liefert
// @erseco/mind-elixir-export-svg aus den Kartendaten, ohne die Seite abzulesen.

/** Doppelte Auflösung, damit Text auch auf scharfen Bildschirmen lesbar bleibt. */
const PNG_SCALE = 2;
/** Darüber liefern Browser (zuerst Safari auf iPad und iPhone) ein leeres Bild. */
const MAX_SIDE = 8192;
const MAX_AREA = 16_000_000;

/**
 * Maßstab, mit dem eine Zeichenfläche dieser Größe noch sicher ein Bild ergibt.
 *
 * @param {number} width
 * @param {number} height
 * @returns {number}
 */
export function pngScale(width, height) {
    return Math.min(
        PNG_SCALE,
        MAX_SIDE / Math.max(width, height),
        Math.sqrt(MAX_AREA / (width * height)),
    );
}

/**
 * `color(srgb 0.1 0.2 0.3 / 0.5)` als `rgb()` bzw. `rgba()`; `null` für andere Schreibweisen.
 *
 * @param {string} value
 * @returns {string | null}
 */
export function srgbToRgb(value) {
    const match = /^color\(srgb\s+([^)]+)\)$/.exec(value.trim());
    if (!match) return null;
    const parts = match[1].split(/[\s/]+/).filter(Boolean).map((part) => {
        if (part === "none") return 0;
        return part.endsWith("%") ? parseFloat(part) / 100 : parseFloat(part);
    });
    if (parts.length < 3 || parts.some((part) => !Number.isFinite(part))) return null;
    const [r, g, b] = parts.map((part) => Math.round(Math.min(1, Math.max(0, part)) * 255));
    const alpha = parts[3] ?? 1;
    return alpha < 1 ? `rgba(${r}, ${g}, ${b}, ${alpha})` : `rgb(${r}, ${g}, ${b})`;
}

/**
 * Lässt den Browser eine berechnete Farbe (etwa `oklch()`) in sRGB umrechnen.
 *
 * @param {HTMLElement} probe Element im Dokument, dessen Textfarbe überschrieben werden darf
 * @param {string} color
 * @returns {string} `rgb()`; die Farbe selbst, wenn der Browser `color-mix()` nicht kennt
 */
export function rgbOf(probe, color) {
    probe.style.color = `color-mix(in srgb, ${color}, ${color})`;
    return srgbToRgb(getComputedStyle(probe).color) ?? color;
}

/**
 * @param {string} svg
 * @param {number} width
 * @param {number} height
 * @returns {Promise<Blob>}
 */
export async function svgToPng(svg, width, height) {
    const url = URL.createObjectURL(new Blob([svg], { type: "image/svg+xml;charset=utf-8" }));
    try {
        const image = new Image();
        await new Promise((resolve, reject) => {
            image.onload = resolve;
            image.onerror = reject;
            image.src = url;
        });
        const scale = pngScale(width, height);
        const canvas = document.createElement("canvas");
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        const context = canvas.getContext("2d");
        if (!context) throw new Error("Keine Zeichenfläche");
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((/** @type {(blob: Blob | null) => void} */ resolve) => canvas.toBlob(resolve, "image/png"));
        if (!blob) throw new Error("Kein Bild erzeugt");
        return blob;
    } finally {
        URL.revokeObjectURL(url);
    }
}
