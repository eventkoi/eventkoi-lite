import { DateTime } from 'luxon';
import { describe, expect, it } from 'vitest';
import * as backend from '../../scripts/backend/src/lib/date-utils.js';
import * as frontend from '../../scripts/frontend/src/lib/date-utils.js';

/*
 * WordPress formats carry fixed letters behind a backslash: "14h30" in French,
 * "2 de diciembre de 2026" in Spanish. They were handed to Luxon as they are,
 * which read them as hours and days: "14230", "2 2e diciembre 2e 2026". The
 * "nd" in "December 2nd" came out as milliseconds: "December 20".
 *
 * Expected values are what PHP's own date() prints.
 */
describe.each( [
	[ 'frontend', frontend ],
	[ 'admin', backend ],
] )( 'WordPress date formats, %s', ( name, { toWpDate, wpToLuxonFormat } ) => {
	const show = ( format, iso = '2026-12-02T14:30:05', locale = 'en' ) =>
		toWpDate(
			DateTime.fromISO( iso, { zone: 'UTC' } ).setLocale( locale ),
			wpToLuxonFormat( format )
		);

	it.each( [
		[ 'G\\hi', '14h30' ],
		[ 'H \\h i', '14 h 30' ],
		[ 'G:i \\U\\h\\r', '14:30 Uhr' ],
		[ 'j \\d\\e F \\d\\e Y', '2 de December de 2026' ],
		[ 'F jS, Y', 'December 2nd, 2026' ],
		[ 'jS F Y', '2nd December 2026' ],
		[ "j M 'y", "2 Dec '26" ],
		[ 'g:i a T', '2:30 PM UTC' ],
	] )( 'writes %s', ( format, expected ) => {
		expect( show( format ) ).toBe( expected );
	} );

	it.each( [
		[ 1, 'st' ], [ 2, 'nd' ], [ 3, 'rd' ], [ 4, 'th' ], [ 11, 'th' ],
		[ 12, 'th' ], [ 13, 'th' ], [ 21, 'st' ], [ 22, 'nd' ], [ 23, 'rd' ], [ 31, 'st' ],
	] )( 'writes day %i with %s', ( day, suffix ) => {
		expect( show( 'jS', `2026-12-${ String( day ).padStart( 2, '0' ) }` ) ).toBe( day + suffix );
	} );

	it.each( [
		[ 'F j, Y', 'December 2, 2026' ],
		[ 'j. F Y', '2. December 2026' ],
		[ 'd/m/Y', '02/12/2026' ],
		[ 'Y-m-d', '2026-12-02' ],
		[ 'Y年n月j日', '2026年12月2日' ],
		[ 'l, F j, Y', 'Wednesday, December 2, 2026' ],
		[ 'g:i a', '2:30 PM' ],
		[ 'H:i', '14:30' ],
		[ 'H:i:s', '14:30:05' ],
	] )( 'leaves %s as it was', ( format, expected ) => {
		expect( show( format ) ).toBe( expected );
	} );
} );
