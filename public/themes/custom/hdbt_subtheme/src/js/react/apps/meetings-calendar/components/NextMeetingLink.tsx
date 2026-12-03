import type { MouseEvent } from 'react';

interface NextMeetingLinkProps {
  targetId: string;
  onClick: () => void;
}

export const NextMeetingLink = ({ targetId, onClick }: NextMeetingLinkProps) => {
  const handleClick = (event: MouseEvent<HTMLAnchorElement>) => {
    // The target may be in another month, so the container switches the month
    // and moves focus once the meeting has been rendered.
    event.preventDefault();
    onClick();
  };

  return (
    <div className='meetings-calendar__next-meeting'>
      <a href={`#${targetId}`} onClick={handleClick}>
        {Drupal.t('Go to the next upcoming meeting', {}, { context: 'Meetings calendar' })}
      </a>
    </div>
  );
};
