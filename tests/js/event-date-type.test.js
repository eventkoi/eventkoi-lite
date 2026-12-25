import { describe, expect, it } from 'vitest';
import { switchStandardType } from '../../scripts/backend/src/lib/event-date-type';

const SGT = 'Asia/Singapore';
const range = ( start, end, day = {} ) => ( {
	standard_type: 'continuous',
	timezone: SGT,
	start_date: start,
	end_date: end,
	event_days: [ { start_date: start, end_date: end, all_day: false, ...day } ],
} );

describe( 'switching between a date range and listed days', () => {
	it( 'carries the date and times over, and back', () => {
		const event = range( '2027-01-13T02:00:00Z', '2027-01-13T04:00:00Z' );
		const seen = {};
		const listed = switchStandardType( event, 'selected', seen, SGT );
		expect( listed.event_days ).toEqual( [ { start_date: '2027-01-13T02:00:00Z', end_date: '2027-01-13T04:00:00Z', all_day: false } ] );
		expect( listed.start_date ).toBeNull();
		expect( switchStandardType( listed, 'continuous', seen, SGT ) ).toEqual( event );
	} );

	it( 'takes the first day of a long range', () => {
		const event = range( '2027-01-13T02:00:00Z', '2027-01-15T09:00:00Z' );
		expect( switchStandardType( event, 'selected', {}, SGT ).event_days[ 0 ].end_date ).toBe( '2027-01-13T09:00:00Z' );
	} );

	it( 'keeps a night event past midnight', () => {
		const event = range( '2027-01-13T14:00:00Z', '2027-01-13T18:00:00Z' );
		expect( switchStandardType( event, 'selected', {}, SGT ).event_days[ 0 ].end_date ).toBe( '2027-01-13T18:00:00Z' );
	} );

	it( 'keeps the first date of an all day range', () => {
		const event = range( '2027-01-12T16:00:00Z', '2027-01-15T15:59:59Z', { all_day: true, all_day_timezone: SGT, all_day_start_date: '2027-01-13', all_day_end_date: '2027-01-15' } );
		expect( switchStandardType( event, 'selected', {}, SGT ).event_days[ 0 ] ).toEqual( {
			all_day: true,
			start_date: '2027-01-12T16:00:00Z',
			end_date: '2027-01-13T15:59:59Z',
			all_day_timezone: SGT,
			all_day_start_date: '2027-01-13',
			all_day_end_date: '2027-01-13',
			all_day_end_exclusive_date: '2027-01-14',
		} );
	} );

	it( 'uses the earliest listed day, and brings every day back', () => {
		const days = [
			{ _uid: 'b', start_date: '2027-01-20T02:00:00Z', end_date: '2027-01-20T04:00:00Z', all_day: false },
			{ _uid: 'a', start_date: '2027-01-13T02:00:00Z', end_date: '2027-01-13T04:00:00Z', all_day: false },
		];
		const event = { standard_type: 'selected', timezone: SGT, start_date: null, end_date: null, event_days: days };
		const seen = {};
		const single = switchStandardType( event, 'continuous', seen, SGT );
		expect( single.start_date ).toBe( '2027-01-13T02:00:00Z' );
		expect( single.event_days ).toHaveLength( 1 );
		expect( switchStandardType( single, 'selected', seen, SGT ).event_days ).toEqual( days );
	} );

	it( 'stays empty when nothing was entered', () => {
		const event = { standard_type: 'continuous', start_date: null, end_date: null, event_days: [] };
		expect( switchStandardType( event, 'selected', {}, SGT ).event_days ).toEqual( [ { start_date: null, end_date: null, all_day: false } ] );
	} );
} );
