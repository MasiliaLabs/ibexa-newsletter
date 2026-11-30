import type { SiteGroup } from '../types/lists';

/** The identifier of a list: lower case, digits, "-" and "_", 64 at most, starting with a letter or a digit (the server checks the same). */
const IDENTIFIER = /^[a-z0-9][a-z0-9_-]{0,63}$/;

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

/** Whether two sets of siteaccesses are not the same (the order does not matter). */
export function sitesChanged(before: readonly string[], after: readonly string[]): boolean {
    return before.length !== after.length || [...before].sort().join('\n') !== [...after].sort().join('\n');
}

/** The lists of a site (all of them for no site): the ones that one of its siteaccesses has. */
export function listsOfSite<T extends { siteaccesses: readonly string[] }>(lists: readonly T[], groups: readonly SiteGroup[], site: string): T[] {
    if (site === '') {
        return [...lists];
    }
    const held = groups.find((group) => group.site === site)?.siteaccesses ?? [];

    return lists.filter((list) => list.siteaccesses.some((name) => held.includes(name)));
}
