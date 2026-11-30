import assert from 'node:assert/strict';
import { test } from 'node:test';

import { siteName, siteOptions } from './sites';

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
