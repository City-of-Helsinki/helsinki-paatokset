// biome-ignore-all lint/suspicious/useIterableCallbackReturn: @todo UHF-12501
import type { estypes } from '@elastic/elasticsearch';
import { useAtomValue } from 'jotai';
import { useMemo } from 'react';
import { parseHDSDate, toLocalISO } from '@/react/common/helpers/dateUtils';
import { OrganizationTypes } from '../../../common/enum/OrganizationTypes';
import { isOperatorSearch } from '../../../common/utils/OperatorSearch';
import { getAdvancedBoostQuery, getBaseSearchTermQuery } from '../../../common/utils/Query';
import { Components } from '../enum/Components';
import { DecisionIndex } from '../enum/IndexFields';
import { SortOptions } from '../enum/SortOptions';
import { submittedStateAtom } from '../store';

// Boosted fields for full text search
const dataFields = [`${DecisionIndex.SUBJECT}^5`, `${DecisionIndex.ISSUE_SUBJECT}^2`];

// Fields to be returned in search results
const fields = [
  DecisionIndex.CATEGORY_NAME,
  DecisionIndex.DECISION_URL,
  DecisionIndex.POLICYMAKER_ID,
  DecisionIndex.IS_DECISION,
  DecisionIndex.ID,
  DecisionIndex.ISSUE_SUBJECT,
  DecisionIndex.MEETING_DATE,
  DecisionIndex.MORE_DECISIONS,
  DecisionIndex.ORG_NAME,
  DecisionIndex.ORG_TYPE,
  DecisionIndex.SUBJECT,
  DecisionIndex.UNIQUE_ISSUE_ID,
];

