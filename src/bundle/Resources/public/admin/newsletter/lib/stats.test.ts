import assert from 'node:assert/strict';
import { test } from 'node:test';

import { barHeights, percent, statsCsvUrl } from './stats';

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
