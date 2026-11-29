import type { Filters, Status } from './types';

/** What the server refuses above this (the same limit as the importer: it is said before the file is sent). */
export const MAX_IMPORT_BYTES = 2_000_000;

/** The identifier of a list: lower case, digits, "-" and "_", 64 at most, starting with a letter or a digit (the server checks the same). */
const IDENTIFIER = /^[a-z0-9][a-z0-9_-]{0,63}$/;

function params(filters: Filters): URLSearchParams {
    const search = new URLSearchParams();
    if (filters.list !== '') {
        search.set('list', filters.list);
    }
    if (filters.status !== '') {
        search.set('status', filters.status);
    }
    if (filters.query.trim() !== '') {
        search.set('q', filters.query.trim());
    }

    return search;
}

/** The query string of a page of subscribers under the filters (pages count from 1, as the API does). */
export function subscribersQuery(filters: Filters, page: number, limit: number): string {
    const search = params(filters);
    search.set('page', String(Math.max(1, page)));
    search.set('limit', String(limit));

    return search.toString();
}

/** The address of the export of what the filters show: a link, so that the browser downloads the file. */
export function exportUrl(base: string, filters: Filters): string {
    const query = params(filters).toString();

    return `${base}/subscribers/export${query === '' ? '' : `?${query}`}`;
}

/** The address of the data kept about a person (the right of access): a JSON file, which needs the policy of the export. */
export function subscriberDataUrl(base: string, id: number): string {
    return `${base}/subscribers/${id}/data`;
}

/** How a status is drawn: the admin's three tags (a person that is waiting, one that is in, one that is out). */
export function tagStatus(status: Status): 'draft' | 'active' | 'disabled' {
    switch (status) {
        case 'confirmed':
            return 'active';
        case 'pending':
            return 'draft';
        default:
            return 'disabled';
    }
}

/** Only a person that has not confirmed is asked again. */
export function canResend(status: Status): boolean {
    return status === 'pending';
}

/** A suggestion of an identifier for a list, from its name: "Newsletter Française" gives "newsletter-francaise". */
export function slugify(name: string): string {
    return name
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 64)
        .replace(/-+$/g, '');
}

export function isIdentifier(identifier: string): boolean {
    return IDENTIFIER.test(identifier);
}

export interface ListFormProblems {
    identifier?: 'invalid';
    name?: 'empty' | 'long';
}

/** What is wrong with a list form before it is sent (the server checks again): a key for each field, to be turned into a text. */
export function listFormProblems(identifier: string, name: string, identifierFixed: boolean): ListFormProblems {
    const problems: ListFormProblems = {};
    if (!identifierFixed && !isIdentifier(identifier.trim())) {
        problems.identifier = 'invalid';
    }
    if (name.trim() === '') {
        problems.name = 'empty';
    } else if (name.trim().length > 255) {
        problems.name = 'long';
    }

    return problems;
}

/** The body of a call that reads (a preview) or writes (an import) a CSV. */
export function importBody(csv: string, list: string, write: boolean, attested: boolean): { csv: string; list: string; preview: boolean; attested: boolean } {
    return { csv, list, preview: !write, attested: write && attested };
}

/** Whether a file can be sent: it says why not, as a key (too big, or not a text of CSV). */
export function fileProblem(file: { size: number; name: string }): 'too_big' | 'empty' | null {
    if (file.size === 0) {
        return 'empty';
    }

    return file.size > MAX_IMPORT_BYTES ? 'too_big' : null;
}

/** How many pages a change leaves: after the last row of the last page is deleted, the page before is the one to show. */
export function pageAfterRemoval(page: number, itemsOnPage: number): number {
    return itemsOnPage <= 1 ? Math.max(1, page - 1) : page;
}
