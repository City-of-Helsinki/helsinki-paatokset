import type { MeetingsByDate, NextMeeting } from '../types/Meeting';
import { parseLocalDate } from './date';

export const NEXT_MEETING_ELEMENT_ID = 'meetings-calendar-next-meeting';

const isWeekend = (date: string): boolean => {
  const weekday = parseLocalDate(date).getDay();
  return weekday === 0 || weekday === 6;
};

// Finds the next meeting starting after `now`. Weekend days are skipped since
// they are not rendered in the calendar grid. Cancelled meetings are skipped.
export const findNextMeeting = (meetings: MeetingsByDate, todayDate: string, now: Date): NextMeeting | null => {
  const nowSeconds = now.getTime() / 1000;
  let next: NextMeeting | null = null;
  let nextTimestamp = Number.POSITIVE_INFINITY;

  for (const [date, dayMeetings] of Object.entries(meetings)) {
    if (date < todayDate || isWeekend(date)) {
      continue;
    }

    for (const [index, meeting] of dayMeetings.entries()) {
      if (meeting.meetingCancelled || meeting.meetingDate <= nowSeconds || meeting.meetingDate >= nextTimestamp) {
        continue;
      }
      next = { date, index, elementId: NEXT_MEETING_ELEMENT_ID };
      nextTimestamp = meeting.meetingDate;
    }
  }

  return next;
};
