import { useCallback, useEffect, useState } from 'react';

/**
 * Loads data from the API for a page.
 *
 *   request : (signal) => promise     the API call
 *   key     : string                  when it changes, the data is loaded again
 *
 * Returns { loading, data, error, reload, mutate }.
 *   reload() asks the server again; mutate(fn) changes the loaded data in place
 *   (for example after a delete or a status change).
 *
 * The result is remembered together with the key it belongs to. If the key has
 * moved on, the result is stale and "loading" is true. This way nothing needs to
 * call setState directly inside the effect, only when the answer arrives.
 */
export function useRequest(request, key) {
  const [reloads, setReloads] = useState(0);
  const fullKey = `${key}#${reloads}`;
  const [state, setState] = useState({ key: null, data: null, error: null });

  useEffect(() => {
    const controller = new AbortController();

    request(controller.signal)
      .then((data) => setState({ key: fullKey, data, error: null }))
      .catch((error) => {
        if (controller.signal.aborted) return; // a newer request replaced this one
        setState({ key: fullKey, data: null, error });
      });

    return () => controller.abort();
    // `request` is a new function on every render; the key says when to reload.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fullKey]);

  const current = state.key === fullKey;

  const reload = useCallback(() => setReloads((n) => n + 1), []);

  const mutate = useCallback(
    (update) =>
      setState((previous) => (previous.key === fullKey && previous.data ? { ...previous, data: update(previous.data) } : previous)),
    [fullKey],
  );

  return {
    loading: !current,
    data: current ? state.data : null,
    error: current ? state.error : null,
    reload,
    mutate,
  };
}
