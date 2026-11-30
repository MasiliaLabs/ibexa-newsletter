import { useCallback, useEffect, useState } from 'react';

import type { Api } from '../api/client';
import type { ListsData } from '../types/lists';

export interface ListsState {
    data: ListsData | null;
    loading: boolean;
    failed: boolean;
    reload: () => Promise<void>;
}

/** The lists with their counts and what the user may do, loaded once and again after every change. */
export function useLists(api: Api): ListsState {
    const [data, setData] = useState<ListsData | null>(null);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const reload = useCallback(async (): Promise<void> => {
        const result = await api.lists();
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

    return { data, loading, failed, reload };
}
