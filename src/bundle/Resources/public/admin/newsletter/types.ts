export const STATUSES = ['pending', 'confirmed', 'unsubscribed', 'rejected'] as const;
export type Status = (typeof STATUSES)[number];

export interface SubscriberDto {
    id: number;
    email: string;
    name: string | null;
    list: string;
    status: Status;
    source: string;
    createdAt: string;
    unsubscribedAt: string | null;
}

export interface SubscribersPage {
    items: SubscriberDto[];
    total: number;
    page: number;
    pages: number;
    limit: number;
}

export interface Counts {
    total: number;
    pending: number;
    confirmed: number;
    unsubscribed: number;
    rejected: number;
}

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

export interface ImportInvalid {
    row: number;
    email: string;
    reason: string;
}

export interface ImportReport {
    rows: number;
    valid: number;
    new: number;
    existing: number;
    duplicates: number;
    invalid: ImportInvalid[];
    created: number;
    written: boolean;
}

export interface Filters {
    query: string;
    /** The identifier of a site (its siteaccesses' lists): the people of what that site has */
    site: string;
    list: string;
    status: '' | Status;
}

export const CAMPAIGN_STATUSES = ['draft', 'scheduled', 'sending', 'sent', 'cancelled'] as const;
export type CampaignStatus = (typeof CAMPAIGN_STATUSES)[number];

export interface DeliveryCounts {
    pending: number;
    sending: number;
    sent: number;
    failed: number;
    skipped: number;
}

export interface CampaignContent {
    id: number;
    name: string;
}

export interface CampaignDto {
    id: number;
    name: string;
    subject: string;
    preheader: string | null;
    list: string;
    siteaccess: string;
    template: string;
    /** Openings and clicks are counted (if the site allows it) */
    track: boolean;
    intro: string | null;
    contents: CampaignContent[];
    status: CampaignStatus;
    editable: boolean;
    scheduledAt: string | null;
    startedAt: string | null;
    finishedAt: string | null;
    createdAt: string;
    counts: DeliveryCounts;
    /** How many people it would go to now (null once it has started) */
    recipients: number | null;
    /** The name of the campaign has to be typed to send it (a big list) */
    confirmName: boolean;
}

/** A site a campaign can speak for, with the list it goes to */
export interface CampaignSite {
    name: string;
    list: string;
}

export interface CampaignsData {
    sites: CampaignSite[];
    defaultTemplate: string;
    items: CampaignDto[];
}

export interface FailedDelivery {
    email: string | null;
    error: string | null;
    attempts: number;
}

export interface CampaignReport {
    counts: DeliveryCounts;
    failed: FailedDelivery[];
}

export interface CampaignPreview {
    subject: string;
    html: string;
    text: string;
    from: string;
}

/** The fields of the campaign form. */
export interface CampaignForm {
    name: string;
    subject: string;
    preheader: string;
    list: string;
    siteaccess: string;
    template: string;
    track: boolean;
    intro: string;
    contents: CampaignContent[];
}

export interface CampaignStats {
    campaign: number;
    name: string;
    measured: boolean;
    mails: { sent: number; failed: number; pending: number; skipped: number };
    bounced: { hard: number; soft: number };
    complaints: number;
    unsubscribed: number;
    opens: { total: number; people: number };
    clicks: { total: number; people: number };
    rates: { open: number; click: number; bounce: number; unsubscribe: number; complaint: number };
    links: { url: string; clicks: number; people: number }[];
}

export interface GrowthDay {
    day: string;
    subscribed: number;
    unsubscribed: number;
}

export interface ListGrowth {
    list: string;
    name: string;
    days: number;
    subscribed: number;
    unsubscribed: number;
    current: Counts;
    series: GrowthDay[];
}
