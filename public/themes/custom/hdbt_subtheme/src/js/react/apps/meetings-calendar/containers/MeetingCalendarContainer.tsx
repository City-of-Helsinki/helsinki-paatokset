import * as Sentry from '@sentry/react';
import { LoadingSpinner } from 'hds-react';
import { type MouseEvent, useEffect, useMemo, useRef, useState } from 'react';
import useSWR, { preload } from 'swr';
import { formatHTMLDate } from '@/react/common/helpers/dateUtils';
import ResultsError from '@/react/common/ResultsError';
import { CalendarGrid } from '../components/CalendarGrid';
import { CalendarHeader } from '../components/CalendarHeader';
import { getCalendarDates } from '../helpers/calendarDays';
import { addCalendarMonths, formatMonth, getChunkStart, MONTHS_PER_CHUNK, parseLocalDate } from '../helpers/date';
import { findNextMeeting } from '../helpers/nextMeeting';
import { useIsStuck } from '../helpers/useIsStuck';
import type { CalendarDay, MeetingsByDate } from '../types/Meeting';

// Each request returns meetings for MONTHS_PER_CHUNK months starting from chunkStart.
const getMeetingsUrl = (chunkStart: Date): string =>
  `${window.location.origin}/${drupalSettings.path.currentLanguage}/ahjo_api/meetings?month=${formatMonth(chunkStart)}`;

const fetchMeetings = async (url: string): Promise<MeetingsByDate> => {
  const response = await fetch(url);

  if (!response.ok) {
    const error = new Error(`Meeting calendar request failed with status ${response.status}`);
    Sentry.captureException(error);
    throw error;
  }

  const json = await response.json();
  return json.data ?? {};
};

const today = new Date();
const todayDate = formatHTMLDate(today);
const initialMonth = new Date(today.getFullYear(), today.getMonth(), 1);
const originStartMonth = addCalendarMonths(initialMonth, -12);

// The next upcoming meeting is searched from the chunk containing today and,
// if it has no upcoming meetings left, from the following chunk.
const currentChunkUrl = getMeetingsUrl(getChunkStart(initialMonth));
const followingChunkUrl = getMeetingsUrl(addCalendarMonths(getChunkStart(initialMonth), MONTHS_PER_CHUNK));

export const MeetingCalendarContainer = () => {
  const [selectedMonth, setSelectedMonth] = useState(initialMonth);
  const [focusNextMeeting, setFocusNextMeeting] = useState(false);
  const calendarRef = useRef<HTMLDivElement>(null);
  const headerRef = useRef<HTMLDivElement>(null);
  const isHeaderStuck = useIsStuck(headerRef);

  const chunkStart = getChunkStart(selectedMonth);
  const { data: meetings, error } = useSWR(getMeetingsUrl(chunkStart), fetchMeetings);
  const isReady = Boolean(meetings);

  // Start loading the adjacent chunk when the user reaches the edge of the
  // current one, so that moving to the next month does not show a spinner.
  useEffect(() => {
    const chunk = getChunkStart(selectedMonth);
    const monthInChunk = selectedMonth.getMonth() - chunk.getMonth();

    if (monthInChunk === MONTHS_PER_CHUNK - 1) {
      preload(getMeetingsUrl(addCalendarMonths(chunk, MONTHS_PER_CHUNK)), fetchMeetings);
    }

    if (monthInChunk === 0 && addCalendarMonths(chunk, -1) >= originStartMonth) {
      preload(getMeetingsUrl(addCalendarMonths(chunk, -MONTHS_PER_CHUNK)), fetchMeetings);
    }
  }, [selectedMonth]);

  const isPreviousDisabled = addCalendarMonths(selectedMonth, -1) < originStartMonth;

  const days = useMemo<CalendarDay[]>(() => {
    if (!meetings) {
      return [];
    }
    return getCalendarDates(selectedMonth.getFullYear(), selectedMonth.getMonth() + 1).map((day) => ({
      ...day,
      meetings: meetings[day.date] ?? [],
    }));
  }, [meetings, selectedMonth]);

  // SWR deduplicates these with the selected chunk request when the urls match.
  const { data: currentChunkMeetings } = useSWR(currentChunkUrl, fetchMeetings);
  const nextInCurrentChunk = useMemo(
    () => (currentChunkMeetings ? findNextMeeting(currentChunkMeetings, todayDate, new Date()) : null),
    [currentChunkMeetings],
  );
  const { data: followingChunkMeetings } = useSWR(
    currentChunkMeetings && !nextInCurrentChunk ? followingChunkUrl : null,
    fetchMeetings,
  );
  const nextMeeting = useMemo(
    () =>
      nextInCurrentChunk ??
      (followingChunkMeetings ? findNextMeeting(followingChunkMeetings, todayDate, new Date()) : null),
    [nextInCurrentChunk, followingChunkMeetings],
  );

  // Move focus to the next meeting once its month has been rendered.
  useEffect(() => {
    if (!focusNextMeeting || !nextMeeting) {
      return;
    }
    const target = document.getElementById(nextMeeting.elementId);
    if (!target && !isReady) {
      return;
    }
    if (target) {
      target.focus();
      target.scrollIntoView({ block: 'center' });
    }
    setFocusNextMeeting(false);
  }, [focusNextMeeting, nextMeeting, isReady]);

  // The target may be in another month, so switch the month first and move
  // focus once the meeting has been rendered.
  const handleNextMeeting = (event: MouseEvent<HTMLAnchorElement>) => {
    event.preventDefault();
    if (!nextMeeting) {
      return;
    }
    const meetingDate = parseLocalDate(nextMeeting.date);
    const meetingMonth = new Date(meetingDate.getFullYear(), meetingDate.getMonth(), 1);
    setSelectedMonth((current) => (current.getTime() === meetingMonth.getTime() ? current : meetingMonth));
    setFocusNextMeeting(true);
  };

  const handlePrevious = () => {
    setSelectedMonth((current) => {
      const previous = addCalendarMonths(current, -1);
      return previous < originStartMonth ? current : previous;
    });
  };

  const handleNext = () => {
    setSelectedMonth((current) => addCalendarMonths(current, 1));
  };

  return (
    <div ref={calendarRef}>
      {/* The header stays mounted while a chunk is loading, so focus moved to
          the month heading is not lost when the month changes. */}
      <div
        ref={headerRef}
        className={`meetings-calendar__header-container${isHeaderStuck ? ' meetings-calendar__header-container--stuck' : ''}`}
      >
        <CalendarHeader
          selectedMonth={selectedMonth}
          isPreviousDisabled={isPreviousDisabled}
          onPrevious={handlePrevious}
          onNext={handleNext}
          scrollAnchorRef={calendarRef}
        />
        {nextMeeting && (
          <div className='meetings-calendar__next-meeting'>
            <a href={`#${nextMeeting.elementId}`} onClick={handleNextMeeting}>
              {Drupal.t('Go to the next upcoming meeting', {}, { context: 'Meetings calendar' })}
            </a>
          </div>
        )}
      </div>
      {error && <ResultsError error={error} />}
      {!isReady && !error && <LoadingSpinner loadingText='' loadingFinishedText='' className='hds-loading-spinner' />}
      {isReady && (
        <div className='container'>
          <CalendarGrid days={days} todayDate={todayDate} nextMeeting={nextMeeting} />
        </div>
      )}
    </div>
  );
};
