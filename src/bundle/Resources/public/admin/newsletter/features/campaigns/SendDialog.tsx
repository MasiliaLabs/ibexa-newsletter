import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { ConfirmDialog } from '@masilia-admin-kit/ConfirmDialog';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { TextField } from '@masilia-admin-kit/Field';
import { Button } from '@masilia-admin-kit/ids';
import { FormStack } from '@masilia-admin-kit/Layout';

import { t } from '../../i18n/messages';
import { nameMatches } from '../../lib/campaigns';
import type { CampaignDto } from '../../types/campaigns';

interface SendDialogProps {
    campaign: CampaignDto;
    busy: boolean;
    error: string | undefined;
    onSend: (recipients: number, confirm: string | null) => void;
    onClose: () => void;
}

/**
 * The sending, which cannot be undone: it says how many people get it, and the person confirms that number. For a big list they type the name of
 * the campaign too. The number is sent back, so that a list that changed meanwhile is told, not sent to.
 */
export function SendDialog({ campaign, busy, error, onSend, onClose }: SendDialogProps): React.ReactElement {
    const [typed, setTyped] = useState('');
    const recipients = campaign.recipients ?? 0;

    if (recipients === 0) {
        return (
            <Dialog title={t('send.title', { name: campaign.name })} variant="center" onClose={onClose} closeLabel={t('action.close')} footer={<Button type="tertiary" onClick={onClose}>{t('action.close')}</Button>}>
                <Alert type="info" title={t('send.nobody')} />
            </Dialog>
        );
    }
    const ready = !campaign.confirmName || nameMatches(typed, campaign.name);

    return (
        <ConfirmDialog
            title={t('send.title', { name: campaign.name })}
            confirmLabel={t('send.confirm')}
            cancelLabel={t('action.cancel')}
            danger
            busy={busy || !ready}
            onConfirm={() => onSend(recipients, campaign.confirmName ? typed.trim() : null)}
            onCancel={onClose}
        >
            <FormStack>
                {error !== undefined ? <Alert type="error" title={error} /> : null}
                <p>{t('send.text', { name: campaign.name, count: recipients })}</p>
                {campaign.confirmName ? (
                    <TextField label={t('send.confirm_name')} value={typed} onChange={setTyped} error={typed !== '' && !ready ? t('send.confirm_name.error') : undefined} autoFocus />
                ) : null}
            </FormStack>
        </ConfirmDialog>
    );
}
