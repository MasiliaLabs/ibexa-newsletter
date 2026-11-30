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
