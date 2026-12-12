/*
 * Farbschema der Seite (data-theme am <html>, dazu meta color-scheme für Formularelemente und Bildlaufleisten).
 * Turbo tauscht beim Seitenwechsel nur <body> und <head>, nicht die Attribute von <html>:
 * deshalb nach jedem Rendern das Schema aus dem neuen meta color-scheme übernehmen
 * (öffentliche Seiten und App können unterschiedliche Schemata haben).
 */
export function applyTheme(theme) {
    const root = document.documentElement;
    root.dataset.theme = theme;
    const meta = document.querySelector('meta[name="color-scheme"]');
    if (meta) {
        meta.content = theme === 'system' ? 'light dark' : theme;
    }
}

document.addEventListener('turbo:render', () => {
    const content = document.querySelector('meta[name="color-scheme"]')?.content;
    if (!content) {
        return;
    }
    const theme = content === 'light dark' ? 'system' : content;
    if (document.documentElement.dataset.theme !== theme) {
        document.documentElement.dataset.theme = theme;
    }
});
