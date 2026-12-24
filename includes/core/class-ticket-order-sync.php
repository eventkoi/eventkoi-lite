<?php
/**
 * Sync ticket orders to local WordPress tables.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ticket Order Sync.
 *
 * Persists order data into the local wp_eventkoi_ticket_orders
 * table for the admin attendees list, QR check-in, and quantity counters.
 */
class Ticket_Order_Sync {

	/**
	 * Marks WooCommerce order notes that were written on the EventKoi order page.
	 *
	 * @var string
	 */
	const WC_ADMIN_NOTE_META = '_eventkoi_admin_note';

	/**
	 * Sync a completed order payload to the local ticket_orders table.
	 *
	 * Each order item with ticket_codes is expanded into one row per code.
	 * Items without codes get a single row. Check-in tokens are generated
	 * locally for QR code support.
	 *
	 * @param array $order Order payload.
	 * @return int Number of rows inserted or updated.
	 */
	public static function sync_order_to_local( $order ) {
		global $wpdb;

		if ( ! is_array( $order ) ) {
			return 0;
		}

		$order_id       = sanitize_text_field( (string) ( $order['order_id'] ?? $order['id'] ?? '' ) );
		$hold_id        = sanitize_text_field( (string) ( $order['hold_id'] ?? ( is_array( $order['metadata'] ?? null ) ? ( $order['metadata']['hold_id'] ?? '' ) : '' ) ) );
		$customer_name  = sanitize_text_field( (string) ( $order['customer_name'] ?? '' ) );
		$customer_email = sanitize_email( (string) ( $order['customer_email'] ?? $order['billing_email'] ?? '' ) );

		// An admin's correction stands over what a later payment event carries.
		$corrected = '' !== $order_id ? Order_Customer::corrected_details( $order_id ) : null;
		if ( $corrected ) {
			$customer_name  = $corrected['name'];
			$customer_email = $corrected['email'];
		}

		$payment_status = sanitize_key( (string) ( $order['status'] ?? $order['payment_status'] ?? 'pending' ) );
		$payment_intent = sanitize_text_field( (string) ( $order['stripe_payment_intent_id'] ?? $order['payment_intent_id'] ?? '' ) );
		$charge_id      = sanitize_text_field( (string) ( $order['charge_id'] ?? '' ) );
		$created_at     = sanitize_text_field( (string) ( $order['created_at'] ?? '' ) );
		$metadata       = isset( $order['metadata'] ) && is_array( $order['metadata'] ) ? $order['metadata'] : array();
		$event_id       = absint( $order['event_id'] ?? ( $metadata['event_id'] ?? 0 ) );
		$currency       = strtoupper( sanitize_text_field( (string) ( $order['currency'] ?? 'USD' ) ) );
		$items          = isset( $order['items'] ) && is_array( $order['items'] ) ? $order['items'] : array();

		if ( '' === $order_id || ! $event_id ) {
			return 0;
		}

		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			$currency = 'USD';
		}

		if ( '' === $created_at ) {
			$created_at = gmdate( 'Y-m-d H:i:s' );
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$count = 0;

		if ( empty( $items ) ) {
			return 0;
		}

		// Attendee details the buyer typed at checkout, keyed by the hold.
		$stashed_attendees = '' !== $hold_id
			? Attendees::get_stashed_checkout_attendees( $hold_id )['attendees']
			: array();

		// A WooCommerce order can complete long after the hold stash expired,
		// so fall back to the copy saved on the order itself.
		if ( empty( $stashed_attendees ) && function_exists( 'wc_get_order' ) && preg_match( '/^wc_(\d+)/', (string) $order_id, $wc_match ) ) {
			$wc_order = wc_get_order( (int) $wc_match[1] );
			$wc_copy  = $wc_order ? $wc_order->get_meta( '_eventkoi_attendees' ) : null;
			if ( is_array( $wc_copy ) && ! empty( $wc_copy ) ) {
				$stashed_attendees = $wc_copy;
			}
		}

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$ticket_id    = absint( $item['ticket_id'] ?? 0 );
			$quantity     = max( 1, absint( $item['quantity'] ?? 1 ) );
			$unit_price   = floatval( $item['price'] ?? $item['unit_amount'] ?? 0 ) / 100;
			$ticket_codes = isset( $item['ticket_codes'] ) && is_array( $item['ticket_codes'] ) ? $item['ticket_codes'] : array();

			if ( ! empty( $ticket_codes ) ) {
				foreach ( array_values( $ticket_codes ) as $seat_index => $code ) {
					$code          = sanitize_text_field( (string) $code );
					$composite_key = $order_id . ':' . $ticket_id . ':' . $code;
					$row           = array(
						'event_id'          => $event_id,
						'ticket_id'         => $ticket_id,
						'order_id'          => $composite_key,
						'customer_name'     => $customer_name,
						'customer_email'    => $customer_email,
						'quantity'          => 1,
						'unit_price'        => $unit_price,
						'total_amount'      => $unit_price,
						'currency'          => $currency,
						'payment_status'    => $payment_status,
						'payment_intent_id' => $payment_intent,
						'charge_id'         => $charge_id,
						'checkin_token'     => $code,
						'created_at'        => $created_at,
					);
					$attendee      = Attendees::resolve_seat_attendee( $item, $seat_index, $stashed_attendees );
					if ( $attendee ) {
						$row['attendee_name']  = $attendee['name'];
						$row['attendee_email'] = $attendee['email'];
					}
					$count += self::upsert_row( $table, $row );
				}
			} else {
				$composite_key = $order_id . ':' . $ticket_id;
				$total_amount  = $unit_price * $quantity;
				$token         = self::generate_checkin_token();
				$row           = array(
					'event_id'          => $event_id,
					'ticket_id'         => $ticket_id,
					'order_id'          => $composite_key,
					'customer_name'     => $customer_name,
					'customer_email'    => $customer_email,
					'quantity'          => $quantity,
					'unit_price'        => $unit_price,
					'total_amount'      => $total_amount,
					'currency'          => $currency,
					'payment_status'    => $payment_status,
					'payment_intent_id' => $payment_intent,
					'charge_id'         => $charge_id,
					'checkin_token'     => $token,
					'created_at'        => $created_at,
				);
				$attendee      = Attendees::resolve_seat_attendee( $item, 0, $stashed_attendees );
				if ( $attendee ) {
					$row['attendee_name']  = $attendee['name'];
					$row['attendee_email'] = $attendee['email'];
				}
				$count += self::upsert_row( $table, $row );
			}
		}

