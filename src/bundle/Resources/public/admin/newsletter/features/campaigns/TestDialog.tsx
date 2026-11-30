import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { TextAreaField } from '@masilia-admin-kit/Field';
import { Button } from '@masilia-admin-kit/ids';
import { FormStack } from '@masilia-admin-kit/Layout';

import { t } from '../../i18n/messages';
import { parseAddresses } from '../../lib/import';
import type { CampaignDto } from '../../types/campaigns';

interface TestDialogProps {
    campaign: CampaignDto;
    sending: boolean;
    error: string | undefined;
    onSend: (addresses: string[]) => void;
    onClose: () => void;
}

/** A test of the campaign to a few addresses: nothing is recorded, the mail says it is a test. */
export function TestDialog({ campaign, sending, error, onSend, onClose }: TestDialogProps): React.ReactElement {
    const [text, setText] = useState('');
    const addresses = parseAddresses(text);

    return (
        <Dialog
            title={t('test.title')}
            variant="panel"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.cancel')}</Button>
                    <Button type="primary" disabled={sending || addresses.length === 0} onClick={() => onSend(addresses)}>{t('test.send')}</Button>
                </>
            )}
        >
            <FormStack>
                {error !== undefined ? <Alert type="error" title={error} /> : null}
                <p><strong>{campaign.name}</strong></p>
                <TextAreaField label={t('test.addresses')} hint={t('test.addresses.hint')} value={text} onChange={setText} rows={3} />
            </FormStack>
        </Dialog>
    );
}
