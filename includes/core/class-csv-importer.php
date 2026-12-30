<?php
/**
 * CSV Event Importer.
 *
 * Checks rows of a spreadsheet and turns them into EventKoi events. The admin
 * reads the file and matches its columns; every date is worked out here, by the
 * same code for the preview and for the import.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use EventKoi\API\REST;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class CSV_Importer
 */
class CSV_Importer {

	/**
	 * Event meta: identifies the row an event was created from.
	 *
	 * @var string
	 */
	const UID_META = '_csv_import_source_uid';

	/**
	 * Most rows to check in one request.
	 *
	 * @var int
	 */
	const MAX_CHECK_ROWS = 500;

	/**
	 * Most rows to import in one request.
	 *
	 * @var int
	 */
	const MAX_IMPORT_ROWS = 50;

	/**
	 * Fields a column can be matched to.
	 *
	 * @var string[]
	 */
	const FIELDS = array( 'title', 'description', 'start_date', 'start_time', 'end_date', 'end_time', 'all_day', 'location', 'address', 'image' );

	/**
	 * Month names in lowercase, with their number.
	 *
	 * @var array<string,int>|null
	 */
	private static $months = null;

	/**
	 * Initialize hooks.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		foreach ( array( 'check', 'run' ) as $action ) {
			register_rest_route(
				EVENTKOI_API,
				'/csv-import/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_' . $action ),
					'permission_callback' => array( REST::class, 'private_api' ),
				)
			);
		}
	}

	/**
	 * Check rows without creating anything.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_check( WP_REST_Request $request ) {
		$rows = self::request_rows( $request, self::MAX_CHECK_ROWS );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$order  = self::request_date_order( $request );
		$events = array();
		foreach ( $rows as $row ) {
			$events[] = self::read_row( $row, $order );
		}

		$existing = self::existing_uids( array_column( $events, 'uid' ) );
		$results  = array();
		foreach ( $events as $index => $event ) {
			$status = 'new';
			if ( '' !== $event['error'] ) {
				$status = 'error';
			} elseif ( isset( $existing[ $event['uid'] ] ) ) {
				$status = 'exists';
			}

			$results[] = array(
				'row'      => (int) ( $rows[ $index ]['row'] ?? 0 ),
				'status'   => $status,
				'uid'      => $event['uid'],
				'title'    => $event['title'],
				'when'     => $event['when'],
				'location' => implode( ', ', array_filter( array( $event['location'], $event['address'] ), 'strlen' ) ),
				'message'  => $event['error'],
				'warnings' => $event['warnings'],
			);
		}

		return rest_ensure_response( array( 'results' => $results ) );
	}

	/**
	 * Create events from rows. Rows imported before are left alone.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_run( WP_REST_Request $request ) {
		$rows = self::request_rows( $request, self::MAX_IMPORT_ROWS );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$order   = self::request_date_order( $request );
		$results = array();

		foreach ( $rows as $row ) {
			$event  = self::read_row( $row, $order );
			$result = array(
				'row'          => (int) ( $row['row'] ?? 0 ),
				'status'       => 'imported',
				'title'        => $event['title'],
				'message'      => '',
				'image_failed' => false,
			);

			if ( '' !== $event['error'] ) {
				$result['status']  = 'error';
				$result['message'] = $event['error'];
			} elseif ( ! empty( self::existing_uids( array( $event['uid'] ) ) ) ) {
				$result['status'] = 'exists';
			} else {
				$event_id = self::create_event( $event );
				if ( is_wp_error( $event_id ) ) {
					$result['status']  = 'error';
					$result['message'] = $event_id->get_error_message();
				} else {
					$result['event_id']     = $event_id;
					$result['image_failed'] = '' !== $event['image'] && ! ICS_Importer::import_event_image( $event_id, $event['image'] );
				}
			}

			$results[] = $result;
		}

		return rest_ensure_response( array( 'results' => $results ) );
	}

	/**
	 * The rows sent with a request.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param int             $limit   Most rows allowed.
	 * @return array|WP_Error
	 */
	private static function request_rows( WP_REST_Request $request, $limit ) {
		$rows = $request->get_param( 'rows' );

		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return new WP_Error( 'no_rows', __( 'No events found in file.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		if ( count( $rows ) > $limit ) {
			return new WP_Error( 'too_many_rows', __( 'Too many rows were sent at once.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		return array_values( array_filter( $rows, 'is_array' ) );
	}

	/**
	 * Whether numeric dates start with the day or the month.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return string dmy or mdy.
	 */
	private static function request_date_order( WP_REST_Request $request ) {
		return 'mdy' === $request->get_param( 'date_order' ) ? 'mdy' : 'dmy';
	}

	/**
	 * Read one row into event data.
	 *
	 * @param array  $row   Cell values by field.
	 * @param string $order dmy or mdy.
	 * @return array Event data. The error is empty when the row can be imported.
	 */
	public static function read_row( $row, $order = 'dmy' ) {
		$cells = array();
		foreach ( self::FIELDS as $field ) {
			$value           = $row[ $field ] ?? '';
			$cells[ $field ] = is_scalar( $value ) ? trim( wp_check_invalid_utf8( (string) $value, true ) ) : '';
		}

		$event = array(
			'title'       => self::clean_line( $cells['title'] ),
			'description' => self::clean_description( $cells['description'] ),
			'location'    => self::clean_line( $cells['location'] ),
			'address'     => self::clean_line( $cells['address'] ),
			'image'       => '',
			'start'       => '',
			'end'         => '',
			'all_day'     => false,
			'multi_day'   => false,
			'when'        => '',
			'uid'         => '',
			'error'       => '',
			'warnings'    => array(),
		);

		$dates = self::read_dates( $cells, $order );
		if ( is_wp_error( $dates ) ) {
			$event['error'] = $dates->get_error_message();
		} else {
			$event = array_merge( $event, $dates );
		}

		if ( '' === $event['title'] ) {
			$event['error'] = __( 'The title is missing.', 'eventkoi-lite' );
		}

		if ( '' !== $cells['image'] ) {
			$image = esc_url_raw( $cells['image'], array( 'http', 'https' ) );
			if ( preg_match( '#^https?://#i', $cells['image'] ) && '' !== $image ) {
				$event['image'] = $image;
			} else {
				$event['warnings'][] = __( 'The image is not a web address, so it is left out.', 'eventkoi-lite' );
			}
		}

		if ( '' === $event['error'] ) {
			$event['uid'] = md5(
				wp_json_encode(
					array(
						strtolower( remove_accents( $event['title'] ) ),
						$event['start'],
						$event['all_day'],
						strtolower( remove_accents( $event['location'] . '|' . $event['address'] ) ),
					)
				)
			);
		}

		return $event;
	}

	/**
	 * Clean a one-line value.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private static function clean_line( $value ) {
		$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$value = str_replace( '&amp;', '&', wp_kses( $value, array() ) );

		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}

	/**
	 * Clean a description, keeping its paragraphs and line breaks.
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private static function clean_description( $value ) {
		return '' === $value ? '' : trim( wp_kses_post( wpautop( $value ) ) );
	}

	/**
	 * Work out when an event starts and ends.
	 *
	 * @param array  $cells Cell values by field.
	 * @param string $order dmy or mdy.
	 * @return array|WP_Error
	 */
	private static function read_dates( $cells, $order ) {
		if ( '' === $cells['start_date'] ) {
			return new WP_Error( 'no_start', __( 'The start date is missing.', 'eventkoi-lite' ) );
		}

		$start_day = self::parse_date( $cells['start_date'], $order );
		if ( ! $start_day ) {
			/* translators: %s: the value from the file. */
			$message = __( 'The start date could not be read: %s', 'eventkoi-lite' );
			return self::unreadable( $message, $cells['start_date'] );
		}

		$end_day = null;
		if ( '' !== $cells['end_date'] ) {
			$end_day = self::parse_date( $cells['end_date'], $order );
			if ( ! $end_day ) {
				/* translators: %s: the value from the file. */
				$message = __( 'The end date could not be read: %s', 'eventkoi-lite' );
				return self::unreadable( $message, $cells['end_date'] );
			}
		}

		$all_day = self::parse_yes_no( $cells['all_day'] );
		if ( null === $all_day ) {
			/* translators: %s: the value from the file. */
			$message = __( 'All day should be yes or no: %s', 'eventkoi-lite' );
			return self::unreadable( $message, $cells['all_day'] );
		}

		$start_text = '' !== $cells['start_time'] ? $cells['start_time'] : $start_day['time'];
		$end_text   = '' !== $cells['end_time'] ? $cells['end_time'] : ( $end_day['time'] ?? '' );
		$timed      = '' !== $start_text || '' !== $end_text;

		if ( true === $all_day || ( '' === $all_day && ! $timed ) ) {
			return self::all_day_dates( $start_day, $end_day );
		}

		if ( '' === $start_text ) {
			return new WP_Error( 'no_start_time', __( 'The start time is missing.', 'eventkoi-lite' ) );
		}

		$start_time = self::parse_time( $start_text, $order );
		if ( ! $start_time ) {
			/* translators: %s: the value from the file. */
			$message = __( 'The start time could not be read: %s', 'eventkoi-lite' );
			return self::unreadable( $message, $start_text );
		}

		$end_time = null;
		if ( '' !== $end_text ) {
			$end_time = self::parse_time( $end_text, $order );
			if ( ! $end_time ) {
				/* translators: %s: the value from the file. */
				$message = __( 'The end time could not be read: %s', 'eventkoi-lite' );
				return self::unreadable( $message, $end_text );
			}
		} elseif ( $end_day && $end_day['date'] !== $start_day['date'] ) {
			return new WP_Error( 'no_end_time', __( 'The end time is missing.', 'eventkoi-lite' ) );
		}

		$start = self::local_time( $start_day['date'], $start_time );
		$end   = $end_time ? self::local_time( ( $end_day ?? $start_day )['date'], $end_time ) : null;

		// An event from 22:00 to 02:00 with no end date ends the next day.
		if ( $end && ! $end_day && $end < $start ) {
			$end = $end->modify( '+1 day' );
		}

		if ( $end && $end < $start ) {
			return new WP_Error( 'end_before_start', __( 'The end is before the start.', 'eventkoi-lite' ) );
		}

		$start = $start->setTimezone( wp_timezone() );
		$end   = $end ? $end->setTimezone( wp_timezone() ) : null;

		return array(
			'start'     => self::to_utc( $start ),
			'end'       => $end ? self::to_utc( $end ) : '',
			'all_day'   => false,
			'multi_day' => $end && $start->format( 'Y-m-d' ) !== $end->format( 'Y-m-d' ),
			'when'      => self::describe( $start, $end, false ),
		);
	}

	/**
	 * Dates of an all-day event. The end date is its last day.
	 *
	 * @param array      $start_day Parsed start date.
	 * @param array|null $end_day   Parsed end date.
	 * @return array|WP_Error
	 */
	private static function all_day_dates( $start_day, $end_day ) {
		$last = ( $end_day ?? $start_day )['date'];

		if ( $last < $start_day['date'] ) {
			return new WP_Error( 'end_before_start', __( 'The end is before the start.', 'eventkoi-lite' ) );
		}

		$start = new \DateTimeImmutable( $start_day['date'] . ' 00:00:00', wp_timezone() );
		$end   = new \DateTimeImmutable( $last . ' 23:59:59', wp_timezone() );

		return array(
			'start'     => self::to_utc( $start ),
			'end'       => self::to_utc( $end ),
			'all_day'   => true,
			'multi_day' => $last !== $start_day['date'],
			'when'      => self::describe( $start, $end, true ),
		);
	}

	/**
	 * An error that quotes the value from the file.
	 *
	 * @param string $message Message with a %s.
	 * @param string $value   Cell value.
	 * @return WP_Error
	 */
	private static function unreadable( $message, $value ) {
		return new WP_Error( 'unreadable', sprintf( $message, mb_substr( $value, 0, 40 ) ) );
	}

	/**
	 * Read a date, with whatever follows it as the time.
	 *
	 * @param string $text  Cell value.
	 * @param string $order dmy or mdy, for dates such as 03/04/2027.
	 * @return array{date:string,time:string}|null
	 */
	public static function parse_date( $text, $order = 'dmy' ) {
		$text = self::normalize( $text );

		if ( preg_match( '/^(\d{4})([-\/.])(\d{1,2})\2(\d{1,2})(?!\d)(.*)$/su', $text, $m ) ) {
			return self::date_parts( $m[1], $m[3], $m[4], $m[5] );
		}

		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})(?!\d)(.*)$/su', $text, $m ) ) {
			return self::date_parts( $m[1], $m[2], $m[3], $m[4] );
		}

		if ( preg_match( '/^(\d{1,2})\s?([-\/.])\s?(\d{1,2})\s?\2\s?(\d{4}|\d{2})(?!\d)\.?(.*)$/su', $text, $m ) ) {
			return 'mdy' === $order
				? self::date_parts( $m[4], $m[1], $m[3], $m[5] )
				: self::date_parts( $m[4], $m[3], $m[1], $m[5] );
		}

		// A weekday in front of a written date says nothing new.
		if ( preg_match( '/^([\p{L}\p{M}]+)\.?,?\s+(.+)$/su', $text, $m ) && ! self::month_number( $m[1] ) ) {
			$text = $m[2];
		}

		if ( preg_match( '/^(\d{1,2})(?:st|nd|rd|th|er|\.|º|ª)?[\s-]*(?:de\s+|of\s+)?([\p{L}\p{M}]+)\.?,?[\s-]*(?:de\s+)?(\d{4}|\d{2}(?![\d:.]))(.*)$/su', $text, $m ) ) {
			return self::date_parts( $m[3], self::month_number( $m[2] ), $m[1], $m[4] );
		}

		if ( preg_match( '/^([\p{L}\p{M}]+)\.?[\s-]+(\d{1,2})(?:st|nd|rd|th)?,?[\s-]+(\d{4})(.*)$/su', $text, $m ) ) {
			return self::date_parts( $m[3], self::month_number( $m[1] ), $m[2], $m[4] );
		}

		return null;
	}

	/**
	 * Check the parts of a date and put them together.
	 *
	 * @param string|int $year  Year, with two or four digits.
	 * @param string|int $month Month.
	 * @param string|int $day   Day.
	 * @param string     $rest  Text after the date.
	 * @return array{date:string,time:string}|null
	 */
	private static function date_parts( $year, $month, $day, $rest ) {
		$year = 2 === strlen( (string) $year ) ? 2000 + (int) $year : (int) $year;

		if ( $year < 1899 || $year > 2200 || ! checkdate( (int) $month, (int) $day, $year ) ) {
			return null;
		}

		$time = trim( (string) preg_replace( '/^(?:t(?=\d)|[\s,]+(?:at\s+)?)/u', '', $rest ) );

		// Something other than a time after the date means it was not read right.
		if ( '' !== $time && ! self::parse_clock( $time ) ) {
			return null;
		}

		return array(
			'date' => sprintf( '%04d-%02d-%02d', $year, $month, $day ),
			'time' => $time,
		);
	}

	/**
	 * Read a time. A cell that holds a date as well only gives its time.
	 *
	 * @param string $text  Cell value.
	 * @param string $order dmy or mdy.
	 * @return array{hour:int,minute:int,second:int,zone:string}|null
	 */
	private static function parse_time( $text, $order ) {
		$time = self::parse_clock( self::normalize( $text ) );
		if ( $time ) {
			return $time;
		}

		$date = self::parse_date( $text, $order );

		return $date && '' !== $date['time'] ? self::parse_clock( $date['time'] ) : null;
	}

	/**
	 * Read a clock time such as 18:00, 18.30, 18h30, 6pm or 6:00 p.m.
	 *
	 * @param string $text Normalized text.
	 * @return array{hour:int,minute:int,second:int,zone:string}|null
	 */
	private static function parse_clock( $text ) {
		$half = '';
		foreach ( self::meridiems() as $word => $value ) {
			$length = strlen( $word );
			if ( strlen( $text ) > $length && substr( $text, -$length ) === $word ) {
				$half = $value;
				$text = rtrim( substr( $text, 0, -$length ) );
				break;
			}
		}

		$pattern = '/^(\d{1,2})(?:(?:([:.h])\s?(\d{2}))(?::(\d{2})(?:[.,]\d+)?)?|(h))?\s*(z|utc|gmt|[+-]\d{2}:?\d{2})?$/u';
		if ( ! preg_match( $pattern, $text, $m ) ) {
			return null;
		}

		$hour      = (int) $m[1];
		$separator = $m[2] ?? '';
		$minute    = (int) ( $m[3] ?? 0 );
		$second    = (int) ( $m[4] ?? 0 );
		$zone      = $m[6] ?? '';

		// A bare number, or a fraction of a day from a spreadsheet, is a guess.
		if ( ( '' === $separator && '' === ( $m[5] ?? '' ) && '' === $half ) || ( '.' === $separator && '0' === $m[1] ) ) {
			return null;
		}

		if ( '' !== $half ) {
			if ( $hour > 12 ) {
				return null;
			}
			$hour = ( $hour % 12 ) + ( 'pm' === $half ? 12 : 0 );
		}

		$midnight = 24 === $hour && 0 === $minute && 0 === $second;
		if ( ( $hour > 23 && ! $midnight ) || $minute > 59 || $second > 59 ) {
			return null;
		}

		return array(
			'hour'   => $hour,
			'minute' => $minute,
			'second' => $second,
			'zone'   => in_array( $zone, array( 'z', 'utc', 'gmt' ), true ) ? '+00:00' : $zone,
		);
	}

	/**
	 * Words for before and after noon, longest first.
	 *
	 * @return array<string,string>
	 */
	private static function meridiems() {
		global $wp_locale;

		$words = array(
			'a.m.' => 'am',
			'p.m.' => 'pm',
			'am'   => 'am',
			'pm'   => 'pm',
		);

		if ( $wp_locale instanceof \WP_Locale ) {
			foreach ( array( 'am', 'pm' ) as $half ) {
				$word = self::normalize( (string) $wp_locale->get_meridiem( $half ) );
				if ( '' !== $word ) {
					$words[ $word ] = $half;
				}
			}
		}

		return $words;
	}

	/**
	 * Number of a month written in English or in the site's language.
	 *
	 * @param string $name Month name.
	 * @return int 0 when it is not a month.
	 */
	private static function month_number( $name ) {
		global $wp_locale;

		if ( null === self::$months ) {
			self::$months = array( 'sept' => 9 );
			$english      = array( 'january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december' );

			foreach ( $english as $index => $month ) {
				$names = array( $month, substr( $month, 0, 3 ) );
				if ( $wp_locale instanceof \WP_Locale ) {
					$key     = zeroise( $index + 1, 2 );
					$local   = $wp_locale->get_month( $key );
					$names[] = $local;
					$names[] = $wp_locale->month_genitive[ $key ] ?? '';
					$names[] = $wp_locale->get_month_abbrev( $local );
				}
				foreach ( $names as $each ) {
					$each = rtrim( self::normalize( (string) $each ), '.' );
					if ( '' !== $each && ! isset( self::$months[ $each ] ) ) {
						self::$months[ $each ] = $index + 1;
					}
				}
			}
		}

		return self::$months[ rtrim( $name, '.' ) ] ?? 0;
	}

	/**
	 * Read a yes or no cell.
	 *
	 * @param string $text Cell value.
	 * @return bool|string|null Empty string when the cell is empty, null when it is neither.
	 */
	private static function parse_yes_no( $text ) {
		$text = self::normalize( $text );

		if ( '' === $text ) {
			return '';
		}

		if ( in_array( $text, array( 'yes', 'y', 'true', '1', 'x', 'on', 'all day', self::normalize( __( 'Yes', 'eventkoi-lite' ) ) ), true ) ) {
			return true;
		}

		return in_array( $text, array( 'no', 'n', 'false', '0', 'off', self::normalize( __( 'No', 'eventkoi-lite' ) ) ), true ) ? false : null;
	}

	/**
	 * Lowercase text with plain digits and spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function normalize( $text ) {
		static $digits = null;

		if ( null === $digits ) {
			$digits = array();
			foreach ( array( '٠١٢٣٤٥٦٧٨٩', '۰۱۲۳۴۵۶۷۸۹' ) as $set ) {
				foreach ( preg_split( '//u', $set, -1, PREG_SPLIT_NO_EMPTY ) as $value => $digit ) {
					$digits[ $digit ] = (string) $value;
				}
			}
		}

		$text = (string) preg_replace( '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text );
		$text = (string) preg_replace( '/[\s\x{00A0}\x{2000}-\x{200A}\x{202F}]+/u', ' ', $text );

		$text = trim( strtr( $text, $digits ) );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * A date and time in the zone it was written in.
	 *
	 * @param string $date Date as Y-m-d.
	 * @param array  $time Parsed time.
	 * @return \DateTimeImmutable
	 */
	private static function local_time( $date, $time ) {
		$zone = '' !== $time['zone'] ? new \DateTimeZone( $time['zone'] ) : wp_timezone();

		return ( new \DateTimeImmutable( $date . ' 00:00:00', $zone ) )->setTime( $time['hour'], $time['minute'], $time['second'] );
	}

	/**
	 * Format a moment the way event dates are stored.
	 *
	 * @param \DateTimeImmutable $moment Moment.
	 * @return string
	 */
	private static function to_utc( $moment ) {
		return $moment->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * Say when an event takes place, in the site's own format.
	 *
	 * @param \DateTimeImmutable      $start   Start.
	 * @param \DateTimeImmutable|null $end     End.
	 * @param bool                    $all_day Whether it lasts all day.
	 * @return string
	 */
	private static function describe( $start, $end, $all_day ) {
		$day      = 'D, ' . eventkoi_resolved_date_format();
		$time     = eventkoi_resolved_time_format();
		$same_day = ! $end || $start->format( 'Y-m-d' ) === $end->format( 'Y-m-d' );
		$text     = wp_date( $day, $start->getTimestamp() );

		if ( $all_day ) {
			$text .= $same_day ? '' : ' - ' . wp_date( $day, $end->getTimestamp() );
			/* translators: %s: date or dates. */
			return sprintf( __( '%s (all day)', 'eventkoi-lite' ), $text );
		}

		$text .= ', ' . wp_date( $time, $start->getTimestamp() );

		if ( $end ) {
			$text .= ' - ' . ( $same_day ? '' : wp_date( $day, $end->getTimestamp() ) . ', ' ) . wp_date( $time, $end->getTimestamp() );
		}

		return $text;
	}

	/**
	 * Which of these rows were imported before. Events in the trash do not count.
	 *
	 * @param string[] $uids Row ids.
	 * @return array<string,int> Event ids by row id.
	 */
	private static function existing_uids( $uids ) {
		$uids = array_values( array_unique( array_filter( $uids ) ) );
		if ( empty( $uids ) ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'              => 'eventkoi_event',
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup per batch of rows.
					array(
						'key'     => self::UID_META,
						'value'   => $uids,
						'compare' => 'IN',
					),
				),
			)
		);

		$found = array();
		foreach ( $ids as $id ) {
			$found[ (string) get_post_meta( $id, self::UID_META, true ) ] = (int) $id;
		}

		return $found;
	}

