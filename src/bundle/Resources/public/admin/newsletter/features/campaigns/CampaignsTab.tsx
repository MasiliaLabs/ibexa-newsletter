import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { FilterCard, FilterSelect } from '@masilia-admin-kit/FilterCard';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { Button } from '@masilia-admin-kit/ids';
import { Muted } from '@masilia-admin-kit/Layout';
import { MoreMenu } from '@masilia-admin-kit/MoreMenu';
import { notify } from '@masilia-admin-kit/notify';
import { PopupMenuItem } from '@masilia-admin-kit/PopupMenu';
import { StatusTag } from '@masilia-admin-kit/StatusTag';
import { DataTable, TableHeader } from '@masilia-admin-kit/Table';
import type { Column } from '@masilia-admin-kit/Table';

import type { Api } from '../../api/client';
import { useCampaigns } from '../../hooks/useCampaigns';
import { t } from '../../i18n/messages';
import { campaignActions, campaignTag, campaignsOfSite, isoFromSeconds, progress } from '../../lib/campaigns';
import { siteFilterOptions, siteName } from '../../lib/sites';
import type { CampaignDto } from '../../types/campaigns';
import type { ListsData } from '../../types/lists';

import { CampaignDialog } from './CampaignDialog';
import { PreviewDialog } from './PreviewDialog';
import { ReportDialog } from './ReportDialog';
import { ScheduleDialog } from './ScheduleDialog';
import { SendDialog } from './SendDialog';
import { TestDialog } from './TestDialog';

type Dialogs =
    | { kind: 'edit'; campaign: CampaignDto | null }
    | { kind: 'preview' | 'test' | 'schedule' | 'send' | 'report' | 'delete' | 'cancel'; campaign: CampaignDto };

interface CampaignsTabProps {
    api: Api;
    lists: ListsData;
    base: string;
    udw: Record<string, unknown>;
}

