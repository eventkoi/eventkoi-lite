<?php
/**
 * ICS / iCal File Importer.
 *
 * Parses .ics files and imports events into EventKoi.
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
 * Class ICS_Importer
 *
 * Handles parsing ICS files and importing events.
 */
class ICS_Importer {

	/**
	 * Event meta: the calendar image URL behind the event's current picture.
	 *
	 * @var string
	 */
	const IMAGE_URL_META = '_ics_import_image_url';

	/**
	 * Source URL of a picture that could not be imported, so a feed does not
	 * download it again on every sync.
	 *
	 * @var string
	 */
	const IMAGE_FAILED_META = '_ics_import_image_failed';

	/**
	 * Event meta: an image URL waiting for the background job.
	 *
	 * @var string
	 */
	const PENDING_IMAGE_META = '_ics_import_pending_image';

	/**
	 * Attachment meta: the URL a media library item was downloaded from.
	 *
	 * @var string
	 */
	const IMAGE_SOURCE_META = '_eventkoi_ics_source_url';

	/**
	 * Background job for images a large import left for later.
	 *
	 * @var string
	 */
	const PENDING_IMAGES_HOOK = 'eventkoi_ics_process_pending_images';

	/**
	 * Seconds of image downloading allowed per request.
	 *
	 * @var int
	 */
	const IMAGE_TIME_BUDGET = 20;

	/**
	 * Largest image accepted, in bytes.
	 *
	 * @var int
	 */
	const IMAGE_MAX_BYTES = 10485760;

	/**
	 * When this request started downloading images.
	 *
	 * @var int
	 */
	private static $image_clock = 0;

