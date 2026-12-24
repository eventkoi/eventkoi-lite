<?php
/**
 * REST API - Calendar Endpoints.
 *
 * @package    EventKoi
 * @subpackage EventKoi\API
 */

namespace EventKoi\API;

use EventKoi\API\REST;
use EventKoi\Core\Calendar as SingleCal;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Calendar
 *
 * Handles REST API routes for individual calendars.
 */
class Calendar {
	/**
	 * Most events a visitor gets from one list request, and by ID.
	 */
	const VISITOR_MAX_PER_PAGE = 100;
	const VISITOR_MAX_INCLUDE  = 250;

	/**
	 * Register calendar-related REST API routes.
	 */
	public static function init() {
		register_rest_route(
			EVENTKOI_API,
			'/calendar',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_calendar' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/calendar_events',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_calendar_events' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/query_events',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_query_events' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/update_calendar',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'update_calendar' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_calendars_edit' ) || current_user_can( 'eventkoi_calendars_add' );
				},
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/duplicate_calendar',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'duplicate_calendar' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_calendars_add' );
				},
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/delete_calendar',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'delete_calendar' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_calendars_edit' );
				},
			)
		);
	}

	/**
	 * Retrieve calendar data.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error The REST response.
	 */
	public static function get_calendar( WP_REST_Request $request ) {
		$calendar_id = absint( $request->get_param( 'id' ) );

		if ( empty( $calendar_id ) ) {
			return new WP_Error( 'eventkoi_invalid_id', __( 'Invalid calendar ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$calendar = new SingleCal( $calendar_id );
		$response = $calendar::get_meta();

		if ( is_array( $response ) && function_exists( 'eventkoi_get_calendar_feed_url' ) ) {
			$response['feed_url']        = eventkoi_get_calendar_feed_url( $calendar_id );
			$response['feed_webcal_url'] = eventkoi_get_calendar_feed_url( $calendar_id, 'webcal' );
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Retrieve calendar and its events.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response The REST response.
	 */
	public static function get_calendar_events( WP_REST_Request $request ) {
		$ids      = array();
		$id       = sanitize_text_field( $request->get_param( 'id' ) );
		$initial  = $request->get_param( 'initial' );
		$expand_instances_marker = ( false !== strpos( $id, '|ek_expand_instances=1' ) );
		$id = str_replace( '|ek_expand_instances=1', '', $id );
		$page     = max( 1, absint( $request->get_param( 'page' ) ) );
		$per_page = $request->get_param( 'per_page' );
		$per_page = isset( $per_page ) ? absint( $per_page ) : -1;

		if ( empty( $id ) ) {
			return new WP_Error(
				'eventkoi_missing_id',
				__( 'Calendar ID is required.', 'eventkoi-lite' ),
				array( 'status' => 400 )
			);
		}

		if ( strpos( $id, ',' ) !== false ) {
			$ids = array_map( 'absint', explode( ',', $id ) );
			$id  = $ids[0];
		} else {
			$ids = array( absint( $id ) );
		}

		$calendar = new SingleCal( $id );

		$display = sanitize_text_field( $request->get_param( 'display' ) );
		$order   = 'desc';
		$orderby = 'date_modified';
		$max_results           = 0;
		$date_start            = '';
		$date_end              = '';
		$calendar_window_start = '';
		$calendar_window_end   = '';
		$calendar_timezone     = wp_timezone();

		if ( 'list' === $display ) {
			$order   = strtolower( sanitize_key( (string) $request->get_param( 'order' ) ) );
			$orderby = sanitize_key( (string) $request->get_param( 'orderby' ) );
			$page    = max( 1, absint( $request->get_param( 'page' ) ) );
			$per_page = absint( $request->get_param( 'per_page' ) );
			$max_results = absint( $request->get_param( 'max_results' ) );
			$date_start = sanitize_text_field( (string) $request->get_param( 'date_start' ) );
			$date_end   = sanitize_text_field( (string) $request->get_param( 'date_end' ) );

			if ( ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
				$order = 'desc';
			}

			$allowed_orderby = array( 'modified', 'date_modified', 'date', 'publish_date', 'title', 'start_date', 'event_start', 'upcoming', 'past', 'past_events' );
			if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
				$orderby = 'date_modified';
			}

			if ( 'date_modified' === $orderby || 'modified' === $orderby ) {
				$orderby = 'modified';
			}

			if ( 'publish_date' === $orderby || 'date' === $orderby ) {
				$orderby = 'date';
			}

			if ( 'event_start' === $orderby || 'start_date' === $orderby ) {
				$orderby = 'event_start';
			}
			if ( 'past_events' === $orderby ) {
				$orderby = 'past';
			}

			if ( 'upcoming' === $orderby && ! $request->has_param( 'order' ) ) {
				$order = 'asc';
			}

			$per_page    = $per_page > 0 ? min( $per_page, 100 ) : 10;
			$max_results = $max_results > 0 ? min( $max_results, 1000 ) : 0;
		} elseif ( 'calendar' === $display ) {
			$calendar_timezone = self::get_request_timezone( $request );
			$start             = sanitize_text_field( (string) $request->get_param( 'start' ) );
			$end               = sanitize_text_field( (string) $request->get_param( 'end' ) );

			if ( ! empty( $start ) && ! empty( $end ) ) {
				try {
					$start_dt         = new \DateTimeImmutable( $start, new \DateTimeZone( 'UTC' ) );
					$end_dt           = new \DateTimeImmutable( $end, new \DateTimeZone( 'UTC' ) );
					$display_start_dt = $start_dt->setTimezone( $calendar_timezone );
					$display_end_dt   = $end_dt->setTimezone( $calendar_timezone )->modify( '-1 second' );

					if ( $display_end_dt < $display_start_dt ) {
						$display_end_dt = $display_start_dt;
					}

					$date_start = $display_start_dt->format( 'Y-m-d' );
					$date_end   = $display_end_dt->format( 'Y-m-d' );

					$site_timezone         = wp_timezone();
					$calendar_window_start = ( new \DateTimeImmutable( $date_start . ' 00:00:00', $site_timezone ) )->format( \DateTimeInterface::ATOM );
					$calendar_window_end   = ( new \DateTimeImmutable( $date_end . ' 23:59:59', $site_timezone ) )->format( \DateTimeInterface::ATOM );
				} catch ( \Exception $e ) {
					$date_start            = '';
					$date_end              = '';
					$calendar_window_start = '';
					$calendar_window_end   = '';
				}
			}
		} else {
			$orderby    = sanitize_key( (string) $request->get_param( 'orderby' ) );
			$order      = strtolower( sanitize_key( (string) $request->get_param( 'order' ) ) );
			$date_start = sanitize_text_field( (string) $request->get_param( 'start_date' ) );
			$date_end   = sanitize_text_field( (string) $request->get_param( 'end_date' ) );
		}

		// On initial load for "calendar" display → return only calendar meta, no events.
		if ( 'calendar' === $display && $initial ) {
			return rest_ensure_response(
				array(
					'calendar' => $calendar::get_meta(),
					'events'   => array(),
				)
			);
		}

		$expand_instances = ( 'calendar' === $display ); // Expand only if display is calendar.
		if ( $request->has_param( 'expand_instances' ) ) {
			$expand_instances = rest_sanitize_boolean( $request->get_param( 'expand_instances' ) );
		}
		if ( $expand_instances_marker ) {
			$expand_instances = true;
		}
		// Global calendar search: when a search term is present, return one
		// row per matching event anchored to its upcoming occurrence, across
		// ALL dates (independent of the visible window) so the search box finds
		// events in any month.
		$search_term = trim( (string) $request->get_param( 'search' ) );
		if ( '' !== $search_term ) {
			$search_data = $calendar::get_events(
				$ids,
				false,
				array(
					'search'            => $search_term,
					'orderby'           => 'upcoming',
					'order'             => 'ASC',
					// Search the whole calendar: completed events are matched too
					// and sorted after live/upcoming ones, so the box finds an
					// event by name whether it has already happened or not.
					'include_completed' => true,
					'max_results'       => 200,
					'display'           => $display,
					'display_timezone'  => $calendar_timezone,
				)
			);

			return rest_ensure_response(
				array(
					'calendar' => $calendar::get_meta(),
					'events'   => self::enrich_events_for_editor( $search_data['items'] ?? array() ),
					'total'    => $search_data['total'] ?? count( $search_data['items'] ?? array() ),
					'search'   => $search_term,
				)
			);
		}

		$event_data = $calendar::get_events(
			$ids,
			$expand_instances,
			array(
				'per_page'     => $per_page,
				'page'         => $page,
				'orderby'      => $orderby,
				'order'        => $order,
				'start_date'   => $date_start,
				'end_date'     => $date_end,
				'max_results'  => $max_results,
				'display'      => $display,
				'window_start' => $calendar_window_start,
				'window_end'   => $calendar_window_end,
			)
		);

		$events = self::enrich_events_for_editor( $event_data['items'] ?? array() );

		$response = array(
			'calendar' => $calendar::get_meta(),
			'events'   => 'calendar' === $display ? self::apply_grid_event_content( $events ) : $events,
			'total'    => $event_data['total'] ?? count( $event_data['items'] ?? array() ),
		);

		return rest_ensure_response( $response );
	}

	/**
	 * Let sites add to or remove from what each event shows in the calendar grid.
	 *
	 * @param array $events Calendar event rows.
	 * @return array
	 */
	private static function apply_grid_event_content( $events ) {
		if ( ! has_filter( 'eventkoi_calendar_grid_event_content' ) ) {
			return $events;
		}

		foreach ( $events as $index => $event ) {
			/**
			 * Filter what one event shows in the calendar grid (month and week views).
			 *
			 * @param array $content {
			 *     What the event shows.
			 *
			 *     @type string $before     HTML above the time and title.
			 *     @type bool   $show_dot   Whether to show the colored dot in month view.
			 *     @type bool   $show_time  Whether to show the time.
			 *     @type bool   $show_title Whether to show the title.
			 *     @type string $after      HTML below the time and title.
			 * }
			 * @param array $event    The calendar row: title, start, end, url and more.
			 * @param int   $event_id The event's post ID.
			 */
			$content = (array) apply_filters(
				'eventkoi_calendar_grid_event_content',
				array(
					'before'     => '',
					'show_dot'   => true,
					'show_time'  => true,
					'show_title' => true,
					'after'      => '',
				),
				$event,
				absint( $event['event_id'] ?? ( $event['id'] ?? 0 ) )
			);

			$events[ $index ]['grid_content'] = array(
				'before'     => wp_kses_post( (string) ( $content['before'] ?? '' ) ),
				'show_dot'   => ! empty( $content['show_dot'] ),
				'show_time'  => ! empty( $content['show_time'] ),
				'show_title' => ! empty( $content['show_title'] ),
				'after'      => wp_kses_post( (string) ( $content['after'] ?? '' ) ),
			);
		}

		return $events;
	}

	/**
	 * Retrieve paged and ordered events for block queries.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_query_events( WP_REST_Request $request ) {
		$include_param     = sanitize_text_field( $request->get_param( 'include' ) );
		$include_instances = rest_sanitize_boolean( $request->get_param( 'include_instances' ) );
		$parent_event      = absint( $request->get_param( 'parent_event' ) );

		$exclude_param     = sanitize_text_field( $request->get_param( 'exclude' ) );
		$exclude_ids       = array();
		$exclude_instances = array();

		if ( ! empty( $exclude_param ) ) {
			$raw_excludes = array_map( 'sanitize_text_field', explode( ',', $exclude_param ) );

			foreach ( $raw_excludes as $maybe_id ) {
				// Only consider instance-style IDs (contain a dash).
				if ( strpos( $maybe_id, '-' ) !== false ) {
					$exclude_instances[] = $maybe_id;
				}
			}
		}

		// Pagination and sorting.
		$per_page = $request->get_param( 'per_page' );
		$per_page = isset( $per_page ) ? absint( $per_page ) : 10;

		// Anyone can call this, and the work grows with every event asked for.
		$limited = ! current_user_can( 'edit_posts' );
		if ( $limited && ( ! $per_page || $per_page > self::VISITOR_MAX_PER_PAGE ) ) {
			$per_page = self::VISITOR_MAX_PER_PAGE;
		}

		$page = $request->get_param( 'page' );
		$page = isset( $page ) ? absint( $page ) : 1;

		$order = $request->get_param( 'order' );
		$order = isset( $order ) ? sanitize_text_field( $order ) : 'desc';

		$orderby = $request->get_param( 'orderby' );
		$orderby = isset( $orderby ) ? sanitize_text_field( $orderby ) : 'date_modified';

		// Allow only known orderby values.
		$allowed_orderby = array( 'modified', 'date_modified', 'date', 'publish_date', 'title', 'start_date', 'event_start', 'upcoming', 'past', 'past_events' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'date_modified';
		}

		if ( 'date_modified' === $orderby || 'modified' === $orderby ) {
			$orderby = 'modified';
		}

		if ( 'publish_date' === $orderby || 'date' === $orderby ) {
			$orderby = 'date';
		}

		if ( 'event_start' === $orderby || 'start_date' === $orderby ) {
			$orderby = 'event_start';
		}
		if ( 'past_events' === $orderby ) {
			$orderby = 'past';
		}

		if ( 'upcoming' === $orderby && ! $request->has_param( 'order' ) ) {
			$order = 'asc';
		}

		// Optional calendar IDs (comma-separated).
		$id  = sanitize_text_field( $request->get_param( 'id' ) );
		$ids = array();

		$start_date = sanitize_text_field( $request->get_param( 'start_date' ) );
		$end_date   = sanitize_text_field( $request->get_param( 'end_date' ) );

		if ( ! empty( $id ) ) {
			$ids = strpos( $id, ',' ) !== false
			? array_map( 'absint', explode( ',', $id ) )
			: array( absint( $id ) );
		}

		/*
		 * Handle ?include= path (hydration requests).
		 */
		if ( ! empty( $include_param ) ) {
			$include_ids = array_filter( array_map( 'absint', explode( ',', $include_param ) ) );
			if ( $limited ) {
				$include_ids = array_slice( array_unique( $include_ids ), 0, self::VISITOR_MAX_INCLUDE );
			}

			if ( empty( $include_ids ) ) {
				return new \WP_Error(
					'eventkoi_invalid_include',
					__( 'Invalid event IDs provided.', 'eventkoi-lite' ),
					array( 'status' => 400 )
				);
			}

			$event_data = \EventKoi\Core\Calendar::get_events(
				array(),
				$include_instances,
				array(
					'include'    => $include_ids,
					'exclude'    => $exclude_instances,
					'per_page'   => -1,
					'orderby'    => $orderby,
					'order'      => $order,
					'start_date' => $start_date,
					'end_date'   => $end_date,
				)
			);

			$events_with_rendered = self::enrich_events_for_editor( $event_data['items'] ?? array() );

			return rest_ensure_response(
				array(
					'events' => $events_with_rendered,
					'total'  => $event_data['total'] ?? count( $events_with_rendered ),
					'source' => 'include',
				)
			);
		}

		/*
		 * If a specific parent event is provided and instances are requested,
		 * return only that event's individual instances.
		 */
		if ( $include_instances && $parent_event ) {
			// Reuse "include" to fetch the single parent event; expansion will handle instances.
			$event_data = \EventKoi\Core\Calendar::get_events(
				array(),
				true,
				array(
					'include'    => array( (int) $parent_event ),
					'exclude'    => $exclude_instances,
					'per_page'   => $per_page,
					'page'       => $page,
					'order'      => $order,
					'orderby'    => $orderby,
					'start_date' => $start_date,
					'end_date'   => $end_date,
				)
			);

			$events       = self::enrich_events_for_editor( $event_data['items'] ?? array() );
			$total_events = $event_data['total'] ?? count( $events );

			return rest_ensure_response(
				array(
					'count'    => count( $events ),
					'total'    => $total_events,
					'page'     => $page,
					'per_page' => $per_page,
					'events'   => $events,
					'source'   => 'parent_event',
				)
			);
		}

		/*
		 * Default: calendar-based query.
		 * Expands instances if requested.
		 */
		$event_data = \EventKoi\Core\Calendar::get_events(
			$ids,
			$include_instances,
			array(
				'per_page'   => $per_page,
				'page'       => $page,
				'order'      => $order,
				'orderby'    => $orderby,
				'start_date' => $start_date,
				'end_date'   => $end_date,
				'exclude'    => $exclude_instances,
			)
		);

		$events       = self::enrich_events_for_editor( $event_data['items'] ?? array() );
		$total_events = $event_data['total'] ?? count( $events );
		$count        = count( $events );

		$calendar_meta = null;
		if ( ! empty( $ids ) ) {
			$first_id      = reset( $ids );
			$calendar_meta = ( new \EventKoi\Core\Calendar( $first_id ) )->get_meta();
		}

		return rest_ensure_response(
			array(
				'calendar' => $calendar_meta,
				'count'    => $count,
				'total'    => $total_events,
				'page'     => $page,
				'per_page' => $per_page,
				'events'   => $events,
				'source'   => 'calendar',
			)
		);
	}


	/**
	 * Attach rendered event_* canonical-field values to each event row so
	 * Gutenberg editor previews can render actual values (e.g. "April 25, 2026")
	 * instead of literal `{Date}` / `{Time}` placeholder labels.
	 *
	 * @param array $events Event rows from Calendar::get_events().
	 * @return array Same rows with event_* rendered fields attached.
	 */
	private static function enrich_events_for_editor( $events ) {
		if ( ! is_array( $events ) || empty( $events ) ) {
			return $events;
		}

		if ( ! class_exists( '\EventKoi\API\Event' ) ) {
			return $events;
		}

		foreach ( $events as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$events[ $i ] = \EventKoi\API\Event::attach_rendered_event_fields( $row );
		}

		return $events;
	}

	/**
	 * Resolve the requested calendar display timezone.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return \DateTimeZone
	 */
	private static function get_request_timezone( WP_REST_Request $request ) {
		$timezone = sanitize_text_field( (string) ( $request->get_param( 'timezone' ) ?: $request->get_param( 'tz' ) ) );

		if ( '' === $timezone ) {
			return wp_timezone();
		}

		$timezone = eventkoi_php_timezone( $timezone );

		try {
			return new \DateTimeZone( $timezone );
		} catch ( \Exception $e ) {
			return wp_timezone();
		}
	}

	/**
	 * Update a calendar.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response The REST response.
	 */
	public static function update_calendar( WP_REST_Request $request ) {
		$data = json_decode( $request->get_body(), true );

		if ( empty( $data['calendar'] ) || ! is_array( $data['calendar'] ) ) {
			return new WP_Error( 'eventkoi_invalid_data', __( 'Invalid calendar data.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$calendar = $data['calendar'];

		$query    = new SingleCal( absint( $calendar['id'] ) );
		$response = $query::update( $calendar );

		return rest_ensure_response( $response );
	}

	/**
	 * Duplicate a calendar.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response The REST response.
	 */
	public static function duplicate_calendar( WP_REST_Request $request ) {
		$data        = json_decode( $request->get_body(), true );
		$calendar_id = ! empty( $data['calendar_id'] ) ? absint( $data['calendar_id'] ) : 0;

		if ( ! $calendar_id ) {
			return new WP_Error( 'eventkoi_invalid_id', __( 'Calendar ID is required.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$calendar = new SingleCal( $calendar_id );
		$response = $calendar::duplicate_calendar();

		return rest_ensure_response( $response );
	}

	/**
	 * Delete a calendar.
	 *
	 * @param WP_REST_Request $request The REST request.
	 * @return WP_REST_Response The REST response.
	 */
	public static function delete_calendar( WP_REST_Request $request ) {
		$data        = json_decode( $request->get_body(), true );
		$calendar_id = ! empty( $data['calendar_id'] ) ? absint( $data['calendar_id'] ) : 0;

		if ( ! $calendar_id ) {
			return new WP_Error( 'eventkoi_invalid_id', __( 'Calendar ID is required.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$response = SingleCal::delete_calendar( $calendar_id );

		return rest_ensure_response( $response );
	}
}
