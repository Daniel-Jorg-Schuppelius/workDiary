/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : rich-text-editor.js
 * License      : AGPL-3.0-or-later
 * License Uri  : https://www.gnu.org/licenses/agpl-3.0.html
 */

/*
 * Formatierter Text (<x-rich-text-editor>, MVP-2090): TipTap mit festem
 * Schema — Absätze, Zeilenumbruch, Fett, Kursiv, Unterstrichen, Listen, Links
 * (https, mailto). TipTap kommt erst per dynamischem Import, wenn ein Editor
 * auf der Seite steht (eigener Chunk). Keine eingefügten Styles (CSP), keine
 * Browser-Dialoge: Das Linkziel steht in einem Feld unter der Werkzeugleiste.
 *
 * Das verborgene Feld trägt das HTML und meldet jede Änderung als `input`,
 * damit Formulare (Speichern im Hintergrund) sie sehen. Der Server bereinigt
 * zusätzlich; der Baustein kennt keinen Mailbezug.
 */

import { isAllowedHref, normalizeHref } from "./lib/rich-text.js";

const ROOT = "[data-rich-text-editor]";
const INSERT_EVENT = "rich-text:insert";

/** Klassen am bearbeitbaren Element: ProseMirror braucht `pre-wrap`, Listen und Platzhalter ohne eigenes Stylesheet. */
const SURFACE_CLASSES = [
    "min-h-44 whitespace-pre-wrap break-words outline-none text-sm leading-relaxed",
    "[&_p]:my-1 [&_ul]:my-1 [&_ul]:list-disc [&_ul]:ps-6 [&_ol]:my-1 [&_ol]:list-decimal [&_ol]:ps-6",
    "[&_a]:link [&_a]:link-primary",
    "[&_p.is-editor-empty:first-child]:before:pointer-events-none [&_p.is-editor-empty:first-child]:before:float-left [&_p.is-editor-empty:first-child]:before:h-0",
    "[&_p.is-editor-empty:first-child]:before:text-base-content/50 [&_p.is-editor-empty:first-child]:before:content-[attr(data-placeholder)]",
].join(" ");

/** @typedef {import("@tiptap/core").Editor} Editor */

/** @type {Promise<(root: HTMLElement, input: HTMLInputElement, surface: HTMLElement) => Editor>|null} */
let factory = null;

/** @type {WeakMap<HTMLElement, Editor>} */
const editors = new WeakMap();

/** TipTap und die Erweiterungen in einem Rutsch; Vite legt sie in eigene Chunks. */
function loadFactory() {
    factory ??= Promise.all([
        import("@tiptap/core"),
        import("@tiptap/extension-document"),
        import("@tiptap/extension-paragraph"),
        import("@tiptap/extension-text"),
        import("@tiptap/extension-bold"),
        import("@tiptap/extension-italic"),
        import("@tiptap/extension-underline"),
        import("@tiptap/extension-hard-break"),
        import("@tiptap/extension-link"),
        import("@tiptap/extension-list"),
        import("@tiptap/extensions"),
    ]).then(([core, document, paragraph, text, bold, italic, underline, hardBreak, link, list, extras]) => {
        return (root, input, surface) =>
            new core.Editor({
                element: surface,
                injectCSS: false,
                content: input.value,
                extensions: [
                    document.Document,
                    paragraph.Paragraph,
                    text.Text,
                    bold.Bold,
                    italic.Italic,
                    underline.Underline,
                    hardBreak.HardBreak,
                    list.BulletList,
                    list.OrderedList,
                    list.ListItem,
                    list.ListKeymap,
                    link.Link.configure({
                        openOnClick: false,
                        autolink: true,
                        linkOnPaste: true,
                        defaultProtocol: "https",
                        protocols: [],
                        isAllowedUri: (url) => isAllowedHref(url),
                        shouldAutoLink: (url) => isAllowedHref(normalizeHref(url)),
                        HTMLAttributes: { target: null, rel: null, class: null },
                    }),
                    extras.UndoRedo,
                    extras.Placeholder.configure({ placeholder: root.dataset.richTextPlaceholder ?? "" }),
                ],
                editorProps: {
                    attributes: surfaceAttributes(root),
                },
            });
    });
    return factory;
}

