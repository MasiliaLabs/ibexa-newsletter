import React, { useEffect, useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { Muted } from '@masilia-admin-kit/Layout';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { StatTile } from '@masilia-admin-kit/StatTile';

import type { Api } from '../../api/client';
import { t } from '../../i18n/messages';
import { GROWTH_RANGES, barHeights } from '../../lib/stats';
import type { ListDto } from '../../types/lists';
import type { ListGrowth } from '../../types/stats';

interface GrowthDialogProps {
    api: Api;
    list: ListDto;
    onClose: () => void;
}

/** How a list grows: who subscribed and who left, day by day, over a period. The chart is a row of bars, each with its figures as its title. */
export function GrowthDialog({ api, list, onClose }: GrowthDialogProps): React.ReactElement {
    const [days, setDays] = useState(30);
    const [growth, setGrowth] = useState<ListGrowth | null>(null);
    const [error, setError] = useState<string | undefined>(undefined);

    useEffect(() => {
        let alive = true;
        void api.listStats(list.identifier, days).then((result) => {
            if (!alive) {
                return;
            }
            if (result.ok) {
                setGrowth(result.data);
                setError(undefined);
            } else {
                setError(result.message);
            }
        });

        return () => {
            alive = false;
        };
    }, [api, list.identifier, days]);

    const heights = growth === null ? [] : barHeights(growth.series.map((day) => day.subscribed + day.unsubscribed));

    return (
        <Dialog title={t('growth.title', { name: list.name })} variant="panel" onClose={onClose} closeLabel={t('action.close')}>
            <DropdownField
                label={t('growth.range')}
                value={String(days)}
                onChange={(value) => { setGrowth(null); setDays(Number(value)); }}
                options={GROWTH_RANGES.map((range) => ({ value: String(range), label: t('growth.range.value', { days: range }) }))}
            />
            {error !== undefined ? <Alert type="error" title={error} /> : null}
            {growth === null && error === undefined ? <p role="status"><Muted><Spinner label={t('preview.loading')} /> {t('preview.loading')}</Muted></p> : null}
            {growth !== null ? (
                <>
                    <div className="masilia-newsletter-stats">
                        <StatTile value={growth.subscribed} label={t('growth.subscribed')} />
                        <StatTile value={growth.unsubscribed} label={t('growth.unsubscribed')} />
                    </div>
                    <div className="masilia-newsletter-chart" role="img" aria-label={t('growth.chart')}>
                        {growth.series.map((day, index) => (
                            <span
                                key={day.day}
                                className="masilia-newsletter-chart__bar"
                                title={t('growth.day', { day: day.day, subscribed: day.subscribed, unsubscribed: day.unsubscribed })}
                                style={{ height: `${Math.max(heights[index], day.subscribed + day.unsubscribed > 0 ? 4 : 1)}%` }}
                            />
                        ))}
                    </div>
                    <p><Muted>{t('growth.now', { confirmed: growth.current.confirmed, pending: growth.current.pending, unsubscribed: growth.current.unsubscribed, rejected: growth.current.rejected })}</Muted></p>
                </>
            ) : null}
        </Dialog>
    );
}
