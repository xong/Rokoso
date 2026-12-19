<?php

declare(strict_types=1);

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 */
// Only third-party packages: `importmap:install` downloads them to assets/vendor, app:js:build bundles them
// (aliases from this list) together with assets/app.js into one file.
return [
    '@hotwired/stimulus' => [
        'version' => '3.2.2',
    ],
    '@hotwired/turbo' => [
        'version' => '8.0.23',
    ],
    // WYSIWYG editor for forum posts (TipTap, MIT) and its dependencies
    '@tiptap/core' => [
        'version' => '3.35.3',
    ],
    '@tiptap/core/jsx-runtime' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-blockquote' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-bold' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-code' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-code-block' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-document' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-hard-break' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-heading' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-horizontal-rule' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-image' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-italic' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-link' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-list' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-paragraph' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-strike' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-text' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extension-underline' => [
        'version' => '3.35.3',
    ],
    '@tiptap/extensions' => [
        'version' => '3.35.3',
    ],
    '@tiptap/markdown' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/commands' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/dropcursor' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/gapcursor' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/history' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/keymap' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/model' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/schema-list' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/state' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/transform' => [
        'version' => '3.35.3',
    ],
    '@tiptap/pm/view' => [
        'version' => '3.35.3',
    ],
    '@tiptap/starter-kit' => [
        'version' => '3.35.3',
    ],
    'linkifyjs' => [
        'version' => '4.4.0',
    ],
    'marked' => [
        'version' => '17.0.6',
    ],
    'orderedmap' => [
        'version' => '2.1.1',
    ],
    'prosemirror-commands' => [
        'version' => '1.7.2',
    ],
    'prosemirror-dropcursor' => [
        'version' => '1.8.4',
    ],
    'prosemirror-gapcursor' => [
        'version' => '1.4.1',
    ],
    'prosemirror-history' => [
        'version' => '1.5.3',
    ],
    'prosemirror-keymap' => [
        'version' => '1.2.3',
    ],
    'prosemirror-model' => [
        'version' => '1.25.1',
    ],
    'prosemirror-schema-list' => [
        'version' => '1.6.1',
    ],
    'prosemirror-state' => [
        'version' => '1.4.4',
    ],
    'prosemirror-transform' => [
        'version' => '1.10.4',
    ],
    'prosemirror-view' => [
        'version' => '1.44.4',
    ],
    'rope-sequence' => [
        'version' => '1.3.4',
    ],
    'w3c-keyname' => [
        'version' => '2.2.8',
    ],
];
