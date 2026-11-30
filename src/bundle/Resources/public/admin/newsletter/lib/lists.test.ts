import assert from 'node:assert/strict';
import { test } from 'node:test';

import { isIdentifier, listFormProblems, sitesChanged, slugify } from './lists';

test('the identifier suggested for a list is one the server accepts', () => {
    assert.equal(slugify('Newsletter Française'), 'newsletter-francaise');
    assert.equal(slugify('  --Weekly & Co!  '), 'weekly-co');
    assert.equal(slugify(''), '');
    for (const name of ['Newsletter Française', 'Weekly & Co', 'A'.repeat(100), 'été 2026']) {
        assert.ok(isIdentifier(slugify(name)), name);
    }
    assert.equal(slugify('A'.repeat(100)).length, 64);
});

test('an identifier follows the rule of the server', () => {
    for (const good of ['fr', 'a', '0day', 'news_letter-2', 'a'.repeat(64)]) {
        assert.ok(isIdentifier(good), good);
    }
    for (const bad of ['', 'Fr', '-fr', '_fr', 'f r', 'é', 'a'.repeat(65)]) {
        assert.ok(!isIdentifier(bad), bad);
    }
});

test('a list form says what is wrong, and an existing list keeps its identifier without being checked', () => {
    assert.deepEqual(listFormProblems('fr', 'FR', false), {});
    assert.deepEqual(listFormProblems('Not valid', '', false), { identifier: 'invalid', name: 'empty' });
    assert.deepEqual(listFormProblems('x', 'x'.repeat(256), false), { name: 'long' });
    assert.deepEqual(listFormProblems('Legacy ID', 'Old', true), {});
});

test('two sets of siteaccesses differ only by what they hold, not by their order', () => {
    assert.equal(sitesChanged(['a', 'b'], ['b', 'a']), false);
    assert.equal(sitesChanged(['a'], ['a', 'b']), true);
    assert.equal(sitesChanged([], []), false);
});
