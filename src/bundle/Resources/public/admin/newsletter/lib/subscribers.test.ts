import assert from 'node:assert/strict';
import { test } from 'node:test';

import { canResend, exportUrl, pageAfterRemoval, subscriberDataUrl, subscribersQuery, tagStatus } from './subscribers';

const none = { query: '', site: '', list: '', status: '' as const };

test('a page of subscribers is asked for with the filters that are set, and no empty one', () => {
    assert.equal(subscribersQuery(none, 1, 25), 'page=1&limit=25');
    assert.equal(subscribersQuery({ query: '  ada ', site: 'imal', list: 'fr', status: 'pending' }, 3, 50), 'site=imal&list=fr&status=pending&q=ada&page=3&limit=50');
    assert.equal(subscribersQuery(none, 0, 25), 'page=1&limit=25', 'pages count from 1');
});

test('what is typed is encoded, so that it cannot add a parameter', () => {
    assert.equal(subscribersQuery({ query: 'a&status=rejected', site: '', list: '', status: '' }, 1, 10), 'q=a%26status%3Drejected&page=1&limit=10');
});

test('the export is the same filters without a page, and a bare address when there are none', () => {
    assert.equal(exportUrl('/admin/api/masilia/newsletter', none), '/admin/api/masilia/newsletter/subscribers/export');
    assert.equal(exportUrl('/api', { query: 'x', site: '', list: 'fr', status: 'confirmed' }), '/api/subscribers/export?list=fr&status=confirmed&q=x');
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

test('after the last row of a page is deleted, the page before is shown', () => {
    assert.equal(pageAfterRemoval(3, 1), 2);
    assert.equal(pageAfterRemoval(1, 1), 1);
    assert.equal(pageAfterRemoval(3, 10), 3);
});
