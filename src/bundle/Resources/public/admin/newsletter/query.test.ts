import assert from 'node:assert/strict';
import { test } from 'node:test';

import { MAX_IMPORT_BYTES, barHeights, campaignActions, campaignBody, campaignsOfSite, campaignFormProblems, campaignTag, canResend, canRetry, exportUrl, fileProblem, importBody, isIdentifier, isoFromSeconds, listFormProblems, listsOfSite, moveItem, nameMatches, pageAfterRemoval, parseAddresses, percent, progress, siteFilterOptions, siteName, siteOptions, sitesChanged, slugify, statsCsvUrl, subscriberDataUrl, subscribersQuery, tagStatus } from './query';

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


const counts = { pending: 0, sending: 0, sent: 0, failed: 0, skipped: 0 };

test('a campaign is drawn as waiting, going out or done, or stopped', () => {
    assert.equal(campaignTag('draft'), 'draft');
    assert.equal(campaignTag('scheduled'), 'draft');
    assert.equal(campaignTag('sending'), 'active');
    assert.equal(campaignTag('sent'), 'active');
    assert.equal(campaignTag('cancelled'), 'disabled');
});

test('the progress counts what is over, and says nothing for a campaign without mails', () => {
    assert.deepEqual(progress(counts), { done: 0, total: 0, percent: 0 });
    assert.deepEqual(progress({ pending: 5, sending: 1, sent: 3, failed: 1, skipped: 0 }), { done: 4, total: 10, percent: 40 });
    assert.equal(progress({ ...counts, sent: 3 }).percent, 100);
});

test('the mails that failed can be tried again only for a campaign that went out', () => {
    assert.equal(canRetry('sent', { ...counts, failed: 1 }), true);
    assert.equal(canRetry('sending', { ...counts, sending: 2 }), true, 'a mail a dead worker left half done');
    assert.equal(canRetry('sent', { ...counts, sent: 9 }), false);
    assert.equal(canRetry('draft', { ...counts, failed: 1 }), false);
    assert.equal(canRetry('cancelled', { ...counts, failed: 1 }), false);
});

test('what can be done to a campaign depends on where it is', () => {
    assert.deepEqual(campaignActions('draft'), { edit: true, send: true, schedule: true, unschedule: false, cancel: false, remove: true });
    assert.deepEqual(campaignActions('scheduled'), { edit: true, send: true, schedule: true, unschedule: true, cancel: true, remove: true });
    assert.deepEqual(campaignActions('sending'), { edit: false, send: false, schedule: false, unschedule: false, cancel: true, remove: false });
    assert.deepEqual(campaignActions('sent'), { edit: false, send: false, schedule: false, unschedule: false, cancel: false, remove: false });
    assert.deepEqual(campaignActions('cancelled'), { edit: false, send: false, schedule: false, unschedule: false, cancel: false, remove: true });
});

test('the addresses of a box are split on any separator, once each, in lower case', () => {
    assert.deepEqual(parseAddresses('A@x.org, b@x.org;\n a@X.org  c@x.org'), ['a@x.org', 'b@x.org', 'c@x.org']);
    assert.deepEqual(parseAddresses('  \n '), []);
});

test('the form of a campaign says what is wrong with each field', () => {
    assert.deepEqual(campaignFormProblems({ name: 'May', subject: 'S', list: 'fr', siteaccess: 'site', intro: '' }), {});
    assert.deepEqual(campaignFormProblems({ name: ' ', subject: '', list: '', siteaccess: '', intro: 'x'.repeat(5001) }), { name: 'name', subject: 'subject', list: 'list', siteaccess: 'siteaccess', intro: 'intro' });
});

test('the body of the form carries the numbers of the contents, trimmed', () => {
    assert.deepEqual(campaignBody({ name: ' May ', subject: ' S ', preheader: ' ', list: 'fr', siteaccess: 'site', template: ' ', track: true, intro: ' Hello ', contents: [{ id: 3, name: 'A' }, { id: 9, name: 'B' }] }), {
        name: 'May', subject: 'S', preheader: '', list: 'fr', siteaccess: 'site', template: '', track: true, intro: 'Hello', contents: [3, 9],
    });
});

