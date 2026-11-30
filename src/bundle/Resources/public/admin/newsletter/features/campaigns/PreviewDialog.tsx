import React, { useEffect, useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { Muted } from '@masilia-admin-kit/Layout';
import { Spinner } from '@masilia-admin-kit/Spinner';
import { Tabs } from '@masilia-admin-kit/Tabs';

import type { Api } from '../../api/client';
import { t } from '../../i18n/messages';
import type { CampaignDto, CampaignPreview } from '../../types/campaigns';

interface PreviewDialogProps {
    api: Api;
    campaign: CampaignDto;
    onClose: () => void;
}

/** The mail as it is made now, in a frame that runs nothing (no script, no form, no link followed from it), and its text version. */
export function PreviewDialog({ api, campaign, onClose }: PreviewDialogProps): React.ReactElement {
    const [preview, setPreview] = useState<CampaignPreview | null>(null);
    const [error, setError] = useState<string | undefined>(undefined);
    const [tab, setTab] = useState('html');

    useEffect(() => {
        let alive = true;
        void api.previewCampaign(campaign.id).then((result) => {
            if (!alive) {
                return;
            }
            if (result.ok) {
                setPreview(result.data);
            } else {
                setError(result.message);
            }
        });

        return () => {
            alive = false;
        };
    }, [api, campaign.id]);

    let body: React.ReactElement;
    if (error !== undefined) {
        body = <Alert type="error" title={error} />;
    } else if (preview === null) {
        body = <p role="status"><Muted><Spinner label={t('preview.loading')} /> {t('preview.loading')}</Muted></p>;
    } else {
        body = (
            <>
                <p><Muted>{t('preview.from', { from: preview.from })}</Muted></p>
                <Tabs
                    label={t('preview.title', { subject: preview.subject })}
                    active={tab}
                    onChange={setTab}
                    tabs={[
                        { id: 'html', label: t('preview.html'), content: <iframe className="masilia-newsletter-preview" sandbox="" srcDoc={preview.html} title={t('preview.title', { subject: preview.subject })} /> },
                        { id: 'text', label: t('preview.text'), content: <pre className="masilia-newsletter-text">{preview.text}</pre> },
                    ]}
                />
            </>
        );
    }

    return (
        <Dialog title={preview === null ? campaign.name : t('preview.title', { subject: preview.subject })} variant="panel" onClose={onClose} closeLabel={t('action.close')}>
            {body}
        </Dialog>
    );
}
