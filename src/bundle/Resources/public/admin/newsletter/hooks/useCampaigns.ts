import { useCallback, useEffect, useState } from 'react';

import type { Api } from '../api/client';
import type { CampaignsData } from '../types/campaigns';

export interface CampaignsState {
    data: CampaignsData | null;
    loading: boolean;
    failed: boolean;
    reload: () => Promise<void>;
}

/** The campaigns, loaded once and again after every change; while one is going out the page asks again every few seconds to show how far it is. */
export function useCampaigns(api: Api): CampaignsState {
    const [data, setData] = useState<CampaignsData | null>(null);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const reload = useCallback(async (): Promise<void> => {
        const result = await api.campaigns();
        if (result.ok) {
            setData(result.data);
            setFailed(false);
        } else {
            setFailed(true);
        }
        setLoading(false);
    }, [api]);

    useEffect(() => {
        void reload();
    }, [reload]);

    const going = data?.items.some((campaign) => campaign.status === 'sending') === true;
    useEffect(() => {
        if (!going) {
            return undefined;
        }
        const timer = setInterval(() => void reload(), 5000);

        return () => clearInterval(timer);
    }, [going, reload]);

    return { data, loading, failed, reload };
}