	/**
	 * Windows time zone names, as Outlook writes them, and the zone each stands for.
	 *
	 * @var array<string, string>
	 */
	const WINDOWS_TIMEZONES = array(
		'AUS Central Standard Time'       => 'Australia/Darwin',
		'AUS Eastern Standard Time'       => 'Australia/Sydney',
		'Afghanistan Standard Time'       => 'Asia/Kabul',
		'Alaskan Standard Time'           => 'America/Anchorage',
		'Aleutian Standard Time'          => 'America/Adak',
		'Altai Standard Time'             => 'Asia/Barnaul',
		'Arab Standard Time'              => 'Asia/Riyadh',
		'Arabian Standard Time'           => 'Asia/Dubai',
		'Arabic Standard Time'            => 'Asia/Baghdad',
		'Argentina Standard Time'         => 'America/Argentina/Buenos_Aires',
		'Astrakhan Standard Time'         => 'Europe/Astrakhan',
		'Atlantic Standard Time'          => 'America/Halifax',
		'Aus Central W. Standard Time'    => 'Australia/Eucla',
		'Azerbaijan Standard Time'        => 'Asia/Baku',
		'Azores Standard Time'            => 'Atlantic/Azores',
		'Bahia Standard Time'             => 'America/Bahia',
		'Bangladesh Standard Time'        => 'Asia/Dhaka',
		'Belarus Standard Time'           => 'Europe/Minsk',
		'Bougainville Standard Time'      => 'Pacific/Bougainville',
		'Canada Central Standard Time'    => 'America/Regina',
		'Cape Verde Standard Time'        => 'Atlantic/Cape_Verde',
		'Caucasus Standard Time'          => 'Asia/Yerevan',
		'Cen. Australia Standard Time'    => 'Australia/Adelaide',
		'Central America Standard Time'   => 'America/Guatemala',
		'Central Asia Standard Time'      => 'Asia/Bishkek',
		'Central Brazilian Standard Time' => 'America/Cuiaba',
		'Central Europe Standard Time'    => 'Europe/Budapest',
		'Central European Standard Time'  => 'Europe/Warsaw',
		'Central Pacific Standard Time'   => 'Pacific/Guadalcanal',
		'Central Standard Time'           => 'America/Chicago',
		'Central Standard Time (Mexico)'  => 'America/Mexico_City',
		'Chatham Islands Standard Time'   => 'Pacific/Chatham',
		'China Standard Time'             => 'Asia/Shanghai',
		'Cuba Standard Time'              => 'America/Havana',
		'E. Africa Standard Time'         => 'Africa/Nairobi',
		'E. Australia Standard Time'      => 'Australia/Brisbane',
		'E. Europe Standard Time'         => 'Europe/Chisinau',
		'E. South America Standard Time'  => 'America/Sao_Paulo',
		'Easter Island Standard Time'     => 'Pacific/Easter',
		'Eastern Standard Time'           => 'America/New_York',
		'Eastern Standard Time (Mexico)'  => 'America/Cancun',
		'Egypt Standard Time'             => 'Africa/Cairo',
		'Ekaterinburg Standard Time'      => 'Asia/Yekaterinburg',
		'FLE Standard Time'               => 'Europe/Kyiv',
		'Fiji Standard Time'              => 'Pacific/Fiji',
		'GMT Standard Time'               => 'Europe/London',
		'GTB Standard Time'               => 'Europe/Bucharest',
		'Georgian Standard Time'          => 'Asia/Tbilisi',
		'Greenland Standard Time'         => 'America/Nuuk',
		'Greenwich Standard Time'         => 'Atlantic/Reykjavik',
		'Haiti Standard Time'             => 'America/Port-au-Prince',
		'Hawaiian Standard Time'          => 'Pacific/Honolulu',
		'India Standard Time'             => 'Asia/Kolkata',
		'Iran Standard Time'              => 'Asia/Tehran',
		'Israel Standard Time'            => 'Asia/Jerusalem',
		'Jordan Standard Time'            => 'Asia/Amman',
		'Kaliningrad Standard Time'       => 'Europe/Kaliningrad',
		'Korea Standard Time'             => 'Asia/Seoul',
		'Libya Standard Time'             => 'Africa/Tripoli',
		'Line Islands Standard Time'      => 'Pacific/Kiritimati',
		'Lord Howe Standard Time'         => 'Australia/Lord_Howe',
		'Magadan Standard Time'           => 'Asia/Magadan',
		'Magallanes Standard Time'        => 'America/Punta_Arenas',
		'Marquesas Standard Time'         => 'Pacific/Marquesas',
		'Mauritius Standard Time'         => 'Indian/Mauritius',
		'Middle East Standard Time'       => 'Asia/Beirut',
		'Montevideo Standard Time'        => 'America/Montevideo',
		'Morocco Standard Time'           => 'Africa/Casablanca',
		'Mountain Standard Time'          => 'America/Denver',
		'Mountain Standard Time (Mexico)' => 'America/Mazatlan',
		'Myanmar Standard Time'           => 'Asia/Yangon',
		'N. Central Asia Standard Time'   => 'Asia/Novosibirsk',
		'Namibia Standard Time'           => 'Africa/Windhoek',
		'Nepal Standard Time'             => 'Asia/Kathmandu',
		'New Zealand Standard Time'       => 'Pacific/Auckland',
		'Newfoundland Standard Time'      => 'America/St_Johns',
		'Norfolk Standard Time'           => 'Pacific/Norfolk',
		'North Asia East Standard Time'   => 'Asia/Irkutsk',
		'North Asia Standard Time'        => 'Asia/Krasnoyarsk',
		'North Korea Standard Time'       => 'Asia/Pyongyang',
		'Omsk Standard Time'              => 'Asia/Omsk',
		'Pacific SA Standard Time'        => 'America/Santiago',
		'Pacific Standard Time'           => 'America/Los_Angeles',
		'Pacific Standard Time (Mexico)'  => 'America/Tijuana',
		'Pakistan Standard Time'          => 'Asia/Karachi',
		'Paraguay Standard Time'          => 'America/Asuncion',
		'Qyzylorda Standard Time'         => 'Asia/Qyzylorda',
		'Romance Standard Time'           => 'Europe/Paris',
		'Russia Time Zone 10'             => 'Asia/Srednekolymsk',
		'Russia Time Zone 11'             => 'Asia/Kamchatka',
		'Russia Time Zone 3'              => 'Europe/Samara',
		'Russian Standard Time'           => 'Europe/Moscow',
		'SA Eastern Standard Time'        => 'America/Cayenne',
		'SA Pacific Standard Time'        => 'America/Bogota',
		'SA Western Standard Time'        => 'America/La_Paz',
		'SE Asia Standard Time'           => 'Asia/Bangkok',
		'Saint Pierre Standard Time'      => 'America/Miquelon',
		'Sakhalin Standard Time'          => 'Asia/Sakhalin',
		'Samoa Standard Time'             => 'Pacific/Apia',
		'Sao Tome Standard Time'          => 'Africa/Sao_Tome',
		'Saratov Standard Time'           => 'Europe/Saratov',
		'Singapore Standard Time'         => 'Asia/Singapore',
		'South Africa Standard Time'      => 'Africa/Johannesburg',
		'South Sudan Standard Time'       => 'Africa/Juba',
		'Sri Lanka Standard Time'         => 'Asia/Colombo',
		'Sudan Standard Time'             => 'Africa/Khartoum',
		'Syria Standard Time'             => 'Asia/Damascus',
		'Taipei Standard Time'            => 'Asia/Taipei',
		'Tasmania Standard Time'          => 'Australia/Hobart',
		'Tocantins Standard Time'         => 'America/Araguaina',
		'Tokyo Standard Time'             => 'Asia/Tokyo',
		'Tomsk Standard Time'             => 'Asia/Tomsk',
		'Tonga Standard Time'             => 'Pacific/Tongatapu',
		'Transbaikal Standard Time'       => 'Asia/Chita',
		'Turkey Standard Time'            => 'Europe/Istanbul',
		'Turks And Caicos Standard Time'  => 'America/Grand_Turk',
		'US Eastern Standard Time'        => 'America/Indiana/Indianapolis',
		'US Mountain Standard Time'       => 'America/Phoenix',
		'UTC'                             => 'UTC',
		'UTC+12'                          => 'Etc/GMT-12',
		'UTC+13'                          => 'Etc/GMT-13',
		'UTC-02'                          => 'Etc/GMT+2',
		'UTC-08'                          => 'Etc/GMT+8',
		'UTC-09'                          => 'Etc/GMT+9',
		'UTC-11'                          => 'Etc/GMT+11',
		'Ulaanbaatar Standard Time'       => 'Asia/Ulaanbaatar',
		'Venezuela Standard Time'         => 'America/Caracas',
		'Vladivostok Standard Time'       => 'Asia/Vladivostok',
		'Volgograd Standard Time'         => 'Europe/Volgograd',
		'W. Australia Standard Time'      => 'Australia/Perth',
		'W. Central Africa Standard Time' => 'Africa/Lagos',
		'W. Europe Standard Time'         => 'Europe/Berlin',
		'W. Mongolia Standard Time'       => 'Asia/Hovd',
		'West Asia Standard Time'         => 'Asia/Tashkent',
		'West Bank Standard Time'         => 'Asia/Hebron',
		'West Pacific Standard Time'      => 'Pacific/Port_Moresby',
		'Yakutsk Standard Time'           => 'Asia/Yakutsk',
		'Yukon Standard Time'             => 'America/Whitehorse',
	);

