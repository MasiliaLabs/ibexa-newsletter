import React, { useEffect, useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { Muted } from '@masilia-admin-kit/Layout';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { StatTile } from '@masilia-admin-kit/StatTile';
import { Button } from '@masilia-admin-kit/ids';
import type { Api } from './api';
import { t } from './messages';
import { canRetry } from './query';
import type { CampaignDto, CampaignReport } from './types';

interface ReportDialogProps {
    api: Api;
    campaign: CampaignDto;
    onRetry: () => void;
    onClose: () => void;
}

/** What happened to the mails of a campaign: how many are where, and the ones that failed, with the reason. */
export function ReportDialog({ api, campaign, onRetry, onClose }: ReportDialogProps): React.ReactElement {
    const [report, setReport] = useState<CampaignReport | null>(null);
    const [error, setError] = useState<string | undefined>(undefined);

    useEffect(() => {
        let alive = true;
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