	/**
	 * Create an event from a row.
	 *
	 * @param array $event Event data from read_row().
	 * @return int|WP_Error Event id.
	 */
	private static function create_event( $event ) {
		$locations = array();
		if ( '' !== $event['location'] || '' !== $event['address'] ) {
			$locations[] = array(
				'id'          => wp_generate_uuid4(),
				'type'        => 'physical',
				'name'        => $event['location'],
				'address1'    => $event['address'],
				'address2'    => '',
				'address3'    => '',
				'city'        => '',
				'state'       => '',
				'country'     => '',
				'zip'         => '',
				'embed_gmap'  => false,
				'gmap_link'   => '',
				'virtual_url' => '',
				'latitude'    => '',
				'longitude'   => '',
			);
		}

		$event_day = array(
			'start_date' => $event['start'],
			'end_date'   => $event['end'],
			'all_day'    => $event['all_day'],
		);

		// The site's midnight can also be read as another zone's, a day off.
		if ( $event['all_day'] ) {
			$event_day['all_day_timezone'] = wp_timezone_string();
		}

		$meta = array(
			'description'      => $event['description'],
			'date_type'        => 'standard',
			'standard_type'    => $event['multi_day'] ? 'continuous' : 'selected',
			'event_days'       => array( $event_day ),
			'start_date'       => $event['start'],
			'start_timestamp'  => strtotime( $event['start'] ),
			'recurrence_rules' => array(),
			'locations'        => $locations,
			'type'             => 'inperson',
			'virtual_url'      => '',
			'embed_gmap'       => false,
			'attendance_mode'  => 'none',
			'timezone_display' => false,
			self::UID_META     => $event['uid'],
		);

		if ( '' !== $event['end'] ) {
			$meta['end_date']      = $event['end'];
			$meta['end_timestamp'] = strtotime( $event['end'] );
		}

		if ( $event['all_day'] ) {
			$meta['timezone'] = wp_timezone_string();
		}

		if ( ! empty( $locations ) ) {
			$meta['location'] = $locations[0];
			$meta['address1'] = $event['address'];
		}

		$event_id = wp_insert_post(
			array(
				'post_type'   => 'eventkoi_event',
				'post_status' => 'publish',
				'post_title'  => wp_slash( $event['title'] ),
				'post_name'   => sanitize_title( $event['title'] ),
				'post_author' => get_current_user_id(),
				'meta_input'  => wp_slash( $meta ),
			),
			true
		);

		if ( is_wp_error( $event_id ) ) {
			return $event_id;
		}

		$default_cal = \eventkoi_resolve_calendar_id( (int) get_option( 'eventkoi_default_event_cal', 0 ) );
		if ( $default_cal ) {
			wp_set_post_terms( $event_id, array( $default_cal ), 'event_cal' );
		}

		return (int) $event_id;
	}
}