export const useDecisionsQuery = (customSearchTerm?: string): Record<string, unknown> | string | null => {
  const submittedState = useAtomValue(submittedStateAtom);

  return useMemo(() => {
    if (!submittedState) {
      return null;
    }

    const filter: estypes.QueryDslQueryContainer[] = [{ exists: { field: DecisionIndex.MEETING_DATE } }];
    const should: estypes.QueryDslQueryContainer[] = [];

    const getSearchTerm = () => {
      if (customSearchTerm) {
        return customSearchTerm;
      }
      return submittedState[Components.SEARCHBAR]?.toString().trim();
    };

    const searchTerm = getSearchTerm();
    if (searchTerm?.toString().length) {
      getBaseSearchTermQuery(searchTerm, dataFields).forEach((item) => should.push(item));
      getAdvancedBoostQuery(searchTerm, DecisionIndex.SUBJECT).forEach((item) => should.push(item));
      [DecisionIndex.DECISION_CONTENT, DecisionIndex.DECISION_MOTION].forEach((field) =>
        should.push({ constant_score: { filter: { match: { [field]: searchTerm } }, boost: 1.0 } }),
      );
    }

    if (searchTerm && isOperatorSearch(searchTerm)) {
      filter.push({ simple_query_string: { query: searchTerm, default_operator: 'or', analyze_wildcard: true } });
    }

    const categoryFilter = submittedState[Components.CATEGORY];
    if (Array.isArray(categoryFilter) && categoryFilter.length) {
      filter.push({
        terms: { top_category_code: categoryFilter.map((category: { value: string }) => category.value) },
      });
    }

    const fromFilter = submittedState[Components.FROM];
    const toFilter = submittedState[Components.TO];
    const dateRange: { gte?: string; lte?: string } = {};

    if (typeof fromFilter === 'string' && fromFilter) {
      const from = parseHDSDate(fromFilter);
      if (from) dateRange.gte = toLocalISO(from).slice(0, 10);
    }
    if (typeof toFilter === 'string' && toFilter) {
      const to = parseHDSDate(toFilter);
      if (to) dateRange.lte = toLocalISO(to).slice(0, 10);
    }

    if (dateRange.gte || dateRange.lte) {
      filter.push({ range: { meeting_date: dateRange } });
    }

    const dmSelection = submittedState[Components.DECISIONMAKER];
    if (Array.isArray(dmSelection) && dmSelection.length) {
      filter.push({ terms: { [DecisionIndex.POLICYMAKER_ID]: dmSelection.map((dm: { value: string }) => dm.value) } });
    }

    const orgTypeFilters: estypes.QueryDslQueryContainer[] = [];
    if (submittedState[Components.BODIES] === true) {
      orgTypeFilters.push({
        bool: {
          must_not: {
            terms: { [DecisionIndex.ORG_TYPE]: [OrganizationTypes.TRUSTEE, OrganizationTypes.PUBLIC_OFFICIAL] },
          },
        },
      });
    }
    if (submittedState[Components.TRUSTEES] === true) {
      orgTypeFilters.push({ term: { [DecisionIndex.ORG_TYPE]: OrganizationTypes.PUBLIC_OFFICIAL } });
    }
    if (orgTypeFilters.length) {
      filter.push({ bool: { should: orgTypeFilters, minimum_should_match: 1 } });
    }

    const boolQuery: estypes.QueryDslBoolQuery = { filter };
    if (should.length) {
      boolQuery.should = should;
      boolQuery.minimum_should_match = 1;
    }
    const query: estypes.QueryDslQueryContainer = { bool: boolQuery };

    const size = 10;
    const pageValue = Number(submittedState[Components.PAGE]);
    const page = Number.isNaN(pageValue) || pageValue < 1 ? 1 : pageValue;

    const sort: Array<Record<string, string>> = [];
    const sortSelection = submittedState[Components.SORT];
    switch (sortSelection) {
      case SortOptions.OLDEST:
        sort.push({ [DecisionIndex.MEETING_DATE]: 'asc' });
        break;
      case SortOptions.NEWEST:
        sort.push({ [DecisionIndex.MEETING_DATE]: 'desc' });
        break;
      default:
        sort.push({ _score: 'desc' });
        sort.push({ [DecisionIndex.MEETING_DATE]: 'desc' });
        break;
    }

    const { currentLanguage } = drupalSettings.path;
    const preferredLanguage = currentLanguage === 'sv' ? 'sv' : 'fi';
    const innerHitSort: Array<Record<string, unknown>> = [
      {
        _script: {
          type: 'number',
          script: {
            lang: 'painless',
            source: `doc['${DecisionIndex.SEARCH_API_LANGUAGE}'].value == '${preferredLanguage}' ? 0 : 1`,
          },
          order: 'asc',
        },
      },
    ];
    switch (sortSelection) {
      case SortOptions.OLDEST:
        innerHitSort.unshift({ [DecisionIndex.MEETING_DATE]: 'asc' });
        break;
      case SortOptions.NEWEST:
        innerHitSort.unshift({ [DecisionIndex.MEETING_DATE]: 'desc' });
        break;
      default:
        innerHitSort.unshift({ [DecisionIndex.MEETING_DATE]: 'desc' });
        innerHitSort.unshift({ _score: 'desc' });
        break;
    }

    const result = {
      _source: false,
      aggs: { total_issues: { cardinality: { field: DecisionIndex.UNIQUE_ISSUE_ID, precision_threshold: 10000 } } },
      collapse: {
        field: DecisionIndex.UNIQUE_ISSUE_ID,
        inner_hits: { _source: false, fields, name: 'preferred_version', sort: innerHitSort },
      },
      from: size * (page - 1),
      query: {
        function_score: {
          query,
          functions: [
            { gauss: { [DecisionIndex.MEETING_DATE]: { decay: 0.5, origin: 'now', scale: '365d' } }, weight: 50 },
          ],
          boost_mode: 'sum',
          score_mode: 'sum',
        },
      },
      size,
      sort,
    };

    if (customSearchTerm) {
      return result;
    }

    return JSON.stringify(result);
  }, [submittedState, customSearchTerm]);
};
