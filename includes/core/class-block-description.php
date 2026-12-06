<?php
/**
 * Event descriptions built in the block editor.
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
 * Block_Description.
 *
 * The event editor's description is a simple rich text field. This lets an
 * event hand its description over to the WordPress block editor instead: the
 * blocks live in the event's post content and show on the event page, while a
 * plain copy stays in the description so summaries, feeds and schema still
 * have text to read. Nothing changes for an event until someone saves it from
 * the block editor opened with the editor's own button.
 */
class Block_Description {

	/**
	 * Marks an event whose description comes from its blocks.
	 *
	 * @var string
	 */
	const META = '_eventkoi_block_description';

	/**
	 * Query flag carried by the "Edit in block editor" link.
	 *
	 * @var string
	 */
	const QUERY_FLAG = 'ek_blocks';

	/**
	 * Header the block editor sends with its saves when our link opened it.
	 *
	 * @var string
	 */
	const SAVE_HEADER = 'X-EventKoi-Block-Description';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'rest_prepare_eventkoi_event', array( __CLASS__, 'seed_editor_with_description' ), 10, 3 );
		add_action( 'rest_after_insert_eventkoi_event', array( __CLASS__, 'mark_saved_from_block_editor' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'tag_saves_from_our_editor' ) );
		add_action( 'save_post_eventkoi_event', array( __CLASS__, 'copy_blocks_to_description' ), 20, 2 );
	}

	/**
	 * Whether an event's description comes from its blocks.
	 *
	 * @param int $event_id Event ID.
	 * @return bool
	 */
	public static function is_active( $event_id ) {
		$event_id = absint( $event_id );

		return $event_id
			&& '1' === (string) get_post_meta( $event_id, self::META, true )
			&& '' !== trim( (string) get_post_field( 'post_content', $event_id ) );
	}

	/**
	 * Link that opens an event in the block editor to work on its description.
	 *
	 * @param int $event_id Event ID.
	 * @return string
	 */
	public static function get_editor_url( $event_id ) {
		$event_id = absint( $event_id );

		if ( ! $event_id || ! current_user_can( 'edit_post', $event_id ) || ! use_block_editor_for_post_type( 'eventkoi_event' ) ) {
			return '';
		}

		return esc_url_raw(
			add_query_arg(
				array(
					'post'            => $event_id,
					'action'          => 'edit',
					'eventkoi_native' => '1',
					self::QUERY_FLAG  => '1',
				),
				admin_url( 'post.php' )
			)
		);
	}

	/**
	 * The blocks of an event, rendered for the event page.
	 *
	 * @param int $event_id Event ID.
	 * @return string
	 */
	public static function render( $event_id ) {
		static $rendering = array();

		$event_id = absint( $event_id );

		// An event's blocks can hold a block that asks for the details again.
		if ( ! self::is_active( $event_id ) || ! empty( $rendering[ $event_id ] ) ) {
			return '';
		}

		$rendering[ $event_id ] = true;

		try {
			$html = do_shortcode( do_blocks( (string) get_post_field( 'post_content', $event_id ) ) );
			$html = wp_filter_content_tags( $html );
		} finally {
			unset( $rendering[ $event_id ] );
		}

		return trim( $html );
	}

	/**
	 * Hand the description back to the simple editor.
	 *
	 * @param int $event_id Event ID.
	 * @return void
	 */
	public static function clear( $event_id ) {
		$event_id = absint( $event_id );

		if ( ! $event_id || 'eventkoi_event' !== get_post_type( $event_id ) ) {
			return;
		}

		delete_post_meta( $event_id, self::META );

		if ( '' !== trim( (string) get_post_field( 'post_content', $event_id ) ) ) {
			wp_update_post(
				array(
					'ID'           => $event_id,
					'post_content' => '',
				)
			);
		}
	}

	/**
	 * Open the block editor on the description the event already has, so
	 * moving to blocks does not start from an empty page.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Event post.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public static function seed_editor_with_description( $response, $post, $request ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag on the editor link.
		if ( empty( $_GET[ self::QUERY_FLAG ] ) || 'edit' !== $request['context'] || '' !== trim( (string) $post->post_content ) ) {
			return $response;
		}

		$description = trim( (string) get_post_meta( $post->ID, 'description', true ) );
		if ( '' === $description ) {
			return $response;
		}

		$data = $response->get_data();
		if ( isset( $data['content']['raw'] ) ) {
			$data['content']['raw'] = $description;
			$response->set_data( $data );
		}

		return $response;
	}

	/**
	 * Tag every save the block editor makes after our link opened it. The
	 * editor rewrites its own address once loaded, so the link's flag cannot
	 * be read back from the save request.
	 *
	 * @return void
	 */
	public static function tag_saves_from_our_editor() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag on the editor link.
		if ( empty( $_GET[ self::QUERY_FLAG ] ) || ! $screen || 'eventkoi_event' !== $screen->post_type ) {
			return;
		}

		wp_add_inline_script(
			'wp-api-fetch',
			sprintf(
				'wp.apiFetch.use( function ( options, next ) { var method = ( options.method || "GET" ).toUpperCase(); if ( "GET" !== method ) { options.headers = Object.assign( {}, options.headers, { %s: "1" } ); } return next( options ); } );',
				wp_json_encode( self::SAVE_HEADER )
			)
		);
	}

	/**
	 * Remember that an event was saved from the block editor our link opened.
	 * Other visits to that screen, such as editing SEO fields, change nothing.
	 *
	 * @param \WP_Post         $post    Event post.
	 * @param \WP_REST_Request $request Request.
	 * @return void
	 */
	public static function mark_saved_from_block_editor( $post, $request ) {
		if ( '1' !== (string) $request->get_header( self::SAVE_HEADER ) ) {
			return;
		}

		if ( '' === trim( (string) $post->post_content ) ) {
			delete_post_meta( $post->ID, self::META );
			return;
		}

		update_post_meta( $post->ID, self::META, '1' );
		self::copy_blocks_to_description( $post->ID, get_post( $post->ID ) );
	}

	/**
	 * Keep a plain copy of the blocks in the description, which is what
	 * summaries, calendars, feeds and schema read.
	 *
	 * @param int      $post_id Event ID.
	 * @param \WP_Post $post    Event post.
	 * @return void
	 */
	public static function copy_blocks_to_description( $post_id, $post ) {
		if ( ! ( $post instanceof \WP_Post ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! self::is_active( $post_id ) ) {
			return;
		}

		$copy = Event::sanitize_description_html( do_blocks( (string) $post->post_content ) );
		$copy = trim( (string) preg_replace( '/\n\s*\n+/', "\n", $copy ) );

		if ( (string) get_post_meta( $post_id, 'description', true ) !== $copy ) {
			update_post_meta( $post_id, 'description', $copy );
		}
	}
}
