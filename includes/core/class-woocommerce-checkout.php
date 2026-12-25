<?php
/**
 * WooCommerce ticket checkout integration.
 *
 * Uses WooCommerce's standard cart/checkout flow with a hidden virtual
 * product as a ticket proxy, giving customers the full checkout UX.
 * Syncs completed orders to the local database and handles refunds.
 *
 * @package EventKoi\Core
 */

namespace EventKoi\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Checkout handler.
 */
class WooCommerce_Checkout {

	/**
	 * Human-friendly code alphabet (no ambiguous chars: 0, O, 1, I).
	 */
	const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	const CODE_LENGTH   = 12;

	/**
	 * Session key for EventKoi checkout data.
	 */
	const SESSION_KEY = 'eventkoi_checkout';

	/**
	 * Init.
	 *
	 * Defers WC hook registration until `woocommerce_loaded` because the
	 * EventKoi bootstrap runs before WooCommerce is loaded.
	 */
	public function __construct() {
		// All WC-dependent hooks must wait until WC is loaded.
		add_action( 'woocommerce_loaded', array( __CLASS__, 'register_wc_hooks' ) );
	}

	/**
	 * Register all WooCommerce-dependent hooks.
	 */
	public static function register_wc_hooks() {
		// Hide the internal ticket proxy product from WP admin so it
		// cannot be accidentally edited or deleted by store owners.
		add_action( 'pre_get_posts', array( __CLASS__, 'hide_ticket_product_from_admin' ) );
		add_filter( 'wp_count_posts', array( __CLASS__, 'adjust_product_counts' ), 10, 3 );

		// Prevent WC from redirecting checkout → cart when we have a pending token.
		add_filter( 'woocommerce_checkout_redirect_empty_cart', array( __CLASS__, 'maybe_allow_empty_cart_checkout' ) );

		// Populate cart from token on template_redirect, before WC's check (priority 10).
		add_action( 'template_redirect', array( __CLASS__, 'maybe_setup_cart_from_token' ), 1 );

		// Cart/checkout hooks.
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'set_cart_item_prices' ), 20 );
		add_filter( 'woocommerce_cart_item_name', array( __CLASS__, 'filter_cart_item_name' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_thumbnail', array( __CLASS__, 'filter_cart_item_thumbnail' ), 10, 3 );
		add_filter( 'woocommerce_product_get_image_id', array( __CLASS__, 'suppress_proxy_product_image' ), 10, 2 );
		add_filter( 'woocommerce_store_api_cart_item_images', array( __CLASS__, 'filter_store_api_cart_item_images' ), 10, 2 );
		add_filter( 'woocommerce_order_item_thumbnail', array( __CLASS__, 'filter_order_item_thumbnail' ), 10, 2 );
		add_filter( 'woocommerce_email_order_items_args', array( __CLASS__, 'filter_email_order_items_args' ) );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'filter_cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_quantity', array( __CLASS__, 'lock_classic_cart_quantity' ), 10, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( __CLASS__, 'lock_block_cart_quantity' ), 10, 3 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( __CLASS__, 'keep_ticket_quantity' ), 10, 4 );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'drop_tickets_from_other_checkouts' ) );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'add_order_item_meta' ), 10, 4 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'hold_order_places' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'hold_order_places' ), 5 );
		add_action( 'woocommerce_before_pay_action', array( __CLASS__, 'check_places_before_paying' ) );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'attach_order_meta' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'attach_order_meta' ) );

		// Payment/completion hooks. Issue tickets as soon as WC considers the
		// order actionable so every gateway works out of the box:
		// - woocommerce_payment_complete: online gateways (Stripe, PayPal, …).
		// - woocommerce_order_status_processing: offline gateways (COD, BACS, …)
		//   that skip payment_complete and land directly in "processing".
		// - woocommerce_order_status_completed: admin manual completion.
		// on_payment_complete() is idempotent via the _eventkoi_synced guard,
		// and auto-completes the order after syncing so the final status is
		// always "completed".
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_payment_complete' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_payment_complete' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_payment_complete' ) );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_order_refunded' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status_changed' ), 10, 4 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'maybe_redirect_to_event_page' ), 5 );

		// Attendee names next to each ticket line on the admin order screen.
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'render_admin_item_attendees' ), 10, 2 );

		// Delete local EK orders when a WC order is permanently deleted.
		add_action( 'woocommerce_before_delete_order', array( __CLASS__, 'on_order_deleted' ), 10, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_order_post_deleted' ) );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'on_order_trashed' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_order_trashed' ) );

		// Tickets that an earlier version marked as refunded by mistake.
		add_action( 'admin_init', array( __CLASS__, 'repair_refund_marks' ) );
	}

	/**
	 * Check whether WooCommerce checkout method is active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}

		$settings = Settings::get();

		return 'woocommerce' === ( $settings['ticket_checkout_method'] ?? '' );
	}

	/**
	 * Hide the internal ticket proxy product from admin product lists
	 * so store owners cannot accidentally edit or delete it.
	 *
	 * @param \WP_Query $query The current query.
	 */
	public static function hide_ticket_product_from_admin( $query ) {
		if ( ! is_admin() ) {
			return;
		}

		$post_type = $query->get( 'post_type' );
		if ( 'product' !== $post_type ) {
			return;
		}

		$product_id = (int) get_option( 'eventkoi_wc_ticket_product_id', 0 );
		if ( ! $product_id ) {
			return;
		}

		$excluded = $query->get( 'post__not_in' );
		if ( ! is_array( $excluded ) ) {
			$excluded = array();
		}
		$excluded[] = $product_id;
		$query->set( 'post__not_in', $excluded );
	}

	/**
	 * Adjust product status counts so the hidden proxy product is not
	 * reflected in the admin list-table tabs (All, Published, etc.).
	 *
	 * @param object $counts  Post counts keyed by status.
	 * @param string $type    Post type.
	 * @param string $perm    Permission context.
	 * @return object
	 */
	public static function adjust_product_counts( $counts, $type, $perm ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( 'product' !== $type || ! is_admin() ) {
			return $counts;
		}

		$product_id = (int) get_option( 'eventkoi_wc_ticket_product_id', 0 );
		if ( ! $product_id ) {
			return $counts;
		}

		$status = get_post_status( $product_id );
		if ( $status && isset( $counts->$status ) ) {
			$counts->$status = max( 0, $counts->$status - 1 );
		}

		return $counts;
	}

	/**
	 * Get or create the hidden virtual product used as a ticket proxy.
	 *
	 * @return int Product ID.
	 */
	private static function get_ticket_product_id() {
		$product_id = (int) get_option( 'eventkoi_wc_ticket_product_id', 0 );

		if ( $product_id && get_post_type( $product_id ) === 'product' && get_post_status( $product_id ) !== 'trash' ) {
			// Ensure the product is published (not private) so it's purchasable.
			if ( 'publish' !== get_post_status( $product_id ) ) {
				wp_update_post(
					array(
						'ID'          => $product_id,
						'post_status' => 'publish',
					)
				);
			}
			return $product_id;
		}

		$product = new \WC_Product_Simple();
		$product->set_name( 'EventKoi Ticket' );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_virtual( true );
		$product->set_sold_individually( false );
		$product->set_price( 0 );
		$product->set_regular_price( 0 );
		$product->save();

		$product_id = $product->get_id();
		update_option( 'eventkoi_wc_ticket_product_id', $product_id, false );

		return $product_id;
	}

	/**
	 * Create a WC cart-based checkout for an EventKoi ticket purchase.
	 *
	 * Stores checkout data in a transient and returns a tokenized URL.
	 * The cart is populated on page load via `maybe_setup_cart_from_token()`,
	 * because WC sessions created in REST API context are not shared with
	 * the user's browser session.
	 *
	 * @param array $args Checkout arguments.
	 * @return array|\WP_Error Checkout URL on success.
	 */
	public static function create_checkout_order( $args ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new \WP_Error( 'wc_unavailable', __( 'WooCommerce is not active.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$checkout_url = self::get_checkout_url();
		if ( is_wp_error( $checkout_url ) ) {
			return $checkout_url;
		}

		$event_id      = absint( $args['event_id'] ?? 0 );
		$event_title   = sanitize_text_field( (string) ( $args['event_title'] ?? '' ) );
		$instance_ts   = absint( $args['instance_ts'] ?? 0 );

		// A single-package event is sold as one unit, so never bind a checkout to
		// one day even if a per-day instance was somehow supplied.
		if ( Event::is_package_event( $event_id ) ) {
			$instance_ts = 0;
		}
		$email         = sanitize_email( (string) ( $args['email'] ?? '' ) );
		$first_name    = sanitize_text_field( (string) ( $args['first_name'] ?? '' ) );
		$last_name     = sanitize_text_field( (string) ( $args['last_name'] ?? '' ) );
		$items         = (array) ( $args['items'] ?? array() );
		$return_url    = esc_url_raw( (string) ( $args['return_url'] ?? '' ) );
		$wp_user_id    = absint( $args['wp_user_id'] ?? 0 );
		$wp_user_label = sanitize_text_field( (string) ( $args['wp_user_label'] ?? '' ) );

		$product_id = self::get_ticket_product_id();
		if ( ! $product_id ) {
			return new \WP_Error( 'product_error', __( 'Could not create ticket product.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		// Generate ticket codes and master checkin code.
		$master_checkin_code = self::generate_unique_code();
		$all_ticket_items    = array();

		foreach ( $items as $item ) {
			$ticket_id   = absint( $item['ticket_id'] ?? 0 );
			$ticket_name = sanitize_text_field( (string) ( $item['name'] ?? 'Ticket' ) );
			$quantity    = max( 1, absint( $item['quantity'] ?? 1 ) );
			$unit_cents  = absint( $item['unit_amount'] ?? 0 );

			// Generate one code per ticket seat.
			$ticket_codes = array();
			for ( $i = 0; $i < $quantity; $i++ ) {
				$ticket_codes[] = self::generate_unique_code();
			}

			$all_ticket_items[] = array(
				'ticket_id'   => $ticket_id,
				'name'        => $ticket_name,
				'description' => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
				'quantity'    => $quantity,
				'unit_amount' => $unit_cents,
				'codes'       => $ticket_codes,
			);
		}

		// Store checkout data in a transient (one-time token).
		$token         = wp_generate_password( 32, false );
		$checkout_data = array(
			'product_id'          => $product_id,
			'event_id'            => $event_id,
			'event_title'         => $event_title,
			'instance_ts'         => $instance_ts,
			'email'               => $email,
			'first_name'          => $first_name,
			'last_name'           => $last_name,
			'return_url'          => $return_url,
			'wp_user_id'          => $wp_user_id,
			'wp_user_label'       => $wp_user_label,
			'master_checkin_code' => $master_checkin_code,
			'ticket_items'        => $all_ticket_items,
			'checkout_key'        => wp_generate_uuid4(),
			'checkout_fields'     => is_array( $args['checkout_fields'] ?? null ) ? $args['checkout_fields'] : array(),
			'terms_consent'       => is_array( $args['terms_consent'] ?? null ) ? $args['terms_consent'] : null,
			'hold_id'             => sanitize_text_field( (string) ( $args['hold_id'] ?? '' ) ),
		);

		set_transient( 'eventkoi_cart_' . $token, $checkout_data, \EventKoi\API\Tickets::HOLD_DURATION );

		// Return tokenized checkout URL — cart will be populated on page load.
		$checkout_url = add_query_arg( 'ek_cart', $token, $checkout_url );

		return array(
			'hosted_url'  => $checkout_url,
			'wc_order_id' => 0,
		);
	}

	/**
	 * Get the WooCommerce checkout URL only when the checkout page can render.
	 *
	 * @return string|\WP_Error Checkout URL on success.
	 */
	private static function get_checkout_url() {
		if ( ! function_exists( 'wc_get_checkout_url' ) ) {
			return new \WP_Error( 'wc_checkout_unavailable', __( 'WooCommerce checkout is not available.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		$checkout_page_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : (int) get_option( 'woocommerce_checkout_page_id', 0 );
		$checkout_page    = $checkout_page_id > 0 ? get_post( $checkout_page_id ) : null;

		$checkout_url     = esc_url_raw( wc_get_checkout_url() );

		// Checkout plugins can use their own kind of page, or only set the address.
		// Without any page, WooCommerce answers with the home page.
		$has_checkout = $checkout_page instanceof \WP_Post
			? 'publish' === $checkout_page->post_status
			: untrailingslashit( $checkout_url ) !== untrailingslashit( esc_url_raw( get_home_url() ) );

		if ( ! $has_checkout ) {
			return new \WP_Error(
				'wc_checkout_page_missing',
				__( 'WooCommerce checkout page is missing or unpublished. Create and assign a Checkout page in WooCommerce settings.', 'eventkoi-lite' ),
				array( 'status' => 500 )
			);
		}

		if ( '' === $checkout_url ) {
			return new \WP_Error( 'wc_checkout_url_missing', __( 'WooCommerce checkout URL is missing.', 'eventkoi-lite' ), array( 'status' => 500 ) );
		}

		return $checkout_url;
	}

	/**
	 * Intercept page load with `ek_cart` token, populate the WC cart,
	 * and redirect to a clean checkout URL.
	 */
	/**
	 * Allow the checkout page to render (instead of redirecting to cart)
	 * when an `ek_cart` token is present in the URL.
	 *
	 * @param bool $redirect Whether to redirect.
	 * @return bool
	 */
	public static function maybe_allow_empty_cart_checkout( $redirect ) {
		if ( ! empty( $_GET['ek_cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		return $redirect;
	}

	/**
	 * Populate the WC cart from a one-time token on the checkout page.
	 * Runs on template_redirect priority 1, before WC's redirect check at 10.
	 * No redirect is issued — the checkout page renders directly with the cart populated.
	 */
	public static function maybe_setup_cart_from_token() {
		if ( empty( $_GET['ek_cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( ! WC()->session || ! WC()->cart ) {
			return;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['ek_cart'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data  = get_transient( 'eventkoi_cart_' . $token );

		if ( ! $data || ! is_array( $data ) ) {
			return;
		}

		// One-time use — delete immediately.
		delete_transient( 'eventkoi_cart_' . $token );

		$product_id = absint( $data['product_id'] ?? 0 );
		if ( ! $product_id ) {
			return;
		}

		WC()->cart->empty_cart();

		$ticket_items = (array) ( $data['ticket_items'] ?? array() );
		foreach ( $ticket_items as $index => $ticket ) {
			WC()->cart->add_to_cart(
				$product_id,
				$ticket['quantity'],
				0,
				array(),
				array(
					'eventkoi_ticket'       => true,
					'eventkoi_index'        => $index,
					'eventkoi_name'         => $ticket['name'],
					'eventkoi_unit_cents'   => $ticket['unit_amount'],
					'eventkoi_ticket_id'    => $ticket['ticket_id'],
					// Ties the line to this checkout's dates and prices.
					'eventkoi_checkout_key' => (string) ( $data['checkout_key'] ?? '' ),
				)
			);
		}

		// Store EventKoi data in WC session for order metadata.
		WC()->session->set( self::SESSION_KEY, $data );

		// Pre-fill billing fields.
		if ( WC()->customer ) {
			if ( ! empty( $data['email'] ) ) {
				WC()->customer->set_billing_email( $data['email'] );
			}
			if ( ! empty( $data['first_name'] ) ) {
				WC()->customer->set_billing_first_name( $data['first_name'] );
			}
			if ( ! empty( $data['last_name'] ) ) {
				WC()->customer->set_billing_last_name( $data['last_name'] );
			}
			WC()->customer->save();
		}

		WC()->cart->calculate_totals();
	}

	/**
	 * Set the correct price for EventKoi ticket cart items.
	 *
	 * @param \WC_Cart $cart WC Cart object.
	 */
	public static function set_cart_item_prices( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['eventkoi_ticket'] ) ) {
				continue;
			}

			$unit_cents = absint( $cart_item['eventkoi_unit_cents'] ?? 0 );
			$cart_item['data']->set_price( $unit_cents / 100 );

			// Set real ticket name so it shows in both classic and block checkout.
			if ( ! empty( $cart_item['eventkoi_name'] ) ) {
				$cart_item['data']->set_name( $cart_item['eventkoi_name'] );
			}
		}
	}

	/**
	 * Display ticket name instead of the proxy product name.
	 *
	 * @param string $name    Product name.
	 * @param array  $cart_item Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public static function filter_cart_item_name( $name, $cart_item, $cart_item_key ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! empty( $cart_item['eventkoi_ticket'] ) && ! empty( $cart_item['eventkoi_name'] ) ) {
			$ticket_name = esc_html( $cart_item['eventkoi_name'] );

			$checkout_data = WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;
			if ( $checkout_data && ! empty( $checkout_data['event_title'] ) ) {
				$event_title = esc_html( $checkout_data['event_title'] );
				return $ticket_name . '<br><small class="eventkoi-cart-event-title" style="color:#666;">' . $event_title . '</small>';
			}

			return $ticket_name;
		}

		return $name;
	}

	/**
	 * Hide the thumbnail for ticket proxy items.
	 *
	 * @param string $thumbnail Thumbnail HTML.
	 * @param array  $cart_item Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public static function filter_cart_item_thumbnail( $thumbnail, $cart_item, $cart_item_key ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! empty( $cart_item['eventkoi_ticket'] ) ) {
			return '';
		}

		return $thumbnail;
	}

	/**
	 * Return 0 for the proxy product's image ID, so a picture set on the
	 * hidden product never stands in for the event's own image.
	 *
	 * @param int         $image_id  Attachment ID.
	 * @param \WC_Product $product   Product instance.
	 * @return int
	 */
	public static function suppress_proxy_product_image( $image_id, $product ) {
		$proxy_id = (int) get_option( 'eventkoi_wc_ticket_product_id', 0 );
		if ( $proxy_id && $product->get_id() === $proxy_id ) {
			return 0;
		}

		return $image_id;
	}

	/**
	 * Show the event image next to tickets in the block cart and checkout.
	 *
	 * WooCommerce draws its grey placeholder when an item has no image, so an
	 * event without one gets a transparent image instead.
	 *
	 * @param array $images    Image objects for the cart item.
	 * @param array $cart_item Cart item data.
	 * @return array
	 */
	public static function filter_store_api_cart_item_images( $images, $cart_item ) {
		if ( empty( $cart_item['eventkoi_ticket'] ) ) {
			return $images;
		}

		$checkout_data = WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;
		$event_id      = absint( $checkout_data['event_id'] ?? 0 );

		// The image of an event this visitor can't open stays hidden.
		$can_view = ( 'publish' === get_post_status( $event_id ) && ! post_password_required( $event_id ) ) || current_user_can( 'edit_post', $event_id );
		$image    = Event::get_image_for( $can_view ? $event_id : 0, $checkout_data['instance_ts'] ?? 0 );
		$src      = '' !== $image['url'] ? $image['url'] : includes_url( 'images/blank.gif' );
		$thumb    = $image['id'] ? wp_get_attachment_image_url( $image['id'], 'woocommerce_thumbnail' ) : '';

		return array(
			(object) array(
				'id'        => $image['id'],
				'src'       => $src,
				'thumbnail' => $thumb ? $thumb : $src,
				'srcset'    => '',
				'sizes'     => '',
				'name'      => '',
				'alt'       => '',
			),
		);
	}

	/**
	 * Show the event image next to tickets in order emails.
	 *
	 * @param string                 $thumbnail Thumbnail HTML.
	 * @param \WC_Order_Item_Product $item      Order item.
	 * @return string
	 */
	public static function filter_order_item_thumbnail( $thumbnail, $item ) {
		if ( ! self::is_ticket_order_item( $item ) ) {
			return $thumbnail;
		}

		$image = self::get_order_event_image( $item->get_order() );
		if ( '' === $image['url'] ) {
			return '';
		}

		// Same width as the image WooCommerce was about to print.
		$width = preg_match( '/\bwidth="(\d+)"/', (string) $thumbnail, $match ) ? absint( $match[1] ) : 48;

		if ( $image['id'] ) {
			$html = wp_get_attachment_image( $image['id'], array( $width, $width ), false, array( 'alt' => '' ) );
			if ( '' !== $html ) {
				return $html;
			}
		}

		return sprintf( '<img src="%1$s" width="%2$d" alt="" />', esc_url( $image['url'] ), $width );
	}

	/**
	 * Drop the image column from order emails when it would stay empty, for an
	 * order with nothing but tickets to an event without an image.
	 *
	 * @param array $args Arguments for the email order items template.
	 * @return array
	 */
	public static function filter_email_order_items_args( $args ) {
		if ( empty( $args['show_image'] ) || empty( $args['items'] ) || empty( $args['order'] ) ) {
			return $args;
		}

		foreach ( $args['items'] as $item ) {
			if ( ! self::is_ticket_order_item( $item ) ) {
				return $args;
			}
		}

		$image = self::get_order_event_image( $args['order'] );
		if ( '' === $image['url'] ) {
			$args['show_image'] = false;
		}

		return $args;
	}

	/**
	 * Whether an order item is an EventKoi ticket.
	 *
	 * @param mixed $item Order item.
	 * @return bool
	 */
	private static function is_ticket_order_item( $item ) {
		return is_object( $item ) && is_callable( array( $item, 'get_meta' ) ) && 'yes' === $item->get_meta( '_eventkoi_ticket' );
	}

	/**
	 * Image of the event an order's tickets are for.
	 *
	 * @param \WC_Order|false $order WC Order.
	 * @return array Attachment ID and URL, see Event::get_image_for().
	 */
	private static function get_order_event_image( $order ) {
		$event_id    = $order ? $order->get_meta( '_eventkoi_event_id' ) : 0;
		$instance_ts = $order ? $order->get_meta( '_eventkoi_instance_ts' ) : 0;

		return Event::get_image_for( $event_id, $instance_ts );
	}

	/**
	 * Add event name as item data displayed below the product name.
	 * Works in both classic and block checkout (Store API).
	 *
	 * @param array $item_data Existing item data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public static function filter_cart_item_data( $item_data, $cart_item ) {
		if ( empty( $cart_item['eventkoi_ticket'] ) ) {
			return $item_data;
		}

		$checkout_data = WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;
		if ( $checkout_data && ! empty( $checkout_data['event_title'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Event', 'eventkoi-lite' ),
				'value' => $checkout_data['event_title'],
			);
		}

		return $item_data;
	}

	/**
	 * Show a ticket's quantity as plain text in the classic cart.
	 *
	 * Seats are held, limited and named per ticket on the event page, so that is
	 * where their number is chosen.
	 *
	 * @param string $html          Quantity input markup.
	 * @param string $cart_item_key Cart item key.
	 * @param array  $cart_item     Cart item.
	 * @return string
	 */
	public static function lock_classic_cart_quantity( $html, $cart_item_key, $cart_item = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassBeforeLastUsed, Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		return empty( $cart_item['eventkoi_ticket'] ) ? $html : esc_html( (string) absint( $cart_item['quantity'] ?? 1 ) );
	}

	/**
	 * Show a ticket's quantity as plain text in the cart block.
	 *
	 * @param bool        $editable  Whether the quantity can be edited.
	 * @param \WC_Product $product   Product.
	 * @param array|null  $cart_item Cart item, or null outside the cart.
	 * @return bool
	 */
	public static function lock_block_cart_quantity( $editable, $product, $cart_item = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		return empty( $cart_item['eventkoi_ticket'] ) ? $editable : false;
	}

	/**
	 * Undo a quantity change on a ticket line, however it was made.
	 *
	 * @param string        $cart_item_key Cart item key.
	 * @param int           $quantity      New quantity.
	 * @param int           $old_quantity  Quantity before the change.
	 * @param \WC_Cart|null $cart          Cart.
	 * @return void
	 */
	public static function keep_ticket_quantity( $cart_item_key, $quantity, $old_quantity = 0, $cart = null ) {
		if ( $cart && $old_quantity > 0 && (int) $quantity !== (int) $old_quantity && ! empty( $cart->cart_contents[ $cart_item_key ]['eventkoi_ticket'] ) ) {
			$cart->cart_contents[ $cart_item_key ]['quantity'] = $old_quantity;
		}
	}

	/**
	 * Remove ticket lines that a different checkout put in the cart.
	 *
	 * Signing in merges the customer's saved cart into the current one, which can
	 * bring back tickets picked earlier, for another date or at another price.
	 * Starting a checkout replaces the tickets in the cart, so it does here too.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return void
	 */
	public static function drop_tickets_from_other_checkouts( $cart ) {
		$checkout_data = WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;
		if ( ! is_array( $checkout_data ) || ! is_object( $cart ) ) {
			return;
		}

		$checkout_key = (string) ( $checkout_data['checkout_key'] ?? '' );
		foreach ( (array) $cart->cart_contents as $cart_item_key => $cart_item ) {
			if ( ! empty( $cart_item['eventkoi_ticket'] ) && (string) ( $cart_item['eventkoi_checkout_key'] ?? '' ) !== $checkout_key ) {
				$cart->remove_cart_item( $cart_item_key );
			}
		}
	}

	/**
	 * Add EventKoi metadata to WC order line items.
	 *
	 * @param \WC_Order_Item_Product $item     Order item.
	 * @param string                 $cart_item_key Cart item key.
	 * @param array                  $values   Cart item values.
	 * @param \WC_Order              $order    WC Order.
	 */
	public static function add_order_item_meta( $item, $cart_item_key, $values, $order ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( empty( $values['eventkoi_ticket'] ) ) {
			return;
		}

		$item->add_meta_data( '_eventkoi_ticket', 'yes', true );
		$item->add_meta_data( '_eventkoi_ticket_id', $values['eventkoi_ticket_id'] ?? 0, true );
		$item->add_meta_data( '_eventkoi_index', $values['eventkoi_index'] ?? 0, true );
		$item->add_meta_data( '_eventkoi_checkout_key', $values['eventkoi_checkout_key'] ?? '', true );

		// Override the displayed name.
		if ( ! empty( $values['eventkoi_name'] ) ) {
			$item->set_name( $values['eventkoi_name'] );
		}
	}

	/**
	 * Print the attendees of a ticket line on the admin order screen.
	 *
	 * @param int                    $item_id Order item ID.
	 * @param \WC_Order_Item_Product $item    Order item.
	 * @return void
	 */
	public static function render_admin_item_attendees( $item_id, $item ) {
		unset( $item_id );

		if ( ! is_admin() || ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) || 'yes' !== (string) $item->get_meta( '_eventkoi_ticket' ) ) {
			return;
		}

		$ticket_id = absint( $item->get_meta( '_eventkoi_ticket_id' ) );
		$order_id  = method_exists( $item, 'get_order_id' ) ? absint( $item->get_order_id() ) : 0;
		if ( ! $ticket_id || ! $order_id ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT attendee_name, attendee_email, checkin_token FROM {$table} WHERE order_id LIKE %s ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->esc_like( 'wc_' . $order_id . ':' . $ticket_id . ':' ) . '%'
			)
		);

		$names = array();
		foreach ( (array) $rows as $row ) {
			$name  = trim( (string) ( $row->attendee_name ?? '' ) );
			$email = trim( (string) ( $row->attendee_email ?? '' ) );
			if ( '' === $name && '' === $email ) {
				continue;
			}
			$names[] = '' !== $email ? ( '' !== $name ? $name . ' (' . $email . ')' : $email ) : $name;
		}

		if ( empty( $names ) ) {
			return;
		}

		echo '<div class="eventkoi-wc-attendees" style="margin-top:4px;color:#555;"><strong>' . esc_html__( 'Attendees:', 'eventkoi-lite' ) . '</strong> ' . esc_html( implode( ', ', $names ) ) . '</div>';
	}

	/**
	 * Tickets an order contains, by their place in the list saved at checkout.
	 *
	 * @param \WC_Order $order        WC Order.
	 * @param string    $checkout_key Checkout the list was saved by, '' before keys existed.
	 * @return array<int,array{ticket_id:int,quantity:int}>
	 */
	private static function get_order_ticket_lines( $order, $checkout_key ) {
		$lines = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! is_object( $item ) || 'yes' !== (string) $item->get_meta( '_eventkoi_ticket' ) ) {
				continue;
			}

			// Another checkout's line was priced for another list.
			if ( (string) $item->get_meta( '_eventkoi_checkout_key' ) !== $checkout_key ) {
				continue;
			}

			$index = absint( $item->get_meta( '_eventkoi_index' ) );
			if ( ! isset( $lines[ $index ] ) ) {
				$lines[ $index ] = array(
					'ticket_id' => absint( $item->get_meta( '_eventkoi_ticket_id' ) ),
					'quantity'  => 0,
				);
			}
			$lines[ $index ]['quantity'] += absint( $item->get_quantity() );
		}

		return $lines;
	}

	/**
	 * Reduce the list saved at checkout to the tickets the order is for.
	 *
	 * The list is what the buyer picked on the event page. Lines can be dropped or
	 * changed after that, so the order itself decides what gets issued.
	 *
	 * @param \WC_Order $order        WC Order.
	 * @param array     $ticket_items Ticket items saved at checkout.
	 * @return array Ticket items to issue, with one code per seat.
	 */
	private static function get_paid_ticket_items( $order, array $ticket_items ) {
		$lines = self::get_order_ticket_lines( $order, (string) $order->get_meta( '_eventkoi_checkout_key' ) );
		$paid  = array();

		foreach ( $ticket_items as $index => $item ) {
			$line = $lines[ $index ] ?? null;
			if ( ! is_array( $item ) || ! $line || $line['quantity'] < 1 || absint( $item['ticket_id'] ?? 0 ) !== $line['ticket_id'] ) {
				continue;
			}

			$codes = array_slice( array_values( (array) ( $item['codes'] ?? array() ) ), 0, $line['quantity'] );
			for ( $missing = $line['quantity'] - count( $codes ); $missing > 0; --$missing ) {
				$codes[] = self::generate_unique_code();
			}

			$item['quantity'] = $line['quantity'];
			$item['codes']    = $codes;
			$paid[ $index ]   = $item;
		}

		return $paid;
	}

	/**
	 * Check the places of an order that is paid later through its pay link.
	 *
	 * WooCommerce takes no payment when there is an error notice.
	 *
	 * @param \WC_Order $order Order about to be paid.
	 * @return void
	 */
	public static function check_places_before_paying( $order ) {
		$held = self::hold_places_again( $order );
		if ( is_wp_error( $held ) ) {
			wc_add_notice( $held->get_error_message(), 'error' );
		}
	}

	/**
	 * Take the places of an unpaid order again, as its first hold may have run out.
	 *
	 * @param \WC_Order $order Order placed earlier.
	 * @return true|\WP_Error Error when someone else has the places now.
	 */
	private static function hold_places_again( $order ) {
		$event_id = absint( $order->get_meta( '_eventkoi_event_id' ) );
		$lines    = self::get_order_ticket_lines( $order, (string) $order->get_meta( '_eventkoi_checkout_key' ) );
		if ( ! $event_id || empty( $lines ) || 'yes' === $order->get_meta( '_eventkoi_synced' ) ) {
			return true;
		}

		// A second order from the same cart can have taken the first hold over.
		$hold_id = (string) $order->get_meta( '_eventkoi_hold_id' );
		$is_new  = '' === $hold_id || 'yes' === $order->get_meta( '_eventkoi_hold_moved' );
		if ( $is_new ) {
			$hold_id = 'hold_' . wp_generate_uuid4();
		} elseif ( \EventKoi\API\Tickets::has_kept_holds( $hold_id ) ) {
			return true;
		}

		$held = \EventKoi\API\Tickets::renew_inventory_holds(
			$hold_id,
			$event_id,
			array_values( $lines ),
			strtoupper( $order->get_currency() ),
			(string) $order->get_billing_email(),
			trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() )
		);

		if ( $is_new && ! is_wp_error( $held ) ) {
			$order->update_meta_data( '_eventkoi_hold_id', $hold_id );
			$order->delete_meta_data( '_eventkoi_hold_moved' );
			$order->save();
		}

		return $held;
	}

	/**
	 * Stop an order whose tickets can no longer be given to the buyer.
	 *
	 * Runs before payment. Paying first and finding out later leaves a buyer who
	 * paid without a ticket, or one seat with two tickets.
	 *
	 * @param \WC_Order $order WC Order.
	 * @return void
	 * @throws \Exception When the tickets are gone, shown to the buyer by WooCommerce.
	 */
	public static function hold_order_places( $order ) {
		$has_tickets = false;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$has_tickets = $has_tickets || 'yes' === (string) $item->get_meta( '_eventkoi_ticket' );
		}
		if ( ! $has_tickets ) {
			return;
		}

		$checkout_data = WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;
		$checkout_key  = (string) ( $checkout_data['checkout_key'] ?? '' );
		$lines         = is_array( $checkout_data ) ? self::get_order_ticket_lines( $order, $checkout_key ) : array();
		if ( empty( $lines ) ) {
			// An order placed earlier and paid now, through its own pay link.
			$own_key = (string) $order->get_meta( '_eventkoi_checkout_key' );
			if ( $order->get_meta( '_eventkoi_event_id' ) && self::get_order_ticket_lines( $order, $own_key ) ) {
				$held = self::hold_places_again( $order );
				if ( is_wp_error( $held ) ) {
					self::stop_order( $held->get_error_message() );
				}
				return;
			}
			self::stop_order( __( 'Your tickets are no longer reserved. Please remove them from the cart and choose them again on the event page.', 'eventkoi-lite' ) );
		}

		$hold_id = (string) ( $checkout_data['hold_id'] ?? '' );
		if ( '' === $hold_id ) {
			return;
		}

		$held = \EventKoi\API\Tickets::renew_inventory_holds(
			$hold_id,
			absint( $checkout_data['event_id'] ?? 0 ),
			array_values( $lines ),
			strtoupper( $order->get_currency() ),
			(string) $order->get_billing_email(),
			trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() )
		);
		if ( is_wp_error( $held ) ) {
			self::stop_order( $held->get_error_message() );
		}
	}

	/**
	 * Show the buyer why the order cannot be placed, on either checkout.
	 *
	 * @param string $message Message.
	 * @return void
	 * @throws \Exception Always.
	 */
	private static function stop_order( $message ) {
		$block_checkout = '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException';
		if ( doing_action( 'woocommerce_store_api_checkout_order_processed' ) && class_exists( $block_checkout ) ) {
			$error = new $block_checkout( 'eventkoi_tickets_unavailable', esc_html( $message ), 409 );
		} else {
			$error = new \Exception( esc_html( $message ) );
		}

		throw $error;
	}

	/**
	 * Attach EventKoi metadata to the WC order after checkout.
	 *
	 * @param \WC_Order $order WC Order.
	 */
	public static function attach_order_meta( $order ) {
		$checkout_data = WC()->session ? WC()->session->get( self::SESSION_KEY ) : null;
		if ( ! $checkout_data ) {
			return;
		}

		// The buyer may have dropped the tickets and bought something else.
		$checkout_key = (string) ( $checkout_data['checkout_key'] ?? '' );
		if ( empty( self::get_order_ticket_lines( $order, $checkout_key ) ) ) {
			return;
		}

		// The same order again, after a declined card.
		if ( (string) $order->get_meta( '_eventkoi_checkout_key' ) === $checkout_key && $order->get_meta( '_eventkoi_event_id' ) ) {
			return;
		}

		$checkout_data = self::take_over_from_earlier_order( $order, $checkout_data );

		$order->update_meta_data( '_eventkoi_checkout_key', $checkout_key );

		$order->update_meta_data( '_eventkoi_event_id', $checkout_data['event_id'] ?? 0 );
		$order->update_meta_data( '_eventkoi_instance_ts', $checkout_data['instance_ts'] ?? 0 );
		$order->update_meta_data( '_eventkoi_event_title', $checkout_data['event_title'] ?? '' );
		$order->update_meta_data( '_eventkoi_ticket_items', $checkout_data['ticket_items'] ?? array() );
		$order->update_meta_data( '_eventkoi_master_checkin_code', $checkout_data['master_checkin_code'] ?? '' );
		$order->update_meta_data( '_eventkoi_return_url', $checkout_data['return_url'] ?? '' );
		$order->update_meta_data( '_eventkoi_wp_user_id', $checkout_data['wp_user_id'] ?? 0 );
		$order->update_meta_data( '_eventkoi_wp_user_label', $checkout_data['wp_user_label'] ?? '' );

		$checkout_fields = is_array( $checkout_data['checkout_fields'] ?? null ) ? $checkout_data['checkout_fields'] : array();
		if ( $checkout_fields ) {
			$order->update_meta_data( '_eventkoi_checkout_fields', $checkout_fields );

			$definitions = array();
			foreach ( \EventKoi\Core\Orders::get_checkout_fields( absint( $checkout_data['event_id'] ?? 0 ) ) as $field ) {
				$definitions[ $field['key'] ] = $field;
			}
			foreach ( $checkout_fields as $key => $value ) {
				$label = $definitions[ $key ]['label'] ?? $key;
				$order->add_order_note( sanitize_text_field( $label . ': ' . $value ) );
			}
		}

		$hold_id = (string) ( $checkout_data['hold_id'] ?? '' );
		$order->update_meta_data( '_eventkoi_hold_id', $hold_id );
		$attendee_stash = '' !== $hold_id ? \EventKoi\Core\Attendees::get_stashed_checkout_attendees( $hold_id ) : array();
		if ( ! empty( $attendee_stash['attendees'] ) ) {
			$order->update_meta_data( '_eventkoi_attendees', $attendee_stash['attendees'] );
			$order->update_meta_data( '_eventkoi_email_attendees', ! empty( $attendee_stash['email_each'] ) ? 'yes' : 'no' );
		}

		$consent     = is_array( $checkout_data['terms_consent'] ?? null ) ? $checkout_data['terms_consent'] : null;
		$has_consent = $consent && ! empty( $consent['accepted_at'] )
			&& ( ! empty( $consent['terms_text'] ) || ! empty( $consent['agreements'] ) );
		if ( $has_consent ) {
			$order->update_meta_data( '_eventkoi_terms_consent', $consent );

			$consent_parts = array();
			if ( ! empty( $consent['terms_text'] ) ) {
				$consent_parts[] = wp_strip_all_tags( (string) $consent['terms_text'] );
			}
			foreach ( (array) ( $consent['agreements'] ?? array() ) as $agreement_text ) {
				$agreement_text = trim( wp_strip_all_tags( (string) $agreement_text ) );
				if ( '' !== $agreement_text ) {
					$consent_parts[] = $agreement_text;
				}
			}

			$order->add_order_note(
				sprintf(
					/* translators: 1: acceptance date/time, 2: the terms text the customer accepted. */
					__( 'Terms and conditions accepted at %1$s. Terms: %2$s', 'eventkoi-lite' ),
					wp_date( 'Y-m-d H:i:s T', (int) $consent['accepted_at'] ),
					implode( ' | ', $consent_parts )
				)
			);
		}

		// From here the places belong to this order, not to the browser.
		$placed_hold = (string) ( $checkout_data['hold_id'] ?? '' );
		if ( '' !== $placed_hold ) {
			set_transient( 'eventkoi_hold_ordered_' . md5( $placed_hold ), 1, HOUR_IN_SECONDS );
		}

		$order->save();

		// Kept until the next checkout: WooCommerce starts a second order when the
		// buyer comes back from a cancelled payment or changes the cart.
		$checkout_data['order_id'] = $order->get_id();
		WC()->session->set( self::SESSION_KEY, $checkout_data );
	}

	/**
	 * Prepare the checkout's tickets for a second order from the same cart.
	 *
	 * The first order can still be paid later, so each order has its own codes.
	 *
	 * @param \WC_Order $order         New order.
	 * @param array     $checkout_data Tickets and details saved at checkout.
	 * @return array Details for the new order.
	 */
	private static function take_over_from_earlier_order( $order, array $checkout_data ) {
		$earlier_id = absint( $checkout_data['order_id'] ?? 0 );
		if ( ! $earlier_id || $earlier_id === $order->get_id() ) {
			return $checkout_data;
		}

		// The places now belong to the new order. Cancelling the first one must not give them back.
		$earlier = wc_get_order( $earlier_id );
		if ( $earlier && $earlier->has_status( array( 'pending', 'failed', 'cancelled', 'checkout-draft' ) ) ) {
			$earlier->update_meta_data( '_eventkoi_hold_moved', 'yes' );
			$earlier->save();
		}

		foreach ( (array) ( $checkout_data['ticket_items'] ?? array() ) as $index => $item ) {
			$new = array();
			for ( $seat = absint( $item['quantity'] ?? 0 ); $seat > 0; --$seat ) {
				$new[] = self::generate_unique_code();
			}
			$checkout_data['ticket_items'][ $index ]['codes'] = $new;
		}
		$checkout_data['master_checkin_code'] = self::generate_unique_code();

		return $checkout_data;
	}

	/**
	 * Handle WC payment completion — sync to local DB + send email.
	 *
	 * @param int $wc_order_id WC order ID.
	 */
	public static function on_payment_complete( $wc_order_id ) {
		$order = wc_get_order( $wc_order_id );
		if ( ! $order ) {
			return;
		}

		$event_id = absint( $order->get_meta( '_eventkoi_event_id' ) );
		if ( ! $event_id ) {
			return; // Not an EventKoi order.
		}

		// Prevent duplicate processing. The persisted meta is a get-then-set
		// guard so back-to-back status-change hooks (payment_complete +
		// processing + completed) and concurrent gateway-callback + admin-
		// completion flows can both pass. Wrap with an atomic wp_cache_add
		// claim: persistent object caches reject the second caller; default
		// in-memory cache catches in-request re-entry.
		if ( 'yes' === $order->get_meta( '_eventkoi_synced' ) ) {
			return;
		}

		$saved_items  = (array) $order->get_meta( '_eventkoi_ticket_items' );
		$ticket_items = self::get_paid_ticket_items( $order, $saved_items );
		if ( empty( $ticket_items ) ) {
			return; // No ticket was paid for.
		}

		$lock_key   = 'ek_wc_synced_' . absint( $wc_order_id );
		$lock_added = wp_cache_add( $lock_key, 1, 'eventkoi_locks', HOUR_IN_SECONDS );
		if ( ! $lock_added ) {
			return; // another worker / hook re-entry is already syncing this order.
		}

		// Release the lock if this handler dies before the durable
		// _eventkoi_synced meta is written so the next WC status-change
		// retry isn't silently rejected for an hour.
		$release_lock = static function () use ( $lock_key, $order ) {
			if ( 'yes' !== $order->get_meta( '_eventkoi_synced' ) ) {
				wp_cache_delete( $lock_key, 'eventkoi_locks' );
			}
		};
		register_shutdown_function( $release_lock );

		$instance_ts         = absint( $order->get_meta( '_eventkoi_instance_ts' ) );
		$event_title         = (string) $order->get_meta( '_eventkoi_event_title' );
		$master_checkin_code = (string) $order->get_meta( '_eventkoi_master_checkin_code' );
		$wp_user_id          = absint( $order->get_meta( '_eventkoi_wp_user_id' ) );
		$wp_user_label       = (string) $order->get_meta( '_eventkoi_wp_user_label' );
		$currency            = strtolower( $order->get_currency() );
		$customer_name       = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$customer_email      = $order->get_billing_email();

		if ( $ticket_items !== $saved_items ) {
			$order->update_meta_data( '_eventkoi_ticket_items', $ticket_items );
		}

		// Build order payload for local sync.
		$ek_order_id = 'wc_' . $wc_order_id;
		$total_cents       = (int) round( (float) $order->get_total() * 100 );
		$total_quantity    = 0;
		$order_items    = array();

		foreach ( $ticket_items as $ti ) {
			$quantity        = absint( $ti['quantity'] ?? 1 );
			$total_quantity += $quantity;

			$order_items[] = array(
				'ticket_id'          => absint( $ti['ticket_id'] ?? 0 ),
				'ticket_name'        => (string) ( $ti['name'] ?? '' ),
				'ticket_description' => (string) ( $ti['description'] ?? '' ),
				'price'              => absint( $ti['unit_amount'] ?? 0 ),
				'quantity'           => $quantity,
				'ticket_codes'       => (array) ( $ti['codes'] ?? array() ),
			);
		}

		$order_payload = array(
			'stripe_checkout_id'   => $ek_order_id,
			'event_id'             => $event_id,
			'event_instance_ts'    => $instance_ts,
			'event_title'          => $event_title,
			'event_instance_title' => $event_title,
			'amount_total'         => $total_cents,
			'currency'             => $currency,
			'status'               => 'completed',
			'quantity'             => $total_quantity,
			'customer_name'        => $customer_name,
			'customer_email'       => $customer_email,
			'checkout_first_name'  => $order->get_billing_first_name(),
			'checkout_last_name'   => $order->get_billing_last_name(),
			'checkout_name'        => $customer_name,
			'master_checkin_code'  => $master_checkin_code,
			'wp_user_id'           => $wp_user_id,
			'wp_user_label'        => $wp_user_label,
			'items'                => $order_items,
			'gateway'              => 'woocommerce',
			'platform_fee_amount'  => 0,
			'metadata'             => array(
				'event_id'            => (string) $event_id,
				'event_title'         => $event_title,
				'instance_ts'         => (string) $instance_ts,
				'customer_name'       => $customer_name,
				'wp_user_id'          => (string) $wp_user_id,
				'wp_user_label'       => $wp_user_label,
				'master_checkin_code' => $master_checkin_code,
				'wc_order_id'         => (string) $wc_order_id,
				'gateway'             => 'woocommerce',
			),
		);

		// Sync to local database.
		$local_order = array(
			'order_id'       => $ek_order_id,
			'customer_name'  => $customer_name,
			'customer_email' => $customer_email,
			'status'         => 'completed',
			'payment_status' => 'complete',
			'event_id'       => $event_id,
			'currency'       => $currency,
			'items'          => $order_items,
			'hold_id'        => (string) $order->get_meta( '_eventkoi_hold_id' ),
			'metadata'       => $order_payload['metadata'],
		);
		Ticket_Order_Sync::sync_order_to_local( $local_order );

		// Send confirmation email.
		$email_order = array_merge(
			$local_order,
			array(
				'id'                  => $ek_order_id,
				'master_checkin_code' => $master_checkin_code,
				'event_instance_ts'   => $instance_ts,
				'terms_consent'       => is_array( $order->get_meta( '_eventkoi_terms_consent' ) ) ? $order->get_meta( '_eventkoi_terms_consent' ) : null,
			)
		);
		Ticket_Emails::send_for_order_public( $email_order );
		Ticket_Emails::send_admin_sale_notification( $email_order );

		// Mark as synced BEFORE changing status, so the status-change hooks
		// (woocommerce_order_status_completed, woocommerce_order_status_changed)
		// that re-enter on_payment_complete() hit the guard and exit early.
		$order->update_meta_data( '_eventkoi_synced', 'yes' );
		$order->save();

		// Auto-complete the order (tickets are virtual/digital).
		if ( $order->get_status() !== 'completed' ) {
			$order->set_status( 'completed', __( 'EventKoi ticket order auto-completed.', 'eventkoi-lite' ) );
			$order->save();
		}

		$account_id = \EventKoi\API\Tickets::ensure_buyer_account(
			$event_id,
			$wp_user_id ? $wp_user_id : $order->get_customer_id(),
			$customer_email,
			$order->get_billing_first_name(),
			$order->get_billing_last_name()
		);
		if ( $account_id > 0 && $account_id !== $wp_user_id ) {
			$order->update_meta_data( '_eventkoi_wp_user_id', $account_id );
			$order->update_meta_data( '_eventkoi_wp_user_label', get_userdata( $account_id )->user_login ?? '' );
			$order->save();
		}
	}

	/**
	 * Handle WC order refund — sync to local and send refund email.
	 *
	 * @param int $wc_order_id WC order ID.
	 * @param int $refund_id   WC refund ID.
	 */
	public static function on_order_refunded( $wc_order_id, $refund_id ) {
		$order = wc_get_order( $wc_order_id );
		if ( ! $order ) {
			return;
		}

		$event_id = absint( $order->get_meta( '_eventkoi_event_id' ) );
		if ( ! $event_id ) {
			return; // Not an EventKoi order.
		}

		$ek_order_id = 'wc_' . $wc_order_id;

		$refund        = wc_get_order( $refund_id );
		$refund_amount = $refund ? self::get_ticket_refund_amount( $refund, $order ) : 0;
		$refund_items  = self::get_eventkoi_refund_items( $refund );

		// Only other products were refunded, the tickets stay as they are.
		if ( $refund_amount <= 0 && empty( $refund_items ) ) {
			return;
		}

		// Determine if this is a partial or full refund.
		$total_refunded = abs( (float) $order->get_total_refunded() );
		$order_total    = abs( (float) $order->get_total() );
		$is_full_refund = $order_total > 0 ? $total_refunded >= $order_total : self::are_all_tickets_refunded( $order );
		$refund_status  = $is_full_refund ? 'refunded' : 'partially_refunded';

		// Sync refund to local (expects major currency units, not cents).
		Ticket_Order_Sync::sync_refund_to_local(
			$ek_order_id,
			$refund_status,
			self::get_order_ticket_refund_total( $order ),
			$refund_items
		);

		// Send refund confirmation email.
		Ticket_Emails::send_refund_for_order( $ek_order_id, $refund_amount, $refund_items );
	}

	/**
	 * Whether every ticket of an order was refunded, going by the quantities.
	 *
	 * @param \WC_Order $order WC order.
	 * @return bool
	 */
	private static function are_all_tickets_refunded( $order ) {
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			if ( 'yes' === (string) $item->get_meta( '_eventkoi_ticket' ) && abs( $order->get_qty_refunded_for_item( $item_id ) ) < $item->get_quantity() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Part of a refund that is not for other products, shipping or fees.
	 *
	 * An amount refunded without picking any line counts as a ticket refund.
	 *
	 * @param \WC_Order_Refund $refund WC refund.
	 * @param \WC_Order        $order  Order the refund belongs to.
	 * @return float Amount in major currency units.
	 */
	private static function get_ticket_refund_amount( $refund, $order ) {
		$amount = abs( (float) $refund->get_total() );

		foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			if ( ! self::get_refunded_ticket_id_from_item( $item ) ) {
				$amount -= abs( (float) $item->get_total() + (float) $item->get_total_tax() );
			}
		}

		return max( 0, round( min( $amount, self::get_order_ticket_total( $order ) ), 2 ) );
	}

	/**
	 * Amount refunded for the tickets of an order so far.
	 *
	 * @param \WC_Order $order WC order.
	 * @return float Amount in major currency units.
	 */
	private static function get_order_ticket_refund_total( $order ) {
		$total = 0;

		foreach ( $order->get_refunds() as $refund ) {
			$total += self::get_ticket_refund_amount( $refund, $order );
		}

		return round( min( $total, self::get_order_ticket_total( $order ) ), 2 );
	}

	/**
	 * What the buyer paid for the tickets, or for the whole order when it has nothing else.
	 *
	 * @param \WC_Order $order WC order.
	 * @return float Amount in major currency units.
	 */
	private static function get_order_ticket_total( $order ) {
		$tickets = 0;
		$other   = 0;

		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			$paid = (float) $item->get_total() + (float) $item->get_total_tax();

			if ( self::get_refunded_ticket_id_from_item( $item ) ) {
				$tickets += $paid;
			} else {
				$other += $paid;
			}
		}

		return $other > 0 ? $tickets : abs( (float) $order->get_total() );
	}

	/**
	 * Extract refunded EventKoi ticket rows from a WooCommerce refund object.
	 *
	 * @param mixed $refund WC refund order object.
	 * @return array
	 */
	private static function get_eventkoi_refund_items( $refund ) {
		if ( ! is_object( $refund ) || ! method_exists( $refund, 'get_items' ) ) {
			return array();
		}

		$items = array();
		$names = array();
		$order = method_exists( $refund, 'get_parent_id' ) ? wc_get_order( $refund->get_parent_id() ) : false;

		if ( $order && method_exists( $order, 'get_meta' ) ) {
			foreach ( (array) $order->get_meta( '_eventkoi_ticket_items' ) as $sold ) {
				if ( is_array( $sold ) && ! empty( $sold['ticket_id'] ) ) {
					$names[ absint( $sold['ticket_id'] ) ] = sanitize_text_field( (string) ( $sold['name'] ?? '' ) );
				}
			}
		}

		foreach ( (array) $refund->get_items( 'line_item' ) as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}

			$ticket_id = self::get_refunded_ticket_id_from_item( $item );
			$quantity  = method_exists( $item, 'get_quantity' ) ? absint( $item->get_quantity() ) : 0;

			if ( ! $ticket_id || ! $quantity ) {
				continue;
			}

			$items[] = array(
				'ticket_id'          => $ticket_id,
				'ticket_name'        => $names[ $ticket_id ] ?? '',
				'quantity'           => $quantity,
				'restock_tickets'    => true,
				'retire_ticket_rows' => true,
			);
		}

		return $items;
	}

	/**
	 * Resolve the EventKoi ticket ID for a WooCommerce refund line item.
	 *
	 * Woo stores refund lines separately from original order lines and may omit
	 * custom line-item meta on the refund row. In that case, `_refunded_item_id`
	 * points back to the original order item that carries `_eventkoi_ticket_id`.
	 *
	 * @param object $item WooCommerce refund line item.
	 * @return int
	 */
	private static function get_refunded_ticket_id_from_item( $item ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) ) {
			return 0;
		}

		$ticket_id = absint( $item->get_meta( '_eventkoi_ticket_id', true ) );
		if ( $ticket_id > 0 ) {
			return $ticket_id;
		}

		$original_item_id = absint( $item->get_meta( '_refunded_item_id', true ) );
		if ( $original_item_id <= 0 || ! function_exists( 'wc_get_order_item_meta' ) ) {
			return 0;
		}

		return absint( wc_get_order_item_meta( $original_item_id, '_eventkoi_ticket_id', true ) );
	}

	/**
	 * Keep or give back the places of an order that is not paid yet.
	 *
	 * @param \WC_Order $order  WC order.
	 * @param string    $status New status (without 'wc-' prefix), or "deleted".
	 * @return void
	 */
	private static function follow_order_hold( $order, $status ) {
		$hold_id = (string) $order->get_meta( '_eventkoi_hold_id' );

		// Issued tickets are counted as sold already.
		if ( '' === $hold_id || 'yes' === $order->get_meta( '_eventkoi_synced' ) || 'yes' === $order->get_meta( '_eventkoi_hold_moved' ) ) {
			return;
		}

		if ( 'on-hold' === $status ) {
			\EventKoi\API\Tickets::keep_inventory_holds(
				$hold_id,
				absint( $order->get_meta( '_eventkoi_event_id' ) ),
				self::get_paid_ticket_items( $order, (array) $order->get_meta( '_eventkoi_ticket_items' ) )
			);
		} elseif ( 'failed' === $status ) {
			// After a declined card the buyer can pay again on the same page, so an
			// ordinary hold just runs out. One kept for a bank transfer ends here.
			\EventKoi\API\Tickets::release_inventory_holds( $hold_id, true );
		} elseif ( in_array( $status, array( 'cancelled', 'refunded', 'trash', 'deleted' ), true ) ) {
			\EventKoi\API\Tickets::release_inventory_holds( $hold_id );
		}
	}

	/**
	 * Give back the places of an unpaid order that is moved to Trash.
	 *
	 * @param int $order_id WC order ID, or the ID of any other post.
	 * @return void
	 */
	public static function on_order_trashed( $order_id ) {
		if ( 'wp_trash_post' === current_action() && 'shop_order' !== get_post_type( $order_id ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( $order && $order->get_meta( '_eventkoi_event_id' ) ) {
			self::follow_order_hold( $order, 'trash' );
		}
	}

	/**
	 * Handle WC order status changes — sync to local EK ticket order.
	 *
	 * @param int       $wc_order_id WC order ID.
	 * @param string    $old_status  Old status (without 'wc-' prefix).
	 * @param string    $new_status  New status (without 'wc-' prefix).
	 * @param \WC_Order $order    WC Order object.
	 */
	public static function on_order_status_changed( $wc_order_id, $old_status, $new_status, $order ) {
		$event_id = absint( $order->get_meta( '_eventkoi_event_id' ) );
		if ( ! $event_id ) {
			return; // Not an EventKoi order.
		}

		self::follow_order_hold( $order, $new_status );

		// Map WC statuses to EK payment_status values.
		$status_map = array(
			'completed'  => 'complete',
			'processing' => 'complete',
			'refunded'   => 'refunded',
			'cancelled'  => 'cancelled',
			'failed'     => 'failed',
			'on-hold'    => 'pending',
			'pending'    => 'pending',
		);

		if ( ! isset( $status_map[ $new_status ] ) ) {
			return; // Ignore unmapped statuses (drafts, trashed, custom).
		}

		$ek_status = $status_map[ $new_status ];
		self::update_local_order_status( $wc_order_id, $ek_status, 'refunded' === $old_status );

		// Recount inventory when transitioning to or from a void status so
		// quantity_sold stays accurate in both directions (e.g. completed →
		// cancelled frees tickets, cancelled → completed re-counts them).
		$void_statuses     = array( 'cancelled', 'failed', 'refunded' );
		$complete_statuses = array( 'complete' );
		$old_ek            = isset( $status_map[ $old_status ] ) ? $status_map[ $old_status ] : '';

		if (
			in_array( $ek_status, $void_statuses, true ) ||
			( in_array( $ek_status, $complete_statuses, true ) && in_array( $old_ek, $void_statuses, true ) )
		) {
			self::recount_inventory_for_wc_order( $wc_order_id, $event_id );
		}
	}

	/**
	 * Update local EK ticket order payment_status for a WC order.
	 *
	 * Tickets refunded one by one keep that status, so moving the order to on
	 * hold, cancelled or completed later never makes them valid again. They are
	 * only restored when the whole order leaves the refunded status. Archived
	 * tickets stay archived until the order is unarchived.
	 *
	 * @param int    $wc_order_id      WC order ID.
	 * @param string $status           New payment_status value.
	 * @param bool   $restore_refunded Whether refunded tickets follow the new status too.
	 * @return int Number of rows updated.
	 */
	public static function update_local_order_status( $wc_order_id, $status, $restore_refunded = false ) {
		global $wpdb;

		$base_id       = 'wc_' . absint( $wc_order_id );
		$table         = $wpdb->prefix . 'eventkoi_ticket_orders';
		$status        = sanitize_key( $status );
		$checkin_alive = in_array( $status, array( 'complete', 'completed', 'succeeded', 'paid', 'partially_refunded' ), true );
		$updated_at    = gmdate( 'Y-m-d H:i:s' );
		$sql           = $checkin_alive
			? "UPDATE {$table} SET payment_status = %s, updated_at = %s WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status <> 'archived'"
			: "UPDATE {$table} SET payment_status = %s, updated_at = %s, checked_in = 0, checked_in_at = NULL WHERE ( order_id = %s OR order_id LIKE %s ) AND payment_status <> 'archived'";

		if ( 'refunded' !== $status && ! $restore_refunded ) {
			$sql .= " AND payment_status <> 'refunded'";
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query(
			$wpdb->prepare(
				$sql, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is selected from fixed query strings above.
				$status,
				$updated_at,
				$base_id,
				$wpdb->esc_like( $base_id ) . ':%'
			)
		);

		if ( 'refunded' === $status ) {
			Ticket_Order_Sync::mark_archived_rows_refunded( $base_id );
		}

		return absint( $updated );
	}

	/**
	 * One-time repair of tickets that were marked as refunded by mistake.
	 *
	 * Refunding order 12 used to mark orders 120 to 129 as refunded too. An order
	 * is only corrected when WooCommerce has it as paid with no refund at all, and
	 * its tickets were marked at the moment a ticket order whose number it starts
	 * with was refunded. Works through the orders in small groups, and keeps the
	 * corrected order IDs in the option.
	 *
	 * @return void
	 */
	public static function repair_refund_marks() {
		$state = get_option( 'eventkoi_refund_marks_repair', array() );
		$state = is_array( $state ) ? $state : array();
		if ( ! empty( $state['done'] ) || wp_doing_ajax() || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . 'eventkoi_ticket_orders';
		$group = 100;
		$last  = absint( $state['last'] ?? 0 );
		$fixed = array_map( 'absint', (array) ( $state['fixed'] ?? array() ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from the WordPress prefix.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT CAST( SUBSTRING( SUBSTRING_INDEX( order_id, ':', 1 ), 4 ) AS UNSIGNED ) AS wc_id
				   FROM {$table}
				  WHERE order_id LIKE %s
				    AND ( payment_status IN ( 'refunded', 'partially_refunded' ) OR ( payment_status = 'archived' AND archived_prev_status IN ( 'refunded', 'partially_refunded' ) ) )
				 HAVING wc_id > %d
				  ORDER BY wc_id ASC
				  LIMIT %d",
				$wpdb->esc_like( 'wc_' ) . '%',
				$last,
				$group
			)
		);

		foreach ( array_map( 'absint', $ids ) as $wc_id ) {
			$last = $wc_id;
			if ( ! self::was_marked_refunded_by_mistake( $wc_id ) ) {
				continue;
			}

			$base_id = 'wc_' . $wc_id;
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table}
					    SET archived_prev_status = CASE WHEN payment_status = 'archived' THEN 'complete' ELSE archived_prev_status END,
					        payment_status = CASE WHEN payment_status = 'archived' THEN payment_status ELSE 'complete' END,
					        refund_amount = 0,
					        updated_at = %s
					  WHERE ( order_id = %s OR order_id LIKE %s )
					    AND ( payment_status IN ( 'refunded', 'partially_refunded' ) OR ( payment_status = 'archived' AND archived_prev_status IN ( 'refunded', 'partially_refunded' ) ) )",
					gmdate( 'Y-m-d H:i:s' ),
					$base_id,
					$wpdb->esc_like( $base_id ) . ':%'
				)
			);

			$order = wc_get_order( $wc_id );
			self::recount_inventory_for_wc_order( $wc_id, absint( $order->get_meta( '_eventkoi_event_id' ) ) );
			$fixed[] = $wc_id;
		}
		// phpcs:enable

		update_option(
			'eventkoi_refund_marks_repair',
			array(
				'done'  => count( $ids ) < $group,
				'last'  => $last,
				'fixed' => array_values( array_unique( $fixed ) ),
			)
		);
	}

	/**
	 * Check whether another order's refund marked this order as refunded.
	 *
	 * @param int $wc_id WooCommerce order ID.
	 * @return bool
	 */
	private static function was_marked_refunded_by_mistake( $wc_id ) {
		$order = wc_get_order( $wc_id );
		if ( ! $order instanceof \WC_Order || ! $order->is_paid() || ! absint( $order->get_meta( '_eventkoi_event_id' ) ) ) {
			return false;
		}
		if ( $order->get_refunds() || (float) $order->get_total_refunded() > 0 ) {
			return false;
		}

		global $wpdb;
		$table   = $wpdb->prefix . 'eventkoi_ticket_orders';
		$base_id = 'wc_' . $wc_id;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from the WordPress prefix.
		$marked = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT MIN( updated_at ) AS first_at, MAX( updated_at ) AS last_at
				   FROM {$table}
				  WHERE ( order_id = %s OR order_id LIKE %s )
				    AND ( payment_status IN ( 'refunded', 'partially_refunded' ) OR ( payment_status = 'archived' AND archived_prev_status IN ( 'refunded', 'partially_refunded' ) ) )",
				$base_id,
				$wpdb->esc_like( $base_id ) . ':%'
			)
		);
		// phpcs:enable
		$first_at = $marked ? (int) strtotime( $marked->first_at . ' UTC' ) : 0;
		$last_at  = $marked ? (int) strtotime( $marked->last_at . ' UTC' ) : 0;

		$number = (string) $wc_id;
		for ( $length = strlen( $number ) - 1; $length > 0; --$length ) {
			$other = wc_get_order( absint( substr( $number, 0, $length ) ) );
			if ( ! $other instanceof \WC_Order || ! absint( $other->get_meta( '_eventkoi_event_id' ) ) ) {
				continue;
			}

			foreach ( $other->get_refunds() as $refund ) {
				$refunded_at = $refund->get_date_created() ? $refund->get_date_created()->getTimestamp() : 0;
				if ( $refunded_at && abs( $first_at - $refunded_at ) <= MINUTE_IN_SECONDS && abs( $last_at - $refunded_at ) <= MINUTE_IN_SECONDS ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Recount inventory (quantity_sold) for all tickets in a WC order.
	 *
	 * Uses Ticket_Order_Sync::sync_quantity_sold() which recounts from
	 * local order rows WHERE payment_status IN (complete, completed, succeeded).
	 * So cancelled/refunded rows are automatically excluded.
	 *
	 * @param int $wc_order_id WC order ID.
	 * @param int $event_id    Event ID.
	 */
	private static function recount_inventory_for_wc_order( $wc_order_id, $event_id ) {
		global $wpdb;

		$base_id = 'wc_' . absint( $wc_order_id );
		$table   = $wpdb->prefix . 'eventkoi_ticket_orders';

		// Get distinct ticket_ids from this order's rows.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ticket_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT ticket_id FROM {$table} WHERE order_id = %s OR order_id LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$base_id,
				$wpdb->esc_like( $base_id ) . ':%'
			)
		);

		if ( empty( $ticket_ids ) ) {
			return;
		}

		// Build items array for sync_quantity_sold.
		$items = array_map(
			static function ( $id ) {
				return array( 'ticket_id' => absint( $id ) );
			},
			$ticket_ids
		);

		// Recount — queries all local order rows for each ticket_id
		// and only counts rows with completed payment_status.
		Ticket_Order_Sync::sync_quantity_sold( $event_id, $items );
	}

	/**
	 * Update the WC order status from an EK order_id.
	 *
	 * Called when EK admin changes status (e.g. archive).
	 *
	 * @param string $ek_order_id EK order ID (e.g. "wc_12345").
	 * @param string $wc_status   WC status to set (without 'wc-' prefix).
	 * @param string $note        Optional order note.
	 * @return bool Whether the WC order was updated.
	 */
	public static function update_wc_order_status( $ek_order_id, $wc_status, $note = '' ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return false;
		}

		$wc_match = array();
		if ( ! preg_match( '/^wc_(\d+)/', $ek_order_id, $wc_match ) ) {
			return false;
		}

		$order = wc_get_order( absint( $wc_match[1] ) );
		if ( ! $order ) {
			return false;
		}

		if ( $order->get_status() === $wc_status ) {
			return true;
		}

		$order->set_status( $wc_status, $note ? $note : __( 'Status updated via EventKoi.', 'eventkoi-lite' ) );
		$order->save();

		return true;
	}

	/**
	 * Redirect from WC thank-you page back to event page.
	 *
	 * @param int $wc_order_id WC order ID.
	 */
	public static function maybe_redirect_to_event_page( $wc_order_id ) {
		$order = wc_get_order( $wc_order_id );
		if ( ! $order ) {
			return;
		}

		$return_url = (string) $order->get_meta( '_eventkoi_return_url' );
		if ( empty( $return_url ) ) {
			return;
		}

		$status  = $order->get_status();
		$is_paid = in_array( $status, array( 'completed', 'processing' ), true )
			&& 'yes' === $order->get_meta( '_eventkoi_synced' );

		if ( $is_paid ) {
			// Payment confirmed — redirect back to event page with success.
			$redirect_url = add_query_arg(
				array(
					'ek_checkout'    => 'success',
					'ek_wc_order_id' => $wc_order_id,
				),
				$return_url
			);

			// Booked, but the money is only handed over at the door.
			if ( 'cod' === $order->get_payment_method() ) {
				$redirect_url = add_query_arg( 'ek_free', '1', $redirect_url );
			}
		} else {
			// Payment pending (COD, BACS, etc.) — redirect with pending status.
			$redirect_url = add_query_arg(
				array(
					'ek_checkout'    => 'pending',
					'ek_wc_order_id' => $wc_order_id,
				),
				$return_url
			);
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle permanent deletion of a WC order (HPOS storage).
	 *
	 * @param int    $wc_order_id WC order ID.
	 * @param object $order       WC Order object.
	 */
	public static function on_order_deleted( $wc_order_id, $order = null ) {
		if ( ! $order ) {
			$order = wc_get_order( $wc_order_id );
		}
		if ( ! $order ) {
			return;
		}

		$event_id = absint( $order->get_meta( '_eventkoi_event_id' ) );
		if ( ! $event_id ) {
			return;
		}

		self::follow_order_hold( $order, 'deleted' );

		$base_id = 'wc_' . absint( $wc_order_id );

		// Recount inventory before deleting rows.
		self::recount_inventory_before_delete( $base_id, $event_id );

		// Delete all local EK order rows.
		Ticket_Order_Sync::delete_local_order( $base_id );
	}

	/**
	 * Handle permanent deletion of a WC order (CPT storage fallback).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_order_post_deleted( $post_id ) {
		if ( 'shop_order' !== get_post_type( $post_id ) ) {
			return;
		}

		$order = wc_get_order( $post_id );
		if ( ! $order ) {
			return;
		}

		$event_id = absint( $order->get_meta( '_eventkoi_event_id' ) );
		if ( ! $event_id ) {
			return;
		}

		self::follow_order_hold( $order, 'deleted' );

		$base_id = 'wc_' . absint( $post_id );

		self::recount_inventory_before_delete( $base_id, $event_id );
		Ticket_Order_Sync::delete_local_order( $base_id );
	}

	/**
	 * Recount inventory for tickets in an order that is about to be deleted.
	 *
	 * Updates payment_status to 'deleted' first so sync_quantity_sold
	 * excludes these rows, then recounts.
	 *
	 * @param string $base_id  EK order ID (e.g. "wc_123").
	 * @param int    $event_id Event ID.
	 */
	private static function recount_inventory_before_delete( $base_id, $event_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'eventkoi_ticket_orders';

		// Get ticket_ids before we modify anything.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ticket_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT ticket_id FROM {$table} WHERE order_id = %s OR order_id LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$base_id,
				$wpdb->esc_like( $base_id ) . ':%'
			)
		);

		if ( empty( $ticket_ids ) ) {
			return;
		}

		// Mark rows as deleted so sync_quantity_sold excludes them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET payment_status = 'deleted' WHERE order_id = %s OR order_id LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$base_id,
				$wpdb->esc_like( $base_id ) . ':%'
			)
		);

		$items = array_map(
			static function ( $id ) {
				return array( 'ticket_id' => absint( $id ) );
			},
			$ticket_ids
		);

		Ticket_Order_Sync::sync_quantity_sold( $event_id, $items );
	}

	/**
	 * Generate a unique human-readable code.
	 *
	 * @return string 12-character alphanumeric code.
	 */
	private static function generate_unique_code() {
		$alphabet = self::CODE_ALPHABET;
		$len      = self::CODE_LENGTH;
		$code     = '';

		$bytes = random_bytes( $len );
		for ( $i = 0; $i < $len; $i++ ) {
			$code .= $alphabet[ ord( $bytes[ $i ] ) % strlen( $alphabet ) ];
		}

		return $code;
	}
}
