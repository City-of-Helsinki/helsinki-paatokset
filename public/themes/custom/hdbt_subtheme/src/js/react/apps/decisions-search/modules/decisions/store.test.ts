import { createStore } from 'jotai';
import { afterEach, beforeEach, describe, expect, type MockInstance, test, vi } from 'vitest';
import { Components } from './enum/Components';
import { PolicymakerIndex } from './enum/IndexFields';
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

const dmBucket = (key: string, title: string) => ({ key, [PolicymakerIndex.TITLE]: { buckets: [{ key: title }] } });

const aggs = {
  [Components.CATEGORY]: { buckets: [{ key: '01' }, { key: '08' }] },
  [Components.DECISIONMAKER]: { buckets: [dmBucket('dm1', 'Kaupunginhallitus')] },
};

describe('decisions search url state', () => {
  let pushState: MockInstance<History['pushState']>;

  beforeEach(() => {
    pushState = vi.spyOn(window.history, 'pushState');
  });

  afterEach(() => {
    pushState.mockRestore();
    window.history.replaceState({}, '', '/');
  });

  test('paramsToState maps categories and decision makers from aggregations', () => {
    const { state, unresolved } = paramsToState(
      new URLSearchParams(
        `${Components.CATEGORY}=08,99&${Components.DECISIONMAKER}=dm1,dm2&${Components.TRUSTEES}=true`,
      ),
      aggs,
    );

    expect(state[Components.CATEGORY]).toEqual([{ label: 'Liikenne', value: '08' }]);
    expect(state[Components.DECISIONMAKER]).toEqual([{ label: 'Kaupunginhallitus', value: 'dm1' }]);
    expect(state[Components.TRUSTEES]).toBe(true);
    expect(unresolved).toEqual(['dm2']);
  });

  test('paramsToState labels decision makers from known labels', () => {
    const { state, unresolved } = paramsToState(
      new URLSearchParams(`${Components.DECISIONMAKER}=dm2`),
      aggs,
      new Map([['dm2', 'Kasvatus- ja koulutuslautakunta']]),
    );

    expect(state[Components.DECISIONMAKER]).toEqual([{ label: 'Kasvatus- ja koulutuslautakunta', value: 'dm2' }]);
    expect(unresolved).toEqual([]);
  });

  test('syncFromUrlAtom restores submitted and form state without pushing to history', () => {
    const store = createStore();
    store.set(aggsAtom, aggs);
    store.set(searchStateAtom, {
      ...(store.get(searchStateAtom) as SearchState),
      [Components.SEARCHBAR]: 'koulu',
      [Components.DECISIONMAKER]: [{ label: 'Kasvatus- ja koulutuslautakunta', value: 'dm2' }],
    });
    store.set(updateQueryAtom);
    expect(pushState).toHaveBeenCalledTimes(1);
    pushState.mockClear();

    // Back to a search with a decision maker that wasn't in the initial aggregations.
    store.set(syncFromUrlAtom, new URLSearchParams(`${Components.DECISIONMAKER}=dm2&${Components.CATEGORY}=01`));

    expect(pushState).toHaveBeenCalledTimes(0);
    const submitted = store.get(submittedStateAtom);
    expect(submitted?.[Components.SEARCHBAR]).toBeUndefined();
    expect(submitted?.[Components.DECISIONMAKER]).toEqual([{ label: 'Kasvatus- ja koulutuslautakunta', value: 'dm2' }]);
    expect(submitted?.[Components.CATEGORY]).toEqual([{ label: 'Henkilöstöasiat', value: '01' }]);
    expect(store.get(searchStateAtom)).toEqual(submitted);
    expect(store.get(historySyncAtom)).toBe(1);
  });

  test('syncFromUrlAtom leaves state alone for decision makers it has no label for', () => {
    // The atom reloads the page instead; jsdom doesn't implement reload.
    const store = createStore();
    store.set(aggsAtom, aggs);
    const before = store.get(submittedStateAtom);

    store.set(syncFromUrlAtom, new URLSearchParams(`${Components.DECISIONMAKER}=unknown`));

    expect(store.get(submittedStateAtom)).toBe(before);
    expect(store.get(historySyncAtom)).toBe(0);
  });
});
