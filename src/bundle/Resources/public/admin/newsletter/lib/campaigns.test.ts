import assert from 'node:assert/strict';
import { test } from 'node:test';

import { campaignActions, campaignBody, campaignFormProblems, campaignTag, campaignsOfSite, canRetry, isoFromSeconds, moveItem, nameMatches, progress } from './campaigns';
import { listsOfSite } from './lists';
import { siteFilterOptions } from './sites';
import { percent } from './stats';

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
