<?php
/**
 * Template.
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
 * Template.
 */
class Template {
	/**
	 * Initial template_include path before third-party overrides.
	 *
	 * @var string
	 */
	private static $initial_template_include = '';

	/**
	 * Init.
	 */
	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register_plugin_templates' ) );

		add_action( 'single_template', array( __CLASS__, 'single_event' ) );
		add_action( 'taxonomy_template', array( __CLASS__, 'single_calendar' ) );

		add_filter( 'pre_get_document_title', array( __CLASS__, 'maybe_override_instance_title' ) );

		add_action( 'wp_head', array( __CLASS__, 'maybe_output_canonical_tag' ) );
		add_action( 'wp_head', array( __CLASS__, 'maybe_output_robots_tag' ), 1 );
		add_action( 'get_header', array( __CLASS__, 'watch_theme_header' ), PHP_INT_MAX );
		add_action( 'wp_head', array( __CLASS__, 'maybe_output_viewport_meta' ), 0 );

		add_action( 'template_redirect', array( __CLASS__, 'maybe_block_trashed_instance' ) );

		add_filter( 'template_include', array( __CLASS__, 'force_instance_block_template' ), 50 );
		add_filter( 'template_include', array( __CLASS__, 'maybe_force_series_template' ), 52 );
		add_filter( 'template_include', array( __CLASS__, 'maybe_inject_rsvp_block_template_content' ), 60 );
		add_filter( 'template_include', array( __CLASS__, 'maybe_space_out_default_template' ), 10001 );
		add_filter( 'template_include', array( __CLASS__, 'maybe_force_bb_layout_editor_template' ), 40 );
		add_filter( 'single_template', array( __CLASS__, 'maybe_force_bb_layout_editor_template' ), 40 );
		add_filter( 'singular_template', array( __CLASS__, 'maybe_force_bb_layout_editor_template' ), 40 );
		add_filter( 'template_include', array( __CLASS__, 'capture_initial_template_include' ), 1 );

