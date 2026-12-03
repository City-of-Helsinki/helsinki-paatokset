import { type RefObject, useEffect, useRef } from 'react';
import Icon from '@/react/common/Icon';

interface CalendarHeaderProps {
  selectedMonth: Date;
  isPreviousDisabled: boolean;
  onPrevious: () => void;
  onNext: () => void;
  // The start of the calendar, scrolled back into view when the month changes.
  scrollAnchorRef: RefObject<HTMLElement | null>;
}

const MONTH_LABELS = [
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
];

export const CalendarHeader = ({
  selectedMonth,
  isPreviousDisabled,
  onPrevious,
  onNext,
  scrollAnchorRef,
}: CalendarHeaderProps) => {
  const headingRef = useRef<HTMLHeadingElement>(null);
  const shouldFocusHeading = useRef(false);

  // Move focus to the month heading after the month has been changed with the
  // buttons, so the new month name is announced and focus is not lost when the
  // previous button becomes disabled. If the user has scrolled down the list,
  // scroll back to the start of the calendar.
  useEffect(() => {
    if (!shouldFocusHeading.current) {
      return;
    }
    shouldFocusHeading.current = false;
    headingRef.current?.focus({ preventScroll: true });

    const anchor = scrollAnchorRef.current;
    if (anchor) {
      // Respects the scroll-margin-top hdbt sets for the fixed mobile header.
      const scrollMargin = Number.parseFloat(getComputedStyle(anchor).scrollMarginTop) || 0;
      if (anchor.getBoundingClientRect().top < scrollMargin) {
        anchor.scrollIntoView({ block: 'start' });
      }
    }
  }, [selectedMonth, scrollAnchorRef]);

  const handlePrevious = () => {
    shouldFocusHeading.current = true;
    onPrevious();
  };

  const handleNext = () => {
    shouldFocusHeading.current = true;
    onNext();
  };

  return (
    <div className='meetings-calendar__header'>
      <h2 ref={headingRef} tabIndex={-1}>
        {Drupal.t(MONTH_LABELS[selectedMonth.getMonth()], {}, { context: 'Long month name' })}{' '}
        {selectedMonth.getFullYear()}
      </h2>
      <button
        type='button'
        className={`meetings-calendar__month-button meetings-calendar__month-button--previous${isPreviousDisabled ? ' meetings-calendar__month-button--disabled' : ''}`}
        onClick={handlePrevious}
        disabled={isPreviousDisabled}
        aria-label={Drupal.t('Previous month', {}, { context: 'Meetings calendar' })}
      >
        <Icon icon='angle-left' />
      </button>
      <button
        type='button'
        className='meetings-calendar__month-button meetings-calendar__month-button--next'
        onClick={handleNext}
        aria-label={Drupal.t('Next month', {}, { context: 'Meetings calendar' })}
      >
        <Icon icon='angle-right' />
      </button>
    </div>
  );
};
