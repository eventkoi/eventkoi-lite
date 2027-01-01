<?php
/**
 * The work behind each AI tool.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

use WP_Error;
use WP_REST_Request;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI_Actions.
 *
 * Permission to run a tool is checked in AI_Tools before anything here runs,
 * and again by the route each action goes through.
 */
class AI_Actions {

	/**
	 * Settings an AI app never sees and never changes.
	 */
	const MAX_DATES = 300;
	const MANY_EVENTS = 300;
	const PART = 50;
	const PRIVATE_SETTINGS = '/key|secret|token|webhook|license|password|stripe|surecart|gmap|user_permissions|checkout_method|eventbrite/i';

	/**
	 * General settings, what they take, and how that is explained to the AI app.
	 */
	const GENERAL_SETTINGS = array(
		'currency'               => array( '/^[A-Z]{3}$/', 'Three capital letters, such as USD.' ),
		'date_format'            => array( '/^.{0,40}$/', 'PHP date format. Empty follows WordPress.' ),
		'time_format'            => array( '/^(12|24)$/', '12 or 24.' ),
		'time_format_string'     => array( '/^.{0,40}$/', 'PHP time format. Empty follows time_format.' ),
		'day_start_time'         => array( '/^([01]\d|2[0-3]):00$/', 'A full hour, such as 07:00.' ),
		'week_starts_on'         => array( '/^[0-6]$/', '0 is Monday, 6 is Sunday.' ),
		'working_days'           => array( '/^[0-6]$/', 'List of days, 0 is Monday, 6 is Sunday.' ),
		'auto_detect_timezone'   => array( '/^[01]$/', '1 shows visitors their own time zone, 0 the site time zone.' ),
		'show_calendar_backlink' => array( '/^[01]$/', '1 or 0.' ),
		'no_location_text'       => array( '/^.{0,200}$/u', 'What event pages say when an event has no location. Empty shows nothing.' ),
	);

	/**
	 * How stored amounts are to be read.
	 */
	const MONEY_NOTE = 'Divide money amounts by 100: 2550 is 25.50.';

	/**
	 * Call one of our own routes as the current user.
	 *
	 * @param string $method Method.
	 * @param string $route  Route after the namespace.
	 * @param array  $params Input. Sent as JSON unless it is a GET.
	 * @return array|WP_Error
	 */
	private static function call( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/' . EVENTKOI_API . $route );
		$request->set_header( 'EVENTKOI-API-KEY', (string) ( Settings::get()['api_key'] ?? '' ) );

		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		}

		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			$error = $response->as_error();

