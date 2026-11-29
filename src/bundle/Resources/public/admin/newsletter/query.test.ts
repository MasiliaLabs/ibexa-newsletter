import assert from 'node:assert/strict';
import { test } from 'node:test';

import { MAX_IMPORT_BYTES, canResend, exportUrl, fileProblem, importBody, isIdentifier, listFormProblems, pageAfterRemoval, slugify, subscriberDataUrl, subscribersQuery, tagStatus } from './query';

const none = { query: '', list: '', status: '' as const };

test('a page of subscribers is asked for with the filters that are set, and no empty one', () => {
    assert.equal(subscribersQuery(none, 1, 25), 'page=1&limit=25');
    assert.equal(subscribersQuery({ query: '  ada ', list: 'fr', status: 'pending' }, 3, 50), 'list=fr&status=pending&q=ada&page=3&limit=50');
    assert.equal(subscribersQuery(none, 0, 25), 'page=1&limit=25', 'pages count from 1');
});

test('what is typed is encoded, so that it cannot add a parameter', () => {
    assert.equal(subscribersQuery({ query: 'a&status=rejected', list: '', status: '' }, 1, 10), 'q=a%26status%3Drejected&page=1&limit=10');
});

test('the export is the same filters without a page, and a bare address when there are none', () => {
    assert.equal(exportUrl('/admin/api/masilia/newsletter', none), '/admin/api/masilia/newsletter/subscribers/export');
    assert.equal(exportUrl('/api', { query: 'x', list: 'fr', status: 'confirmed' }), '/api/subscribers/export?list=fr&status=confirmed&q=x');
});

test('the data of a person is at the address of their number under the base of the API', () => {
    assert.equal(subscriberDataUrl('/admin/api/masilia/newsletter', 42), '/admin/api/masilia/newsletter/subscribers/42/data');
});

test('a status is drawn as waiting, in or out', () => {
    assert.equal(tagStatus('confirmed'), 'active');
    assert.equal(tagStatus('pending'), 'draft');
    assert.equal(tagStatus('unsubscribed'), 'disabled');
    assert.equal(tagStatus('rejected'), 'disabled');
});

test('only a pending subscriber can be asked to confirm again', () => {
    assert.deepEqual((['pending', 'confirmed', 'unsubscribed', 'rejected'] as const).filter(canResend), ['pending']);
});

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

test('an import is a preview unless it is asked to write, and the attestation counts only when it writes', () => {
    assert.deepEqual(importBody('a', 'fr', false, true), { csv: 'a', list: 'fr', preview: true, attested: false });
    assert.deepEqual(importBody('a', 'fr', true, true), { csv: 'a', list: 'fr', preview: false, attested: true });
    assert.deepEqual(importBody('a', 'fr', true, false), { csv: 'a', list: 'fr', preview: false, attested: false });
});

test('a file that is empty or too big is told so before it is sent', () => {
    assert.equal(fileProblem({ size: 0, name: 'a.csv' }), 'empty');
    assert.equal(fileProblem({ size: MAX_IMPORT_BYTES + 1, name: 'a.csv' }), 'too_big');
    assert.equal(fileProblem({ size: MAX_IMPORT_BYTES, name: 'a.csv' }), null);
});

test('after the last row of a page is deleted, the page before is shown', () => {
    assert.equal(pageAfterRemoval(3, 1), 2);
    assert.equal(pageAfterRemoval(1, 1), 1);
    assert.equal(pageAfterRemoval(3, 10), 3);
});
