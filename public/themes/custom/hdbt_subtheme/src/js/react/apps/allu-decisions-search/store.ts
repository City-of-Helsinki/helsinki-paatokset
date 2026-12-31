import { atom } from 'jotai';
import { RESET } from 'jotai/utils';
import { matchTypeValueFromLabel } from './helpers';

import type { Selections } from './types/Selections';

const URL_KEYS = ['end', 'page', 'q', 'type', 'start'];

/**
 * Parse selections from URL params. Unknown decision type labels are dropped.
 */
export const paramsToSelections = (params: URLSearchParams): Selections => {
  const selections: Selections = {};

  (['end', 'page', 'q', 'start'] as const).forEach((key) => {
    const value = params.get(key);
    if (value) {
      selections[key] = value;
    }
  });

  const type = params.getAll('type').flatMap((label) => {
    try {
      return [{ label, value: matchTypeValueFromLabel(label) }];
    } catch {
      return [];
    }
  });
  if (type.length) {
    selections.type = type;
  }

  return selections;
};

export const selectionsAtom = atom<Selections>(paramsToSelections(new URLSearchParams(window.location.search)));

const selectionsToURLParams = (currentParams: Selections) => {
  const params = new URLSearchParams();

  Object.entries(currentParams).forEach((entry) => {
    const [key, value] = entry;

    if (value && Array.isArray(value) && value.length) {
      value.forEach((option) => {
        params.append(key, option.label);
      });
    } else if (value && !Array.isArray(value)) {
      params.set(key, value);
    }
  });

  return params;
};

// Push selections to the URL, keeping any params that don't belong to the search.
const pushSelectionsToHistory = (selections: Selections) => {
  const params = selectionsToURLParams(selections);
  const newParams = new URLSearchParams(window.location.search);

  URL_KEYS.forEach((key) => {
    newParams.delete(key);
  });
  params.forEach((value, key) => {
    newParams.append(key, value);
  });

  const newUrl = new URL(window.location.toString());
  newUrl.search = newParams.toString();

  if (newUrl.toString() !== window.location.href) {
    window.history.pushState({}, '', newUrl.toString());
  }
};

export const setSelectionsAtom = atom(
  null,
  (get, set, value: Partial<Selections> | typeof RESET, partial: boolean = false) => {
    if (value === RESET) {
      set(selectionsAtom, {});
    } else {
      set(selectionsAtom, (currentValue) => (partial ? { ...currentValue, ...value } : value));
    }

    pushSelectionsToHistory(get(selectionsAtom));
  },
);

// Incremented on back / forward navigation, so the form can reset its local state.
export const historySyncAtom = atom<number>(0);

export const syncFromUrlAtom = atom(null, (_get, set, params: URLSearchParams) => {
  set(selectionsAtom, paramsToSelections(params));
  set(historySyncAtom, (count) => count + 1);
});

export const getPageAtom = atom((get) => {
  const selections = get(selectionsAtom);

  return selections?.page;
});

// Search params of the current selections. Used as the SWR key.
export const urlAtom = atom((get) => selectionsToURLParams(get(selectionsAtom)).toString());

declare const ELASTIC_DEV_URL: string | undefined;

const getElasticUrl = () => {
  const devUrl = typeof ELASTIC_DEV_URL !== 'undefined' ? ELASTIC_DEV_URL : '';

  return devUrl || drupalSettings?.helfi_react_search?.elastic_proxy_url || '';
};

export const getElasticUrlAtom = atom(getElasticUrl());
