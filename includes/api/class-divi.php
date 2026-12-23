<?php
/**
 * Divi 5 builder preview endpoint.
 *
 * The visual builder cannot run PHP, so each EventKoi module asks this
 * route for its markup whenever its settings change and drops the result
 * into the canvas.
 *
 * @package    EventKoi
 * @subpackage EventKoi\API
 */

namespace EventKoi\API;

use EventKoi\Core\Divi5_Modules;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Class Divi
 */
class Divi {

	/**
	 * Register the REST route.
	 *
	 * @return void
	 */
	public static function init() {
		register_rest_route(
			'eventkoi/v1',
			'/divi/render',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'module' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => Divi5_Modules::MODULES,
					),
					'attrs'  => array(
						'type'    => 'object',
						'default' => array(),
					),
					'post'   => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'callback'            => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Render a module preview.
	 *
	 * Every setting is validated by the renderer itself (IDs are cast,
	 * choices are checked against their allowed values), so the attribute
	 * tree is passed through untouched.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function render( WP_REST_Request $request ) {
		$module  = sanitize_key( (string) $request->get_param( 'module' ) );
		$attrs   = $request->get_param( 'attrs' );
		$post_id = absint( $request->get_param( 'post' ) );

		if ( ! in_array( $module, Divi5_Modules::MODULES, true ) ) {
			return rest_ensure_response( array( 'html' => '' ) );
		}

		// A chosen event that is not public may only be previewed by someone allowed to read it.
		if ( 'event' === $module && is_array( $attrs ) ) {
			$event_id = absint( Divi5_Modules::attr_value( $attrs, 'event', 0 ) );
			if ( $event_id && ( 'eventkoi_event' !== get_post_type( $event_id ) || ( 'publish' !== get_post_status( $event_id ) && ! current_user_can( 'read_post', $event_id ) ) ) ) {
				return new \WP_Error( 'rest_forbidden', __( 'You cannot preview this event.', 'eventkoi-lite' ), array( 'status' => 403 ) );
			}
		}

		// The event module falls back to "the current event", which is the
		// post being edited in the builder. A Divi Library layout or a Theme
		// Builder template is not an event, so it previews a real one instead
		// of showing nothing while it is being designed.
		$preview_id = 0;
		if ( $post_id && 'eventkoi_event' === get_post_type( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
			$preview_id = $post_id;
		} elseif ( 'event' === $module && is_array( $attrs ) && self::uses_current_event( $attrs ) ) {
			$preview_id = self::sample_event_id( self::wants_series_event( (string) Divi5_Modules::attr_value( $attrs, 'data', 'full' ), $post_id ) );
		}

		if ( $preview_id ) {
			$event_post = get_post( $preview_id );
			if ( $event_post ) {
				$GLOBALS['post'] = $event_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Scope the preview to one event.
				setup_postdata( $event_post );
			}
		}

		$html = Divi5_Modules::render( $module, is_array( $attrs ) ? $attrs : array() );

		if ( $preview_id ) {
			wp_reset_postdata();
		}

		return rest_ensure_response( array( 'html' => $html ) );
	}

	/**
	 * Whether an event module shows "the current event" rather than a chosen one.
	 *
	 * @param array $attrs Module attributes.
	 * @return bool
	 */
	private static function uses_current_event( array $attrs ) {
		$selected = (string) Divi5_Modules::attr_value( $attrs, 'event', 'current' );
		return '' === $selected || 'current' === $selected || 'default' === $selected;
	}

	/**
	 * Whether the preview needs a repeating event: the module shows series
	 * data, or the layout being edited does somewhere. Deciding per layout
	 * keeps every module on it previewing the same event.
	 *
	 * @param string $data    The data the module shows.
	 * @param int    $post_id The layout being edited.
	 * @return bool
	 */
	private static function wants_series_event( $data, $post_id ) {
		$series_data = array( 'event_series_dates', 'event_rulesummary', 'event_datetime_with_summary' );

		if ( in_array( sanitize_key( $data ), $series_data, true ) ) {
			return true;
		}

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		$content = (string) get_post_field( 'post_content', $post_id );
		foreach ( $series_data as $key ) {
			if ( false !== strpos( $content, '"' . $key . '"' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A published event to preview a template with: a repeating one when the
	 * layout shows series data, otherwise the most recently updated one.
	 *
	 * @param bool $series Whether a repeating event is wanted.
	 * @return int Event ID, or 0 when the site has no published event.
	 */
	private static function sample_event_id( $series ) {
		$base = array(
			'post_type'      => 'eventkoi_event',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);

		if ( $series ) {
			$recurring = get_posts(
				$base + array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One row for a builder preview.
					'meta_query' => array(
						array(
							'key'   => 'date_type',
							'value' => 'recurring',
						),
					),
				)
			);
			if ( ! empty( $recurring ) ) {
				return (int) $recurring[0];
			}
		}

		$any = get_posts( $base );

		return empty( $any ) ? 0 : (int) $any[0];
	}
}