/** The campaigns: made, edited, previewed, tried, scheduled, sent, followed and, when some mails failed, tried again. */
export function CampaignsTab({ api, lists, base, udw }: CampaignsTabProps): React.ReactElement {
    const { data, loading, failed, reload } = useCampaigns(api);
    const [dialog, setDialog] = useState<Dialogs | null>(null);
    const [busy, setBusy] = useState(false);
    const [site, setSite] = useState('');
    const [error, setError] = useState<string | undefined>(undefined);
    const [problems, setProblems] = useState<readonly FieldProblem[]>([]);

    const close = (): void => {
        setDialog(null);
        setError(undefined);
        setProblems([]);
    };
    const open = (next: Dialogs): void => {
        setError(undefined);
        setProblems([]);
        setDialog(next);
    };

    /** Runs a call of the page: on success the flash and the reload, on failure the message in the dialog. */
    const run = async (call: () => Promise<{ ok: true } | { ok: false; message: string; problems: readonly FieldProblem[] }>, done: string): Promise<void> => {
        setBusy(true);
        const result = await call();
        setBusy(false);
        if (result.ok) {
            notify('success', done);
            close();
            await reload();
        } else {
            setError(result.message);
            setProblems(result.problems);
        }
    };

    const save = (campaign: CampaignDto | null, body: Record<string, unknown>): Promise<void> => run(
        () => (campaign === null ? api.createCampaign(body) : api.updateCampaign(campaign.id, body)),
        t('flash.campaign_saved', { name: String(body.name) }),
    );

    const columns: Column<CampaignDto>[] = [
        {
            key: 'name',
            header: t('column.campaign'),
            render: (campaign) => (
                <>
                    <strong>{campaign.name}</strong>
                    <br />
                    <Muted>{campaign.subject}</Muted>
                </>
            ),
        },
        { key: 'site', header: t('column.site'), render: (campaign) => <>{siteName(lists.sites, campaign.siteaccess)}<br /><Muted>{campaign.siteaccess}</Muted></> },
        { key: 'list', header: t('column.list'), render: (campaign) => lists.items.find((list) => list.identifier === campaign.list)?.name ?? campaign.list },
        { key: 'status', header: t('column.status'), render: (campaign) => <StatusTag status={campaignTag(campaign.status)}>{t(`campaign.status.${campaign.status}`)}</StatusTag> },
        {
            key: 'progress',
            header: t('column.progress'),
            render: (campaign) => {
                const { done, total } = progress(campaign.counts);
                if (total === 0) {
                    return <Muted>{t('campaigns.noprogress')}</Muted>;
                }

                return (
                    <>
                        {t('campaigns.progress', { done, total })}
                        {campaign.counts.failed > 0 ? <><br /><Muted>{t('campaigns.failed', { failed: campaign.counts.failed })}</Muted></> : null}
                    </>
                );
            },
        },
        {
            key: 'when',
            header: t('column.when'),
            render: (campaign) => {
                const at = campaign.scheduledAt ?? campaign.startedAt ?? campaign.createdAt;

                return <Muted>{new Date(at).toLocaleString()}</Muted>;
            },
        },
        {
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (campaign) => {
                const can = campaignActions(campaign.status);

                return (
                    <>
                        {can.edit ? <IconButton icon="edit" label={t('action.campaign.edit', { name: campaign.name })} onClick={() => open({ kind: 'edit', campaign })} /> : null}
                        <IconButton icon="view" label={t('action.campaign.preview', { name: campaign.name })} onClick={() => open({ kind: 'preview', campaign })} />
                        {can.send ? <IconButton icon="send" label={t('action.campaign.send', { name: campaign.name })} onClick={() => open({ kind: 'send', campaign })} /> : null}
                        <MoreMenu label={t('action.campaign.more', { name: campaign.name })}>
                            {can.edit ? <PopupMenuItem icon="mail" onClick={() => open({ kind: 'test', campaign })}>{t('menu.campaign.test')}</PopupMenuItem> : null}
                            {can.schedule ? <PopupMenuItem icon="date" onClick={() => open({ kind: 'schedule', campaign })}>{t('menu.campaign.schedule')}</PopupMenuItem> : null}
                            {can.unschedule ? <PopupMenuItem icon="restore" onClick={() => void run(() => api.unscheduleCampaign(campaign.id), t('flash.campaign_unscheduled', { name: campaign.name }))}>{t('menu.campaign.unschedule')}</PopupMenuItem> : null}
                            {campaign.counts.sent + campaign.counts.failed + campaign.counts.pending > 0 ? <PopupMenuItem icon="list" onClick={() => open({ kind: 'report', campaign })}>{t('menu.campaign.report')}</PopupMenuItem> : null}
                            {can.cancel ? <PopupMenuItem icon="discard" onClick={() => open({ kind: 'cancel', campaign })}>{t('menu.campaign.cancel')}</PopupMenuItem> : null}
                            {can.remove ? <PopupMenuItem icon="trash" onClick={() => open({ kind: 'delete', campaign })}>{t('menu.campaign.delete')}</PopupMenuItem> : null}
                        </MoreMenu>
                    </>
                );
            },
        },
    ];

    return (
        <section className="masilia-newsletter-campaigns">
            {failed ? <Alert type="error" title={t('ui.load_failed')} /> : null}
            {lists.items.length === 0 ? <Alert type="info" title={t('campaigns.no_list')} /> : null}
            <FilterCard>
                <FilterSelect label={t('filter.site')} value={site} onChange={setSite} emptyLabel={t('filter.site.all')} options={siteFilterOptions(lists.sites)} />
            </FilterCard>
            <TableHeader
                headline={t('campaigns.title')}
                count={campaignsOfSite(data?.items ?? [], lists.sites, site).length}
                actions={lists.items.length > 0 && data !== null ? <Button type="secondary" size="small" icon="create" onClick={() => open({ kind: 'edit', campaign: null })}>{t('campaigns.add')}</Button> : undefined}
            />
            <div aria-busy={loading}>
                <DataTable columns={columns} rows={campaignsOfSite(data?.items ?? [], lists.sites, site)} label={t('campaigns.title')} rowKey={(campaign) => String(campaign.id)} empty={{ info: t('campaigns.empty') }} />
            </div>

            {dialog?.kind === 'edit' && data !== null ? (
                <CampaignDialog
                    campaign={dialog.campaign}
                    lists={lists.items}
                    sites={data.sites}
                    defaultTemplate={data.defaultTemplate}
                    udw={udw}
                    saving={busy}
                    error={error}
                    problems={problems}
                    onSave={(body) => void save(dialog.campaign, body)}
                    onClose={close}
                />
            ) : null}
            {dialog?.kind === 'preview' ? <PreviewDialog api={api} campaign={dialog.campaign} onClose={close} /> : null}
            {dialog?.kind === 'test' ? (
                <TestDialog
                    campaign={dialog.campaign}
                    sending={busy}
                    error={error}
                    onSend={(addresses) => {
                        setBusy(true);
                        void api.testCampaign(dialog.campaign.id, addresses).then((result) => {
                            setBusy(false);
                            if (result.ok) {
                                notify('success', t('test.sent', { count: result.data.sent }));
                                close();
                            } else {
                                setError(result.message);
                            }
                        });
                    }}
                    onClose={close}
                />
            ) : null}
            {dialog?.kind === 'schedule' ? (
                <ScheduleDialog
                    campaign={dialog.campaign}
                    saving={busy}
                    error={error}
                    onSave={(seconds) => void run(() => api.scheduleCampaign(dialog.campaign.id, isoFromSeconds(seconds)), t('flash.campaign_scheduled', { name: dialog.campaign.name }))}
                    onClose={close}
                />
            ) : null}
            {dialog?.kind === 'send' ? (
                <SendDialog
                    campaign={dialog.campaign}
                    busy={busy}
                    error={error}
                    onSend={(recipients, confirm) => void run(() => api.sendCampaign(dialog.campaign.id, recipients, confirm), t('flash.campaign_sent', { name: dialog.campaign.name }))}
                    onClose={close}
                />
            ) : null}
            {dialog?.kind === 'report' ? (
                <ReportDialog
                    api={api}
                    campaign={dialog.campaign}
                    base={base}
                    onRetry={() => void run(async () => {
                        const result = await api.retryCampaign(dialog.campaign.id);

                        return result.ok ? (notify('success', t('flash.campaign_retried', { again: result.data.again, name: dialog.campaign.name })), result) : result;
                    }, t('flash.campaign_saved', { name: dialog.campaign.name }))}
                    onClose={close}
                />
            ) : null}
            {dialog?.kind === 'cancel' ? (
                <ConfirmDialog title={t('campaign.cancel.title')} confirmLabel={t('campaign.cancel.confirm')} cancelLabel={t('campaign.cancel.keep')} danger busy={busy} onConfirm={() => void run(() => api.cancelCampaign(dialog.campaign.id), t('flash.campaign_cancelled', { name: dialog.campaign.name, skipped: dialog.campaign.counts.pending }))} onCancel={close}>
                    {t('campaign.cancel.text', { name: dialog.campaign.name })}
                </ConfirmDialog>
            ) : null}
            {dialog?.kind === 'delete' ? (
                <ConfirmDialog title={t('campaign.delete.title')} confirmLabel={t('delete.confirm')} cancelLabel={t('action.cancel')} danger busy={busy} onConfirm={() => void run(() => api.deleteCampaign(dialog.campaign.id), t('flash.campaign_deleted', { name: dialog.campaign.name }))} onCancel={close}>
                    {t('campaign.delete.text', { name: dialog.campaign.name })}
                </ConfirmDialog>
            ) : null}
        </section>
    );
}

