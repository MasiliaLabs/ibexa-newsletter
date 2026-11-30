import React, { useMemo, useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { downloadFile } from '@masilia-admin-kit/files';
import { FilterButton, FilterCard, FilterSelect } from '@masilia-admin-kit/FilterCard';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { Muted } from '@masilia-admin-kit/Layout';
import { LinkButton } from '@masilia-admin-kit/LinkButton';
import { notify } from '@masilia-admin-kit/notify';
import { Pagination } from '@masilia-admin-kit/Pagination';
import { SearchInput } from '@masilia-admin-kit/SearchInput';
import { StatusTag } from '@masilia-admin-kit/StatusTag';
import { DataTable, TableHeader } from '@masilia-admin-kit/Table';
import type { Column } from '@masilia-admin-kit/Table';

import type { Api } from '../../api/client';
import { PAGE_SIZE, useSubscribers } from '../../hooks/useSubscribers';
import { t } from '../../i18n/messages';
import { siteFilterOptions } from '../../lib/sites';
import { canResend, exportUrl, pageAfterRemoval, subscriberDataUrl, tagStatus } from '../../lib/subscribers';
import type { ListsData } from '../../types/lists';
import { STATUSES } from '../../types/subscribers';
import type { Filters, SubscriberDto } from '../../types/subscribers';

import { EditSubscriberDialog } from './EditSubscriberDialog';
import { ImportDialog } from './ImportDialog';

interface SubscribersTabProps {
    api: Api;
    base: string;
    lists: ListsData;
    /** The filters, kept by the app: a click on a list of the other tab sets the list here */
    filters: Filters;
    onFilters: (filters: Filters) => void;
    /** The counts of the lists changed: the app loads them again */
    onChanged: () => void;
}

/** The subscribers: a filter bar, the table, its pages, and what can be done to a person (edit, ask again to confirm, delete) and to the file (import, export). */
export function SubscribersTab({ api, base, lists, filters, onFilters, onChanged }: SubscribersTabProps): React.ReactElement {
    const [pageNumber, setPageNumber] = useState(1);
    const { page, loading, failed, reload } = useSubscribers(api, filters, pageNumber);
    const [editing, setEditing] = useState<SubscriberDto | null>(null);
    const [deleting, setDeleting] = useState<SubscriberDto | null>(null);
    const [importing, setImporting] = useState(false);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);

    const change = (next: Filters): void => {
        setPageNumber(1);
        onFilters(next);
    };

    const listName = useMemo(() => new Map(lists.items.map((item) => [item.identifier, item.name])), [lists.items]);

    const save = async (changes: { name?: string | null; list?: string }): Promise<void> => {
        if (editing === null) {
            return;
        }
        setSaving(true);
        const result = await api.updateSubscriber(editing.id, changes);
        setSaving(false);
        if (!result.ok) {
            setError(result.message);

            return;
        }
        notify('success', t('flash.saved', { email: editing.email }));
        setEditing(null);
        setError(undefined);
        await reload();
        onChanged();
    };

    const resend = async (subscriber: SubscriberDto): Promise<void> => {
        const result = await api.resend(subscriber.id);
        if (result.ok) {
            notify('success', t('flash.resent', { email: subscriber.email }));
        } else {
            notify('error', result.message);
        }
    };

    const remove = async (): Promise<void> => {
        if (deleting === null) {
            return;
        }
        setSaving(true);
        const result = await api.deleteSubscriber(deleting.id);
        setSaving(false);
        if (result.ok) {
            notify('success', t('flash.deleted', { email: deleting.email }));
            if (page !== null) {
                setPageNumber(pageAfterRemoval(page.page, page.items.length));
            }
            setDeleting(null);
            await reload();
            onChanged();
        } else {
            setDeleting(null);
            notify('error', result.message);
        }
    };

    const columns: Column<SubscriberDto>[] = [
        {
            key: 'email',
            header: t('column.email'),
            render: (subscriber) => (
                <>
                    <strong>{subscriber.email}</strong>
                    {subscriber.name !== null ? <><br /><Muted>{subscriber.name}</Muted></> : null}
                </>
            ),
        },
        { key: 'list', header: t('column.list'), render: (subscriber) => listName.get(subscriber.list) ?? subscriber.list },
        { key: 'status', header: t('column.status'), render: (subscriber) => <StatusTag status={tagStatus(subscriber.status)}>{t(`status.${subscriber.status}`)}</StatusTag> },
        { key: 'source', header: t('column.source'), render: (subscriber) => <Muted>{t(`source.${subscriber.source}`)}</Muted> },
        { key: 'since', header: t('column.since'), render: (subscriber) => <Muted>{subscriber.createdAt.slice(0, 10)}</Muted> },
        ...(lists.canManage ? [{
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (subscriber: SubscriberDto) => (
                <>
                    <IconButton icon="edit" label={t('action.edit', { email: subscriber.email })} onClick={() => { setError(undefined); setEditing(subscriber); }} />
                    {lists.canExport ? <IconButton icon="download" label={t('action.access', { email: subscriber.email })} onClick={() => downloadFile(subscriberDataUrl(base, subscriber.id), `subscriber-${subscriber.id}.json`)} /> : null}
                    {canResend(subscriber.status) ? <IconButton icon="mail" label={t('action.resend', { email: subscriber.email })} onClick={() => void resend(subscriber)} /> : null}
                    <IconButton icon="trash" label={t('action.delete', { email: subscriber.email })} onClick={() => setDeleting(subscriber)} />
                </>
            ),
        }] : []),
    ];

    const actions = (
        <>
            {lists.canExport ? <LinkButton href={exportUrl(base, filters)} icon="download">{t('action.export')}</LinkButton> : null}
            {lists.canManage && lists.items.length > 0 ? <FilterButton onClick={() => setImporting(true)}>{t('action.import')}</FilterButton> : null}
        </>
    );

    return (
        <section className="masilia-newsletter-subscribers">
            <FilterCard
                search={<SearchInput value={filters.query} onChange={(query) => change({ ...filters, query })} placeholder={t('subscribers.search')} clearLabel={t('subscribers.search.clear')} />}
                actions={actions}
            >
                <FilterSelect
                    label={t('filter.site')}
                    value={filters.site}
                    onChange={(site) => change({ ...filters, site })}
                    emptyLabel={t('filter.site.all')}
                    options={siteFilterOptions(lists.sites)}
                />
                <FilterSelect
                    label={t('filter.list')}
                    value={filters.list}
                    onChange={(list) => change({ ...filters, list })}
                    emptyLabel={t('filter.list.all')}
                    options={lists.items.map((item) => ({ value: item.identifier, label: item.name }))}
                />
                <FilterSelect
                    label={t('filter.status')}
                    value={filters.status}
                    onChange={(status) => change({ ...filters, status: status as Filters['status'] })}
                    emptyLabel={t('filter.status.all')}
                    options={STATUSES.map((status) => ({ value: status, label: t(`status.${status}`) }))}
                />
            </FilterCard>

            {failed ? <Alert type="error" title={t('ui.load_failed')} /> : null}
            <TableHeader headline={t('subscribers.title')} count={page?.total} />
            <div aria-busy={loading}>
                <DataTable
                    columns={columns}
                    rows={page?.items ?? []}
                    label={t('subscribers.title')}
                    rowKey={(subscriber) => String(subscriber.id)}
                    empty={{ info: filters.query !== '' || filters.site !== '' || filters.list !== '' || filters.status !== '' ? t('subscribers.none_found') : t('subscribers.empty') }}
                />
            </div>
            {page !== null ? (
                <Pagination
                    totalCount={page.total}
                    itemsPerPage={PAGE_SIZE}
                    activePageIndex={page.page - 1}
                    onPageChange={(index) => setPageNumber(index + 1)}
                    info={(shown, total) => t('pagination.info', { shown, total })}
                    previousLabel={t('pagination.previous')}
                    nextLabel={t('pagination.next')}
                />
            ) : null}

            {editing !== null ? (
                <EditSubscriberDialog subscriber={editing} lists={lists.items} saving={saving} error={error} onSave={(changes) => void save(changes)} onClose={() => setEditing(null)} />
            ) : null}
            {deleting !== null ? (
                <ConfirmDialog title={t('delete.title')} confirmLabel={t('delete.confirm')} cancelLabel={t('action.cancel')} danger busy={saving} onConfirm={() => void remove()} onCancel={() => setDeleting(null)}>
                    {t('delete.text', { email: deleting.email })}
                </ConfirmDialog>
            ) : null}
            {importing ? (
                <ImportDialog
                    api={api}
                    lists={lists.items}
                    initialList={filters.list}
                    onImported={(report) => {
                        setImporting(false);
                        notify('success', t('import.done', { created: report.created }));
                        void reload();
                        onChanged();
                    }}
                    onClose={() => setImporting(false)}
                />
            ) : null}
        </section>
    );
}