	/**
	 * Constructor — registers REST routes.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( self::PENDING_IMAGES_HOOK, array( __CLASS__, 'process_pending_images' ) );
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			EVENTKOI_API,
			'/ics-import/parse',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'parse' ),
				'permission_callback' => array( REST::class, 'private_api' ),
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/ics-import/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'run_import' ),
				'permission_callback' => array( REST::class, 'private_api' ),
			)
		);
	}

	/**
	 * Parse uploaded ICS content and return event preview.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function parse( WP_REST_Request $request ) {
		$data        = $request->get_json_params();
		$ics_content = $data['content'] ?? '';

		if ( empty( $ics_content ) ) {
			return new WP_Error( 'no_content', __( 'No ICS content provided.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$events = self::drop_edited_dates( self::parse_ics( $ics_content ) );

		if ( empty( $events ) ) {
			return rest_ensure_response(
				array(
					'total_in_file' => 0,
					'events_count'  => 0,
					'skipped'       => 0,
					'events'        => array(),
					'cache_key'     => '',
				)
			);
		}

		// Filter out already-imported events (dedup by UID).
		$already_imported = self::get_imported_uids();
		$new_events       = array();

		foreach ( $events as $event ) {
			$uid = $event['uid'] ?? '';
			if ( ! empty( $uid ) && in_array( $uid, $already_imported, true ) ) {
				continue;
			}
			$new_events[] = $event;
		}

		// Store parsed events in a transient for the import step.
		$cache_key = 'ek_ics_' . wp_generate_password( 12, false, false );
		set_transient( $cache_key, $new_events, HOUR_IN_SECONDS );

		// Build preview list.
		$preview = array();
		foreach ( $new_events as $ev ) {
			$preview[] = array(
				'uid'        => $ev['uid'] ?? '',
				'title'      => $ev['summary'] ?? __( 'Untitled Event', 'eventkoi-lite' ),
				'start_date' => $ev['dtstart'] ?? '',
				'end_date'   => $ev['dtend'] ?? '',
				'all_day'    => $ev['all_day'] ?? false,
				'location'   => $ev['location'] ?? '',
				'recurring'  => ! empty( $ev['rrule'] ),
			);
		}

		return rest_ensure_response(
			array(
				'total_in_file' => count( $events ),
				'events_count'  => count( $new_events ),
				'skipped'       => count( $events ) - count( $new_events ),
				'events'        => $preview,
				'cache_key'     => $cache_key,
			)
		);
	}

	/**
	 * Run the import from previously parsed data.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function run_import( WP_REST_Request $request ) {
		$data      = $request->get_json_params();
		$cache_key = $data['cache_key'] ?? '';

		if ( empty( $cache_key ) ) {
			return new WP_Error( 'no_cache', __( 'No parsed data found.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$events = get_transient( $cache_key );
		delete_transient( $cache_key );

		if ( empty( $events ) || ! is_array( $events ) ) {
			return new WP_Error( 'expired', __( 'Parsed data has expired. Please upload the file again.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$results             = array();
		$imported            = 0;
		$skipped             = 0;
		$errors              = 0;
		$recurring_flattened = 0;

		foreach ( $events as $event ) {
			$result = self::import_single_event( $event );

			if ( is_wp_error( $result ) ) {
				++$errors;
				$results[] = array(
					'title'   => $event['summary'] ?? '',
					'success' => false,
					'error'   => $result->get_error_message(),
				);
			} elseif ( false === $result ) {
				++$skipped;
			} else {
				++$imported;
				if ( ! empty( $result['flattened'] ) ) {
					++$recurring_flattened;
				}
				$results[] = array(
					'title'    => $result['title'],
					'success'  => true,
					'event_id' => $result['event_id'],
				);
			}
		}

		return rest_ensure_response(
			array(
				'imported'            => $imported,
				'skipped'             => $skipped,
				'errors'              => $errors,
				'recurring_flattened' => $recurring_flattened,
				'results'             => $results,
			)
		);
	}

	/**
	 * Import a single parsed ICS event into EventKoi.
	 *
	 * @param array $event Parsed event data.
	 * @return array|WP_Error|false Array with event_id/title on success, WP_Error on failure, false if skipped.
	 */
	private static function import_single_event( $event ) {
		$uid = $event['uid'] ?? '';

		// Dedup by UID.
		if ( ! empty( $uid ) ) {
			$existing = get_posts(
				array(
					'post_type'      => 'eventkoi_event',
					'post_status'    => 'any',
					'meta_key'       => '_ics_import_source_uid', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $uid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);

			if ( ! empty( $existing ) ) {
				return false;
			}
		}

		$title       = $event['summary'] ?? __( 'Untitled Event', 'eventkoi-lite' );
		$description = $event['description'] ?? '';
		$location    = $event['location'] ?? '';
		$start       = $event['dtstart'] ?? '';
		$end         = $event['dtend'] ?? '';
		$all_day     = $event['all_day'] ?? false;
		$rrule       = $event['rrule'] ?? '';
		$url         = $event['url'] ?? '';
		$timezone    = $event['timezone'] ?? '';

		if ( empty( $start ) ) {
			return new WP_Error( 'no_start', __( 'Event has no start date.', 'eventkoi-lite' ) );
		}

		// Convert to ISO 8601.
		$start_iso = self::to_iso_date( $start, $timezone );
		$end_iso   = ! empty( $end ) ? self::to_iso_date( $end, $timezone ) : '';

		// A file gives the day after the last one as the end of an all-day event.
		if ( $all_day && '' !== $end_iso && strtotime( $end_iso ) - strtotime( $start_iso ) > DAY_IN_SECONDS + HOUR_IN_SECONDS ) {
			$end_iso = gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $end_iso ) - 1 );
		}

