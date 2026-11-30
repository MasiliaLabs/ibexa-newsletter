import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { MultiDropdownField } from '@masilia-admin-kit/Dropdown';
import { TextAreaField, TextField } from '@masilia-admin-kit/Field';
import { messageFor } from '@masilia-admin-kit/http';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { Button } from '@masilia-admin-kit/ids';
import { FormStack } from '@masilia-admin-kit/Layout';

import { t } from '../../i18n/messages';
import { listFormProblems, slugify } from '../../lib/lists';
import { siteOptions } from '../../lib/sites';
import type { ListDto, SiteGroup } from '../../types/lists';

interface ListDialogProps {
    /** The list being changed; none: a new one */
    list: ListDto | null;
    /** The sites the list can be given to */
    sites: readonly SiteGroup[];
    saving: boolean;
    error: string | undefined;
    /** What the server found wrong in a field */
    problems: readonly FieldProblem[];
    onSave: (fields: { identifier: string; name: string; description: string | null; siteaccesses: string[] }) => void;
    onClose: () => void;
}

/** A list's name and description; the identifier is chosen when it is made (suggested from the name) and then it never changes. */
export function ListDialog({ list, sites, saving, error, problems, onSave, onClose }: ListDialogProps): React.ReactElement {
    const [name, setName] = useState(list?.name ?? '');
    const [identifier, setIdentifier] = useState(list?.identifier ?? '');
    const [identifierTouched, setIdentifierTouched] = useState(false);
    const [description, setDescription] = useState(list?.description ?? '');
    const [submitted, setSubmitted] = useState(false);
    const [siteaccesses, setSiteaccesses] = useState<string[]>(list?.siteaccesses ?? []);

    const fixed = list !== null;
    const found = listFormProblems(identifier, name, fixed);

    const changeName = (value: string): void => {
        setName(value);
        if (!fixed && !identifierTouched) {
            setIdentifier(slugify(value));
        }
    };

    const save = (): void => {
        setSubmitted(true);
        if (found.identifier !== undefined || found.name !== undefined) {
            return;
        }
        onSave({ identifier: identifier.trim(), name: name.trim(), description: description.trim() === '' ? null : description.trim(), siteaccesses });
    };

    const nameError = submitted && found.name !== undefined ? t(`list.name.${found.name}`) : messageFor(problems, 'name');
    const identifierError = submitted && found.identifier !== undefined ? t('list.identifier.invalid') : messageFor(problems, 'identifier');

    return (
        <Dialog
            title={fixed ? t('list.edit', { name: list.name }) : t('list.new')}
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
                <TextField label={t('list.name')} value={name} onChange={changeName} error={nameError} required autoFocus />
                <TextField
                    label={t('list.identifier')}
                    hint={t('list.identifier.hint')}
                    value={identifier}
                    onChange={(value) => { setIdentifier(value); setIdentifierTouched(true); }}
                    error={identifierError}
                    readOnly={fixed}
                    required
                />
                <MultiDropdownField label={t('list.sites')} hint={t('list.sites.hint')} values={siteaccesses} onChange={setSiteaccesses} options={siteOptions(sites)} />
                <TextAreaField label={t('list.description')} value={description} onChange={setDescription} />
            </FormStack>
        </Dialog>
    );
}
