import type { Counts } from './subscribers';

export interface ListDto {
    identifier: string;
    name: string;
    description: string | null;
    /** The sites (siteaccesses) whose list it is */
    siteaccesses: string[];
    counts: Counts;
}

/** A site, with the siteaccesses (languages) under it that the newsletter knows */
export interface SiteGroup {
    site: string;
    name: string;
    siteaccesses: string[];
}

export interface ListsData {
    /** The sites a list can be given to */
    sites: SiteGroup[];
    canManage: boolean;
    canExport: boolean;
    canSend: boolean;
    items: ListDto[];
}