		// Build event_days for standard events.
		$event_days = array(
			array(
				'start_date' => $start_iso,
				'end_date'   => $end_iso,
				'all_day'    => $all_day,
			),
		);

		// The site's midnight can also be read as another zone's, a day off.
		if ( $all_day ) {
			$timezone                          = wp_timezone_string();
			$event_days[0]['all_day_timezone'] = $timezone;
		}

		// Location.
		$locations   = array();
		$virtual_url = '';

		if ( ! empty( $location ) ) {
			$locations[] = array(
				'id'          => wp_generate_uuid4(),
				'type'        => 'physical',
				'name'        => $location,
				'address1'    => $location,
				'address2'    => '',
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

		if ( ! empty( $url ) && empty( $locations ) ) {
			$virtual_url = $url;
			$locations[] = array(
				'id'          => wp_generate_uuid4(),
				'type'        => 'online',
				'name'        => __( 'Online', 'eventkoi-lite' ),
				'address1'    => '',
				'address2'    => '',
				'city'        => '',
				'state'       => '',
				'country'     => '',
				'zip'         => '',
				'embed_gmap'  => false,
				'gmap_link'   => '',
				'virtual_url' => $url,
				'latitude'    => '',
				'longitude'   => '',
			);
		}

		// Infer event type from locations.
		$event_type = 'inperson';
		if ( ! empty( $locations ) ) {
			$has_physical = false;
			$has_online   = false;
			foreach ( $locations as $loc ) {
				if ( 'online' === ( $loc['type'] ?? '' ) ) {
					$has_online = true;
				} else {
					$has_physical = true;
				}
			}
			if ( $has_online && $has_physical ) {
				$event_type = 'hybrid';
			} elseif ( $has_online ) {
				$event_type = 'virtual';
			}
		}

		// Recurrence. EventKoi Lite has no recurring events, so a recurring ICS
		// event is imported as a standard event using only its first occurrence.
		// The importer reports these so the UI can nudge an upgrade to Pro (which
		// does import the full series).
		$date_type        = 'standard';
		$recurrence_rules = array();
		$was_recurring    = ! empty( $rrule );

		// Create the EventKoi event post.
		$new_post_id = wp_insert_post(
			array(
				'post_type'   => 'eventkoi_event',
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_name'   => sanitize_title_with_dashes( $title, '', 'save' ),
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $new_post_id ) ) {
			return $new_post_id;
		}

		// Set meta.
		update_post_meta( $new_post_id, 'description', wp_kses_post( $description ) );
		update_post_meta( $new_post_id, 'date_type', $date_type );
		update_post_meta( $new_post_id, 'start_date', $start_iso );
		update_post_meta( $new_post_id, 'start_timestamp', strtotime( $start_iso ) );
		update_post_meta( $new_post_id, 'event_days', $event_days );
		update_post_meta( $new_post_id, 'locations', $locations );
		update_post_meta( $new_post_id, 'type', $event_type );
		update_post_meta( $new_post_id, 'standard_type', 'selected' );
		update_post_meta( $new_post_id, 'embed_gmap', false );
		update_post_meta( $new_post_id, 'virtual_url', sanitize_url( $virtual_url ) );
		update_post_meta( $new_post_id, 'recurrence_rules', $recurrence_rules );
		update_post_meta( $new_post_id, 'attendance_mode', 'none' );
		update_post_meta( $new_post_id, 'timezone_display', false );

		if ( ! empty( $end_iso ) ) {
			update_post_meta( $new_post_id, 'end_date', $end_iso );
			update_post_meta( $new_post_id, 'end_timestamp', strtotime( $end_iso ) );
		}

		if ( ! empty( $timezone ) ) {
			update_post_meta( $new_post_id, 'timezone', $timezone );
		}

		// Legacy location fields.
		if ( ! empty( $locations[0] ) ) {
			$primary = $locations[0];
			update_post_meta( $new_post_id, 'location', $primary );
			update_post_meta( $new_post_id, 'address1', $primary['address1'] ?? '' );
		}

		// Store UID for dedup.
		if ( ! empty( $uid ) ) {
			update_post_meta( $new_post_id, '_ics_import_source_uid', $uid );
		}

		// Assign default calendar.
		$default_cal = \eventkoi_resolve_calendar_id( (int) get_option( 'eventkoi_default_event_cal', 0 ) );
		if ( $default_cal ) {
			wp_set_post_terms( $new_post_id, array( $default_cal ), 'event_cal' );
		}

		self::apply_event_image( $new_post_id, (string) ( $event['image_url'] ?? '' ) );

		return array(
			'event_id'  => $new_post_id,
			'title'     => $title,
			'flattened' => $was_recurring,
		);
	}

	/**
	 * Read an image URL from an IMAGE or ATTACH property. Only http(s) URLs count;
	 * embedded base64 attachments are left out.
	 *
	 * @param string $prop_name Property name.
	 * @param string $value     Property value.
	 * @param string $params    Property parameters.
	 * @return string URL, or '' when the property holds no usable image.
	 */
	private static function image_url_from_property( $prop_name, $value, $params ) {
		$url = trim( (string) $value );

		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}

		if ( 'IMAGE' === $prop_name ) {
			return $url;
		}

		$is_image = preg_match( '/(^|;)FMTTYPE="?image\//i', (string) $params )
			|| preg_match( '/\.(jpe?g|png|gif|webp)$/i', (string) wp_parse_url( $url, PHP_URL_PATH ) );

		return $is_image ? $url : '';
	}

