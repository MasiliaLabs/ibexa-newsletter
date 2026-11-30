import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextField } from '@masilia-admin-kit/Field';
import { Button } from '@masilia-admin-kit/ids';
import { FormStack } from '@masilia-admin-kit/Layout';

import { t } from '../../i18n/messages';
import type { ListDto } from '../../types/lists';
import type { SubscriberDto } from '../../types/subscribers';

interface EditSubscriberDialogProps {
    subscriber: SubscriberDto;
    lists: readonly ListDto[];
    saving: boolean;
    error: string | undefined;
    onSave: (changes: { name?: string | null; list?: string }) => void;
    onClose: () => void;
}

/** A subscriber's name and list: the address is the person's, and is never changed here. */
export function EditSubscriberDialog({ subscriber, lists, saving, error, onSave, onClose }: EditSubscriberDialogProps): React.ReactElement {
    const [name, setName] = useState(subscriber.name ?? '');
    const [list, setList] = useState(subscriber.list);

    const save = (): void => {
        const changes: { name?: string | null; list?: string } = {};
        if (name.trim() !== (subscriber.name ?? '')) {
            changes.name = name.trim() === '' ? null : name.trim();
        }
        if (list !== subscriber.list) {
            changes.list = list;
        }
        if (Object.keys(changes).length === 0) {
            onClose();

            return;
        }
        onSave(changes);
    };

    return (
        <Dialog
            title={t('edit.title', { email: subscriber.email })}
            variant="panel"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.cancel')}</Button>
                    <Button type="primary" disabled={saving} onClick={save}>{t('action.save')}</Button>
                </>
            )}
        >
            <FormStack>
                {error !== undefined ? <Alert type="error" title={error} /> : null}
                <TextField label={t('edit.name')} value={name} onChange={setName} autoFocus />
                <DropdownField
                    label={t('edit.list')}
                    hint={t('edit.list.hint')}
                    value={list}
                    onChange={setList}
                    options={lists.map((item) => ({ value: item.identifier, label: item.name }))}
                />
            </FormStack>
        </Dialog>
    );
}
