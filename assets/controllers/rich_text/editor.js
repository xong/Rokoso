import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { Placeholder } from '@tiptap/extensions';
import { Markdown } from '@tiptap/markdown';

/*
 * TipTap für den formatierten Editor (rich_text_controller). Eigener Einstiegspunkt von app:js:build (build/editor.js):
 * Sie wird erst geladen, wenn eine Seite einen Editor hat.
 */
const WORD = /[\p{L}\p{N}]/u;

// Markdown-Zeichen im Text maskieren – aber "_" mitten im Wort nicht (Nutzernamen wie @max_m, Dateinamen)
function escapeMarkdown(text) {
    return text.replace(/[\\`*_[\]~]/g, (char, offset) => (
        char === '_' && WORD.test(text[offset - 1] ?? '') && WORD.test(text[offset + 1] ?? '') ? char : `\\${char}`
    ));
}

export function createEditor({ element, markdown, placeholder, attributes, handlers }) {
    const editor = new Editor({
        element,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                underline: false,
                link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
            }),
            Image,
            Placeholder.configure({ placeholder }),
            Markdown,
        ],
        content: markdown,
        contentType: 'markdown',
        editorProps: {
            attributes,
            handleKeyDown: (view, event) => handlers.keyDown(event),
            handlePaste: (view, event) => handlers.files(event.clipboardData),
            handleDrop: (view, event) => handlers.files(event.dataTransfer),
        },
        onUpdate: handlers.update,
        onTransaction: handlers.transaction,
        onBlur: handlers.blur,
    });
    editor.markdown.escapeMarkdownSyntax = escapeMarkdown;

    return editor;
}
