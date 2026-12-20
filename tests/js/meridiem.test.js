import { afterEach, describe, expect, it } from 'vitest';
import {
	getHourMeridiem,
	getMeridiem,
	hasLeadingMeridiem,
	localizeMeridiem,
	withMeridiem,
} from '../../scripts/frontend/src/lib/meridiem.js';

/*
 * The words below are WordPress's own translations. The calendar wrote "am"
 * and "pm" whatever the language, next to hours that said "上午".
 */
const use = ( am, pm, AM = am, PM = pm ) => {
	globalThis.window = { eventkoi_params: { meridiem: { am, pm, AM, PM } } };
};
const before = globalThis.window;

afterEach( () => {
	globalThis.window = before;
} );

describe( 'am and pm in the calendar', () => {
	it.each( [
		[ 'English, French, Spanish, Dutch', 'am', 'pm' ],
		[ 'German', 'a.m.', 'p.m.' ],
		[ 'Spanish as browsers write it', 'a. m.', 'p. m.' ],
		[ 'a missing translation', '', '' ],
	] )( 'stays plain for %s', ( name, am, pm ) => {
		use( am, pm );
		expect( withMeridiem( '10', 10 ) ).toBe( '10am' );
		expect( withMeridiem( '12:30', 12 ) ).toBe( '12:30pm' );
		expect( getMeridiem( 0 ) ).toBe( 'am' );
		expect( getMeridiem( 23, true ) ).toBe( 'PM' );
		expect( getHourMeridiem( 9 ) ).toBe( 'AM' );
		expect( hasLeadingMeridiem( 'ag:i' ) ).toBe( false );
	} );

	it( 'stays plain without any settings', () => {
		globalThis.window = {};
		expect( withMeridiem( '4', 16 ) ).toBe( '4pm' );
	} );

	it( 'comes first in Chinese', () => {
		use( '上午', '下午' );
		expect( withMeridiem( '10', 10, 'ag:i' ) ).toBe( '上午10' );
		expect( withMeridiem( '4', 16, 'a g:i' ) ).toBe( '下午 4' );
		expect( hasLeadingMeridiem( 'ag:i' ) ).toBe( true );
	} );

	it( 'matches the hours beside the week in Russian', () => {
		use( 'дп', 'пп', 'ДП', 'ПП' );
		expect( withMeridiem( '10', 10 ) ).toBe( '10 дп' );
		expect( getHourMeridiem( 10 ) ).toBe( 'дп' );
		expect( getHourMeridiem( 16 ) ).toBe( 'пп' );
	} );

	it( 'changes a formatted time only where the site has its own word', () => {
		use( 'am', 'pm', 'AM', 'PM' );
		expect( localizeMeridiem( '10:00 AM', 'g:i a' ) ).toBe( '10:00 am' );
		expect( localizeMeridiem( '4:00 pm', 'g:i A' ) ).toBe( '4:00 PM' );
		expect( localizeMeridiem( '16:00', 'H:i' ) ).toBe( '16:00' );
		use( 'дп', 'пп', 'ДП', 'ПП' );
		expect( localizeMeridiem( '4:00 PM', 'g:i a' ) ).toBe( '4:00 пп' );
	} );

	it( 'comes last in Arabic', () => {
		use( 'ص', 'م', 'صباحًا', 'مساءً' );
		expect( withMeridiem( '10', 10, 'g:i a' ) ).toBe( '10 ص' );
		expect( getMeridiem( 16, true ) ).toBe( 'مساءً' );
		expect( hasLeadingMeridiem( 'g:i a' ) ).toBe( false );
	} );
} );
