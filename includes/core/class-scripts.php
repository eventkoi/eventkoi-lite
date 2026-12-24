<?php
/**
 * Frontend scripts and styles loader.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles frontend scripts and inline styles.
 */
class Scripts {

	/**
	 * True while the page-wide loader runs, so calls from a calendar, event or
	 * form can be told apart from it.
	 *
	 * @var bool
	 */
	private static $loading_for_every_page = false;

	/**
	 * Set once something on the page asked for the frontend script.
	 *
	 * @var bool
	 */
	private static $script_in_use = false;

	/**
	 * Output buffer level opened to read the page before the footer scripts.
	 *
	 * @var int
	 */
	private static $page_buffer_level = 0;

	/**
	 * Constructor: Hooks into front-end actions.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ), 999 );
		add_action( 'template_redirect', array( __CLASS__, 'start_reading_page' ), PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'skip_script_on_pages_without_events' ), 0 );

		// SiteGround Optimizer (and similar) re-minify the already-minified Vite
		// bundle, mangling its template literals into a syntax error that breaks
		// the whole combined file so the calendar never renders. Exclude our
		// bundle from re-minification only — it stays in the combined file so its
		// React dependency order is preserved, but its (already valid) code is
		// left untouched.
		add_filter( 'sgo_js_minify_exclude', array( $this, 'exclude_from_js_optimizers' ) );
	}

	/**
	 * Add EventKoi's frontend script handles to a JS-optimizer exclusion list.
	 *
	 * @param array $handles Script handles the optimizer will skip.
	 * @return array
	 */
	public function exclude_from_js_optimizers( $handles ) {
		$handles   = is_array( $handles ) ? $handles : array();
		$handles[] = 'eventkoi-frontend';

		return apply_filters( 'eventkoi_js_optimizer_excluded_handles', $handles );
	}

	/**
	 * Enqueue frontend assets.
	 */
	public function enqueue_scripts() {
		self::$loading_for_every_page = true;
		self::enqueue_frontend_assets();
		self::$loading_for_every_page = false;
	}

	/**
	 * Whether the frontend script is left off pages that do not use it.
	 *
	 * Off by default: the script loads on every page. Turn it on with
	 * add_filter( 'eventkoi_load_script_only_when_used', '__return_true' );
	 *
	 * @return bool
	 */
	public static function loads_script_only_when_used() {
		/**
		 * Filter whether the frontend script loads only on pages that use it.
		 *
		 * @param bool $enabled Default false.
		 */
		return (bool) apply_filters( 'eventkoi_load_script_only_when_used', false );
	}

	/**
	 * Start reading the page, so its markup can be checked before the footer.
	 */
	public static function start_reading_page() {
		if ( ( ! self::loads_script_only_when_used() && ! self::loads_styles_only_when_used() ) || is_feed() || is_robots() || is_embed() ) {
			return;
		}

		if ( ob_start() ) {
			self::$page_buffer_level = ob_get_level();
		}
	}

	/**
	 * Leave the frontend script out when nothing on the page uses it.
	 *
	 * Runs right before the footer scripts print. Any doubt keeps the script.
	 */
	public static function skip_script_on_pages_without_events() {
		$script_switch = self::loads_script_only_when_used();
		$styles_switch = self::loads_styles_only_when_used();

		if ( ! $script_switch && ! $styles_switch ) {
			return;
		}

		$needed   = self::$script_in_use || self::request_uses_script() || self::page_has_event_markup();
		$readable = self::$page_buffer_level && ob_get_level() === self::$page_buffer_level;

		$styles_needed = true;

		if ( $styles_switch && $readable ) {
			/**
			 * Filter whether this page needs the frontend stylesheets.
			 *
			 * @param bool $needed Whether EventKoi found markup its stylesheets apply to.
			 */
			$styles_needed = (bool) apply_filters( 'eventkoi_page_needs_frontend_styles', $needed || self::page_has_styled_markup() );
		}

		if ( $readable ) {
			if ( $styles_needed ) {
				ob_end_flush();
			} else {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The page as WordPress printed it, minus our own stylesheet tags.
				echo self::without_frontend_styles( (string) ob_get_clean() );
			}
		}
		self::$page_buffer_level = 0;

		/**
		 * Filter whether this page needs the frontend script.
		 *
		 * @param bool $needed Whether EventKoi found a use for the script.
		 */
		if ( $script_switch && ! apply_filters( 'eventkoi_page_needs_frontend_script', $needed ) ) {
			wp_dequeue_script( 'eventkoi-frontend' );
		}
	}

