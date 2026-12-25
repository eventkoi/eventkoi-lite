<?php
/**
 * Shortcode helper REST endpoints.
 *
 * @package    EventKoi
 * @subpackage EventKoi\API
 */

namespace EventKoi\API;

use WP_REST_Request;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Class Shortcode
 */
class Shortcode {
	/**
	 * Shortcodes the resolver is allowed to execute. Anything else is rejected.
	 *
	 * Reduces the previous attack surface where a contributor (or anyone with
	 * edit_posts) could ask the server to run arbitrary site shortcodes —
	 * including gated WooCommerce / membership / private-content shortcodes —
	 * via the REST API even when they couldn't put them in their own posts.
	 */
	private const ALLOWED_SHORTCODES = array(
		'eventkoi',
		'eventkoi_calendar',
		'eventkoi_rsvp',
		'eventkoi_tickets',
		'eventkoi_checkin',
	);

	/**
	 * Register REST routes.
	 */
	public static function init() {
		register_rest_route(
			'eventkoi/v1',
			'/shortcode/resolve',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'code' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'wp_kses_post',
					),
				),
				'callback'            => array( __CLASS__, 'resolve_shortcode' ),
			)
		);
	}

	/**
	 * Resolve shortcode content and return the plain value.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function resolve_shortcode( WP_REST_Request $request ) {
		$code = $request->get_param( 'code' );

		if ( empty( $code ) ) {
			return array( 'value' => '' );
		}

		if ( ! self::is_allowed_eventkoi_shortcode( (string) $code ) ) {
			return array( 'value' => '' );
		}

		$rendered = do_shortcode( $code );
		$value    = trim( wp_strip_all_tags( $rendered ) );

		return array( 'value' => $value );
	}

	/**
	 * Verify the input is a single EventKoi shortcode invocation.
	 *
	 * Strict shape check: the input must be exactly one [eventkoi_*] tag
	 * (with optional attributes / enclosed content). Mixed strings that smuggle
	 * non-EventKoi shortcodes alongside an allowed one are rejected.
	 *
	 * @param string $code Raw shortcode input.
	 * @return bool
	 */
	private static function is_allowed_eventkoi_shortcode( $code ) {
		$code = trim( $code );
		if ( '' === $code ) {
			return false;
		}

		// Extract the first shortcode tag name. Matches [tag], [tag attr=...],
		// [tag /], [tag]content[/tag], etc.
		if ( ! preg_match( '/^\[\s*([A-Za-z0-9_-]+)\b/', $code, $matches ) ) {
			return false;
		}

		$tag = strtolower( $matches[1] );
		if ( ! in_array( $tag, self::ALLOWED_SHORTCODES, true ) ) {
			return false;
		}

		// Reject inputs that smuggle a second shortcode tag (e.g.
		// "[eventkoi_calendar] [wp_query]...[/wp_query]").
		if ( preg_match_all( '/\[\s*([A-Za-z0-9_-]+)\b/', $code, $all_tags ) ) {
			foreach ( $all_tags[1] as $found_tag ) {
				if ( ! in_array( strtolower( $found_tag ), self::ALLOWED_SHORTCODES, true ) ) {
					return false;
				}
			}
		}

		return true;
	}
}