			return new WP_Error( $error->get_error_code(), wp_strip_all_tags( $error->get_error_message() ), array( 'status' => $response->get_status() ) );
		}

		$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );

		return is_array( $data ) ? $data : array( 'result' => $data );
	}

	/**
	 * A refusal the AI app can act on.
	 *
	 * @param string $message What is wrong.
	 * @return WP_Error
	 */
	private static function problem( string $message ): WP_Error {
		return new WP_Error( 'eventkoi_invalid_input', $message, array( 'status' => 400 ) );
	}

	/**
	 * Read a local date, or a local date and time. Anything else is refused,
	 * never guessed.
	 *
	 * @param string        $value    Text.
	 * @param \DateTimeZone $timezone Time zone it is written in.
	 * @return array{0:\DateTimeImmutable,1:bool}|WP_Error The moment, and whether it has a time.
	 */
	private static function read_date( string $value, \DateTimeZone $timezone ) {
		$value    = trim( $value );
		$has_time = (bool) preg_match( '/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:00)?$/', $value );
		if ( ! $has_time && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return self::problem( sprintf( 'The date "%s" could not be read. Write YYYY-MM-DD, or YYYY-MM-DD HH:MM in 24-hour local time.', $value ) );
		}

		$wall   = $has_time ? substr( str_replace( 'T', ' ', $value ), 0, 16 ) : $value . ' 00:00';
		$moment = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $wall, $timezone );
		if ( ! $moment || $moment->format( 'Y-m-d' ) !== substr( $wall, 0, 10 ) ) {
			return self::problem( sprintf( 'The date "%s" does not exist.', $value ) );
		}
		if ( $has_time && $moment->format( 'H:i' ) !== substr( $wall, 11 ) ) {
			return self::problem( sprintf( 'The time "%s" does not exist: the clocks go forward then.', $value ) );
		}

		return array( $moment, $has_time );
	}

	/**
	 * How dates are stored.
	 *
	 * @param \DateTimeImmutable $moment Moment.
	 * @return string
	 */
	private static function to_utc( \DateTimeImmutable $moment ): string {
		return $moment->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * A stored date as local wall time.
	 *
	 * @param mixed         $utc      Stored date, UTC.
	 * @param \DateTimeZone $timezone Time zone.
	 * @param bool          $all_day  Leave the time out.
	 * @return string
	 */
	private static function to_local( $utc, \DateTimeZone $timezone, bool $all_day = false ): string {
		if ( ! is_scalar( $utc ) || '' === trim( (string) $utc ) ) {
			return '';
		}

		try {
			$moment = is_numeric( $utc )
				? new \DateTimeImmutable( '@' . $utc )
				: new \DateTimeImmutable( (string) $utc, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return '';
		}

		return $moment->setTimezone( $timezone )->format( $all_day ? 'Y-m-d' : 'Y-m-d H:i' );
	}

	/**
	 * Read an optional moment such as the start of ticket sales.
	 *
	 * @param string        $value    Text, empty for none.
	 * @param \DateTimeZone $timezone Time zone.
	 * @return string|WP_Error UTC, or empty.
	 */
	private static function read_moment( string $value, \DateTimeZone $timezone ) {
		if ( '' === trim( $value ) ) {
			return '';
		}

		$date = self::read_date( $value, $timezone );

		return is_wp_error( $date ) ? $date : self::to_utc( $date[0] );
	}

	/**
	 * Time zone an event is written in.
	 *
	 * @param array $event Event data.
	 * @return \DateTimeZone
	 */
	private static function event_timezone( array $event ): \DateTimeZone {
		$name = (string) ( $event['event_timezone'] ?? '' );
		if ( '' !== $name ) {
			try {
				return new \DateTimeZone( $name );
			} catch ( \Exception $e ) {
				return wp_timezone();
			}
		}

		return wp_timezone();
	}

	/**
	 * Load an event the way the editor does.
	 *
	 * @param int $event_id Event ID.
	 * @return array|WP_Error
	 */
	private static function load_event( int $event_id ) {
		if ( 'eventkoi_event' !== get_post_type( $event_id ) ) {
			return new WP_Error( 'eventkoi_not_found', __( 'Event not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $event_id ) && ! \EventKoi\API\Event::user_can_edit_event( $event_id ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to edit this event.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		$event = self::call( 'GET', '/event', array( 'id' => $event_id ) );
		if ( is_wp_error( $event ) ) {
			return $event;
		}

		// Saving writes every field, so an edit may only start from the whole event.
		$needed = array( 'date_type', 'event_days', 'locations', 'calendar', 'attendance_mode', 'rsvp_capacity', 'template' );
		foreach ( $needed as $key ) {
			if ( ! array_key_exists( $key, $event ) ) {
				return new WP_Error( 'eventkoi_incomplete', __( 'The event could not be loaded completely, so nothing was changed.', 'eventkoi-lite' ), array( 'status' => 500 ) );
			}
		}
		if ( (int) ( $event['id'] ?? 0 ) !== $event_id ) {
			return new WP_Error( 'eventkoi_not_found', __( 'Event not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		return $event;
	}

	/**
	 * An event the way an AI app reads it.
	 *
	 * @param array $event Event data.
	 * @return array
	 */
	private static function present_event( array $event ): array {
		$timezone  = self::event_timezone( $event );
		$recurring = 'recurring' === ( $event['date_type'] ?? '' );
		$rows      = $recurring ? (array) ( $event['recurrence_rules'] ?? array() ) : (array) ( $event['event_days'] ?? array() );
		$dates     = array();

		foreach ( $rows as $row ) {
			if ( empty( $row['start_date'] ) ) {
				continue;
			}
			$all_day = ! empty( $row['all_day'] );
			$dates[] = array(
				'start'   => self::to_local( $row['start_date'], $timezone, $all_day ),
				'end'     => self::to_local( $row['end_date'] ?? '', $timezone, $all_day ),
				'all_day' => $all_day,
			);
		}

		if ( empty( $dates ) && ! empty( $event['start_date'] ) ) {
			$dates[] = array(
				'start'   => self::to_local( $event['start_date'], $timezone ),
				'end'     => self::to_local( $event['end_date'] ?? '', $timezone ),
				'all_day' => false,
			);
		}

		$attendance = (string) ( $event['attendance_mode'] ?? 'none' );
		$out        = array(
			'event_id'          => (int) $event['id'],
			'title'             => (string) ( $event['title'] ?? '' ),
			'status'            => (string) ( $event['wp_status'] ?? '' ),
			'timing'            => self::timing( (string) ( $event['status'] ?? '' ), ! empty( $dates ) ),
			'url'               => (string) ( $event['url'] ?? '' ),
			'edit_url'          => admin_url( 'admin.php?page=eventkoi#/events/' . (int) $event['id'] . '/main' ),
			'timezone'          => $timezone->getName(),
			'dates'             => $dates,
			'to_be_confirmed'   => ! empty( $event['tbc'] ),
			'tbc_note'          => (string) ( $event['tbc_note'] ?? '' ),
			'show_timezone'     => ! empty( $event['timezone_display'] ),
			'calendars'         => array_map(
				static function ( $calendar ) {
					return array(
						'calendar_id' => (int) ( $calendar['id'] ?? 0 ),
						'name'        => (string) ( $calendar['name'] ?? '' ),
					);
				},
				(array) ( $event['calendar'] ?? array() )
			),
			'locations'         => array_map( array( __CLASS__, 'present_location' ), array_values( (array) ( $event['locations'] ?? array() ) ) ),
			'excerpt'           => (string) ( $event['excerpt'] ?? '' ),
			'description'       => (string) ( $event['description'] ?? '' ),
			'image'             => (string) ( $event['image'] ?? '' ),
			'attendance'        => $attendance,
			'confirmation_note' => (string) ( $event['email_message'] ?? '' ),
		);

		if ( $recurring ) {
			$out['repeats'] = true;
		}

		if ( in_array( $attendance, array( 'rsvp', 'tickets' ), true ) && ( 'recurring' === ( $event['date_type'] ?? '' ) || count( $out['dates'] ) > 1 ) ) {
			$out['one_signup_for_all_dates'] = ! empty( $event['event_single_package'] );
		}

		if ( 'rsvp' === $attendance ) {
			$out['rsvp'] = array(
				'capacity'       => (int) ( $event['rsvp_capacity'] ?? 0 ),
				'show_count'     => ! empty( $event['rsvp_show_count'] ),
				'show_remaining' => ! empty( $event['rsvp_show_remaining'] ),
				'allow_guests'   => ! empty( $event['rsvp_allow_guests'] ),
				'max_guests'     => (int) ( $event['rsvp_max_guests'] ?? 0 ),
				'allow_edit'     => ! empty( $event['rsvp_allow_edit'] ),
				'opens'          => self::to_local( $event['rsvp_sale_start'] ?? '', $timezone ),
				'closes'         => self::to_local( $event['rsvp_sale_end'] ?? '', $timezone ),
				'auto_account'         => ! empty( $event['rsvp_auto_account'] ),
				'guest_details'        => (string) ( $event['rsvp_guest_details'] ?? 'off' ),
				'guest_email_required' => ! empty( $event['rsvp_guest_email_required'] ),
			);
		}

		if ( 'tickets' === $attendance ) {
			$out['ticket_settings'] = array(
				'event_capacity' => (int) ( $event['tickets_event_capacity'] ?? 0 ),
				'show_remaining' => ! empty( $event['tickets_show_remaining'] ),
				'terms'          => (string) ( $event['tickets_terms_conditions'] ?? '' ),
				'terms_required' => ! empty( $event['tickets_terms_conditions_required'] ),
				'auto_account'            => ! empty( $event['tickets_auto_create_account'] ),
				'show_sold_out'           => ! empty( $event['tickets_show_sold_out'] ),
				'show_upcoming'           => ! empty( $event['tickets_show_upcoming'] ),
				'show_ended'              => ! empty( $event['tickets_show_ended'] ),
				'attendee_details'        => (string) ( $event['tickets_attendee_details'] ?? 'off' ),
				'attendee_email_required' => ! empty( $event['tickets_attendee_email_required'] ),
				'agreements'              => array_map(
					static function ( $row ) {
						return array(
							'text'     => (string) ( $row['text'] ?? '' ),
							'required' => ! empty( $row['required'] ),
						);
					},
					array_values( (array) ( $event['tickets_agreements'] ?? array() ) )
				),
			);
		}

		return $out;
	}

	/**
	 * When an event is. Without a date the plugin gives its publishing status
	 * here, which says nothing about time.
	 *
	 * @param string $timing    Event status.
	 * @param bool   $has_dates Whether it has a date.
	 * @return string
	 */
	private static function timing( string $timing, bool $has_dates ): string {
		if ( ! get_post_status_object( $timing ) ) {
			return $timing;
		}

		return $has_dates ? '' : 'no_date';
	}

	/**
	 * A location without empty fields.
	 *
	 * @param array $location Stored location.
	 * @return array
	 */
	private static function present_location( $location ): array {
		$location = (array) $location;
		$type     = strtolower( (string) ( $location['type'] ?? '' ) );
		$out      = array( 'type' => 'online' === $type || str_contains( $type, 'virtual' ) ? 'virtual' : 'physical' );
		foreach ( array( 'name', 'address1', 'address2', 'address3', 'city', 'state', 'zip', 'country', 'virtual_url' ) as $key ) {
			if ( ! empty( $location[ $key ] ) ) {
				$out[ $key ] = html_entity_decode( (string) $location[ $key ], ENT_QUOTES );
			}
		}
		if ( ! empty( $location['gmap_link'] ) ) {
			$out['map_link'] = (string) $location['gmap_link'];
		}

		return $out;
	}

	/**
	 * Locations the way the editor saves them.
	 *
	 * @param array $rows Input.
	 * @return array
	 */
	private static function build_locations( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$type = 'virtual' === ( $row['type'] ?? '' ) ? 'virtual' : 'physical';
			$item = array(
				'id'   => wp_generate_uuid4(),
				'type' => $type,
			);
			foreach ( array( 'name', 'address1', 'address2', 'address3', 'city', 'state', 'country', 'zip' ) as $key ) {
				$item[ $key ] = sanitize_text_field( (string) ( $row[ $key ] ?? '' ) );
			}
			$item['embed_gmap']  = false;
			$item['gmap_link']   = esc_url_raw( (string) ( $row['map_link'] ?? '' ) );
			$item['virtual_url'] = esc_url_raw( (string) ( $row['virtual_url'] ?? '' ) );
			$item['latitude']    = '';
			$item['longitude']   = '';
			$out[]               = $item;
		}

		return $out;
	}

	/**
	 * Turn date input into what the editor saves.
	 *
	 * @param array         $rows     Input.
	 * @param \DateTimeZone $timezone Time zone.
	 * @return array|WP_Error Event fields.
	 */
	private static function build_dates( array $rows, \DateTimeZone $timezone ) {
		if ( empty( $rows ) ) {
			return self::problem( 'At least one date is needed. Set to_be_confirmed if the date is not known yet.' );
		}

		$days     = array();
		$is_range = false;
		foreach ( $rows as $row ) {
			$start = self::read_date( (string) ( $row['start'] ?? '' ), $timezone );
			if ( is_wp_error( $start ) ) {
				return $start;
			}

			$all_day = array_key_exists( 'all_day', $row ) ? ! empty( $row['all_day'] ) : ! $start[1];
			if ( ! $all_day && ! $start[1] ) {
				return self::problem( sprintf( 'The start "%s" needs a time, or all_day.', $row['start'] ) );
			}

			$end = null;
			if ( '' !== trim( (string) ( $row['end'] ?? '' ) ) ) {
				$end = self::read_date( (string) $row['end'], $timezone );
				if ( is_wp_error( $end ) ) {
					return $end;
				}
				if ( ! $all_day && ! $end[1] ) {
					return self::problem( sprintf( 'The end "%s" needs a time.', $row['end'] ) );
				}
			}

			$from = $all_day ? $start[0]->setTime( 0, 0 ) : $start[0];
			if ( $all_day ) {
				$to = ( $end ? $end[0] : $start[0] )->setTime( 23, 59, 59 );
			} else {
				$to = $end ? $end[0] : null;
			}
			if ( $to && $to <= $from ) {
				return self::problem( sprintf( 'The end "%1$s" is not after the start "%2$s".', $row['end'] ?? '', $row['start'] ) );
			}

			$several  = $to && $to->format( 'Y-m-d' ) !== $from->format( 'Y-m-d' );
			$is_range = $is_range || $several;
			if ( $several && count( $rows ) > 1 && ( $all_day || $to->getTimestamp() - $from->getTimestamp() >= DAY_IN_SECONDS ) ) {
				return self::problem( 'With several dates, each one must fit in a single day. Make separate events for dates that run over several days.' );
			}

			$day = array(
				'start_date' => self::to_utc( $from ),
				'end_date'   => $to ? self::to_utc( $to ) : '',
				'all_day'    => $all_day,
			);
			if ( $all_day ) {
				$day['all_day_timezone'] = $timezone->getName();
			}
			$days[] = $day;
		}

		usort(
			$days,
			static function ( $a, $b ) {
				return strcmp( $a['start_date'], $b['start_date'] );
			}
		);

		return array(
			'date_type'        => 'standard',
			'standard_type'    => 1 === count( $days ) && $is_range ? 'continuous' : 'selected',
			'event_days'       => $days,
			'recurrence_rules' => array(),
			'start_date'       => $days[0]['start_date'],
			'end_date'         => $days[ count( $days ) - 1 ]['end_date'],
		);
	}

	/**
	 * Everything that should change on an event, in the editor's own fields.
	 *
	 * @param array $input Input.
	 * @param array $event Event as it is now.
	 * @return array|WP_Error
	 */
	private static function build_changes( array $input, array $event ) {
		$timezone = self::event_timezone( $event );
		$changes  = array();

		if ( array_key_exists( 'title', $input ) ) {
			$changes['title'] = sanitize_text_field( $input['title'] );
			if ( '' === $changes['title'] ) {
				return self::problem( 'The title cannot be empty.' );
			}
			// Keep the web address people may already have.
			$changes['slug'] = (string) ( $event['slug'] ?? '' );
		}

		if ( array_key_exists( 'description', $input ) ) {
			if ( ! empty( $event['has_block_description'] ) ) {
				return self::problem( 'This description was made in the block editor, so it can only be changed there.' );
			}
			$changes['description'] = (string) $input['description'];
		}

		$plain = array(
			'excerpt'           => 'excerpt',
			'tbc_note'          => 'tbc_note',
			'confirmation_note' => 'email_message',
			'to_be_confirmed'   => 'tbc',
			'show_timezone'     => 'timezone_display',
		);
		foreach ( $plain as $from => $to ) {
			if ( array_key_exists( $from, $input ) ) {
				$changes[ $to ] = $input[ $from ];
			}
		}

		if ( array_key_exists( 'dates', $input ) ) {
			$dates = self::build_dates( $input['dates'], $timezone );
			if ( is_wp_error( $dates ) ) {
				return $dates;
			}
			$changes += $dates;
			if ( ! array_key_exists( 'to_be_confirmed', $input ) ) {
				$changes['tbc'] = false;
			}
		}

		if ( array_key_exists( 'locations', $input ) ) {
			$changes['locations'] = self::build_locations( $input['locations'] );
			$changes['location']  = $changes['locations'][0] ?? array();
			foreach ( array( 'address1', 'address2', 'address3', 'virtual_url', 'gmap_link', 'latitude', 'longitude' ) as $key ) {
				$changes[ $key ] = $changes['location'][ $key ] ?? '';
			}
		}

		if ( array_key_exists( 'attendance', $input ) ) {
			$changes['attendance_mode'] = $input['attendance'];
			$changes['tickets_enabled'] = 'tickets' === $input['attendance'];
		}

		$groups = array(
			'rsvp'            => array(
				'capacity'       => 'rsvp_capacity',
				'show_count'     => 'rsvp_show_count',
				'show_remaining' => 'rsvp_show_remaining',
				'allow_guests'   => 'rsvp_allow_guests',
				'max_guests'     => 'rsvp_max_guests',
				'allow_edit'     => 'rsvp_allow_edit',
				'opens'          => 'rsvp_sale_start',
				'closes'         => 'rsvp_sale_end',
				'auto_account'         => 'rsvp_auto_account',
				'guest_details'        => 'rsvp_guest_details',
				'guest_email_required' => 'rsvp_guest_email_required',
			),
			'ticket_settings' => array(
				'event_capacity' => 'tickets_event_capacity',
				'show_remaining' => 'tickets_show_remaining',
				'terms'          => 'tickets_terms_conditions',
				'terms_required' => 'tickets_terms_conditions_required',
				'auto_account'            => 'tickets_auto_create_account',
				'show_sold_out'           => 'tickets_show_sold_out',
				'show_upcoming'           => 'tickets_show_upcoming',
				'show_ended'              => 'tickets_show_ended',
				'attendee_details'        => 'tickets_attendee_details',
				'attendee_email_required' => 'tickets_attendee_email_required',
			),
		);
		foreach ( $groups as $group => $keys ) {
			foreach ( array_intersect_key( $keys, (array) ( $input[ $group ] ?? array() ) ) as $from => $to ) {
				$value = $input[ $group ][ $from ];
				if ( in_array( $from, array( 'opens', 'closes' ), true ) ) {
					$value = self::read_moment( (string) $value, $timezone );
					if ( is_wp_error( $value ) ) {
						return $value;
					}
				}
				$changes[ $to ] = $value;
			}
		}

		if ( isset( $input['ticket_settings']['agreements'] ) ) {
			// Keep the ID of an agreement whose text stays the same.
			$known = array_column( (array) ( $event['tickets_agreements'] ?? array() ), 'id', 'text' );
			$changes['tickets_agreements'] = array_map(
				static function ( $row ) use ( $known ) {
					return array(
						'id'       => (string) ( $known[ $row['text'] ] ?? '' ),
						'text'     => $row['text'],
						'required' => ! empty( $row['required'] ),
					);
				},
				$input['ticket_settings']['agreements']
			);
		}
		$shown = array( 'tickets_show_sold_out', 'tickets_show_upcoming', 'tickets_show_ended' );
		if ( array_intersect( $shown, array_keys( $changes ) ) ) {
			$now = array_merge( $event, $changes );
			// The editor keeps this older setting in step with the three.
			$changes['tickets_show_unavailable'] = ! empty( $now[ $shown[0] ] ) || ! empty( $now[ $shown[1] ] ) || ! empty( $now[ $shown[2] ] );
		}

		return self::decide_single_signup( $input, $event, $changes );
	}

	/**
	 * Whether one sign-up covers every date. Tickets of an event that does not
	 * repeat always do, and that must not stick once the event starts to repeat.
	 *
	 * @param array $input   Tool input.
	 * @param array $event   Event as it is now, empty for a new one.
	 * @param array $changes Changes so far.
	 * @return array|WP_Error
	 */
	private static function decide_single_signup( array $input, array $event, array $changes ) {
		$always = static function ( array $data ): bool {
			return 'recurring' !== ( $data['date_type'] ?? '' ) && 'tickets' === ( $data['attendance_mode'] ?? '' );
		};
		$after  = array_merge( $event, $changes );

		if ( isset( $input['one_signup_for_all_dates'] ) ) {
			if ( ! $input['one_signup_for_all_dates'] && $always( $after ) ) {
				return self::problem( 'Tickets of an event that does not repeat always cover the whole event. To sell each date on its own, make it repeat.' );
			}
			$changes['event_single_package'] = (bool) $input['one_signup_for_all_dates'];
		} elseif ( $event && $always( $event ) && ! $always( $after ) ) {
			$changes['event_single_package'] = false;
		}

		return $changes;
	}

	/**
	 * Save an event with a few fields changed and all others as they were.
	 *
	 * @param array  $event   Event as it is now.
	 * @param array  $changes Fields to change.
	 * @param string $status  Publishing status.
	 * @return array|WP_Error
	 */
	private static function save_event( array $event, array $changes, string $status ) {
		if ( 'recurring' === ( $event['date_type'] ?? '' ) ) {
			return self::problem( 'This event repeats, which only EventKoi Pro can edit.' );
		}

		$saved = self::call(
			'POST',
			'/update_event',
			array(
				'event'  => array_merge( $event, $changes ),
				'status' => $status,
			)
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return self::get_event( array( 'event_id' => (int) $event['id'] ) );
	}

	/**
	 * Currency tickets are sold in. With WooCommerce checkout that is the one of the shop.
	 *
	 * @return string
	 */
	private static function site_currency(): string {
		if ( WooCommerce_Checkout::is_active() ) {
			return strtoupper( get_woocommerce_currency() );
		}

		return (string) ( Settings::get()['currency'] ?? 'USD' );
	}

	/**
	 * Site overview.
	 *
	 * @return array
	 */
	public static function site_overview(): array {
		$counts = wp_count_posts( 'eventkoi_event' );

		return array(
			'site'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'         => home_url( '/' ),
			'edition'     => 'EventKoi Lite',
			'version'     => EVENTKOI_VERSION,
			'timezone'    => wp_timezone_string(),
			'now'         => wp_date( 'Y-m-d H:i, l' ),
			'currency'    => self::site_currency(),
			'events'      => array(
				'published' => (int) ( $counts->publish ?? 0 ),
				'draft'     => (int) ( $counts->draft ?? 0 ),
				'pending'   => (int) ( $counts->pending ?? 0 ),
				'trash'     => (int) ( $counts->trash ?? 0 ),
			),
			'calendars'   => self::calendar_names(),
			'you_may'     => array_values( array_filter( Permissions::cap_keys(), array( Permissions::class, 'user_can' ) ) ),
			'ai_switches' => AI_Access::switches(),
		);
	}

	/**
	 * Calendar IDs and names.
	 *
	 * @return array
	 */
	private static function calendar_names(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'event_cal',
				'hide_empty' => false,
			)
		);

		return is_wp_error( $terms ) ? array() : array_map(
			static function ( $term ) {
				return array(
					'calendar_id' => (int) $term->term_id,
					'name'        => wp_specialchars_decode( $term->name, ENT_QUOTES ),
					'events'      => (int) $term->count,
				);
			},
			array_values( $terms )
		);
	}

	/**
	 * List events.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function list_events( array $input ) {
		foreach ( array( 'from', 'to' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$date = self::read_date( (string) $input[ $key ], wp_timezone() );
				if ( is_wp_error( $date ) ) {
					return $date;
				}
			}
		}

		$when   = $input['when'] ?? '';
		$params = array(
			'per_page'     => $input['per_page'] ?? 20,
			'page'         => $input['page'] ?? 1,
			'search'       => $input['search'] ?? '',
			'status'       => $input['status'] ?? '',
			'event_status' => 'past' === $when ? 'completed' : $when,
			'from'         => $input['from'] ?? '',
			'to'           => $input['to'] ?? '',
			'calendar'     => implode( ',', $input['calendar_ids'] ?? array() ),
		);

		$parts  = self::has_many_events();
		$result = $parts ? self::events_in_parts( $params ) : self::call( 'GET', '/events', $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Lite answers with every match at once, without searching.
		if ( array_is_list( $result ) ) {
			$search = trim( (string) $params['search'] );
			$found  = array_values(
				array_filter(
					$result,
					static function ( $event ) use ( $search ) {
						$title = html_entity_decode( (string) ( $event['title'] ?? '' ), ENT_QUOTES );

						return '' === $search || false !== ( function_exists( 'mb_stripos' ) ? mb_stripos( $title, $search ) : stripos( $title, $search ) );
					}
				)
			);
			$result = array(
				'items' => array_slice( $found, ( (int) $params['page'] - 1 ) * (int) $params['per_page'], (int) $params['per_page'] ),
				'total' => count( $found ),
			);
		}

		$items = array();
		foreach ( (array) ( $result['items'] ?? array() ) as $event ) {
			$full    = self::present_event( $event );
			$items[] = array_intersect_key(
				$full,
				array_flip( array( 'event_id', 'title', 'status', 'timing', 'url', 'dates', 'to_be_confirmed', 'repeats', 'calendars', 'locations', 'attendance' ) )
			);
		}

		return array(
			'timezone' => wp_timezone_string(),
			'total'    => (int) ( $result['total'] ?? count( $items ) ),
			'page'     => (int) $params['page'],
			'events'   => $items,
		);
	}

	/**
	 * One event.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function get_event( array $input ) {
		$event = self::load_event( (int) $input['event_id'] );

		return is_wp_error( $event ) ? $event : self::present_event( $event );
	}

	/**
	 * Whether the site has more events than fit in memory at once everywhere.
	 *
	 * @return bool
	 */
	private static function has_many_events(): bool {
		return array_sum( array_map( 'intval', (array) wp_count_posts( 'eventkoi_event' ) ) ) > self::MANY_EVENTS;
	}

	/**
	 * Do something with a long list of events, a few at a time, and let go of
	 * what each part loaded before starting the next.
	 *
	 * @param array    $ids Event IDs.
	 * @param callable $run Gets some of the IDs. Answer false to stop.
	 */
	private static function in_parts( array $ids, callable $run ): void {
		foreach ( array_chunk( $ids, self::PART ) as $part ) {
			$go_on = $run( $part );
			wp_cache_flush_runtime();
			if ( false === $go_on ) {
				return;
			}
		}
	}

	/**
	 * The event list of a site with many events. Follows the same rules as the
	 * event list itself, which would load every event at once.
	 *
	 * @param array $params Filters, as for the event list.
	 * @return array
	 */
	private static function events_in_parts( array $params ): array {
		$page     = (int) $params['page'];
		$per_page = (int) $params['per_page'];
		$search   = trim( (string) $params['search'] );
		$filters  = array_filter( array_diff_key( $params, array_flip( array( 'page', 'per_page', 'search' ) ) ) );
		$ids      = get_posts(
			array(
				'post_type'      => 'eventkoi_event',
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
				'posts_per_page' => -1,
				'orderby'        => array(
					'modified' => 'DESC',
					'ID'       => 'DESC',
				),
				'fields'         => 'ids',
			)
		);

		$items = array();
		$total = 0;
		self::in_parts(
			$ids,
			static function ( array $part ) use ( $filters, $search, $page, $per_page, &$items, &$total ) {
				$only   = static function ( $query ) use ( $part ) {
					if ( 'eventkoi_event' === $query->get( 'post_type' ) ) {
						$wanted = (array) $query->get( 'post__in' );
						$query->set( 'post__in', $wanted ? ( array_intersect( $wanted, $part ) ? array_intersect( $wanted, $part ) : array( 0 ) ) : $part );
					}
				};
				$forget = static function ( $name ) {
					if ( 0 === strpos( $name, 'eventkoi_events_' ) ) {
						delete_transient( $name );
					}
				};
				add_action( 'pre_get_posts', $only );
				add_action( 'set_transient', $forget );
				try {
					$found = Events::get_events( $filters + array( 'ai_part' => $part ) );
				} finally {
					remove_action( 'pre_get_posts', $only );
					remove_action( 'set_transient', $forget );
				}

				foreach ( (array) $found as $event ) {
					$title = html_entity_decode( (string) ( $event['title'] ?? '' ), ENT_QUOTES );
					if ( '' !== $search && false === ( function_exists( 'mb_stripos' ) ? mb_stripos( $title, $search ) : stripos( $title, $search ) ) ) {
						continue;
					}
					if ( $total >= ( $page - 1 ) * $per_page && count( $items ) < $per_page ) {
						$items[] = $event;
					}
					++$total;
				}
			}
		);

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Dates of every event in a period. The calendar request would leave out
	 * events that started before the period and still run.
	 *
	 * @param array              $calendars Calendar IDs.
	 * @param \DateTimeImmutable $from      First moment.
	 * @param \DateTimeImmutable $to        Last moment.
	 * @return array Rows, see date_rows().
	 */
	private static function dates_in_parts( array $calendars, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		global $wpdb;

		$ids = get_posts(
			array(
				'post_type'      => 'eventkoi_event',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The same filter as the calendar itself.
				'tax_query'      => array(
					array(
						'taxonomy' => 'event_cal',
						'terms'    => array_map( 'intval', $calendars ),
					),
				),
			)
		);

		// Leave out what surely falls outside. A day more on both sides covers time zones.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One light question instead of loading every event.
		$outside = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT kind.post_id FROM %i kind
				JOIN %i starts ON starts.post_id = kind.post_id AND starts.meta_key = 'start_timestamp'
				JOIN %i ends ON ends.post_id = kind.post_id AND ends.meta_key = 'end_timestamp'
				WHERE kind.meta_key = 'date_type' AND kind.meta_value <> 'recurring'
				AND starts.meta_value > 0 AND ends.meta_value > 0
				AND ( CAST( starts.meta_value AS SIGNED ) > %d OR CAST( ends.meta_value AS SIGNED ) < %d )",
				$wpdb->postmeta,
				$wpdb->postmeta,
				$wpdb->postmeta,
				$to->getTimestamp() + DAY_IN_SECONDS,
				$from->getTimestamp() - DAY_IN_SECONDS
			)
		);

		$rows = array();
		self::in_parts(
			array_diff( $ids, array_map( 'intval', $outside ) ),
			static function ( array $part ) use ( $from, $to, &$rows ) {
				$rows += self::date_rows( self::dates_of_events( $part, 'publish', $from, $to ), $from, $to );
			}
		);

		return $rows;
	}

	/**
	 * Dates of events, whether or not they are on the calendar yet.
	 *
	 * @param array              $event_ids Event IDs.
	 * @param string             $status    Their status.
	 * @param \DateTimeImmutable $from      First moment.
	 * @param \DateTimeImmutable $to        Last moment.
	 * @return array
	 */
	private static function dates_of_events( array $event_ids, string $status, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		$found = (array) Calendar::get_events(
			array(),
			true,
			array(
				'include'              => $event_ids,
				'post_status'          => $status,
				'include_completed'    => true,
				'expand_selected_days' => true,
				'window_start'         => $from->format( DATE_ATOM ),
				'window_end'           => $to->format( DATE_ATOM ),
			)
		);

		return array( 'events' => $found['items'] ?? $found['events'] ?? $found );
	}

	/**
	 * Calendar entries as short rows, one for each date.
	 *
	 * @param array              $events Answer with the entries.
	 * @param \DateTimeImmutable $from   First moment.
	 * @param \DateTimeImmutable $to     Last moment.
	 * @return array
	 */
	private static function date_rows( array $events, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		$timezone = wp_timezone();
		$rows     = array();
		foreach ( (array) ( $events['events'] ?? array() ) as $event ) {
			$event_id = (int) ( $event['event_id'] ?? $event['id'] ?? 0 );
			$all_day = ! empty( $event['allDay'] ) || ! empty( $event['all_day'] );
			$start   = (string) ( $event['start'] ?? '' );
			$url     = (string) ( $event['url'] ?? '' );
			// A moved date keeps the identity it had before; its address carries it.
			$matches = array();
			$date_id = preg_match( '#(?:/|[?&]instance=)(\d{9,})(?=/|&|\#|\?|$)#', $url, $matches ) ? (int) $matches[1] : (int) strtotime( $start );
			if ( $start && ( strtotime( $start ) >= $to->getTimestamp() + 1 || strtotime( (string) ( $event['end'] ?? '' ) ? $event['end'] : $start ) < $from->getTimestamp() ) ) {
				continue;
			}
			$rows[ $event_id . ':' . $date_id . ':' . $start ] = array(
				'event_id' => $event_id,
				'date_id'  => $date_id,
				'title'    => wp_strip_all_tags( html_entity_decode( (string) ( $event['title'] ?? '' ), ENT_QUOTES ) ),
				'start'    => self::to_local( $start, $timezone, $all_day ),
				'end'      => self::to_local( $event['end'] ?? '', $timezone, $all_day ),
				'all_day'  => $all_day,
				'url'      => $url,
			);
		}

		return $rows;
	}

	/**
	 * Single dates in a period.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function list_event_dates( array $input ) {
		$timezone = wp_timezone();
		$from     = self::read_date( (string) $input['from'], $timezone );
		$to       = self::read_date( (string) $input['to'], $timezone );
		if ( is_wp_error( $from ) || is_wp_error( $to ) ) {
			return is_wp_error( $from ) ? $from : $to;
		}

		$from = $from[0]->setTime( 0, 0 );
		$to   = $to[0]->setTime( 23, 59, 59 );
		if ( $to < $from || $from->diff( $to )->days > 366 ) {
			return self::problem( 'The period must run forwards and be at most 366 days.' );
		}

		$status = 'publish';
		if ( ! empty( $input['event_id'] ) ) {
			$event = self::load_event( (int) $input['event_id'] );
			if ( is_wp_error( $event ) ) {
				return $event;
			}
			$status = (string) get_post_status( (int) $input['event_id'] );
		}

		$calendars = $input['calendar_ids'] ?? array_column( self::calendar_names(), 'calendar_id' );
		$rows      = array();
		if ( ! empty( $input['event_id'] ) ) {
			$event_id = (int) $input['event_id'];
			if ( empty( $input['calendar_ids'] ) || is_object_in_term( $event_id, 'event_cal', array_map( 'intval', $calendars ) ) ) {
				$rows = self::date_rows( self::dates_of_events( array( $event_id ), $status, $from, $to ), $from, $to );
			}
		} elseif ( $calendars ) {
			// A busy year can hold thousands of dates, too many to load at once.
			$start = $from;
			$full  = false;
			while ( $start <= $to && ! $full ) {
				$until = min( $to, $start->modify( '+1 month -1 second' ) );
				$rows += self::dates_in_parts( $calendars, $start, $until );
				$start = $until->modify( '+1 second' );
				$full  = count( $rows ) > self::MAX_DATES;
			}
		}

		$rows = array_values( $rows );
		usort(
			$rows,
			static function ( $a, $b ) {
				return array( $a['start'], $a['event_id'], $a['date_id'] ) <=> array( $b['start'], $b['event_id'], $b['date_id'] );
			}
		);

		$out = array( 'timezone' => $timezone->getName() );
		// Longer lists are cut short, so their real length is not known.
		if ( count( $rows ) <= self::MAX_DATES ) {
			$out['total'] = count( $rows );
		}
		$out['dates'] = array_slice( $rows, 0, self::MAX_DATES );
		if ( count( $rows ) > self::MAX_DATES ) {
			$out['more'] = sprintf( 'Only the first %1$d dates are listed, up to %2$s. Ask again from that day for the rest.', self::MAX_DATES, substr( end( $out['dates'] )['start'], 0, 10 ) );
		}
		if ( 'publish' !== $status ) {
			$out['note'] = sprintf( 'This event is not published (%s), so visitors cannot see these dates yet.', $status );
		}

		return $out;
	}


	/**
	 * Create an event.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function create_event( array $input ) {
		// Read everything first, so a mistake never leaves half an event behind.
		$changes = self::build_changes( $input, array() );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}

		$created = self::call(
			'POST',
			'/update_event',
			array(
				'event'  => array(
					'id'    => 0,
					'title' => $changes['title'],
				),
				'status' => 'draft',
			)
		);
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		unset( $changes['slug'] );
		$created['slug']      = '';
		$created['date_type'] = $created['date_type'] ? $created['date_type'] : 'standard';
		$saved                = self::save_event( $created, $changes, $input['status'] ?? 'draft' );
		if ( is_wp_error( $saved ) ) {
			wp_delete_post( (int) $created['id'], true );
		}

		return $saved;
	}

	/**
	 * Change an event.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_event( array $input ) {
		$event = self::load_event( (int) $input['event_id'] );
		if ( is_wp_error( $event ) ) {
			return $event;
		}

		$status = (string) get_post_status( (int) $event['id'] );
		if ( 'trash' === $status ) {
			return self::problem( 'This event is in the trash. Restore it first.' );
		}

		$changes = self::build_changes( $input, $event );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		if ( empty( $changes ) && empty( $input['status'] ) ) {
			return self::problem( 'Nothing to change was sent.' );
		}

		return self::save_event( $event, $changes, $input['status'] ?? $status );
	}

	/**
	 * Copy an event.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function duplicate_event( array $input ) {
		$event = self::load_event( (int) $input['event_id'] );
		if ( is_wp_error( $event ) ) {
			return $event;
		}

		$copy = self::call( 'POST', '/duplicate_event', array( 'event_id' => (int) $input['event_id'] ) );

		return is_wp_error( $copy ) ? $copy : self::get_event( array( 'event_id' => (int) ( $copy['id'] ?? 0 ) ) );
	}

	/**
	 * Check a list of events before doing something to all of them.
	 *
	 * @param array $event_ids Event IDs.
	 * @param bool  $trashed   Whether they must be in the trash, or must not.
	 * @return array|WP_Error Titles by ID.
	 */
	private static function check_events( array $event_ids, bool $trashed ) {
		$titles = array();
		foreach ( array_unique( array_map( 'absint', $event_ids ) ) as $event_id ) {
			if ( 'eventkoi_event' !== get_post_type( $event_id ) ) {
				return self::problem( sprintf( 'There is no event with ID %d. Nothing was changed.', $event_id ) );
			}
			if ( ! \EventKoi\API\Event::user_can_edit_event( $event_id ) ) {
				return self::problem( sprintf( 'You are not allowed to change event %d. Nothing was changed.', $event_id ) );
			}
			$is_trashed = 'trash' === get_post_status( $event_id );
			if ( $is_trashed !== $trashed ) {
				return self::problem( sprintf( $trashed ? 'Event %d is not in the trash. Nothing was changed.' : 'Event %d is already in the trash. Nothing was changed.', $event_id ) );
			}
			$titles[ $event_id ] = eventkoi_event_title_text( $event_id );
		}

		return $titles;
	}

	/**
	 * Move events to the trash.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function trash_events( array $input ) {
		return self::bulk_events( $input, false, '/delete_events' );
	}

	/**
	 * Bring events back.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function restore_events( array $input ) {
		return self::bulk_events( $input, true, '/restore_events' );
	}

	/**
	 * Delete events for good.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function delete_events( array $input ) {
		return self::bulk_events( $input, true, '/remove_events' );
	}

	/**
	 * Do the same thing to several events and say how each one ended up.
	 *
	 * @param array  $input   Input.
	 * @param bool   $trashed Whether they start in the trash.
	 * @param string $route   Route.
	 * @return array|WP_Error
	 */
	private static function bulk_events( array $input, bool $trashed, string $route ) {
		$titles = self::check_events( $input['event_ids'], $trashed );
		if ( is_wp_error( $titles ) ) {
			return $titles;
		}

		$result = self::call( 'POST', $route, array( 'ids' => array_keys( $titles ) ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$events = array();
		foreach ( $titles as $event_id => $title ) {
			clean_post_cache( $event_id );
			$status   = get_post_status( $event_id );
			$events[] = array(
				'event_id' => $event_id,
				'title'    => $title,
				'status'   => $status ? $status : 'deleted',
			);
		}

		return array( 'events' => $events );
	}

	/**
	 * Set the image of an event.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function set_event_image( array $input ) {
		$event = self::load_event( (int) $input['event_id'] );
		if ( is_wp_error( $event ) ) {
			return $event;
		}

		if ( ! empty( $input['attachment_id'] ) ) {
			$image = array( 'id' => (int) $input['attachment_id'] );
			if ( ! wp_attachment_is_image( $image['id'] ) ) {
				return self::problem( 'That is not a picture in the media library.' );
			}
		} elseif ( ! empty( $input['image_url'] ) ) {
			if ( ! wp_http_validate_url( $input['image_url'] ) ) {
				return self::problem( 'The picture needs a public web address.' );
			}
			if ( ! current_user_can( 'upload_files' ) ) {
				return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to upload files.', 'eventkoi-lite' ), array( 'status' => 403 ) );
			}
			$image = self::call(
				'POST',
				'/upload_image',
				array(
					'post_id' => (int) $event['id'],
					'url'     => $input['image_url'],
				)
			);
			if ( is_wp_error( $image ) ) {
				return $image;
			}
		} else {
			return self::problem( 'Send image_url or attachment_id.' );
		}

		return self::save_event(
			$event,
			array(
				'image'    => (string) wp_get_attachment_url( (int) $image['id'] ),
				'image_id' => (int) $image['id'],
			),
			(string) get_post_status( (int) $event['id'] )
		);
	}

	/**
	 * Calendars.
	 *
	 * @return array|WP_Error
	 */
	public static function list_calendars() {
		$rows = array();
		foreach ( self::calendar_names() as $calendar ) {
			$full = self::load_calendar( $calendar['calendar_id'] );
			if ( ! is_wp_error( $full ) ) {
				$rows[] = self::present_calendar( $full );
			}
		}

		return array( 'calendars' => $rows );
	}

	/**
	 * Load a calendar the way its editor does.
	 *
	 * @param int $calendar_id Calendar ID.
	 * @return array|WP_Error
	 */
	private static function load_calendar( int $calendar_id ) {
		$term = get_term( $calendar_id, 'event_cal' );
		if ( ! $term || is_wp_error( $term ) ) {
			return new WP_Error( 'eventkoi_not_found', __( 'Calendar not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		return self::call( 'GET', '/calendar', array( 'id' => $calendar_id ) );
	}

	/**
	 * A calendar the way an AI app reads it.
	 *
	 * @param array $calendar Calendar data.
	 * @return array
	 */
	private static function present_calendar( array $calendar ): array {
		$keys = array( 'name', 'slug', 'description', 'url', 'count', 'shortcode', 'color', 'display', 'timeframe', 'startday', 'calendar_filter', 'show_timezone', 'list_per_page' );

		return array( 'calendar_id' => (int) $calendar['id'] ) + array_intersect_key( $calendar, array_flip( $keys ) );
	}

	/**
	 * Save a calendar.
	 *
	 * @param array $calendar Calendar data.
	 * @return array|WP_Error
	 */
	private static function save_calendar( array $calendar ) {
		$saved = self::call( 'POST', '/update_calendar', array( 'calendar' => $calendar ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( ! empty( $saved['error'] ) ) {
			return self::problem( wp_strip_all_tags( (string) $saved['error'] ) );
		}

		$saved = self::load_calendar( (int) ( $saved['id'] ?? $calendar['id'] ) );

		return is_wp_error( $saved ) ? $saved : self::present_calendar( $saved );
	}

	/**
	 * Check calendar input the save would silently change.
	 *
	 * @param array $input Input.
	 * @return true|WP_Error
	 */
	private static function check_calendar( array $input ) {
		if ( isset( $input['color'] ) && ! sanitize_hex_color( $input['color'] ) ) {
			return self::problem( 'The colour must look like #477C97.' );
		}
		if ( isset( $input['name'] ) && '' === trim( $input['name'] ) ) {
			return self::problem( 'The name cannot be empty.' );
		}

		return true;
	}

	/**
	 * Change a calendar.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_calendar( array $input ) {
		$ok       = self::check_calendar( $input );
		$calendar = is_wp_error( $ok ) ? $ok : self::load_calendar( (int) $input['calendar_id'] );
		if ( is_wp_error( $calendar ) ) {
			return $calendar;
		}
		unset( $input['calendar_id'] );

		return self::save_calendar( array_merge( $calendar, $input ) );
	}

	/**
	 * Tickets of an event.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function list_tickets( array $input ) {
		$event = self::load_event( (int) $input['event_id'] );
		if ( is_wp_error( $event ) ) {
			return $event;
		}

		$tickets = self::call( 'GET', '/events/' . (int) $event['id'] . '/tickets', array( 'event_id' => (int) $event['id'] ) );
		if ( is_wp_error( $tickets ) ) {
			return $tickets;
		}

		$timezone = self::event_timezone( $event );

		return array(
			'event_id'   => (int) $event['id'],
			'attendance' => (string) ( $event['attendance_mode'] ?? '' ),
			'timezone'   => $timezone->getName(),
			'tickets'    => array_map(
				static function ( $ticket ) use ( $timezone ) {
					return self::present_ticket( $ticket, $timezone );
				},
				array_values( (array) ( $tickets['tickets'] ?? $tickets ) )
			),
		);
	}

	/**
	 * A ticket the way an AI app reads it.
	 *
	 * @param array         $ticket   Ticket row.
	 * @param \DateTimeZone $timezone Time zone.
	 * @return array
	 */
	private static function present_ticket( array $ticket, \DateTimeZone $timezone ): array {
		return array(
			'ticket_id'     => (int) ( $ticket['id'] ?? 0 ),
			'name'          => (string) ( $ticket['name'] ?? '' ),
			'description'   => (string) ( $ticket['description'] ?? '' ),
			'price'         => (float) ( $ticket['price'] ?? 0 ),
			'currency'      => (string) ( $ticket['currency'] ?? '' ),
			'quantity'      => isset( $ticket['quantity_available'] ) ? (int) $ticket['quantity_available'] : null,
			'sold'          => (int) ( $ticket['quantity_sold'] ?? 0 ),
			'max_per_order' => isset( $ticket['max_per_order'] ) ? (int) $ticket['max_per_order'] : null,
			'sale_starts'   => self::to_local( $ticket['sale_start'] ?? '', $timezone ),
			'sale_ends'     => self::to_local( $ticket['sale_end'] ?? '', $timezone ),
			'active'        => 'inactive' !== ( $ticket['status'] ?? '' ),
		);
	}

	/**
	 * Ticket input in stored fields.
	 *
	 * @param array         $input    Input.
	 * @param \DateTimeZone $timezone Time zone.
	 * @param array         $ticket   Ticket as it is now, when changing one.
	 * @return array|WP_Error
	 */
	private static function build_ticket( array $input, \DateTimeZone $timezone, array $ticket = array() ) {
		$out = array_intersect_key( $input, array_flip( array( 'name', 'description', 'price', 'max_per_order' ) ) );
		if ( isset( $out['name'] ) && '' === trim( $out['name'] ) ) {
			return self::problem( 'The ticket name cannot be empty.' );
		}
		if ( array_key_exists( 'quantity', $input ) ) {
			$out['quantity_available'] = $input['quantity'];
		}
		if ( isset( $input['active'] ) ) {
			$out['status'] = $input['active'] ? 'active' : 'inactive';
		}

		foreach ( array(
			'sale_starts' => 'sale_start',
			'sale_ends'   => 'sale_end',
		) as $from => $to ) {
			if ( array_key_exists( $from, $input ) ) {
				$out[ $to ] = self::read_moment( (string) $input[ $from ], $timezone );
				if ( is_wp_error( $out[ $to ] ) ) {
					return $out[ $to ];
				}
			}
		}

		$from = array_key_exists( 'sale_start', $out ) ? $out['sale_start'] : ( $ticket['sale_start'] ?? '' );
		$to   = array_key_exists( 'sale_end', $out ) ? $out['sale_end'] : ( $ticket['sale_end'] ?? '' );
		if ( $from && $to && strtotime( rtrim( $to, 'Z' ) . ' UTC' ) < strtotime( rtrim( $from, 'Z' ) . ' UTC' ) ) {
			return self::problem( 'Ticket sales cannot end before they start.' );
		}

		return $out;
	}

	/**
	 * Add a ticket.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function create_ticket( array $input ) {
		$event = self::load_event( (int) $input['event_id'] );
		if ( is_wp_error( $event ) ) {
			return $event;
		}

		$timezone = self::event_timezone( $event );
		$ticket   = self::build_ticket( $input, $timezone );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, needs the current rows.
		$last                 = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(sort_order) FROM %i WHERE event_id = %d', $wpdb->prefix . 'eventkoi_tickets', (int) $event['id'] ) );
		$ticket['sort_order'] = null === $last ? 0 : (int) $last + 1;

		$saved = self::call( 'POST', '/events/' . (int) $event['id'] . '/tickets', $ticket );

		// A new ticket always starts active.
		if ( ! is_wp_error( $saved ) && 'inactive' === ( $ticket['status'] ?? '' ) ) {
			$hidden = self::update_ticket(
				array(
					'ticket_id' => (int) $saved['ticket']['id'],
					'active'    => false,
				)
			);
			if ( is_wp_error( $hidden ) ) {
				// Better no ticket than one on sale that should not be.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, the row made just now.
				$wpdb->delete( $wpdb->prefix . 'eventkoi_tickets', array( 'id' => (int) $saved['ticket']['id'] ), array( '%d' ) );
			}

			return $hidden;
		}

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$out = self::present_ticket( (array) $saved['ticket'], $timezone );
		if ( 'tickets' !== ( $event['attendance_mode'] ?? '' ) ) {
			$out['note'] = 'This event does not sell tickets yet, so nobody can buy this one. Set its attendance to tickets with update-event.';
		}

		return $out;
	}

	/**
	 * Find a ticket and its event.
	 *
	 * @param int $ticket_id Ticket ID.
	 * @return array|WP_Error Ticket and event.
	 */
	private static function load_ticket( int $ticket_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, needs the current row.
		$ticket = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'eventkoi_tickets', $ticket_id ), ARRAY_A );
		if ( ! $ticket ) {
			return new WP_Error( 'eventkoi_not_found', __( 'Ticket not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		$event = self::load_event( (int) $ticket['event_id'] );

		return is_wp_error( $event ) ? $event : array( $ticket, $event );
	}

	/**
	 * Change a ticket.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_ticket( array $input ) {
		$loaded = self::load_ticket( (int) $input['ticket_id'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}

		$timezone = self::event_timezone( $loaded[1] );
		$changes  = self::build_ticket( $input, $timezone, $loaded[0] );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		if ( empty( $changes ) ) {
			return self::problem( 'Nothing to change was sent.' );
		}

		$saved = self::call( 'PUT', '/tickets/' . (int) $input['ticket_id'], $changes );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$loaded = self::load_ticket( (int) $input['ticket_id'] );

		return is_wp_error( $loaded ) ? $loaded : self::present_ticket( $loaded[0], $timezone );
	}

	/**
	 * What deleting a ticket means.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function about_delete_ticket( array $input ) {
		$loaded = self::load_ticket( (int) $input['ticket_id'] );

		return is_wp_error( $loaded ) ? $loaded : array(
			'action' => 'Permanently delete a ticket type',
			'ticket' => $loaded[0]['name'],
			'event'  => $loaded[1]['title'],
			'sold'   => (int) ( $loaded[0]['quantity_sold'] ?? 0 ),
		);
	}

	/**
	 * Delete a ticket.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function delete_ticket( array $input ) {
		$result = self::call( 'DELETE', '/tickets/' . (int) $input['ticket_id'] );

		return is_wp_error( $result ) ? $result : array( 'deleted' => true );
	}

	/**
	 * Sales.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function sales_report( array $input ) {
		$params = array_intersect_key( $input, array( 'event_id' => true ) );
		foreach ( array( 'from', 'to' ) as $key ) {
			if ( empty( $input[ $key ] ) ) {
				continue;
			}
			$date = self::read_date( (string) $input[ $key ], wp_timezone() );
			if ( is_wp_error( $date ) ) {
				return $date;
			}
			// Orders are stored in UTC, and the last day counts in full.
			list( $moment, $has_time ) = $date;
			$params[ $key ]            = self::to_utc( 'to' === $key && ! $has_time ? $moment->setTime( 23, 59, 59 ) : $moment );
		}

		$stats = self::call( 'GET', '/tickets/combined-stats', $params );
		if ( is_wp_error( $stats ) ) {
			return $stats;
		}

		$stats['note'] = self::MONEY_NOTE;
		if ( count( (array) ( $stats['currencies'] ?? array() ) ) > 1 ) {
			unset( $stats['total_earnings'], $stats['refund_amount'] );
			$stats['note'] .= ' Sales are in more than one currency, so there is no overall amount. Give the amount for each currency and never add them together.';
		}

		return $stats;
	}

	/**
	 * People attending an event.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function list_attendees( array $input ) {
		$event_id = (int) $input['event_id'];
		if ( 'eventkoi_event' !== get_post_type( $event_id ) ) {
			return new WP_Error( 'eventkoi_not_found', __( 'Event not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		$params = array( 'event_id' => $event_id );
		if ( ! empty( $input['date_id'] ) ) {
			$params['instance_ts'] = (int) $input['date_id'];
		}

		$rsvps   = self::call( 'GET', '/rsvps', $params + ( isset( $params['instance_ts'] ) ? array() : array( 'all_instances' => 1 ) ) );
		$tickets = self::call( 'GET', '/tickets/attendees', $params );
		if ( is_wp_error( $rsvps ) || is_wp_error( $tickets ) ) {
			return is_wp_error( $rsvps ) ? $rsvps : $tickets;
		}

		$tickets  = array_values( (array) ( $tickets['attendees'] ?? $tickets['items'] ?? $tickets ) );
		$rsvps    = array_values( (array) $rsvps );
		$per_page = (int) ( $input['per_page'] ?? 100 );
		$page     = (int) ( $input['page'] ?? 1 );
		$from     = ( $page - 1 ) * $per_page;
		$out      = array(
			'event_id'      => $event_id,
			'rsvps_total'   => count( $rsvps ),
			'tickets_total' => count( $tickets ),
			'page'          => $page,
			'rsvps'         => self::without_noise( array_slice( $rsvps, $from, $per_page ) ),
			'tickets'       => self::without_noise( array_slice( $tickets, $from, $per_page ) ),
		);
		if ( max( count( $rsvps ), count( $tickets ) ) > $from + $per_page ) {
			$out['more'] = sprintf( 'This is only part of the list. Ask for page %d for the next part.', $page + 1 );
		}

		return $out;
	}

	/**
	 * Drop codes that let anyone in, pictures and empty values from rows about people.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private static function without_noise( array $rows ): array {
		$out = array();
		foreach ( $rows as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/token|secret|avatar|ip_address|user_agent|qr|checkin_url|checkin_code|session|client_/i', $key ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$value = self::without_noise( $value );
			}
			if ( null === $value || '' === $value || array() === $value ) {
				continue;
			}
			$out[ $key ] = $value;
		}

		return array_is_list( $rows ) ? array_values( $out ) : $out;
	}

	/**
	 * Adding someone needs no confirmation, emailing them does.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error|null
	 */
	public static function about_add_attendee( array $input ) {
		if ( empty( $input['send_email'] ) ) {
			return null;
		}
		if ( ! AI_Access::allows( array( 'sensitive' ) ) ) {
			return new WP_Error( 'eventkoi_forbidden', sprintf( 'Sending email needs "%s" to be on under %s. The person can be added without an email.', AI_Access::label( 'sensitive' ), AI_Access::WHERE ), array( 'status' => 403 ) );
		}
		if ( ! is_email( (string) ( $input['email'] ?? '' ) ) ) {
			return self::problem( 'A working email address is needed to send the ticket.' );
		}
		$loaded = self::load_ticket( (int) $input['ticket_id'] );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}

		$date_id = (int) ( $input['date_id'] ?? 0 );

		return array(
			'action'   => 'Add an attendee and email them the ticket',
			'event'    => (string) ( $loaded[1]['title'] ?? '' ),
			'date'     => $date_id ? self::to_local( $date_id, self::event_timezone( $loaded[1] ) ) : '',
			'ticket'   => (string) $loaded[0]['name'],
			'quantity' => (int) ( $input['quantity'] ?? 1 ),
			'name'     => (string) $input['name'],
			'email_to' => (string) $input['email'],
		);
	}

	/**
	 * Add someone by hand.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function add_attendee( array $input ) {
		return self::call(
			'POST',
			'/tickets/orders/add-attendee',
			array(
				'event_id'    => (int) $input['event_id'],
				'ticket_id'   => (int) $input['ticket_id'],
				'name'        => (string) $input['name'],
				'email'       => (string) ( $input['email'] ?? '' ),
				'quantity'    => (int) ( $input['quantity'] ?? 1 ),
				'instance_ts' => (int) ( $input['date_id'] ?? 0 ),
				'send_email'  => ! empty( $input['send_email'] ),
			)
		);
	}

	/**
	 * What a new email address on an order means. Nothing to confirm for a name.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error|null
	 */
	public static function about_update_order_customer( array $input ) {
		if ( ! isset( $input['email'] ) ) {
			return null;
		}
		$order = self::get_order( $input );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		return array(
			'action'    => 'Change the email address of an order',
			'order_id'  => (string) $input['order_id'],
			'customer'  => trim( ( $order['customer_name'] ?? '' ) . ' ' . ( $order['customer_email'] ?? '' ) ),
			'new_email' => (string) $input['email'],
			'effect'    => 'Emails about this order, including its tickets, go to the new address from now on.',
		);
	}

	/**
	 * Correct who an order belongs to.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_order_customer( array $input ) {
		if ( ! isset( $input['name'] ) && ! isset( $input['email'] ) ) {
			return self::problem( 'Nothing to change was sent.' );
		}
		$order = self::call( 'GET', '/tickets/orders/get', array( 'id' => (string) $input['order_id'] ) );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		// The save replaces both, so the one not sent goes along as it is.
		$row   = (array) ( $order['order'] ?? $order );
		$saved = self::call(
			'POST',
			'/tickets/orders/update-customer',
			array(
				'order_id'       => (string) $input['order_id'],
				'customer_name'  => (string) ( $input['name'] ?? $row['customer_name'] ?? '' ),
				'customer_email' => (string) ( $input['email'] ?? $row['customer_email'] ?? '' ),
			)
		);

		return is_wp_error( $saved ) ? $saved : self::without_noise( $saved );
	}

	/**
	 * Correct a name or email.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_attendee( array $input ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, needs the current row.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . 'eventkoi_ticket_orders', (int) $input['attendee_id'] ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'eventkoi_not_found', __( 'Attendee not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}
		if ( ! isset( $input['name'] ) && ! isset( $input['email'] ) ) {
			return self::problem( 'Nothing to change was sent.' );
		}

		// The save replaces both, so the one not sent goes along as it is shown.
		$name   = (string) ( $row['attendee_name'] ?? '' );
		$name   = '' !== $name ? $name : (string) ( $row['customer_name'] ?? '' );
		$email  = (string) ( $row['attendee_email'] ?? '' );
		$email  = '' !== $email ? $email : (string) ( $row['customer_email'] ?? '' );
		$result = self::call(
			'POST',
			'/tickets/attendees/update',
			array(
				'id'             => (int) $input['attendee_id'],
				'attendee_name'  => (string) ( $input['name'] ?? $name ),
				'attendee_email' => (string) ( $input['email'] ?? $email ),
			)
		);

		return is_wp_error( $result ) ? $result : self::without_noise( $result );
	}

	/**
	 * Check people in or out.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function check_in( array $input ) {
		$in = (bool) ( $input['checked_in'] ?? true );
		if ( 'rsvp' === $input['type'] ) {
			return self::call(
				'POST',
				'/rsvps/bulk',
				array(
					'ids'    => $input['attendee_ids'],
					'action' => 'checkin',
					'status' => $in ? 'checked_in' : 'none',
				)
			);
		}

		$done   = 0;
		$failed = array();
		foreach ( $input['attendee_ids'] as $attendee_id ) {
			$result = self::call(
				'POST',
				'/tickets/attendees/checkin',
				array(
					'id'     => (int) $attendee_id,
					'action' => $in ? 'checked_in' : 'check_in',
				)
			);
			if ( is_wp_error( $result ) ) {
				$failed[] = array(
					'attendee_id' => (int) $attendee_id,
					'problem'     => $result->get_error_message(),
				);
			} else {
				++$done;
			}
		}

		return array(
			'changed' => $done,
			'failed'  => $failed,
		);
	}

	/**
	 * Change RSVP answers.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_rsvps( array $input ) {
		return self::call(
			'POST',
			'/rsvps/bulk',
			array(
				'ids'    => $input['rsvp_ids'],
				'action' => 'status',
				'status' => $input['status'],
			)
		);
	}

	/**
	 * RSVP rows by ID.
	 *
	 * @param array $ids RSVP IDs.
	 * @return array|WP_Error
	 */
	private static function load_rsvps( array $ids ) {
		if ( ! Permissions::user_can( 'eventkoi_attendees_manage' ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to do this.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		global $wpdb;

		$rows = array();
		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, needs the current row.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, event_id, name, email, status FROM %i WHERE id = %d', $wpdb->prefix . 'eventkoi_rsvps', $id ), ARRAY_A );
			if ( ! $row ) {
				return self::problem( sprintf( 'There is no RSVP with ID %d.', $id ) );
			}
			$row['event'] = eventkoi_event_title_text( (int) $row['event_id'] );
			$rows[]       = $row;
		}

		return $rows;
	}

	/**
	 * What deleting RSVPs means.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function about_delete_rsvps( array $input ) {
		$rows = self::load_rsvps( $input['rsvp_ids'] );

		return is_wp_error( $rows ) ? $rows : array(
			'action' => 'Permanently delete RSVPs',
			'rsvps'  => $rows,
		);
	}

	/**
	 * Delete RSVPs.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function delete_rsvps( array $input ) {
		return self::call(
			'POST',
			'/rsvps/bulk',
			array(
				'ids'    => $input['rsvp_ids'],
				'action' => 'delete',
			)
		);
	}

	/**
	 * Orders.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function list_orders( array $input ) {
		$orders = self::call( 'GET', '/tickets/all-orders' );
		if ( is_wp_error( $orders ) ) {
			return $orders;
		}

		$orders = array_values( (array) ( $orders['orders'] ?? $orders ) );
		$search = strtolower( trim( (string) ( $input['search'] ?? '' ) ) );
		$orders = array_values(
			array_filter(
				$orders,
				static function ( $order ) use ( $input, $search ) {
					if ( ! is_array( $order ) ) {
						return false;
					}
					if ( ! empty( $order['is_archived'] ) !== ! empty( $input['archived'] ) ) {
						return false;
					}
					if ( ! empty( $input['event_id'] ) && ! in_array( (int) $input['event_id'], array_map( 'intval', (array) ( $order['event_ids'] ?? array() ) ), true ) ) {
						return false;
					}
					$text = strtolower( implode( ' ', array( $order['customer_name'] ?? '', $order['customer_email'] ?? '', $order['order_id'] ?? '', $order['id'] ?? '' ) ) );

					return '' === $search || false !== strpos( $text, $search );
				}
			)
		);

		$per_page = (int) ( $input['per_page'] ?? 20 );
		$page     = (int) ( $input['page'] ?? 1 );

		return array(
			'total'  => count( $orders ),
			'page'   => $page,
			'note'   => self::MONEY_NOTE,
			'orders' => self::without_noise( array_slice( $orders, ( $page - 1 ) * $per_page, $per_page ) ),
		);
	}

	/**
	 * One order.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function get_order( array $input ) {
		$order = self::call( 'GET', '/tickets/orders/get', array( 'id' => (string) $input['order_id'] ) );

		return is_wp_error( $order ) ? $order : array( 'note' => self::MONEY_NOTE ) + self::without_noise( $order );
	}

	/**
	 * Archive an order or bring it back.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function archive_order( array $input ) {
		return self::call(
			'POST',
			'/tickets/orders/archive',
			array(
				'order_id' => (string) $input['order_id'],
				'mode'     => ( $input['archived'] ?? true ) ? 'archive' : 'unarchive',
			)
		);
	}

	/**
	 * Who gets the email again.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function about_resend( array $input ) {
		if ( empty( $input['order_id'] ) === empty( $input['rsvp_ids'] ) ) {
			return self::problem( 'Send either order_id or rsvp_ids.' );
		}
		if ( ! Permissions::user_can( empty( $input['order_id'] ) ? 'eventkoi_attendees_manage' : 'eventkoi_orders_manage' ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to do this.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		if ( ! empty( $input['order_id'] ) ) {
			$order = self::get_order( $input );

			return is_wp_error( $order ) ? $order : array(
				'action' => 'Email the ticket confirmation again',
				'order'  => $order,
			);
		}

		$rows = self::load_rsvps( $input['rsvp_ids'] );

		return is_wp_error( $rows ) ? $rows : array(
			'action' => 'Email the RSVP confirmation again',
			'rsvps'  => $rows,
		);
	}

	/**
	 * Send a confirmation again.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function resend_confirmation( array $input ) {
		if ( ! empty( $input['order_id'] ) ) {
			return self::call( 'POST', '/tickets/orders/resend-confirmation', array( 'order_id' => (string) $input['order_id'] ) );
		}

		return self::call(
			'POST',
			'/rsvps/bulk',
			array(
				'ids'    => $input['rsvp_ids'],
				'action' => 'resend_email',
			)
		);
	}

	/**
	 * What deleting events means.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function about_delete_events( array $input ) {
		$titles = self::check_events( $input['event_ids'], true );

		return is_wp_error( $titles ) ? $titles : array(
			'action' => 'Permanently delete events. This cannot be undone.',
			'events' => array_values( $titles ),
		);
	}

	/**
	 * Add several events.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function import_events( array $input ) {
		$rows = array();
		foreach ( $input['rows'] as $index => $row ) {
			// The importer also reads 03/04/2027, which is a different day per country.
			foreach ( array( 'start_date', 'end_date' ) as $field ) {
				$text = trim( (string) ( $row[ $field ] ?? '' ) );
				if ( '' === $text ) {
					continue;
				}
				$date = self::read_date( $text, wp_timezone() );
				if ( is_wp_error( $date ) || $date[1] ) {
					return self::problem( sprintf( 'Nothing was added. Row %1$d: "%2$s" is not a %3$s that can be used. Write YYYY-MM-DD.', $index + 1, $text, $field ) );
				}
			}
			$rows[] = array( 'row' => $index + 1 ) + $row;
		}

		return self::call(
			'POST',
			empty( $input['check_only'] ) ? '/csv-import/run' : '/csv-import/check',
			array(
				'rows'       => $rows,
				'date_order' => 'ymd',
			)
		);
	}

	/**
	 * Add an event from a web page.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function import_from_url( array $input ) {
		return self::call( 'POST', '/url-import', array( 'url' => (string) $input['url'] ) );
	}

	/**
	 * Settings without anything secret.
	 *
	 * @return array
	 */
	public static function get_settings(): array {
		$settings = array();
		foreach ( (array) Settings::get() as $key => $value ) {
			$visible = in_array( $key, self::writable_settings(), true ) || 'permalinks' === $key || ( AI_Access::allows( array( 'people' ) ) && in_array( $key, self::guarded_settings(), true ) );
			if ( $visible ) {
				$settings[ $key ] = 'currency' === $key ? self::site_currency() : $value;
			}
		}

		return array(
			'settings'         => $settings,
			'email_settings'   => self::guarded_settings(),
			'general_settings' => array_map(
				static function ( $rule ) {
					return $rule[1];
				},
				self::GENERAL_SETTINGS
			),
		);
	}

	/**
	 * Names of the settings that can be changed here.
	 *
	 * @return string[]
	 */
	private static function writable_settings(): array {
		return array_keys( self::GENERAL_SETTINGS );
	}

	/**
	 * Names of the settings that decide who gets which email, and who can
	 * submit events. They have a tool of their own that asks first.
	 *
	 * @return string[]
	 */
	private static function guarded_settings(): array {
		return array_values(
			array_filter(
				array_keys( Permissions::settings_key_caps() ),
				static function ( $key ) {
					return preg_match( '/email|^submissions_/', $key ) && ! preg_match( self::PRIVATE_SETTINGS, $key );
				}
			)
		);
	}

	/**
	 * What changing email or submission settings means.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function about_guarded_settings( array $input ) {
		$settings = (array) $input['settings'];
		$allowed  = self::guarded_settings();
		$now      = Settings::get();
		$changes  = array();
		foreach ( $settings as $key => $value ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				return self::problem( sprintf( 'The setting "%s" cannot be changed here. See get-settings for the ones that can.', $key ) );
			}
			if ( ! Permissions::user_can( Permissions::cap_for_settings_key( $key ) ) ) {
				return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to change this setting.', 'eventkoi-lite' ), array( 'status' => 403 ) );
			}
			$changes[] = array(
				'setting' => $key,
				'now'     => $now[ $key ] ?? null,
				'new'     => $value,
			);
		}

		return empty( $changes ) ? self::problem( 'Nothing to change was sent.' ) : array(
			'action'  => 'Change email or submission settings',
			'changes' => $changes,
		);
	}

	/**
	 * Change email or submission settings.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_guarded_settings( array $input ) {
		$ok = self::about_guarded_settings( $input );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		$settings = array_map(
			static function ( $value ) {
				return is_bool( $value ) ? ( $value ? '1' : '0' ) : $value;
			},
			(array) $input['settings']
		);
		$saved    = self::call( 'POST', '/settings', $settings );

		return is_wp_error( $saved ) ? $saved : array( 'settings' => array_intersect_key( Settings::get(), $settings ) );
	}

	/**
	 * What archiving an order means.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function about_archive_order( array $input ) {
		$order = self::get_order( $input );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$archive = (bool) ( $input['archived'] ?? true );
		$woo     = 0 === strpos( (string) $input['order_id'], 'wc_' );
		$effect  = $archive ? 'The order leaves the list and its tickets stop counting. No money is refunded.' : 'The order and its tickets come back.';
		if ( $woo ) {
			$effect .= $archive ? ' The WooCommerce order is cancelled, which can email the customer.' : ' The WooCommerce order gets its earlier status back, which can email the customer.';
		}

		return array(
			'action'   => $archive ? 'Archive an order' : 'Bring an archived order back',
			'order_id' => (string) $input['order_id'],
			'customer' => trim( ( $order['customer_name'] ?? '' ) . ' ' . ( $order['customer_email'] ?? '' ) ),
			'effect'   => $effect,
		);
	}

	/**
	 * Change settings.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_settings( array $input ) {
		$settings = (array) $input['settings'];
		$writable = self::writable_settings();
		foreach ( $settings as $key => $value ) {
			if ( ! in_array( $key, $writable, true ) ) {
				return self::problem( sprintf( 'The setting "%s" cannot be changed here. See get-settings for the ones that can.', $key ) );
			}
			if ( is_bool( $value ) ) {
				$value            = $value ? '1' : '0';
				$settings[ $key ] = $value;
			}
			if ( isset( self::GENERAL_SETTINGS[ $key ] ) ) {
				list( $pattern, $help ) = self::GENERAL_SETTINGS[ $key ];
				foreach ( (array) $value as $item ) {
					if ( is_array( $value ) !== ( 'working_days' === $key ) || ! is_scalar( $item ) || ! preg_match( $pattern, (string) $item ) ) {
						return self::problem( sprintf( 'That value does not fit "%1$s". %2$s', $key, $help ) );
					}
				}
			}
			if ( ! Permissions::user_can( Permissions::cap_for_settings_key( $key ) ) ) {
				return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to change this setting.', 'eventkoi-lite' ), array( 'status' => 403 ) );
			}
		}
		if ( empty( $settings ) ) {
			return self::problem( 'Nothing to change was sent.' );
		}

		$saved = self::call( 'POST', '/settings', $settings );

		return is_wp_error( $saved ) ? $saved : array( 'settings' => array_intersect_key( self::get_settings()['settings'], $settings ) );
	}
}
