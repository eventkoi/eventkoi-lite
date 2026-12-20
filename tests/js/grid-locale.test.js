import { describe, expect, it } from 'vitest';
import { toGridLocale } from '../../scripts/frontend/src/lib/locale-tag.js';

/*
 * The calendar grid takes FullCalendar's name for a language. WordPress's
 * "zh_CN" was cut down to "zh", which FullCalendar doesn't list, so Chinese
 * calendars had English day names. Languages it doesn't list at all did too.
 */
const KNOWN = [
	'ar', 'de', 'en-au', 'en-gb', 'es', 'fr', 'fr-ch', 'ja', 'pt', 'pt-br',
	'ta-in', 'zh-cn', 'zh-tw',
];

describe( 'language of the calendar grid', () => {
	it.each( [
		[ 'zh_CN', 'zh-CN' ],
		[ 'zh_TW', 'zh-TW' ],
		[ 'zh_HK', 'zh-HK' ],
		[ 'ta_IN', 'ta-IN' ],
		[ 'ur', 'ur' ],
	] )( 'finds %s by its full name', ( locale, expected ) => {
		expect( toGridLocale( locale, KNOWN ) ).toBe( expected );
	} );

	it.each( [
		[ 'de_DE', 'de' ],
		[ 'de_DE_formal', 'de' ],
		[ 'fr_CA', 'fr' ],
		[ 'pt_BR', 'pt' ],
		[ 'ar', 'ar' ],
		[ 'ja', 'ja' ],
		[ 'en_US', 'en' ],
		[ 'en_GB', 'en' ],
		[ 'en_CA', 'en' ],
	] )( 'leaves %s as it was', ( locale, expected ) => {
		expect( toGridLocale( locale, KNOWN ) ).toBe( expected );
	} );

	it.each( [ '', undefined, 'xx', 'not a locale' ] )(
		'falls back to English for %s',
		( locale ) => {
			expect( toGridLocale( locale, KNOWN ) ).toBe( 'en' );
		}
	);
} );
