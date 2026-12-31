import type { estypes } from '@elastic/elasticsearch';
import { atom } from 'jotai';
import { Components } from './enum/Components';

declare const ELASTIC_DEV_URL: string | undefined;

const ROOT_ID = 'paatokset_search';

const getElasticUrl = () => {
  const devUrl = typeof ELASTIC_DEV_URL !== 'undefined' ? ELASTIC_DEV_URL : '';
  if (devUrl) return devUrl;
  const rootElement = document.getElementById(ROOT_ID);
  return rootElement?.dataset.url || '';
};

export const getElasticUrlAtom = atom(getElasticUrl());

export type SelectOption = { label: string | undefined; value: string };

export interface SearchState {
  [Components.SEARCHBAR]: string | undefined;
  [Components.SECTOR]: SelectOption[];
  [Components.PAGE]: number;
}

const defaultState: SearchState = {
  [Components.SEARCHBAR]: undefined,
  [Components.SECTOR]: [],
  [Components.PAGE]: 1,
};

const initialParams = new URLSearchParams(window.location.search);
export const initialParamsAtom = atom(initialParams);

// Track if results should be shown
export const searchActiveAtom = atom(true);

type aggType = { [key: string]: estypes.AggregationsAggregate };

/**
 * Parse search state from URL params. Sector values are kept only if they
 * exist in the loaded aggregations.
 */
export const paramsToState = (params: URLSearchParams, aggs: aggType | undefined): SearchState => {
  const state = { ...defaultState };

  Object.entries(defaultState).forEach(([key, value]) => {
    if (
      key === Components.SECTOR &&
      params.get(key)?.length &&
      (aggs?.[key] as estypes.AggregationsStringTermsAggregate)?.buckets?.length
    ) {
      const sectorParam = params.get(key);
      const sectorAgg = aggs?.[key] as estypes.AggregationsStringTermsAggregate;
      const buckets = sectorAgg.buckets as estypes.AggregationsStringTermsBucket[];
      const selectedOptions = sectorParam?.split(',').filter((param) => buckets.some((bucket) => bucket.key === param));
      if (selectedOptions?.length) {
        (state as Record<string, unknown>)[key] = selectedOptions.map((option) => ({
          label: option,
          value: option,
        }));
      }
    } else if (key !== Components.SECTOR) {
      const param = params.get(key);
      if (typeof value === 'number' && param !== null) {
        const parsedValue = Number.parseInt(param, 10);
        if (!Number.isNaN(parsedValue)) {
          (state as Record<string, unknown>)[key] = parsedValue;
        }
      } else if (param !== null) {
        (state as Record<string, unknown>)[key] = param;
      }
    }
  });

  return state;
};

// Incremented on back / forward navigation, so components that keep their own
// state (the HDS Search input) can be remounted with the restored values.
export const historySyncAtom = atom<number>(0);

const aggsBaseAtom = atom<aggType | undefined>(undefined);
export const aggsAtom = atom(
  (get) => get(aggsBaseAtom),
  (_get, set, aggs: aggType) => {
    const initialState = paramsToState(initialParams, aggs);

    set(searchStateAtom, initialState);
    set(submittedBaseAtom, initialState);
    set(aggsBaseAtom, aggs);
  },
);

const stateToURLParams = (state: typeof defaultState) => {
  const params = new URLSearchParams();
  Object.entries({ ...state }).forEach(([key, value]) => {
    if (Array.isArray(value) && value.length) {
      params.append(key, value.map((item: { value: string }) => item.value).join(','));
    } else if (typeof value === 'string' || typeof value === 'number') {
      params.set(key, String(value));
    }
  });
  const url = new URL(window.location.href);
  const oldUrlString = url.toString();
  url.search = params.toString();

  if (oldUrlString === url.toString()) {
    return;
  }

  window.history.pushState({}, '', url.toString());
};

export const searchStateAtom = atom<SearchState | undefined>(undefined);
const submittedBaseAtom = atom<SearchState | undefined>(undefined);
export const submittedStateAtom = atom(
  (get) => get(submittedBaseAtom),
  (_get, set, newValue: SearchState) => {
    set(submittedBaseAtom, newValue);
    set(searchStateAtom, newValue);
    stateToURLParams(newValue);
  },
);

// Sync state from the URL after browser back / forward navigation.
// Sets the base atoms directly so history is never pushed: that would wipe the
// forward history.
export const syncFromUrlAtom = atom(null, (get, set, params: URLSearchParams) => {
  const aggs = get(aggsBaseAtom);
  if (!aggs) {
    return;
  }

  const state = paramsToState(params, aggs);
  set(submittedBaseAtom, state);
  set(searchStateAtom, state);
  set(historySyncAtom, (count) => count + 1);
});

export const resetStateAtom = atom(null, (_get, set) => {
  set(searchStateAtom, defaultState);
  set(submittedStateAtom, defaultState);
});

export const updateQueryAtom = atom(null, (get, set, _newValue?: typeof defaultState) => {
  const searchState = get(searchStateAtom);
  const newState = searchState ? { ...searchState, [Components.PAGE]: 1 } : defaultState;

  // Activate search on first submit
  if (!get(searchActiveAtom)) {
    set(searchActiveAtom, true);
  }

  set(submittedStateAtom, newState);
});

export const getSearchTermAtom = atom((get) => {
  const state = { ...get(searchStateAtom) };
  return state[Components.SEARCHBAR];
});

export const setSearchTermAtom = atom(null, (get, set, value: string | undefined) => {
  const currentState = get(searchStateAtom);
  const state = currentState
    ? { ...currentState, [Components.SEARCHBAR]: value }
    : { ...defaultState, [Components.SEARCHBAR]: value };

  set(searchStateAtom, state);
});

export const getPageAtom = atom<number>((get) => {
  const state = get(submittedStateAtom);
  return state?.[Components.PAGE] ?? 1;
});

export const setPageAtom = atom(null, (get, set, value: number) => {
  const currentState = get(submittedStateAtom);
  const state = currentState
    ? { ...currentState, [Components.PAGE]: value }
    : { ...defaultState, [Components.PAGE]: value };
  set(submittedStateAtom, state);
});

export const getSectorAtom = atom((get) => get(searchStateAtom)?.[Components.SECTOR] ?? []);

export const setSectorAtom = atom(null, (get, set, value: SelectOption[]) => {
  const state = { ...get(searchStateAtom) } as SearchState;
  state[Components.SECTOR] = value;
  set(searchStateAtom, state);
});

export const initializedAtom = atom<boolean>(false);
