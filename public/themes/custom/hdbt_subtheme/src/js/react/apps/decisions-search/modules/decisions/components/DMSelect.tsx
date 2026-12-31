import type { estypes } from '@elastic/elasticsearch';
import { Select, useSelectStorage } from 'hds-react';
import { useAtomValue, useSetAtom } from 'jotai';
import { useAtomCallback } from 'jotai/utils';
import { useCallback, useEffect } from 'react';
import { defaultMultiSelectTheme } from '@/react/common/constants/selectTheme';
import { getCurrentLanguage } from '@/react/common/helpers/GetCurrentLanguage';
import { clearAllSelectionsFromStorage, updateSelectionsInStorage } from '@/react/common/helpers/HDS';
import type { PolicyMaker } from '../../../common/types/PolicyMaker';
import { getBaseSearchTermQuery } from '../../../common/utils/Query';
import { Components } from '../enum/Components';
import { Events } from '../enum/Events';
import { PolicymakerIndex } from '../enum/IndexFields';
import { getDecisionMakersAtom, getElasticUrlAtom, historySyncAtom, setDecisionMakersAtom } from '../store';

const dataFields = ['title', 'trustee_name', 'field_last_name', 'field_first_name'];

const { currentLanguage } = drupalSettings.path;
const preferredLanguage = currentLanguage === 'sv' ? 'sv' : 'fi';

const getQuery = (searchTerm: string): Record<string, unknown> => ({
  _source: false,
  collapse: {
    field: PolicymakerIndex.FIELD_POLICYMAKER_ID,
    inner_hits: {
      _source: false,
      fields: [PolicymakerIndex.DECISIONMAKER_COMBINED_TITLE, PolicymakerIndex.FIELD_POLICYMAKER_ID],
      name: 'current_language',
      sort: [
        {
          _script: {
            type: 'number',
            script: {
              lang: 'painless',
              source: `doc['${PolicymakerIndex.SEARCH_API_LANGUAGE}'].value == '${preferredLanguage}' ? 0 : 1`,
            },
            order: 'asc',
          },
        },
        { _score: 'desc' },
      ],
    },
  },
  query: {
    bool: {
      should: [
        ...getBaseSearchTermQuery(searchTerm, dataFields),
        { wildcard: { [PolicymakerIndex.DECISIONMAKER_COMBINED_TITLE]: { value: `*${searchTerm.toLowerCase()}*` } } },
      ],
      minimum_should_match: 1,
      filter: [{ term: { [PolicymakerIndex.FIELD_POLICYMAKER_EXISTING]: true } }],
    },
  },
});

export const DMSelect = () => {
  const url = useAtomValue(getElasticUrlAtom);
  const setDecisionMakers = useSetAtom(setDecisionMakersAtom);
  const getDMSelectValue = useAtomCallback(useCallback((get) => get(getDecisionMakersAtom), []));
  // Changes on back / forward navigation: resets the storage from the restored selections.
  const historySync = useAtomValue(historySyncAtom);

  const onChange = (selectedOptions: Array<{ label: string; value: string }>) => {
    setDecisionMakers(selectedOptions);
    selectStorage.updateAllOptions((option, _group, _groupindex) => ({
      ...option,
      selected: selectedOptions.some((selection) => selection.value === option.value),
    }));
  };

  const getDecisionMakers = async (searchTerm: string, _selectedOptions: unknown[], _data: unknown) => {
    const response = await fetch(`${url}/paatokset_policymakers/_search`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ...getQuery(searchTerm.trim()) }),
    });

    const json = await response.json();
    const result: { options?: Array<{ label: string; value: string }> } = {};

    if (json?.hits?.hits) {
      result.options = json.hits.hits
        .filter(
          (hit: estypes.SearchHit<PolicyMaker>) =>
            hit.inner_hits?.current_language?.hits.hits?.[0]?.fields?.[PolicymakerIndex.FIELD_POLICYMAKER_ID],
        )
        .map((hit: estypes.SearchHit<PolicyMaker>) => {
          const innerHit = hit.inner_hits?.current_language?.hits.hits[0];
          return {
            value: String(innerHit?.fields?.[PolicymakerIndex.FIELD_POLICYMAKER_ID]),
            label: String(innerHit?.fields?.[PolicymakerIndex.DECISIONMAKER_COMBINED_TITLE]),
          };
        });
    }

    return result;
  };

  const selectStorage = useSelectStorage({
    disabled: false,
    id: Components.DECISIONMAKER,
    invalid: false,
    multiSelect: true,
    noTags: true,
    onChange,
    onSearch: getDecisionMakers,
    open: false,
    updateKey: String(historySync),
    options: (getDMSelectValue() as Array<{ label: string | undefined; value: string }>).map((dm) => ({
      ...dm,
      selected: true,
    })),
  });

  const clearAllSelections = () => {
    clearAllSelectionsFromStorage(selectStorage);
  };

  const updateSelections = () => {
    updateSelectionsInStorage(selectStorage, getDMSelectValue() as Array<{ label: string; value: string }>);
  };

  useEffect(() => {
    window.addEventListener(Events.DECISIONS_CLEAR_ALL, clearAllSelections);
    window.addEventListener(Events.DECISIONS_CLEAR_SINGLE_DM, updateSelections);

    return () => {
      window.removeEventListener(Events.DECISIONS_CLEAR_ALL, clearAllSelections);
      window.removeEventListener(Events.DECISIONS_CLEAR_SINGLE_DM, updateSelections);
    };
  });

  const props = selectStorage.getProps();
  const { children, ...restProps } = props;

  const filteredChildren = Array.isArray(children)
    ? children.filter((child): child is Exclude<typeof child, undefined> => child !== undefined)
    : children;

  return (
    <Select
      {...restProps}
      key={historySync}
      children={filteredChildren}
      className='hdbt-search__dropdown'
      theme={defaultMultiSelectTheme}
      texts={{
        label: Drupal.t('Decision-maker / Division', {}, { context: 'Decisions search' }),
        language: getCurrentLanguage(window.drupalSettings.path.currentLanguage),
        placeholder: Drupal.t('All decision-makers and divisions', {}, { context: 'Decisions search' }),
      }}
    />
  );
};
