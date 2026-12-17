<?php
/**
 * Event bar for custom event lists.
 *
 * Puts the calendar's top bar (month navigation, Today, search and
 * Subscribe) above a list that the site built itself. Off unless the
 * eventkoi_enable_list_bar filter returns true.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event bar for custom event lists.
 */
class List_Bar {

	/**
	 * Whether the event bar is available on this site.
	 *
	 * Off by default. Turn it on with
	 * add_filter( 'eventkoi_enable_list_bar', '__return_true' );
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		/**
		 * Filter whether custom event lists can show the event bar.
		 *
		 * @param bool $enabled Default false.
		 */
		return (bool) apply_filters( 'eventkoi_enable_list_bar', false );
	}

	/**
	 * Month the visitor picked in the bar, as YYYY-MM.
	 *
	 * @return string Empty when no valid month was requested.
	 */
	public static function requested_month() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only frontend display state.
		$month = isset( $_GET['ek_month'] ) && is_string( $_GET['ek_month'] ) ? sanitize_text_field( wp_unslash( $_GET['ek_month'] ) ) : '';

		if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $month, $parts ) ) {
			return '';
		}

		$year = (int) $parts[1];
		$mon  = (int) $parts[2];

		if ( $year < 1970 || $year > 2200 || $mon < 1 || $mon > 12 ) {
			return '';
		}

		return $month;
	}

	/**
	 * First and last day of a month, kept inside the list's own date limits.
	 *
	 * @param string $month YYYY-MM.
	 * @param string $start The list's own start date (Y-m-d) or empty.
	 * @param string $end   The list's own end date (Y-m-d) or empty.
	 * @return array Start and end as Y-m-d.
	 */
	public static function month_range( $month, $start = '', $end = '' ) {
		$first = $month . '-01';
		$last  = gmdate( 'Y-m-t', strtotime( $first . ' 00:00:00 UTC' ) );

		$start = $start ? substr( (string) $start, 0, 10 ) : '';
		$end   = $end ? substr( (string) $end, 0, 10 ) : '';

		if ( $start && $start > $first ) {
			$first = $start;
		}
		if ( $end && $end < $last ) {
			$last = $end;
		}

		return array( $first, $last );
	}

	/**
	 * Every calendar on the site.
	 *
	 * @return array Calendar term IDs.
	 */
	public static function all_calendar_ids() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'event_cal',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		return is_wp_error( $terms ) ? array() : array_values( array_map( 'absint', $terms ) );
	}

	/**
	 * Markup the frontend script turns into the bar.
	 *
	 * @param array $args {
	 *     Bar settings.
	 *
	 *     @type string $month            Month in view as YYYY-MM, or empty.
	 *     @type array  $search_calendars Calendar IDs the search looks in.
	 *     @type int    $total            Number of events the list found. Leave out when the bar stands on its own.
	 *     @type array  $feed_calendars   Calendar IDs the Subscribe button covers; empty means all.
	 * }
	 * @return string
	 */
	public static function render( $args ) {
		$search_calendars = array_values( array_filter( array_map( 'absint', (array) ( $args['search_calendars'] ?? array() ) ) ) );

		$feed_calendars = array_values( array_filter( array_map( 'absint', (array) ( $args['feed_calendars'] ?? array() ) ) ) );

		if ( empty( $search_calendars ) ) {
			$search_calendars = self::all_calendar_ids();
		}

		Scripts::enqueue_frontend_assets();

		return sprintf(
			'<div class="eventkoi-front"><div class="eventkoi-list-bar" data-month="%1$s" data-search-calendars="%2$s" data-total="%3$s" data-feed-url="%4$s" data-feed-webcal="%5$s"></div></div>',
			esc_attr( (string) ( $args['month'] ?? '' ) ),
			esc_attr( implode( ',', $search_calendars ) ),
			isset( $args['total'] ) ? (string) absint( $args['total'] ) : '',
			esc_url( \eventkoi_get_calendar_feed_url( $feed_calendars ) ),
			esc_url( \eventkoi_get_calendar_feed_url( $feed_calendars, 'webcal' ), array( 'webcal', 'http', 'https' ) )
		);
	}
}
