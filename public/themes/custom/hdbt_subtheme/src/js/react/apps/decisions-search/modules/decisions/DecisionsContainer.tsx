import type { estypes } from '@elastic/elasticsearch';
import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import useSWRImmutable from 'swr/immutable';
import usePopState from '@/react/common/hooks/usePopState';

import { FormContainer } from './containers/FormContainer';
import { ResultsContainer } from './containers/ResultsContainer';
import { useAggsQueryString } from './hooks/useAggsQueryString';
import { aggsAtom, getElasticUrlAtom, syncFromUrlAtom } from './store';

export const DecisionsContainer = () => {
  const [aggs, setAggs] = useAtom(aggsAtom);
  const url = useAtomValue(getElasticUrlAtom);
  const aggsQueryString = useAggsQueryString();
  const syncFromUrl = useSetAtom(syncFromUrlAtom);
  usePopState(syncFromUrl);

  const fetcher = async () => {
    if (aggsQueryString.includes('\n')) {
      const response = await fetch(`${url}/paatokset_decisions,paatokset_policymakers/_msearch`, {
        body: aggsQueryString,
        headers: { 'Content-Type': 'application/x-ndjson' },
        method: 'POST',
      });

      const results = await response.json();
      return {
        // Merge the aggregations of every response into one object.
        aggregations: Object.fromEntries(
          results.responses.flatMap((res: { aggregations?: Record<string, estypes.AggregationsAggregate> }) =>
            Object.entries(res.aggregations ?? {}),
          ),
        ),
      };
    }

    return fetch(`${url}/paatokset_decisions/_search`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: aggsQueryString,
    }).then((res) => res.json());
  };

  const { data } = useSWRImmutable(aggsQueryString, fetcher);

  if (!aggs && data && data.aggregations) {
    setAggs(data.aggregations);
  }

  if (!aggs) {
    return null;
  }

  return (
    <>
      <FormContainer />
      <ResultsContainer />
    </>
  );
};
