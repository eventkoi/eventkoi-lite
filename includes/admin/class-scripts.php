<?php
/**
 * Admin scripts.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Admin
 */

namespace EventKoi\Admin;

use EventKoi\Core\Event;
use EventKoi\Core\Events;
use EventKoi\Core\Calendars;
use EventKoi\Core\Calendar;
use EventKoi\Core\Settings;
use EventKoi\API\REST;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scripts.
 */
class Scripts {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ), 999 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_block_assets' ) );

		// Invalidate cached template list when relevant templates change.
		foreach ( array( 'elementor_library', 'bricks_template', 'fl-builder-template', 'fl-theme-layout', 'et_pb_layout' ) as $pt ) {
			add_action( "save_post_{$pt}", array( self::class, 'flush_template_cache' ) );
		}
		add_action( 'delete_post', array( self::class, 'flush_template_cache' ) );
		add_action( 'switch_theme', array( self::class, 'flush_template_cache' ) );
	}

	/**
	 * Enqueue block styles into the editor canvas (and front).
	 *
	 * `enqueue_block_editor_assets` styles only load in the editor chrome, not
	 * inside WP's iframed canvas, so the calendar block preview renders unstyled.
	 * `enqueue_block_assets` loads them into the iframe so the preview matches
	 * the frontend.
	 */
	public function enqueue_block_assets() {
		if ( ! is_admin() ) {
			return;
		}

		$screen          = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_block_editor = $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();

		if ( ! $is_block_editor ) {
			return;
		}

		$asset_file = include EVENTKOI_PLUGIN_DIR . 'scripts/backend/build/index.asset.php';
		$build_url  = EVENTKOI_PLUGIN_URL . 'scripts/backend/build/';

		wp_register_style(
			'eventkoi-editor-tw',
			$build_url . 'tailwind.css',
			array(),
			EVENTKOI_VERSION . '-' . $asset_file['version']
		);

		wp_register_style(
			'eventkoi-blocks',
			$build_url . 'index.css',
			array(),
			$asset_file['version']
		);

		wp_enqueue_style( 'eventkoi-editor-tw' );
		wp_enqueue_style( 'eventkoi-blocks' );
	}

	/**
	 * Flush the custom-templates transient.
	 */
	public static function flush_template_cache() {
		delete_transient( 'eventkoi_custom_templates' );
	}

	/**
	 * Build a flat color palette for the admin color picker, combining the
	 * active theme palette with the WP defaults so EventKoi pickers match
	 * the Gutenberg experience.
	 *
	 * @return array<int, array{name:string, slug:string, color:string}>
	 */
	private static function get_theme_color_palette() {
		$palette = array();

		if ( function_exists( 'wp_get_global_settings' ) ) {
			$settings = wp_get_global_settings( array( 'color', 'palette' ) );
			$buckets  = array();
			foreach ( array( 'theme', 'default', 'custom' ) as $origin ) {
				if ( isset( $settings[ $origin ] ) && is_array( $settings[ $origin ] ) ) {
					$buckets[] = $settings[ $origin ];
				}
			}
			$seen = array();
			foreach ( $buckets as $bucket ) {
				foreach ( $bucket as $entry ) {
					if ( empty( $entry['color'] ) ) {
						continue;
					}
					$color = (string) $entry['color'];
					if ( isset( $seen[ $color ] ) ) {
						continue;
					}
					$seen[ $color ] = true;
					$palette[]      = array(
						'name'  => isset( $entry['name'] ) ? (string) $entry['name'] : $color,
						'slug'  => isset( $entry['slug'] ) ? (string) $entry['slug'] : sanitize_title( $color ),
						'color' => $color,
					);
				}
			}
		}

		return $palette;
	}

	/**
	 * Where each page builder's ready-made templates stand, for the builders
	 * active on this site, in the order they are offered.
	 *
	 * @return array<int, array>
	 */
	public static function get_builder_template_statuses() {
		$statuses = array();

		if ( \EventKoi\Core\Elementor_Templates::is_available() ) {
			$statuses[] = array_merge(
				array(
					'builder' => 'elementor',
					'label'   => __( 'Elementor', 'eventkoi-lite' ),
				),
				\EventKoi\Core\Elementor_Templates::status()
			);
		}

		foreach ( array( \EventKoi\Core\Beaver_Templates::class, \EventKoi\Core\Divi_Templates::class ) as $builder_templates ) {
			if ( $builder_templates::is_available() ) {
				$statuses[] = $builder_templates::status();
			}
		}

		// The builders ship their own logos; the settings notice shows them.
		$logos = array();

		if ( defined( 'FL_BUILDER_DIR' ) && defined( 'FL_BUILDER_URL' ) && file_exists( FL_BUILDER_DIR . 'img/beaver-128.png' ) ) {
			$logos['beaver'] = FL_BUILDER_URL . 'img/beaver-128.png';
		}

		if ( 'Divi' === get_template() && file_exists( get_template_directory() . '/images/logo.png' ) ) {
			$logos['divi'] = get_template_directory_uri() . '/images/logo.png';
		}

		foreach ( $statuses as $index => $status ) {
			$builder = $status['builder'] ?? '';

			if ( isset( $logos[ $builder ] ) ) {
				$statuses[ $index ]['logo'] = esc_url_raw( $logos[ $builder ] );
			}
		}

		return $statuses;
	}

	/**
	 * Get custom templates with transient caching.
	 *
	 * @return array
	 */
	public static function get_custom_templates() {
		// The ready-made Elementor templates belong in the picker as soon as
		// Elementor is active, so they are imported into the library here when
		// missing. Nothing is applied until an owner picks one.
		if (
			class_exists( \EventKoi\Core\Elementor_Templates::class )
			&& \EventKoi\Core\Elementor_Templates::is_available()
			&& current_user_can( 'manage_options' )
		) {
			$status = \EventKoi\Core\Elementor_Templates::status();
			if ( empty( $status['imported'] ) ) {
				\EventKoi\Core\Elementor_Templates::import();
			}
		}

		// The same goes for the Beaver Builder and Divi templates.
		if ( current_user_can( 'manage_options' ) ) {
			foreach ( array( \EventKoi\Core\Beaver_Templates::class, \EventKoi\Core\Divi_Templates::class ) as $builder_templates ) {
				if ( ! class_exists( $builder_templates ) || ! $builder_templates::is_available() ) {
					continue;
				}

				$status = $builder_templates::status();
				if ( empty( $status['imported'] ) ) {
					$builder_templates::import();
				}
			}
		}

		$cached = get_transient( 'eventkoi_custom_templates' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$theme           = wp_get_theme()->get_stylesheet();
		$templates       = get_block_templates( array( 'post_type' => 'wp_template' ), 'wp_template' );
		$block_templates = array();

		foreach ( $templates as $template ) {
			if ( $template->theme === $theme ) {
				$block_templates[] = array(
					'slug'  => $template->slug,
					'title' => $template->title->rendered ?? $template->title ?? $template->slug,
				);
			}
		}

		$custom_templates = array(
			array(
				'type'      => 'block',
				'label'     => __( 'Block', 'eventkoi-lite' ),
				'templates' => $block_templates,
			),
		);

		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$elementor_templates = array();
			$all_elementor_posts = get_posts(
				array(
					'post_type'      => 'elementor_library',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			);

			// Any library template can render as an event layout, so the picker
			// is no longer limited to templates whose display conditions name
			// the event post type. Only library types that make no sense as a
			// page body stay out.
			$excluded_elementor_types = array( 'kit', 'popup', 'header', 'footer', 'loop-item', 'archive', 'search-results', 'error-404' );

			foreach ( $all_elementor_posts as $tpl_post ) {
				if ( empty( $tpl_post->post_name ) ) {
					continue;
				}

				$tpl_type = (string) get_post_meta( $tpl_post->ID, '_elementor_template_type', true );
				if ( in_array( $tpl_type, $excluded_elementor_types, true ) ) {
					continue;
				}

				$elementor_templates[] = array(
					'slug'     => $tpl_post->post_name,
					'title'    => $tpl_post->post_title,
					'edit_url' => add_query_arg(
						array(
							'post'   => $tpl_post->ID,
							'action' => 'elementor',
						),
						admin_url( 'post.php' )
					),
				);
			}

			if ( ! empty( $elementor_templates ) ) {
				$custom_templates[] = array(
					'type'      => 'elementor',
					'label'     => __( 'Elementor', 'eventkoi-lite' ),
					'templates' => $elementor_templates,
				);
			}
		}

		if ( defined( 'BRICKS_VERSION' ) ) {
			$bricks_templates = array();
			$all_templates    = get_posts(
				array(
					'post_type'      => 'bricks_template',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
				)
			);

			foreach ( $all_templates as $template_post ) {
				$bricks_templates[] = array(
					'slug'  => $template_post->post_name,
					'title' => $template_post->post_title,
				);
			}

			if ( ! empty( $bricks_templates ) ) {
				$custom_templates[] = array(
					'type'      => 'bricks',
					'label'     => __( 'Bricks', 'eventkoi-lite' ),
					'templates' => $bricks_templates,
				);
			}
		}

		if ( \EventKoi\Core\Divi_Templates::is_available() ) {
			$divi_templates = array();

			// Lets the Theme Builder template Divi assigns to a page render it.
			if ( \EventKoi\Core\Divi_Templates::theme_builder_available() ) {
				$divi_templates[] = array(
					'slug'     => \EventKoi\Core\Divi_Templates::THEME_BUILDER_SLUG,
					'title'    => __( 'Theme Builder', 'eventkoi-lite' ),
					'edit_url' => admin_url( 'admin.php?page=et_theme_builder' ),
				);
			}

			$divi_layouts = get_posts(
				array(
					'post_type'      => 'et_pb_layout',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			);

			foreach ( $divi_layouts as $template_post ) {
				if ( ! ( $template_post instanceof \WP_Post ) || '' === $template_post->post_name ) {
					continue;
				}

				// Only whole layouts make sense as a page body; saved rows,
				// sections and modules stay out.
				if ( taxonomy_exists( 'layout_type' ) ) {
					$layout_types = wp_get_object_terms( $template_post->ID, 'layout_type', array( 'fields' => 'slugs' ) );
					if ( is_array( $layout_types ) && ! empty( $layout_types ) && ! in_array( 'layout', $layout_types, true ) ) {
						continue;
					}
				}

				$permalink = (string) get_permalink( $template_post->ID );

				$divi_templates[] = array(
					'slug'     => 'divi__' . $template_post->post_name,
					'title'    => $template_post->post_title,
					'edit_url' => ( function_exists( 'et_fb_get_vb_url' ) && '' !== $permalink )
						? (string) et_fb_get_vb_url( $permalink )
						: admin_url( 'post.php?post=' . absint( $template_post->ID ) . '&action=edit' ),
				);
			}

			if ( ! empty( $divi_templates ) ) {
				$custom_templates[] = array(
					'type'      => 'divi',
					'label'     => __( 'Divi', 'eventkoi-lite' ),
					'templates' => $divi_templates,
				);
			}
		}

		if ( post_type_exists( 'fl-builder-template' ) ) {
			$beaver_templates = array();
			$all_templates    = get_posts(
				array(
					'post_type'      => 'fl-builder-template',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
				)
			);

			foreach ( $all_templates as $template_post ) {
				if ( ! ( $template_post instanceof \WP_Post ) ) {
					continue;
				}

				$beaver_templates[] = array(
					'slug'     => 'bb__' . $template_post->post_name,
					'title'    => $template_post->post_title,
					'edit_url' => admin_url( 'post.php?post=' . absint( $template_post->ID ) . '&action=edit' ),
				);
			}

			if ( post_type_exists( 'fl-theme-layout' ) ) {
				$themer_layouts = get_posts(
					array(
						'post_type'      => 'fl-theme-layout',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
					)
				);

				foreach ( $themer_layouts as $template_post ) {
					if ( ! ( $template_post instanceof \WP_Post ) ) {
						continue;
					}

					$beaver_templates[] = array(
						'slug'     => 'bbt__' . $template_post->post_name,
						'title'    => $template_post->post_title,
						'edit_url' => admin_url( 'post.php?post=' . absint( $template_post->ID ) . '&action=edit' ),
					);
				}
			}

			if ( ! empty( $beaver_templates ) ) {
				$custom_templates[] = array(
					'type'      => 'beaver',
					'label'     => __( 'Beaver Builder', 'eventkoi-lite' ),
					'templates' => $beaver_templates,
				);
			}
		}

		set_transient( 'eventkoi_custom_templates', $custom_templates, 30 * MINUTE_IN_SECONDS );

		return $custom_templates;
	}

	/**
	 * Enqueue admin scripts and styles.
	 */
	public function enqueue_admin_scripts() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( empty( $screen ) ) {
			return;
		}

		$build_dir  = EVENTKOI_PLUGIN_DIR . 'scripts/backend/build/';
		$asset_file = include $build_dir . 'index.asset.php';
		$build_url  = EVENTKOI_PLUGIN_URL . 'scripts/backend/build/';
		$hot_file   = $build_dir . '.vite-hot';
		$is_dev     = file_exists( $hot_file );

			$default_cal_id = eventkoi_resolve_calendar_id( (int) get_option( 'eventkoi_default_event_cal', 0 ) );
			$default_cal    = $default_cal_id ? get_term_by( 'id', $default_cal_id, 'event_cal' ) : false;
			$cal_url        = $default_cal ? get_term_link( $default_cal, 'event_cal' ) : '';
			$cal_url        = ( $default_cal && ! is_wp_error( $cal_url ) ) ? str_replace( $default_cal->slug, '', $cal_url ) : '';

		$settings      = Settings::get();
		$safe_settings = self::get_client_safe_settings( $settings );
		$current_user  = wp_get_current_user();

		// Prepare parameters for JS.
		$eventkoi_params = array(
			'version'             => EVENTKOI_VERSION,
			'api'                 => EVENTKOI_API,
			'rest_url'            => esc_url_raw( rest_url( EVENTKOI_API ) ),
			'plugin_url'          => trailingslashit( EVENTKOI_PLUGIN_URL ),
			'list_bar_enabled'    => \EventKoi\Core\List_Bar::is_enabled(),
			'settings'            => $safe_settings,
			'general_options_url' => admin_url( 'options-general.php' ),
			'site_url'            => get_bloginfo( 'url' ),
			'theme'               => get_stylesheet(),
			'block_theme'         => (bool) eventkoi_current_theme_support(),
			'admin_email'         => get_bloginfo( 'admin_email' ),
			'instance_id'         => get_option( 'eventkoi_site_instance_id' ),
			'ajax_url'            => admin_url( 'admin-ajax.php' ),
			'wc_settings_url'     => admin_url( 'admin.php?page=wc-settings' ),
			'admin_post_url'      => admin_url( 'post.php' ),
			'elementor_active'    => defined( 'ELEMENTOR_VERSION' ),
			'elementor_templates' => 'toplevel_page_eventkoi' === $screen->base ? \EventKoi\Core\Elementor_Templates::status() : null,
			'page_builder_active' => defined( 'ELEMENTOR_VERSION' ) || \EventKoi\Core\Beaver_Templates::is_available() || \EventKoi\Core\Divi_Templates::is_available(),
			'builder_templates'   => 'toplevel_page_eventkoi' === $screen->base ? self::get_builder_template_statuses() : array(),
			'api_key'             => REST::get_api_key(),
			'has_seo_plugin'      => self::has_seo_plugin(),
			'is_admin'            => current_user_can( 'manage_options' ),
			'date_now'            => wp_date( 'j M Y' ),
			'date_24h'            => wp_date( 'j M Y', strtotime( '+1 day' ) ),
			'time_now'            => wp_date( 'g:i A', strtotime( '+1 hour' ) ),
			'new_event'           => Event::get_meta(),
			'new_calendar'        => Calendar::get_meta(),
			'default_cal'         => $default_cal_id,
			'default_cal_url'     => trailingslashit( $cal_url ),
			'default_calendar'    => eventkoi_get_default_calendar_url(),
			'default_color'       => eventkoi_default_calendar_color(),
			'theme_colors'        => self::get_theme_color_palette(),
			'calendars'           => Calendars::get_calendars(),
			'timezone_string'     => wp_timezone_string(),
			'timezone'            => wp_timezone_string(),
			'timezone_offset'     => ( get_option( 'gmt_offset' ) ?? 0 ) * 3600,
			'time_format'         => $settings['time_format'] ?? '12',
			'day_start_time'      => $settings['day_start_time'] ?? '07:00',
			'locale'              => determine_locale(),
			'date_format'         => \eventkoi_resolved_date_format(),
			'time_format_string'  => \eventkoi_resolved_time_format(),
			'demo_event_id'       => (int) get_option( 'eventkoi_demo_event_id', 0 ),
			'demo_event_image'    => trailingslashit( EVENTKOI_PLUGIN_URL ) . 'templates/assets/demo-event.png',
			'current_user'        => array(
				'first_name'   => $current_user->first_name,
				'display_name' => $current_user->display_name,
			),
			'caps'                => \EventKoi\Core\Permissions::user_caps(),
			'caps_catalog'        => \EventKoi\Core\Permissions::all_caps(),
			'roles_catalog'       => \EventKoi\Core\Permissions::roles_catalog(),
			// Retired "Price from" attendance option, hidden by default. A site can
			// re-enable it (e.g. via the EventKoi Price From add-on) by returning true.
			'price_from_enabled'  => (bool) apply_filters( 'eventkoi_enable_price_from', false ),
		);

		$eventkoi_params['custom_templates'] = self::get_custom_templates();

		if (
			! empty( $eventkoi_params['new_event'] ) &&
			! empty( $settings['default_event_template'] ) &&
			'default' !== $settings['default_event_template']
		) {
			$eventkoi_params['new_event']['template'] = sanitize_key( $settings['default_event_template'] );
		}

		if ( $is_dev ) {
			$vite_url = trim( file_get_contents( $hot_file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			wp_register_script(
				'eventkoi-admin',
				$vite_url . '/src/index.js',
				$asset_file['dependencies'],
				null,
				true
			);
			add_filter(
				'script_loader_tag',
				function ( $tag, $handle ) use ( $vite_url ) {
					if ( 'eventkoi-admin' !== $handle ) {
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
				'eventkoi-admin',
				$build_url . 'index.js',
				$asset_file['dependencies'],
				$asset_file['version'],
				true
			);
		}

		wp_enqueue_script( 'eventkoi-admin' );

		wp_set_script_translations(
			'eventkoi-admin',
			'eventkoi-lite',
			WP_LANG_DIR . '/plugins'
		);

		wp_localize_script(
			'eventkoi-admin',
			'eventkoi_params',
			apply_filters( 'eventkoi_admin_params', $eventkoi_params )
		);

		wp_localize_script(
			'eventkoi-admin',
			'eventkoiTour',
			array_merge(
				\EventKoi\API\Onboarding::get_admin_context(),
				array( 'screen' => $screen->base ?? '' )
			)
		);

		if ( 'plugins' === $screen->base ) {
			wp_localize_script(
				'eventkoi-admin',
				'eventkoiAutoUpdate',
				array(
					'restUrl' => esc_url_raw( rest_url( EVENTKOI_API . '/auto-updates' ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'enabled' => rest_sanitize_boolean( \EventKoi\Core\Settings::get()['auto_updates_enabled'] ?? false ),
				)
			);
		}

		wp_enqueue_editor();
		wp_enqueue_media();

		if ( ! $is_dev ) {
			wp_register_style(
				'eventkoi-admin',
				$build_url . 'index.css',
				array( 'wp-components' ),
				$asset_file['version']
			);

			// Don't enqueue the admin app stylesheet on the block editor: WP copies
			// it into the iframed canvas (an "added to the iframe incorrectly"
			// warning) and the block already gets index.css via enqueue_block_assets.
			$is_block_editor = method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
			if ( ! $is_block_editor ) {
				wp_enqueue_style( 'eventkoi-admin' );
			}
		}

		// Load Tailwind CSS only on EventKoi's own pages. Its utility names are
		// generic, so on other edit screens they override the markup of other
		// plugins (WooCommerce product fields use the class "hidden"). The block
		// editor gets its own copy from enqueue_block_editor_assets().
		if ( 'toplevel_page_eventkoi' === $screen->base ) {
			wp_register_style(
				'eventkoi-admin-tw',
				$build_url . 'tailwind.css',
				null,
				EVENTKOI_VERSION . '-' . $asset_file['version']
			);

			wp_enqueue_style( 'eventkoi-admin-tw' );
		}
	}

	/**
	 * Strip secrets before sending settings to the client.
	 *
	 * @param array $settings Full settings array.
	 * @return array Filtered settings safe for the browser.
	 */
	private static function get_client_safe_settings( array $settings ) {
		if ( isset( $settings['stripe'] ) && is_array( $settings['stripe'] ) ) {
			unset(
				$settings['stripe']['secret_key'],
				$settings['stripe']['test_secret_key'],
				$settings['stripe']['live_secret_key']
			);
		}

		if ( isset( $settings['stripe_webhook'] ) ) {
			unset( $settings['stripe_webhook'] );
		}

		// When WooCommerce checkout is active, override currency with WC's currency.
		if ( class_exists( '\EventKoi\Core\WooCommerce_Checkout' )
			&& \EventKoi\Core\WooCommerce_Checkout::is_active()
			&& function_exists( 'get_woocommerce_currency' )
		) {
			$settings['currency'] = strtoupper( get_woocommerce_currency() );
		}

		return $settings;
	}

	/**
	 * Enqueue Tailwind for block editor iframe.
	 */
	public function enqueue_block_editor_assets() {
		$asset_file = include EVENTKOI_PLUGIN_DIR . 'scripts/backend/build/index.asset.php';
		$build_url  = EVENTKOI_PLUGIN_URL . 'scripts/backend/build/';

		wp_register_style(
			'eventkoi-editor-tw',
			$build_url . 'tailwind.css',
			array(),
			EVENTKOI_VERSION . '-' . $asset_file['version']
		);

		wp_enqueue_style( 'eventkoi-editor-tw' );
	}

	/**
	 * Whether a known SEO plugin is active.
	 *
	 * Used to decide whether to surface the "Open WordPress SEO editor" link
	 * in the event/calendar editor. Without an SEO plugin that link goes to a
	 * native editor with no SEO panels, so it just confuses people.
	 *
	 * @return bool
	 */
	public static function has_seo_plugin() {
		$active = defined( 'WPSEO_VERSION' )            // Yoast SEO.
			|| class_exists( 'RankMath' )               // Rank Math.
			|| defined( 'AIOSEO_VERSION' )              // All in One SEO.
			|| defined( 'SEOPRESS_VERSION' )            // SEOPress.
			|| function_exists( 'the_seo_framework' )   // The SEO Framework.
			|| defined( 'SLIM_SEO_VER' );               // Slim SEO.

		return (bool) apply_filters( 'eventkoi_has_seo_plugin', $active );
	}
}
