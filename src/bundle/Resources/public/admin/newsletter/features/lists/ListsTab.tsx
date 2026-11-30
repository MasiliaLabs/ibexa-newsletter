import React, { useState } from 'react';

import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { FilterCard, FilterSelect } from '@masilia-admin-kit/FilterCard';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { IconButton } from '@masilia-admin-kit/IconButton';
import { Button } from '@masilia-admin-kit/ids';
import { Muted } from '@masilia-admin-kit/Layout';
import { notify } from '@masilia-admin-kit/notify';
import { DataTable, TableHeader } from '@masilia-admin-kit/Table';
import type { Column } from '@masilia-admin-kit/Table';

import type { Api } from '../../api/client';
import { t } from '../../i18n/messages';
import { listsOfSite, sitesChanged } from '../../lib/lists';
import { siteFilterOptions } from '../../lib/sites';
import type { ListDto, ListsData } from '../../types/lists';

import { GrowthDialog } from './GrowthDialog';
import { ListDialog } from './ListDialog';

interface ListsTabProps {
    api: Api;
    lists: ListsData;
    /** Show the subscribers of a list: the app switches to the other tab with that filter */
    onShow: (identifier: string) => void;
    onChanged: () => Promise<void>;
}

/** The lists with their counts: make, rename, delete (only an empty one), and a link to the people in each. */
export function ListsTab({ api, lists, onShow, onChanged }: ListsTabProps): React.ReactElement {
    const [editing, setEditing] = useState<ListDto | 'new' | null>(null);
    const [deleting, setDeleting] = useState<ListDto | null>(null);
    const [growth, setGrowth] = useState<ListDto | null>(null);
    const [saving, setSaving] = useState(false);
    const [site, setSite] = useState('');
    const [error, setError] = useState<string | undefined>(undefined);
    const [problems, setProblems] = useState<readonly FieldProblem[]>([]);

    const close = (): void => {
        setEditing(null);
        setError(undefined);
        setProblems([]);
    };

    const save = async (fields: { identifier: string; name: string; description: string | null; siteaccesses: string[] }): Promise<void> => {
        setSaving(true);
        const result = editing === 'new' || editing === null
            ? await api.createList(fields)
            : await api.updateList(editing.identifier, { name: fields.name, description: fields.description });
        if (result.ok) {
            const before = editing === 'new' || editing === null ? [] : editing.siteaccesses;
            if (sitesChanged(before, fields.siteaccesses)) {
                const linked = await api.linkSites(fields.identifier, fields.siteaccesses);
                if (!linked.ok) {
                    setSaving(false);
                    setError(linked.message);
                    setProblems(linked.problems);
                    await onChanged();

                    return;
                }
            }
        }
        setSaving(false);
        if (!result.ok) {
            setError(result.message);
            setProblems(result.problems);

            return;
        }
        notify('success', t('flash.list_saved', { name: fields.name }));
        close();
        await onChanged();
    };

    const remove = async (): Promise<void> => {
        if (deleting === null) {
            return;
        }
        setSaving(true);
        const result = await api.deleteList(deleting.identifier);
        setSaving(false);
        const name = deleting.name;
        setDeleting(null);
        if (result.ok) {
            notify('success', t('flash.list_deleted', { name }));
            await onChanged();
        } else {
            notify('error', result.message);
        }
    };

    const columns: Column<ListDto>[] = [
        { key: 'name', header: t('list.name'), render: (list) => <strong>{list.name}</strong> },
        { key: 'identifier', header: t('column.identifier'), render: (list) => <code>{list.identifier}</code> },
        { key: 'sites', header: t('column.sites'), render: (list) => (list.siteaccesses.length === 0 ? <Muted>—</Muted> : list.siteaccesses.join(', ')) },
        { key: 'description', header: t('column.description'), render: (list) => (list.description === null ? <Muted>—</Muted> : list.description) },
        {
            key: 'subscribers',
            header: t('column.subscribers'),
            render: (list) => (
                <>
                    <button type="button" className="masilia-newsletter-link" onClick={() => onShow(list.identifier)} title={t('lists.show', { name: list.name })}>{list.counts.total}</button>
                    <br />
                    <Muted>{t('lists.counts', { confirmed: list.counts.confirmed, pending: list.counts.pending })}</Muted>
                </>
            ),
        },
        {
            key: 'growth',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (list: ListDto) => <IconButton icon="view" label={t('action.list.growth', { name: list.name })} onClick={() => setGrowth(list)} />,
        },
        ...(lists.canManage ? [{
            key: 'actions',
            header: <span className="masilia-kit-sr-only">{t('column.actions')}</span>,
            actions: true,
            render: (list: ListDto) => (
                <>
                    <IconButton icon="edit" label={t('lists.edit', { name: list.name })} onClick={() => setEditing(list)} />
                    {list.counts.total === 0 ? <IconButton icon="trash" label={t('lists.delete', { name: list.name })} onClick={() => setDeleting(list)} /> : null}
                </>
            ),
        }] : []),
    ];

    return (
        <section className="masilia-newsletter-lists">
            <FilterCard>
                <FilterSelect label={t('filter.site')} value={site} onChange={setSite} emptyLabel={t('filter.site.all')} options={siteFilterOptions(lists.sites)} />
            </FilterCard>
            <TableHeader
                headline={t('lists.title')}
                count={listsOfSite(lists.items, lists.sites, site).length}
                actions={lists.canManage ? <Button type="secondary" size="small" icon="create" onClick={() => setEditing('new')}>{t('lists.add')}</Button> : undefined}
            />
            <DataTable columns={columns} rows={listsOfSite(lists.items, lists.sites, site)} label={t('lists.title')} rowKey={(list) => list.identifier} empty={{ info: t('lists.empty') }} />

            {editing !== null ? (
                <ListDialog list={editing === 'new' ? null : editing} sites={lists.sites} saving={saving} error={error} problems={problems} onSave={(fields) => void save(fields)} onClose={close} />
            ) : null}
            {growth !== null ? <GrowthDialog api={api} list={growth} onClose={() => setGrowth(null)} /> : null}
            {deleting !== null ? (
                <ConfirmDialog title={t('list.delete.title')} confirmLabel={t('delete.confirm')} cancelLabel={t('action.cancel')} danger busy={saving} onConfirm={() => void remove()} onCancel={() => setDeleting(null)}>
                    {t('list.delete.text', { name: deleting.name })}
                </ConfirmDialog>
            ) : null}
        </section>
    );
}
