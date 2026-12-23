import { describe, expect, it } from 'vitest';
import {
	endsBeforeStart,
	getEventDateError,
	getInstanceDateError,
} from '../../scripts/backend/src/lib/event-date-errors.js';

const early = '2027-01-13T01:00:00Z';
const start = '2027-01-13T02:00:00Z';
const end = '2027-01-13T04:00:00Z';

describe('event date errors', () => {
	it('compares stored dates and ignores missing ones', () => {
		expect(endsBeforeStart(start, early)).toBe(true);
		expect(endsBeforeStart('2027-01-13 02:00:00', '2027-01-13 01:00:00')).toBe(true);
		expect(endsBeforeStart(start, start)).toBe(false);
		expect(endsBeforeStart(start, null)).toBe(false);
	});

	it('finds a wrong day in either kind of standard event', () => {
		const range = { standard_type: 'continuous', start_date: start };
		expect(getEventDateError({ ...range, end_date: early })).not.toBe('');
		expect(getEventDateError({ ...range, end_date: end })).toBe('');

		const good = { start_date: start, end_date: end };
		const bad = { start_date: start, end_date: early };
		expect(getEventDateError({ standard_type: 'selected', event_days: [good, bad] })).not.toBe('');
		expect(getEventDateError({ standard_type: 'selected', event_days: [good] })).toBe('');
		expect(getEventDateError({ tbc: true, standard_type: 'selected', event_days: [bad] })).toBe('');
	});

	it('checks the RSVP window only while RSVPs are used', () => {
		const event = { rsvp_sale_start: start, rsvp_sale_end: early };
		expect(getEventDateError({ ...event, attendance_mode: 'rsvp' })).not.toBe('');
		expect(getEventDateError({ ...event, attendance_mode: 'tickets' })).toBe('');
	});

	it('compares a moved date with its place in the series', () => {
		const ts = Date.parse(start) / 1000;
		expect(getInstanceDateError({ end_date_override: early }, ts)).not.toBe('');
		expect(getInstanceDateError({ start_date_override: early, end_date_override: start }, ts)).toBe('');
		expect(getInstanceDateError({}, ts)).toBe('');
	});
});
