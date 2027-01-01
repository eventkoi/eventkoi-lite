<?php
/**
 * Tickets API.
 *
 * @package EventKoi\API
 */

namespace EventKoi\API;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use EventKoi\Core\Event;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tickets API.
 */
class Tickets {

	/**
	 * Init.
	 */
	public static function init() {
		self::create_rest_routes();
	}

	/**
	 * Create REST routes.
	 */
	public static function create_rest_routes() {
		register_rest_route(
			'eventkoi/v1',
			'/events/(?P<event_id>\d+)/tickets',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_tickets' ),
				'permission_callback' => REST::any_cap( 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'args'                => array(
					'event_id' => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/events/(?P<event_id>\d+)/tickets/public',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_public_tickets' ),
				'permission_callback' => array( REST::class, 'public_api' ),
				'args'                => array(
					'event_id' => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/checkout-session',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_checkout_session' ),
				'permission_callback' => array( REST::class, 'public_api' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/update-customer',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'update_order_customer' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_manage' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/resend-confirmation',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'resend_ticket_confirmation' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_manage' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/send-refund-confirmation',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'send_refund_confirmation' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_manage' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/archive',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'archive_ticket_order' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_manage' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/checkin',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'update_ticket_checkin' ),
				'permission_callback' => REST::cap( 'eventkoi_attendees_manage' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/attendees',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_ticket_attendees' ),
				'permission_callback' => REST::any_cap( 'eventkoi_orders_view', 'eventkoi_attendees_view' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/attendees/update',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'update_ticket_attendee' ),
				'permission_callback' => REST::cap( 'eventkoi_attendees_manage' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/attendees/checkin',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'update_attendee_checkin' ),
				'permission_callback' => REST::cap( 'eventkoi_attendees_manage' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/send-confirmation',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'send_ticket_confirmation_from_checkout' ),
				'permission_callback' => array( REST::class, 'public_api' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/events/(?P<event_id>\d+)/tickets',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_ticket' ),
				'permission_callback' => REST::any_cap( 'eventkoi_events_edit', 'eventkoi_events_add' ),
				'args'                => array(
					'event_id' => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/attendees/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'export_ticket_attendees' ),
				'permission_callback' => REST::any_cap( 'eventkoi_orders_view', 'eventkoi_attendees_view' ),
				'args'                => array(
					'event_id'    => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $param ) {
							return is_numeric( $param ) && (int) $param > 0;
						},
					),
					'instance_ts' => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'search'      => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_ticket_orders' ),
				'permission_callback' => REST::any_cap( 'eventkoi_orders_view', 'eventkoi_attendees_view' ),
				'args'                => array(
					'event_id' => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/(?P<ticket_id>\d+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( __CLASS__, 'update_ticket' ),
				'permission_callback' => REST::cap( 'eventkoi_events_edit' ),
				'args'                => array(
					'ticket_id' => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/(?P<ticket_id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'delete_ticket' ),
				'permission_callback' => REST::cap( 'eventkoi_events_edit' ),
				'args'                => array(
					'ticket_id' => array(
						'required'          => true,
						'validate_callback' => function ( $param ) {
							return is_numeric( $param );
						},
					),
				),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/local-wc-orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_local_wc_orders' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_view' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/local-stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_local_ticket_stats' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_view' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/combined-stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_combined_ticket_stats' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_view' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/all-orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_all_orders' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_view' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/get',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_single_order' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_view' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/export',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'export_orders' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_view' ),
			)
		);

		register_rest_route(
			'eventkoi/v1',
			'/tickets/orders/add-attendee',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'add_manual_attendee' ),
				'permission_callback' => REST::cap( 'eventkoi_orders_manage' ),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public static function permission_check( WP_REST_Request $request ) {
		return REST::private_api( $request );
	}

	/**
	 * Build a WHERE clause for ticket_orders queries, shared by every list
	 * and stats endpoint so the gateway/currency/hold filters stay in lockstep.
	 *
	 * Lite is WooCommerce-only, so the gateway filter is always WC and currency
	 * is resolved from WC. Optional filters for event_id and created_at range
	 * are added when provided.
	 *
	 * @param array $args {
	 *     @type int    $event_id Optional event ID filter.
	 *     @type string $order_id Optional base order ID, e.g. "wc_123".
	 *     @type string $from     Optional created_at lower bound.
	 *     @type string $to       Optional created_at upper bound.
	 * }
	 * @return string WHERE clause without the leading "WHERE " keyword.
	 */
	private static function build_ticket_orders_where( array $args = array() ) {
		global $wpdb;

		$currency = function_exists( 'get_woocommerce_currency' ) ? strtoupper( get_woocommerce_currency() ) : '';

		$parts = array();
		// Woo orders (wc_), manual orders (manual_) and free checkouts, whose
		// base id is the numeric local order id. Free orders never touch Woo,
		// so without the numeric match they were missing from every list.
		$parts[] = "( order_id LIKE 'wc\\_%' OR order_id LIKE 'manual\\_%' OR order_id REGEXP '^[0-9]+(:|$)' )";
		$parts[] = "payment_status != 'hold'";

		if ( ! empty( $args['only_archived'] ) ) {
			$parts[] = "payment_status = 'archived'";
		} elseif ( empty( $args['include_archived'] ) ) {
			$parts[] = "payment_status != 'archived'";
		}

		if ( '' !== $currency ) {
			$parts[] = $wpdb->prepare( 'UPPER(currency) = %s', $currency );
		}

		if ( ! empty( $args['event_id'] ) ) {
			$parts[] = $wpdb->prepare( 'event_id = %d', absint( $args['event_id'] ) );
		}

		if ( ! empty( $args['order_id'] ) ) {
			$parts[] = $wpdb->prepare( '( order_id = %s OR order_id LIKE %s )', $args['order_id'], $wpdb->esc_like( $args['order_id'] ) . ':%' );
		}

		if ( ! empty( $args['from'] ) ) {
			$from = self::normalize_utc_datetime( $args['from'] );
			if ( $from ) {
				$parts[] = $wpdb->prepare( 'created_at >= %s', $from );
			}
		}

		if ( ! empty( $args['to'] ) ) {
			$to = self::normalize_utc_datetime( $args['to'] );
			if ( $to ) {
				$parts[] = $wpdb->prepare( 'created_at <= %s', $to );
			}
		}

		return implode( ' AND ', $parts );
	}

	/**
	 * Get ticket orders for an event.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_ticket_orders( WP_REST_Request $request ) {
		global $wpdb;

		$event_id = absint( $request->get_param( 'event_id' ) );

		if ( ! $event_id ) {
			return new WP_Error( 'invalid_event_id', __( 'Invalid event ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$table_name       = $wpdb->prefix . 'eventkoi_ticket_orders';
		$include_archived = rest_sanitize_boolean( $request->get_param( 'include_archived' ) );
		$only_archived    = rest_sanitize_boolean( $request->get_param( 'only_archived' ) );
		$where            = self::build_ticket_orders_where(
			array(
				'event_id'         => $event_id,
				'include_archived' => $include_archived,
				'only_archived'    => $only_archived,
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$orders = $wpdb->get_results(
			"SELECT * FROM {$table_name} WHERE {$where} ORDER BY created_at DESC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( null === $orders ) {
			return new WP_Error( 'database_error', __( 'Database error occurred.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		// Group local rows by base order ID for consistent frontend rendering.
		$grouped          = array();
		$master_code_cache = array();
		foreach ( $orders as $row ) {
			// Extract base order_id: "wc_25832:948:CODE" -> "wc_25832".
			$full_id = (string) ( $row->order_id ?? '' );
			$parts   = explode( ':', $full_id, 2 );
			$base_id = $parts[0];

			if ( ! isset( $grouped[ $base_id ] ) ) {
				$email      = (string) ( $row->customer_email ?? '' );
				$avatar_url = $email
					? get_avatar_url(
						$email,
						array(
							'size'    => 64,
							'default' => 'identicon',
						)
					)
					: '';

				$master_code = '';
				if ( ! isset( $master_code_cache[ $base_id ] ) ) {
					if ( preg_match( '/^wc_(\d+)/', $base_id, $m ) && function_exists( 'wc_get_order' ) ) {
						$wc_order = wc_get_order( (int) $m[1] );
						if ( $wc_order ) {
							$master_code_cache[ $base_id ] = (string) $wc_order->get_meta( '_eventkoi_master_checkin_code' );
						} else {
							$master_code_cache[ $base_id ] = '';
						}
					} else {
						$master_code_cache[ $base_id ] = '';
					}
				}
				$master_code = $master_code_cache[ $base_id ];

				$row_status       = (string) ( $row->payment_status ?? 'pending' );
				$effective_status = ( 'archived' === $row_status )
					? (string) ( $row->archived_prev_status ?? 'pending' )
					: $row_status;

				$grouped[ $base_id ] = array(
					'id'                    => $base_id,
					'event_id'              => absint( $row->event_id ?? 0 ),
					'order_id'              => $base_id,
					'customer_name'         => (string) ( $row->customer_name ?? '' ),
					'customer_email'        => $email,
					'avatar_url'            => esc_url_raw( (string) $avatar_url ),
					'payment_status'        => $effective_status,
					'is_archived'           => false,
					'quantity'              => 0,
					'amount_total'          => 0,
					'currency'              => strtolower( (string) ( $row->currency ?? 'usd' ) ),
					'checkin_codes'         => array(),
					'master_checkin_code'   => $master_code,
					'checked_in'            => 0,
					'checked_in_count'      => 0,
					'created_at'            => (string) ( $row->created_at ?? '' ),
					'_archived_count'       => 0,
					'_total_count'          => 0,
				);
			}

			++$grouped[ $base_id ]['_total_count'];
			if ( 'archived' === (string) ( $row->payment_status ?? '' ) ) {
				++$grouped[ $base_id ]['_archived_count'];
			}

			$grouped[ $base_id ]['quantity']     += absint( $row->quantity ?? 1 );
			$grouped[ $base_id ]['amount_total'] += (int) round( (float) ( $row->total_amount ?? 0 ) * 100 );

			$token = (string) ( $row->checkin_token ?? '' );
			if ( '' !== $token ) {
				$grouped[ $base_id ]['checkin_codes'][] = $token;
			}
			if ( absint( $row->checked_in ?? 0 ) > 0 ) {
				$grouped[ $base_id ]['checked_in']        = 1;
				$grouped[ $base_id ]['checked_in_count'] += 1;
			}
		}

		foreach ( $grouped as &$entry ) {
			$total    = (int) ( $entry['_total_count'] ?? 0 );
			$archived = (int) ( $entry['_archived_count'] ?? 0 );
			if ( $total > 0 && $archived === $total ) {
				$entry['is_archived'] = true;
			}
			unset( $entry['_total_count'], $entry['_archived_count'] );
		}
		unset( $entry );

		// Sort by created_at descending.
		$result = array_values( $grouped );
		usort(
			$result,
			static function ( $a, $b ) {
				return strcmp( (string) ( $b['created_at'] ?? '' ), (string) ( $a['created_at'] ?? '' ) );
			}
		);

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Determine whether a ticket order is currently archived.
	 *
	 * @param string $order_id Base order ID, checkout ID, or numeric local ID.
	 * @return bool
	 */
	private static function is_ticket_order_archived( $order_id ) {
		global $wpdb;

		$order_id = sanitize_text_field( (string) $order_id );
		if ( '' === $order_id ) {
			return false;
		}

		if ( 0 === strpos( $order_id, 'wc_' ) && function_exists( 'wc_get_order' ) ) {
			$wc_id    = absint( substr( $order_id, 3 ) );
			$wc_order = $wc_id ? wc_get_order( $wc_id ) : null;
			if ( $wc_order && '1' === (string) $wc_order->get_meta( '_eventkoi_is_archived' ) ) {
				return true;
			}
		}

		$orders_tbl = $wpdb->prefix . 'eventkoi_orders';
		if ( ctype_digit( $order_id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$is_archived = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT is_archived FROM {$orders_tbl} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					absint( $order_id )
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$is_archived = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT is_archived FROM {$orders_tbl} WHERE checkout_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$order_id
				)
			);
		}
		if ( null !== $is_archived && absint( $is_archived ) > 0 ) {
			return true;
		}

		$items_tbl = $wpdb->prefix . 'eventkoi_ticket_orders';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row_state = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total_rows, SUM(CASE WHEN payment_status = 'archived' THEN 1 ELSE 0 END) AS archived_rows FROM {$items_tbl} WHERE order_id = %s OR order_id LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$wpdb->esc_like( $order_id ) . ':%'
			)
		);

		return $row_state && absint( $row_state->total_rows ?? 0 ) > 0 && absint( $row_state->total_rows ?? 0 ) === absint( $row_state->archived_rows ?? 0 );
	}

	/**
	 * Error for actions on an archived order.
	 *
	 * @return WP_Error
	 */
	private static function archived_order_error() {
		return new WP_Error(
			'order_archived',
			__( 'This order is archived. Unarchive it before making changes.', 'eventkoi-lite' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Whether a ticket row's payment status allows check-in.
	 *
	 * @param string $status Ticket payment status.
	 * @return bool
	 */
	private static function is_ticket_checkin_eligible_status( $status ) {
		return in_array(
			sanitize_key( (string) $status ),
			array( 'complete', 'completed', 'succeeded', 'paid', 'partially_refunded' ),
			true
		);
	}

	/**
	 * Normalize a stored datetime to an ISO 8601 UTC string.
	 *
	 * @param string $value MySQL datetime or ISO string.
	 * @return string
	 */
	private static function to_iso_utc( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || '0000-00-00 00:00:00' === $value ) {
			return '';
		}
		if ( preg_match( '/Z$|[+-]\d{2}:?\d{2}$/', $value ) ) {
			return $value;
		}

		$timestamp = strtotime( $value . ' UTC' );

		return false === $timestamp ? $value : gmdate( 'Y-m-d\TH:i:s\Z', $timestamp );
	}

	/**
	 * Which checkout produced an order, from its base id.
	 *
	 * @param string $base_id Base order id.
	 * @return string woocommerce|manual|free
	 */
	private static function detect_order_gateway( $base_id ) {
		$base_id = (string) $base_id;

		if ( 0 === strpos( $base_id, 'wc_' ) ) {
			return 'woocommerce';
		}
		if ( 0 === strpos( $base_id, 'manual_' ) ) {
			return 'manual';
		}

		return 'free';
	}

	/**
	 * Master check-in codes for a set of base order ids.
	 *
	 * WooCommerce orders keep the code in order meta, every other gateway in
	 * an order note. Base ids without a code are left out of the result.
	 *
	 * @param array $base_ids Base order ids ("wc_12", "8135", "manual_x").
	 * @return array Map base_id => master code.
	 */
	private static function resolve_master_checkin_codes( array $base_ids ) {
		global $wpdb;

		$codes   = array();
		$pending = array();

		foreach ( array_unique( array_map( 'strval', $base_ids ) ) as $base_id ) {
			if ( preg_match( '/^wc_(\d+)/', $base_id, $wc_match ) && function_exists( 'wc_get_order' ) ) {
				$wc_order = wc_get_order( (int) $wc_match[1] );
				$code     = $wc_order ? (string) $wc_order->get_meta( '_eventkoi_master_checkin_code' ) : '';
				if ( '' !== $code ) {
					$codes[ $base_id ] = $code;
				}
				continue;
			}
			if ( preg_match( '/^(\d+)(?::|$)/', $base_id, $m ) && (int) $m[1] > 0 ) {
				$pending[ (int) $m[1] ] = $base_id;
			}
		}

		if ( empty( $pending ) ) {
			return $codes;
		}

		$notes_tbl  = $wpdb->prefix . 'eventkoi_order_notes';
		$ids        = array_keys( $pending );
		$placehold  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$query_args = array_merge( array( 'master_checkin_code' ), $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT order_id, note_value FROM {$notes_tbl} WHERE note_key = %s AND order_id IN ({$placehold}) ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$query_args
			)
		);
		foreach ( (array) $rows as $row ) {
			$id = (int) $row->order_id;
			if ( isset( $pending[ $id ] ) && ! isset( $codes[ $pending[ $id ] ] ) ) {
				$codes[ $pending[ $id ] ] = (string) $row->note_value;
			}
		}

		return $codes;
	}

	/**
	 * Ticket names keyed by ticket id for an event.
	 *
	 * @param int $event_id Event ID.
	 * @return array Map ticket_id => name.
	 */
	private static function get_ticket_names( $event_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'eventkoi_tickets';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, name FROM {$table} WHERE event_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				absint( $event_id )
			)
		);

		$names = array();
		foreach ( (array) $rows as $row ) {
			$names[ (int) $row->id ] = (string) $row->name;
		}

		return $names;
	}

	/**
	 * Shape one per-seat row for the attendees list.
	 *
	 * The attendee falls back to the buyer when checkout did not collect a
	 * separate name, which is also what the check-in screen and emails show.
	 *
	 * @param object $row          Ticket orders row.
	 * @param array  $ticket_names Map ticket_id => name.
	 * @param array  $master_codes Map base order id => master code.
	 * @return array
	 */
	private static function format_ticket_attendee_row( $row, array $ticket_names, array $master_codes ) {
		$full_id = (string) ( $row->order_id ?? '' );
		$parts   = explode( ':', $full_id, 2 );
		$base_id = $parts[0];

		$row_status       = (string) ( $row->payment_status ?? '' );
		$effective_status = ( 'archived' === $row_status ) ? (string) ( $row->archived_prev_status ?? '' ) : $row_status;
		if ( in_array( $effective_status, array( 'completed', 'succeeded', 'paid' ), true ) ) {
			$effective_status = 'complete';
		}

		$attendee_name  = trim( (string) ( $row->attendee_name ?? '' ) );
		$attendee_email = trim( (string) ( $row->attendee_email ?? '' ) );
		$buyer_name     = (string) ( $row->customer_name ?? '' );
		$buyer_email    = (string) ( $row->customer_email ?? '' );
		$has_attendee   = '' !== $attendee_name || '' !== $attendee_email;
		$shown_email    = '' !== $attendee_email ? $attendee_email : ( $has_attendee ? '' : $buyer_email );
		$avatar_email   = '' !== $shown_email ? $shown_email : $buyer_email;
		$checked_in_at  = (string) ( $row->checked_in_at ?? '' );

		return array(
			'id'                  => absint( $row->id ?? 0 ),
			'order_id'            => $base_id,
			'row_order_id'        => $full_id,
			'event_id'            => absint( $row->event_id ?? 0 ),
			'instance_ts'         => absint( $row->instance_ts ?? 0 ),
			'ticket_id'           => absint( $row->ticket_id ?? 0 ),
			'ticket_name'         => (string) ( $ticket_names[ absint( $row->ticket_id ?? 0 ) ] ?? '' ),
			'attendee_name'       => '' !== $attendee_name ? $attendee_name : $buyer_name,
			'attendee_email'      => $shown_email,
			'has_attendee'        => $has_attendee,
			'customer_name'       => $buyer_name,
			'customer_email'      => $buyer_email,
			'avatar_url'          => $avatar_email ? esc_url_raw(
				(string) get_avatar_url(
					$avatar_email,
					array(
						'size'    => 64,
						'default' => 'identicon',
					)
				)
			) : '',
			'payment_status'      => $effective_status,
			'is_archived'         => 'archived' === $row_status,
			'checkin_code'        => (string) ( $row->checkin_token ?? '' ),
			'master_checkin_code' => (string) ( $master_codes[ $base_id ] ?? '' ),
			'checked_in'          => absint( $row->checked_in ?? 0 ) > 0 ? 1 : 0,
			'checked_in_at'       => ( '' !== $checked_in_at && '0000-00-00 00:00:00' !== $checked_in_at ) ? self::to_iso_utc( $checked_in_at ) : '',
			'checkin_eligible'    => self::is_ticket_checkin_eligible_status( $effective_status ),
			'currency'            => strtolower( (string) ( $row->currency ?? 'usd' ) ),
			'gateway'             => self::detect_order_gateway( $base_id ),
			'created_at'          => self::to_iso_utc( $row->created_at ?? '' ),
		);
	}

	/**
	 * List ticket attendees for an event, one row per ticket.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_ticket_attendees( WP_REST_Request $request ) {
		global $wpdb;

		$event_id = absint( $request->get_param( 'event_id' ) );
		if ( ! $event_id ) {
			return new WP_Error( 'invalid_event_id', __( 'Invalid event ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$table_name  = $wpdb->prefix . 'eventkoi_ticket_orders';
		$instance_ts = $request->get_param( 'instance_ts' );
		$where       = self::build_ticket_orders_where(
			array(
				'event_id'         => $event_id,
				'instance_ts'      => ( null !== $instance_ts && '' !== $instance_ts ) ? absint( $instance_ts ) : null,
				'include_archived' => rest_sanitize_boolean( $request->get_param( 'include_archived' ) ),
				'only_archived'    => rest_sanitize_boolean( $request->get_param( 'only_archived' ) ),
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			"SELECT * FROM {$table_name} WHERE {$where} ORDER BY created_at DESC, id ASC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( null === $rows ) {
			return new WP_Error( 'database_error', __( 'Database error occurred.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$base_ids = array();
		foreach ( $rows as $row ) {
			$parts      = explode( ':', (string) ( $row->order_id ?? '' ), 2 );
			$base_ids[] = $parts[0];
		}

		$ticket_names = self::get_ticket_names( $event_id );
		$master_codes = self::resolve_master_checkin_codes( $base_ids );

		$result = array();
		foreach ( $rows as $row ) {
			$result[] = self::format_ticket_attendee_row( $row, $ticket_names, $master_codes );
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Edit the attendee name and email on one ticket.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_ticket_attendee( WP_REST_Request $request ) {
		global $wpdb;

		$row_id = absint( $request->get_param( 'id' ) );
		if ( ! $row_id ) {
			return new WP_Error( 'missing_attendee', __( 'Missing attendee.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $row_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Attendee not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}
		if ( 'archived' === (string) ( $row->payment_status ?? '' ) ) {
			return self::archived_order_error();
		}

		$name  = sanitize_text_field( (string) $request->get_param( 'attendee_name' ) );
		$typed = trim( (string) $request->get_param( 'attendee_email' ) );
		$email = sanitize_email( $typed );
		if ( '' !== $typed && ! is_email( $email ) ) {
			return new WP_Error( 'invalid_attendee_email', __( 'Please enter a valid email address.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'attendee_name'  => $name,
				'attendee_email' => $email,
				'updated_at'     => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $row_id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		self::invalidate_order_caches( absint( $row->event_id ?? 0 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $row_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$base  = explode( ':', (string) ( $fresh->order_id ?? '' ), 2 )[0];

		return rest_ensure_response(
			array(
				'success'  => true,
				'attendee' => self::format_ticket_attendee_row(
					$fresh,
					self::get_ticket_names( absint( $fresh->event_id ?? 0 ) ),
					self::resolve_master_checkin_codes( array( $base ) )
				),
			)
		);
	}

	/**
	 * Check one ticket in or out.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_attendee_checkin( WP_REST_Request $request ) {
		global $wpdb;

		$row_id = absint( $request->get_param( 'id' ) );
		$action = sanitize_key( (string) $request->get_param( 'action' ) );
		if ( ! $row_id || ! in_array( $action, array( 'check_in', 'checked_in' ), true ) ) {
			return new WP_Error( 'invalid_checkin_action', __( 'Invalid check-in action.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $row_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Attendee not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}
		if ( 'archived' === (string) ( $row->payment_status ?? '' ) ) {
			return self::archived_order_error();
		}
		if ( 'checked_in' === $action && ! self::is_ticket_checkin_eligible_status( (string) $row->payment_status ) ) {
			return new WP_Error( 'checkin_not_eligible', __( 'Ticket payment is not complete.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$checked = 'checked_in' === $action;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'checked_in'    => $checked ? 1 : 0,
				'checked_in_at' => $checked ? current_time( 'mysql', true ) : null,
			),
			array( 'id' => $row_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		self::invalidate_order_caches( absint( $row->event_id ?? 0 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$fresh = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $row_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$base  = explode( ':', (string) ( $fresh->order_id ?? '' ), 2 )[0];

		return rest_ensure_response(
			array(
				'success'  => true,
				'attendee' => self::format_ticket_attendee_row(
					$fresh,
					self::get_ticket_names( absint( $fresh->event_id ?? 0 ) ),
					self::resolve_master_checkin_codes( array( $base ) )
				),
			)
		);
	}

	/**
	 * Export ticket attendees as CSV, one row per ticket, including any custom
	 * checkout fields.
	 *
	 * Rows come from get_ticket_attendees() so the file always matches what
	 * the attendees table shows. Custom checkout fields registered for the
	 * event via the `eventkoi_checkout_fields` filter are appended as extra
	 * columns; they belong to the order, so every ticket of an order repeats
	 * them.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function export_ticket_attendees( WP_REST_Request $request ) {
		$event_id = absint( $request->get_param( 'event_id' ) );

		$event_post = get_post( $event_id );
		if ( empty( $event_post ) || 'eventkoi_event' !== $event_post->post_type ) {
			return new WP_Error(
				'eventkoi_attendees_invalid_event',
				__( 'Invalid event.', 'eventkoi-lite' ),
				array( 'status' => 404 )
			);
		}

		$attendees = self::get_ticket_attendees( $request );

		if ( is_wp_error( $attendees ) ) {
			return $attendees;
		}

		$rows   = (array) $attendees->get_data();
		$search = (string) $request->get_param( 'search' );

		if ( '' !== $search ) {
			$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );
			$rows   = array_values(
				array_filter(
					$rows,
					static function ( $row ) use ( $needle ) {
						$haystack = trim( ( $row['attendee_name'] ?? '' ) . ' ' . ( $row['attendee_email'] ?? '' ) . ' ' . ( $row['customer_name'] ?? '' ) . ' ' . ( $row['customer_email'] ?? '' ) );
						$haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack ) : strtolower( $haystack );

						return false !== strpos( $haystack, $needle );
					}
				)
			);
		}

		$fields = \EventKoi\Core\Orders::get_checkout_fields( $event_id );

		$headers = array(
			__( 'Attendee name', 'eventkoi-lite' ),
			__( 'Attendee email', 'eventkoi-lite' ),
			__( 'Ticket', 'eventkoi-lite' ),
			__( 'Check-in code', 'eventkoi-lite' ),
			__( 'Checked in', 'eventkoi-lite' ),
			__( 'Buyer name', 'eventkoi-lite' ),
			__( 'Buyer email', 'eventkoi-lite' ),
			__( 'Order ID', 'eventkoi-lite' ),
			__( 'Order status', 'eventkoi-lite' ),
			__( 'Order date', 'eventkoi-lite' ),
		);

		foreach ( $fields as $field ) {
			$headers[] = $field['label'];
		}

		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory handle for CSV generation.
		fputcsv( $handle, $headers, ',', '"', '\\' );

		$field_values_cache = array();

		foreach ( $rows as $row ) {
			$line = array(
				(string) ( $row['attendee_name'] ?? '' ),
				(string) ( $row['attendee_email'] ?? '' ),
				(string) ( $row['ticket_name'] ?? '' ),
				(string) ( $row['checkin_code'] ?? '' ),
				! empty( $row['checked_in'] ) ? __( 'Yes', 'eventkoi-lite' ) : __( 'No', 'eventkoi-lite' ),
				(string) ( $row['customer_name'] ?? '' ),
				(string) ( $row['customer_email'] ?? '' ),
				(string) ( $row['order_id'] ?? '' ),
				(string) ( $row['payment_status'] ?? '' ),
				(string) ( $row['created_at'] ?? '' ),
			);

			if ( $fields ) {
				$order_key = (string) ( $row['order_id'] ?? '' );
				if ( ! isset( $field_values_cache[ $order_key ] ) ) {
					$field_values_cache[ $order_key ] = self::get_order_checkout_field_values( $order_key, $event_id );
				}

				foreach ( $fields as $field ) {
					$line[] = (string) ( $field_values_cache[ $order_key ][ $field['key'] ] ?? '' );
				}
			}

			fputcsv( $handle, array_map( array( __CLASS__, 'escape_csv_formula' ), $line ), ',', '"', '\\' );
		}

		rewind( $handle );
		// The byte order mark tells Excel the file is UTF-8, so accents survive.
		$csv = "\xEF\xBB\xBF" . stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the in-memory temp handle after CSV generation.

		$event_name = eventkoi_event_title_text( $event_id );
		$filename   = sprintf(
			'%1$s-attendees.csv',
			$event_name ? sanitize_title( $event_name ) : 'eventkoi-event-' . $event_id
		);

		$response = new WP_REST_Response( $csv, 200 );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $filename . '"' );

		add_filter(
			'rest_pre_serve_request',
			static function ( $served, $result, $request, $_server ) use ( $csv, $filename ) {
				unset( $result, $_server );

				if ( '/' . EVENTKOI_API . '/tickets/attendees/export' !== $request->get_route() ) {
					return $served;
				}

				nocache_headers();
				header( 'Content-Type: text/csv; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
				echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw CSV payload for file download response.
				return true;
			},
			10,
			4
		);

		return $response;
	}

	/**
	 * Export the Ticket sales list as CSV, including custom checkout fields.
	 *
	 * The admin sends the IDs of the rows it is showing so the file matches
	 * the filtered table. Checkout fields registered for the events in those
	 * orders (via the `eventkoi_checkout_fields` filter) become extra columns,
	 * one per distinct label.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function export_orders( WP_REST_Request $request ) {
		$wanted  = $request->get_param( 'order_ids' );
		$has_ids = is_array( $wanted );
		$wanted  = $has_ids
			? array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $wanted ) ) ) )
			: array();

		$all  = self::get_all_orders( $request );
		$rows = $all instanceof WP_REST_Response ? (array) $all->get_data() : array();

		// An empty list is an empty view, not every order.
		if ( $has_ids ) {
			$lookup = array_flip( $wanted );
			$rows   = array_values(
				array_filter(
					$rows,
					static function ( $row ) use ( $lookup ) {
						return isset( $lookup[ (string) ( $row['order_id'] ?? ( $row['id'] ?? '' ) ) ] );
					}
				)
			);
		}

		// One column per distinct field label across every event in the file;
		// the same label on two events shares a column.
		$field_columns = array();
		$fields_cache  = array();
		foreach ( $rows as $row ) {
			foreach ( (array) ( $row['event_ids'] ?? array() ) as $eid ) {
				$eid = absint( $eid );
				if ( ! isset( $fields_cache[ $eid ] ) ) {
					$fields_cache[ $eid ] = \EventKoi\Core\Orders::get_checkout_fields( $eid );
				}
				foreach ( $fields_cache[ $eid ] as $field ) {
					$field_columns[ (string) $field['label'] ][ $eid ] = (string) $field['key'];
				}
			}
		}

		$headers = array(
			__( 'Order ID', 'eventkoi-lite' ),
			__( 'Event', 'eventkoi-lite' ),
			__( 'Customer name', 'eventkoi-lite' ),
			__( 'Customer email', 'eventkoi-lite' ),
			__( 'Order status', 'eventkoi-lite' ),
			__( 'Quantity', 'eventkoi-lite' ),
			__( 'Amount', 'eventkoi-lite' ),
			__( 'Currency', 'eventkoi-lite' ),
			__( 'Date', 'eventkoi-lite' ),
		);
		foreach ( array_keys( $field_columns ) as $label ) {
			$headers[] = $label;
		}

		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory handle for CSV generation.
		fputcsv( $handle, $headers, ',', '"', '\\' );

		foreach ( $rows as $row ) {
			$order_id  = (string) ( $row['order_id'] ?? ( $row['id'] ?? '' ) );
			$event_ids = array_map( 'absint', (array) ( $row['event_ids'] ?? array() ) );
			$names     = (array) ( $row['event_names'] ?? array() );
			$labels    = array();
			foreach ( $event_ids as $eid ) {
				$labels[] = (string) ( $names[ (string) $eid ] ?? $eid );
			}
			$cents    = (int) round( (float) ( $row['amount_total'] ?? 0 ) );
			$currency = strtoupper( (string) ( $row['currency'] ?? 'usd' ) );

			$line = array(
				$order_id,
				implode( '; ', $labels ),
				(string) ( $row['customer_name'] ?? '' ),
				(string) ( $row['customer_email'] ?? '' ),
				(string) ( $row['payment_status'] ?? ( $row['status'] ?? '' ) ),
				(string) absint( $row['quantity'] ?? 0 ),
				number_format( $cents / 100, 2, '.', '' ),
				$currency,
				(string) ( $row['created_at'] ?? '' ),
			);

			if ( $field_columns ) {
				$values = array();
				foreach ( $event_ids as $eid ) {
					$values[ $eid ] = self::get_order_checkout_field_values( $order_id, $eid );
				}
				foreach ( $field_columns as $keys_by_event ) {
					$cell = '';
					foreach ( $keys_by_event as $eid => $key ) {
						if ( isset( $values[ $eid ][ $key ] ) && '' !== (string) $values[ $eid ][ $key ] ) {
							$cell = (string) $values[ $eid ][ $key ];
							break;
						}
					}
					$line[] = $cell;
				}
			}

			fputcsv( $handle, array_map( array( __CLASS__, 'escape_csv_formula' ), $line ), ',', '"', '\\' );
		}

		rewind( $handle );
		// The byte order mark tells Excel the file is UTF-8, so accents survive.
		$csv = "\xEF\xBB\xBF" . stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the in-memory temp handle after CSV generation.

		$filename = 'eventkoi-orders-' . gmdate( 'Y-m-d' ) . '.csv';
		$response = new WP_REST_Response( $csv, 200 );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $filename . '"' );

		add_filter(
			'rest_pre_serve_request',
			static function ( $served, $result, $request, $_server ) use ( $csv, $filename ) {
				unset( $result, $_server );

				if ( '/' . EVENTKOI_API . '/tickets/orders/export' !== $request->get_route() ) {
					return $served;
				}

				nocache_headers();
				header( 'Content-Type: text/csv; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
				echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw CSV payload for file download response.
				return true;
			},
			10,
			4
		);

		return $response;
	}

	/**
	 * Neutralise spreadsheet formulas in a CSV cell.
	 *
	 * Attendee names and custom checkout field values are supplied by whoever
	 * buys a ticket. Excel and LibreOffice execute any cell that opens with
	 * =, +, -, @ or a control character, so a buyer could otherwise put a
	 * formula in front of an admin downloading the attendee list. Prefixing a
	 * single quote makes the cell literal text.
	 *
	 * @param string $value Cell value.
	 * @return string Safe cell value.
	 */
	private static function escape_csv_formula( $value ) {
		$value = (string) $value;

		if ( '' === $value ) {
			return $value;
		}

		return false !== strpbrk( $value[0], "=+-@\t\r" ) ? "'" . $value : $value;
	}

	/**
	 * Resolve custom checkout field values for a ticket order row.
	 *
	 * Lite sells tickets through WooCommerce, so the values live in order meta.
	 *
	 * @param string $order_id Base order ID (`wc_123`).
	 * @return array Values keyed by field key.
	 */
	private static function get_order_checkout_field_values( $order_id, $event_id = 0 ) {
		$order_id = trim( (string) $order_id );

		if ( '' === $order_id ) {
			return array();
		}

		// Free orders never touch WooCommerce; their values are order notes.
		if ( 0 !== strpos( $order_id, 'wc_' ) ) {
			return \EventKoi\Core\Orders::get_checkout_field_values( absint( $order_id ), $event_id );
		}

		if ( ! function_exists( 'wc_get_order' ) ) {
			return array();
		}

		$wc_order = wc_get_order( absint( substr( $order_id, 3 ) ) );

		if ( ! $wc_order ) {
			return array();
		}

		$values = $wc_order->get_meta( '_eventkoi_checkout_fields' );

		return is_array( $values ) ? $values : array();
	}

	/**
	 * Billing address of a WooCommerce order, in the parts the order screen reads.
	 *
	 * @param string $base_id Base order ID.
	 * @return array|null Address parts, or null when this is not a WooCommerce order.
	 */
	private static function wc_order_address( $base_id ) {
		if ( ! preg_match( '/^wc_(\d+)$/', (string) $base_id, $match ) || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		$order = wc_get_order( (int) $match[1] );
		if ( ! $order ) {
			return null;
		}

		return array(
			'line1'       => (string) $order->get_billing_address_1(),
			'line2'       => (string) $order->get_billing_address_2(),
			'city'        => (string) $order->get_billing_city(),
			'state'       => (string) $order->get_billing_state(),
			'postal_code' => (string) $order->get_billing_postcode(),
			'country'     => (string) $order->get_billing_country(),
		);
	}

	/**
	 * Return local WC ticket orders (order_id starts with 'wc_').
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function get_local_wc_orders( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		global $wpdb;

		if ( ! \EventKoi\Core\WooCommerce_Checkout::is_active() ) {
			return rest_ensure_response( array() );
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$orders = $wpdb->get_results(
			"SELECT * FROM {$table} WHERE order_id LIKE 'wc\\_%' ORDER BY created_at DESC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( ! $orders ) {
			return rest_ensure_response( array() );
		}

		// Group rows by base order ID (e.g. wc_25832) and build order-level records.
		$grouped   = array();
		$event_ids = array(); // Collect unique event IDs to resolve names.
		foreach ( $orders as $row ) {
			// Extract base order_id: "wc_25832:948:CODE" -> "wc_25832".
			$parts   = explode( ':', $row->order_id, 2 );
			$base_id = $parts[0];
			$eid     = absint( $row->event_id ?? 0 );

			if ( $eid ) {
				$event_ids[ $eid ] = true;
			}

			if ( ! isset( $grouped[ $base_id ] ) ) {
				$email      = (string) ( $row->customer_email ?? '' );
				$avatar_url = $email
					? get_avatar_url(
						$email,
						array(
							'size'    => 64,
							'default' => 'identicon',
						)
					)
					: '';

				$grouped[ $base_id ] = array(
					'id'             => $base_id,
					'order_id'       => $base_id,
					'event_ids'      => array(),
					'event_names'    => array(),
					'customer_name'  => (string) ( $row->customer_name ?? '' ),
					'customer_email' => $email,
					'avatar_url'     => esc_url_raw( (string) $avatar_url ),
					'payment_status' => (string) ( $row->payment_status ?? 'pending' ),
					'status'         => (string) ( $row->payment_status ?? 'pending' ),
					'quantity'       => 0,
					'amount_total'   => 0,
					'currency'       => strtolower( (string) ( $row->currency ?? 'usd' ) ),
					'created_at'     => (string) ( $row->created_at ?? '' ),
					'gateway'        => self::detect_local_order_gateway( $base_id ),
					'items'          => array(),
				);
			}

			if ( $eid && ! in_array( $eid, $grouped[ $base_id ]['event_ids'], true ) ) {
				$grouped[ $base_id ]['event_ids'][] = $eid;
			}

			$grouped[ $base_id ]['quantity']     += absint( $row->quantity ?? 1 );
			$grouped[ $base_id ]['amount_total'] += (float) ( $row->total_amount ?? 0 ) * 100;
		}

		// Resolve event names from post titles.
		$name_map = array();
		foreach ( array_keys( $event_ids ) as $eid ) {
			$title = eventkoi_event_title_text( $eid );
			if ( $title ) {
				$name_map[ $eid ] = $title;
			}
		}
		foreach ( $grouped as &$order ) {
			foreach ( $order['event_ids'] as $eid ) {
				if ( isset( $name_map[ $eid ] ) ) {
					$order['event_names'][ (string) $eid ] = $name_map[ $eid ];
				}
			}
			if ( ! empty( $order['event_ids'] ) ) {
				$order['event_id'] = $order['event_ids'][0];
			}
		}
		unset( $order );

		return rest_ensure_response( array_values( $grouped ) );
	}

	/**
	 * Return ticket order stats from the local database.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function get_local_ticket_stats( WP_REST_Request $request ) {
		global $wpdb;

		if ( ! \EventKoi\Core\WooCommerce_Checkout::is_active() ) {
			return rest_ensure_response(
				array(
					'total_orders'   => 0,
					'total_earnings' => 0,
					'tickets_sold'   => 0,
					'refund_amount'  => 0,
				)
			);
		}

		$event_id   = absint( $request->get_param( 'event_id' ) );
		$orders_tbl = $wpdb->prefix . 'eventkoi_ticket_orders';
		$where      = self::build_ticket_orders_where( array( 'event_id' => $event_id ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			"SELECT
				COUNT(DISTINCT SUBSTRING_INDEX(order_id, ':', 1)) AS total_orders,
				COALESCE(SUM(CASE WHEN payment_status IN ('complete','completed','succeeded','partially_refunded') THEN total_amount - refund_amount ELSE 0 END), 0) AS total_earnings,
				COALESCE(SUM(CASE WHEN payment_status IN ('complete','completed','succeeded','partially_refunded') THEN quantity ELSE 0 END), 0) AS tickets_sold,
				COALESCE(SUM(refund_amount), 0) AS refund_amount
			FROM {$orders_tbl} WHERE {$where}"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return rest_ensure_response(
			array(
				'total_orders'   => absint( $row->total_orders ?? 0 ),
				'total_earnings' => (int) round( (float) ( $row->total_earnings ?? 0 ) * 100 ),
				'tickets_sold'   => absint( $row->tickets_sold ?? 0 ),
				'refund_amount'  => (int) round( (float) ( $row->refund_amount ?? 0 ) * 100 ),
			)
		);
	}

	/**
	 * Get ticket stats from local database.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function get_combined_ticket_stats( WP_REST_Request $request ) {
		global $wpdb;

		$event_id = absint( $request->get_param( 'event_id' ) );

		$orders_tbl = $wpdb->prefix . 'eventkoi_ticket_orders';
		$where      = self::build_ticket_orders_where(
			array(
				'event_id' => $event_id,
				'from'     => sanitize_text_field( (string) ( $request->get_param( 'from' ) ?? '' ) ),
				'to'       => sanitize_text_field( (string) ( $request->get_param( 'to' ) ?? '' ) ),
			)
		);

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			"SELECT
				COUNT(DISTINCT SUBSTRING_INDEX(order_id, ':', 1)) AS total_orders,
				COALESCE(SUM(CASE WHEN payment_status IN ('complete','completed','succeeded','partially_refunded') THEN total_amount - refund_amount ELSE 0 END), 0) AS total_earnings,
				COALESCE(SUM(CASE WHEN payment_status IN ('complete','completed','succeeded','partially_refunded') THEN quantity ELSE 0 END), 0) AS tickets_sold,
				COALESCE(SUM(refund_amount), 0) AS refund_amount
			FROM {$orders_tbl} WHERE {$where}"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$total_orders   = absint( $row->total_orders ?? 0 );
		$total_earnings = (int) round( (float) ( $row->total_earnings ?? 0 ) * 100 );
		$tickets_sold   = absint( $row->tickets_sold ?? 0 );
		$refund_amount  = (int) round( (float) ( $row->refund_amount ?? 0 ) * 100 );

		$net_by_currency     = array();
		$refunds_by_currency = array();

		if ( $total_earnings > 0 && function_exists( 'get_woocommerce_currency' ) ) {
			$currency = strtoupper( get_woocommerce_currency() );
			$net_by_currency[ $currency ] = $total_earnings;
		}

		if ( $refund_amount > 0 && function_exists( 'get_woocommerce_currency' ) ) {
			$currency = strtoupper( get_woocommerce_currency() );
			$refunds_by_currency[ $currency ] = $refund_amount;
		}

		return rest_ensure_response(
			array(
				'total_orders'             => $total_orders,
				'total_earnings'           => $total_earnings,
				'tickets_sold'             => $tickets_sold,
				'refund_amount'            => $refund_amount,
				'net_earnings_by_currency' => $net_by_currency,
				'refunds_by_currency'      => $refunds_by_currency,
			)
		);
	}

	/**
	 * Get all orders from local database.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function get_all_orders( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		unset( $request );

		return rest_ensure_response( self::get_grouped_orders() );
	}

	/**
	 * Get one order with its tickets, refunds, payment and notes.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_single_order( WP_REST_Request $request ) {
		$order_id = sanitize_text_field( (string) $request->get_param( 'id' ) );
		if ( '' === $order_id ) {
			return new WP_Error( 'missing_order_id', __( 'Missing order ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$orders = self::get_grouped_orders( $order_id );
		if ( empty( $orders ) ) {
			return new WP_Error( 'order_not_found', __( 'Order not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( self::add_order_details( $orders[0] ) );
	}

	/**
	 * Add what only the order page shows: ticket lines, refunds, payment and notes.
	 *
	 * @param array $order Order from get_grouped_orders().
	 * @return array
	 */
	private static function add_order_details( array $order ) {
		global $wpdb;

		$base_id     = (string) $order['id'];
		$orders_tbl  = $wpdb->prefix . 'eventkoi_ticket_orders';
		$tickets_tbl = $wpdb->prefix . 'eventkoi_tickets';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.ticket_id, o.event_id, o.quantity, o.unit_price, o.total_amount, o.refund_amount, o.updated_at, t.name, t.description
				FROM {$orders_tbl} o LEFT JOIN {$tickets_tbl} t ON t.id = o.ticket_id
				WHERE ( o.order_id = %s OR o.order_id LIKE %s ) AND o.payment_status <> 'hold' ORDER BY o.id ASC",
				$base_id,
				$wpdb->esc_like( $base_id ) . ':%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$wc_match = array();
		$wc_order = false;
		if ( preg_match( '/^wc_(\d+)$/', $base_id, $wc_match ) && function_exists( 'wc_get_order' ) ) {
			$wc_order = wc_get_order( (int) $wc_match[1] );
		}

		// Names as sold, for tickets that were deleted since.
		$sold_names = array();
		if ( $wc_order ) {
			foreach ( (array) $wc_order->get_meta( '_eventkoi_ticket_items' ) as $sold ) {
				if ( is_array( $sold ) && ! empty( $sold['ticket_id'] ) ) {
					$sold_names[ absint( $sold['ticket_id'] ) ] = (string) ( $sold['name'] ?? '' );
				}
			}
		}

		$items    = array();
		$refunded = 0.0;
		$updated  = '';
		foreach ( (array) $rows as $row ) {
			$ticket_id = absint( $row->ticket_id );
			$event_id  = absint( $row->event_id );
			$price     = (int) round( (float) $row->unit_price * 100 );
			$key       = $ticket_id . ':' . $price;
			$name      = (string) ( $row->name ?? '' );

			if ( ! isset( $items[ $key ] ) ) {
				$items[ $key ] = array(
					'id'          => $key,
					'ticket_id'   => $ticket_id,
					'ticket_name' => '' !== $name ? $name : ( $sold_names[ $ticket_id ] ?? '' ),
					'description' => (string) ( $row->description ?? '' ),
					'event_id'    => $event_id,
					'event_title' => (string) ( $order['event_names'][ (string) $event_id ] ?? '' ),
					'quantity'    => 0,
					'price'       => $price,
				);
			}

			$items[ $key ]['quantity'] += max( 1, absint( $row->quantity ) );
			$refunded                  += (float) $row->refund_amount;
			$updated                    = max( $updated, (string) $row->updated_at );
		}

		$order['items']           = array_values( $items );
		$order['refund_amount']   = (int) round( $refunded * 100 );
		$order['last_modified']   = '' !== $updated ? str_replace( ' ', 'T', $updated ) . 'Z' : '';
		$order['notes']           = array();
		$order['notes_supported'] = false;

		if ( $wc_order ) {
			$modified = $wc_order->get_date_modified();
			$user     = $wc_order->get_customer_id() ? get_user_by( 'id', $wc_order->get_customer_id() ) : false;
			$total    = (float) $wc_order->get_total();

			if ( $total > 0 ) {
				$order['amount_total'] = (int) round( $total * 100 );
			}
			if ( $modified ) {
				$order['last_modified'] = gmdate( 'Y-m-d\TH:i:s\Z', $modified->getTimestamp() );
			}
			$order['refund_amount']       = (int) round( (float) $wc_order->get_total_refunded() * 100 );
			$order['payment_method_type'] = (string) $wc_order->get_payment_method();
			$order['ip_address']          = (string) $wc_order->get_customer_ip_address();
			$order['wp_user_id']          = $user ? $user->ID : 0;
			$order['wp_user_label']       = $user ? $user->user_login : '';
			$order['notes']               = \EventKoi\Core\Ticket_Order_Sync::get_wc_order_notes_payload( $wc_order->get_id() );
			$order['notes_supported']     = true;
		} elseif ( ctype_digit( $base_id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$notes = $wpdb->get_results( $wpdb->prepare( "SELECT id, note_key, note_value, type, created FROM {$wpdb->prefix}eventkoi_order_notes WHERE order_id = %d ORDER BY created ASC, id ASC", (int) $base_id ) );
			foreach ( (array) $notes as $note ) {
				$order['notes'][] = array(
					'id'         => absint( $note->id ),
					'note_key'   => (string) $note->note_key,
					'note_value' => (string) $note->note_value,
					'type'       => (string) $note->type,
					'created'    => gmdate( 'Y-m-d\TH:i:s\Z', absint( $note->created ) ),
				);
			}
			$order['notes_supported'] = true;
		}

		return $order;
	}

	/**
	 * Group the local ticket rows into orders.
	 *
	 * @param string $order_id Optional base order ID to load only that order.
	 * @return array[]
	 */
	private static function get_grouped_orders( $order_id = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		self::cleanup_expired_holds();

		$where = self::build_ticket_orders_where(
			array(
				'include_archived' => true,
				'order_id'         => $order_id,
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wc_rows = $wpdb->get_results(
			"SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		$result = array();

		if ( $wc_rows ) {
			$grouped   = array();
			$event_ids = array();
			foreach ( $wc_rows as $row ) {
				$parts   = explode( ':', $row->order_id, 2 );
				$base_id = $parts[0];
				$eid     = absint( $row->event_id ?? 0 );

				if ( $eid ) {
					$event_ids[ $eid ] = true;
				}

				if ( ! isset( $grouped[ $base_id ] ) ) {
					$grouped[ $base_id ] = array(
						'id'                    => $base_id,
						'order_id'              => $base_id,
						'event_ids'             => array(),
						'event_names'           => array(),
						'customer_name'         => (string) ( $row->customer_name ?? '' ),
						'customer_email'        => (string) ( $row->customer_email ?? '' ),
						'customer_address'      => self::wc_order_address( $base_id ),
						'payment_status'        => 'pending',
						'status'                => 'pending',
						'is_archived'           => false,
						'quantity'              => 0,
						'amount_total'          => 0,
						'currency'              => strtolower( (string) ( $row->currency ?? 'usd' ) ),
						'created_at'            => (string) ( $row->created_at ?? '' ),
						'gateway'               => self::detect_local_order_gateway( $base_id ),
						'items'                 => array(),
						'_completed_count'      => 0,
						'_refunded_count'       => 0,
						'_partial_refund_count' => 0,
						'_archived_count'       => 0,
						'_total_count'          => 0,
					);
				}

				if ( $eid && ! in_array( $eid, $grouped[ $base_id ]['event_ids'], true ) ) {
					$grouped[ $base_id ]['event_ids'][] = $eid;
				}

				++$grouped[ $base_id ]['_total_count'];
				$row_status       = (string) ( $row->payment_status ?? '' );
				$effective_status = ( 'archived' === $row_status )
					? (string) ( $row->archived_prev_status ?? '' )
					: $row_status;
				if ( 'archived' === $row_status ) {
					++$grouped[ $base_id ]['_archived_count'];
				}
				if ( 'refunded' === $effective_status ) {
					++$grouped[ $base_id ]['_refunded_count'];
				} elseif ( 'partially_refunded' === $effective_status ) {
					++$grouped[ $base_id ]['_partial_refund_count'];
				} elseif ( 'completed' === $effective_status || 'complete' === $effective_status || 'paid' === $effective_status ) {
					++$grouped[ $base_id ]['_completed_count'];
				}

				$grouped[ $base_id ]['quantity']     += absint( $row->quantity ?? 1 );
				$grouped[ $base_id ]['amount_total'] += (float) ( $row->total_amount ?? 0 ) * 100;
			}

			$local_ids = array_values( array_filter( array_map( 'absint', array_filter( array_keys( $grouped ), 'is_numeric' ) ) ) );
			if ( ! empty( $local_ids ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $local_ids ), '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$address_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, billing_address FROM {$wpdb->prefix}eventkoi_orders WHERE id IN ({$placeholders})", $local_ids ) );
				foreach ( (array) $address_rows as $address_row ) {
					$decoded = json_decode( (string) $address_row->billing_address, true );
					if ( is_array( $decoded ) && isset( $grouped[ (string) $address_row->id ] ) ) {
						$grouped[ (string) $address_row->id ]['customer_address'] = $decoded;
					}
				}
			}

			// Derive aggregate status from per-seat row mix.
			foreach ( $grouped as &$entry ) {
				$completed = (int) ( $entry['_completed_count'] ?? 0 );
				$refunded  = (int) ( $entry['_refunded_count'] ?? 0 );
				$partial   = (int) ( $entry['_partial_refund_count'] ?? 0 );
				$archived  = (int) ( $entry['_archived_count'] ?? 0 );
				$total     = (int) ( $entry['_total_count'] ?? 0 );
				if ( $partial > 0 || ( $refunded > 0 && $completed > 0 ) ) {
					$entry['payment_status'] = 'partially_refunded';
					$entry['status']         = 'partially_refunded';
				} elseif ( $refunded > 0 ) {
					$entry['payment_status'] = 'refunded';
					$entry['status']         = 'refunded';
				} elseif ( $completed > 0 ) {
					$entry['payment_status'] = 'complete';
					$entry['status']         = 'complete';
				}
				if ( $total > 0 && $archived === $total ) {
					$entry['is_archived'] = true;
				}
				unset( $entry['_completed_count'], $entry['_refunded_count'], $entry['_partial_refund_count'], $entry['_archived_count'], $entry['_total_count'] );
			}
			unset( $entry );

			// Resolve event names.
			$name_map = array();
			foreach ( array_keys( $event_ids ) as $eid ) {
				$title = eventkoi_event_title_text( $eid );
				if ( $title ) {
					$name_map[ $eid ] = $title;
				}
			}
			foreach ( $grouped as &$order ) {
				foreach ( $order['event_ids'] as $eid ) {
					if ( isset( $name_map[ $eid ] ) ) {
						$order['event_names'][ (string) $eid ] = $name_map[ $eid ];
					}
				}
				if ( ! empty( $order['event_ids'] ) ) {
					$order['event_id']        = $order['event_ids'][0];
					$order['checkout_fields'] = \EventKoi\Core\Order_Customer::checkout_fields( (string) $order['id'], (int) $order['event_id'] );
				}
			}
			unset( $order );

			$result = array_values( $grouped );
		}

		return $result;
	}

	/**
	 * Get tickets for an event.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_tickets( WP_REST_Request $request ) {
		global $wpdb;

		$event_id = absint( $request->get_param( 'event_id' ) );

		if ( ! $event_id ) {
			return new WP_Error( 'invalid_event_id', __( 'Invalid event ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		if ( ! \EventKoi\API\Event::user_can_edit_event( $event_id ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to edit this event.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		$table_name = $wpdb->prefix . 'eventkoi_tickets';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$tickets = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE event_id = %d ORDER BY sort_order ASC, created_at ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event_id
			)
		);

		if ( null === $tickets ) {
			return new WP_Error( 'database_error', __( 'Database error occurred.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$global_currency = self::get_global_currency();
		$tickets         = array_map(
			static function ( $ticket ) use ( $global_currency ) {
				if ( ! is_object( $ticket ) ) {
					return $ticket;
				}
				$ticket->currency = $global_currency;
				return $ticket;
			},
			(array) $tickets
		);

		return new WP_REST_Response(
			array(
				'success' => true,
				'tickets' => $tickets,
			),
			200
		);
	}

	/**
	 * Build the public event context needed by the ticket widget.
	 *
	 * @param int $event_id Event ID.
	 * @return array
	 */
	private static function get_public_event_payload( $event_id ) {
		$meta = Event::get_meta();

		$keys    = array(
			'id',
			'title',
			'date_type',
			'standard_type',
			'timezone',
			'timezone_display',
			'tbc',
			'tbc_note',
			'start_date',
			'end_date',
			'event_days',
			'recurrence_rules',
			'rulesummary',
			'location_line',
			'locations',
			'type',
			'url',
		);
		$payload = array();

		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $meta ) ) {
				$payload[ $key ] = $meta[ $key ];
			}
		}

		$payload['id']    = absint( $event_id );
		$payload['title'] = eventkoi_event_title_text( $event_id );

		$payload['is_package'] = Event::is_package();

		if ( empty( $payload['timezone'] ) ) {
			$payload['timezone'] = wp_timezone_string() ? wp_timezone_string() : 'UTC';
		}

		return $payload;
	}

	/**
	 * Resolve the gateway label for a grouped local order base ID.
	 *
	 * WooCommerce orders use a wc_ prefix and manual attendees a manual_
	 * prefix; free checkout stores seats under the numeric local order ID.
	 *
	 * @param string $base_id Base order ID from the ticket_orders composite key.
	 * @return string
	 */
	private static function detect_local_order_gateway( $base_id ) {
		$base_id = (string) $base_id;

		if ( 0 === strpos( $base_id, 'manual_' ) ) {
			return 'manual';
		}

		if ( 0 === strpos( $base_id, 'free_' ) || ctype_digit( $base_id ) ) {
			return 'free';
		}

		return 'woocommerce';
	}

	/**
	 * Complete a free (zero-total) checkout without a payment gateway.
	 *
	 * Creates the order record, per-seat ticket rows with check-in codes,
	 * terms/checkout-field notes, and the buyer + admin confirmation emails,
	 * so free tickets work without WooCommerce. Inventory holds created by
	 * the checkout endpoint are released once the seats are recorded.
	 *
	 * @param array $args Order args: event_id, instance_ts, email, customer_name, currency, items, hold_id, metadata, checkout_fields, terms_consent.
	 * @return array|WP_Error Array with order_id and checkout_id on success.
	 */
	private static function complete_free_order( $args ) {
		$event_id        = absint( $args['event_id'] ?? 0 );
		$instance_ts     = absint( $args['instance_ts'] ?? 0 );
		$customer_email  = sanitize_email( (string) ( $args['email'] ?? '' ) );
		$customer_name   = sanitize_text_field( (string) ( $args['customer_name'] ?? '' ) );
		$currency        = strtoupper( sanitize_text_field( (string) ( $args['currency'] ?? 'USD' ) ) );
		$items           = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
		$hold_id         = sanitize_text_field( (string) ( $args['hold_id'] ?? '' ) );
		$metadata        = isset( $args['metadata'] ) && is_array( $args['metadata'] ) ? $args['metadata'] : array();
		$checkout_fields = isset( $args['checkout_fields'] ) && is_array( $args['checkout_fields'] ) ? $args['checkout_fields'] : array();
		$terms_consent   = isset( $args['terms_consent'] ) && is_array( $args['terms_consent'] ) ? $args['terms_consent'] : null;

		if ( ! $event_id || empty( $items ) ) {
			return new WP_Error( 'invalid_free_order', __( 'Invalid checkout total.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$checkout_id    = 'free_' . str_replace( '-', '', wp_generate_uuid4() );
		$now            = time();
		$total_quantity = 0;
		$primary_ticket = 0;

		foreach ( $items as $item ) {
			$total_quantity += max( 1, absint( $item['quantity'] ?? 1 ) );
			if ( 0 === $primary_ticket ) {
				$primary_ticket = absint( $item['ticket_id'] ?? 0 );
			}
		}

		\EKLIB\StellarWP\DB\DB::table( 'eventkoi_orders' )->upsert(
			array(
				'checkout_id'    => $checkout_id,
				'ticket_id'      => $primary_ticket,
				'quantity'       => $total_quantity,
				'subtotal'       => 0,
				'total'          => 0,
				'item_price'     => 0,
				'currency'       => strtolower( $currency ),
				'payment_status' => 'complete',
				'status'         => 'complete',
				'created'        => $now,
				'expires'        => $now,
				'last_updated'   => $now,
				'live'           => eventkoi_live_mode_enabled() ? 1 : 0,
				'billing_name'   => $customer_name,
				'billing_email'  => $customer_email,
				'gateway'        => 'free',
			),
			array( 'checkout_id' )
		);

		$order_row = \EKLIB\StellarWP\DB\DB::table( 'eventkoi_orders' )->where( 'checkout_id', $checkout_id )->get();

		if ( ! $order_row || empty( $order_row->id ) ) {
			return new WP_Error( 'free_order_failed', __( 'The order could not be created.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$order_id = absint( $order_row->id );
		$orders   = new \EventKoi\Core\Orders();

		// Terms consent snapshot + custom checkout field values as order notes.
		if ( $terms_consent ) {
			$consent_parts = array();
			if ( '' !== trim( (string) ( $terms_consent['terms_text'] ?? '' ) ) ) {
				$consent_parts[] = wp_strip_all_tags( (string) $terms_consent['terms_text'] );
			}
			foreach ( (array) ( $terms_consent['agreements'] ?? array() ) as $agreement_text ) {
				$consent_parts[] = wp_strip_all_tags( (string) $agreement_text );
			}
			$orders->add_note(
				$order_id,
				'terms_consent',
				sprintf(
					/* translators: 1: acceptance date/time, 2: the terms text the customer accepted. */
					__( 'Accepted at %1$s. Terms: %2$s', 'eventkoi-lite' ),
					wp_date( 'Y-m-d H:i:s T', (int) ( $terms_consent['accepted_at'] ?? $now ) ),
					implode( ' | ', $consent_parts )
				),
				'user'
			);
		}

		if ( $checkout_fields ) {
			$definitions = array();
			foreach ( \EventKoi\Core\Orders::get_checkout_fields( $event_id ) as $field ) {
				$definitions[ $field['key'] ] = $field;
			}
			foreach ( $checkout_fields as $key => $value ) {
				$label = $definitions[ $key ]['label'] ?? $key;
				$orders->add_note( $order_id, 'checkout_field', $label . ': ' . $value, 'user' );
			}

			// The per-field notes are what the order timeline shows; keep a
			// machine-readable copy so exports can resolve values by key.
			$orders->add_note( $order_id, 'checkout_fields', $checkout_fields, 'system' );
		}

		// Per-seat check-in codes, same alphabet and length as the paid flow.
		$code_alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$generate_code = static function () use ( $code_alphabet ) {
			$code  = '';
			$bytes = random_bytes( 12 );
			for ( $i = 0; $i < 12; $i++ ) {
				$code .= $code_alphabet[ ord( $bytes[ $i ] ) % strlen( $code_alphabet ) ];
			}
			return $code;
		};

		$master_checkin_code = $generate_code();
		$order_items         = array();
		$total_seats         = 0;
		$last_seat_code      = '';

		foreach ( $items as $item ) {
			$quantity     = max( 1, absint( $item['quantity'] ?? 1 ) );
			$ticket_codes = array();
			for ( $i = 0; $i < $quantity; $i++ ) {
				$ticket_codes[] = $generate_code();
			}

			$total_seats   += $quantity;
			$last_seat_code = end( $ticket_codes );

			$order_items[] = array(
				'ticket_id'    => absint( $item['ticket_id'] ?? 0 ),
				'ticket_name'  => sanitize_text_field( (string) ( $item['name'] ?? '' ) ),
				'name'         => sanitize_text_field( (string) ( $item['name'] ?? '' ) ),
				'description'  => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
				'quantity'     => $quantity,
				'price'        => 0,
				'unit_amount'  => 0,
				'ticket_codes' => $ticket_codes,
				'codes'        => $ticket_codes,
			);
		}

		// Single-seat orders: collapse master code into the per-seat code so the
		// emailed QR and the admin attendees row show the same value.
		if ( 1 === $total_seats && '' !== $last_seat_code ) {
			$master_checkin_code = $last_seat_code;
		}

		$local_order = array(
			'order_id'       => (string) $order_id,
			'customer_name'  => $customer_name,
			'customer_email' => $customer_email,
			'status'         => 'completed',
			'payment_status' => 'complete',
			'event_id'       => $event_id,
			'instance_ts'    => $instance_ts,
			'currency'       => $currency,
			'hold_id'        => $hold_id,
			'items'          => $order_items,
			'metadata'       => $metadata,
		);

		\EventKoi\Core\Ticket_Order_Sync::sync_order_to_local( $local_order );

		// The seats are recorded as sold, so the checkout hold can go.
		if ( '' !== $hold_id ) {
			self::release_inventory_holds( $hold_id );
		}

		$orders->add_note( $order_id, 'order_completed' );
		$orders->add_note( $order_id, 'master_checkin_code', $master_checkin_code );

		$email_order = array_merge(
			$local_order,
			array(
				'id'                  => $checkout_id,
				'display_id'          => $order_id,
				'master_checkin_code' => $master_checkin_code,
				'event_instance_ts'   => $instance_ts,
				'terms_consent'       => $terms_consent,
			)
		);

		\EventKoi\Core\Ticket_Emails::send_for_order_public( $email_order );
		\EventKoi\Core\Ticket_Emails::send_admin_sale_notification( $email_order );

		self::ensure_buyer_account( $event_id, $metadata['wp_user_id'] ?? 0, $customer_email, $metadata['first_name'] ?? '', $metadata['last_name'] ?? '' );

		self::invalidate_order_caches( $event_id );

		return array(
			'order_id'    => $order_id,
			'checkout_id' => $checkout_id,
		);
	}

	/**
	 * Manually add an attendee: create a free, complete order for a ticket type.
	 *
	 * Lets an admin put someone on the attendee list without checkout (ticket
	 * transfers, competition winners). Availability is validated through the
	 * same logic the storefront uses, so a manual attendee can never oversell.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_manual_attendee( WP_REST_Request $request ) {
		$event_id    = absint( $request->get_param( 'event_id' ) );
		$ticket_id   = absint( $request->get_param( 'ticket_id' ) );
		$name        = sanitize_text_field( (string) $request->get_param( 'name' ) );
		$email       = sanitize_email( (string) $request->get_param( 'email' ) );
		$quantity    = absint( $request->get_param( 'quantity' ) );
		$quantity    = max( 1, min( $quantity ? $quantity : 1, 100 ) );
		$instance_ts = absint( $request->get_param( 'instance_ts' ) );
		$send_email  = filter_var( $request->get_param( 'send_email' ), FILTER_VALIDATE_BOOLEAN );

		if ( '' === $name ) {
			return new WP_Error( 'missing_name', __( 'An attendee name is required.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$raw_email = trim( (string) $request->get_param( 'email' ) );
		if ( '' !== $raw_email && '' === $email ) {
			return new WP_Error( 'invalid_email', __( 'The email address is not valid.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$event_post = get_post( $event_id );
		if ( ! $event_post || 'eventkoi_event' !== $event_post->post_type ) {
			return new WP_Error( 'invalid_event', __( 'Invalid event.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		// Validate the ticket and its availability through the storefront view,
		// so remaining counts, holds, and the per-event cap all apply here too.
		$public_request = new WP_REST_Request( 'GET', '/eventkoi/v1/events/' . $event_id . '/tickets/public' );
		$public_request->set_param( 'event_id', $event_id );
		if ( $instance_ts > 0 ) {
			$public_request->set_param( 'instance_ts', $instance_ts );
		}

		$public = self::get_public_tickets( $public_request );
		if ( is_wp_error( $public ) ) {
			return $public;
		}

		$payload = $public->get_data();
		$ticket  = null;
		foreach ( (array) ( $payload['tickets'] ?? array() ) as $entry ) {
			if ( absint( $entry['id'] ?? 0 ) === $ticket_id ) {
				$ticket = $entry;
				break;
			}
		}

		if ( null === $ticket ) {
			return new WP_Error( 'invalid_ticket', __( 'This ticket type does not belong to the selected event.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		$remaining = $ticket['remaining'] ?? null;
		if ( null !== $remaining && $quantity > (int) $remaining ) {
			return new WP_Error(
				'insufficient_capacity',
				sprintf(
					/* translators: %d: number of seats left. */
					_n( 'Only %d seat is left for this ticket type.', 'Only %d seats are left for this ticket type.', (int) $remaining, 'eventkoi-lite' ),
					(int) $remaining
				),
				array( 'status' => 400 )
			);
		}

		$result = \EventKoi\Core\Ticket_Order_Sync::create_manual_order(
			$event_id,
			$ticket_id,
			$name,
			$email,
			$quantity,
			self::get_global_currency(),
			$instance_ts
		);

		if ( empty( $result['rows'] ) ) {
			return new WP_Error( 'insert_failed', __( 'The attendee could not be added.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		// Optional: email the purchase confirmation (with the QR check-in code)
		// the same way a checkout would. Needs an address to send to.
		$email_requested = $send_email && '' !== $email;
		$email_sent      = $email_requested
			? \EventKoi\Core\Ticket_Emails::send_for_order_id( (string) $result['order_id'] )
			: false;

		return new WP_REST_Response(
			array(
				'success'         => true,
				'order_id'        => (string) $result['order_id'],
				'quantity'        => (int) $result['rows'],
				'email_requested' => $email_requested,
				'email_sent'      => (bool) $email_sent,
			),
			200
		);
	}

	/**
	 * Get public ticket data for an event.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_public_tickets( WP_REST_Request $request ) {
		global $wpdb;

		self::read_own_hold( $request );

		if ( function_exists( 'eventkoi_is_tickets_feature_enabled' ) && ! eventkoi_is_tickets_feature_enabled() ) {
			return new WP_REST_Response(
				array(
					'success'         => true,
					'attendance_mode' => 'none',
					'tickets_enabled' => false,
					'tickets'         => array(),
				),
				200
			);
		}

		$event_id    = absint( $request->get_param( 'event_id' ) );
		$instance_ts = absint( $request->get_param( 'instance_ts' ) );

		if ( ! $event_id ) {
			return new WP_Error( 'invalid_event_id', __( 'Invalid event ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$event_post = get_post( $event_id );
		if ( ! $event_post || 'eventkoi_event' !== $event_post->post_type ) {
			return new WP_Error( 'invalid_event', __( 'Invalid event.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		if (
			( 'publish' !== $event_post->post_status || post_password_required( $event_post ) )
			&& ! current_user_can( 'edit_post', $event_id )
		) {
			return new WP_Error( 'invalid_event', __( 'Invalid event.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		$event = new Event( $event_id );

		// Check if event has already ended.
		// For recurring events, use the instance timestamp if provided.
		if ( $instance_ts > 0 ) {
			$event_bound_ts = $instance_ts;
		} else {
			$event_end_ts   = absint( get_post_meta( $event_id, 'end_timestamp', true ) );
			$event_start_ts = absint( get_post_meta( $event_id, 'start_timestamp', true ) );
			$event_bound_ts = $event_end_ts ? $event_end_ts : $event_start_ts;
		}
		$event_ended = ( $event_bound_ts > 0 && $event_bound_ts < time() );

		$event_status = get_post_meta( $event_id, 'status', true );
		if ( 'completed' === $event_status || 'cancelled' === $event_status ) {
			$event_ended = true;
		}

		$table_name = $wpdb->prefix . 'eventkoi_tickets';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE event_id = %d AND status = %s ORDER BY sort_order ASC, created_at ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event_id,
				'active'
			)
		);

		if ( null === $rows ) {
			return new WP_Error( 'database_error', __( 'Database error occurred.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$ticket_sales    = self::get_remote_ticket_sales( $event_id );
		$now             = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->getTimestamp();
		$tickets         = array();
		$global_currency = self::get_global_currency();

		// Per-event total capacity (venue cap). null = unlimited. The storefront
		// uses this to cap the combined quantity across all ticket types.
		$event_capacity  = (int) $event::get_tickets_event_capacity();
		$event_remaining = $event_capacity > 0
			? max( $event_capacity - self::get_event_committed_quantity( $event_id, $instance_ts ), 0 )
			: null;

		foreach ( $rows as $ticket ) {
			$sale_start_ts = ! empty( $ticket->sale_start ) ? strtotime( $ticket->sale_start ) : 0;
			$sale_end_ts   = ! empty( $ticket->sale_end ) ? strtotime( $ticket->sale_end ) : 0;

			$is_on_sale = true;
			if ( $sale_start_ts && $now < $sale_start_ts ) {
				$is_on_sale = false;
			}
			if ( $sale_end_ts && $now > $sale_end_ts ) {
				$is_on_sale = false;
			}

			$quantity_available = isset( $ticket->quantity_available ) ? absint( $ticket->quantity_available ) : null;
			if ( null === $ticket->quantity_available ) {
				$quantity_available = null;
			}

			$local_sold    = isset( $ticket->quantity_sold ) ? absint( $ticket->quantity_sold ) : 0;
			$remote_sold   = isset( $ticket_sales[ (int) $ticket->id ] ) ? absint( $ticket_sales[ (int) $ticket->id ] ) : 0;
			$quantity_sold = max( $local_sold, $remote_sold );
			$remaining     = null;
			if ( null !== $quantity_available ) {
				$held_qty  = self::get_held_quantity( $event_id, (int) $ticket->id );
				$remaining = max( $quantity_available - $quantity_sold - $held_qty, 0 );
			}

			// A single type can never sell more than the event's shared capacity
			// still allows, so clamp the displayed per-type count to what remains
			// overall (and cap an otherwise-unlimited type to it as well).
			// Checkout enforces the same event cap server-side.
			if ( null !== $event_remaining ) {
				$remaining = ( null === $remaining )
					? $event_remaining
					: min( $remaining, $event_remaining );
			}

			$tickets[] = array(
				'id'                 => (int) $ticket->id,
				'name'               => sanitize_text_field( $ticket->name ),
				'description'        => wp_kses_post( $ticket->description ?? '' ),
				'price'              => (float) $ticket->price,
				'currency'           => $global_currency,
				'quantity_available' => $quantity_available,
				'quantity_sold'      => $quantity_sold,
				'remaining'          => $remaining,
				'max_per_order'      => isset( $ticket->max_per_order ) ? absint( $ticket->max_per_order ) : null,
				'sale_start'         => ! empty( $ticket->sale_start ) ? $ticket->sale_start : null,
				'sale_end'           => ! empty( $ticket->sale_end ) ? $ticket->sale_end : null,
				'is_on_sale'         => $is_on_sale,
				'terms_conditions'   => wp_kses_post( $ticket->terms_conditions ?? '' ),
			);
		}

		return new WP_REST_Response(
			array(
				'success'                     => true,
				'event_id'                    => $event_id,
				'event_title'                 => eventkoi_event_title_text( $event_id ),
				'event'                       => self::get_public_event_payload( $event_id ),
				'attendance_mode'             => $event::get_attendance_mode(),
				'tickets_enabled'             => $event::get_tickets_enabled(),
				'tickets_auto_create_account' => $event::get_tickets_auto_create_account(),
				'tickets_show_remaining'      => $event::get_tickets_show_remaining(),
				'tickets_show_unavailable'    => $event::get_tickets_show_unavailable(),
				'tickets_show_sold_out'       => $event::get_tickets_show_sold_out(),
				'tickets_show_upcoming'       => $event::get_tickets_show_upcoming(),
				'tickets_show_ended'          => $event::get_tickets_show_ended(),
				'tickets_terms_conditions'    => wp_kses_post( $event::get_tickets_terms_conditions() ),
				'tickets_terms_conditions_required' => $event::get_tickets_terms_conditions_required(),
				'tickets_agreements'          => $event::get_tickets_agreements(),
				'tickets_event_capacity'      => $event_capacity,
				'tickets_event_remaining'     => $event_remaining,
				'tickets_display_mode'        => $event::get_tickets_display_mode(),
				'tickets_attendee_details'    => $event::get_tickets_attendee_details(),
				'tickets_attendee_email_required' => $event::get_tickets_attendee_email_required(),
				'event_ended'                 => $event_ended,
				'tickets'                     => $tickets,
			),
			200
		);
	}

	/**
	 * Get sold quantity per ticket from local paid order rows.
	 *
	 * @param int $event_id Event ID.
	 * @return array<int,int>
	 */
	private static function get_remote_ticket_sales( $event_id ) {
		global $wpdb;

		$event_id = absint( $event_id );
		if ( $event_id <= 0 ) {
			return array();
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ticket_id, SUM(quantity) AS quantity_sold FROM {$table} WHERE event_id = %d AND payment_status IN ('complete','completed','succeeded','paid','partially_refunded') GROUP BY ticket_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event_id
			)
		);

		$mapped = array();
		if ( $rows ) {
			foreach ( $rows as $row ) {
				$tid = absint( $row->ticket_id ?? 0 );
				if ( $tid > 0 ) {
					$mapped[ $tid ] = absint( $row->quantity_sold ?? 0 );
				}
			}
		}

		return $mapped;
	}

	/**
	 * Create a Stripe hosted checkout session for ticket purchases.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_checkout_session( WP_REST_Request $request ) {
		if ( function_exists( 'eventkoi_is_tickets_feature_enabled' ) && ! eventkoi_is_tickets_feature_enabled() ) {
			return new WP_Error( 'tickets_disabled', __( 'Tickets are not enabled.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		global $wpdb;

		self::read_own_hold( $request );

		$event_id            = absint( $request->get_param( 'event_id' ) );
		$instance_ts         = absint( $request->get_param( 'instance_ts' ) );
		$return_url          = esc_url_raw( (string) $request->get_param( 'return_url' ) );
		$checkout_note       = sanitize_text_field( wp_strip_all_tags( (string) $request->get_param( 'checkout_note' ) ) );
		$checkout_attempt_id = sanitize_text_field( (string) $request->get_param( 'checkout_attempt_id' ) );
		$email               = sanitize_email( (string) $request->get_param( 'email' ) );
		$first_name          = sanitize_text_field( (string) $request->get_param( 'first_name' ) );
		$last_name           = sanitize_text_field( (string) $request->get_param( 'last_name' ) );
		// Never take the user ID from the request: anyone could tie the order to
		// someone else's account. Guests are matched by email below.
		$wp_user_id          = absint( get_current_user_id() );
		$items_raw           = $request->get_param( 'items' );

		if ( ! $event_id ) {
			return new WP_Error( 'invalid_event_id', __( 'Invalid event ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$event_post = get_post( $event_id );
			if ( ! ( $event_post instanceof \WP_Post ) || 'eventkoi_event' !== $event_post->post_type ) {
				return new WP_Error( 'invalid_event', __( 'Invalid event.', 'eventkoi-lite' ), array( 'status' => 404 ) );
			}

		// Same rule as the public ticket list: no sales for an event the visitor can't open.
		if (
			( 'publish' !== $event_post->post_status || post_password_required( $event_post ) )
			&& ! current_user_can( 'edit_post', $event_id )
		) {
			return new WP_Error( 'invalid_event', __( 'Invalid event.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		$checkout_fields = \EventKoi\Core\Orders::sanitize_checkout_field_values(
			$request->get_param( 'fields' ),
			$event_id
		);
		if ( is_wp_error( $checkout_fields ) ) {
			return $checkout_fields;
		}

			$event = new Event( $event_id );

		// The owner may have switched the event to RSVP or to no attendance
		// while someone still had the ticket form open.
		if ( 'tickets' !== $event::get_attendance_mode() ) {
			return new WP_Error( 'tickets_disabled', __( 'Tickets are not enabled.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

			// Block purchases for completed, cancelled, or past events.
			$event_status = get_post_meta( $event_id, 'status', true );
		if ( 'completed' === $event_status || 'cancelled' === $event_status ) {
			return new WP_Error( 'event_ended', __( 'This event has ended and is no longer accepting ticket purchases.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$instance_ts = self::checkout_date_of_event( $event_id, $instance_ts );
		if ( is_wp_error( $instance_ts ) ) {
			return $instance_ts;
		}

		// For recurring events, use the instance timestamp if provided.
		if ( $instance_ts > 0 ) {
			$event_bound_ts = $instance_ts;
		} else {
			$event_end_ts   = absint( get_post_meta( $event_id, 'end_timestamp', true ) );
			$event_start_ts = absint( get_post_meta( $event_id, 'start_timestamp', true ) );
			$event_bound_ts = $event_end_ts ? $event_end_ts : $event_start_ts;
		}
		if ( $event_bound_ts > 0 && $event_bound_ts < time() ) {
			return new WP_Error( 'event_ended', __( 'This event has ended and is no longer accepting ticket purchases.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		// Enforce ticket terms agreement when the event requires it. The frontend
		// also gates this, but the server must reject direct API calls.
		if (
			$event::get_tickets_terms_conditions_required()
			&& '' !== trim( (string) $event::get_tickets_terms_conditions() )
			&& ! rest_sanitize_boolean( $request->get_param( 'terms_accepted' ) )
		) {
			return new WP_Error( 'terms_not_accepted', __( 'Please agree to the terms & conditions to continue.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		// Enforce every required agreement checkbox the same way.
		$agreements          = $event::get_tickets_agreements();
		$accepted_agreements = array_map( 'sanitize_key', (array) $request->get_param( 'agreements_accepted' ) );
		foreach ( $agreements as $agreement ) {
			if ( ! empty( $agreement['required'] ) && ! in_array( $agreement['id'], $accepted_agreements, true ) ) {
				return new WP_Error( 'terms_not_accepted', __( 'Please agree to all required terms to continue.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}
		}

		if ( empty( $return_url ) ) {
			$return_url = wp_get_referer();
			$return_url = $return_url ? esc_url_raw( $return_url ) : esc_url_raw( get_permalink( $event_id ) );
		}

		if ( empty( $return_url ) ) {
			$return_url = esc_url_raw( home_url( '/' ) );
		}

		if ( $instance_ts <= 0 ) {
			$instance_ts = absint( $request->get_param( 'event_instance_ts' ) );
		}

		if ( $instance_ts <= 0 ) {
			$instance_ts = self::extract_instance_ts_from_url( $return_url );
		}
		$instance_ts = self::checkout_date_of_event( $event_id, $instance_ts );
		if ( is_wp_error( $instance_ts ) ) {
			return $instance_ts;
		}

		$event_title          = eventkoi_event_title_text( $event_id );
		$event_instance_title = $event_title;
		if ( $instance_ts > 0 && function_exists( 'eventkoi_get_instance_override' ) ) {
			$instance_override = eventkoi_get_instance_override( $event_id, $instance_ts );
			if (
				is_array( $instance_override ) &&
				isset( $instance_override['title'] ) &&
				is_string( $instance_override['title'] ) &&
				'' !== trim( $instance_override['title'] )
			) {
				$event_instance_title = wp_strip_all_tags( $instance_override['title'] );
			}
		}
		$checkout_context_title = $event_instance_title ? $event_instance_title : $event_title;

		if ( empty( $email ) ) {
			$current_user = wp_get_current_user();
			if ( $current_user instanceof \WP_User && ! empty( $current_user->user_email ) ) {
				$email = sanitize_email( $current_user->user_email );
			}
		}
		if ( $wp_user_id <= 0 ) {
			$wp_user_id = get_current_user_id() ? absint( get_current_user_id() ) : 0;
		}
			if ( empty( $email ) ) {
				return new WP_Error( 'invalid_email', __( 'A valid email address is required.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}
			if ( $wp_user_id <= 0 && ! empty( $email ) ) {
				$wp_user_id = self::resolve_checkout_wp_user_id( $email );
			}
		$wp_user_label = '';
		if ( $wp_user_id > 0 ) {
			$wp_user = get_userdata( $wp_user_id );
			if ( $wp_user instanceof \WP_User ) {
				$wp_user_primary_label = $wp_user->user_login ? $wp_user->user_login : $wp_user->display_name;
				$wp_user_label         = sanitize_text_field( (string) $wp_user_primary_label );
			}
		}

		if ( ! is_array( $items_raw ) ) {
			return new WP_Error( 'invalid_items', __( 'Invalid ticket selection.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$sanitized_items = array();
		foreach ( $items_raw as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$ticket_id = absint( $item['ticket_id'] ?? 0 );
			$quantity  = absint( $item['quantity'] ?? 0 );

			if ( $ticket_id < 1 || $quantity < 1 ) {
				continue;
			}

			// One line per ticket, so the limits below see everything asked for.
			$sanitized_items[ $ticket_id ] = array(
				'ticket_id' => $ticket_id,
				'quantity'  => $quantity + ( $sanitized_items[ $ticket_id ]['quantity'] ?? 0 ),
			);
		}
		$sanitized_items = array_values( $sanitized_items );

		if ( empty( $sanitized_items ) ) {
			return new WP_Error( 'empty_items', __( 'Select at least one ticket.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$ticket_ids = array_values( array_unique( array_map( 'absint', wp_list_pluck( $sanitized_items, 'ticket_id' ) ) ) );
		if ( empty( $ticket_ids ) ) {
			return new WP_Error( 'invalid_items', __( 'Invalid ticket selection.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$ticket_table = $wpdb->prefix . 'eventkoi_tickets';
		$placeholders = implode( ', ', array_fill( 0, count( $ticket_ids ), '%d' ) );
		$sql          = "SELECT * FROM {$ticket_table} WHERE event_id = %d AND id IN ({$placeholders}) AND status = %s"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$prepare_args = array_merge( array( $sql, $event_id ), $ticket_ids, array( 'active' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic placeholder list is flattened before prepare().
			$prepared_sql = call_user_func_array( array( $wpdb, 'prepare' ), $prepare_args );

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Statement was prepared above with a dynamic placeholder list.
			$ticket_rows = $wpdb->get_results( $prepared_sql );

		if ( null === $ticket_rows ) {
			return new WP_Error( 'database_error', __( 'Unable to validate tickets.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$tickets_by_id = array();
		foreach ( $ticket_rows as $row ) {
			$tickets_by_id[ (int) $row->id ] = $row;
		}

		$ticket_sales   = self::get_remote_ticket_sales( $event_id );
		$now            = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->getTimestamp();
		$currency       = self::get_global_currency();
		$total_cents    = 0;
		$total_quantity = 0;
		$edge_items     = array();

		foreach ( $sanitized_items as $selected ) {
			$ticket_id = (int) $selected['ticket_id'];
			$quantity  = (int) $selected['quantity'];
			$ticket    = $tickets_by_id[ $ticket_id ] ?? null;

			if ( ! $ticket ) {
				return new WP_Error( 'invalid_ticket', __( 'One or more selected tickets are unavailable.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}

			$sale_start_ts = ! empty( $ticket->sale_start ) ? strtotime( (string) $ticket->sale_start ) : 0;
			$sale_end_ts   = ! empty( $ticket->sale_end ) ? strtotime( (string) $ticket->sale_end ) : 0;

			if ( $sale_start_ts && $now < $sale_start_ts ) {
				return new WP_Error( 'ticket_not_on_sale', __( 'One or more selected tickets are not on sale yet.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}

			if ( $sale_end_ts && $now > $sale_end_ts ) {
				return new WP_Error( 'ticket_sale_ended', __( 'One or more selected tickets are no longer on sale.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}

			$max_per_order = isset( $ticket->max_per_order ) ? absint( $ticket->max_per_order ) : 0;
			if ( $max_per_order > 0 && $quantity > $max_per_order ) {
				return new WP_Error( 'max_per_order_exceeded', __( 'Selected quantity exceeds ticket limits.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}

			if ( null !== $ticket->quantity_available ) {
				$local_sold  = absint( $ticket->quantity_sold );
				$remote_sold = isset( $ticket_sales[ $ticket_id ] ) ? absint( $ticket_sales[ $ticket_id ] ) : 0;
				$sold_qty    = max( $local_sold, $remote_sold );
				$held_qty  = self::get_held_quantity( $event_id, $ticket_id );
				$remaining = max( absint( $ticket->quantity_available ) - $sold_qty - $held_qty, 0 );
				if ( $quantity > $remaining ) {
					return new WP_Error( 'insufficient_quantity', __( 'Not enough tickets remaining for one or more selections.', 'eventkoi-lite' ), array( 'status' => 400 ) );
				}
			}

			$unit_amount_cents = (int) round( (float) $ticket->price * 100 );
			$total_cents      += $unit_amount_cents * $quantity;
			$total_quantity   += $quantity;

			$ticket_name = sanitize_text_field( (string) $ticket->name );

			$edge_items[] = array(
				'ticket_id'          => $ticket_id,
				'name'               => $ticket_name,
				'description'        => sanitize_text_field( wp_strip_all_tags( (string) ( $ticket->description ?? '' ) ) ),
				'quantity'           => $quantity,
				'unit_amount'        => $unit_amount_cents,
				'currency'           => $currency,
				'quantity_available' => ( null !== $ticket->quantity_available ) ? absint( $ticket->quantity_available ) : null,
				'instance_ts'        => $instance_ts,
				'event_id'           => $event_id,
			);
		}

		if ( $total_cents < 0 || $total_quantity <= 0 ) {
			return new WP_Error( 'invalid_total', __( 'Invalid checkout total.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		// Who each ticket is for, when the event asks. Validated against the
		// quantities above so a payload can never name more seats than it buys.
		$email_attendees = rest_sanitize_boolean( $request->get_param( 'email_attendees' ) );
		$attendees       = \EventKoi\Core\Attendees::sanitize_checkout_attendees(
			$request->get_param( 'attendees' ),
			$sanitized_items,
			$event::get_tickets_attendee_details(),
			$email_attendees,
			$event::get_tickets_attendee_email_required()
		);
		if ( is_wp_error( $attendees ) ) {
			return $attendees;
		}
		if ( empty( $attendees ) ) {
			$email_attendees = false;
		}

		// Enforce the per-event total ticket capacity (venue cap) across all ticket
		// types, on top of each ticket's own availability validated above.
		$event_capacity = (int) $event::get_tickets_event_capacity();
		if ( $event_capacity > 0 ) {
			$event_remaining = max( $event_capacity - self::get_event_committed_quantity( $event_id, $instance_ts ), 0 );
			if ( $total_quantity > $event_remaining ) {
				return new WP_Error( 'event_capacity_reached', __( 'Not enough tickets remaining for this event.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}
		}

		$metadata = array(
			'event_id'             => (string) $event_id,
			'event_title'          => (string) $event_title,
			'event_instance_title' => (string) $event_instance_title,
			'instance_ts'          => (string) $instance_ts,
			'event_instance_ts'    => (string) $instance_ts,
			'ticket_quantity'      => (string) $total_quantity,
		);
		if ( '' !== $first_name ) {
			$metadata['first_name'] = $first_name;
		}
		if ( '' !== $last_name ) {
			$metadata['last_name'] = $last_name;
		}
		$customer_name = trim( $first_name . ' ' . $last_name );
		if ( '' !== $customer_name ) {
			$metadata['customer_name'] = $customer_name;
		}
		if ( $wp_user_id > 0 ) {
			$metadata['wp_user_id'] = (string) $wp_user_id;
		}
		if ( '' !== $wp_user_label ) {
			$metadata['wp_user_label'] = $wp_user_label;
		}

		$payload = array(
			'return_url'           => $return_url,
			'quantity'             => 1,
			'unit_amount'          => $total_cents,
			'checkout_attempt_id'  => $checkout_attempt_id,
			'event_id'             => $event_id,
			'event_title'          => $event_title,
			'event_instance_title' => $event_instance_title,
			'checkout_note'        => $checkout_note,
			'wp_user_id'           => $wp_user_id,
			'wp_user_label'        => $wp_user_label,
			'first_name'           => $first_name,
			'last_name'            => $last_name,
			'customer_name'        => $customer_name,
			'instance_ts'          => $instance_ts,
			'event_instance_ts'    => $instance_ts,
			'email'                => $email,
			'currency'             => strtolower( $currency ? $currency : 'usd' ),
			'ticket_items'         => $edge_items,
			'items'                => $edge_items,
			'metadata'             => $metadata,
		);

		// Create inventory holds for all selected tickets. Helper wraps the
		// per-ticket capacity check + insert in a transaction with FOR UPDATE
		// so two concurrent checkout-session requests can't both oversell.
		// Returns WP_Error on contention.
		self::release_own_hold();
		$hold_id     = 'hold_' . wp_generate_uuid4();
		$hold_result = self::create_inventory_holds( $hold_id, $event_id, $sanitized_items, $tickets_by_id, $currency, $email, $customer_name );
		if ( is_wp_error( $hold_result ) ) {
			return $hold_result;
		}

		// Who each ticket is for, kept under the hold until the order confirms.
		\EventKoi\Core\Attendees::stash_checkout_attendees( $hold_id, $attendees, $email_attendees );

		// Free orders: there is nothing to charge, so skip the payment gateway
		// entirely and complete the order right away (order record, per-seat
		// tickets, confirmation emails). Free tickets work without WooCommerce.
		if ( 0 === $total_cents ) {
			$free_order = self::complete_free_order(
				array(
					'event_id'        => $event_id,
					'instance_ts'     => $instance_ts,
					'email'           => $email,
					'customer_name'   => $customer_name,
					'currency'        => $currency,
					'items'           => $edge_items,
					'hold_id'         => $hold_id,
					'metadata'        => $metadata,
					'checkout_fields' => $checkout_fields,
					'terms_consent'   => self::build_terms_consent( $event, $request, $agreements, $accepted_agreements ),
				)
			);

			if ( is_wp_error( $free_order ) ) {
				self::release_inventory_holds( $hold_id );
				return $free_order;
			}

			return new WP_REST_Response(
				array(
					'success'     => true,
					'free_order'  => true,
					'hosted_url'  => $return_url ? $return_url : get_permalink( $event_id ),
					'checkout_id' => $free_order['checkout_id'],
					'order_id'    => $free_order['order_id'],
					'event_id'    => $event_id,
					'instance_ts' => $instance_ts,
					'total_cents' => 0,
					'currency'    => strtolower( $currency ? $currency : 'usd' ),
				),
				200
			);
		}

		// Lite requires WooCommerce for checkout.
		if ( ! class_exists( 'WooCommerce' ) ) {
			self::release_inventory_holds( $hold_id );
			return new WP_Error(
				'wc_required',
				__( 'WooCommerce must be installed and activated to process ticket payments.', 'eventkoi-lite' ),
				array( 'status' => 400 )
			);
		}

		$wc_result = \EventKoi\Core\WooCommerce_Checkout::create_checkout_order(
			array(
				'event_id'      => $event_id,
				'event_title'   => $event_title,
				'instance_ts'   => $instance_ts,
				'email'         => $email,
				'first_name'    => $first_name,
				'last_name'     => $last_name,
				'currency'      => $currency,
				'items'         => $edge_items,
				'return_url'    => $return_url,
				'wp_user_id'    => $wp_user_id,
				'wp_user_label' => $wp_user_label,
				'checkout_note' => $checkout_note,
				'hold_id'       => $hold_id,
				'checkout_fields' => $checkout_fields,
				// Snapshot the terms the customer accepted so the order record and
				// the admin sale email document the exact consented text.
				'terms_consent' => self::build_terms_consent( $event, $request, $agreements, $accepted_agreements ),
			)
		);

		if ( is_wp_error( $wc_result ) ) {
			self::release_inventory_holds( $hold_id );
			return $wc_result;
		}

		return new WP_REST_Response(
			array(
				'success'     => true,
				'hosted_url'  => $wc_result['hosted_url'],
				'hold_id'     => $hold_id,
				'wc_order_id' => $wc_result['wc_order_id'],
				'event_id'    => $event_id,
				'instance_ts' => $instance_ts,
				'total_cents' => $total_cents,
				'currency'    => strtolower( $currency ? $currency : 'usd' ),
			),
			200
		);
	}

	/**
	 * Resend ticket confirmation email by order ID.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function resend_ticket_confirmation( WP_REST_Request $request ) {
		$order_id = sanitize_text_field( (string) $request->get_param( 'order_id' ) );
		if ( '' === $order_id ) {
			return new WP_Error( 'missing_order_id', __( 'Missing order ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$result = \EventKoi\Core\Ticket_Emails::resend_for_order( $order_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'sent'    => (bool) ( $result['sent'] ?? false ),
			)
		);
	}

	/**
	 * Correct the customer details on an order.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_order_customer( WP_REST_Request $request ) {
		$order_id = sanitize_text_field( (string) $request->get_param( 'order_id' ) );

		if ( '' !== $order_id && self::is_ticket_order_archived( $order_id ) ) {
			return self::archived_order_error();
		}

		$address = $request->get_param( 'customer_address' );
		$result  = \EventKoi\Core\Order_Customer::update(
			$order_id,
			(string) $request->get_param( 'customer_name' ),
			(string) $request->get_param( 'customer_email' ),
			is_array( $address ) ? $address : null
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$fields = $request->get_param( 'checkout_fields' );
		if ( is_array( $fields ) && ! empty( $fields ) ) {
			$saved = \EventKoi\Core\Order_Customer::update_checkout_fields( $order_id, $fields );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$result['checkout_fields'] = $saved;
		}

		return rest_ensure_response( array_merge( array( 'success' => true ), $result ) );
	}

	/**
	 * Send refund confirmation email for an order.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function send_refund_confirmation( WP_REST_Request $request ) {
		$order_id = sanitize_text_field( (string) $request->get_param( 'order_id' ) );
		if ( '' === $order_id ) {
			return new WP_Error( 'missing_order_id', __( 'Missing order ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$refund_amount = floatval( $request->get_param( 'refund_amount' ) );
		$refund_items  = $request->get_param( 'refund_items' );
		$refund_items  = is_array( $refund_items ) ? $refund_items : array();

		$result = \EventKoi\Core\Ticket_Emails::send_refund_for_order( $order_id, $refund_amount, $refund_items );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'sent'    => (bool) ( $result['sent'] ?? false ),
			)
		);
	}

	/**
	 * Archive or unarchive a ticket order by order ID.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function archive_ticket_order( WP_REST_Request $request ) {
		$order_id = sanitize_text_field( (string) $request->get_param( 'order_id' ) );
		if ( '' === $order_id ) {
			return new WP_Error( 'missing_order_id', __( 'Missing order ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$mode = sanitize_key( (string) $request->get_param( 'mode' ) );
		if ( 'unarchive' !== $mode ) {
			$mode = 'archive';
		}

		if ( 'archive' === $mode ) {
			self::soft_archive_rows( $order_id );
			if ( 0 === strpos( $order_id, 'wc_' ) ) {
				self::archive_wc_order( $order_id );
			}
		} else {
			self::soft_unarchive_rows( $order_id );
			if ( 0 === strpos( $order_id, 'wc_' ) ) {
				self::unarchive_wc_order( $order_id );
			}
		}

		self::invalidate_order_caches();

		return rest_ensure_response(
			array(
				'success' => true,
				'mode'    => $mode,
			)
		);
	}

	/**
	 * Soft-archive ticket_orders rows: save current payment_status into
	 * archived_prev_status and set payment_status='archived', then recount
	 * quantity_sold so archived rows stop counting as sales.
	 */
	private static function soft_archive_rows( $order_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$like  = $wpdb->esc_like( $order_id ) . ':%';
		$rows  = self::fetch_order_event_ticket_map( $order_id );

		if ( empty( $rows ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET archived_prev_status = payment_status, payment_status = 'archived' WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status <> 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$like
			)
		);

		self::recount_affected_tickets( $rows );
	}

	/**
	 * Restore ticket_orders rows from archived state.
	 */
	private static function soft_unarchive_rows( $order_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$like  = $wpdb->esc_like( $order_id ) . ':%';
		$rows  = self::fetch_order_event_ticket_map( $order_id );

		if ( empty( $rows ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET payment_status = COALESCE(NULLIF(archived_prev_status, ''), 'completed'), archived_prev_status = NULL WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status = 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$like
			)
		);

		self::recount_affected_tickets( $rows );
	}

	private static function fetch_order_event_ticket_map( $order_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$like  = $wpdb->esc_like( $order_id ) . ':%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT event_id, ticket_id FROM {$table} WHERE order_id = %s OR order_id LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$like
			)
		);
	}

	private static function recount_affected_tickets( $rows ) {
		$by_event = array();
		foreach ( $rows as $row ) {
			$eid = absint( $row->event_id );
			$tid = absint( $row->ticket_id );
			if ( $eid && $tid ) {
				$by_event[ $eid ][] = array( 'ticket_id' => $tid );
			}
		}
		foreach ( $by_event as $event_id => $items ) {
			\EventKoi\Core\Ticket_Order_Sync::sync_quantity_sold( $event_id, $items );
		}
	}

	/**
	 * Cancel a WC order and remember the previous status for later restore.
	 */
	private static function archive_wc_order( $order_id ) {
		if ( ! preg_match( '/^wc_(\d+)/', $order_id, $m ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$wc_order = wc_get_order( (int) $m[1] );
		if ( ! \EventKoi\Core\Ticket_Order_Sync::is_eventkoi_wc_order( $wc_order ) ) {
			return;
		}
		$current = (string) $wc_order->get_status();
		if ( 'cancelled' !== $current && '' === (string) $wc_order->get_meta( '_eventkoi_archive_prev_status' ) ) {
			$wc_order->update_meta_data( '_eventkoi_archive_prev_status', $current );
		}
		$wc_order->update_meta_data( '_eventkoi_is_archived', '1' );
		$wc_order->save();
		if ( 'cancelled' !== $current ) {
			$wc_order->update_status( 'cancelled', __( 'Order archived via EventKoi.', 'eventkoi-lite' ) );
		}
	}

	/**
	 * Restore a WC order to its pre-archive status.
	 */
	private static function unarchive_wc_order( $order_id ) {
		if ( ! preg_match( '/^wc_(\d+)/', $order_id, $m ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$wc_order = wc_get_order( (int) $m[1] );
		if ( ! \EventKoi\Core\Ticket_Order_Sync::is_eventkoi_wc_order( $wc_order ) ) {
			return;
		}
		$prev = (string) $wc_order->get_meta( '_eventkoi_archive_prev_status' );
		$wc_order->delete_meta_data( '_eventkoi_archive_prev_status' );
		$wc_order->delete_meta_data( '_eventkoi_is_archived' );
		$wc_order->save();
		// An order refunded while it was archived stays refunded.
		if ( '' !== $prev && $prev !== $wc_order->get_status() && 'refunded' !== $wc_order->get_status() ) {
			// The customer already has these emails from when they bought.
			$emails = array( 'customer_completed_order', 'customer_processing_order', 'customer_on_hold_order', 'new_order' );
			foreach ( $emails as $email ) {
				add_filter( 'woocommerce_email_enabled_' . $email, '__return_false', 9999 );
			}
			$wc_order->update_status( $prev, __( 'Order unarchived via EventKoi.', 'eventkoi-lite' ) );
			foreach ( $emails as $email ) {
				remove_filter( 'woocommerce_email_enabled_' . $email, '__return_false', 9999 );
			}
		}
	}

	/**
	 * Update ticket check-in status.
	 *
	 * Accepts a base order_id (e.g. "wc_25832") and either:
	 * - action "checked_in": mark N tickets as checked in
	 * - action "check_in": reset all tickets to not checked in
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_ticket_checkin( WP_REST_Request $request ) {
		global $wpdb;

		$order_id = sanitize_text_field( (string) $request->get_param( 'order_id' ) );
		if ( '' === $order_id ) {
			return new WP_Error( 'missing_order_id', __( 'Missing order ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$action = sanitize_key( (string) $request->get_param( 'action' ) );
		$count  = $request->get_param( 'count' );
		$table  = $wpdb->prefix . 'eventkoi_ticket_orders';

		// Find all rows matching this base order_id.
		// Rows use format "base:ticket_id:code" or just the base ID.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, order_id, checked_in FROM {$table} WHERE order_id = %s OR order_id LIKE %s ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$wpdb->esc_like( $order_id ) . ':%'
			)
		);

		if ( empty( $rows ) ) {
			return new WP_Error( 'not_found', __( 'Order not found.', 'eventkoi-lite' ), array( 'status' => 404 ) );
		}

		$now        = current_time( 'mysql', true );
		$total_rows = count( $rows );
		$updated    = 0;

		if ( 'check_in' === $action ) {
			// Reset all to unchecked.
			foreach ( $rows as $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'checked_in'    => 0,
						'checked_in_at' => null,
					),
					array( 'id' => $row->id ),
					array( '%d', '%s' ),
					array( '%d' )
				);
				++$updated;
			}
		} elseif ( null !== $count ) {
			// Set exactly $count tickets as checked in.
			$target = max( 0, min( (int) $count, $total_rows ) );
			foreach ( $rows as $i => $row ) {
				$should_be_checked = $i < $target;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'checked_in'    => $should_be_checked ? 1 : 0,
						'checked_in_at' => $should_be_checked ? $now : null,
					),
					array( 'id' => $row->id ),
					array( '%d', '%s' ),
					array( '%d' )
				);
				++$updated;
			}
		} else {
			// "checked_in" — check in all.
			foreach ( $rows as $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'checked_in'    => 1,
						'checked_in_at' => $now,
					),
					array( 'id' => $row->id ),
					array( '%d', '%s' ),
					array( '%d' )
				);
				++$updated;
			}
		}

		return rest_ensure_response(
			array(
				'success'          => true,
				'updated'          => $updated,
				'checked_in_count' => ( null !== $count )
					? max( 0, min( (int) $count, $total_rows ) )
					: ( 'check_in' === $action ? 0 : $total_rows ),
			)
		);
	}

	/**
	 * Send ticket confirmation from checkout success context.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function send_ticket_confirmation_from_checkout( WP_REST_Request $request ) {
		$checkout_session_id = sanitize_text_field( (string) $request->get_param( 'checkout_session_id' ) );
		$wc_order_id         = absint( $request->get_param( 'wc_order_id' ) );
		$event_id            = absint( $request->get_param( 'event_id' ) );
		$instance_ts         = absint( $request->get_param( 'instance_ts' ) );

		// WooCommerce orders: confirmation already sent during on_payment_complete.
		if ( $wc_order_id > 0 ) {
			return rest_ensure_response(
				array(
					'success' => true,
					'sent'    => true,
				)
			);
		}

		if ( '' === $checkout_session_id ) {
			return new WP_Error( 'missing_checkout_session_id', __( 'Missing checkout session ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$result = \EventKoi\Core\Ticket_Emails::send_for_checkout_session( $checkout_session_id, $event_id, $instance_ts );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'sent'    => (bool) ( $result['sent'] ?? false ),
			)
		);
	}

	/**
	 * Check that the date a checkout is for is one of the event's own.
	 *
	 * Event capacity and the "has ended" check go by this date, so a made-up
	 * one would start from an empty count or reopen a finished event. Selected
	 * dates must be one of the listed days (a second off is read as that day);
	 * single and continuous events always sell for the whole event.
	 *
	 * @param int $event_id    Event ID.
	 * @param int $instance_ts Requested date, or 0.
	 * @return int|WP_Error The date to sell for, or an error.
	 */
	private static function checkout_date_of_event( $event_id, $instance_ts ) {
		$instance_ts = (int) $instance_ts;
		if ( $instance_ts <= 0 ) {
			return 0;
		}

		new Event( (int) $event_id );
		if ( 'standard' !== Event::get_date_type() || 'selected' !== Event::get_standard_type() ) {
			return 0;
		}

		$days = Event::get_event_days();
		foreach ( is_array( $days ) ? $days : array() as $day ) {
			if ( ! is_array( $day ) || empty( $day['start_date'] ) ) {
				continue;
			}

			$raw   = trim( (string) $day['start_date'] );
			$start = is_numeric( $raw )
				? (int) $raw
				: (int) strtotime( preg_match( '/(?:Z|[+-]\d{2}:?\d{2})$/', $raw ) ? $raw : $raw . ' UTC' );

			if ( $start > 0 && abs( $start - $instance_ts ) <= 1 ) {
				return $start;
			}
		}

		return new WP_Error( 'eventkoi_invalid_instance', __( 'The selected event date does not exist.', 'eventkoi-lite' ), array( 'status' => 400 ) );
	}

	/**
	 * Extract instance timestamp from an event URL.
	 *
	 * Supports query-string format (?instance=123...) and pretty-permalink
	 * format (.../1234567890).
	 *
	 * @param string $url URL to inspect.
	 * @return int
	 */
	private static function extract_instance_ts_from_url( $url ) {
		if ( empty( $url ) ) {
			return 0;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return 0;
		}

		$query = '';
		if ( ! empty( $parts['query'] ) ) {
			$query = (string) $parts['query'];
		}

		if ( '' !== $query ) {
			parse_str( $query, $params );
			$query_instance = absint( $params['instance'] ?? 0 );
			if ( $query_instance > 0 ) {
				return $query_instance;
			}
		}

		$path = '';
		if ( ! empty( $parts['path'] ) ) {
			$path = (string) $parts['path'];
		}

		if ( '' !== $path && preg_match( '#/(\d{9,})/?$#', $path, $matches ) ) {
			$path_instance = absint( $matches[1] ?? 0 );
			if ( $path_instance > 0 ) {
				return $path_instance;
			}
		}

		return 0;
	}

	/**
	 * Event a ticket belongs to.
	 *
	 * @param int $ticket_id Ticket ID.
	 * @return int Event ID, or 0 when the ticket does not exist.
	 */
	private static function get_ticket_event_id( $ticket_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return absint( $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$wpdb->prefix}eventkoi_tickets WHERE id = %d", $ticket_id ) ) );
	}

	/**
	 * Create a new ticket.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_ticket( WP_REST_Request $request ) {
		global $wpdb;

		$event_id = absint( $request->get_param( 'event_id' ) );
		$data     = $request->get_json_params();

		if ( ! $event_id ) {
			return new WP_Error( 'invalid_event_id', __( 'Invalid event ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		if ( ! \EventKoi\API\Event::user_can_edit_event( $event_id ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to edit this event.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		$name               = sanitize_text_field( $data['name'] ?? '' );
		$description        = wp_kses_post( $data['description'] ?? '' );
		$price              = max( 0, floatval( $data['price'] ?? 0 ) );
		$currency           = self::get_global_currency();
		$quantity_available = isset( $data['quantity_available'] ) ? absint( $data['quantity_available'] ) : null;
		$max_per_order      = isset( $data['max_per_order'] ) ? absint( $data['max_per_order'] ) : null;
		$sale_start_raw     = ! empty( $data['sale_start'] ) ? sanitize_text_field( $data['sale_start'] ) : null;
		$sale_end_raw       = ! empty( $data['sale_end'] ) ? sanitize_text_field( $data['sale_end'] ) : null;
		$sale_start         = self::normalize_utc_datetime( $sale_start_raw );
		$sale_end           = self::normalize_utc_datetime( $sale_end_raw );
		$terms_conditions   = wp_kses_post( $data['terms_conditions'] ?? '' );
		$sort_order         = absint( $data['sort_order'] ?? 0 );

		if ( empty( $name ) ) {
			return new WP_Error( 'missing_name', __( 'Ticket name is required.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$table_name = $wpdb->prefix . 'eventkoi_tickets';

		$insert_data   = array(
			'event_id'         => $event_id,
			'name'             => $name,
			'description'      => $description,
			'price'            => $price,
			'currency'         => $currency,
			'sale_start'       => $sale_start,
			'sale_end'         => $sale_end,
			'terms_conditions' => $terms_conditions,
			'sort_order'       => $sort_order,
		);
		$insert_format = array( '%d', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%d' );

		if ( null !== $quantity_available ) {
			$insert_data['quantity_available'] = $quantity_available;
			$insert_format[]                   = '%d';
		}
		if ( null !== $max_per_order ) {
			$insert_data['max_per_order'] = $max_per_order;
			$insert_format[]              = '%d';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->insert( $table_name, $insert_data, $insert_format );

		if ( false === $result ) {
			return new WP_Error( 'database_error', __( 'Failed to create ticket.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$ticket_id = $wpdb->insert_id;

		// A ticket is something to keep, so an event that was still a hidden
		// placeholder becomes a real draft.
		if ( 'eventkoi_event' === get_post_type( $event_id ) && 'auto-draft' === get_post_status( $event_id ) && current_user_can( 'edit_post', $event_id ) ) {
			wp_update_post(
				array(
					'ID'          => $event_id,
					'post_status' => 'draft',
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading the just-created ticket row for the REST response.
		$ticket = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ticket_id
			)
		);

		self::bump_events_cache_version();

		return new WP_REST_Response(
			array(
				'success' => true,
				'ticket'  => $ticket,
			),
			201
		);
	}

	/**
	 * Update a ticket.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_ticket( WP_REST_Request $request ) {
		global $wpdb;

		$ticket_id = absint( $request->get_param( 'ticket_id' ) );
		$data      = $request->get_json_params();

		if ( ! $ticket_id ) {
			return new WP_Error( 'invalid_ticket_id', __( 'Invalid ticket ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		if ( ! \EventKoi\API\Event::user_can_edit_event( self::get_ticket_event_id( $ticket_id ) ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to edit this event.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		$table_name = $wpdb->prefix . 'eventkoi_tickets';

		$update_data = array();
		$format      = array();

		if ( isset( $data['name'] ) ) {
			$update_data['name'] = sanitize_text_field( $data['name'] );
			$format[]            = '%s';
		}

		if ( isset( $data['description'] ) ) {
			$update_data['description'] = wp_kses_post( $data['description'] );
			$format[]                   = '%s';
		}

		if ( isset( $data['price'] ) ) {
			$update_data['price'] = max( 0, floatval( $data['price'] ) );
			$format[]             = '%f';
		}

		if ( isset( $data['quantity_available'] ) ) {
			$update_data['quantity_available'] = absint( $data['quantity_available'] );
			$format[]                          = '%d';
		}

		if ( isset( $data['max_per_order'] ) ) {
			$update_data['max_per_order'] = absint( $data['max_per_order'] );
			$format[]                     = '%d';
		}

		$force_null_fields = array();

		if ( array_key_exists( 'sale_start', $data ) ) {
			$sale_start_raw            = ! empty( $data['sale_start'] ) ? sanitize_text_field( $data['sale_start'] ) : null;
			$update_data['sale_start'] = self::normalize_utc_datetime( $sale_start_raw );
			$format[]                  = '%s';
			if ( empty( $update_data['sale_start'] ) ) {
				$force_null_fields[] = 'sale_start';
			}
		}

		if ( array_key_exists( 'sale_end', $data ) ) {
			$sale_end_raw            = ! empty( $data['sale_end'] ) ? sanitize_text_field( $data['sale_end'] ) : null;
			$update_data['sale_end'] = self::normalize_utc_datetime( $sale_end_raw );
			$format[]                = '%s';
			if ( empty( $update_data['sale_end'] ) ) {
				$force_null_fields[] = 'sale_end';
			}
		}

		if ( isset( $data['terms_conditions'] ) ) {
			$update_data['terms_conditions'] = wp_kses_post( $data['terms_conditions'] );
			$format[]                        = '%s';
		}

		if ( isset( $data['sort_order'] ) ) {
			$update_data['sort_order'] = absint( $data['sort_order'] );
			$format[]                  = '%d';
		}

		if ( isset( $data['status'] ) ) {
			$update_data['status'] = sanitize_text_field( $data['status'] );
			$format[]              = '%s';
		}

		if ( empty( $update_data ) ) {
			return new WP_Error( 'no_data', __( 'No data to update.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		$update_data['currency'] = self::get_global_currency();
		$format[]                = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Ticket updates are persisted directly to the tickets table.
		$result = $wpdb->update(
			$table_name,
			$update_data,
			array( 'id' => $ticket_id ),
			$format,
			array( '%d' )
		);

		if ( false === $result ) {
			return new WP_Error( 'database_error', __( 'Failed to update ticket.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		if ( ! empty( $force_null_fields ) ) {
			foreach ( $force_null_fields as $field ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table_name} SET {$field} = NULL WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$ticket_id
					)
				);
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ticket = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ticket_id
			)
		);

		self::bump_events_cache_version();

		return new WP_REST_Response(
			array(
				'success' => true,
				'ticket'  => $ticket,
			),
			200
		);
	}

	/**
	 * Delete a ticket.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_ticket( WP_REST_Request $request ) {
		global $wpdb;

		$ticket_id = absint( $request->get_param( 'ticket_id' ) );

		if ( ! $ticket_id ) {
			return new WP_Error( 'invalid_ticket_id', __( 'Invalid ticket ID.', 'eventkoi-lite' ), array( 'status' => 400 ) );
		}

		if ( ! \EventKoi\API\Event::user_can_edit_event( self::get_ticket_event_id( $ticket_id ) ) ) {
			return new WP_Error( 'eventkoi_forbidden', __( 'You are not allowed to edit this event.', 'eventkoi-lite' ), array( 'status' => 403 ) );
		}

		$table_name = $wpdb->prefix . 'eventkoi_tickets';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Ticket deletion is performed directly on the tickets table.
		$result = $wpdb->delete(
			$table_name,
			array( 'id' => $ticket_id ),
			array( '%d' )
		);

		if ( false === $result ) {
			return new WP_Error( 'database_error', __( 'Failed to delete ticket.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		self::bump_events_cache_version();

		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Ticket deleted successfully.', 'eventkoi-lite' ),
			),
			200
		);
	}

	/**
	 * Bump cached event list version when tickets change.
	 *
	 * @return void
	 */
	private static function bump_events_cache_version() {
		$version = absint( get_option( 'eventkoi_events_cache_version', 1 ) );
		update_option( 'eventkoi_events_cache_version', $version + 1, false );
	}

	/**
	 * Normalize a datetime string into a UTC MySQL datetime (Y-m-d H:i:s).
	 *
	 * @param string|null $value Datetime string in ISO 8601 or MySQL format.
	 * @return string|null
	 */
	private static function normalize_utc_datetime( $value ) {
		if ( empty( $value ) ) {
			return null;
		}

		$trimmed = trim( (string) $value );
		if ( '' === $trimmed ) {
			return null;
		}

		try {
			$dt = new \DateTime( $trimmed, new \DateTimeZone( 'UTC' ) );
			$dt->setTimezone( new \DateTimeZone( 'UTC' ) );
			return $dt->format( 'Y-m-d H:i:s' );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Resolve global currency from plugin settings.
	 *
	 * When WooCommerce checkout is active, defers to WooCommerce's currency.
	 *
	 * @return string
	 */
	private static function get_global_currency() {
		if ( \EventKoi\Core\WooCommerce_Checkout::is_active() ) {
			return strtoupper( get_woocommerce_currency() );
		}

		$settings = \EventKoi\Core\Settings::get();
		$currency = strtoupper( sanitize_text_field( (string) ( $settings['currency'] ?? 'USD' ) ) );
		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return 'USD';
		}
		return $currency;
	}

	/**
	 * Invalidate all order/stats transient caches.
	 *
	 * @param int $event_id Optional event ID to clear event-specific caches.
	 */
	public static function invalidate_order_caches( $event_id = 0 ) {
	}

	/**
	 * Find the WP user for a buyer's email address.
	 *
	 * @param string $email Buyer email.
	 * @return int
	 */
	private static function resolve_checkout_wp_user_id( $email ) {
		$email = sanitize_email( (string) $email );
		$user  = $email ? get_user_by( 'email', $email ) : false;

		return $user instanceof \WP_User ? absint( $user->ID ) : 0;
	}

	/**
	 * Create the buyer's account once their order is complete, when the event
	 * asks for it. Checkouts that are started but never finished get none.
	 *
	 * @param int    $event_id   Event ID.
	 * @param int    $wp_user_id User who placed the order, 0 for a guest.
	 * @param string $email      Buyer email.
	 * @param string $first_name Buyer first name.
	 * @param string $last_name  Buyer last name.
	 * @return int User ID, 0 when there is none.
	 */
	public static function ensure_buyer_account( $event_id, $wp_user_id, $email, $first_name = '', $last_name = '' ) {
		if ( absint( $wp_user_id ) > 0 ) {
			return absint( $wp_user_id );
		}

		$existing = self::resolve_checkout_wp_user_id( $email );
		if ( $existing > 0 || ! rest_sanitize_boolean( get_post_meta( absint( $event_id ), 'tickets_auto_create_account', true ) ) ) {
			return $existing;
		}

		return self::create_checkout_wp_user( $email, $first_name, $last_name );
	}

	/**
	 * Create a WordPress user for checkout email and return user id.
	 *
	 * @param string $email Buyer email.
	 * @param string $first_name Buyer first name from checkout.
	 * @param string $last_name Buyer last name from checkout.
	 * @return int
	 */
	private static function create_checkout_wp_user( $email, $first_name = '', $last_name = '' ) {
		$email = sanitize_email( (string) $email );
		if ( empty( $email ) || ! is_email( $email ) ) {
			return 0;
		}
		$first_name = sanitize_text_field( (string) $first_name );
		$last_name  = sanitize_text_field( (string) $last_name );

		$local_part = strstr( $email, '@', true );
		$base_login = sanitize_user( (string) $local_part, true );
		if ( '' === $base_login ) {
			$base_login = 'eventkoi_user';
		}

		$user_login = $base_login;
		$suffix     = 1;
		while ( username_exists( $user_login ) ) {
			$user_login = $base_login . '_' . $suffix;
			++$suffix;
		}

		$password = wp_generate_password( 20, true, true );
		$user_id  = wp_create_user( $user_login, $password, $email );
		if ( is_wp_error( $user_id ) ) {
			return 0;
		}

		$display_name = trim( $first_name . ' ' . $last_name );
		if ( '' === $display_name ) {
			$display_name = ucwords( str_replace( array( '.', '_', '-' ), ' ', (string) $base_login ) );
		}
		wp_update_user(
			array(
				'ID'           => $user_id,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'display_name' => $display_name,
				'role'         => 'subscriber',
			)
		);

		if ( function_exists( 'wp_new_user_notification' ) ) {
			wp_new_user_notification( $user_id, null, 'user' );
		}

		return absint( $user_id );
	}

	/**
	 * Hold duration in seconds (35 minutes).
	 *
	 * Stripe Checkout sessions are created with expires_at at this horizon and
	 * Stripe enforces a 30-minute minimum, so this must stay >= 2100 to keep a
	 * skew margin above that floor.
	 *
	 * @var int
	 */
	const HOLD_DURATION = 2100;

	/**
	 * Create inventory hold rows for a checkout attempt.
	 *
	 * @param string $hold_id       Unique hold identifier.
	 * @param int    $event_id      Event ID.
	 * @param array  $items         Sanitized checkout items.
	 * @param array  $tickets_by_id Ticket rows keyed by ID.
	 * @param string $currency      Currency code.
	 * @param string $email         Customer email.
	 * @param string $customer_name Customer name.
	 */
	/**
	 * Build the consent snapshot passed to the gateway: the accepted terms
	 * text plus every agreement checkbox the customer ticked.
	 *
	 * @param \EventKoi\Core\Event $event               Event instance.
	 * @param \WP_REST_Request      $request             Checkout request.
	 * @param array                 $agreements          All agreement items on the event.
	 * @param array                 $accepted_agreements Accepted agreement IDs.
	 * @return array|null
	 */
	private static function build_terms_consent( $event, $request, $agreements, $accepted_agreements ) {
		// The terms are always displayed at checkout, so document them whenever
		// they exist; the required toggle only gates them when the buyer never
		// ticked the acceptance box it demands.
		$terms_text = (string) $event::get_tickets_terms_conditions();
		if (
			$event::get_tickets_terms_conditions_required()
			&& ! rest_sanitize_boolean( $request->get_param( 'terms_accepted' ) )
		) {
			$terms_text = '';
		}

		$accepted_texts = array();
		foreach ( $agreements as $agreement ) {
			if ( in_array( $agreement['id'], $accepted_agreements, true ) ) {
				$accepted_texts[] = $agreement['text'];
			}
		}

		if ( '' === trim( $terms_text ) && empty( $accepted_texts ) ) {
			return null;
		}

		return array(
			'accepted_at' => time(),
			'terms_text'  => $terms_text,
			'agreements'  => $accepted_texts,
		);
	}

	private static function create_inventory_holds( $hold_id, $event_id, $items, $tickets_by_id, $currency, $email, $customer_name, $renew = false ) {
		global $wpdb;

		$table         = $wpdb->prefix . 'eventkoi_ticket_orders';
		$tickets_table = $wpdb->prefix . 'eventkoi_tickets';
		$created_at    = gmdate( 'Y-m-d H:i:s' );

		self::cleanup_expired_holds();

		// Release any previous holds from the same customer for this event
		// to prevent stacking when someone clicks "Buy" multiple times.
		// Places kept for an order that waits for its money stay.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE event_id = %d AND customer_email = %s AND payment_status = 'hold' AND created_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event_id,
				$email,
				$created_at
			)
		);

		// Lock + recheck + insert in a single transaction so two parallel
		// checkout-session requests can't both pass the earlier (unlocked)
		// availability gate and oversell. Deterministic ticket_id order
		// avoids deadlocks across overlapping carts.
		$ordered_items = $items;
		usort(
			$ordered_items,
			static function ( $a, $b ) {
				return (int) ( $a['ticket_id'] ?? 0 ) <=> (int) ( $b['ticket_id'] ?? 0 );
			}
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		$wpdb->query( 'START TRANSACTION' );

		try {
			// Lock every ticket of the event, in one order, before anything is counted.
			// The event total spans all of them, and a cart can hold several.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$locked = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tickets_table} WHERE event_id = %d ORDER BY id ASC FOR UPDATE", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$event_id
				)
			);
			foreach ( (array) $locked as $row ) {
				if ( isset( $tickets_by_id[ (int) $row->id ] ) ) {
					$tickets_by_id[ (int) $row->id ] = $row;
				}
			}

			// The buyer's own earlier places make room for the new ones.
			if ( $renew ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$table} WHERE order_id LIKE %s AND payment_status = 'hold' AND created_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$wpdb->esc_like( $hold_id ) . ':%',
						$created_at
					)
				);
			}

			$event_capacity = (int) ( new \EventKoi\Core\Event( $event_id ) )::get_tickets_event_capacity();
			$wanted         = array_sum( array_map( 'intval', array_column( $ordered_items, 'quantity' ) ) );
			if ( $event_capacity > 0 && $wanted > $event_capacity - self::get_event_committed_quantity( $event_id, 0 ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'event_capacity_reached', __( 'Not enough tickets remaining for this event.', 'eventkoi-lite' ), array( 'status' => 400 ) );
			}

			foreach ( $ordered_items as $item ) {
				$ticket_id = (int) $item['ticket_id'];
				$quantity  = (int) $item['quantity'];
				$ticket    = $tickets_by_id[ $ticket_id ] ?? null;

				if ( null === $ticket || $ticket_id <= 0 || $quantity <= 0 ) {
					continue;
				}

				if ( null !== $ticket->quantity_available ) {
					$cap       = absint( $ticket->quantity_available );
					$sold      = absint( $ticket->quantity_sold );
					$held      = self::get_held_quantity( $event_id, $ticket_id );
					$remaining = max( $cap - $sold - $held, 0 );

					if ( $quantity > $remaining ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
						$wpdb->query( 'ROLLBACK' );
						return new WP_Error(
							'insufficient_quantity',
							__( 'Not enough tickets remaining for one or more selections.', 'eventkoi-lite' ),
							array( 'status' => 409 )
						);
					}
				}

				$unit_price = (float) ( $ticket->price ?? 0 );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					$table,
					array(
						'event_id'       => $event_id,
						'ticket_id'      => $ticket_id,
						'order_id'       => $hold_id . ':' . $ticket_id,
						'customer_name'  => $customer_name,
						'customer_email' => $email,
						'quantity'       => $quantity,
						'unit_price'     => $unit_price,
						'total_amount'   => $unit_price * $quantity,
						'currency'       => $currency,
						'payment_status' => 'hold',
						'created_at'     => $created_at,
					),
					array( '%d', '%d', '%s', '%s', '%s', '%d', '%f', '%f', '%s', '%s', '%s' )
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
			$wpdb->query( 'COMMIT' );
		} catch ( \Throwable $e ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'hold_creation_failed', $e->getMessage(), array( 'status' => 500 ) );
		}

		return true;
	}

	/**
	 * Take the places of a checkout again when its order is placed.
	 *
	 * The buyer can leave the checkout open until the hold ran out, or place a
	 * second order after the first one gave its places back.
	 *
	 * @param string $hold_id       Hold identifier.
	 * @param int    $event_id      Event ID.
	 * @param array  $items         Items with ticket_id and quantity.
	 * @param string $currency      Currency code.
	 * @param string $email         Buyer email.
	 * @param string $customer_name Buyer name.
	 * @return true|WP_Error
	 */
	public static function renew_inventory_holds( $hold_id, $event_id, $items, $currency, $email, $customer_name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows          = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}eventkoi_tickets WHERE event_id = %d", $event_id ) );
		$tickets_by_id = array();
		foreach ( (array) $rows as $row ) {
			$tickets_by_id[ (int) $row->id ] = $row;
		}

		return self::create_inventory_holds( $hold_id, $event_id, $items, $tickets_by_id, $currency, $email, $customer_name, true );
	}

	/**
	 * Hold of the buyer's own earlier checkout, sent by the same browser.
	 *
	 * @var string
	 */
	private static $own_hold = '';

	/**
	 * Read the earlier hold a browser says is its own.
	 *
	 * The ID is random and only that browser was given it. Once an order was
	 * placed with it, it belongs to that order and is left alone.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return void
	 */
	private static function read_own_hold( $request ) {
		$hold_id        = (string) $request->get_param( 'previous_hold' );
		$valid          = 1 === preg_match( '/^hold_[a-f0-9-]{36}$/', $hold_id );
		self::$own_hold = $valid && ! get_transient( 'eventkoi_hold_ordered_' . md5( $hold_id ) ) ? $hold_id : '';
	}

	/**
	 * Pattern matching the buyer's own hold rows, or nothing.
	 *
	 * @return string
	 */
	private static function own_hold_pattern() {
		global $wpdb;

		return '' === self::$own_hold ? '' : $wpdb->esc_like( self::$own_hold ) . ':%';
	}

	/**
	 * Give back the places of the buyer's own earlier checkout.
	 *
	 * @return void
	 */
	private static function release_own_hold() {
		global $wpdb;

		if ( '' === self::$own_hold ) {
			return;
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE order_id LIKE %s AND payment_status = 'hold' AND created_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::own_hold_pattern(),
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		self::$own_hold = '';
	}

	/**
	 * Keep the places of an order that waits for its money.
	 *
	 * A bank transfer or cheque takes days, so the hold must not run out. It ends
	 * when the order is paid, cancelled, failed or deleted. Holds are active by
	 * age, so a date far ahead keeps them.
	 *
	 * @param string $hold_id     Hold identifier.
	 * @param int    $event_id    Event ID, to hold again when the hold ran out.
	 * @param array  $items       Ordered items with ticket_id and quantity.
	 * @return void
	 */
	public static function keep_inventory_holds( $hold_id, $event_id = 0, $items = array() ) {
		global $wpdb;

		$hold_id = (string) $hold_id;
		if ( 0 !== strpos( $hold_id, 'hold_' ) ) {
			return;
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$like  = $wpdb->esc_like( $hold_id ) . ':%';
		$until = gmdate( 'Y-m-d H:i:s', time() + 10 * YEAR_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET created_at = %s WHERE order_id LIKE %s AND payment_status = 'hold'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$until,
				$like
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE order_id LIKE %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$like
			)
		);

		if ( $exists || ! $event_id ) {
			return;
		}

		foreach ( (array) $items as $item ) {
			$ticket_id = absint( $item['ticket_id'] ?? 0 );
			$quantity  = absint( $item['quantity'] ?? 0 );
			if ( ! $ticket_id || ! $quantity ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$table,
				array(
					'event_id'       => absint( $event_id ),
					'ticket_id'      => $ticket_id,
					'order_id'       => $hold_id . ':' . $ticket_id,
					'customer_name'  => '',
					'customer_email' => '',
					'quantity'       => $quantity,
					'payment_status' => 'hold',
					'created_at'     => $until,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Whether an order still has the places kept by keep_inventory_holds().
	 *
	 * @param string $hold_id Hold identifier.
	 * @return bool
	 */
	public static function has_kept_holds( $hold_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}eventkoi_ticket_orders WHERE order_id LIKE %s AND payment_status = 'hold' AND created_at > %s LIMIT 1",
				$wpdb->esc_like( $hold_id ) . ':%',
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * Release inventory holds for a specific hold ID.
	 *
	 * @param string $hold_id   Hold identifier.
	 * @param bool   $kept_only Only the holds that keep_inventory_holds() dated ahead.
	 */
	public static function release_inventory_holds( $hold_id, $kept_only = false ) {
		global $wpdb;

		if ( 0 !== strpos( (string) $hold_id, 'hold_' ) ) {
			return;
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE order_id LIKE %s AND payment_status = 'hold' AND created_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->esc_like( $hold_id ) . '%',
				$kept_only ? gmdate( 'Y-m-d H:i:s' ) : '1970-01-01 00:00:00'
			)
		);
	}

	/**
	 * Total tickets committed across the WHOLE event (all ticket types): paid
	 * sales plus active inventory holds. Used to enforce the per-event capacity.
	 *
	 * @param int $event_id    Event ID.
	 * @param int $instance_ts Optional instance timestamp to scope the count.
	 * @return int
	 */
	private static function get_event_committed_quantity( $event_id, $instance_ts = 0 ) {
		global $wpdb;

		$table     = $wpdb->prefix . 'eventkoi_ticket_orders';
		$threshold = gmdate( 'Y-m-d H:i:s', time() - self::HOLD_DURATION );
		$paid      = "payment_status IN ('complete','completed','succeeded','paid','partially_refunded')";
		$active    = "( {$paid} OR ( payment_status = 'hold' AND created_at > %s AND NOT ( order_id LIKE %s AND created_at <= %s ) ) )";
		$own       = self::own_hold_pattern();
		$now       = gmdate( 'Y-m-d H:i:s' );

		if ( $instance_ts > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$committed = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(quantity), 0) FROM {$table} WHERE event_id = %d AND instance_ts = %d AND {$active}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$event_id,
					$instance_ts,
					$threshold,
					$own,
					$now
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$committed = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(quantity), 0) FROM {$table} WHERE event_id = %d AND {$active}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$event_id,
					$threshold,
					$own,
					$now
				)
			);
		}

		return absint( $committed );
	}

	/**
	 * Get the total held quantity for a ticket (unexpired holds).
	 *
	 * @param int $event_id  Event ID.
	 * @param int $ticket_id Ticket ID.
	 * @return int Held quantity.
	 */
	private static function get_held_quantity( $event_id, $ticket_id ) {
		global $wpdb;

		$table     = $wpdb->prefix . 'eventkoi_ticket_orders';
		$threshold = gmdate( 'Y-m-d H:i:s', time() - self::HOLD_DURATION );
		$own       = self::own_hold_pattern();
		$now       = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$held = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(quantity), 0) FROM {$table} WHERE event_id = %d AND ticket_id = %d AND payment_status = 'hold' AND created_at > %s AND NOT ( order_id LIKE %s AND created_at <= %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event_id,
				$ticket_id,
				$threshold,
				$own,
				$now
			)
		);

		return absint( $held );
	}

	/**
	 * Delete expired hold rows from the ticket orders table.
	 */
	private static function cleanup_expired_holds() {
		global $wpdb;

		$table     = $wpdb->prefix . 'eventkoi_ticket_orders';
		$threshold = gmdate( 'Y-m-d H:i:s', time() - self::HOLD_DURATION );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE payment_status = 'hold' AND created_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$threshold
			)
		);
	}
}
