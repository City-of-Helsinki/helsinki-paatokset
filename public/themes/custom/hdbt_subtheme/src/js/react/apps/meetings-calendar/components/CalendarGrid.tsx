import { formatDayShort, parseLocalDate } from '../helpers/date';
import type { CalendarDay as CalendarDayData, NextMeeting } from '../types/Meeting';
import { MeetingRow } from './MeetingRow';

interface CalendarDayProps {
  day: CalendarDayData;
  isToday: boolean;
  nextMeeting: NextMeeting | null;
}

const WEEKDAY_LABELS: Record<number, string> = {
  0: 'Sunday',
  1: 'Monday',
  2: 'Tuesday',
  3: 'Wednesday',
  4: 'Thursday',
  5: 'Friday',
  6: 'Saturday',
};

const CalendarDay = ({ day, isToday, nextMeeting }: CalendarDayProps) => {
  const date = parseLocalDate(day.date);
  const hasMeetings = day.meetings.length > 0;

  const classes = [
    'meetings-calendar__day',
    isToday && 'calendar-day__today',
    !hasMeetings && 'meetings-calendar__day--no-meetings',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <li className={classes} aria-current={isToday ? 'date' : undefined}>
      <h3 className='meetings-calendar__day__header'>
        <span>{Drupal.t(WEEKDAY_LABELS[date.getDay()], {}, { context: 'Meeting calendar weekday.' })}</span>
        <span>{formatDayShort(date)}.</span>
      </h3>
      {hasMeetings ? (
        day.meetings.map((meeting, index) => (
          <MeetingRow
            key={`${meeting.policymaker}-${meeting.startTime}-${meeting.title}`}
            meeting={meeting}
            date={date}
            focusTargetId={
              nextMeeting?.date === day.date && nextMeeting.index === index ? nextMeeting.elementId : undefined
            }
          />
        ))
      ) : (
        <div className='meetings-calendar__meeting__title'>{Drupal.t('No meetings')}</div>
      )}
    </li>
  );
};

interface CalendarGridProps {
  days: CalendarDayData[];
  todayDate: string;
  nextMeeting: NextMeeting | null;
}

export const CalendarGrid = ({ days, todayDate, nextMeeting }: CalendarGridProps) => (
  <ul className='meetings-calendar__grid'>
    {days.map((day) => (
      <CalendarDay key={day.date} day={day} isToday={day.date === todayDate} nextMeeting={nextMeeting} />
    ))}
  </ul>
);
