import type { Counts } from './subscribers';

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
