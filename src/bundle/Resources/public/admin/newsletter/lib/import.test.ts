import assert from 'node:assert/strict';
import { test } from 'node:test';

import { MAX_IMPORT_BYTES, fileProblem, importBody, parseAddresses } from './import';

const none = { query: '', site: '', list: '', status: '' as const };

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

test('the addresses of a box are split on any separator, once each, in lower case', () => {
    assert.deepEqual(parseAddresses('A@x.org, b@x.org;\n a@X.org  c@x.org'), ['a@x.org', 'b@x.org', 'c@x.org']);
    assert.deepEqual(parseAddresses('  \n '), []);
});