	/**
	 * Whether the frontend stylesheets are left off pages that do not use them.
	 *
	 * Off by default: the stylesheets load on every page. Turn it on with
	 * add_filter( 'eventkoi_load_styles_only_when_used', '__return_true' );
	 *
	 * @return bool
	 */
	public static function loads_styles_only_when_used() {
		/**
		 * Filter whether the frontend stylesheets load only on pages that use them.
		 *
		 * @param bool $enabled Default false.
		 */
		return (bool) apply_filters( 'eventkoi_load_styles_only_when_used', false );
	}

	/**
	 * Whether the page printed so far holds markup the frontend stylesheets
	 * apply to. Wider than the script check: every rule in the stylesheets
	 * hangs off an EventKoi class, ID or data attribute, a calendar grid
	 * class, or one of the template images.
	 *
	 * Returns true when the page cannot be read in full.
	 *
	 * @return bool
	 */
	private static function page_has_styled_markup() {
		if ( ! self::$page_buffer_level || ob_get_level() !== self::$page_buffer_level ) {
			return true;
		}

		$html = (string) ob_get_contents();
		$body = stripos( $html, '<body' );

		if ( false === $body ) {
			return true;
		}

		$html = substr( $html, $body );

		foreach ( array( 'data-ek', 'data-eventkoi', 'data-event-popover', '/templates/assets/' ) as $marker ) {
			if ( false !== strpos( $html, $marker ) ) {
				return true;
			}
		}

		$found = preg_match( '~\b(?:class|id)\s*=\s*(["\'])[^"\']*(?:eventkoi|(?<![\w-])ek-|(?<![\w-])fc(?![\w]))~i', $html );

		// A failed match counts as found, so the stylesheets stay.
		return 0 !== $found;
	}

	/**
	 * Take the frontend stylesheet tags out of a page.
	 *
	 * @param string $html Page markup printed so far.
	 * @return string The same markup when nothing could be removed safely.
	 */
	private static function without_frontend_styles( $html ) {
		$without = preg_replace(
			array(
				'~<link\b[^>]*\bid=(["\'])eventkoi-frontend(?:-tw)?-css\1[^>]*>\s*~i',
				'~<style\b[^>]*\bid=(["\'])eventkoi-frontend(?:-tw)?-inline-css\1[^>]*>.*?</style>\s*~is',
			),
			'',
			$html
		);

		return is_string( $without ) ? $without : $html;
	}

	/**
	 * Requests that always get the script: event and calendar pages, previews,
	 * and any URL with a query string (checkout returns, timezone links, the
	 * setup tour, page builder editors).
	 *
	 * @return bool
	 */
	private static function request_uses_script() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks whether the URL has a query string.
		if ( ! empty( $_GET ) ) {
			return true;
		}

