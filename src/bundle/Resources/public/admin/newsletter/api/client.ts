import { request } from '@masilia-admin-kit/http';
import type { ApiResult, Fetcher } from '@masilia-admin-kit/http';

import { importBody } from '../lib/import';
import { subscribersQuery } from '../lib/subscribers';
import type { CampaignDto, CampaignPreview, CampaignReport, CampaignsData } from '../types/campaigns';
import type { ListDto, ListsData } from '../types/lists';
import type { CampaignStats, ListGrowth } from '../types/stats';
import type { Filters, ImportReport, SubscriberDto, SubscribersPage } from '../types/subscribers';

/** The base of the API of the pages, from the address of its `lists` route (the page knows its siteaccess prefix: the script does not guess it). */
export function apiBase(listsUrl: string): string {
    return listsUrl.replace(/\/lists$/, '');
}

type ListFields = Pick<ListDto, 'identifier' | 'name' | 'description'>;

/** The calls of the newsletter pages: one function for each thing they ask of the server. */
export function createApi(fetcher: Fetcher, failed: string, base: string) {
    const list = (identifier: string): string => `${base}/lists/${encodeURIComponent(identifier)}`;
    const subscriber = (id: number): string => `${base}/subscribers/${id}`;
    const campaign = (id: number): string => `${base}/campaigns/${id}`;

    return {
        lists: () => request<ListsData>(fetcher, 'GET', `${base}/lists`, undefined, failed),
        createList: (fields: ListFields) => request<ListFields>(fetcher, 'POST', `${base}/lists`, fields, failed),
        linkSites: (identifier: string, siteaccesses: string[]) => request<{ identifier: string; siteaccesses: string[] }>(fetcher, 'PUT', `${list(identifier)}/sites`, { siteaccesses }, failed),
        updateList: (identifier: string, fields: Pick<ListFields, 'name' | 'description'>) => request<ListFields>(fetcher, 'PATCH', list(identifier), fields, failed),
        deleteList: (identifier: string) => request<null>(fetcher, 'DELETE', list(identifier), undefined, failed),
        subscribers: (filters: Filters, page: number, limit: number) => request<SubscribersPage>(fetcher, 'GET', `${base}/subscribers?${subscribersQuery(filters, page, limit)}`, undefined, failed),
        updateSubscriber: (id: number, fields: { name?: string | null; list?: string }) => request<SubscriberDto>(fetcher, 'PATCH', subscriber(id), fields, failed),
        resend: (id: number) => request<SubscriberDto>(fetcher, 'POST', `${subscriber(id)}/confirmation`, undefined, failed),
        deleteSubscriber: (id: number) => request<null>(fetcher, 'DELETE', subscriber(id), undefined, failed),
        importCsv: (csv: string, listIdentifier: string, write: boolean, attested: boolean) => request<ImportReport>(fetcher, 'POST', `${base}/subscribers/import`, importBody(csv, listIdentifier, write, attested), failed),
        campaignStats: (id: number) => request<CampaignStats>(fetcher, 'GET', `${campaign(id)}/stats`, undefined, failed),
        listStats: (identifier: string, days: number) => request<ListGrowth>(fetcher, 'GET', `${list(identifier)}/stats?days=${days}`, undefined, failed),
        campaigns: () => request<CampaignsData>(fetcher, 'GET', `${base}/campaigns`, undefined, failed),
        campaign: (id: number) => request<CampaignDto & { report: CampaignReport }>(fetcher, 'GET', campaign(id), undefined, failed),
        createCampaign: (body: Record<string, unknown>) => request<CampaignDto>(fetcher, 'POST', `${base}/campaigns`, body, failed),
        updateCampaign: (id: number, body: Record<string, unknown>) => request<CampaignDto>(fetcher, 'PATCH', campaign(id), body, failed),
        deleteCampaign: (id: number) => request<null>(fetcher, 'DELETE', campaign(id), undefined, failed),
        previewCampaign: (id: number) => request<CampaignPreview>(fetcher, 'GET', `${campaign(id)}/preview`, undefined, failed),
        testCampaign: (id: number, addresses: string[]) => request<{ sent: number }>(fetcher, 'POST', `${campaign(id)}/test`, { addresses }, failed),
        scheduleCampaign: (id: number, at: string) => request<CampaignDto>(fetcher, 'POST', `${campaign(id)}/schedule`, { at }, failed),
        unscheduleCampaign: (id: number) => request<CampaignDto>(fetcher, 'DELETE', `${campaign(id)}/schedule`, undefined, failed),
        sendCampaign: (id: number, recipients: number, confirm: string | null) => request<CampaignDto>(fetcher, 'POST', `${campaign(id)}/send`, { recipients, confirm }, failed),
        cancelCampaign: (id: number) => request<CampaignDto & { skipped: number }>(fetcher, 'POST', `${campaign(id)}/cancel`, undefined, failed),
        retryCampaign: (id: number) => request<CampaignDto & { again: number }>(fetcher, 'POST', `${campaign(id)}/retry`, undefined, failed),
    };
}

export type Api = ReturnType<typeof createApi>;
export type { ApiResult };
