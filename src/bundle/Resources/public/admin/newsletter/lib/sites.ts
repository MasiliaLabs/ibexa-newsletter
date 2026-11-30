import type { SiteGroup } from '../types/lists';

/** The choices of the sites picker: each siteaccess under its site, written "Site · siteaccess" (a site that is only its own siteaccess is written once). */
export function siteOptions(groups: readonly SiteGroup[]): { value: string; label: string }[] {
    return groups.flatMap((group) => group.siteaccesses.map((name) => ({ value: name, label: group.name === name ? name : `${group.name} · ${name}` })));
}

/** The name of the site a siteaccess is under, for a column or a filter (the siteaccess itself when no group holds it). */
export function siteName(groups: readonly SiteGroup[], siteaccess: string): string {
    return groups.find((group) => group.siteaccesses.includes(siteaccess))?.name ?? siteaccess;
}

/** The choices of a site filter: one per site (not per language). */
export function siteFilterOptions(groups: readonly SiteGroup[]): { value: string; label: string }[] {
    return groups.map((group) => ({ value: group.site, label: group.name }));
}
