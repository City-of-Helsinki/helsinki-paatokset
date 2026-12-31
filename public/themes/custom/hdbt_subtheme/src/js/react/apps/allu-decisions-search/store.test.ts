import { createStore } from 'jotai';
import { RESET } from 'jotai/utils';
import { afterEach, beforeEach, describe, expect, type MockInstance, test, vi } from 'vitest';
import {
  historySyncAtom,
  paramsToSelections,
  selectionsAtom,
  setSelectionsAtom,
  syncFromUrlAtom,
  urlAtom,
} from './store';

describe('allu decisions search url state', () => {
  let pushState: MockInstance<History['pushState']>;

  beforeEach(() => {
    window.history.replaceState({}, '', '/?unrelated=1');
    pushState = vi.spyOn(window.history, 'pushState');
  });

  afterEach(() => {
    pushState.mockRestore();
    window.history.replaceState({}, '', '/');
  });

  test('reading urlAtom does not push to history', () => {
    const store = createStore();
    store.set(selectionsAtom, { q: 'Mannerheimintie' });

    expect(store.get(urlAtom)).toBe('q=Mannerheimintie');
    expect(pushState).toHaveBeenCalledTimes(0);
  });

  test('setSelectionsAtom pushes all selections and keeps unrelated params', () => {
    const store = createStore();
    store.set(setSelectionsAtom, {
      q: 'Mannerheimintie',
      type: [
        { label: 'Event', value: 'EVENT' },
        { label: 'Area leasing', value: 'AREA_RENTAL' },
      ],
    });

    expect(pushState).toHaveBeenCalledTimes(1);
    const params = new URLSearchParams(window.location.search);
    expect(params.get('unrelated')).toBe('1');
    expect(params.get('q')).toBe('Mannerheimintie');
    expect(params.getAll('type')).toEqual(['Event', 'Area leasing']);
  });

  test('setSelectionsAtom does not push an unchanged url', () => {
    const store = createStore();
    store.set(setSelectionsAtom, { q: 'Mannerheimintie' });
    store.set(setSelectionsAtom, { q: 'Mannerheimintie' });

    expect(pushState).toHaveBeenCalledTimes(1);
  });

  test('reset clears the search params', () => {
    const store = createStore();
    store.set(setSelectionsAtom, { q: 'Mannerheimintie', page: '2' });
    store.set(setSelectionsAtom, RESET);

    expect(window.location.search).toBe('?unrelated=1');
  });

  test('syncFromUrlAtom restores selections without pushing to history', () => {
    const store = createStore();
    store.set(setSelectionsAtom, { q: 'Mannerheimintie' });
    pushState.mockClear();

    store.set(syncFromUrlAtom, new URLSearchParams('type=Event&start=1.1.2024&page=2'));

    expect(pushState).toHaveBeenCalledTimes(0);
    expect(store.get(selectionsAtom)).toEqual({
      page: '2',
      start: '1.1.2024',
      type: [{ label: 'Event', value: 'EVENT' }],
    });
    expect(store.get(historySyncAtom)).toBe(1);
  });

  test('paramsToSelections drops unknown types and empty values', () => {
    expect(paramsToSelections(new URLSearchParams('type=Unknown&type=Event&q='))).toEqual({
      type: [{ label: 'Event', value: 'EVENT' }],
    });
    expect(paramsToSelections(new URLSearchParams(''))).toEqual({});
  });
});
