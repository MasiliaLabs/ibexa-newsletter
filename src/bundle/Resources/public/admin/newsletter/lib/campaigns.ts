import type { CampaignForm, CampaignStatus, DeliveryCounts } from '../types/campaigns';
import type { SiteGroup } from '../types/lists';

import { percent } from './stats';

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

/** The campaigns of a site (all of them for no site): a campaign belongs to the site that holds its siteaccess. */
export function campaignsOfSite<T extends { siteaccess: string }>(campaigns: readonly T[], groups: readonly SiteGroup[], site: string): T[] {
    if (site === '') {
        return [...campaigns];
    }
    const held = groups.find((group) => group.site === site)?.siteaccesses ?? [];

    return campaigns.filter((campaign) => held.includes(campaign.siteaccess));
}
