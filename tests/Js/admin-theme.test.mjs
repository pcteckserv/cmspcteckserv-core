import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
import {runInNewContext} from 'node:vm';
import test from 'node:test';

const source = (await readFile(new URL('../../resources/views/admin/partials/theme-init.blade.php', import.meta.url), 'utf8')).replace(/^<script>\s*|\s*<\/script>\s*$/g, '');
function page(saved = null, dark = false, unavailable = false) {
    const attrs = {}, documentEvents = {}, windowEvents = {}, buttons = ['light', 'dark', 'system'].map(value => ({dataset: {cmsThemeChoice: value}, selected: false, pressed: '', classList: {toggle() {}}, setAttribute(name, value) { this.pressed = value; }}));
    for (const button of buttons) button.classList.toggle = (_, value) => { button.selected = value; };
    const media = {matches: dark, addEventListener(_, callback) { this.changed = callback; }};
    let stored = saved;
    const document = {documentElement: {setAttribute(name, value) { attrs[name] = value; }}, querySelectorAll: () => buttons, addEventListener(name, callback) { documentEvents[name] = callback; }};
    const window = {matchMedia: () => media, addEventListener(name, callback) { windowEvents[name] = callback; }};
    const localStorage = {getItem() { if (unavailable) throw Error('Unavailable'); return stored; }, setItem(_, value) { if (unavailable) throw Error('Unavailable'); stored = value; }};
    runInNewContext(source, {document, window, localStorage});
    return {attrs, buttons, stored: () => stored, choose(value) { const button = buttons.find(b => b.dataset.cmsThemeChoice === value); documentEvents.click({target: {closest: () => button}}); }, system(dark) { media.matches = dark; media.changed(); }, storage(event) { windowEvents.storage(event); }};
}
test('aplica a preferência antes da apresentação e conserva a seleção', () => {
    const p = page('dark', false);
    assert.equal(p.attrs['data-bs-theme'], 'dark');
    p.choose('light');
    assert.equal(p.stored(), 'light');
    assert.equal(p.attrs['data-bs-theme'], 'light');
    assert.equal(p.buttons[0].pressed, 'true');
    assert.equal(p.buttons.filter(b => b.selected).length, 1);
    assert.equal(page(p.stored()).attrs['data-bs-theme'], 'light');
});
test('Sistema acompanha mudanças do dispositivo sem substituir uma escolha manual', () => {
    const p = page(null, true);
    assert.equal(p.attrs['data-bs-theme'], 'dark');
    p.system(false);
    assert.equal(p.attrs['data-bs-theme'], 'light');
    p.choose('dark');
    p.system(false);
    assert.equal(p.attrs['data-bs-theme'], 'dark');
    p.choose('system');
    assert.equal(p.attrs['data-bs-theme'], 'light');
});
test('preferências inválidas usam Sistema', () => {
    const p = page('<script>invalid</script>', true);
    assert.equal(p.attrs['data-cms-theme-preference'], 'system');
    assert.equal(p.attrs['data-bs-theme'], 'dark');
});
test('funciona quando o navegador não permite armazenamento', () => {
    const p = page(null, false, true);
    p.choose('dark');
    assert.equal(p.attrs['data-bs-theme'], 'dark');
});
test('sincroniza separadores e ignora outras chaves de armazenamento', () => {
    const p = page('light', true);
    p.storage({key: 'unrelated', newValue: 'dark'});
    assert.equal(p.attrs['data-bs-theme'], 'light');
    p.storage({key: 'cms-admin-theme', newValue: 'dark'});
    assert.equal(p.attrs['data-bs-theme'], 'dark');
    p.storage({key: null, newValue: null});
    assert.equal(p.attrs['data-cms-theme-preference'], 'system');
});
