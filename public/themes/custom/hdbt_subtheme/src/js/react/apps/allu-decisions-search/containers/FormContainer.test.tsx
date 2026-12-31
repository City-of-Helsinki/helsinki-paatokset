import { act, render, screen } from '@testing-library/react';
import { createStore, Provider } from 'jotai';
import { afterEach, describe, expect, test } from 'vitest';
import { setSelectionsAtom, syncFromUrlAtom } from '../store';
import { FormContainer } from './FormContainer';

describe('allu decisions search form', () => {
  afterEach(() => {
    window.history.replaceState({}, '', '/');
  });

  test('shows restored selections after back / forward navigation', () => {
    const store = createStore();
    act(() => store.set(setSelectionsAtom, { q: 'Mannerheimintie' }));

    render(
      <Provider store={store}>
        <FormContainer />
      </Provider>,
    );
    expect(screen.getByRole('searchbox', { name: /Name of street or park/ })).toHaveProperty(
      'value',
      'Mannerheimintie',
    );

    act(() => store.set(syncFromUrlAtom, new URLSearchParams('q=Aleksanterinkatu&start=1.1.2024&end=2.1.2024')));

    expect(screen.getByRole('searchbox', { name: /Name of street or park/ })).toHaveProperty(
      'value',
      'Aleksanterinkatu',
    );
    expect(document.querySelector('#date-range-select-title [aria-hidden="true"]')?.textContent).toBe(
      '1.1.2024 - 2.1.2024',
    );
  });
});
