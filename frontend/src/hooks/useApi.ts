import { useEffect, useState } from 'react';
import { api } from '../lib/api';

export type Remote<T> =
  | { status: 'loading' }
  | { status: 'error'; message: string }
  | { status: 'ok'; data: T };

/** GET `path` and track loading / error / data. Cancels the request if the component goes away or `path` changes. */
export function useApi<T>(path: string): Remote<T> {
  const [state, setState] = useState<Remote<T>>({ status: 'loading' });

  useEffect(() => {
    const ctrl = new AbortController();
    setState({ status: 'loading' });
    api<T>(path, { signal: ctrl.signal })
      .then((data) => setState({ status: 'ok', data }))
      .catch((e: unknown) => {
        if (ctrl.signal.aborted) return;
        setState({ status: 'error', message: e instanceof Error ? e.message : 'Something went wrong' });
      });
    return () => ctrl.abort();
  }, [path]);

  return state;
}