/** @param {HTMLElement} root @returns {Record<string, string>} */
function surfaceAttributes(root) {
    /** @type {Record<string, string>} */
    const attributes = { class: SURFACE_CLASSES, role: "textbox", "aria-multiline": "true" };
    if (root.dataset.richTextLabelledby) attributes["aria-labelledby"] = root.dataset.richTextLabelledby;
    if (root.dataset.richTextDescribedby) attributes["aria-describedby"] = root.dataset.richTextDescribedby;
    if (root.dataset.richTextInvalid) attributes["aria-invalid"] = "true";
    return attributes;
}

/** @param {HTMLElement} root @param {Editor} editor */
function refreshToolbar(root, editor) {
    root.querySelectorAll("[data-rich-text-command]").forEach((node) => {
        if (!(node instanceof HTMLButtonElement)) return;
        const command = node.dataset.richTextCommand ?? "";
        node.disabled = !editor.isEditable
            || (command === "undo" && !editor.can().undo())
            || (command === "redo" && !editor.can().redo())
            || (command === "unlink" && !editor.isActive("link"));
        if (["bold", "italic", "underline", "bulletList", "orderedList", "link"].includes(command)) {
            node.setAttribute("aria-pressed", editor.isActive(command) ? "true" : "false");
        }
    });
    const insert = root.querySelector("[data-rich-text-insert]");
    if (insert instanceof HTMLSelectElement) insert.disabled = !editor.isEditable;
}

/** @param {HTMLElement} root @param {Editor} editor @param {HTMLInputElement} input */
function sync(root, editor, input) {
    input.value = editor.isEmpty ? "" : editor.getHTML();
    input.dispatchEvent(new Event("input", { bubbles: true }));
    refreshToolbar(root, editor);
}

/** @param {HTMLElement} root @param {boolean} open */
function toggleLinkPanel(root, open) {
    const panel = root.querySelector("[data-rich-text-link-panel]");
    const field = root.querySelector("[data-rich-text-link-input]");
    const error = root.querySelector("[data-rich-text-link-error]");
    if (!(panel instanceof HTMLElement) || !(field instanceof HTMLInputElement)) return;
    panel.hidden = !open;
    if (error instanceof HTMLElement) error.hidden = true;
    const editor = editors.get(root);
    if (open) {
        const current = editor?.getAttributes("link").href;
        field.value = typeof current === "string" ? current : "";
        field.focus();
    } else {
        editor?.commands.focus();
    }
}

/** @param {HTMLElement} root */
function applyLink(root) {
    const editor = editors.get(root);
    const field = root.querySelector("[data-rich-text-link-input]");
    const error = root.querySelector("[data-rich-text-link-error]");
    if (!editor || !(field instanceof HTMLInputElement)) return;
    if (field.value.trim() === "") {
        editor.chain().focus().extendMarkRange("link").unsetLink().run();
        toggleLinkPanel(root, false);
        return;
    }
    const href = normalizeHref(field.value);
    if (href === null) {
        if (error instanceof HTMLElement) error.hidden = false;
        field.focus();
        return;
    }
    const chain = editor.chain().focus().extendMarkRange("link");
    if (editor.state.selection.empty && !editor.isActive("link")) {
        const label = href.startsWith("mailto:") ? href.slice(7) : href;
        chain.insertContent({ type: "text", text: label, marks: [{ type: "link", attrs: { href } }] }).run();
    } else {
        chain.setLink({ href }).run();
    }
    toggleLinkPanel(root, false);
}

/** @param {HTMLElement} root @param {string} command */
function runCommand(root, command) {
    const editor = editors.get(root);
    if (!editor) return;
    // Vor chain(): TipTap führt focus() schon beim Verketten aus und holte den Fokus aus dem Linkfeld zurück.
    if (command === "link") {
        toggleLinkPanel(root, true);
        return;
    }
    const chain = editor.chain().focus();
    switch (command) {
        case "bold": chain.toggleBold().run(); break;
        case "italic": chain.toggleItalic().run(); break;
        case "underline": chain.toggleUnderline().run(); break;
        case "bulletList": chain.toggleBulletList().run(); break;
        case "orderedList": chain.toggleOrderedList().run(); break;
        case "unlink": chain.extendMarkRange("link").unsetLink().run(); break;
        case "undo": chain.undo().run(); break;
        case "redo": chain.redo().run(); break;
        default: break;
    }
}

