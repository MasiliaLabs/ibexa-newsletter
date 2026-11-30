import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { DateTimeField } from '@masilia-admin-kit/DateTimeField';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { Button } from '@masilia-admin-kit/ids';
import { FormStack } from '@masilia-admin-kit/Layout';

import { t } from '../../i18n/messages';
import type { CampaignDto } from '../../types/campaigns';

interface ScheduleDialogProps {
    campaign: CampaignDto;
    saving: boolean;
    error: string | undefined;
    onSave: (seconds: number) => void;
    onClose: () => void;
}

/** The date and time a campaign goes out at: a cron that runs `masilia:newsletter:send-due` sends it. */
export function ScheduleDialog({ campaign, saving, error, onSave, onClose }: ScheduleDialogProps): React.ReactElement {
    const [at, setAt] = useState<number | null>(campaign.scheduledAt === null ? null : Math.floor(new Date(campaign.scheduledAt).getTime() / 1000));

    return (
        <Dialog
            title={t('schedule.title', { name: campaign.name })}
            variant="panel"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.cancel')}</Button>
                    <Button type="primary" disabled={saving || at === null} onClick={() => at !== null && onSave(at)}>{t('schedule.save')}</Button>
                </>
            )}
        >
            <FormStack>
                {error !== undefined ? <Alert type="error" title={error} /> : null}
                <DateTimeField label={t('schedule.at')} hint={t('schedule.hint')} value={at} onChange={setAt} labels={{ calendar: t('schedule.calendar'), clear: t('schedule.clear') }} required />
            </FormStack>
        </Dialog>
    );
}