	/**
	 * Give an event a picture from a web address, for other importers. A big
	 * import carries on with its pictures in the background.
	 *
	 * @param int    $post_id   Event post id.
	 * @param string $image_url Image URL.
	 * @return bool False when the picture could not be used.
	 */
	public static function import_event_image( $post_id, $image_url ) {
		self::apply_event_image( $post_id, $image_url );

		return ! get_post_meta( $post_id, self::IMAGE_FAILED_META, true );
	}

	/**
	 * Set an event's image from its calendar source. Unchanged URLs are skipped so
	 * an hourly feed sync never downloads the same picture twice, and a picture
	 * someone chose by hand is kept unless the source later changes its own.
	 *
	 * @param int    $post_id   Event post id.
	 * @param string $image_url Image URL from the calendar source, or ''.
	 * @return void
	 */
	private static function apply_event_image( $post_id, $image_url ) {
		$current = (string) get_post_meta( $post_id, self::IMAGE_URL_META, true );

		delete_post_meta( $post_id, self::PENDING_IMAGE_META );

		if ( '' === $image_url ) {
			if ( '' !== $current ) {
				self::remove_imported_image( $post_id, $current );
			}
			return;
		}

		if ( $image_url === $current || ( '' === $current && get_post_meta( $post_id, 'image', true ) ) ) {
			return;
		}

		// This exact picture could not be imported a moment ago (too large,
		// not an image, or the server did not answer). Try again tomorrow,
		// not on every sync.
		$failed = (array) get_post_meta( $post_id, self::IMAGE_FAILED_META, true );
		if ( ( $failed['url'] ?? '' ) === $image_url && ( time() - absint( $failed['time'] ?? 0 ) ) < DAY_IN_SECONDS ) {
			return;
		}

		// Big calendars carry on in the background rather than timing out.
		if ( ! self::has_image_time_left() ) {
			update_post_meta( $post_id, self::PENDING_IMAGE_META, $image_url );
			if ( ! wp_next_scheduled( self::PENDING_IMAGES_HOOK ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::PENDING_IMAGES_HOOK );
			}
			return;
		}

		$attachment_id = self::attachment_for_image( $image_url, $post_id );
		if ( ! $attachment_id ) {
			update_post_meta(
				$post_id,
				self::IMAGE_FAILED_META,
				array(
					'url'  => $image_url,
					'time' => time(),
				)
			);
			return;
		}

		delete_post_meta( $post_id, self::IMAGE_FAILED_META );
		set_post_thumbnail( $post_id, $attachment_id );
		update_post_meta( $post_id, 'image', (string) wp_get_attachment_url( $attachment_id ) );
		update_post_meta( $post_id, 'image_id', $attachment_id );
		update_post_meta( $post_id, self::IMAGE_URL_META, $image_url );
	}

