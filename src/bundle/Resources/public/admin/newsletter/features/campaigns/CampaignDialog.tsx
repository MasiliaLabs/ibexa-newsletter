import React, { useState } from 'react';

import { Alert } from '@masilia-admin-kit/Alert';
import { CheckboxField } from '@masilia-admin-kit/Checkbox';
import { Dialog } from '@masilia-admin-kit/Dialog';
import { DropdownField } from '@masilia-admin-kit/Dropdown';
import { TextAreaField, TextField } from '@masilia-admin-kit/Field';
import { messageFor } from '@masilia-admin-kit/http';
import type { FieldProblem } from '@masilia-admin-kit/http';
import { Button } from '@masilia-admin-kit/ids';
import { FormStack } from '@masilia-admin-kit/Layout';

import { t } from '../../i18n/messages';
import { campaignBody, campaignFormProblems } from '../../lib/campaigns';
import type { CampaignDto, CampaignForm, CampaignSite } from '../../types/campaigns';
import type { ListDto } from '../../types/lists';

import { ContentsField } from './ContentsField';

interface CampaignDialogProps {
    /** The campaign being changed; none: a new one */
    campaign: CampaignDto | null;
    lists: readonly ListDto[];
    sites: readonly CampaignSite[];
    defaultTemplate: string;
    udw: Record<string, unknown>;
    saving: boolean;
    error: string | undefined;
    /** What the server found wrong in a field */
    problems: readonly FieldProblem[];
    onSave: (body: Record<string, unknown>) => void;
    onClose: () => void;
}

/** The form of a campaign: what it says, to whom, as which site. */
export function CampaignDialog({ campaign, lists, sites, defaultTemplate, udw, saving, error, problems, onSave, onClose }: CampaignDialogProps): React.ReactElement {
    const [form, setForm] = useState<CampaignForm>({
        name: campaign?.name ?? '',
        subject: campaign?.subject ?? '',
        preheader: campaign?.preheader ?? '',
        list: campaign?.list ?? (sites[0]?.list ?? ''),
        siteaccess: campaign?.siteaccess ?? (sites[0]?.name ?? ''),
        template: campaign?.template ?? defaultTemplate,
        track: campaign?.track ?? false,
        intro: campaign?.intro ?? '',
        contents: campaign?.contents ?? [],
    });
    const [submitted, setSubmitted] = useState(false);
    const set = <K extends keyof CampaignForm>(key: K, value: CampaignForm[K]): void => setForm((current) => ({ ...current, [key]: value }));

    const found = campaignFormProblems(form);
    const own = (field: keyof typeof found): string | undefined => (submitted && found[field] !== undefined ? t(`campaign.${field}.${found[field]}`) : messageFor(problems, field));

    const save = (): void => {
        setSubmitted(true);
        if (Object.keys(found).length > 0) {
            return;
        }
        onSave(campaignBody(form));
    };

    return (
        <Dialog
            title={campaign === null ? t('campaign.new') : t('campaign.edit', { name: campaign.name })}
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
                <TextField label={t('campaign.name')} hint={t('campaign.name.hint')} value={form.name} onChange={(value) => set('name', value)} error={own('name')} required autoFocus />
                <TextField label={t('campaign.subject')} value={form.subject} onChange={(value) => set('subject', value)} error={own('subject')} required />
                <TextField label={t('campaign.preheader')} hint={t('campaign.preheader.hint')} value={form.preheader} onChange={(value) => set('preheader', value)} error={messageFor(problems, 'preheader')} />
                <DropdownField
                    label={t('campaign.siteaccess')}
                    hint={t('campaign.siteaccess.hint')}
                    value={form.siteaccess}
                    onChange={(value) => setForm((current) => ({ ...current, siteaccess: value, list: sites.find((site) => site.name === value)?.list ?? current.list }))}
                    options={sites.map((site) => ({ value: site.name, label: site.name }))}
                    error={own('siteaccess')}
                    required
                />
                <TextField label={t('campaign.list')} hint={t('campaign.list.hint')} value={lists.find((list) => list.identifier === form.list)?.name ?? form.list} onChange={() => undefined} readOnly error={messageFor(problems, 'list')} />
                <TextAreaField label={t('campaign.intro')} hint={t('campaign.intro.hint')} value={form.intro} onChange={(value) => set('intro', value)} error={own('intro')} rows={5} />
                <ContentsField contents={form.contents} udw={udw} onChange={(contents) => set('contents', contents)} />
                <CheckboxField label={t('campaign.track')} hint={t('campaign.track.hint')} checked={form.track} onChange={(checked) => set('track', checked)} />
                <TextField label={t('campaign.template')} hint={t('campaign.template.hint')} value={form.template} onChange={(value) => set('template', value)} error={messageFor(problems, 'template')} />
            </FormStack>
        </Dialog>
    );
}
