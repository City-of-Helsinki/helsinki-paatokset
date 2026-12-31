import { createStore } from 'jotai';
import { afterEach, beforeEach, describe, expect, type MockInstance, test, vi } from 'vitest';
import { Components } from './enum/Components';
import {
  aggsAtom,
  historySyncAtom,
  paramsToState,
  type SearchState,
  searchStateAtom,
  submittedStateAtom,
  syncFromUrlAtom,
  updateQueryAtom,
} from './store';

const aggs = {
  [Components.SECTOR]: { buckets: [{ key: 'Kaupunkiympäristö' }, { key: 'Kasvatus' }] },
};

describe('policymakers search url state', () => {
  let pushState: MockInstance<History['pushState']>;

  beforeEach(() => {
    pushState = vi.spyOn(window.history, 'pushState');
  });

  afterEach(() => {
    pushState.mockRestore();
    window.history.replaceState({}, '', '/');
  });

  test('paramsToState keeps only known sectors', () => {
    const state = paramsToState(new URLSearchParams(`${Components.SECTOR}=Kasvatus,Unknown&page=3`), aggs);

    expect(state[Components.SECTOR]).toEqual([{ label: 'Kasvatus', value: 'Kasvatus' }]);
    expect(state[Components.PAGE]).toBe(3);
  });

  test('paramsToState ignores sectors when aggregations are missing', () => {
    const state = paramsToState(new URLSearchParams(`${Components.SECTOR}=Kasvatus`), {});

    expect(state[Components.SECTOR]).toEqual([]);
  });

  test('syncFromUrlAtom restores submitted and form state without pushing to history', () => {
    const store = createStore();
    store.set(aggsAtom, aggs);
    store.set(searchStateAtom, { ...(store.get(searchStateAtom) as SearchState), [Components.SEARCHBAR]: 'lauta' });
    store.set(updateQueryAtom);
    expect(pushState).toHaveBeenCalledTimes(1);
    pushState.mockClear();

    store.set(syncFromUrlAtom, new URLSearchParams(`${Components.SECTOR}=Kasvatus`));

    expect(pushState).toHaveBeenCalledTimes(0);
    expect(store.get(submittedStateAtom)?.[Components.SEARCHBAR]).toBeUndefined();
    expect(store.get(submittedStateAtom)?.[Components.SECTOR]).toEqual([{ label: 'Kasvatus', value: 'Kasvatus' }]);
    expect(store.get(searchStateAtom)).toEqual(store.get(submittedStateAtom));
  });

  test('syncFromUrlAtom keeps the search term case and remounts the search input', () => {
    const store = createStore();
    store.set(aggsAtom, aggs);
    const historySync = store.get(historySyncAtom);

    store.set(syncFromUrlAtom, new URLSearchParams(`${Components.SEARCHBAR}=lääkäri`));

    expect(store.get(submittedStateAtom)?.[Components.SEARCHBAR]).toBe('lääkäri');
    expect(store.get(searchStateAtom)?.[Components.SEARCHBAR]).toBe('lääkäri');
    expect(store.get(historySyncAtom)).toBe(historySync + 1);
  });

  test('syncFromUrlAtom does nothing before aggregations are loaded', () => {
    const store = createStore();
    store.set(syncFromUrlAtom, new URLSearchParams(`${Components.SECTOR}=Kasvatus`));

    expect(store.get(submittedStateAtom)).toBeUndefined();
  });
});