	/**
	 * Take a picture off an event once its source no longer has one, unless
	 * someone has replaced it by hand since.
	 *
	 * @param int    $post_id Event post id.
	 * @param string $current The source URL the event's picture came from.
	 * @return void
	 */
	private static function remove_imported_image( $post_id, $current ) {
		$image_id = (int) get_post_meta( $post_id, 'image_id', true );

		if ( $image_id && get_post_meta( $image_id, self::IMAGE_SOURCE_META, true ) === $current ) {
			delete_post_thumbnail( $post_id );
			delete_post_meta( $post_id, 'image' );
			delete_post_meta( $post_id, 'image_id' );
		}

		delete_post_meta( $post_id, self::IMAGE_URL_META );
	}

	/**
	 * Whether this request still has time for another image download.
	 *
	 * @return bool
	 */
	private static function has_image_time_left() {
		if ( 0 === self::$image_clock ) {
			self::$image_clock = time();
		}

		return ( time() - self::$image_clock ) < self::IMAGE_TIME_BUDGET;
	}

	/**
	 * Find the media library item for an image URL, downloading it the first time
	 * so events that share a picture share one file.
	 *
	 * @param string $image_url Image URL.
	 * @param int    $post_id   Event to attach a new file to.
	 * @return int Attachment id, or 0 when the URL did not give a usable image.
	 */
	private static function attachment_for_image( $image_url, $post_id ) {
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::IMAGE_SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup per new image URL.
				'meta_value'     => $image_url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One lookup per new image URL.
			)
		);

		if ( ! empty( $found ) ) {
			return (int) $found[0];
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $image_url, 20 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}

		$extensions = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);

		$size = wp_getimagesize( $tmp );
		$mime = is_array( $size ) ? (string) ( $size['mime'] ?? '' ) : '';

		if ( ! isset( $extensions[ $mime ] ) || filesize( $tmp ) > self::IMAGE_MAX_BYTES ) {
			wp_delete_file( $tmp );
			return 0;
		}

		$name = sanitize_file_name( pathinfo( (string) wp_parse_url( $image_url, PHP_URL_PATH ), PATHINFO_FILENAME ) );
		$name = '' !== $name ? $name : 'event-image';

		$attachment_id = media_handle_sideload(
			array(
				'name'     => $name . '.' . $extensions[ $mime ],
				'tmp_name' => $tmp,
			),
			$post_id
		);

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}

		update_post_meta( $attachment_id, self::IMAGE_SOURCE_META, $image_url );

		return (int) $attachment_id;
	}

	/**
	 * Fetch images a large import left for later, then come back if some remain.
	 *
	 * @return void
	 */
	public static function process_pending_images() {
		self::$image_clock = 0;

		$pending = get_posts(
			array(
				'post_type'      => 'eventkoi_event',
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_key'       => self::PENDING_IMAGE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Background job, runs only while images are pending.
			)
		);

		foreach ( $pending as $post_id ) {
			self::apply_event_image( (int) $post_id, (string) get_post_meta( (int) $post_id, self::PENDING_IMAGE_META, true ) );
		}

		// A batch that finished in time still leaves the rest of a large
		// import waiting, so the job comes back until nothing is pending.
		$left = get_posts(
			array(
				'post_type'      => 'eventkoi_event',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::PENDING_IMAGE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Background job, runs only while images are pending.
			)
		);

		if ( ! empty( $left ) && ! wp_next_scheduled( self::PENDING_IMAGES_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::PENDING_IMAGES_HOOK );
		}
	}

	/**
	 * Parse ICS file content into an array of event data.
	 *
	 * @param string $content Raw ICS file content.
	 * @return array Parsed events.
	 */
	private static function parse_ics( $content ) {
		// Unfold lines per RFC 5545 (continuation lines start with space or tab).
		$content = str_replace( "\r\n", "\n", $content );
		$content = preg_replace( '/\n[ \t]/', '', $content );

		// Extract VEVENT blocks.
		preg_match_all( '/BEGIN:VEVENT(.*?)END:VEVENT/s', $content, $matches );

		if ( empty( $matches[1] ) ) {
			return array();
		}

		$events = array();

		foreach ( $matches[1] as $block ) {
			$event = self::parse_vevent( $block );
			if ( ! empty( $event['dtstart'] ) ) {
				$events[] = $event;
			}
		}

		return $events;
	}

	/**
	 * Leave out dates that were edited on their own in a repeating event.
	 *
	 * They carry the UID of the event they belong to, so importing one would
	 * replace the whole event, or be taken for it.
	 *
	 * @param array $events Parsed events.
	 * @return array Events without the edited dates of an event that is there too.
	 */
	private static function drop_edited_dates( $events ) {
		$main = array();
		foreach ( $events as $event ) {
			if ( empty( $event['recurrence_id'] ) && '' !== $event['uid'] ) {
				$main[ $event['uid'] ] = true;
			}
		}

		return array_values(
			array_filter(
				$events,
				static function ( $event ) use ( $main ) {
					return empty( $event['recurrence_id'] ) || ! isset( $main[ $event['uid'] ] );
				}
			)
		);
	}

	/**
	 * Parse a single VEVENT block into structured data.
	 *
	 * @param string $block VEVENT block content.
	 * @return array Parsed event data.
	 */
	private static function parse_vevent( $block ) {
		$lines = explode( "\n", trim( $block ) );
		$event = array(
			'uid'           => '',
			'recurrence_id' => '',
			'summary'       => '',
			'description'   => '',
			'dtstart'       => '',
			'dtend'         => '',
			'location'      => '',
			'rrule'         => '',
			'url'           => '',
			'all_day'       => false,
			'timezone'      => '',
			'image_url'     => '',
		);

		$duration     = '';
		$end_timezone = '';

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( empty( $line ) || strpos( $line, ':' ) === false ) {
				continue;
			}

			// Split property+params from value at the first colon outside quotes.
			$colon_pos = preg_match( '/^(?:[^":]|"[^"]*")*(?=:)/', $line, $m ) ? strlen( $m[0] ) : strpos( $line, ':' );
			$prop_part = substr( $line, 0, $colon_pos );
			$value     = substr( $line, $colon_pos + 1 );

			// Separate property name from parameters (e.g. DTSTART;TZID=...).
			$semi_pos  = strpos( $prop_part, ';' );
			$prop_name = false !== $semi_pos ? substr( $prop_part, 0, $semi_pos ) : $prop_part;
			$params    = false !== $semi_pos ? substr( $prop_part, $semi_pos + 1 ) : '';

			$prop_name = strtoupper( $prop_name );

			switch ( $prop_name ) {
				case 'UID':
					$event['uid'] = $value;
					break;

				case 'SUMMARY':
					$event['summary'] = self::unescape_ics_text( $value );
					break;

				case 'DESCRIPTION':
					$event['description'] = self::unescape_ics_text( $value );
					break;

				case 'LOCATION':
					$event['location'] = self::unescape_ics_text( $value );
					break;

				case 'URL':
					$event['url'] = $value;
					break;

				case 'IMAGE':
				case 'ATTACH':
					$image_url = self::image_url_from_property( $prop_name, $value, $params );
					// IMAGE is the calendar's own picture, so it outranks an attachment.
					if ( '' !== $image_url && ( '' === $event['image_url'] || 'IMAGE' === $prop_name ) ) {
						$event['image_url'] = $image_url;
					}
					break;

				case 'DTSTART':
					$event['dtstart']  = $value;
					$event['all_day']  = self::is_all_day( $value, $params );
					$event['timezone'] = self::extract_timezone( $params );
					break;

				case 'DTEND':
					$event['dtend'] = $value;
					$end_timezone   = self::extract_timezone( $params );
					break;

				case 'DURATION':
					$duration = $value;
					break;

				case 'RECURRENCE-ID':
					$event['recurrence_id'] = $value;
					break;

				case 'RRULE':
					$event['rrule'] = $value;
					break;
			}
		}

		$event['dtend'] = self::end_in_start_terms( $event, $duration, $end_timezone );

		return $event;
	}

	/**
	 * The end of an event, from its DURATION or from a DTEND in another time zone.
	 *
	 * @param array  $event        Parsed event data.
	 * @param string $duration     DURATION value, or ''.
	 * @param string $end_timezone Time zone of DTEND, or ''.
	 * @return string End as an ICS date.
	 */
	private static function end_in_start_terms( $event, $duration, $end_timezone ) {
		if ( '' !== $event['dtend'] ) {
			if ( $event['all_day'] || '' === $end_timezone || $end_timezone === $event['timezone'] || 'Z' === substr( trim( $event['dtend'] ), -1 ) ) {
				return $event['dtend'];
			}

			$end = strtotime( self::to_iso_date( $event['dtend'], $end_timezone ) );
			return $end ? gmdate( 'Ymd\THis\Z', $end ) : $event['dtend'];
		}

		$start = strtotime( self::to_iso_date( $event['dtstart'], $event['timezone'] ) );
		if ( '' === $duration || ! $start ) {
			return '';
		}

		try {
			$zone = $event['all_day'] || '' === $event['timezone'] ? wp_timezone() : new \DateTimeZone( eventkoi_php_timezone( $event['timezone'] ) );
			$end  = ( new \DateTimeImmutable( '@' . $start ) )->setTimezone( $zone )->add( new \DateInterval( strtoupper( ltrim( trim( $duration ), '+' ) ) ) );
		} catch ( \Exception $e ) {
			return '';
		}

		return $event['all_day'] ? $end->format( 'Ymd' ) : gmdate( 'Ymd\THis\Z', $end->getTimestamp() );
	}

	/**
	 * Determine if a DTSTART value represents an all-day event.
	 *
	 * @param string $value  Date value.
	 * @param string $params Property parameters.
	 * @return bool
	 */
	private static function is_all_day( $value, $params ) {
		if ( stripos( $params, 'VALUE=DATE' ) !== false ) {
			return true;
		}
		$value = trim( $value );
		return strlen( $value ) === 8 && ctype_digit( $value );
	}

	/**
	 * Extract timezone identifier from property parameters.
	 *
	 * @param string $params Property parameters string.
	 * @return string Timezone identifier or empty.
	 */
	private static function extract_timezone( $params ) {
		if ( preg_match( '/TZID=("[^"]*"|[^;:]+)/i', $params, $m ) ) {
			return self::known_timezone( trim( $m[1], " \t\n\r\0\x0B\"'" ) );
		}
		return '';
	}

	/**
	 * The time zone a calendar file names, as one PHP and WordPress know.
	 *
	 * Outlook writes Windows names, some apps put a path before the name, and
	 * others write an offset. An unknown name gives an empty string, which
	 * stands for the site's time zone.
	 *
	 * @param string $name Name from the file.
	 * @return string
	 */
	private static function known_timezone( $name ) {
		$candidates = array( $name, self::WINDOWS_TIMEZONES[ $name ] ?? '' );
		$segments   = explode( '/', $name );
		for ( $i = 1, $count = count( $segments ); $i < $count - 1; $i++ ) {
			$candidates[] = implode( '/', array_slice( $segments, $i ) );
		}

		foreach ( array_filter( $candidates ) as $candidate ) {
			try {
				new \DateTimeZone( eventkoi_php_timezone( $candidate ) );
				return $candidate;
			} catch ( \Exception $e ) {
				unset( $e );
			}
		}

		return '';
	}

	/**
	 * Convert an ICS date string to ISO 8601 format.
	 *
	 * Handles: VALUE=DATE (20250315), UTC (20250315T173000Z), with TZID (20250315T173000).
	 *
	 * @param string $ics_date ICS date string.
	 * @param string $timezone Timezone identifier.
	 * @return string ISO 8601 date string.
	 */
	private static function to_iso_date( $ics_date, $timezone = '' ) {
		$ics_date = trim( $ics_date );

		if ( empty( $ics_date ) ) {
			return '';
		}

		try {
			// All-day: 20250315.
			if ( strlen( $ics_date ) === 8 && ctype_digit( $ics_date ) ) {
				$dt = \DateTime::createFromFormat( 'Ymd', $ics_date, wp_timezone() );
				if ( $dt ) {
					$dt->setTime( 0, 0, 0 );
					$dt->setTimezone( new \DateTimeZone( 'UTC' ) );
					return $dt->format( 'Y-m-d\TH:i:s\Z' );
				}
			}

			// UTC: 20250315T173000Z.
			if ( substr( $ics_date, -1 ) === 'Z' ) {
				$clean = str_replace( array( 'T', 'Z' ), array( '', '' ), $ics_date );
				$dt    = \DateTime::createFromFormat( 'YmdHis', $clean, new \DateTimeZone( 'UTC' ) );
				if ( $dt ) {
					$dt->setTimezone( new \DateTimeZone( 'UTC' ) );
					return $dt->format( 'Y-m-d\TH:i:s\Z' );
				}
			}

			// With timezone: 20250315T173000.
			$clean = str_replace( 'T', '', $ics_date );
			$tz    = ! empty( $timezone ) ? new \DateTimeZone( eventkoi_php_timezone( $timezone ) ) : wp_timezone();
			$dt    = \DateTime::createFromFormat( 'YmdHis', $clean, $tz );
			if ( $dt ) {
				$dt->setTimezone( new \DateTimeZone( 'UTC' ) );
				return $dt->format( 'Y-m-d\TH:i:s\Z' );
			}
		} catch ( \Exception $e ) {
			unset( $e );
		}

		return $ics_date;
	}

	/**
	 * Unescape ICS text values per RFC 5545.
	 *
	 * @param string $text Escaped ICS text.
	 * @return string Unescaped text.
	 */
	private static function unescape_ics_text( $text ) {
		$text = str_replace( '\\n', "\n", $text );
		$text = str_replace( '\\N', "\n", $text );
		$text = str_replace( '\\,', ',', $text );
		$text = str_replace( '\\;', ';', $text );
		$text = str_replace( '\\\\', '\\', $text );
		return $text;
	}

	/**
	 * Get UIDs that have already been imported.
	 *
	 * @return array Array of UID strings.
	 */
	private static function get_imported_uids() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$uids = $wpdb->get_col(
			"SELECT meta_value FROM {$wpdb->postmeta}
			 WHERE meta_key = '_ics_import_source_uid'"
		);

		return $uids;
	}
}
