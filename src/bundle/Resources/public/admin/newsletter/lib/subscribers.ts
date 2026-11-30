import type { Filters, Status } from '../types/subscribers';

function params(filters: Filters): URLSearchParams {
    const search = new URLSearchParams();
    if (filters.site !== '') {
        search.set('site', filters.site);
    }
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

/** How many pages a change leaves: after the last row of the last page is deleted, the page before is the one to show. */
export function pageAfterRemoval(page: number, itemsOnPage: number): number {
    return itemsOnPage <= 1 ? Math.max(1, page - 1) : page;
}
