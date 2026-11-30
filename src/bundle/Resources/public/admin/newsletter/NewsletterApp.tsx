import React, { useMemo, useState } from 'react';

import { AdminProviders } from '@masilia-admin-kit/AdminProviders';
import { Alert } from '@masilia-admin-kit/Alert';
import { Muted } from '@masilia-admin-kit/Layout';
import { Notice } from '@masilia-admin-kit/Notice';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { Tabs } from '@masilia-admin-kit/Tabs';

import { apiBase, createApi } from './api/client';
import { CampaignsTab } from './features/campaigns/CampaignsTab';
import { ListsTab } from './features/lists/ListsTab';
import { SubscribersTab } from './features/subscribers/SubscribersTab';
import { useLists } from './hooks/useLists';
import { t } from './i18n/messages';
import type { Filters } from './types/subscribers';

interface NewsletterAppProps {
    /** The address of the `lists` route of the API, as the page's siteaccess builds it */
    listsUrl: string;
    /** The configuration of the page for the content browser (ibexa_udw_config), to pick the contents of a campaign */
    udw: Record<string, unknown>;
}

/**
 * The newsletter page of the admin: the subscribers, the campaigns and the lists, in tabs.
 *
 * How the sources are laid out: `features/<name>/` has the tab and the dialogs of one part of the page (one component a file, PascalCase; a
 * feature does not import another: what two share moves up); `hooks/` the `useX` hooks; `api/` the calls to the server; `i18n/` the texts;
 * `lib/` the pure logic, with no React and no DOM, one file and one test file per domain; `types/` types and lists of values only, per
 * domain; `styles/` one partial per part of the page. Imports are in this order: React, the kit, then relative paths (`../` before `./`),
 * `import type` for types. A file imports the file it needs, never a folder (the tests' resolver does not read folders).
 */
export function NewsletterApp({ listsUrl, udw }: NewsletterAppProps): React.ReactElement {
    const base = apiBase(listsUrl);
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('ui.failed'), base), [base]);
    const { data, loading, failed, reload } = useLists(api);
    const [tab, setTab] = useState('subscribers');
    const [filters, setFilters] = useState<Filters>({ query: '', site: '', list: '', status: '' });

    let body: React.ReactElement;
    if (loading) {
        body = <p role="status"><Muted><Spinner label={t('ui.loading')} /> {t('ui.loading')}</Muted></p>;
    } else if (failed || data === null) {
        body = <Alert type="error" title={t('ui.load_failed')} />;
    } else {
        body = (
            <Tabs
                label={t('tabs.label')}
                keepMounted
                active={tab}
                onChange={setTab}
                tabs={[
                    {
                        id: 'subscribers',
                        label: t('tab.subscribers'),
                        content: <SubscribersTab api={api} base={base} lists={data} filters={filters} onFilters={setFilters} onChanged={() => void reload()} />,
                    },
                    ...(data.canSend ? [{
                        id: 'campaigns',
                        label: t('tab.campaigns'),
                        content: <CampaignsTab api={api} lists={data} base={base} udw={udw} />,
                    }] : []),
                    {
                        id: 'lists',
                        label: t('tab.lists'),
                        content: <ListsTab api={api} lists={data} onChanged={reload} onShow={(list) => { setFilters({ query: '', site: '', status: '', list }); setTab('subscribers'); }} />,
                    },
                ]}
            />
        );
    }

    return (
        <AdminProviders t={t} className="masilia-newsletter-react">
            <Notice>{t('ui.intro')}</Notice>
            {body}
        </AdminProviders>
    );
}