		if ( $count > 0 ) {
			// Release any inventory holds for this event once real order rows exist.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$table} WHERE event_id = %d AND payment_status = 'hold' AND customer_email = %s AND created_at <= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$event_id,
					$customer_email,
					gmdate( 'Y-m-d H:i:s' )
				)
			);

			// The line above leaves places kept for other orders that wait for their money.
			\EventKoi\API\Tickets::release_inventory_holds( $hold_id );

			self::sync_quantity_sold( $event_id, $items );
		}

		return $count;
	}

	/**
	 * Sync multiple orders to local (bulk).
	 *
	 * Pre-fetches existing order_ids in a single query to avoid N+1 SELECT
	 * lookups during upsert.
	 *
	 * @param array $orders Array of order payloads.
	 * @return int Total rows inserted or updated.
	 */
	public static function sync_orders_to_local( $orders ) {
		if ( ! is_array( $orders ) || empty( $orders ) ) {
			return 0;
		}

		global $wpdb;

		// Collect all composite keys that will be upserted.
		$all_keys = array();
		foreach ( $orders as $order ) {
			if ( ! is_array( $order ) ) {
				continue;
			}
			$oid   = sanitize_text_field( (string) ( $order['order_id'] ?? $order['id'] ?? '' ) );
			$items = isset( $order['items'] ) && is_array( $order['items'] ) ? $order['items'] : array();
			if ( '' === $oid || empty( $items ) ) {
				continue;
			}
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$tid   = absint( $item['ticket_id'] ?? 0 );
				$codes = isset( $item['ticket_codes'] ) && is_array( $item['ticket_codes'] ) ? $item['ticket_codes'] : array();
				if ( ! empty( $codes ) ) {
					foreach ( $codes as $code ) {
						$all_keys[] = $oid . ':' . $tid . ':' . sanitize_text_field( (string) $code );
					}
				} else {
					$all_keys[] = $oid . ':' . $tid;
				}
			}
		}

		// Pre-fetch existing rows in one query instead of per-row SELECTs.
		if ( ! empty( $all_keys ) ) {
			$table        = $wpdb->prefix . 'eventkoi_ticket_orders';
			$placeholders = implode( ',', array_fill( 0, count( $all_keys ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$existing_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, order_id FROM {$table} WHERE order_id IN ({$placeholders})",
					...$all_keys
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$existing_map = array();
			if ( $existing_rows ) {
				foreach ( $existing_rows as $row ) {
					$existing_map[ $row->order_id ] = absint( $row->id );
				}
			}
			self::$prefetched_ids = $existing_map;
		}

		// try/finally so the prefetched_ids static is always cleared even if
		// sync_order_to_local throws. In persistent runners a stale map would
		// otherwise cause the next batch to short-circuit with null IDs and
		// INSERT duplicates.
		$total = 0;
		try {
			foreach ( $orders as $order ) {
				$total += self::sync_order_to_local( $order );
			}
		} finally {
			self::$prefetched_ids = null;
		}

		return $total;
	}

	/**
	 * Pre-fetched order ID map for batch sync.
	 *
	 * @var array|null
	 */
	private static $prefetched_ids = null;

	/**
	 * Update local ticket_orders rows after a successful refund.
	 *
	 * Matches rows by edge order ID prefix (order_id LIKE) or by charge_id
	 * when the optional $charge_id parameter is provided.
	 *
	 * @param string $order_id      Edge order ID (can be empty when charge_id is provided).
	 * @param string $new_status    New payment status (refunded, partially_refunded).
	 * @param float  $refund_amount Refund amount in major currency units.
	 * @param array  $refund_items  Refunded items with ticket_id and quantity.
	 * @param string $charge_id     Optional. Stripe charge ID to match rows when edge order ID is unavailable.
	 * @return int Number of rows updated.
	 */
	public static function sync_refund_to_local( $order_id, $new_status, $refund_amount, $refund_items = array(), $charge_id = '' ) {
		global $wpdb;

		$order_id   = sanitize_text_field( (string) $order_id );
		$charge_id  = sanitize_text_field( (string) $charge_id );
		$new_status = sanitize_key( (string) $new_status );

		if ( '' === $order_id && '' === $charge_id ) {
			return 0;
		}

		$table                      = $wpdb->prefix . 'eventkoi_ticket_orders';
		$is_itemized_partial_refund = 'partially_refunded' === $new_status && self::has_retirable_refund_items( $refund_items );

		// The refund_amount values of an order always add up to its refund, because
		// stats queries sum them. A full refund sits on the first row.
		$now         = gmdate( 'Y-m-d H:i:s' );
		$retired_ids = array();

		if ( '' !== $order_id ) {
			if ( $is_itemized_partial_refund ) {
				$update_sql = $wpdb->prepare(
					"UPDATE {$table} SET updated_at = %s WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status <> 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					$order_id,
					$wpdb->esc_like( $order_id ) . ':%'
				);
			} elseif ( 'refunded' === $new_status ) {
				$update_sql = $wpdb->prepare(
					"UPDATE {$table} SET payment_status = %s, refund_amount = 0, checked_in = 0, checked_in_at = NULL, updated_at = %s WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status <> 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$new_status,
					$now,
					$order_id,
					$wpdb->esc_like( $order_id ) . ':%'
				);
			} else {
				$update_sql = $wpdb->prepare(
					"UPDATE {$table} SET payment_status = CASE WHEN payment_status = 'refunded' THEN payment_status ELSE %s END, updated_at = %s WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status <> 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$new_status,
					$now,
					$order_id,
					$wpdb->esc_like( $order_id ) . ':%'
				);
			}

			// Skip archived rows so archive state survives late refund syncs.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- SQL is prepared above based on refund type.
			$updated = $wpdb->query( $update_sql );
			if ( $is_itemized_partial_refund ) {
				$retired_ids = self::mark_refunded_ticket_rows( $table, $refund_items, $order_id, '', $now );
				$updated    += count( $retired_ids );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$first_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE order_id = %s OR order_id LIKE %s ORDER BY id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$order_id,
					$wpdb->esc_like( $order_id ) . ':%'
				)
			);
			if ( $first_id && 'refunded' === $new_status ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $table, array( 'refund_amount' => floatval( $refund_amount ) ), array( 'id' => absint( $first_id ) ) );
			}
		} else {
			if ( $is_itemized_partial_refund ) {
				$update_sql = $wpdb->prepare(
					"UPDATE {$table} SET updated_at = %s WHERE charge_id = %s AND payment_status <> 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					$charge_id
				);
			} elseif ( 'refunded' === $new_status ) {
				$update_sql = $wpdb->prepare(
					"UPDATE {$table} SET payment_status = %s, refund_amount = 0, checked_in = 0, checked_in_at = NULL, updated_at = %s WHERE charge_id = %s AND payment_status <> 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$new_status,
					$now,
					$charge_id
				);
			} else {
				$update_sql = $wpdb->prepare(
					"UPDATE {$table} SET payment_status = CASE WHEN payment_status = 'refunded' THEN payment_status ELSE %s END, updated_at = %s WHERE charge_id = %s AND payment_status <> 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$new_status,
					$now,
					$charge_id
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- SQL is prepared above based on refund type.
			$updated = $wpdb->query( $update_sql );
			if ( $is_itemized_partial_refund ) {
				$retired_ids = self::mark_refunded_ticket_rows( $table, $refund_items, '', $charge_id, $now );
				$updated    += count( $retired_ids );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$first_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE charge_id = %s ORDER BY id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$charge_id
				)
			);
			if ( $first_id && 'refunded' === $new_status ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $table, array( 'refund_amount' => floatval( $refund_amount ) ), array( 'id' => absint( $first_id ) ) );
			}
		}

		if ( 'refunded' !== $new_status ) {
			self::assign_partial_refund( $table, $order_id, $charge_id, floatval( $refund_amount ), $retired_ids );
		}

		// Archived tickets stay archived, but come back as refunded when unarchived.
		if ( 'refunded' === $new_status ) {
			self::mark_archived_rows_refunded( $order_id, $charge_id );
		}

		self::recount_restocked_tickets( $refund_items );

		return absint( $updated );
	}

	/**
	 * Remember a full refund on archived tickets, so unarchiving never makes them valid again.
	 *
	 * @param string $order_id  Base order ID.
	 * @param string $charge_id Stripe charge ID, used when there is no order ID.
	 * @return void
	 */
	public static function mark_archived_rows_refunded( $order_id, $charge_id = '' ) {
		global $wpdb;

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		if ( '' === (string) $order_id ) {
			if ( '' !== (string) $charge_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET archived_prev_status = 'refunded', checked_in = 0, checked_in_at = NULL WHERE charge_id = %s AND payment_status = 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$charge_id
					)
				);
			}
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET archived_prev_status = 'refunded', checked_in = 0, checked_in_at = NULL WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status = 'archived'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$wpdb->esc_like( $order_id ) . ':%'
			)
		);
	}

	/**
	 * Recount the sold tickets of refunded items that go back on sale.
	 *
	 * Counting the remaining paid rows gives the same number however many
	 * WooCommerce or Stripe events report the same refund. Subtracting the
	 * refunded quantity gave tickets back once per event.
	 *
	 * @param mixed $refund_items Refunded items payload.
	 * @return void
	 */
	private static function recount_restocked_tickets( $refund_items ) {
		global $wpdb;

		if ( empty( $refund_items ) || ! is_array( $refund_items ) ) {
			return;
		}

		$table = $wpdb->prefix . 'eventkoi_tickets';

		foreach ( $refund_items as $refund_item ) {
			if ( ! is_array( $refund_item ) || ! self::refund_item_boolean( $refund_item['restock_tickets'] ?? true ) ) {
				continue;
			}

			$ticket_id = absint( $refund_item['ticket_id'] ?? 0 );
			if ( ! $ticket_id || ! absint( $refund_item['quantity'] ?? 0 ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Event of the refunded ticket type.
			$event_id = absint( $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$table} WHERE id = %d", $ticket_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $event_id ) {
				self::sync_quantity_sold( $event_id, array( array( 'ticket_id' => $ticket_id ) ) );
			}
		}
	}

	/**
	 * Determine whether a refund payload identifies concrete ticket rows.
	 *
	 * @param mixed $refund_items Refunded items payload.
	 * @return bool
	 */
	private static function has_retirable_refund_items( $refund_items ) {
		if ( empty( $refund_items ) || ! is_array( $refund_items ) ) {
			return false;
		}

		foreach ( $refund_items as $refund_item ) {
			if ( ! is_array( $refund_item ) ) {
				continue;
			}

			if (
				absint( $refund_item['ticket_id'] ?? 0 ) > 0 &&
				absint( $refund_item['quantity'] ?? 0 ) > 0 &&
				self::should_retire_refunded_ticket_rows( $refund_item )
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Determine if a refunded item should disable corresponding ticket rows.
	 *
	 * @param array $refund_item Refunded item payload.
	 * @return bool
	 */
	private static function should_retire_refunded_ticket_rows( array $refund_item ) {
		if ( array_key_exists( 'retire_ticket_rows', $refund_item ) ) {
			return self::refund_item_boolean( $refund_item['retire_ticket_rows'] );
		}

		if ( array_key_exists( 'restock_tickets', $refund_item ) ) {
			return self::refund_item_boolean( $refund_item['restock_tickets'] );
		}

		return true;
	}

	/**
	 * Normalize refund-item booleans that may arrive from REST or webhooks.
	 *
	 * @param mixed $value Boolean-like value.
	 * @return bool
	 */
	private static function refund_item_boolean( $value ) {
		return rest_sanitize_boolean( $value );
	}

	/**
	 * Record a partial refund on the tickets it was for.
	 *
	 * Refunded rows no longer count as earnings, so their refund has to sit on
	 * them. On another row it would be taken off the earnings a second time.
	 *
	 * @param string $table         Ticket orders table.
	 * @param string $order_id      Base order ID, empty to match by charge.
	 * @param string $charge_id     Stripe charge ID.
	 * @param float  $refund_amount Total refunded on the order so far, in major currency units.
	 * @param int[]  $retired_ids   Rows this refund marked as refunded.
	 * @return void
	 */
	private static function assign_partial_refund( $table, $order_id, $charge_id, $refund_amount, array $retired_ids ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( '' !== $order_id ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, payment_status, archived_prev_status, total_amount, refund_amount FROM {$table} WHERE order_id = %s OR order_id LIKE %s ORDER BY id ASC",
					$order_id,
					$wpdb->esc_like( $order_id ) . ':%'
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, payment_status, archived_prev_status, total_amount, refund_amount FROM {$table} WHERE charge_id = %s ORDER BY id ASC",
					$charge_id
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( empty( $rows ) ) {
			return;
		}

		// Whole cents, so sums compare exactly.
		$stored   = array();
		$prices   = array();
		$retired  = array();
		$refunded = array();
		$unpaid   = array();
		$valid    = 0;

		foreach ( $rows as $row ) {
			$id            = absint( $row->id );
			$stored[ $id ] = (int) round( (float) $row->refund_amount * 100 );
			$prices[ $id ] = (int) round( (float) $row->total_amount * 100 );

			if ( in_array( $id, $retired_ids, true ) ) {
				$retired[] = $id;
			} elseif ( 'refunded' === $row->payment_status || ( 'archived' === $row->payment_status && 'refunded' === $row->archived_prev_status ) ) {
				$refunded[] = $id;
				if ( 0 === $stored[ $id ] ) {
					$unpaid[] = $id;
				}
			} elseif ( ! $valid && 'archived' !== $row->payment_status ) {
				$valid = $id;
			}
		}

		$amounts = $stored;

		// Older versions kept the refund on the first row, also when another ticket was refunded.
		foreach ( $unpaid as $unpaid_id ) {
			foreach ( $amounts as $id => $amount ) {
				if ( $id === $unpaid_id || in_array( $id, $unpaid, true ) ) {
					continue;
				}
				$spare = in_array( $id, $refunded, true ) ? max( 0, $amount - $prices[ $id ] ) : $amount;
				$moved = min( $spare, $prices[ $unpaid_id ] - $amounts[ $unpaid_id ] );

				$amounts[ $id ]        -= $moved;
				$amounts[ $unpaid_id ] += $moved;
			}
		}

		$total = (int) round( $refund_amount * 100 );

		// A lower total means an earlier refund was taken back, so start over.
		if ( $total < array_sum( $amounts ) ) {
			$amounts = array_fill_keys( array_keys( $amounts ), 0 );
		}

		$added = $total - array_sum( $amounts );

		if ( empty( $retired ) ) {
			$target              = $valid ? $valid : (int) array_key_first( $amounts );
			$amounts[ $target ] += $added;
		} else {
			$earlier = 0;
			$price   = 0;
			foreach ( $retired as $id ) {
				$earlier       += $amounts[ $id ];
				$price         += $prices[ $id ];
				$amounts[ $id ] = 0;
			}

			// An earlier refund of just an amount stays with a ticket that is still valid.
			$left  = $earlier + $added;
			$carry = $valid ? min( $earlier, max( 0, $left - $price ) ) : 0;
			$left -= $carry;

			if ( $carry ) {
				$amounts[ $valid ] += $carry;
			}

			foreach ( $retired as $id ) {
				$amounts[ $id ] = min( $prices[ $id ], $left );
				$left          -= $amounts[ $id ];
			}

			// Taxes and fees refunded on top of the ticket price.
			$amounts[ $retired[0] ] += $left;
		}

		foreach ( $amounts as $id => $amount ) {
			if ( $amount !== $stored[ $id ] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $table, array( 'refund_amount' => $amount / 100 ), array( 'id' => $id ) );
			}
		}
	}

	/**
	 * Mark the refunded quantity of concrete ticket rows as refunded.
	 *
	 * @param string $table        Local ticket orders table.
	 * @param array  $refund_items Refunded items with ticket_id and quantity.
	 * @param string $order_id     Optional order ID prefix.
	 * @param string $charge_id    Optional charge ID.
	 * @param string $now          Current UTC datetime.
	 * @return int[] IDs of the rows that were marked.
	 */
	private static function mark_refunded_ticket_rows( $table, array $refund_items, $order_id, $charge_id, $now ) {
		global $wpdb;

		// Unused tickets go first, so a guest who is already inside keeps theirs.
		$marked = array();

		foreach ( $refund_items as $refund_item ) {
			if ( ! is_array( $refund_item ) || ! self::should_retire_refunded_ticket_rows( $refund_item ) ) {
				continue;
			}

			$ticket_id = absint( $refund_item['ticket_id'] ?? 0 );
			$qty       = absint( $refund_item['quantity'] ?? 0 );

			if ( ! $ticket_id || ! $qty ) {
				continue;
			}

			if ( '' !== $order_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Select concrete seat rows to retire after itemized refund.
				$row_ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT id FROM {$table} WHERE ( order_id = %s OR order_id LIKE %s ) AND ticket_id = %d AND payment_status <> 'refunded' AND NOT ( payment_status = 'archived' AND COALESCE( archived_prev_status, '' ) = 'refunded' ) ORDER BY checked_in ASC, id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$order_id,
						$wpdb->esc_like( $order_id ) . ':%',
						$ticket_id,
						$qty
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Select concrete seat rows to retire after itemized refund.
				$row_ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT id FROM {$table} WHERE charge_id = %s AND ticket_id = %d AND payment_status <> 'refunded' AND NOT ( payment_status = 'archived' AND COALESCE( archived_prev_status, '' ) = 'refunded' ) ORDER BY checked_in ASC, id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$charge_id,
						$ticket_id,
						$qty
					)
				);
			}

			foreach ( array_map( 'absint', (array) $row_ids ) as $row_id ) {
				if ( ! $row_id ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Update concrete seat row after itemized refund.
				$updated = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET archived_prev_status = CASE WHEN payment_status = 'archived' THEN 'refunded' ELSE archived_prev_status END, payment_status = CASE WHEN payment_status = 'archived' THEN payment_status ELSE 'refunded' END, checked_in = 0, checked_in_at = NULL, updated_at = %s WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$now,
						$row_id
					)
				);

				if ( false !== $updated ) {
					$marked[] = $row_id;
				}
			}
		}

		return $marked;
	}

	/**
	 * Get a ticket order row by checkin_token.
	 *
	 * @param string $token Check-in token.
	 * @return object|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;

		$token = sanitize_text_field( (string) $token );
		if ( '' === $token ) {
			return null;
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Token lookup for QR check-in must be uncached real-time.
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE checkin_token = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$token
			)
		);
	}

	/**
	 * Mark a ticket order row as checked in.
	 *
	 * Uses a conditional UPDATE with a WHERE checked_in = 0 guard so that
	 * two concurrent QR scans of the same code cannot both succeed — only the
	 * first scan flips the row and writes checked_in_at; the second scan
	 * affects zero rows and returns 0.
	 *
	 * @param int $row_id Local ticket_orders row ID.
	 * @return int|false Rows affected (1 = this caller won, 0 = already checked in by a concurrent scan), or false on DB error.
	 */
	public static function mark_checked_in( $row_id ) {
		global $wpdb;

		$row_id = absint( $row_id );
		if ( ! $row_id ) {
			return false;
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$now   = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Conditional update; table name interpolated from prefix.
		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET checked_in = 1, checked_in_at = %s, updated_at = %s WHERE id = %d AND checked_in = 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from the WordPress prefix.
				$now,
				$now,
				$row_id
			)
		);

		if ( false === $result ) {
			return false;
		}

		return (int) $result;
	}

	/**
	 * Create a manual (complimentary) order for an attendee added by an admin.
	 *
	 * Mirrors the checkout row model: one row per seat, each with its own
	 * check-in token, so QR check-in, attendee lists, and availability counts
	 * treat the attendee exactly like a paying customer. Rows are free
	 * (zero amounts) and complete immediately.
	 *
	 * @param int    $event_id       EventKoi event post ID.
	 * @param int    $ticket_id      Ticket row ID.
	 * @param string $customer_name  Attendee name.
	 * @param string $customer_email Attendee email (may be empty).
	 * @param int    $quantity       Seats to add.
	 * @param string $currency       Three-letter ISO currency code.
	 * @param int    $instance_ts    Selected-date instance timestamp, 0 otherwise.
	 * @return array order_id (base ID) and rows (seats created).
	 */
	public static function create_manual_order( $event_id, $ticket_id, $customer_name, $customer_email, $quantity, $currency, $instance_ts = 0 ) {
		global $wpdb;

		$table     = $wpdb->prefix . 'eventkoi_ticket_orders';
		$event_id  = absint( $event_id );
		$ticket_id = absint( $ticket_id );
		$quantity  = max( 1, absint( $quantity ) );
		$base_id   = 'manual_' . strtolower( substr( str_replace( array( '.', ',' ), '', uniqid( '', true ) ), -12 ) );
		$created   = gmdate( 'Y-m-d H:i:s' );
		$rows      = 0;
		$tokens    = array();

		for ( $seat = 1; $seat <= $quantity; $seat++ ) {
			$seat_order_id = $base_id . ':' . $ticket_id . ( 1 === $seat ? '' : ':seat_' . $seat );
			$token         = self::generate_checkin_token();
			$inserted      = self::upsert_row(
				$table,
				array(
					'event_id'       => $event_id,
					'instance_ts'    => absint( $instance_ts ),
					'ticket_id'      => $ticket_id,
					'order_id'       => $seat_order_id,
					'customer_name'  => sanitize_text_field( $customer_name ),
					'customer_email' => sanitize_email( $customer_email ),
					'quantity'       => 1,
					'unit_price'     => 0,
					'total_amount'   => 0,
					'currency'       => strtoupper( sanitize_text_field( $currency ) ),
					'payment_status' => 'complete',
					'checkin_token'  => $token,
					'created_at'     => $created,
				)
			);

			$rows += $inserted;
			if ( $inserted ) {
				$tokens[] = $token;
			}
		}

		if ( $rows > 0 ) {
			self::sync_quantity_sold( $event_id, array( array( 'ticket_id' => $ticket_id ) ) );
			self::create_manual_order_parent( $base_id, $ticket_id, $quantity, $customer_name, $customer_email, $currency, $tokens );
		}

		return array(
			'order_id' => $base_id,
			'rows'     => $rows,
		);
	}

	/**
	 * Create the parent eventkoi_orders row for a manual order.
	 *
	 * Seat rows alone leave the order without notes support or an orders-list
	 * entry: the single-order view falls back to the rows-only shape, which
	 * renders an empty Activity panel with no way to add notes. Mirrors the
	 * parent row the free-checkout flow writes, keyed on checkout_id so the
	 * existing base-id lookups resolve it.
	 *
	 * @param string $base_id        Manual order base ID (manual_xxx).
	 * @param int    $ticket_id      Ticket ID.
	 * @param int    $quantity       Seats created.
	 * @param string $customer_name  Customer name.
	 * @param string $customer_email Customer email.
	 * @param string $currency       Three-letter ISO currency code.
	 * @param array  $tokens         Per-seat check-in tokens written for this order.
	 * @return void
	 */
	private static function create_manual_order_parent( $base_id, $ticket_id, $quantity, $customer_name, $customer_email, $currency, $tokens = array() ) {
		$now = time();

		\EKLIB\StellarWP\DB\DB::table( 'eventkoi_orders' )->upsert(
			array(
				'checkout_id'    => (string) $base_id,
				'ticket_id'      => absint( $ticket_id ),
				'quantity'       => absint( $quantity ),
				'subtotal'       => 0,
				'total'          => 0,
				'item_price'     => 0,
				'currency'       => strtolower( sanitize_text_field( $currency ) ),
				'payment_status' => 'complete',
				'status'         => 'complete',
				'created'        => $now,
				'expires'        => $now,
				'last_updated'   => $now,
				'live'           => eventkoi_live_mode_enabled() ? 1 : 0,
				'billing_name'   => sanitize_text_field( $customer_name ),
				'billing_email'  => sanitize_email( $customer_email ),
				'gateway'        => 'manual',
			),
			array( 'checkout_id' )
		);

		$order_row = \EKLIB\StellarWP\DB\DB::table( 'eventkoi_orders' )->where( 'checkout_id', (string) $base_id )->get();

		if ( $order_row && ! empty( $order_row->id ) ) {
			$orders = new Orders();
			$orders->add_note( absint( $order_row->id ), 'order_completed' );

			// The confirmation email embeds one QR code per order. Like the
			// checkout flows, a single seat reuses its own token so the emailed
			// code and the attendees row match; more seats get a group code.
			$tokens      = array_values( array_filter( array_map( 'strval', (array) $tokens ) ) );
			$master_code = 1 === count( $tokens ) ? $tokens[0] : self::generate_checkin_token();
			$orders->add_note( absint( $order_row->id ), 'master_checkin_code', $master_code );
		}
	}

	/**
	 * Update quantity_sold on local tickets table from order items.
	 *
	 * @param int   $event_id Event ID.
	 * @param array $items    Order items with ticket_id and quantity.
	 * @return void
	 */
	public static function sync_quantity_sold( $event_id, $items ) {
		global $wpdb;

		$ticket_table = $wpdb->prefix . 'eventkoi_tickets';
		$orders_table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$event_id     = absint( $event_id );

		if ( ! $event_id ) {
			return;
		}

		$ticket_ids = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['ticket_id'] ) ) {
				$ticket_ids[] = absint( $item['ticket_id'] );
			}
		}

		$ticket_ids = array_unique( array_filter( $ticket_ids ) );
		if ( empty( $ticket_ids ) ) {
			return;
		}

		foreach ( $ticket_ids as $ticket_id ) {
			// Count completed rows in local table as source of truth for local sold count.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recounts sold qty from local orders for accuracy.
			$sold = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(quantity), 0) FROM {$orders_table} WHERE ticket_id = %d AND event_id = %d AND payment_status IN ('complete', 'completed', 'succeeded', 'partially_refunded')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$ticket_id,
					$event_id
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Syncs local sold count from order rows.
			$wpdb->update(
				$ticket_table,
				array( 'quantity_sold' => absint( $sold ) ),
				array(
					'id'       => $ticket_id,
					'event_id' => $event_id,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Insert or update a single ticket_orders row.
	 *
	 * @param string $table Table name with prefix.
	 * @param array  $data  Row data.
	 * @return int 1 if inserted/updated, 0 otherwise.
	 */
	private static function upsert_row( $table, $data ) {
		global $wpdb;

		$order_id = $data['order_id'] ?? '';
		if ( '' === $order_id ) {
			return 0;
		}

		// Use prefetched map when available (batch sync), otherwise single query.
		if ( null !== self::$prefetched_ids ) {
			$existing = self::$prefetched_ids[ $order_id ] ?? null;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Check for existing row before insert/update.
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE order_id = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$order_id
				)
			);
		}

		if ( $existing ) {
			$update_data = $data;
			// Attendee details are captured on the first write and may be edited
			// by an admin afterwards; a later re-sync must not undo either.
			unset( $update_data['order_id'], $update_data['created_at'], $update_data['checkin_token'], $update_data['attendee_name'], $update_data['attendee_email'], $update_data['attendee_meta'] );
			$update_data['updated_at'] = gmdate( 'Y-m-d H:i:s' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Updates local cache row from edge data.
			$wpdb->update( $table, $update_data, array( 'id' => absint( $existing ) ) );
			return 0;
		}

		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Inserts local cache row from edge data.
		$result = $wpdb->insert( $table, $data );
		return $result ? 1 : 0;
	}

	/**
	 * Generate a short unique check-in token.
	 *
	 * Uses the same human-friendly base32 alphabet as RSVP tokens.
	 *
	 * @return string 12-character token.
	 */
	private static function generate_checkin_token() {
		global $wpdb;

		$table        = $wpdb->prefix . 'eventkoi_ticket_orders';
		$max_attempts = 5;

		for ( $i = 0; $i < $max_attempts; $i++ ) {
			$token = substr( self::base32_encode( random_bytes( 8 ) ), 0, 12 );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Token uniqueness check must be uncached.
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE checkin_token = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$token
				)
			);

			if ( ! $exists ) {
				return $token;
			}
		}

		return substr( self::base32_encode( random_bytes( 8 ) ), 0, 12 );
	}

	/**
	 * Base32 encode bytes using a human-friendly alphabet.
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	private static function base32_encode( $bytes ) {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$buffer   = 0;
		$bits     = 0;
		$output   = '';

		$length = strlen( $bytes );
		for ( $i = 0; $i < $length; $i++ ) {
			$buffer = ( $buffer << 8 ) | ord( $bytes[ $i ] );
			$bits  += 8;

			while ( $bits >= 5 ) {
				$index   = ( $buffer >> ( $bits - 5 ) ) & 31;
				$output .= $alphabet[ $index ];
				$bits   -= 5;
			}
		}

		if ( $bits > 0 ) {
			$index   = ( $buffer << ( 5 - $bits ) ) & 31;
			$output .= $alphabet[ $index ];
		}

		return $output;
	}

	/**
	 * Build normalized WooCommerce order notes for the EventKoi order detail UI.
	 *
	 * @param int $wc_order_id WooCommerce order ID.
	 * @return array
	 */
	public static function get_wc_order_notes_payload( $wc_order_id ) {
		if ( ! function_exists( 'wc_get_order_notes' ) ) {
			return array();
		}

		$notes = wc_get_order_notes(
			array(
				'order_id' => absint( $wc_order_id ),
				'limit'    => 50,
				'orderby'  => 'date_created',
				'order'    => 'ASC',
			)
		);

		$payload = array();
		foreach ( (array) $notes as $note ) {
			$date_created = isset( $note->date_created ) ? $note->date_created : null;
			$created      = is_object( $date_created ) && method_exists( $date_created, 'getTimestamp' )
				? gmdate( 'Y-m-d\TH:i:s\Z', $date_created->getTimestamp() )
				: '';
			$note_key     = ! empty( $note->customer_note ) ? 'customer_note' : 'system_note';
			if ( ! empty( $note->id ) && get_comment_meta( absint( $note->id ), self::WC_ADMIN_NOTE_META, true ) ) {
				$note_key = 'admin_note';
			}
			$payload[] = array(
				'id'         => absint( $note->id ?? 0 ),
				'note_key'   => $note_key,
				'note_value' => wp_strip_all_tags( (string) ( $note->content ?? '' ) ),
				'type'       => ! empty( $note->customer_note ) ? 'customer' : 'system',
				'created_at' => $created,
				'created'    => $created,
			);
		}

		return $payload;
	}

	/**
	 * Whether a WooCommerce order holds EventKoi tickets.
	 *
	 * @param object $wc_order WooCommerce order.
	 * @return bool
	 */
	public static function is_eventkoi_wc_order( $wc_order ) {
		global $wpdb;

		if ( ! is_object( $wc_order ) || ! method_exists( $wc_order, 'get_id' ) ) {
			return false;
		}
		if ( method_exists( $wc_order, 'get_meta' ) && absint( $wc_order->get_meta( '_eventkoi_event_id' ) ) ) {
			return true;
		}

		$base_id = 'wc_' . absint( $wc_order->get_id() );
		$table   = $wpdb->prefix . 'eventkoi_ticket_orders';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE order_id = %s OR order_id LIKE %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$base_id,
				$wpdb->esc_like( $base_id ) . ':%'
			)
		);
	}

	/**
	 * Save a note written on the EventKoi order page as a private WooCommerce order note.
	 *
	 * @param int    $wc_order_id WooCommerce order ID.
	 * @param string $note        Note text.
	 * @return bool Whether the note was saved.
	 */
	public static function add_wc_admin_note( $wc_order_id, $note ) {
		$wc_order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $wc_order_id ) ) : false;
		if ( ! self::is_eventkoi_wc_order( $wc_order ) || ! method_exists( $wc_order, 'add_order_note' ) ) {
			return false;
		}

		$note_id = absint( $wc_order->add_order_note( $note, 0, true ) );
		if ( ! $note_id ) {
			return false;
		}

		update_comment_meta( $note_id, self::WC_ADMIN_NOTE_META, 1 );

		return true;
	}

	/**
	 * Delete local order rows by order_id.
	 *
	 * @param string $order_id Order ID (e.g. "wc_123").
	 * @return int Number of rows deleted.
	 */
	public static function delete_local_order( $order_id ) {
		global $wpdb;

		$order_id = sanitize_text_field( (string) $order_id );
		if ( '' === $order_id ) {
			return 0;
		}

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		// Local rows use composite keys (e.g. "uuid:ticket_id:code"), so match by prefix.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes archived order rows.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE order_id = %s OR order_id LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$order_id,
				$wpdb->esc_like( $order_id ) . ':%'
			)
		);

		return absint( $deleted );
	}
}
