import React from 'react';

import { IconButton } from '@masilia-admin-kit/IconButton';
import { Muted } from '@masilia-admin-kit/Layout';
import { UdwPicker } from '@masilia-admin-kit/UdwPicker';

import { t } from '../../i18n/messages';
import { moveItem } from '../../lib/campaigns';
import type { CampaignContent } from '../../types/campaigns';

interface ContentsFieldProps {
    contents: readonly CampaignContent[];
    /** The configuration of the page for the content browser (ibexa_udw_config) */
    udw: Record<string, unknown>;
    onChange: (contents: CampaignContent[]) => void;
}

/** The contents of a campaign, in the order they are shown: each can move or go, and the content browser of the admin adds one at a time. */
export function ContentsField({ contents, udw, onChange }: ContentsFieldProps): React.ReactElement {
    return (
        <div className="masilia-newsletter-contents">
            {contents.length === 0 ? <p><Muted>{t('campaign.contents.empty')}</Muted></p> : (
                <ol className="masilia-newsletter-contents__list">
                    {contents.map((content, index) => (
                        <li key={content.id} className="masilia-newsletter-contents__item">
                            <span>{content.name}</span>
                            <span className="masilia-newsletter-contents__actions">
                                <IconButton icon="caret-up" label={t('campaign.contents.up', { name: content.name })} disabled={index === 0} onClick={() => onChange(moveItem(contents, index, -1))} />
                                <IconButton icon="caret-down" label={t('campaign.contents.down', { name: content.name })} disabled={index === contents.length - 1} onClick={() => onChange(moveItem(contents, index, 1))} />
                                <IconButton icon="trash" label={t('campaign.contents.remove', { name: content.name })} onClick={() => onChange(contents.filter((other) => other.id !== content.id))} />
                            </span>
                        </li>
                    ))}
                </ol>
            )}
            <UdwPicker
                label={t('campaign.contents')}
                hint={t('campaign.contents.hint')}
                config={udw}
                title={t('campaign.contents.title')}
                value={null}
                onPick={(picked) => {
                    if (!contents.some((content) => content.id === picked.contentId)) {
                        onChange([...contents, { id: picked.contentId, name: picked.name }]);
                    }
                }}
                chooseLabel={t('campaign.contents.add')}
                changeLabel={t('campaign.contents.add')}
                clearLabel={t('action.close')}
                emptyLabel=""
                unavailableLabel={t('campaign.contents.unavailable')}
            />
        </div>
    );
}
