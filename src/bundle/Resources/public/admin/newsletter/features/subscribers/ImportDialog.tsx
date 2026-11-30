import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { CheckboxField } from '@masilia-admin-kit/Checkbox';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { FieldFrame } from '@masilia-admin-kit/Field';
import { Button } from '@masilia-admin-kit/ids';
import { FormStack, Muted } from '@masilia-admin-kit/Layout';

import type { Api } from '../../api/client';
import { t } from '../../i18n/messages';
import { fileProblem } from '../../lib/import';
import type { ListDto } from '../../types/lists';
import type { ImportReport } from '../../types/subscribers';

interface ImportDialogProps {
    api: Api;
    lists: readonly ListDto[];
    /** The list the page is looking at: the one the file is most likely for */
    initialList: string;
    onImported: (report: ImportReport) => void;
    onClose: () => void;
}

/** What a reason of the server is called in the language of the admin (a reason that is not known is shown as it came). */
export function reasonText(reason: string): string {
    const key = `import.reason.${reason.replace(/[^a-z]+/g, '_')}`;
    const text = t(key);

    return text === key ? reason : text;
}

/**
 * The import of a CSV, in two steps: the file is read and the dialog says what it holds (new, already there, repeated, lines that
 * cannot be used, each with its line number), and only then is it written. Nothing is kept by the first step.
 */
export function ImportDialog({ api, lists, initialList, onImported, onClose }: ImportDialogProps): React.ReactElement {
    const [list, setList] = useState(initialList !== '' ? initialList : (lists[0]?.identifier ?? ''));
    const [csv, setCsv] = useState<string | null>(null);
    const [fileError, setFileError] = useState<string | undefined>(undefined);
    const [report, setReport] = useState<ImportReport | null>(null);
    const [attested, setAttested] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>(undefined);

    const pick = async (file: File | undefined): Promise<void> => {
        setReport(null);
        setError(undefined);
        setCsv(null);
        if (file === undefined) {
            setFileError(undefined);

            return;
        }
        const problem = fileProblem(file);
        if (problem !== null) {
            setFileError(t(`import.file.${problem}`));

            return;
        }
        try {
            setCsv(await file.text());
            setFileError(undefined);
        } catch {
            setFileError(t('import.file.unreadable'));
        }
    };

    const run = async (write: boolean): Promise<void> => {
        if (csv === null) {
            return;
        }
        setBusy(true);
        const result = await api.importCsv(csv, list, write, attested);
        setBusy(false);
        if (!result.ok) {
            setError(result.message);

            return;
        }
        setError(undefined);
        if (write) {
            onImported(result.data);
        } else {
            setReport(result.data);
        }
    };

    const nothingNew = report !== null && report.new === 0;

    return (
        <Dialog
            title={t('import.title')}
            variant="panel"
            onClose={onClose}
            closeLabel={t('action.close')}
            footer={(
                <>
                    <Button type="tertiary" onClick={onClose}>{t('action.cancel')}</Button>
                    {report === null
                        ? <Button type="primary" disabled={busy || csv === null || list === ''} onClick={() => void run(false)}>{t('import.read')}</Button>
                        : <Button type="primary" disabled={busy || nothingNew} onClick={() => void run(true)}>{t('import.run')}</Button>}
                </>
            )}
        >
            <FormStack>
                {error !== undefined ? <Alert type="error" title={error} /> : null}
                <DropdownField
                    label={t('import.list')}
                    value={list}
                    onChange={(value) => { setList(value); setReport(null); }}
                    options={lists.map((item) => ({ value: item.identifier, label: item.name }))}
                    required
                />
                <FieldFrame id="masilia-newsletter-import-file" label={t('import.file')} hint={t('import.file.hint')} error={fileError} required>
                    <input
                        id="masilia-newsletter-import-file"
                        type="file"
                        accept=".csv,text/csv,text/plain"
                        onChange={(event) => void pick(event.target.files?.[0])}
                    />
                </FieldFrame>
                {report !== null ? (
                    <div role="status">
                        <Alert
                            type={nothingNew ? 'info' : 'success'}
                            title={t('import.summary', { rows: report.rows, new: report.new, existing: report.existing, duplicates: report.duplicates, invalid: report.invalid.length })}
                            subtitle={nothingNew ? t('import.nothing_new') : undefined}
                        />
                        {report.invalid.length > 0 ? (
                            <>
                                <h4>{t('import.invalid.title')}</h4>
                                <ul className="masilia-newsletter-invalid">
                                    {report.invalid.slice(0, 50).map((line) => (
                                        <li key={line.row}><Muted>{t('import.invalid.row', { row: line.row, reason: reasonText(line.reason) })}</Muted>{line.email !== '' ? <> <code>{line.email}</code></> : null}</li>
                                    ))}
                                </ul>
                            </>
                        ) : null}
                        {!nothingNew ? (
                            <CheckboxField label={t('import.attest')} hint={t('import.attest.hint')} checked={attested} onChange={setAttested} />
                        ) : null}
                    </div>
                ) : null}
            </FormStack>
        </Dialog>
    );
}
