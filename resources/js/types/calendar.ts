/**
 * Meeting-schedule calendar event for the staff dashboard. Backend sends only
 * the fields the calendar renders — never full records, never identity data.
 */
export type CalendarEvent = {
    id: string;
    type: 'appointment' | 'visit';
    /** YYYY-MM-DD in the app timezone (UTC). */
    date: string;
    /** HH:mm in the app timezone (UTC). */
    time: string;
    /** Visitor name. */
    title: string | null;
    service: string | null;
    /** Raw status; map via appointmentStatusConfig/visitStatusConfig. */
    status: string;
    url: string;
};

export type CalendarMonthResponse = {
    /** YYYY-MM */
    month: string;
    events: CalendarEvent[];
};
