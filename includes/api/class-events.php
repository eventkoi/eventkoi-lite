<?php
/**
 * REST API - Events Endpoint.
 *
 * @package    EventKoi
 * @subpackage EventKoi\API
 */

namespace EventKoi\API;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use EventKoi\API\REST;
use EventKoi\Core\Events as Query;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Events.
 *
 * Handles events API actions such as fetching, deleting, removing, and restoring events.
 */
class Events {

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public static function init() {
		register_rest_route(
			EVENTKOI_API,
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_events' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/get_event_counts',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'get_event_counts' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/delete_events',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'delete_events' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_events_edit' );
				},
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/remove_events',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'remove_events' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_events_edit' );
				},
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/restore_events',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'restore_events' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_events_edit' );
				},
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/duplicate_events',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'duplicate_events' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_events_add' );
				},
			)
		);

		register_rest_route(
			EVENTKOI_API,
			'/empty_trash',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'empty_trash' ),
				'permission_callback' => function () {
					return current_user_can( 'eventkoi_events_edit' );
				},
			)
		);
	}

	/**
	 * Handle REST request for fetching events.
	 *
	 * Retrieves a filtered list of events based on request parameters.
	 *
	 * @param \WP_REST_Request $request The REST request containing query parameters.
	 * @return \WP_REST_Response|\WP_Error The REST response.
	 */
	public static function get_events( WP_REST_Request $request ) {
		// Extract and sanitize request parameters.
		$params = array(
			'status'       => sanitize_text_field( $request->get_param( 'status' ) ),
			'event_status' => sanitize_text_field( $request->get_param( 'event_status' ) ),
			'calendar'     => sanitize_text_field( $request->get_param( 'calendar' ) ),
			'from'         => sanitize_text_field( $request->get_param( 'from' ) ),
			'to'           => sanitize_text_field( $request->get_param( 'to' ) ),
			'number'       => absint( $request->get_param( 'number' ) ),
		);

		// Dashboard shortcut: try upcoming → live → ongoing and return first non-empty set.
		$dashboard_events = rest_sanitize_boolean( $request->get_param( 'dashboard_events' ) );
		if ( $dashboard_events ) {
			$number = ! empty( $params['number'] ) ? $params['number'] : 3;
			foreach ( array( 'upcoming', 'live', 'ongoing' ) as $try_status ) {
				$try_params                 = $params;
				$try_params['event_status'] = $try_status;
				$try_params['number']       = $number;
				$result = Query::get_events( array_filter( $try_params ) );
				$items  = is_array( $result ) && isset( $result['items'] ) ? $result['items'] : $result;
				if ( ! empty( $items ) ) {
					return rest_ensure_response( $items );
				}
			}
			return rest_ensure_response( array() );
		}

		// Retrieve events using the Query class.
		$response = Query::get_events( array_filter( $params ) );

		// Optionally include status counts to avoid a separate API call.
		$include_counts = rest_sanitize_boolean( $request->get_param( 'include_counts' ) );
		if ( $include_counts ) {
			$count_params = array(
				'event_status' => $params['event_status'],
				'calendar'     => $params['calendar'],
				'from'         => $params['from'],
				'to'           => $params['to'],
				'status_only'  => true,
			);

			$response = array(
				'items'  => $response,
				'counts' => Query::get_counts( array_filter( $count_params ) ),
			);
		}

		// Ensure the response is properly formatted.
		return rest_ensure_response( $response );
	}

	/**
	 * Get event status counts.
	 *
	 * @param \WP_REST_Request $request The request (unused).
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public static function get_event_counts( WP_REST_Request $request ) {
		// Reserved for future use.
		$request = $request;

		$response = Query::get_counts();

		return rest_ensure_response( $response );
	}

	/**
	 * Soft-delete events based on provided IDs.
	 *
	 * @param \WP_REST_Request $request The request containing event IDs.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public static function delete_events( WP_REST_Request $request ) {
		$data = json_decode( $request->get_body(), true );
		$ids  = ! empty( $data['ids'] ) ? array_map( 'intval', $data['ids'] ) : null;

		$ids = self::own_event_ids( $ids );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$response = Query::delete_events( $ids );

		/**
		 * Fires after soft-deleting multiple events.
		 *
		 * @param array|null $ids The deleted event IDs.
		 */
		do_action( 'eventkoi_after_events_deleted', $response['ids'] ?? array() );

		return rest_ensure_response( $response );
	}

	/**
	 * Permanently remove events based on provided IDs.
	 *
	 * @param \WP_REST_Request $request The request containing event IDs.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public static function remove_events( WP_REST_Request $request ) {
		$data = json_decode( $request->get_body(), true );
		$ids  = ! empty( $data['ids'] ) ? array_map( 'intval', $data['ids'] ) : null;

		$ids = self::own_event_ids( $ids );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$response = Query::remove_events( $ids );

		/**
		 * Fires after permanently removing events.
		 *
		 * @param array|null $ids The removed event IDs.
		 */
		do_action( 'eventkoi_after_events_removed', $response['ids'] ?? array() );

		return rest_ensure_response( $response );
	}

	/**
	 * Permanently delete every trashed event the current user is allowed to delete.
	 *
	 * @param \WP_REST_Request $request The request (no body needed).
	 * @return \WP_REST_Response|\WP_Error The response with deleted IDs and a summary.
	 */
	public static function empty_trash( WP_REST_Request $request ) {
		unset( $request );

		$response = Query::empty_trash();

		/**
		 * Fires after the events trash has been emptied.
		 *
		 * @param array $ids The IDs that were permanently removed.
		 */
		do_action( 'eventkoi_after_events_trash_emptied', $response['ids'] ?? array() );

		return rest_ensure_response( $response );
	}

	/**
	 * Restore previously deleted events.
	 *
	 * @param \WP_REST_Request $request The request containing event IDs.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public static function restore_events( WP_REST_Request $request ) {
		$data = json_decode( $request->get_body(), true );
		$ids  = ! empty( $data['ids'] ) ? array_map( 'intval', $data['ids'] ) : null;

		$ids = self::own_event_ids( $ids );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$response = Query::restore_events( $ids );

		/**
		 * Fires after restoring events from trash.
		 *
		 * @param array|null $ids The restored event IDs.
		 */
		do_action( 'eventkoi_after_events_restored', $response['ids'] ?? array() );

		return rest_ensure_response( $response );
	}

	/**
	 * Duplicate one or more events.
	 *
	 * @param \WP_REST_Request $request The request containing event IDs.
	 * @return \WP_REST_Response|\WP_Error The response.
	 */
	public static function duplicate_events( WP_REST_Request $request ) {
		$data = json_decode( $request->get_body(), true );
		$ids  = ! empty( $data['ids'] ) ? array_map( 'intval', $data['ids'] ) : array();

		if ( empty( $ids ) ) {
			return new WP_Error(
				'eventkoi_no_ids',
				__( 'No event IDs provided.', 'eventkoi-lite' ),
				array( 'status' => 400 )
			);
		}

		$ids = self::own_event_ids( $ids );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}

		$response = Query::duplicate_events( $ids );

		/**
		 * Fires after duplicating events.
		 *
		 * @param array $ids The source event IDs that were duplicated.
		 */
		do_action( 'eventkoi_after_events_duplicated', $ids );

		return rest_ensure_response( $response );
	}

	/**
	 * Leave out the events the current user may not edit, as the actions on one
	 * event already do.
	 *
	 * @param array|null $ids Event IDs from the request.
	 * @return array|WP_Error The IDs to change, or an error when none are left.
	 */
	private static function own_event_ids( $ids ) {
		$ids     = (array) $ids;
		$allowed = array_values( array_filter( $ids, array( Event::class, 'user_can_edit_event' ) ) );

		if ( $ids && ! $allowed ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to edit this event.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		return $allowed;
	}
}
