import { describe, expect, it } from 'vitest';
import {
	cleanSlug,
	slugifyWhileTyping,
} from '../../scripts/backend/src/lib/slug.js';

/*
 * The event Slug field cleans its value on every keystroke. It used to trim
 * leading and trailing hyphens there too, so a hyphen typed at the end was
 * deleted before the next letter arrived: "-madison" typed after
 * "property-valuation" came out as "property-valuationmadison".
 *
 * typeKeys() feeds one character at a time through the same cleaner the
 * field's onChange uses, the way a person types. Blur then runs cleanSlug().
 */
function typeKeys( start, keys, clean = slugifyWhileTyping ) {
	let value = start;
	for ( const key of keys ) {
		value = clean( value + key );
	}
	return value;
}

describe( 'event slug typed key by key', () => {
	it( 'keeps a hyphen typed at the end', () => {
		expect( typeKeys( 'property-valuation', '-madison' ) ).toBe(
			'property-valuation-madison'
		);
	} );

	it( 'turns a typed space at the end into a hyphen', () => {
		expect( typeKeys( 'property-valuation', ' madison' ) ).toBe(
			'property-valuation-madison'
		);
	} );

	it( 'collapses two hyphens typed in a row into one', () => {
		expect( typeKeys( 'property-valuation', '--madison' ) ).toBe(
			'property-valuation-madison'
		);
	} );

	it( 'still lowercases and folds accents while typing', () => {
		expect( typeKeys( 'event', '-Café' ) ).toBe( 'event-cafe' );
	} );

	it( 'used to drop the hyphen with the old on-change cleaner', () => {
		// Pins the bug: running the finished cleaner on each keystroke.
		expect( typeKeys( 'property-valuation', '-madison', cleanSlug ) ).toBe(
			'property-valuationmadison'
		);
	} );
} );

describe( 'cleanSlug on blur', () => {
	it( 'trims a hyphen left at either end', () => {
		expect( cleanSlug( 'property-valuation-' ) ).toBe( 'property-valuation' );
		expect( cleanSlug( '-property-valuation' ) ).toBe( 'property-valuation' );
	} );

	it( 'gives the same slug from a title as before', () => {
		expect( cleanSlug( '  Property Valuation: Madison!  ' ) ).toBe(
			'property-valuation-madison'
		);
		expect( cleanSlug( "Bob's Café" ) ).toBe( 'bobs-cafe' );
		expect( cleanSlug( '' ) ).toBe( '' );
		expect( cleanSlug( undefined ) ).toBe( '' );
	} );
} );
