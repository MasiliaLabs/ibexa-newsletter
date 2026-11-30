import React, { useEffect, useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { Button } from '@masilia-admin-kit/ids';
import { Muted } from '@masilia-admin-kit/Layout';
import { LinkButton } from '@masilia-admin-kit/LinkButton';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { StatTile } from '@masilia-admin-kit/StatTile';

import type { Api } from '../../api/client';
import { t } from '../../i18n/messages';
import { canRetry } from '../../lib/campaigns';
import { percent, statsCsvUrl } from '../../lib/stats';
import type { CampaignDto, CampaignReport } from '../../types/campaigns';
import type { CampaignStats } from '../../types/stats';

interface ReportDialogProps {
    api: Api;
    campaign: CampaignDto;
    /** The base of the API: where the CSV of the numbers is */
    base: string;
    onRetry: () => void;
    onClose: () => void;
}

/** What happened to the mails of a campaign: how many are where, and the ones that failed, with the reason. */
export function ReportDialog({ api, campaign, base, onRetry, onClose }: ReportDialogProps): React.ReactElement {
    const [report, setReport] = useState<CampaignReport | null>(null);
    const [stats, setStats] = useState<CampaignStats | null>(null);
    const [error, setError] = useState<string | undefined>(undefined);

    useEffect(() => {
        let alive = true;
        void api.campaignStats(campaign.id).then((result) => {
            if (alive && result.ok) {
                setStats(result.data);
            }
        });
        void api.campaign(campaign.id).then((result) => {
            if (!alive) {
                return;
            }
            if (result.ok) {
                setReport(result.data.report);
            } else {
                setError(result.message);
            }
        });

        return () => {
            alive = false;
        };
    }, [api, campaign.id]);

    return (
        <Dialog
            title={t('report.title', { name: campaign.name })}
            variant="panel"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.close')}</Button>
                    {report !== null && canRetry(campaign.status, report.counts) ? <Button type="primary" onClick={onRetry}>{t('report.retry')}</Button> : null}
                </>
            )}
        >
            {error !== undefined ? <Alert type="error" title={error} /> : null}
            {report === null && error === undefined ? <p role="status"><Muted><Spinner label={t('preview.loading')} /> {t('preview.loading')}</Muted></p> : null}
            {report !== null ? (
                <>
                    <div className="masilia-newsletter-stats">
                        <StatTile value={report.counts.sent} label={t('report.counts.sent')} />
                        <StatTile value={report.counts.failed} label={t('report.counts.failed')} />
                        <StatTile value={report.counts.pending + report.counts.sending} label={t('report.counts.pending')} />
                        <StatTile value={report.counts.skipped} label={t('report.counts.skipped')} />
                    </div>
                    {stats !== null ? (
                        <>
                            <h4>{t('stats.title')}</h4>
                            <div className="masilia-newsletter-stats">
                                <StatTile value={stats.bounced.hard + stats.bounced.soft} label={`${t('stats.bounced')} (${percent(stats.rates.bounce)})`} />
                                <StatTile value={stats.complaints} label={`${t('stats.complaints')} (${percent(stats.rates.complaint)})`} />
                                <StatTile value={stats.unsubscribed} label={`${t('stats.unsubscribed')} (${percent(stats.rates.unsubscribe)})`} />
                                {stats.measured ? <StatTile value={stats.opens.people} label={`${t('stats.opens')} (${percent(stats.rates.open)})`} /> : null}
                                {stats.measured ? <StatTile value={stats.clicks.people} label={`${t('stats.clicks')} (${percent(stats.rates.click)})`} /> : null}
                            </div>
                            <p><Muted>{t('stats.bounced.detail', { hard: stats.bounced.hard, soft: stats.bounced.soft })}</Muted></p>
                            {!stats.measured ? <Alert type="info" title={t('stats.not_measured')} /> : (
                                <>
                                    <h4>{t('stats.links')}</h4>
                                    {stats.links.length === 0 ? <p><Muted>{t('stats.links.none')}</Muted></p> : (
                                        <ul className="masilia-newsletter-invalid">
                                            {stats.links.map((link) => <li key={link.url}>{t('stats.links.row', { url: link.url, clicks: link.clicks, people: link.people })}</li>)}
                                        </ul>
                                    )}
                                </>
                            )}
                            <p><LinkButton href={statsCsvUrl(base, campaign.id)} icon="download" variant="secondary">{t('stats.export')}</LinkButton></p>
                        </>
                    ) : null}
                    <h4>{t('report.failed.title')}</h4>
                    {report.failed.length === 0 ? <p><Muted>{t('report.failed.none')}</Muted></p> : (
                        <ul className="masilia-newsletter-invalid">
                            {report.failed.map((line, index) => (
                                <li key={`${line.email ?? 'gone'}-${index}`}>{t('report.failed.row', { email: line.email ?? t('report.failed.gone'), error: line.error ?? '' })}</li>
                            ))}
                        </ul>
                    )}
                </>
            ) : null}
        </Dialog>
    );
}
