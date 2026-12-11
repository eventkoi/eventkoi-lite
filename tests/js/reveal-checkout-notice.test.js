import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
	revealCheckoutNotice,
	resetRevealCheckoutNotice,
} from '../../scripts/frontend/src/tickets/reveal-checkout-notice.js';

/*
 * Coming back from checkout on a phone, the "Payment successful" notice sits
 * inside the ticket box, often a screen or more below where the page opens.
 * These pin that the notice is scrolled into view and focused, once.
 */

function makeWindow( {
	innerHeight = 667,
	readyState = 'complete',
	reducedMotion = false,
	oldSafari = false,
} = {} ) {
	const listeners = {};
	return {
		innerHeight,
		pageYOffset: 0,
		scrollTo: vi.fn(),
		document: {
			readyState,
			documentElement: {
				style: oldSafari ? {} : { scrollBehavior: '' },
			},
		},
		matchMedia: vi.fn( () => ( { matches: reducedMotion } ) ),
		addEventListener: vi.fn( ( type, fn ) => {
			( listeners[ type ] ||= [] ).push( fn );
		} ),
		removeEventListener: vi.fn( ( type, fn ) => {
			listeners[ type ] = ( listeners[ type ] || [] ).filter(
				( f ) => f !== fn
			);
		} ),
		fire( type ) {
			( listeners[ type ] || [] ).slice().forEach( ( fn ) => fn() );
		},
	};
}

function makeNotice( top, height = 60, { hidden = false } = {} ) {
	const box = { top };
	return {
		box,
		isConnected: true,
		getClientRects: () => ( hidden ? [] : [ {} ] ),
		getBoundingClientRect: () => ( {
			top: box.top,
			bottom: box.top + height,
		} ),
		scrollIntoView: vi.fn(),
		focus: vi.fn(),
	};
}

describe( 'revealCheckoutNotice', () => {
	beforeEach( () => {
		resetRevealCheckoutNotice();
	} );

	it( 'scrolls a notice below the fold into the middle of the screen and focuses it', () => {
		const win = makeWindow();
		const notice = makeNotice( 1100 );

		expect( revealCheckoutNotice( notice, win ) ).toBe( true );
		expect( notice.scrollIntoView ).toHaveBeenCalledWith( {
			behavior: 'smooth',
			block: 'center',
		} );
		expect( notice.focus ).toHaveBeenCalledWith( { preventScroll: true } );
	} );

	it( 'does not scroll when the notice is already on screen, but still focuses it', () => {
		const win = makeWindow();
		const notice = makeNotice( 200 );

		revealCheckoutNotice( notice, win );
		expect( notice.scrollIntoView ).not.toHaveBeenCalled();
		expect( notice.focus ).toHaveBeenCalled();
	} );

	it( 'jumps without animation when the visitor prefers reduced motion', () => {
		const win = makeWindow( { reducedMotion: true } );
		const notice = makeNotice( 1100 );

		revealCheckoutNotice( notice, win );
		expect( notice.scrollIntoView ).toHaveBeenCalledWith( {
			behavior: 'auto',
			block: 'center',
		} );
	} );

	it( 'only the first ticket box on the page scrolls', () => {
		const win = makeWindow();
		const first = makeNotice( 1100 );
		const second = makeNotice( 2400 );

		expect( revealCheckoutNotice( first, win ) ).toBe( true );
		expect( revealCheckoutNotice( second, win ) ).toBe( false );
		expect( second.scrollIntoView ).not.toHaveBeenCalled();
	} );

	it( 'a box with no notice yet does not use up the one scroll', () => {
		const win = makeWindow();
		const notice = makeNotice( 1100 );

		expect( revealCheckoutNotice( null, win ) ).toBe( false );
		expect( revealCheckoutNotice( notice, win ) ).toBe( true );
	} );

	it( 'scrolls again after the page loads if late images pushed the notice down', () => {
		const win = makeWindow( { readyState: 'interactive' } );
		const notice = makeNotice( 1100 );

		revealCheckoutNotice( notice, win );
		expect( notice.scrollIntoView ).toHaveBeenCalledTimes( 1 );

		// The featured image loads and pushes the box down again.
		notice.box.top = 900;
		win.fire( 'load' );
		expect( notice.scrollIntoView ).toHaveBeenCalledTimes( 2 );
		expect( notice.scrollIntoView ).toHaveBeenLastCalledWith( {
			behavior: 'auto',
			block: 'center',
		} );
	} );

	it( 'leaves the page alone after load if the buyer has started scrolling', () => {
		const win = makeWindow( { readyState: 'interactive' } );
		const notice = makeNotice( 1100 );

		revealCheckoutNotice( notice, win );
		win.fire( 'touchmove' );
		notice.box.top = 900;
		win.fire( 'load' );
		expect( notice.scrollIntoView ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does not scroll again after load when the notice is still on screen', () => {
		const win = makeWindow( { readyState: 'interactive' } );
		const notice = makeNotice( 1100 );

		revealCheckoutNotice( notice, win );
		notice.box.top = 300;
		win.fire( 'load' );
		expect( notice.scrollIntoView ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'skips a ticket box that is hidden, so a visible one can still scroll', () => {
		// Page builders often keep a desktop copy hidden on phones.
		const win = makeWindow();
		const hiddenCopy = makeNotice( 0, 0, { hidden: true } );
		const visible = makeNotice( 1100 );

		expect( revealCheckoutNotice( hiddenCopy, win ) ).toBe( false );
		expect( hiddenCopy.scrollIntoView ).not.toHaveBeenCalled();
		expect( revealCheckoutNotice( visible, win ) ).toBe( true );
		expect( visible.scrollIntoView ).toHaveBeenCalled();
	} );

	it( 'on older Safari it centres the notice by scrolling the page itself', () => {
		const win = makeWindow( { oldSafari: true } );
		win.pageYOffset = 100;
		const notice = makeNotice( 1100, 60 );

		revealCheckoutNotice( notice, win );
		expect( notice.scrollIntoView ).not.toHaveBeenCalled();
		// 100 + 1100 - (667 - 60) / 2 = 896.5, rounded.
		expect( win.scrollTo ).toHaveBeenCalledWith( 0, 897 );
	} );

	it( 'does nothing outside a browser', () => {
		expect( revealCheckoutNotice( makeNotice( 1100 ), null ) ).toBe(
			false
		);
	} );
} );