test('a moment goes to the server as ISO text, and the typed name must be the name', () => {
    assert.equal(isoFromSeconds(0), '1970-01-01T00:00:00.000Z');
    assert.equal(nameMatches(' May 2026 ', 'May 2026'), true);
    assert.equal(nameMatches('may 2026', 'May 2026'), false);
});

test('an item moves one place up or down and stays where it is at the ends', () => {
    assert.deepEqual(moveItem(['a', 'b', 'c'], 1, -1), ['b', 'a', 'c']);
    assert.deepEqual(moveItem(['a', 'b', 'c'], 1, 1), ['a', 'c', 'b']);
    assert.deepEqual(moveItem(['a', 'b', 'c'], 0, -1), ['a', 'b', 'c']);
    assert.deepEqual(moveItem(['a', 'b', 'c'], 2, 1), ['a', 'b', 'c']);
    assert.deepEqual(moveItem(['a'], 5, 1), ['a']);
});

test('the bars are in percent of the tallest, and a flat chart has no height', () => {
    assert.deepEqual(barHeights([0, 5, 10, 2]), [0, 50, 100, 20]);
    assert.deepEqual(barHeights([0, 0, 0]), [0, 0, 0]);
    assert.deepEqual(barHeights([]), []);
});

test('a rate is written without a useless decimal, and the csv has its address', () => {
    assert.equal(percent(37.5), '37.5 %');
    assert.equal(percent(12), '12 %');
    assert.equal(percent(0), '0 %');
    assert.equal(statsCsvUrl('/admin/api/masilia/newsletter', 4), '/admin/api/masilia/newsletter/campaigns/4/stats.csv');
});

test('the sites picker lists each siteaccess under its site and writes a plain siteaccess once', () => {
    const groups = [{ site: 'imal', name: 'IMAL Initiative', siteaccesses: ['site', 'site_fr'] }, { site: 'africa', name: 'africa', siteaccesses: ['africa'] }];

    assert.deepEqual(siteOptions(groups), [
        { value: 'site', label: 'IMAL Initiative · site' },
        { value: 'site_fr', label: 'IMAL Initiative · site_fr' },
        { value: 'africa', label: 'africa' },
    ]);
    assert.equal(siteName(groups, 'site_fr'), 'IMAL Initiative');
    assert.equal(siteName(groups, 'unknown'), 'unknown');
});

test('two sets of siteaccesses differ only by what they hold, not by their order', () => {
    assert.equal(sitesChanged(['a', 'b'], ['b', 'a']), false);
    assert.equal(sitesChanged(['a'], ['a', 'b']), true);
    assert.equal(sitesChanged([], []), false);
});

test('the campaigns and the lists of a site are the ones its siteaccesses hold', () => {
    const groups = [{ site: 'imal', name: 'IMAL', siteaccesses: ['site', 'site_fr'] }, { site: 'africa', name: 'africa', siteaccesses: ['africa'] }];
    const campaigns = [{ id: 1, siteaccess: 'site_fr' }, { id: 2, siteaccess: 'africa' }];
    const lists = [{ id: 'imal', siteaccesses: ['site', 'site_fr'] }, { id: 'africa', siteaccesses: ['africa'] }, { id: 'orphan', siteaccesses: [] as string[] }];

    assert.deepEqual(campaignsOfSite(campaigns, groups, 'imal').map((c) => c.id), [1]);
    assert.deepEqual(campaignsOfSite(campaigns, groups, '').map((c) => c.id), [1, 2]);
    assert.deepEqual(campaignsOfSite(campaigns, groups, 'nope'), []);
    assert.deepEqual(listsOfSite(lists, groups, 'africa').map((l) => l.id), ['africa']);
    assert.deepEqual(listsOfSite(lists, groups, '').map((l) => l.id), ['imal', 'africa', 'orphan'], 'with no filter even a list no site has is shown');
    assert.deepEqual(siteFilterOptions(groups), [{ value: 'imal', label: 'IMAL' }, { value: 'africa', label: 'africa' }]);
});
