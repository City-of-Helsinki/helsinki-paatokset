export interface Meeting {
  title: string;
  policymaker: string;
  policymakerName: string | null;
  // Unix timestamp (seconds) of the meeting start.
  meetingDate: number;
  meetingMoved: boolean;
  meetingCancelled: boolean;
  startTime: string;
  decisionLink: string | null;
  minutesLink: string | null;
  motionsListLink: string | null;
}

export type MeetingsByDate = Record<string, Meeting[]>;

export interface CalendarDay {
  date: string;
  meetings: Meeting[];
}

// Location of the next upcoming meeting in the calendar grid.
export interface NextMeeting {
  date: string;
  index: number;
  elementId: string;
}
