<?php
/**
 * Shortcodes.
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
 * Shortcodes.
 */
class Shortcodes {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( 'eventkoi_calendar', array( __CLASS__, 'render_calendar' ) );
		add_shortcode( 'eventkoi', array( __CLASS__, 'render_event_data' ) );
		add_shortcode( 'eventkoi_rsvp', array( __CLASS__, 'render_rsvp' ) );
		add_shortcode( 'eventkoi_tickets', array( __CLASS__, 'render_tickets' ) );
		add_shortcode( 'eventkoi_checkin', array( __CLASS__, 'render_checkin' ) );
		add_shortcode( 'eventkoi_event_bar', array( __CLASS__, 'render_event_bar' ) );

		// After do_shortcode resolves [eventkoi …] inside an href attribute,
		// strip a leading bogus protocol that the WP/TinyMCE link inserter
		// prepended to the shortcode (e.g. user typed [eventkoi …] in the
		// link URL field, WP wrote href="http://[eventkoi …]", we end up
		// with href="http://https://example.com").
		add_filter( 'the_content', array( __CLASS__, 'normalize_doubled_protocol_hrefs' ), 12 );
		add_filter( 'elementor/widget/render_content', array( __CLASS__, 'normalize_doubled_protocol_hrefs' ), 12 );
		add_filter( 'render_block', array( __CLASS__, 'normalize_doubled_protocol_hrefs' ), 12 );
	}

	/**
	 * Strip a doubled http(s):// in href attributes — leaves the second protocol.
	 *
	 * Handles the case where a user typed `[eventkoi data=event_field_xxx]` into
	 * a TinyMCE link URL field. WP prepends `http://` to non-URL-looking values,
	 * so the saved markup is `href="http://[eventkoi …]"`. After shortcode
	 * substitution that becomes `href="http://https://example.com"`. This
	 * filter rewrites it to `href="https://example.com"` and removes the
	 * `data-wplink-url-error="true"` flag WP added at save time.
	 *
	 * @param string $html Rendered HTML.
	 * @return string
	 */
	public static function normalize_doubled_protocol_hrefs( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, 'href' ) ) {
			return $html;
		}

		$html = preg_replace(
			'#href=(["\'])https?://(https?://[^"\'<>\s]+)\1#i',
			'href=$1$2$1',
			(string) $html
		);

		$html = preg_replace(
			'#\s+data-wplink-url-error=(["\'])true\1#i',
			'',
			(string) $html
		);

		return $html;
	}

	/**
	 * Parse a shortcode attribute as a boolean while preserving bare attributes.
	 *
	 * @param mixed $value Raw shortcode attribute value.
	 * @param bool  $bare  Whether the attribute was provided without a value.
	 * @return bool
	 */
	private static function parse_boolean_attribute( $value, $bare = false ) {
		if ( $bare ) {
			return true;
		}

		$filtered = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		if ( null !== $filtered ) {
			return (bool) $filtered;
		}

		return ! empty( $value );
	}

	/**
	 * Resolve event ID from shortcode attribute or post context.
	 *
	 * @param int $event_id Event ID from shortcode attribute.
	 * @return int Resolved event ID or 0.
	 */
	private static function resolve_event_id_from_context( $event_id ) {
		$event_id = absint( $event_id );
		if ( $event_id > 0 ) {
			// An explicit id is trusted only while the event stays publicly
			// visible: a hardcoded id in a page-builder layout must not keep
			// exposing an event after it is drafted or trashed.
			if ( 'eventkoi_event' !== get_post_type( $event_id ) ) {
				return 0;
			}
			if ( 'publish' !== get_post_status( $event_id ) && ! current_user_can( 'edit_post', $event_id ) ) {
				return 0;
			}

			return $event_id;
		}

		global $post;

		if ( isset( $post->ID ) && 'eventkoi_event' === get_post_type( $post->ID ) ) {
			return (int) $post->ID;
		}

		$queried_id = absint( get_queried_object_id() );
		if ( $queried_id > 0 && 'eventkoi_event' === get_post_type( $queried_id ) ) {
			return $queried_id;
		}

		$current_id = absint( get_the_ID() );
		if ( $current_id > 0 && 'eventkoi_event' === get_post_type( $current_id ) ) {
			return $current_id;
		}

		$active_event_id = absint( \EventKoi\Core\Event::get_id() );
		if ( $active_event_id > 0 && 'eventkoi_event' === get_post_type( $active_event_id ) ) {
			return $active_event_id;
		}

		return self::sample_event_id_for_builder_preview();
	}

	/**
	 * A real event to design against while a page builder edits a template.
	 *
	 * A library template has no event of its own, so "Current event" would
	 * show a placeholder in the editor. The most recent published event
	 * stands in there, and only there: on the live site the resolution above
	 * still decides, and a page without an event stays empty.
	 *
	 * @return int Event id, or 0 outside a builder editor.
	 */
	private static function sample_event_id_for_builder_preview() {
		if ( ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance->editor ) ) {
			return 0;
		}

		$editor  = \Elementor\Plugin::$instance->editor;
		$preview = \Elementor\Plugin::$instance->preview ?? null;

		$in_editor = ( method_exists( $editor, 'is_edit_mode' ) && $editor->is_edit_mode() )
			|| ( $preview && method_exists( $preview, 'is_preview_mode' ) && $preview->is_preview_mode() );

		if ( ! $in_editor ) {
			return 0;
		}

		$events = get_posts(
			array(
				'post_type'      => 'eventkoi_event',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);

		return ! empty( $events[0] ) ? absint( $events[0] ) : 0;
	}

	/**
	 * Render the event bar on its own, to sit above a custom event list.
	 *
	 * Prints nothing unless the eventkoi_enable_list_bar filter is on.
	 *
	 * @param array $user_attributes Shortcode attributes.
	 * @return string
	 */
	public static function render_event_bar( $user_attributes ) {
		if ( ! List_Bar::is_enabled() ) {
			return '';
		}

		$attributes = shortcode_atts(
			array(
				'calendars' => '',
			),
			$user_attributes,
			'eventkoi_event_bar'
		);

		$raw = strtolower( trim( (string) $attributes['calendars'] ) );
		$ids = 'all' === $raw ? array() : array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) ) );

		return List_Bar::render(
			array(
				'month'            => List_Bar::requested_month(),
				'search_calendars' => $ids,
				'feed_calendars'   => $ids,
			)
		);
	}

	/**
	 * Render a calendar.
	 *
	 * @param array  $user_attributes Shortcode attributes.
	 * @param string $content         Shortcode content.
	 * @param string $shortcode_name  Shortcode name.
	 * @return string Rendered calendar HTML.
	 */
	public static function render_calendar( $user_attributes, $content, $shortcode_name ) {
		$attributes = shortcode_atts(
			array(
				'id'                 => '',
				'display'            => 'calendar',
				'orderby'            => '',
				'order'              => 'desc',
				'per_page'           => 10,
				'max_results'        => 0,
				'date_start'         => '',
				'date_end'           => '',
				'expand'             => '',
				'expand_instances'   => '',
				'timeframe'          => '',
				'views'              => '',
				'show_timezone'      => '',
				'description_source' => '',
			),
			$user_attributes,
			$shortcode_name
		);

		$ids_raw = trim( $attributes['id'] );

		// "all" keyword = load all calendars.
		if ( 'all' === strtolower( $ids_raw ) ) {
			$all_terms = get_terms(
				array(
					'taxonomy'   => 'event_cal',
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);

			$ids = is_wp_error( $all_terms ) ? array() : array_map( 'absint', $all_terms );

		} else {
			$ids = array_filter(
				array_map( 'absint', explode( ',', $ids_raw ) )
			);
		}

		// Default fallback.
		if ( empty( $ids ) ) {
			$default_id = \eventkoi_resolve_calendar_id( (int) get_option( 'eventkoi_default_event_cal', 0 ) );
			$ids        = $default_id ? array( $default_id ) : array();
		}

		$ids        = array_values( $ids );
		$primary_id = $ids[0];
		$display    = sanitize_text_field( $attributes['display'] );
		$orderby    = sanitize_key( $attributes['orderby'] );
		$order      = strtolower( sanitize_key( $attributes['order'] ) );
		$per_page   = absint( $attributes['per_page'] );
		$max_results = absint( $attributes['max_results'] );
		$date_start = sanitize_text_field( $attributes['date_start'] );
		$date_end   = sanitize_text_field( $attributes['date_end'] );

		$expand_instances_raw = isset( $attributes['expand_instances'] ) ? $attributes['expand_instances'] : '';
		$expand_instances     = false;
		$has_bare_expand      = is_array( $user_attributes ) && in_array( 'expand', $user_attributes, true );

		if ( is_array( $user_attributes ) && array_key_exists( 'expand', $user_attributes ) && ! array_key_exists( 'expand_instances', $user_attributes ) ) {
			$expand_instances_raw = $user_attributes['expand'];
		}

		if ( is_array( $user_attributes ) && ( array_key_exists( 'expand', $user_attributes ) || array_key_exists( 'expand_instances', $user_attributes ) || $has_bare_expand ) ) {
			if ( '' === (string) $expand_instances_raw ) {
				$expand_instances = true;
			} else {
				$expand_instances = (bool) filter_var( $expand_instances_raw, FILTER_VALIDATE_BOOLEAN );
			}
		}

		$per_page    = $per_page > 0 ? min( $per_page, 100 ) : 10;
		$max_results = $max_results > 0 ? min( $max_results, 1000 ) : 0;

		// Without an order of its own, the list shows upcoming events first, like the calendar's List tab.
		// A list with a date range keeps its order, because "upcoming" would hide the past days of that range.
		if ( '' === $orderby && '' === $date_start && '' === $date_end ) {
			$orderby = 'upcoming';
		}

		$allowed_orderby = array( 'modified', 'date_modified', 'date', 'publish_date', 'title', 'start_date', 'event_start', 'upcoming', 'past', 'past_events' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'date_modified';
		}

		if ( 'modified' === $orderby ) {
			$orderby = 'date_modified';
		}

		if ( 'date' === $orderby ) {
			$orderby = 'publish_date';
		}

		if ( 'start_date' === $orderby ) {
			$orderby = 'event_start';
		}
		if ( 'past_events' === $orderby ) {
			$orderby = 'past';
		}

		if ( ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
			$order = 'desc';
		}

		// "upcoming" defaults to nearest first unless explicitly overridden.
		if ( 'upcoming' === $orderby && ( ! is_array( $user_attributes ) || ! array_key_exists( 'order', $user_attributes ) ) ) {
			$order = 'asc';
		}

		$calendar = new \EventKoi\Core\Calendar( $primary_id );

		if ( true === $calendar::is_invalid() ) {
			return '';
		}

		ob_start();

		$calendar_args = array(
			'calendars' => $ids,
		);

		if ( '' !== trim( (string) $attributes['timeframe'] ) ) {
			$calendar_args['timeframe'] = sanitize_key( $attributes['timeframe'] );
		}

		if ( '' !== trim( (string) $attributes['views'] ) ) {
			$calendar_args['views'] = sanitize_text_field( $attributes['views'] );
		}

		if ( '' !== trim( (string) $attributes['show_timezone'] ) ) {
			$calendar_args['show_timezone'] = (bool) filter_var( $attributes['show_timezone'], FILTER_VALIDATE_BOOLEAN );
		}

		if ( 'list' === $display ) {
			$calendar_args['orderby']          = $orderby;
			$calendar_args['order']            = $order;
			$calendar_args['per_page']         = $per_page;
			$calendar_args['max_results']      = $max_results;
			$calendar_args['date_start']       = $date_start;
			$calendar_args['date_end']         = $date_end;
			$calendar_args['expand_instances'] = $expand_instances;

			$description_source = sanitize_key( (string) $attributes['description_source'] );
			if ( in_array( $description_source, array( 'description', 'excerpt' ), true ) ) {
				$calendar_args['description_source'] = $description_source;
			}
		}

		$html = eventkoi_get_calendar_content( $primary_id, $display, $calendar_args );

		if ( ! empty( $html ) ) {
			echo wp_kses_post( $html );
		}

		wp_enqueue_style( 'eventkoi-frontend' );

		$css = sprintf(
			':root { --fc-event-bg-color: %1$s; --fc-event-border-color: %1$s; --ek-calendar-accent: %1$s; }',
			esc_attr( eventkoi_accessible_calendar_color( $calendar::get_color() ) )
		);

		// eventkoi-frontend is only registered in production; attach to
		// eventkoi-frontend-tw which is always registered (dev + prod).
		wp_add_inline_style( 'eventkoi-frontend-tw', $css );

		return ob_get_clean();
	}


	/**
	 * Render a shortcode key, applying the shortcode's own date format to
	 * the start date key.
	 *
	 * The format only lasts for this one render, the same way the Event Data
	 * block applies its per-block date format.
	 *
	 * @param string $key    Normalized data key.
	 * @param string $format PHP date format from the shortcode, or empty.
	 * @return string
	 */
	private static function render_data_key( $key, $format ) {
		$format = trim( (string) $format );

		if ( '' === $format || ! in_array( $key, array( 'start_date', 'event_start_date' ), true ) ) {
			return \EventKoi\Core\Event::render_meta( $key );
		}

		$use_format = static function () use ( $format ) {
			return $format;
		};

		add_filter( 'eventkoi_resolved_date_format', $use_format );

		try {
			return \EventKoi\Core\Event::render_meta( $key );
		} finally {
			remove_filter( 'eventkoi_resolved_date_format', $use_format );
		}
	}

	/**
	 * Render event meta via shortcode.
	 *
	 * @param array  $user_attributes Shortcode attributes.
	 * @param string $content         Shortcode content.
	 * @param string $shortcode_name  Shortcode name.
	 * @return string Rendered output.
	 */
	public static function render_event_data( $user_attributes, $content, $shortcode_name ) {
		$attributes = shortcode_atts(
			array(
				'id'        => 0,
				'data'      => '',
				'with_name' => false,
				'format'    => '',
			),
			$user_attributes,
			$shortcode_name
		);

		// Prefer explicitly passed ID, otherwise resolve from context. The
		// shared resolver also refuses ids whose event is no longer public,
		// so a hardcoded id in a page-builder layout cannot keep exposing a
		// drafted or trashed event.
		$event_id = self::resolve_event_id_from_context( $attributes['id'] );

		// Bail if still no valid event ID or missing data parameter.
		if ( 0 === $event_id || empty( $attributes['data'] ) ) {
			return '';
		}

		$event = new \EventKoi\Core\Event( $event_id );

		$keys        = array_map( 'trim', explode( ',', $attributes['data'] ) );
		$parts       = array();
		$bare_parts  = array();
		$part_keys   = array();
		$auto_unwrap = false;
		$show_label  = self::parse_boolean_attribute( $attributes['with_name'] ?? false, is_array( $user_attributes ) && in_array( 'with_name', $user_attributes, true ) );

		foreach ( $keys as $key ) {
			$raw_key = strtolower( $key );

			// A taxonomy slug can contain hyphens, so those keys keep theirs.
			// Everything else stays on the historical underscore normalising.
			if ( 0 === strpos( $raw_key, 'event_tax_' ) || 0 === strpos( $raw_key, 'tax_' ) ) {
				$normalized_key = preg_replace( '/[^a-z0-9_.-]/', '', str_replace( ' ', '_', $raw_key ) );
			} else {
				$normalized_key = preg_replace( '/[^a-z0-9_]/', '', str_replace( '-', '_', $raw_key ) );
			}

			if ( ! empty( $normalized_key ) ) {

				if ( 'datetime' === $normalized_key ) {
					\EventKoi\Core\Event::suppress_inline_rulesummary( true );
				}

				if ( in_array( $normalized_key, array( 'image_url', 'event_image_url', 'url', 'event_url', 'ical', 'event_ical' ), true ) ) {
					$auto_unwrap = true;
				}

				$value      = self::render_data_key( $normalized_key, $attributes['format'] );
				$bare_value = null;
				if ( '' === $value ) {
					continue;
				}

				if ( in_array( $normalized_key, array( 'url', 'event_url' ), true ) ) {
					$bare_value = \EventKoi\Core\Event::get_url();
				} elseif ( in_array( $normalized_key, array( 'ical', 'event_ical' ), true ) ) {
					$bare_value = \EventKoi\Core\Event::get_ical();
				}

				if ( $show_label ) {
					if ( 0 === strpos( $normalized_key, 'event_field_' ) ) {
						$field_key = substr( $normalized_key, 12 );
						$label = $field_key;

						if ( class_exists( '\EventKoi\Core\Fields' ) ) {
							$field = Fields::get_field_by_key( $field_key );
							$label = $field['name'] ?? $label;
						}
						$value     = sprintf(
							'<span class="eventkoi-label">%1$s:</span> <span class="eventkoi-value">%2$s</span>',
							esc_html( $label ),
							wp_kses_post( $value )
						);
					} elseif ( 0 === strpos( $normalized_key, 'event_fieldgroup_' ) && ! preg_match( '/_with_name$/', $normalized_key ) ) {
						$normalized_key = $normalized_key . '_with_name';
						$value          = \EventKoi\Core\Event::render_meta( $normalized_key );
					}
				}

				$parts[]      = $value;
				$bare_parts[] = $bare_value;
				$part_keys[]  = $normalized_key;
			}
		}

		$output = implode(
			'',
			array_filter( $parts )
		);

		if ( empty( $output ) ) {
			return '';
		}

		// Automatically avoid wrapping when only an image URL is requested.
		if ( true === $auto_unwrap && 1 === count( array_filter( $parts ) ) ) {
			$filtered_parts = array_filter( $parts );
			$part_index     = key( $filtered_parts );
			if ( null !== $part_index && isset( $bare_parts[ $part_index ] ) && null !== $bare_parts[ $part_index ] ) {
				return (string) $bare_parts[ $part_index ];
			}

			return Blocks::run_shortcodes_in_event_text( wp_strip_all_tags( reset( $filtered_parts ) ), $event_id );
		}

		// The description sanitizer's allowed set, not wp_kses_post: the
		// details part legitimately carries normalized video embeds that the
		// stricter post context would silently strip.
		$allowed_html = \EventKoi\Core\Event::get_description_allowed_html();

		// Rows the plugin renders itself (the ticket box with its no-script
		// order form, the map mount, the series dates loop) carry a form,
		// inline styles and data attributes that filter would strip. They are
		// escaped at the source, so they pass through as rendered.
		$interactive = array( 'event_ticket_rsvp', 'event_gmap', 'event_series_dates' );
		$wrapped     = '';

		foreach ( $parts as $index => $item ) {
			if ( ! $item ) {
				continue;
			}

			$is_interactive = in_array( (string) ( $part_keys[ $index ] ?? '' ), $interactive, true );
			$wrapped       .= '<div class="eventkoi-data">' . ( $is_interactive ? $item : wp_kses( $item, $allowed_html ) ) . '</div>';
		}

		return Blocks::run_shortcodes_in_event_text( '<div class="eventkoi-shortcode">' . $wrapped . '</div>', $event_id );
	}

	/**
	 * Render RSVP block via shortcode.
	 *
	 * @param array  $user_attributes Shortcode attributes.
	 * @param string $content         Shortcode content.
	 * @param string $shortcode_name  Shortcode name.
	 * @return string Rendered output.
	 */
	public static function render_rsvp( $user_attributes, $content, $shortcode_name ) {
		$attributes = shortcode_atts(
			array(
				'event_id'    => 0,
				'instance_ts' => 0,
				'instance'    => 0,
			),
			$user_attributes,
			$shortcode_name
		);

		$event_id = self::resolve_event_id_from_context( $attributes['event_id'] );

		if ( 0 === $event_id ) {
			return '';
		}

		$attendance_mode = get_post_meta( $event_id, 'attendance_mode', true );
		if ( empty( $attendance_mode ) ) {
			$attendance_mode = 'rsvp';
		}

		if ( 'rsvp' !== $attendance_mode ) {
			return '';
		}

		$instance_ts = absint( $attributes['instance_ts'] );
		if ( 0 === $instance_ts && ! empty( $attributes['instance'] ) ) {
			$instance_ts = absint( $attributes['instance'] );
		}
		if ( 0 === $instance_ts ) {
			$instance_ts = function_exists( 'eventkoi_get_instance_id' )
				? absint( eventkoi_get_instance_id() )
				: 0;

			if ( 0 === $instance_ts && isset( $_GET['instance'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$instance_ts = absint( wp_unslash( $_GET['instance'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}

		// A recurring event made with EventKoi Pro has no single date to RSVP for
		// here. People opening their own RSVP link still get their form.
		if (
			0 === $instance_ts
			&& 'recurring' === get_post_meta( $event_id, 'date_type', true )
			&& empty( $_GET['eventkoi_rsvp'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			return '';
		}

		Scripts::enqueue_frontend_assets();

		$attrs = sprintf(
			'data-event-id="%1$d" data-instance-ts="%2$d"',
			(int) $event_id,
			(int) $instance_ts
		);

		return sprintf(
			'<div class="eventkoi-front"><div id="eventkoi-rsvp-%1$d" class="eventkoi-rsvp" %2$s></div></div>',
			(int) $event_id,
			$attrs
		);
	}

	/**
	 * Render tickets widget via shortcode.
	 *
	 * @param array  $user_attributes Shortcode attributes.
	 * @param string $content         Shortcode content.
	 * @param string $shortcode_name  Shortcode name.
	 * @return string Rendered output.
	 */
	public static function render_tickets( $user_attributes, $content, $shortcode_name ) {
		if ( function_exists( 'eventkoi_is_tickets_feature_enabled' ) && ! eventkoi_is_tickets_feature_enabled() ) {
			return '';
		}

		$attributes = shortcode_atts(
			array(
				'event_id'    => 0,
				'instance_ts' => 0,
				'instance'    => 0,
			),
			$user_attributes,
			$shortcode_name
		);

		$event_id = self::resolve_event_id_from_context( $attributes['event_id'] );

		if ( 0 === $event_id ) {
			return '';
		}

		$attendance_mode = get_post_meta( $event_id, 'attendance_mode', true );
		if ( empty( $attendance_mode ) ) {
			$attendance_mode = 'rsvp';
		}

		if ( 'tickets' !== $attendance_mode ) {
			return '';
		}

		$instance_ts = absint( $attributes['instance_ts'] );
		if ( 0 === $instance_ts && ! empty( $attributes['instance'] ) ) {
			$instance_ts = absint( $attributes['instance'] );
		}
		if ( 0 === $instance_ts ) {
			$instance_ts = function_exists( 'eventkoi_get_instance_id' )
				? absint( eventkoi_get_instance_id() )
				: 0;

			if ( 0 === $instance_ts && isset( $_GET['instance'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$instance_ts = absint( wp_unslash( $_GET['instance'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		}

		Scripts::enqueue_frontend_assets();

		$attrs = sprintf(
			'data-event-id="%1$d" data-instance-ts="%2$d"',
			(int) $event_id,
			(int) $instance_ts
		);

		// The mount node carries a server-rendered no-JS fallback form. React
		// replaces it on mount (modal stays primary); if the script never runs,
		// the form remains and can still complete a purchase.
		$fallback = \EventKoi\Core\Ticket_Fallback::render_form( $event_id, $instance_ts );

		return sprintf(
			'<div class="eventkoi-front"><div id="eventkoi-tickets-%1$d" class="eventkoi-tickets" %2$s>%3$s</div></div>',
			(int) $event_id,
			$attrs,
			$fallback
		);
	}

	/**
	 * Render check-in lookup via shortcode.
	 *
	 * @param array  $user_attributes Shortcode attributes.
	 * @param string $content         Shortcode content.
	 * @param string $shortcode_name  Shortcode name.
	 * @return string Rendered output.
	 */
	public static function render_checkin( $user_attributes, $content, $shortcode_name ) {
		$attributes = shortcode_atts(
			array(
				'token' => '',
			),
			$user_attributes,
			$shortcode_name
		);

		Scripts::enqueue_frontend_assets();

		$token = sanitize_text_field( $attributes['token'] );
		$attrs = $token ? sprintf( 'data-token="%s"', esc_attr( $token ) ) : '';

		return sprintf(
			'<div class="eventkoi-front"><div class="eventkoi-checkin" %1$s></div></div>',
			$attrs
		);
	}
}