		// A Divi Library layout shown on an event or calendar page is not part
		// of that page's own content, so Divi's per-page stylesheet would
		// leave out what the layout needs (the column grid first of all).
		add_filter( 'divi_frontend_assets_dynamic_assets_utils_use_dynamic_assets', array( __CLASS__, 'maybe_load_full_divi_styles' ) );
		add_filter( 'et_use_dynamic_css', array( __CLASS__, 'maybe_load_full_divi_styles' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'match_divi_header_footer_spacing' ), 99999999 );
		add_filter( 'et_builder_should_load_framework', array( Divi_Templates::class, 'load_builder_on_eventkoi_screen' ) );
		add_filter( 'template_include', array( __CLASS__, 'enforce_explicit_default_template' ), 9999 );
		add_filter( 'template_include', array( __CLASS__, 'maybe_force_elementor_preview_template' ), 10000 );
		add_filter( 'fl_builder_render_module_content', array( __CLASS__, 'maybe_replace_tokens_in_beaver_module_output' ), 20, 2 );
		add_filter( 'fl_theme_builder_template_include', array( __CLASS__, 'maybe_override_beaver_themer_template_include' ), 20, 2 );
		add_filter( 'deprecated_file_trigger_error', array( __CLASS__, 'maybe_disable_deprecated_file_warnings_for_bb_editor' ), 10, 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'maybe_preserve_event_single_pagination' ), 20, 2 );

		add_filter( 'render_block', array( __CLASS__, 'maybe_inject_series_backlink' ), 8, 2 );
		add_filter( 'eventkoi_get_content', array( __CLASS__, 'maybe_inject_rsvp_shortcode' ), 20 );

		// Fix rewrite conflict: TEC's /event/{slug}/ rule can capture EventKoi slugs.
		add_filter( 'request', array( __CLASS__, 'fix_tec_rewrite_conflict' ), 5 );

		// Prevent TEC from loading its template on EventKoi events.
		add_filter( 'tribe_events_views_v2_bootstrap_pre_should_load', array( __CLASS__, 'prevent_tec_template_hijack' ), 10, 2 );
	}

	/**
	 * Fix rewrite conflict between TEC and EventKoi.
	 *
	 * Both plugins use /event/ as the base slug. TEC's catch-all rewrite rule
	 * `event/([^/]+)` can match EventKoi slugs, resolving them as tribe_events.
	 * This filter detects that case and swaps the query vars so WordPress
	 * loads the correct eventkoi_event post.
	 *
	 * @param array $query_vars Parsed query vars from the matched rewrite rule.
	 * @return array Corrected query vars.
	 */
	public static function fix_tec_rewrite_conflict( $query_vars ) {
		if ( empty( $query_vars['tribe_events'] ) || ! class_exists( 'Tribe__Events__Main' ) ) {
			return $query_vars;
		}

		$slug    = sanitize_title( $query_vars['tribe_events'] );
		$ek_post = get_page_by_path( $slug, OBJECT, 'eventkoi_event' );

		if ( ! $ek_post ) {
			return $query_vars;
		}

		// Swap query vars to load the EventKoi event instead.
		unset( $query_vars['tribe_events'] );
		$query_vars['post_type']      = 'eventkoi_event';
		$query_vars['eventkoi_event'] = $slug;
		$query_vars['name']           = $slug;

		return $query_vars;
	}

	/**
	 * Prevent The Events Calendar from loading its template on EventKoi events.
	 *
	 * @param bool|null $should_load Current value (null = not yet decided).
	 * @param \WP_Query $query       The main query object.
	 * @return bool|null False to prevent TEC template, null to let TEC decide.
	 */
	public static function prevent_tec_template_hijack( $should_load, $query ) {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() ) {
			return $should_load;
		}

		if ( is_singular( 'eventkoi_event' ) ) {
			return false;
		}

		return $should_load;
	}

	/**
	 * Preserve paged URLs on single EventKoi event pages.
	 *
	 * WordPress canonical redirects typically strip `/page/{n}` on singular posts.
	 * Beaver Loop pagination on event singles uses those URLs, so keep them intact.
	 *
	 * @param string|false $redirect_url  Canonical redirect URL.
	 * @param string       $requested_url Original requested URL.
	 * @return string|false
	 */
	public static function maybe_preserve_event_single_pagination( $redirect_url, $requested_url ) {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return $redirect_url;
		}

		$requested_path   = (string) wp_parse_url( (string) $requested_url, PHP_URL_PATH );
		$has_page_segment = (bool) preg_match( '#/page/\d+/?$#', $requested_path );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect guard based on URL query vars.
		$has_paged_query = isset( $_GET['paged'] ) || isset( $_GET['page'] );

		if ( $has_page_segment || $has_paged_query ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Register plugin templates.
	 */
	public static function register_plugin_templates() {

		$args = array(
			'title'       => __( 'Event', 'eventkoi-lite' ),
			'description' => __( 'Default template for a single event view.', 'eventkoi-lite' ),
			'content'     => self::get_default_event_template(),
		);

		self::register_template( 'single-eventkoi_event', apply_filters( 'eventkoi_event_template_args', $args ) );

		// Event series template (for recurring events).
		$series_args = array(
			'title'       => __( 'Event Series', 'eventkoi-lite' ),
			'description' => __( 'Template used when viewing a recurring event series.', 'eventkoi-lite' ),
			'content'     => self::get_event_series_template(),
		);

		self::register_template( 'single-eventkoi_event-series', apply_filters( 'eventkoi_event_series_template_args', $series_args ) );
	}

	/**
	 * Register one of the plugin's block templates.
	 *
	 * WordPress 6.7 and 6.7.1 refuse template names with an underscore, which
	 * our post type has. There the template is registered under an accepted
	 * name first, then stored under its real one, as 6.7.2 and newer do.
	 *
	 * @param string $slug Template slug.
	 * @param array  $args Template arguments.
	 */
	private static function register_template( $slug, $args ) {
		$name = eventkoi_plugin_name() . '//' . $slug;

		if ( version_compare( get_bloginfo( 'version' ), '6.7.2', '>=' ) ) {
			register_block_template( $name, $args );
			return;
		}

		$accepted = str_replace( '_', '-', $name );
		$template = register_block_template( $accepted, $args );

		if ( is_wp_error( $template ) ) {
			return;
		}

		unregister_block_template( $accepted );

		$template->slug = $slug;
		$template->id   = get_stylesheet() . '//' . $slug;

		$store = \Closure::bind(
			static function ( $registry ) use ( $name, $template ) {
				$registry->registered_templates[ $name ] = $template;
			},
			null,
			\WP_Block_Templates_Registry::class
		);
		$store( \WP_Block_Templates_Registry::get_instance() );
	}

	/**
	 * Load a single event template.
	 *
	 * @param string $single A single template.
	 */
	public static function single_event( $single ) {
		global $post;

		if ( eventkoi_current_theme_support() ) {
			return $single;
		}

		if ( is_singular( 'eventkoi_event' ) && isset( $post->post_type ) && 'eventkoi_event' === $post->post_type ) {
			$default_file = EVENTKOI_PLUGIN_DIR . 'includes/core/views/single-event-page.php';
			if ( file_exists( $default_file ) ) {
				$single = $default_file;
			}
		}

		return $single;
	}

	/**
	 * Load a single calendar template.
	 *
	 * @param string $single A single template.
	 */
	public static function single_calendar( $single ) {
		global $post;

		if ( is_tax( 'event_cal' ) ) {
			// A page builder template chosen for calendar pages renders the
			// whole page (it exits); otherwise the PHP template takes over.
			$settings = Settings::get();
			self::render_builder_template( (string) ( $settings['default_calendar_template'] ?? '' ), null, 'calendar' );

			$default_file = EVENTKOI_PLUGIN_DIR . 'includes/core/views/single-calendar-page.php';
			if ( file_exists( $default_file ) ) {
				$single = $default_file;
			}
		}

		return $single;
	}

	/**
	 * Space out our own event page templates on themes that have no spacing.
	 *
	 * Runs last, on the template the event page is about to show. One that was
	 * edited in the Site Editor, or that comes from the theme, is never touched.
	 *
	 * @param string $template Template file path.
	 * @return string
	 */
	public static function maybe_space_out_default_template( $template ) {
		if ( ! wp_is_block_theme() || ! is_singular( 'eventkoi_event' ) ) {
			return $template;
		}

		global $_wp_current_template_id, $_wp_current_template_content;

		if ( empty( $_wp_current_template_id ) || empty( $_wp_current_template_content ) ) {
			return $template;
		}

		$block_template = get_block_template( $_wp_current_template_id );

		if ( $block_template && 'plugin' === $block_template->source && empty( $block_template->wp_id ) ) {
			$_wp_current_template_content = self::mark_series_cards( self::space_out_blocks( $_wp_current_template_content ) );
		}

		return $template;
	}

	/**
	 * Add spacing to our own event page markup on themes that have none.
	 *
	 * Our buttons, date cards and their columns leave the space between blocks
	 * to the theme. A theme that sets it to 0 made them touch. Only that case is
	 * changed: with any other theme the markup comes back exactly as it was, and
	 * a block type the theme gives its own spacing is left alone.
	 *
	 * @param string $content Block markup of one of our default layouts.
	 * @return string
	 */
	public static function space_out_blocks( $content ) {
		if ( ! wp_is_block_theme() || ! self::is_zero_gap( wp_get_global_styles( array( 'spacing', 'blockGap' ) ) ) ) {
			return $content;
		}

		$card   = '<div class="wp-block-group eventkoi-event-loop-card">';
		$spaced = array(
			'core/buttons' => array(
				'<!-- wp:buttons {"layout":{"type":"flex","flexWrap":"wrap"}} -->' => '<!-- wp:buttons {"layout":{"type":"flex","flexWrap":"wrap"},"style":{"spacing":{"blockGap":"10px"}}} -->',
				'<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"right","flexWrap":"wrap"}} -->' => '<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"right","flexWrap":"wrap"},"style":{"spacing":{"blockGap":"10px"}}} -->',
			),
			'core/columns' => array(
				$card . '<!-- wp:columns -->' => $card . '<!-- wp:columns {"style":{"spacing":{"blockGap":{"top":"15px","left":"30px"}}}} -->',
				'<!-- wp:columns {"style":{"spacing":{"blockGap":{"left":"30px"}}}} -->' => '<!-- wp:columns {"style":{"spacing":{"blockGap":{"top":"30px","left":"30px"}}}} -->',
			),
			'core/column'  => array(
				'<!-- wp:column {"width":"70%"} -->' => '<!-- wp:column {"width":"70%","style":{"spacing":{"blockGap":"8px"}}} -->',
			),
		);

		foreach ( $spaced as $block_name => $markup ) {
			if ( ! self::has_own_gap( $block_name ) ) {
				$content = strtr( $content, $markup );
			}
		}

		// The event loop prints its own list, which takes no spacing from the
		// theme's block settings, so the cards carry it themselves.
		return str_replace( $card, '<div class="wp-block-group eventkoi-event-loop-card" style="margin-bottom:30px">', $content );
	}

	/**
	 * Mark the date cards of our own series list.
	 *
	 * The stylesheet lets a marked card without a photo start on the left. Event
	 * lists people built themselves use the same card and are not marked.
	 *
	 * @param string $content Block markup of one of our default layouts.
	 * @return string
	 */
	public static function mark_series_cards( $content ) {
		return str_replace(
			'<div class="wp-block-group eventkoi-event-loop-card"',
			'<div class="wp-block-group eventkoi-event-loop-card eventkoi-series-card"',
			$content
		);
	}

	/**
	 * Put a smallest space between the parts of our series page.
	 *
	 * Classic themes ignore the spacing in our block markup and leave it to the
	 * margins of their own paragraphs and headings. Some have none (Kadence,
	 * Divi), and everything stuck together.
	 *
	 * @param string $content Block markup of our default series layout.
	 * @return string
	 */
	public static function add_min_gaps( $content ) {
		if ( wp_is_block_theme() ) {
			return $content;
		}

		$gap = '<div class="eventkoi-min-gap" aria-hidden="true"></div>';

		$content = str_replace( '<div class="wp-block-group eventkoi-front" style="margin-top:40px', '<div class="wp-block-group eventkoi-front eventkoi-classic-page" style="margin-top:40px', $content );

		return (string) preg_replace(
			array(
				'/(<!-- wp:heading \{"level":1\} -->|<!-- wp:paragraph -->\s*<p>Starts on|<!-- wp:buttons |<!-- wp:paragraph \{"metadata"|<!-- wp:query \{)/',
				'/(<!-- wp:eventkoi\/event-data \{"field")/',
				'/(<!-- \/wp:columns -->)(<\/div>\s*<!-- \/wp:group -->\s*<!-- \/wp:eventkoi\/event-query-item -->)/',
			),
			array( $gap . '$1', $gap . '$1', '$1' . $gap . '$2' ),
			$content
		);
	}

	/**
	 * Whether the theme gives a block type a spacing of its own.
	 *
	 * WordPress answers with all of the theme's styles when the block has none.
	 *
	 * @param string $block_name Block type.
	 * @return bool
	 */
	private static function has_own_gap( $block_name ) {
		$gap = wp_get_global_styles( array( 'spacing', 'blockGap' ), array( 'block_name' => $block_name ) );

		if ( is_array( $gap ) ) {
			return isset( $gap['left'] ) && ! self::is_zero_gap( $gap['left'] );
		}

		return ! empty( $gap ) && ! self::is_zero_gap( $gap );
	}

	/**
	 * Whether a theme's space between blocks is 0.
	 *
	 * @param mixed $gap Block gap from the theme's styles.
	 * @return bool
	 */
	private static function is_zero_gap( $gap ) {
		return is_scalar( $gap ) && 1 === preg_match( '/^0+(\.0+)?[a-z%]*$/i', trim( (string) $gap ) );
	}

	/**
	 * Get default event template markup.
	 */
	public static function get_default_event_template() {
		ob_start();

		include EVENTKOI_PLUGIN_DIR . 'templates/single-event.php';

		$content = ob_get_clean();

		return apply_filters( 'eventkoi_get_default_event_template', $content );
	}

	/**
	 * Inject the RSVP shortcode into event templates when missing.
	 *
	 * @param string $content Template markup.
	 * @return string
	 */
	public static function maybe_inject_rsvp_shortcode( $content ) {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return $content;
		}

		return self::inject_rsvp_shortcode( $content );
	}

	/**
	 * Inject the RSVP shortcode into block template content when missing.
	 *
	 * @param string $template Template file path.
	 * @return string
	 */
	public static function maybe_inject_rsvp_block_template_content( $template ) {
		if ( ! wp_is_block_theme() || ! is_singular( 'eventkoi_event' ) ) {
			return $template;
		}

		global $_wp_current_template_content;

		if ( empty( $_wp_current_template_content ) ) {
			return $template;
		}

		$_wp_current_template_content = self::inject_rsvp_shortcode(
			$_wp_current_template_content
		);

		return $template;
	}

	/**
	 * Inject the RSVP shortcode markup into template content.
	 *
	 * @param string $content Template markup.
	 * @return string
	 */
	private static function inject_rsvp_shortcode( $content ) {
		if ( false !== strpos( $content, 'eventkoi_rsvp' ) || false !== strpos( $content, 'event_ticket_rsvp' ) ) {
			return $content;
		}

		$shortcode_block = "\n<!-- wp:paragraph {\"metadata\":{\"bindings\":{\"content\":{\"source\":\"core/post-meta\",\"args\":{\"key\":\"event_ticket_rsvp\"}}}}} -->\n<p></p>\n<!-- /wp:paragraph -->\n";
		$marker          = '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"core/post-meta","args":{"key":"event_gmap"}}}}} -->';

		if ( false !== strpos( $content, $marker ) ) {
			return str_replace( $marker, $shortcode_block . $marker, $content );
		}

		return $content . $shortcode_block;
	}

	/**
	 * Get default event series template markup.
	 *
	 * @return string
	 */
	public static function get_event_series_template() {
		ob_start();

		include EVENTKOI_PLUGIN_DIR . 'templates/single-event-series.php';

		$content = ob_get_clean();

		return apply_filters( 'eventkoi_get_event_series_template', $content );
	}

	/**
	 * Override document title with instance-specific title if present.
	 *
	 * @param string $title Original document title.
	 *
	 * @return string
	 */
	public static function maybe_override_instance_title( $title ) {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return $title;
		}

		$instance_ts = eventkoi_get_instance_id();

		if ( empty( $instance_ts ) ) {
			return $title;
		}

		$post_id = get_the_ID();

		if ( ! $post_id ) {
			return $title;
		}

		$event     = new \EventKoi\Core\Event( $post_id );
		$overrides = $event->get_recurrence_overrides();

		if (
			isset( $overrides[ $instance_ts ]['title'] ) &&
			is_string( $overrides[ $instance_ts ]['title'] ) &&
			! empty( $overrides[ $instance_ts ]['title'] )
		) {
			return wp_strip_all_tags( $overrides[ $instance_ts ]['title'] );
		}

		return $event->get_title();
	}

	/**
	 * Output canonical tag for recurring event instance.
	 */
	public static function maybe_output_canonical_tag() {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return;
		}

		$instance = eventkoi_get_instance_id();

		if ( empty( $instance ) ) {
			return;
		}

		$post_id       = get_the_ID();
		$canonical_url = get_permalink( $post_id );

		if ( empty( $canonical_url ) ) {
			return;
		}

		printf(
			'<link rel="canonical" href="%s" />' . "\n",
			esc_url( $canonical_url )
		);
	}

	/**
	 * Output robots noindex for recurring instances.
	 */
	public static function maybe_output_robots_tag() {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return;
		}

		$instance_ts = eventkoi_get_instance_id();

		if ( empty( $instance_ts ) ) {
			return;
		}

		echo '<meta name="robots" content="noindex,follow" />' . "\n";
	}

	/**
	 * Output buffer level of the theme's header while it is being read, 0 when not.
	 *
	 * @var int
	 */
	private static $header_buffer = 0;

	/**
	 * Read what the theme prints between get_header() and wp_head().
	 *
	 * @return void
	 */
	public static function watch_theme_header() {
		if ( ! self::$header_buffer && ! did_action( 'wp_head' ) && ob_start() ) {
			self::$header_buffer = ob_get_level();
		}
	}

	/**
	 * Output viewport meta tag for responsive layouts, unless the theme or
	 * WordPress has its own: ours would come later and replace its settings.
	 *
	 * @return void
	 */
	public static function maybe_output_viewport_meta() {
		$header = '';
		if ( self::$header_buffer && ob_get_level() === self::$header_buffer ) {
			$header = (string) ob_get_flush();
		}
		self::$header_buffer = 0;

		if (
			preg_match( '/<meta\b[^>]*\bname=["\']?viewport\b/i', $header )
			|| false !== has_action( 'wp_head', '_block_template_viewport_meta_tag' )
		) {
			return;
		}
		?>
		<meta name="viewport" content="<?php echo esc_attr( 'width=device-width, initial-scale=1' ); ?>"/>
		<?php
	}

	/**
	 * Prevent viewing a trashed recurring instance by redirecting to base event page.
	 */
	public static function maybe_block_trashed_instance() {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return;
		}

		$instance_ts = eventkoi_get_instance_id();

		if ( empty( $instance_ts ) ) {
			return;
		}

		$post_id = get_the_ID();

		if ( ! $post_id ) {
			return;
		}

		$event     = new \EventKoi\Core\Event( $post_id );
		$overrides = $event->get_recurrence_overrides();

		if (
			isset( $overrides[ $instance_ts ]['status'] )
			&& 'trash' === $overrides[ $instance_ts ]['status']
		) {
			wp_safe_redirect( get_permalink( $post_id ) );
			exit;
		}
	}

	/**
	 * Override the block template dynamically for specific instance.
	 *
	 * @param string $template Original template.
	 *
	 * @return string
	 */
	public static function force_instance_block_template( $template ) {
		if ( ! is_singular( 'eventkoi_event' ) || ! get_the_ID() ) {
			return $template;
		}

		$event                  = new \EventKoi\Core\Event( get_the_ID() );
		$instance_ts            = eventkoi_get_instance_id();
		$overrides              = $event->get_recurrence_overrides();
		$selected_template_slug = self::get_effective_template_slug( $event, $instance_ts, $overrides );

		// A page builder template (Beaver, Elementor, Bricks) renders and exits
		// here; anything else falls through to the block template handling.
		// Elementor's editor preview of the event itself is left alone: it
		// needs the_content for its canvas, which the compat template at the
		// end of template_include provides, not the site's Elementor template.
		if ( ! self::is_elementor_preview_request() ) {
			self::render_builder_template( $selected_template_slug, $event );
		}

		$event_template = self::get_effective_template_slug( $event, $instance_ts, $overrides );
		if ( ! empty( $event_template ) && 'default' !== $event_template ) {
			return $template;
		}
		if ( 'default' === $event_template ) {
			// On block themes, an explicit "Default template" selection should
			// always use EventKoi's block template, not third-party auto-layout rules.
			if ( wp_is_block_theme() ) {
				self::apply_default_block_event_template();
			}

			return $template;
		}

		if ( ! empty( $instance_ts ) ) {
			$override      = $overrides[ $instance_ts ] ?? array();
			$template_slug = $override['template'] ?? '';

			if ( ! empty( $template_slug ) && 'default' !== $template_slug ) {
				$template_post = get_page_by_path( $template_slug, OBJECT, 'wp_template' );

				if ( $template_post && ! empty( $template_post->post_content ) ) {
					$theme_slug = wp_get_theme()->get_stylesheet();
					$block_id   = $theme_slug . '//' . $template_slug;

					global $_wp_current_template_id, $_wp_current_template_content;

					$_wp_current_template_id      = $block_id;
					$_wp_current_template_content = $template_post->post_content;

					return $template;
				}
			}
		}

		if ( ! wp_is_block_theme() ) {
			return $template;
		}

		$settings              = Settings::get();
		$default_template_slug = $settings['default_event_template'] ?? '';

		if ( empty( $default_template_slug ) || 'default' === $default_template_slug ) {
			return $template;
		}

		$template_post = get_page_by_path( $default_template_slug, OBJECT, 'wp_template' );

		if ( ! $template_post || empty( $template_post->post_content ) ) {
			return $template;
		}

		$theme_slug = wp_get_theme()->get_stylesheet();
		$block_id   = $theme_slug . '//' . $default_template_slug;

		global $_wp_current_template_id, $_wp_current_template_content;

		$_wp_current_template_id      = $block_id;
		$_wp_current_template_content = $template_post->post_content;

		return $template;
	}

	/**
	 * Force Event Series template for recurring parent events.
	 *
	 * @param string $template Current resolved template.
	 *
	 * @return string
	 */
	public static function maybe_force_series_template( $template ) {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return $template;
		}

		$instance_ts = eventkoi_get_instance_id();

		// Skip if viewing a specific recurring instance.
		if ( ! empty( $instance_ts ) ) {
			return $template;
		}

		$event_id = get_the_ID();
		if ( ! $event_id ) {
			return $template;
		}

		// Load event data.
		$event = new \EventKoi\Core\Event( $event_id );
		$type  = $event::get_date_type();

		// Only apply if the event is recurring.
		if ( 'recurring' !== $type ) {
			return $template;
		}

		// A theme block template chosen as the series default replaces the
		// built-in series layout. Builder slugs were already handled (they
		// exit on render) and an event-level template keeps precedence.
		if ( empty( $event::get_template() ) || 'default' === $event::get_template() ) {
			$settings    = Settings::get();
			$series_slug = sanitize_key( (string) ( $settings['default_series_template'] ?? '' ) );

			if ( '' !== $series_slug && 'default' !== $series_slug ) {
				$series_post = get_page_by_path( $series_slug, OBJECT, 'wp_template' );

				if ( $series_post && ! empty( $series_post->post_content ) ) {
					global $_wp_current_template_id, $_wp_current_template_content;

					$_wp_current_template_id      = wp_get_theme()->get_stylesheet() . '//' . $series_slug;
					$_wp_current_template_content = $series_post->post_content;

					return $template;
				}
			}
		}

		// Get the registered or saved Event Series block template.
		if ( ! function_exists( 'get_block_template' ) ) {
			return $template; // Fallback for older WordPress.
		}

		$template_obj = get_block_template(
			eventkoi_plugin_name() . '//single-eventkoi_event-series',
			'wp_template'
		);

		// Ensure it actually has content.
		if ( empty( $template_obj ) || empty( $template_obj->content ) ) {
			return $template;
		}

		$theme_slug   = wp_get_theme()->get_stylesheet();
		$template_obj = get_block_template(
			$theme_slug . '//single-eventkoi_event-series',
			'wp_template'
		);

		if ( empty( $template_obj ) || empty( $template_obj->content ) ) {
			return $template;
		}

		global $_wp_current_template_id, $_wp_current_template_content;

		$_wp_current_template_id      = $theme_slug . '//single-eventkoi_event-series';
		$_wp_current_template_content = $template_obj->content;

		return $template;
	}

	/**
	 * Whether the request is Elementor's editor preview of the current page.
	 *
	 * @return bool
	 */
	private static function is_elementor_preview_request() {
		if ( ! isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check; Elementor validates its own preview nonce.
			return false;
		}

		// Only the editor's own preview frame skips the builder template, never a visitor adding the parameter.
		$post_id = absint( wp_unslash( $_GET['elementor-preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same read-only routing check.

		return $post_id > 0 && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Serve a content-area template to Elementor's editor preview of events.
	 *
	 * @param string $template Current template path.
	 *
	 * @return string
	 */
	public static function maybe_force_elementor_preview_template( $template ) {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return $template;
		}

		if ( ! self::is_elementor_preview_request() ) {
			return $template;
		}

		// Elementor's editor canvas arrives through the_content, which the
		// plugin's event block template never prints. Runs after
		// enforce_explicit_default_template so the editor always gets a
		// template with a content area instead of "content area not found".
		$compat_template = EVENTKOI_PLUGIN_DIR . 'includes/core/views/elementor-preview-compat.php';
		if ( file_exists( $compat_template ) ) {
			return $compat_template;
		}

		return $template;
	}

	/**
	 * Force a block-theme-safe template when editing Beaver Themer layouts.
	 *
	 * @param string $template Current template path.
	 *
	 * @return string
	 */
	public static function maybe_force_bb_layout_editor_template( $template ) {
		if ( ! wp_is_block_theme() ) {
			return $template;
		}

		$queried_object_id = get_queried_object_id();
		$post_type         = $queried_object_id ? get_post_type( $queried_object_id ) : '';
		$is_layout_editor  = is_singular( 'fl-theme-layout' ) || 'fl-theme-layout' === $post_type;

		if ( ! $is_layout_editor ) {
			return $template;
		}

		if ( ! isset( $_GET['fl_builder'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return $template;
		}

		$compat_template = EVENTKOI_PLUGIN_DIR . 'includes/core/views/bb-layout-editor-compat.php';
		if ( file_exists( $compat_template ) ) {
			return $compat_template;
		}

		return $template;
	}

	/**
	 * Override Beaver Themer template include for block-theme editor preview.
	 *
	 * @param string $template Beaver Themer template path.
	 * @param int    $layout_id The current Themer layout post ID.
	 *
	 * @return string
	 */
	public static function maybe_override_beaver_themer_template_include( $template, $layout_id ) {
		unset( $layout_id ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		if ( ! self::is_bb_themer_editor_request() ) {
			return $template;
		}

		$compat_template = EVENTKOI_PLUGIN_DIR . 'includes/core/views/bb-layout-editor-compat.php';
		if ( file_exists( $compat_template ) ) {
			return $compat_template;
		}

		return $template;
	}

	/**
	 * Capture initial template path before template engine overrides run.
	 *
	 * @param string $template Current template path.
	 *
	 * @return string
	 */
	public static function capture_initial_template_include( $template ) {
		if ( is_singular( 'eventkoi_event' ) ) {
			self::$initial_template_include = $template;
		}

		return $template;
	}

	/**
	 * Enforce EventKoi default template when event explicitly selects "default".
	 *
	 * This runs very late so third-party template engines (e.g. Beaver Themer)
	 * cannot override explicit EventKoi "Default template" selections on
	 * non-Beaver themes.
	 *
	 * @param string $template Current template path.
	 *
	 * @return string
	 */
	public static function enforce_explicit_default_template( $template ) {
		if ( ! is_singular( 'eventkoi_event' ) || ! get_the_ID() ) {
			return $template;
		}

		$event = new \EventKoi\Core\Event( get_the_ID() );

		if ( 'default' !== $event::get_template() ) {
			return $template;
		}

		$theme_slug = wp_get_theme()->get_stylesheet();
		$is_bb_theme = ( 'bb-theme' === $theme_slug );

		// Allow Beaver Theme to keep its native Themer behavior.
		if ( $is_bb_theme ) {
			return $template;
		}

		$default_file = EVENTKOI_PLUGIN_DIR . 'includes/core/views/single-event-page.php';

		// For block themes, force EventKoi default block template.
		if ( wp_is_block_theme() ) {
			self::apply_default_block_event_template();
			return ! empty( self::$initial_template_include ) ? self::$initial_template_include : $template;
		}

		// For classic themes, force EventKoi single event template file.
		if ( file_exists( $default_file ) ) {
			return $default_file;
		}

		return $template;
	}

	/**
	 * Resolve the effective EventKoi template slug for the current event context.
	 *
	 * This merges event-level template selection, instance overrides, and the
	 * global default template setting so late template guards can make decisions
	 * based on the true effective template, not only explicit post meta.
	 *
	 * @param Event      $event       Event object.
	 * @param int|string $instance_ts Current recurring instance timestamp.
	 * @param array      $overrides   Recurrence override map keyed by instance ts.
	 *
	 * @return string
	 */
	public static function get_effective_template_slug( $event, $instance_ts = null, $overrides = array() ) {
		$selected_template_slug = $event::get_template();

		if ( ! empty( $instance_ts ) ) {
			$override = $overrides[ $instance_ts ] ?? array();
			if ( ! empty( $override['template'] ) ) {
				$selected_template_slug = sanitize_key( $override['template'] );
			}
		}

		if ( empty( $selected_template_slug ) ) {
			$settings = Settings::get();

			// The overview page of a recurring event has its own default. It
			// only takes over when a real template is chosen; "default" and
			// unset keep the event default, as before the setting existed.
			$is_series_parent = empty( $instance_ts ) && 'recurring' === $event::get_date_type();
			if ( $is_series_parent ) {
				$series_template_slug = sanitize_key( (string) ( $settings['default_series_template'] ?? '' ) );
				if ( '' !== $series_template_slug && 'default' !== $series_template_slug ) {
					return $series_template_slug;
				}
			}

			$default_template_slug = $settings['default_event_template'] ?? '';
			if ( ! empty( $default_template_slug ) ) {
				$selected_template_slug = sanitize_key( $default_template_slug );
			}
		}

		return $selected_template_slug;
	}

	/**
	 * Render a page builder template by its picker slug and end the request.
	 *
	 * Slugs are the ones the template pickers offer: bb__ and bbt__ prefixes
	 * for Beaver Builder templates and Themer layouts, otherwise a post_name
	 * looked up in the Elementor and Bricks libraries. Returns false when the
	 * slug names no live builder template, so the caller can carry on with
	 * the block or PHP template.
	 *
	 * @param string     $slug    Template slug.
	 * @param Event|null $event   Event whose tokens Beaver output receives.
	 * @param string     $context event or calendar; picks the surrounding actions.
	 * @return bool False when nothing rendered.
	 */
	public static function render_builder_template( $slug, $event = null, $context = 'event' ) {
		$slug = sanitize_key( (string) $slug );

		if ( '' === $slug || 'default' === $slug ) {
			return false;
		}

		$is_beaver_template = 0 === strpos( $slug, 'bb__' );
		$is_beaver_themer   = 0 === strpos( $slug, 'bbt__' );

		if ( $is_beaver_template || $is_beaver_themer ) {
			$beaver_slug = $is_beaver_themer ? substr( $slug, 5 ) : substr( $slug, 4 );
			$post_type   = $is_beaver_themer ? 'fl-theme-layout' : 'fl-builder-template';

			if ( '' === $beaver_slug || ! shortcode_exists( 'fl_builder_insert_layout' ) ) {
				return false;
			}

			$template_obj = get_page_by_path( $beaver_slug, OBJECT, $post_type );
			if ( ! $template_obj instanceof \WP_Post ) {
				return false;
			}

			if ( $is_beaver_themer && self::themer_loads_layout_styles( $template_obj->ID ) ) {
				// Themer already loads this layout's styles for the page, so
				// only the markup is rendered here. The shortcode would print
				// the styles a second time, and Themer 1.6.1.1 and later then
				// drop that copy, taking Beaver's column grid with it.
				ob_start();
				\FLBuilder::render_content_by_id( absint( $template_obj->ID ) );
				$output = (string) ob_get_clean();
			} else {
				$output = do_shortcode( '[fl_builder_insert_layout id="' . absint( $template_obj->ID ) . '"]' );
			}
			if ( $event ) {
				$output = self::replace_event_tokens_in_builder_content( $output, $event );
			}
			self::render_builder_template_content( $output, $context );
		}

		if ( 0 === strpos( $slug, 'divi__' ) ) {
			$divi_slug = substr( $slug, 6 );

			if ( '' === $divi_slug || ! defined( 'ET_BUILDER_VERSION' ) ) {
				return false;
			}

			$template_obj = get_page_by_path( $divi_slug, OBJECT, 'et_pb_layout' );
			if ( ! $template_obj instanceof \WP_Post || 'publish' !== $template_obj->post_status ) {
				return false;
			}

			// Divi swaps in its Theme Builder header and footer from its own
			// template_include filter, which runs after this one and never
			// gets the chance once the page is printed here. Without it the
			// theme's built-in header shows instead of the site's own.
			if ( function_exists( 'et_theme_builder_frontend_override_template' ) ) {
				et_theme_builder_frontend_override_template( '' );
			}

			self::render_builder_template_content( self::render_divi_layout( $template_obj ), $context );
		}

		if ( class_exists( '\Elementor\Plugin' ) ) {
			$template_obj = get_page_by_path( $slug, OBJECT, 'elementor_library' );

			if ( $template_obj instanceof \WP_Post && 'publish' === $template_obj->post_status ) {
				$output = \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $template_obj->ID );
				self::render_builder_template_content( $output, $context );
			}
		}

		if ( defined( 'BRICKS_VERSION' ) ) {
			$template_obj = get_page_by_path( $slug, OBJECT, 'bricks_template' );

			if ( $template_obj instanceof \WP_Post ) {
				$output = do_shortcode( '[bricks_template id="' . absint( $template_obj->ID ) . '"]' );
				self::render_builder_template_content( $output, $context );
			}
		}

		return false;
	}

	/**
	 * Whether Beaver Themer loads a layout's styles on the page being viewed.
	 *
	 * Themer bundles the styles of every layout its location rules assign to
	 * the page, so a layout picked both there and in EventKoi is covered.
	 *
	 * @param int $layout_id Themer layout post id.
	 * @return bool
	 */
	private static function themer_loads_layout_styles( $layout_id ) {
		if ( ! class_exists( '\FLThemeBuilderLayoutData' )
			|| ! method_exists( '\FLThemeBuilderLayoutData', 'get_current_page_layouts' )
			|| ! class_exists( '\FLBuilder' )
			|| ! method_exists( '\FLBuilder', 'render_content_by_id' ) ) {
			return false;
		}

		foreach ( (array) \FLThemeBuilderLayoutData::get_current_page_layouts() as $group ) {
			foreach ( (array) $group as $layout ) {
				if ( is_array( $layout ) && isset( $layout['id'] ) && (int) $layout['id'] === (int) $layout_id ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Turn off Divi's per-page stylesheet on pages that open on a Divi
	 * Library layout, so the full stylesheet is served there.
	 *
	 * @param bool $use_dynamic Whether Divi builds a per-page stylesheet.
	 * @return bool
	 */
	public static function maybe_load_full_divi_styles( $use_dynamic ) {
		return self::divi_layout_in_use() ? false : $use_dynamic;
	}

	/**
	 * Keep the site's header and footer the same height on pages that load
	 * Divi's full stylesheet as on the rest of the site.
	 *
	 * Divi's per-page stylesheet lets its section padding (4%, 50px on
	 * tablets and phones) win over the Divi 5 flex section padding; the full
	 * stylesheet has the two the other way round. Theme Builder headers and
	 * footers are shared with every other page, so they follow the per-page
	 * order here. Padding set on a section still wins.
	 *
	 * @return void
	 */
	public static function match_divi_header_footer_spacing() {
		if ( ! self::divi_layout_in_use() ) {
			return;
		}

		$css = '@media (min-width:981px){:where(.et-l--header,.et-l--footer) .et_flex_section{padding:4% 0}}'
			. '@media (max-width:980px){:where(.et-l--header,.et-l--footer) .et_flex_section{padding:50px 0}}';

		foreach ( array( 'divi-style', 'divi-style-parent' ) as $handle ) {
			if ( wp_style_is( $handle, 'enqueued' ) ) {
				wp_add_inline_style( $handle, $css );
			}
		}
	}

	/**
	 * Whether the page being viewed opens on a Divi Library layout.
	 *
	 * @return bool
	 */
	private static function divi_layout_in_use() {
		$settings = Settings::get();
		$slugs    = array();

		if ( is_tax( 'event_cal' ) ) {
			$slugs[] = (string) ( $settings['default_calendar_template'] ?? '' );
		} elseif ( is_singular( 'eventkoi_event' ) ) {
			$slugs[] = (string) ( $settings['default_event_template'] ?? '' );
			$slugs[] = (string) ( $settings['default_series_template'] ?? '' );
			$slugs[] = (string) get_post_meta( (int) get_queried_object_id(), 'eventkoi_template', true );

			// The template the page itself renders with, including the older
			// template fields and a date's own override. A layout missed here
			// keeps Divi's per-page stylesheet, which has no grid for it.
			$event_id = (int) get_queried_object_id();
			if ( $event_id ) {
				$event       = new Event( $event_id );
				$instance_ts = function_exists( 'eventkoi_get_instance_id' ) ? eventkoi_get_instance_id() : null;
				$slugs[]     = (string) self::get_effective_template_slug( $event, $instance_ts, $event->get_recurrence_overrides() );
			}
		}

		foreach ( $slugs as $slug ) {
			if ( 0 === strpos( $slug, 'divi__' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Render a Divi Library layout for the page being viewed.
	 *
	 * The layout goes through the content filters Divi itself hooks, so
	 * Divi 4 shortcodes and Divi 5 blocks both render with their styles, and
	 * the event or calendar in view stays the current object throughout.
	 *
	 * @param \WP_Post $layout Library layout.
	 * @return string
	 */
	private static function render_divi_layout( \WP_Post $layout ) {
		$content = (string) $layout->post_content;

		if ( '' === trim( $content ) ) {
			return '';
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook, so the builder renders the layout.
		$output = apply_filters( 'the_content', $content );

		self::print_divi_layout_styles( $layout );

		// Divi scopes its module styles to this wrapper. Its own filter only
		// adds it on singular posts built with Divi, which an event is not.
		if ( false === strpos( $output, 'et-boc' ) && function_exists( 'et_builder_get_builder_content_opening_wrapper' ) ) {
			$output = et_builder_get_builder_content_opening_wrapper()
				. ( function_exists( 'et_builder_get_layout_opening_wrapper' ) ? et_builder_get_layout_opening_wrapper() : '' )
				. $output
				. ( function_exists( 'et_builder_get_layout_closing_wrapper' ) ? et_builder_get_layout_closing_wrapper() : '' )
				. et_builder_get_builder_content_closing_wrapper();
		}

		return $output;
	}

	/**
	 * Print the styles of a rendered Divi 5 layout.
	 *
	 * Divi 5 gathers each module's styles while a layout renders and prints
	 * them for pages built with Divi. An event or calendar page is not one,
	 * so the styles gathered for it are printed here, inline, the way Divi
	 * does for a layout it embeds itself.
	 *
	 * @param \WP_Post $layout Library layout that was just rendered.
	 */
	private static function print_divi_layout_styles( \WP_Post $layout ) {
		$static_css = '\ET\Builder\FrontEnd\Assets\StaticCSS';

		if ( ! class_exists( $static_css )
			|| ! method_exists( $static_css, 'style_output' )
			|| ! function_exists( 'et_core_page_resource_get' ) ) {
			return;
		}

		// Styles are filed under the page being viewed, not under the layout.
		$owner_id = class_exists( '\ET_Post_Stack' ) ? (int) \ET_Post_Stack::get_main_post_id() : 0;
		if ( $owner_id <= 0 ) {
			$owner_id = (int) get_queried_object_id();
		}

		// A stylesheet of its own: Divi's page stylesheet also carries the
		// Theme Builder header and footer styles, which Divi adds later in
		// the page and which would be lost if that one printed early.
		$manager = et_core_page_resource_get( 'builder', 'eventkoi-divi-layout', $owner_id, 40 );

		if ( ! is_object( $manager ) ) {
			return;
		}

		// Printed inline on every load rather than from a cached file.
		$manager->forced_inline = true;

		$page_class = '\ET\Builder\FrontEnd\Page';

		$static_css::style_output(
			array(
				'styles_manager' => $manager,
				'custom'         => ( class_exists( $page_class ) && method_exists( $page_class, 'custom_css' ) ) ? (string) $page_class::custom_css( (int) $layout->ID ) : '',
				// Styles of content rendered outside a Theme Builder layout
				// are filed under no layout at all, which Divi counts as 0.
				'element_id'     => 0,
			)
		);
	}

	/**
	 * Inject a "Back to Event Series" link as the first element inside `.eventkoi-front` for recurring instances.
	 *
	 * @param string $block_content The rendered HTML of the block.
	 * @param array  $block The block data.
	 *
	 * @return string Modified block content.
	 */
	public static function maybe_inject_series_backlink( $block_content, $block ) {
		if ( ! is_singular( 'eventkoi_event' ) ) {
			return $block_content;
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return $block_content;
		}

		$attrs = $block['attrs'] ?? array();
		$class = $attrs['className'] ?? '';

		// Only target the main event container.
		if ( strpos( $class, 'eventkoi-front' ) === false ) {
			return $block_content;
		}

		// The template already places the link through its own bound block
		// (event_series_link), wherever the site owner moved it.
		if ( strpos( $block_content, 'eventkoi-back-to-series' ) !== false ) {
			return $block_content;
		}

		// Visibility, recurrence and the occurrence check all live in the
		// renderer so the block and this fallback can never disagree.
		new \EventKoi\Core\Event( $post_id );
		$link_text = \EventKoi\Core\Event::rendered_series_link();

		if ( '' === $link_text ) {
			return $block_content;
		}

		$back_link = sprintf(
			'<div class="eventkoi-back-to-series">%s</div>',
			$link_text
		);

		// Insert right after the opening tag of `.eventkoi-front`.
		$block_content = preg_replace(
			'/(<div[^>]*class="[^"]*eventkoi-front[^"]*"[^>]*>)/',
			'$1' . $back_link,
			$block_content,
			1
		);

		return $block_content;
	}

	/**
	 * Replace EventKoi token placeholders in builder-rendered HTML.
	 *
	 * Supports plain tokens such as:
	 * - event_title
	 * - event_details
	 * - event_field_{key}
	 * - event_fieldgroup_{key}
	 * - event_custom_fields / event_custom_fields_with_name
	 *
	 * @param string              $content Builder-rendered HTML.
	 * @param \EventKoi\Core\Event $event Event model for current singular event.
	 *
	 * @return string
	 */
	private static function replace_event_tokens_in_builder_content( $content, $event ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		if ( ! ( $event instanceof \EventKoi\Core\Event ) ) {
			return $content;
		}

		$shortcode_placeholders = array();
		$content                = self::protect_eventkoi_shortcodes_for_builder_tokens( $content, $shortcode_placeholders );

		$class_attribute_placeholders = array();
		$content = self::protect_class_attributes_for_builder_tokens( $content, $class_attribute_placeholders );

		// In Beaver editor context, render readable placeholders instead of
		// binding to whichever preview event/layout happens to be active.
		if ( self::is_beaver_builder_editor_request() ) {
			$content = self::replace_builder_tokens_with_labels( $content );
			$content = self::restore_protected_builder_placeholders( $content, $class_attribute_placeholders );

			return self::restore_protected_builder_placeholders( $content, $shortcode_placeholders );
		}

		$kept_names = array();
		$content    = Bindings::protect_names_in_markup( $content, $kept_names );

		// Beaver URL fields may auto-prefix token values as http://event_image_url.
		// Normalize those protocol-prefixed placeholders first to avoid invalid URLs
		// like "http://https://...".
		$content = preg_replace_callback(
			'/https?:\/\/(event_[a-z0-9_-]+(?:_with_name)?)(?:\/)?/i',
			static function ( $matches ) use ( $event ) {
				$replacement = self::resolve_builder_url_token( $matches[1], $event );
				return '' !== $replacement ? esc_url( $replacement ) : $matches[0];
			},
			$content
		);

		$content = preg_replace_callback(
			'/\/\/(event_[a-z0-9_-]+(?:_with_name)?)(?:\/)?/i',
			static function ( $matches ) use ( $event ) {
				$replacement = self::resolve_builder_url_token( $matches[1], $event );
				return '' !== $replacement ? esc_url( $replacement ) : $matches[0];
			},
			$content
		);

		// Replace core event_* tokens.
		$content = preg_replace_callback(
			'/\bevent_[a-z0-9_-]+(?:_with_name)?\b/i',
			static function ( $matches ) use ( $event ) {
				return $event::render_meta( $matches[0] );
			},
			$content
		);

		// Replace custom field tokens.
		$content = preg_replace_callback(
			'/\bevent_field_[a-z0-9_-]+(?:_with_name)?\b/i',
			static function ( $matches ) use ( $event ) {
				return $event::render_meta( $matches[0] );
			},
			$content
		);

		$content = preg_replace_callback(
			'/\bevent_fieldgroup_[a-z0-9_-]+(?:_with_name)?\b/i',
			static function ( $matches ) use ( $event ) {
				return $event::render_meta( $matches[0] );
			},
			$content
		);

		$content = preg_replace_callback(
			'/\bevent_custom_fields(?:_with_name)?\b/i',
			static function ( $matches ) use ( $event ) {
				return $event::render_meta( $matches[0] );
			},
			$content
		);

		$content = strtr( $content, $kept_names );
		$content = self::restore_protected_builder_placeholders( $content, $class_attribute_placeholders );

		return self::restore_protected_builder_placeholders( $content, $shortcode_placeholders );
	}

	/**
	 * Replace EventKoi plain tokens with human-readable labels for editor preview.
	 *
	 * @param string $content Builder-rendered HTML.
	 *
	 * @return string
	 */
	private static function replace_builder_tokens_with_labels( $content ) {
		$shortcode_placeholders = array();
		$content                = self::protect_eventkoi_shortcodes_for_builder_tokens( $content, $shortcode_placeholders );

		$class_attribute_placeholders = array();
		$content = self::protect_class_attributes_for_builder_tokens( $content, $class_attribute_placeholders );

		$pattern = '/\bevent_(?:custom_fields(?:_with_name)?|field_[a-z0-9_-]+(?:_with_name)?|fieldgroup_[a-z0-9_-]+(?:_with_name)?|[a-z0-9_-]+(?:_with_name)?)\b/i';

		$content = preg_replace_callback(
			$pattern,
			function ( $matches ) {
				return esc_html( self::get_builder_token_label( $matches[0] ) );
			},
			$content
		);

		$content = self::restore_protected_builder_placeholders( $content, $class_attribute_placeholders );

		return self::restore_protected_builder_placeholders( $content, $shortcode_placeholders );
	}

	/**
	 * Protect EventKoi shortcodes from plain-token replacement.
	 *
	 * Builder modules can carry `[eventkoi data=event_field_x]` for a later
	 * do_shortcode pass. Rewriting the key inside the unresolved shortcode
	 * would make it resolve a bogus key and output nothing.
	 *
	 * @param string $content HTML content.
	 * @param array  $placeholder_map Placeholder map passed by reference.
	 *
	 * @return string
	 */
	private static function protect_eventkoi_shortcodes_for_builder_tokens( $content, &$placeholder_map ) {
		$placeholder_map = array();

		return preg_replace_callback(
			'/\[\/?eventkoi(?:_[a-z0-9_]+)?\b[^\[\]]*\]/i',
			static function ( $matches ) use ( &$placeholder_map ) {
				$key                     = '__EK_SHORTCODE_PLACEHOLDER_' . count( $placeholder_map ) . '__';
				$placeholder_map[ $key ] = $matches[0];

				return $key;
			},
			$content
		);
	}

	/**
	 * Protect class attribute values from token replacement.
	 *
	 * The opening tag of an EventKoi calendar or list is kept whole too. Its
	 * data attributes hold the embed's settings, where a sort key such as
	 * event_start is never a token.
	 *
	 * @param string $content HTML content.
	 * @param array  $placeholder_map Placeholder map passed by reference.
	 *
	 * @return string
	 */
	private static function protect_class_attributes_for_builder_tokens( $content, &$placeholder_map ) {
		$placeholder_map = array();

		$content = preg_replace_callback(
			'/<div\s+id\s*=\s*(["\'])eventkoi-calendar-[^>]*>/i',
			static function ( $matches ) use ( &$placeholder_map ) {
				$key                     = '__EK_CALENDAR_PLACEHOLDER_' . count( $placeholder_map ) . '__';
				$placeholder_map[ $key ] = $matches[0];

				return $key;
			},
			$content
		);

		return preg_replace_callback(
			'/(\sclass\s*=\s*)(["\'])(.*?)\2/is',
			static function ( $matches ) use ( &$placeholder_map ) {
				$key = '__EK_CLASS_PLACEHOLDER_' . count( $placeholder_map ) . '__';
				$placeholder_map[ $key ] = $matches[3];

				return $matches[1] . $matches[2] . $key . $matches[2];
			},
			$content
		);
	}

	/**
	 * Restore protected placeholders back to class attribute values.
	 *
	 * @param string $content HTML content.
	 * @param array  $placeholder_map Placeholder map.
	 *
	 * @return string
	 */
	private static function restore_protected_builder_placeholders( $content, $placeholder_map ) {
		if ( empty( $placeholder_map ) ) {
			return $content;
		}

		return strtr( $content, $placeholder_map );
	}

	/**
	 * Get label text for a builder token.
	 *
	 * @param string $token Token key.
	 *
	 * @return string
	 */
	private static function get_builder_token_label( $token ) {
		$token = strtolower( (string) $token );
		$token = str_replace( '-', '_', $token );

		$allowed_labels = \EventKoi\Core\Bindings::get_allowed_keys();
		if ( isset( $allowed_labels[ $token ] ) ) {
			return (string) $allowed_labels[ $token ];
		}

		if ( 0 === strpos( $token, 'event_fieldgroup_' ) ) {
			return __( 'Event Field Group', 'eventkoi-lite' );
		}

		if ( 0 === strpos( $token, 'event_field_' ) ) {
			return __( 'Event Field', 'eventkoi-lite' );
		}

		if ( 0 === strpos( $token, 'event_custom_fields' ) ) {
			return __( 'Custom fields', 'eventkoi-lite' );
		}

		$label = str_replace( 'event_', '', $token );
		$label = str_replace( '_', ' ', $label );

		return ucwords( $label );
	}

	/**
	 * Force EventKoi default single-event block template content for current request.
	 *
	 * @return void
	 */
	private static function apply_default_block_event_template() {
		if ( ! function_exists( 'get_block_template' ) ) {
			return;
		}

		$theme_slug   = wp_get_theme()->get_stylesheet();
		$template_obj = get_block_template(
			$theme_slug . '//single-eventkoi_event',
			'wp_template'
		);

		if ( empty( $template_obj ) || empty( $template_obj->content ) ) {
			$template_obj = get_block_template(
				eventkoi_plugin_name() . '//single-eventkoi_event',
				'wp_template'
			);
		}

		if ( empty( $template_obj ) || empty( $template_obj->content ) ) {
			return;
		}

		global $_wp_current_template_id, $_wp_current_template_content;

		$_wp_current_template_id      = $theme_slug . '//single-eventkoi_event';
		$_wp_current_template_content = $template_obj->content;
	}

	/**
	 * Render third-party builder output with theme-compatible wrappers.
	 *
	 * Block themes don't provide header.php/footer.php, so we need to render
	 * template-part based header/footer to avoid deprecated warnings.
	 *
	 * @param string $content Builder HTML content.
	 * @param string $context event or calendar; picks the surrounding actions.
	 *
	 * @return void
	 */
	private static function render_builder_template_content( $content, $context = 'event' ) {
		$context = 'calendar' === $context ? 'calendar' : 'event';

		if ( wp_is_block_theme() ) {
			$header = function_exists( 'eventkoi_get_header' ) ? eventkoi_get_header() : '';
			$footer = function_exists( 'eventkoi_get_footer' ) ? eventkoi_get_footer() : '';
			?>
			<!doctype html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>">
				<?php wp_head(); ?>
			</head>
			<body <?php body_class(); ?>>
				<?php wp_body_open(); ?>
				<div class="wp-site-blocks">
					<?php echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php do_action( "eventkoi_before_{$context}_content" ); ?>
					<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php do_action( "eventkoi_after_{$context}_content" ); ?>
					<?php echo $footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<?php wp_footer(); ?>
			</body>
			</html>
			<?php
			exit;
		}

		get_header();
		// The theme's header leaves its content wrapper open, and some themes
		// (Astra) make it a flex row. A bare layout in there shrinks to its
		// narrowest word, so it gets a full-width box of its own.
		echo '<div class="eventkoi-builder-page" style="width:100%;min-width:0">';
		do_action( "eventkoi_before_{$context}_content" );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		do_action( "eventkoi_after_{$context}_content" );
		echo '</div>';
		get_footer();
		exit;
	}

	/**
	 * Resolve a builder token intended for URL context.
	 *
	 * @param string               $token Token key (e.g. event_image_url).
	 * @param \EventKoi\Core\Event $event Event model.
	 *
	 * @return string
	 */
	private static function resolve_builder_url_token( $token, $event ) {
		$token = sanitize_key( $token );

		// If users put "event_image" in a URL field, treat it as image URL.
		if ( 'event_image' === $token ) {
			return (string) $event::rendered_image_url();
		}

		$value = $event::render_meta( $token );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Replace EventKoi plain tokens in Beaver module output for singular events.
	 *
	 * This ensures tokens are resolved when Beaver Themer renders via native
	 * template flow (e.g. BB theme + EventKoi "Default template").
	 *
	 * @param string $content Beaver module HTML.
	 * @param object $module Beaver module instance.
	 *
	 * @return string
	 */
	public static function maybe_replace_tokens_in_beaver_module_output( $content, $module ) {
		unset( $module ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		// In Beaver editor canvas, always show readable token labels.
		if ( self::is_beaver_builder_editor_request() ) {
			return self::replace_builder_tokens_with_labels( $content );
		}

		if ( ! is_singular( 'eventkoi_event' ) ) {
			return $content;
		}

		$event_id = absint( get_the_ID() );
		if ( $event_id && 'eventkoi_event' !== get_post_type( $event_id ) ) {
			$event_id = 0;
		}

		if ( 0 === $event_id ) {
			$queried_id = absint( get_queried_object_id() );
			if ( $queried_id && 'eventkoi_event' === get_post_type( $queried_id ) ) {
				$event_id = $queried_id;
			}
		}

		if ( 0 === $event_id ) {
			global $post;
			if ( isset( $post->ID ) && 'eventkoi_event' === get_post_type( $post->ID ) ) {
				$event_id = (int) $post->ID;
			}
		}

		if ( 0 === $event_id ) {
			$active_event_id = absint( \EventKoi\Core\Event::get_id() );
			if ( $active_event_id && 'eventkoi_event' === get_post_type( $active_event_id ) ) {
				$event_id = $active_event_id;
			}
		}

		if ( 0 === $event_id ) {
			return $content;
		}

		$event = new \EventKoi\Core\Event( $event_id );

		return self::replace_event_tokens_in_builder_content( $content, $event );
	}

	/**
	 * Disable deprecated-file notices for Beaver Themer editor on block themes.
	 *
	 * Beaver editor routes can trigger core checks for header.php/footer.php, which
	 * are not required on block themes. We suppress only this editor request.
	 *
	 * @param bool $trigger Whether to trigger deprecated-file warning.
	 *
	 * @return bool
	 */
	public static function maybe_disable_deprecated_file_warnings_for_bb_editor( $trigger ) {
		if ( self::is_bb_themer_editor_request() ) {
			return false;
		}

		return $trigger;
	}

	/**
	 * Detect Beaver Themer editor request context.
	 *
	 * @return bool
	 */
	private static function is_bb_themer_editor_request() {
		if ( ! wp_is_block_theme() ) {
			return false;
		}

		if ( ! isset( $_GET['fl_builder'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( false !== strpos( $request_uri, '/fl-theme-layout/' ) ) {
			return true;
		}

		$queried_object_id = get_queried_object_id();
		$post_type         = $queried_object_id ? get_post_type( $queried_object_id ) : '';

		return is_singular( 'fl-theme-layout' ) || 'fl-theme-layout' === $post_type;
	}

	/**
	 * Detect Beaver Builder editor request context.
	 *
	 * @return bool
	 */
	private static function is_beaver_builder_editor_request() {
		if ( isset( $_REQUEST['fl_builder'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}

		if ( class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'is_builder_active' ) ) {
			return (bool) \FLBuilderModel::is_builder_active();
		}

		if ( isset( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$action = sanitize_key( wp_unslash( $_REQUEST['action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 0 === strpos( $action, 'fl_builder' ) ) {
				return true;
			}
		}

		return false;
	}
}