/** @param {HTMLElement} root */
async function mount(root) {
    if (root.dataset.richTextMounted) return;
    root.dataset.richTextMounted = "1";
    const input = root.querySelector("[data-rich-text-value]");
    const surface = root.querySelector("[data-rich-text-surface]");
    if (!(input instanceof HTMLInputElement) || !(surface instanceof HTMLElement)) return;

    const create = await loadFactory();
    if (!root.isConnected) return;
    surface.replaceChildren();
    const editor = create(root, input, surface);
    editors.set(root, editor);
    editor.on("update", () => sync(root, editor, input));
    editor.on("selectionUpdate", () => refreshToolbar(root, editor));
    editor.on("transaction", () => refreshToolbar(root, editor));
    refreshToolbar(root, editor);

    root.addEventListener(INSERT_EVENT, (event) => {
        const detail = /** @type {CustomEvent<{ html?: string, text?: string }>} */ (event).detail ?? {};
        if (typeof detail.html === "string" && detail.html !== "") {
            editor.chain().focus().insertContent(detail.html).run();
        } else if (typeof detail.text === "string" && detail.text !== "") {
            editor.chain().focus().insertContent({ type: "text", text: detail.text }).run();
        }
    });
}

/** @param {ParentNode} scope */
function mountAll(scope) {
    scope.querySelectorAll(ROOT).forEach((root) => {
        if (root instanceof HTMLElement) void mount(root);
    });
}

document.addEventListener("click", (event) => {
    const target = event.target instanceof Element ? event.target : null;
    const root = target?.closest(ROOT);
    if (!(root instanceof HTMLElement)) return;
    const button = target?.closest("[data-rich-text-command], [data-rich-text-link-apply], [data-rich-text-link-cancel]");
    if (!(button instanceof HTMLButtonElement)) return;
    event.preventDefault();
    if (button.dataset.richTextCommand) runCommand(root, button.dataset.richTextCommand);
    else if (button.hasAttribute("data-rich-text-link-apply")) applyLink(root);
    else toggleLinkPanel(root, false);
});

// Enter im Linkfeld setzt den Link, statt das umgebende Formular abzusenden.
document.addEventListener("keydown", (event) => {
    const field = event.target instanceof HTMLInputElement && event.target.matches("[data-rich-text-link-input]") ? event.target : null;
    const root = field?.closest(ROOT);
    if (!field || !(root instanceof HTMLElement)) return;
    if (event.key === "Enter") {
        event.preventDefault();
        applyLink(root);
    } else if (event.key === "Escape") {
        event.preventDefault();
        event.stopPropagation();
        toggleLinkPanel(root, false);
    }
});

document.addEventListener("change", (event) => {
    const select = event.target instanceof HTMLSelectElement && event.target.matches("[data-rich-text-insert]") ? event.target : null;
    const root = select?.closest(ROOT);
    if (!select || !(root instanceof HTMLElement) || select.value === "") return;
    const value = select.value;
    select.value = "";
    root.dispatchEvent(new CustomEvent(INSERT_EVENT, { detail: { text: value } }));
});

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => mountAll(document));
} else {
    mountAll(document);
}

// Dialoge kommen per AJAX in den Modal-Host; beim Entfernen gibt der Editor seine Ressourcen frei.
if (typeof MutationObserver !== "undefined") {
    new MutationObserver((records) => {
        for (const record of records) {
            for (const node of Array.from(record.addedNodes)) {
                if (!(node instanceof Element)) continue;
                if (node.matches(ROOT) && node instanceof HTMLElement) void mount(node);
                mountAll(node);
            }
            for (const node of Array.from(record.removedNodes)) {
                if (!(node instanceof Element)) continue;
                [node, ...Array.from(node.querySelectorAll(ROOT))].forEach((root) => {
                    if (!(root instanceof HTMLElement) || root.isConnected) return;
                    editors.get(root)?.destroy();
                    editors.delete(root);
                });
            }
        }
    }).observe(document.body ?? document.documentElement, { childList: true, subtree: true });
}
