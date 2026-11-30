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
