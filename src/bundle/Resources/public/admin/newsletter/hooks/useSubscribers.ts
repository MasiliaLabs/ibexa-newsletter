import { useCallback, useEffect, useRef, useState } from 'react';

import { useDebounced } from '@masilia-admin-kit/useDebounced';

import type { Api } from '../api/client';
import type { Filters, SubscribersPage } from '../types/subscribers';

export const PAGE_SIZE = 25;

export interface SubscribersState {
    page: SubscribersPage | null;
    loading: boolean;
    failed: boolean;
    reload: () => Promise<void>;
}

/**
 * A page of subscribers under the filters. What is typed waits for a pause before it asks; an answer that comes after a newer question
 * is dropped, so that a slow search cannot replace the page of the one that followed it.
 */
export function useSubscribers(api: Api, filters: Filters, pageNumber: number): SubscribersState {
    const [page, setPage] = useState<SubscribersPage | null>(null);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);
    const latest = useRef(0);
    const query = useDebounced(filters.query, 300);
    const { site, list, status } = filters;

    const reload = useCallback(async (): Promise<void> => {
        const ticket = ++latest.current;
        setLoading(true);
        const result = await api.subscribers({ query, site, list, status }, pageNumber, PAGE_SIZE);
        if (ticket !== latest.current) {
            return;
        }
        if (result.ok) {
            setPage(result.data);
            setFailed(false);
        } else {
            setFailed(true);
        }
        setLoading(false);
    }, [api, query, site, list, status, pageNumber]);

    useEffect(() => {
        void reload();
    }, [reload]);

    return { page, loading, failed, reload };
}