		return is_singular( 'eventkoi_event' ) || is_post_type_archive( 'eventkoi_event' ) || is_tax( 'event_cal' ) || is_preview() || is_customize_preview();
	}

	/**
	 * Whether the page printed so far holds markup the frontend script works on.
	 *
	 * Returns true when the page cannot be read in full.
	 *
	 * @return bool
	 */
	private static function page_has_event_markup() {
		if ( ! self::$page_buffer_level || ob_get_level() !== self::$page_buffer_level ) {
			return true;
		}

		$html = (string) ob_get_contents();
		$body = stripos( $html, '<body' );

		if ( false === $body ) {
			return true;
		}

		$html = substr( $html, $body );

		foreach ( self::event_markup_markers() as $marker ) {
			if ( false !== strpos( $html, $marker ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Pieces of markup the frontend script attaches to.
	 *
	 * @return array
	 */
	private static function event_markup_markers() {
		$markers = array(
			'eventkoi-calendar-',
			'eventkoi-front',
			'eventkoi-tickets',
			'eventkoi-rsvp',
			'eventkoi-checkin',
			'eventkoi-qr-checkin',
			'eventkoi-gmap',
			'eventkoi-location',
			'eventkoi-rule-summary',
			'eventkoi-onboarding-widget',
			'eventkoi-portal-host',
			'ek-datetime',
			'ek-timezone',
			'ek-location',
			'ek-compact',
			'data-ek-timezone-select',
			'data-ek-location-line',
			'data-eventkoi-rich-description',
			'data-event-popover',
			'#buy-tickets',
			'#add-to-cal',
			'#event-share',
		);

		/**
		 * Filter the markup that makes a page load the frontend script.
		 *
		 * @param array $markers Text looked for in the page body.
		 */
		return (array) apply_filters( 'eventkoi_frontend_script_markers', $markers );
	}

	/**
	 * Register and enqueue frontend assets, so they can also be reused elsewhere (Elementor).
	 */
	public static function enqueue_frontend_assets() {
		if ( ! self::$loading_for_every_page ) {
			self::$script_in_use = true;
		}

		static $registered = false;

		$build_dir  = EVENTKOI_PLUGIN_DIR . 'scripts/frontend/build/';
		$asset_path = $build_dir . 'index.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset_file = include $asset_path;
		$build_url  = EVENTKOI_PLUGIN_URL . 'scripts/frontend/build/';
		$hot_file   = $build_dir . '.vite-hot';
		$is_dev     = file_exists( $hot_file );

		// Register and enqueue JS (once).
		if ( ! $registered ) {
			$registered = true;

			if ( $is_dev ) {
				$vite_url = trim( file_get_contents( $hot_file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				wp_register_script(
					'eventkoi-frontend',
					$vite_url . '/src/index.js',
					$asset_file['dependencies'],
					null,
					true
				);
				add_filter(
					'script_loader_tag',
					function ( $tag, $handle ) use ( $vite_url ) {
						if ( 'eventkoi-frontend' !== $handle ) {
							return $tag;
						}
						$client = '<script type="module" src="' . esc_url( $vite_url . '/@vite/client' ) . '"></script>' . "\n";
						$tag    = str_replace( array( " type='text/javascript'", ' type="text/javascript"' ), '', $tag );
						$tag    = str_replace( '<script ', '<script type="module" ', $tag );
						return $client . $tag;
					},
					10,
					2
				);
			} else {
				wp_register_script(
					'eventkoi-frontend',
					$build_url . 'index.js',
					$asset_file['dependencies'],
					$asset_file['version'],
					true
				);
			}
		}
		wp_enqueue_script( 'eventkoi-frontend' );

		// Prepare localized variables.
		$event_id = get_the_ID();
		$event    = $event_id ? new Event( $event_id ) : null;
		$calendar = Calendar::get_meta();
		$settings = Settings::get();

		$current_user = wp_get_current_user();
		$rsvp_user    = array();

		if ( $current_user && $current_user->ID ) {
			$first_name = isset( $current_user->first_name ) ? sanitize_text_field( $current_user->first_name ) : '';
			$last_name  = isset( $current_user->last_name ) ? sanitize_text_field( $current_user->last_name ) : '';
			$full_name  = trim( $first_name . ' ' . $last_name );

			$rsvp_user = array(
				'id'         => (int) $current_user->ID,
				'name'       => $full_name,
				'first_name' => $first_name,
				'last_name'  => $last_name,
				'email'      => sanitize_email( $current_user->user_email ),
			);
		}

		$params = array(
			'is_admin'             => current_user_can( 'manage_options' ),
			'admin_page'           => admin_url( 'admin.php?page=eventkoi' ),
			'demo_event_id'        => (int) get_option( 'eventkoi_demo_event_id', 0 ),
			'default_cal_id'       => \eventkoi_resolve_calendar_id( (int) get_option( 'eventkoi_default_event_cal', 0 ) ),
			'version'              => EVENTKOI_VERSION,
			'api'                  => EVENTKOI_API,
			'rest_url'             => esc_url_raw( rest_url( EVENTKOI_API ) ),
			'event'                => $event ? $event::get_meta() : array(),
			'ical'                 => $event ? $event::get_ical() : '',
			'no_events'            => __( 'No events found.', 'eventkoi-lite' ),
			'timezone'             => wp_timezone_string(),
			'timezone_offset'      => ( get_option( 'gmt_offset' ) ?? 0 ) * 3600,
			'date_format'          => \eventkoi_resolved_date_format(),
			'time_format_string'   => \eventkoi_resolved_time_format(),
			'time_format_base'     => (string) get_option( 'time_format', 'g:i a' ),
			'time_format_custom'   => ! empty( $settings['time_format_string'] ),
			'gmap'                 => array(
				'api_key'   => $settings['gmap_api_key'] ?? '',
				'connected' => ! empty( $settings['gmap_connection_status'] ),
			),
			'time_format'          => $settings['time_format'] ?? '12',
			'meridiem'             => \eventkoi_get_meridiem_words(),
			'day_start_time'       => $settings['day_start_time'] ?? '07:00',
			'locale'               => determine_locale(),
			'startday'             => empty( $calendar['startday'] ) ? $settings['week_starts_on'] : $calendar['startday'],
			'working_days'         => isset( $settings['working_days'] ) && is_array( $settings['working_days'] )
				? array_values( array_map( 'intval', $settings['working_days'] ) )
				: array( 0, 1, 2, 3, 4 ),
				'auto_detect_timezone' => rest_sanitize_boolean( $settings['auto_detect_timezone'] ?? false ),
			'nonce'                => wp_create_nonce( 'wp_rest' ),
			'ajax_url'             => admin_url( 'admin-ajax.php' ),
			'rsvp_user'            => $rsvp_user,
			'rsvp_fields'          => Rsvps::get_custom_fields( (int) $event_id ),
			'checkout_fields'      => Orders::get_checkout_fields( (int) $event_id ),
			'rsvp_show_name'       => (bool) apply_filters( 'eventkoi_rsvp_show_name_field', true, (int) $event_id ),
			// Filter-only behavior, no UI. Defaults off.
			'mobile_list_default'  => (bool) apply_filters( 'eventkoi_calendar_mobile_list_default', false ),
		);

		wp_localize_script(
			'eventkoi-frontend',
			'eventkoi_params',
			apply_filters( 'eventkoi_frontend_params', $params )
		);

		$tour = \EventKoi\API\Onboarding::get_front_context();

		if ( $tour ) {
			wp_localize_script( 'eventkoi-frontend', 'eventkoiTourFront', $tour );
		}

		wp_set_script_translations(
			'eventkoi-frontend',
			'eventkoi-lite',
			WP_LANG_DIR . '/plugins'
		);

		// Enqueue styles.
		/**
		 * Filter whether the bundled frontend stylesheets are loaded.
		 *
		 * Themes that style the calendar entirely themselves can return false
		 * here. Dequeuing by handle also works, but these styles are enqueued
		 * late (priority 999), so a dequeue on the default priority runs first
		 * and silently does nothing. Markup and behaviour are unaffected; only
		 * the CSS is skipped.
		 *
		 * @param bool $enqueue Whether to load the bundled styles. Default true.
		 */
		$enqueue_styles = (bool) apply_filters( 'eventkoi_enqueue_frontend_styles', true );

		if ( $enqueue_styles ) {
			wp_register_style( 'eventkoi-frontend-tw', $build_url . 'tailwind.css', array(), $asset_file['version'] );
			wp_enqueue_style( 'eventkoi-frontend-tw' );
		}

		if ( ! $is_dev && $enqueue_styles ) {
			wp_register_style( 'eventkoi-frontend', $build_url . 'index.css', array(), $asset_file['version'] );
			wp_enqueue_style( 'eventkoi-frontend' );
		}

		// Inline css.
		if ( is_tax( 'event_cal' ) ) {
			$term = get_queried_object();
			if ( $term && ! is_wp_error( $term ) && isset( $term->term_id ) ) {
				$calendar = new Calendar( $term->term_id );
				$color    = $calendar::get_color();

				$css = sprintf(
					':root { --fc-event-bg-color: %1$s; --fc-event-border-color: %1$s; --ek-calendar-accent: %1$s; }',
					esc_attr( eventkoi_accessible_calendar_color( $color ) )
				);

				// eventkoi-frontend is only registered in production; in dev
				// mode (vite) it doesn't exist and wp_add_inline_style would
				// silently no-op. eventkoi-frontend-tw is always registered.
				wp_add_inline_style( 'eventkoi-frontend-tw', $css );
			}
		}
	}
}
