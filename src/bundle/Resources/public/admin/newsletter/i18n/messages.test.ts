import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import { DEFAULTS } from './messages';

const root = fileURLToPath(new URL('../', import.meta.url));
const translations = fileURLToPath(new URL('../../../../translations/', import.meta.url));

/** Every component of the page, in whatever folder of it. */
function componentsIn(folder: string): string[] {
    return readdirSync(folder).flatMap((name) => {
        const path = `${folder}${name}`;

        return statSync(path).isDirectory() ? componentsIn(`${path}/`) : name.endsWith('.tsx') ? [path] : [];
    });
}

function keysOf(language: string): string[] {
    const xml = readFileSync(`${translations}masilia_ibexa_newsletter.${language}.xlf`, 'utf8');

    return [...xml.matchAll(/<trans-unit id="([^"]+)"/g)].map((match) => match[1]);
}

test('every text of the page has a translation file entry in English and in French, and nothing else is in them', () => {
    const keys = Object.keys(DEFAULTS).sort();

    assert.deepEqual(keysOf('en').sort(), keys);
    assert.deepEqual(keysOf('fr').sort(), keys);
});

test('every key that a component asks for exists', () => {
    const asked = new Set<string>();
    const components = componentsIn(root);
    assert.ok(components.length > 10, 'the components are found');
    for (const file of components) {
        const source = readFileSync(file, 'utf8');
        for (const match of source.matchAll(/\bt\(\s*'([a-z_.]+)'/g)) {
            asked.add(match[1]);
        }
        // A key that is built (`status.${status}`) is checked through its parts: every status and source has one.
        for (const match of source.matchAll(/\bt\(\s*`([a-z_.]+)\.\$\{/g)) {
            assert.ok(Object.keys(DEFAULTS).some((key) => key.startsWith(`${match[1]}.`)), `no key starts with ${match[1]}.`);
        }
    }

    assert.deepEqual([...asked].filter((key) => !(key in DEFAULTS)), []);
});

test('the English text of the file is the default of the script', () => {
    const xml = readFileSync(`${translations}masilia_ibexa_newsletter.en.xlf`, 'utf8');
    const decode = (text: string): string => text.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');

    for (const match of xml.matchAll(/<trans-unit id="([^"]+)"[^>]*>\s*<source>([^<]*)<\/source>/g)) {
        assert.equal(decode(match[2]), DEFAULTS[match[1]], match[1]);
    }
});

test('a text that shows a name or an address says where it goes, in both languages', () => {
    for (const language of ['en', 'fr']) {
        const xml = readFileSync(`${translations}masilia_ibexa_newsletter.${language}.xlf`, 'utf8');
        for (const key of ['action.edit', 'action.delete', 'delete.text', 'import.summary']) {
            const target = new RegExp(`id="${key}"[^>]*>\\s*<source>[^<]*</source>\\s*<target>([^<]*)</target>`).exec(xml)?.[1] ?? '';
            assert.match(target, /%\w+%/, `${language}:${key}`);
        }
    }
});
