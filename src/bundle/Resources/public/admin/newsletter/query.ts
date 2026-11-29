import type { CampaignForm, CampaignStatus, DeliveryCounts, Filters, SiteGroup, Status } from './types';

/** What the server refuses above this (the same limit as the importer: it is said before the file is sent). */
export const MAX_IMPORT_BYTES = 2_000_000;

/** The identifier of a list: lower case, digits, "-" and "_", 64 at most, starting with a letter or a digit (the server checks the same). */
const IDENTIFIER = /^[a-z0-9][a-z0-9_-]{0,63}$/;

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

/** How a campaign's status is drawn: waiting to be sent, going out or done, or stopped. */
export function campaignTag(status: CampaignStatus): 'draft' | 'active' | 'disabled' {
    switch (status) {
        case 'sending':
        case 'sent':
            return 'active';
        case 'draft':
        case 'scheduled':
            return 'draft';
        default:
            return 'disabled';
    }
}

/** How far a campaign is: the mails that are over (sent, failed or skipped) of all of them; none when it has no mail yet. */
export function progress(counts: DeliveryCounts): { done: number; total: number; percent: number } {
    const total = counts.pending + counts.sending + counts.sent + counts.failed + counts.skipped;
    const done = counts.sent + counts.failed + counts.skipped;

    return { done, total, percent: total === 0 ? 0 : Math.floor((done * 100) / total) };
}

/** Whether the mails that failed can be tried again: the campaign went out (or is going out) and some failed. */
export function canRetry(status: CampaignStatus, counts: DeliveryCounts): boolean {
    return (status === 'sent' || status === 'sending') && counts.failed + counts.sending > 0;
}

/** What can be done to a campaign, from where it is. */
export function campaignActions(status: CampaignStatus): { edit: boolean; send: boolean; schedule: boolean; unschedule: boolean; cancel: boolean; remove: boolean } {
    const waiting = status === 'draft' || status === 'scheduled';

    return {
        edit: waiting,
        send: waiting,
        schedule: waiting,
        unschedule: status === 'scheduled',
        cancel: status === 'scheduled' || status === 'sending',
        remove: waiting || status === 'cancelled',
    };
}

/** The addresses typed in a box, separated by commas, semicolons, spaces or lines: each once, in lower case. */
export function parseAddresses(text: string): string[] {
    return [...new Set(text.split(/[\s,;]+/).map((address) => address.trim().toLowerCase()).filter((address) => address !== ''))];
}

/** A problem with a form of the campaign before it is sent (the server checks again): a key for each field. */
export function campaignFormProblems(form: { name: string; subject: string; list: string; siteaccess: string; intro: string }): Partial<Record<'name' | 'subject' | 'list' | 'siteaccess' | 'intro', string>> {
    const problems: Partial<Record<'name' | 'subject' | 'list' | 'siteaccess' | 'intro', string>> = {};
    if (form.name.trim() === '' || form.name.trim().length > 255) {
        problems.name = 'name';
    }
    if (form.subject.trim() === '' || form.subject.trim().length > 255) {
        problems.subject = 'subject';
    }
    if (form.list === '') {
        problems.list = 'list';
    }
    if (form.siteaccess === '') {
        problems.siteaccess = 'siteaccess';
    }
    if (form.intro.length > 5000) {
        problems.intro = 'intro';
    }

    return problems;
}

/** The body of the form for the server: the contents are their numbers. */
export function campaignBody(form: CampaignForm): Record<string, unknown> {
    return {
        name: form.name.trim(),
        subject: form.subject.trim(),
        preheader: form.preheader.trim(),
        list: form.list,
        siteaccess: form.siteaccess,
        template: form.template.trim(),
        track: form.track,
        intro: form.intro.trim(),
        contents: form.contents.map((content) => content.id),
    };
}

/** A moment in seconds since 1970 as the ISO text the server reads. */
export function isoFromSeconds(seconds: number): string {
    return new Date(seconds * 1000).toISOString();
}

/** Whether the typed name opens the sending of a big list: it must be the name of the campaign, as it is written. */
export function nameMatches(typed: string, name: string): boolean {
    return typed.trim() === name;
}

/** A list with one item moved up (-1) or down (+1); the same list when it cannot move. */
export function moveItem<T>(items: readonly T[], index: number, delta: -1 | 1): T[] {
    const target = index + delta;
    if (index < 0 || index >= items.length || target < 0 || target >= items.length) {
        return [...items];
    }
    const next = [...items];
    [next[index], next[target]] = [next[target], next[index]];

    return next;
}

/** The height of each bar of a chart, in percent of the tallest (nothing: a flat chart, not a division by zero). */
export function barHeights(values: readonly number[]): number[] {
    const max = Math.max(0, ...values);

    return values.map((value) => (max === 0 ? 0 : Math.round((value * 100) / max)));
}

/** A rate as text: "37.5 %", without a trailing ".0". */
export function percent(rate: number): string {
    return `${Number.isInteger(rate) ? rate.toFixed(0) : rate.toFixed(1)} %`;
}

/** The address of the CSV of a campaign's numbers. */
export function statsCsvUrl(base: string, id: number): string {
    return `${base}/campaigns/${id}/stats.csv`;
}

/** The ranges of days a list's growth can be looked at. */
export const GROWTH_RANGES = [7, 30, 90, 365] as const;

/** The choices of the sites picker: each siteaccess under its site, written "Site · siteaccess" (a site that is only its own siteaccess is written once). */
export function siteOptions(groups: readonly SiteGroup[]): { value: string; label: string }[] {
    return groups.flatMap((group) => group.siteaccesses.map((name) => ({ value: name, label: group.name === name ? name : `${group.name} · ${name}` })));
}

/** Whether two sets of siteaccesses are not the same (the order does not matter). */
export function sitesChanged(before: readonly string[], after: readonly string[]): boolean {
    return before.length !== after.length || [...before].sort().join('\n') !== [...after].sort().join('\n');
}

/** The name of the site a siteaccess is under, for a column or a filter (the siteaccess itself when no group holds it). */
export function siteName(groups: readonly SiteGroup[], siteaccess: string): string {
    return groups.find((group) => group.siteaccesses.includes(siteaccess))?.name ?? siteaccess;
}

/** The campaigns of a site (all of them for no site): a campaign belongs to the site that holds its siteaccess. */
export function campaignsOfSite<T extends { siteaccess: string }>(campaigns: readonly T[], groups: readonly SiteGroup[], site: string): T[] {
    if (site === '') {
        return [...campaigns];
    }
    const held = groups.find((group) => group.site === site)?.siteaccesses ?? [];

    return campaigns.filter((campaign) => held.includes(campaign.siteaccess));
}

/** The lists of a site (all of them for no site): the ones that one of its siteaccesses has. */
export function listsOfSite<T extends { siteaccesses: readonly string[] }>(lists: readonly T[], groups: readonly SiteGroup[], site: string): T[] {
    if (site === '') {
        return [...lists];
    }
    const held = groups.find((group) => group.site === site)?.siteaccesses ?? [];

    return lists.filter((list) => list.siteaccesses.some((name) => held.includes(name)));
}

/** The choices of a site filter: one per site (not per language). */
export function siteFilterOptions(groups: readonly SiteGroup[]): { value: string; label: string }[] {
    return groups.map((group) => ({ value: group.site, label: group.name }));
}
