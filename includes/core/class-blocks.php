<?php
/**
 * Blocks.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core
 */

namespace EventKoi\Core;

use EventKoi\Core\Event;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * EventKoi Blocks handler.
 */
class Blocks {
	/**
	 * Stores Query Loop IDs that are namespaced for EventKoi.
	 *
	 * @var array
	 */
	private static $event_query_loop_ids = array();

	/**
	 * Cached attributes for EventKoi Query Loop instances keyed by queryId.
	 *
	 * @var array
	 */
	private static $event_query_loop_attrs = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register_event_data_block_type' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_shortcode_image_preview_script' ) );
		add_filter( 'render_block_eventkoi/event-data', array( __CLASS__, 'render_event_data_block' ), 10, 2 );
		add_filter( 'pre_render_block', array( __CLASS__, 'mark_eventkoi_query_loop' ), 5, 2 );
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'filter_event_query_loop' ), 10, 2 );
		add_filter( 'register_block_type_args', array( __CLASS__, 'register_core_query_attributes' ), 10, 2 );
		add_filter( 'render_block', array( __CLASS__, 'hide_calendar_backlink' ), 1, 2 );
		add_filter( 'render_block', array( __CLASS__, 'seed_visibility_wrapper' ), 7, 2 );
		add_filter( 'render_block', array( __CLASS__, 'render_eventkoi_image' ), 9, 2 );
		add_filter( 'render_block', array( __CLASS__, 'render_shortcodes_in_image_src' ), 8, 2 );
		add_filter( 'render_block', array( __CLASS__, 'fill_bound_event_image_alt' ), 9, 2 );
		add_filter( 'render_block', array( __CLASS__, 'render_eventkoi_query_loop' ), 10, 2 );

		add_filter( 'block_categories_all', array( __CLASS__, 'register_block_category' ), 99, 2 );
		add_filter( 'wp_kses_allowed_html', array( __CLASS__, 'allow_svg_in_content' ), 10, 2 );
		add_filter( 'render_block_eventkoi/calendar', array( __CLASS__, 'render_calendar_block' ), 88, 2 );
		add_filter( 'render_block_eventkoi/list', array( __CLASS__, 'render_list_block' ), 89, 2 );
		add_filter( 'render_block', array( __CLASS__, 'render_event_block' ), 99, 2 );
	}

	/**
	 * Remove the template's whole "See all events in" line when the setting is off,
	 * so its text is not left behind without the link.
	 *
	 * @param string $block_content Block content.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public static function hide_calendar_backlink( $block_content, $block ) {
		if ( 'core/paragraph' !== ( $block['blockName'] ?? '' ) || false === strpos( (string) $block_content, 'event_calendar_link' ) ) {
			return $block_content;
		}

		if ( Event::is_calendar_backlink_enabled() ) {
			return $block_content;
		}

		// The line is the link and a few words, in any language. Longer text keeps
		// its words and only loses the link.
		$words = preg_split( '/\s+/u', trim( wp_strip_all_tags( (string) $block_content ) ) );

		return count( (array) $words ) <= 12 ? '' : $block_content;
	}

	/**
	 * Render standalone Event Data blocks (e.g., inside Query Loop).
	 *
	 * @param string $block_content Default block content.
	 * @param array  $block         Parsed block data.
	 * @return string
	 */
	public static function render_event_data_block( $block_content, $block ) {
		$attributes   = $block['attrs'] ?? array();
		$field        = isset( $attributes['field'] ) ? sanitize_key( $attributes['field'] ) : 'title';
		$event_id     = isset( $attributes['eventId'] ) ? absint( $attributes['eventId'] ) : 0;
		$seed_content = '';

		if ( is_string( $block_content ) && false !== strpos( $block_content, 'eventkoi-visibility-seed' ) ) {
			$seed_content  = $block_content;
			$block_content = '';
		}

		// Respect upstream filters (e.g. Block Visibility) that fully hid the block.
		if ( ! empty( $attributes['blockVisibility'] ) && '' === $seed_content && '' === trim( (string) $block_content ) ) {
			return '';
		}

		// Prefer event from context (injected by EventKoi Query Loop).
		$context_event = $block['context']['eventkoi_event'] ?? null;

		if ( ! $event_id ) {
			$post = get_post();
			if ( $post instanceof \WP_Post && 'eventkoi_event' === $post->post_type ) {
				$event_id = $post->ID;
			}
		}

		if ( empty( $context_event ) && ! $event_id ) {
			return '';
		}

		$event = $context_event ? $context_event : eventkoi_get_event( $event_id );

		if ( empty( $event ) || is_wp_error( $event ) ) {
			return '';
		}

		$text_event_id = is_array( $event ) ? absint( $event['id'] ?? 0 ) : $event_id;

		$value = self::get_event_field_value(
			$field,
			$event,
			array(
				'dateFormat'     => $attributes['dateFormat'] ?? '',
				'timeFormat'     => $attributes['timeFormat'] ?? '',
				'excerptLength'  => $attributes['excerptLength'] ?? 0,
				'showAllDates'   => $attributes['showAllDates'] ?? false,
				'showDailyTimes' => $attributes['showDailyTimes'] ?? false,
			),
			! empty( $context_event )
		);

		if ( '' === trim( (string) $value ) ) {
			return '';
		}

		$field_key = sanitize_html_class( $field );
		$classes   = array(
			'ek-event-' . $field_key,
		);

		if ( ! empty( $attributes['className'] ) ) {
			$extra_classes = preg_split( '/\s+/', (string) $attributes['className'] );
			if ( is_array( $extra_classes ) ) {
				foreach ( $extra_classes as $extra_class ) {
					$classes[] = sanitize_html_class( $extra_class );
				}
			}
		}

		// Prefer saved markup so block supports classes/styles carry over.
		if ( ! empty( $block_content ) ) {
			// Replace the first inner HTML segment with the dynamic value.
			$rendered = preg_replace_callback(
				'#>(.*?)</#s',
				static function () use ( $value ) {
					return '>' . wp_kses_post( $value ) . '</';
				},
				$block_content,
				1
			);

			// Also handle inline style attributes containing preset shorthands.
			$rendered = preg_replace_callback(
				'/(style=["\'])([^"\']*)(["\'])/i',
				static function ( $m ) {
					return $m[1] . self::normalize_preset_styles( $m[2] ) . $m[3];
				},
				$rendered
			);

			return self::run_shortcodes_in_event_text( self::apply_upstream_wrapper_classes( self::normalize_preset_styles( $rendered ), $seed_content ), $text_event_id );
		}

		$normalized_classes = array_unique(
			array_filter(
				array_map(
					static function ( $class ) {
						return trim( $class );
					},
					$classes
				)
			)
		);

		$extra_attributes = array(
			'class' => implode( ' ', $normalized_classes ),
		);

			// Ensure block supports (e.g., colors, spacing) have the current block context.
			$prev_block_to_render                = \WP_Block_Supports::$block_to_render ?? null;
			\WP_Block_Supports::$block_to_render = $block;
			$wrapper_attributes                  = get_block_wrapper_attributes( $extra_attributes );
			\WP_Block_Supports::$block_to_render = $prev_block_to_render;

		$tag          = isset( $attributes['tagName'] ) ? strtolower( (string) $attributes['tagName'] ) : 'div';
		$allowed_tags = array( 'div', 'p', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );
		if ( ! in_array( $tag, $allowed_tags, true ) ) {
			$tag = 'div';
		}

		$output = sprintf(
			'<%1$s %2$s>%3$s</%1$s>',
			$tag,
			$wrapper_attributes,
			wp_kses_post( $value )
		);

		return self::run_shortcodes_in_event_text( self::apply_upstream_wrapper_classes( self::normalize_preset_styles( $output ), $seed_content ), $text_event_id );
	}

	/**
	 * Server-register the event-data block so block supports work on the frontend.
	 */
	public static function register_event_data_block_type() {
		register_block_type(
			'eventkoi/event-data',
			array(
				'api_version' => 2,
				'attributes'  => array(
					'field'                 => array(
						'type'    => 'string',
						'default' => 'title',
					),
					'tagName'               => array(
						'type'    => 'string',
						'default' => 'div',
					),
					'textAlign'             => array(
						'type' => 'string',
					),
					'className'             => array(
						'type' => 'string',
					),
					'textColor'             => array(
						'type' => 'string',
					),
					'backgroundColor'       => array(
						'type' => 'string',
					),
					'gradient'              => array(
						'type' => 'string',
					),
					'customTextColor'       => array(
						'type' => 'string',
					),
					'customBackgroundColor' => array(
						'type' => 'string',
					),
					'customGradient'        => array(
						'type' => 'string',
					),
					'align'                 => array(
						'type' => 'string',
					),
					'eventId'               => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'style'                 => array(
						'type' => 'object',
					),
				),
				'supports'    => array(
					'color'      => array(
						'text'       => true,
						'background' => true,
						'link'       => true,
					),
					'typography' => array(
						'fontSize'                 => true,
						'lineHeight'               => true,
						'textColumns'              => true,
						'textIndent'               => true,
						'__experimentalFontFamily' => true,
						'__experimentalTextDecoration' => true,
						'__experimentalFontStyle'  => true,
						'__experimentalFontWeight' => true,
						'__experimentalLetterSpacing' => true,
						'__experimentalTextTransform' => true,
						'__experimentalWritingMode' => true,
						'fitText'                  => true,
						'__experimentalDefaultControls' => array(
							'fontSize' => true,
						),
					),
					'spacing'    => array(
						'margin'  => true,
						'padding' => true,
					),
					'align'      => array( 'left', 'center', 'right' ),
					'__experimentalBorder' => array(
						'color'                         => true,
						'radius'                        => true,
						'style'                         => true,
						'width'                         => true,
						'__experimentalDefaultControls' => array(
							'color'  => true,
							'radius' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Enqueue a tiny editor helper to resolve [eventkoi ... image_url] shortcodes in core/image previews.
	 */
	public static function enqueue_shortcode_image_preview_script() {
		$handle = 'eventkoi-shortcode-image-preview';

		if ( wp_script_is( $handle, 'enqueued' ) ) {
			return;
		}

		wp_register_script(
			$handle,
			'',
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-data', 'wp-api-fetch' ),
			false,
			true
		);

		$inline = <<<JS
( function( wp ) {
	const { addFilter } = wp.hooks;
	const { createHigherOrderComponent } = wp.compose;
	const { useEffect, useState } = wp.element;
	const apiFetch = wp.apiFetch;

	const shortcodePattern = /\\[eventkoi[^\\]]+\\]/i;

	const withEventkoiShortcodeImage = createHigherOrderComponent( ( BlockEdit ) => {
		return ( props ) => {
			if ( props.name !== 'core/image' ) {
				return wp.element.createElement( BlockEdit, props );
			}

			const url = props?.attributes?.url;
			const [ resolvedUrl, setResolvedUrl ] = useState( null );
			const [ lastRequested, setLastRequested ] = useState( null );

			useEffect( () => {
				if ( ! url || ! shortcodePattern.test( url ) ) {
					setResolvedUrl( null );
					setLastRequested( null );
					return;
				}

				const shortcodeMatch = url.match( /\\[eventkoi([^\\]]*)\\]/i );
				const inner = shortcodeMatch ? shortcodeMatch[1] : '';
				const dataMatch =
					inner.match( /data\\s*=\\s*"([^"]+)"/i ) ||
					inner.match( /data\\s*=\\s*'([^']+)'/i ) ||
					inner.match( /data\\s*=\\s*([^\\s\\]]+)/i );
				const dataVal = dataMatch ? ( dataMatch[1] || dataMatch[2] || dataMatch[3] || '' ) : '';
				const targets = dataVal
					.toLowerCase()
					.split( ',' )
					.map( ( v ) => v.trim() )
					.filter( Boolean );

				if ( ! targets.some( ( t ) => t === 'image_url' || t === 'event_image_url' ) ) {
					setResolvedUrl( null );
					setLastRequested( null );
					return;
				}

				if ( url === lastRequested && resolvedUrl ) {
					return;
				}

				setLastRequested( url );

				apiFetch( {
					path: '/eventkoi/v1/shortcode/resolve',
					method: 'POST',
					data: { code: url },
				} ).then( ( res ) => {
					if ( res && res.value ) {
						setResolvedUrl( res.value );
					} else {
						setResolvedUrl( null );
					}
				} ).catch( () => setResolvedUrl( null ) );
			}, [ url ] );

			if ( resolvedUrl ) {
				const mergedProps = {
					...props,
					attributes: {
						...props.attributes,
						url: resolvedUrl,
						href: props.attributes?.href || resolvedUrl,
					},
				};

				return wp.element.createElement( BlockEdit, mergedProps );
			}

			return wp.element.createElement( BlockEdit, props );
		};
	}, 'withEventkoiShortcodeImage' );

	addFilter( 'editor.BlockEdit', 'eventkoi/shortcode-image-preview', withEventkoiShortcodeImage );
} )( window.wp );
JS;

		wp_add_inline_script( $handle, $inline );
		wp_enqueue_script( $handle );
	}

	/**
	 * Registers the EventKoi block category.
	 *
	 * @param array $categories List of existing block categories.
	 * @return array Updated list of block categories.
	 */
	public static function register_block_category( $categories ) {
		$eventkoi_category = array(
			'slug'  => 'eventkoi-blocks',
			/* translators: Custom block category for EventKoi plugin. */
			'title' => __( 'EventKoi', 'eventkoi-lite' ),
		);

		return array_merge( array( $eventkoi_category ), $categories );
	}

	/**
	 * Allow SVG and related tags in content.
	 *
	 * @param array  $tags    Allowed tags.
	 * @param string $context Sanitization context.
	 * @return array Modified tags.
	 */
	public static function allow_svg_in_content( $tags, $context ) {
		if ( 'post' !== $context ) {
			return $tags;
		}

		$tags['svg'] = array(
			'class'       => true,
			'xmlns'       => true,
			'width'       => true,
			'height'      => true,
			'fill'        => true,
			'viewbox'     => true,
			'role'        => true,
			'aria-hidden' => true,
			'focusable'   => true,
		);

		$tags['path'] = array(
			'd'               => true,
			'transform'       => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-linecap'  => true,
			'stroke-width'    => true,
			'stroke-linejoin' => true,
		);

		$tags['g'] = array(
			'transform' => true,
		);

		return $tags;
	}

	/**
	 * Render calendar block.
	 *
	 * @param string $block_content Block content.
	 * @param array  $block         Block data.
	 * @return string
	 */
	public static function render_calendar_block( $block_content, $block ) {
		$has_bv = ! empty( $block['attrs']['blockVisibility'] );
		if ( $has_bv && '' === trim( (string) $block_content ) ) {
			return '';
		}
		$rendered = wp_kses_post( self::render_calendar_type( 'calendar', $block['attrs'] ) );
		return self::apply_upstream_wrapper_classes( $rendered, $block_content );
	}

	/**
	 * Render list block.
	 *
	 * @param string $block_content Block content.
	 * @param array  $block         Block data.
	 * @return string
	 */
	public static function render_list_block( $block_content, $block ) {
		$has_bv = ! empty( $block['attrs']['blockVisibility'] );
		if ( $has_bv && '' === trim( (string) $block_content ) ) {
			return '';
		}
		$rendered = wp_kses_post( self::render_calendar_type( 'list', $block['attrs'] ) );
		return self::apply_upstream_wrapper_classes( $rendered, $block_content );
	}

	/**
	 * Seed a minimal wrapper for fully-dynamic EventKoi blocks so that plugins
	 * injecting classes via WP_HTML_Tag_Processor (e.g. Block Visibility) have
	 * a tag to attach to before our own render filter runs.
	 *
	 * @param string $block_content Block content.
	 * @param array  $block         Block data.
	 * @return string
	 */
	public static function seed_visibility_wrapper( $block_content, $block ) {
		$blocks = array( 'eventkoi/calendar', 'eventkoi/list', 'eventkoi/event-data' );
		if ( ! in_array( $block['blockName'] ?? '', $blocks, true ) ) {
			return $block_content;
		}
		if ( empty( $block['attrs']['blockVisibility'] ) ) {
			return $block_content;
		}
		if ( '' !== trim( (string) $block_content ) ) {
			return $block_content;
		}
		return '<div class="eventkoi-visibility-seed"></div>';
	}

	/**
	 * Copy classes added by upstream render_block filters (e.g. Block Visibility)
	 * onto the first tag of our rendered output.
	 *
	 * @param string $rendered    Freshly rendered block output.
	 * @param string $seed_content Seeded wrapper content after upstream filters.
	 * @return string
	 */
	private static function apply_upstream_wrapper_classes( $rendered, $seed_content ) {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $rendered;
		}
		if ( '' === trim( (string) $seed_content ) ) {
			return $rendered;
		}

		$source = new \WP_HTML_Tag_Processor( $seed_content );
		if ( ! $source->next_tag() ) {
			return $rendered;
		}
		$class_attr = (string) $source->get_attribute( 'class' );
		if ( '' === $class_attr ) {
			return $rendered;
		}

		$classes = array_values(
			array_filter(
				preg_split( '/\s+/', trim( $class_attr ) ),
				static function ( $c ) {
					return '' !== $c && 'eventkoi-visibility-seed' !== $c;
				}
			)
		);
		if ( empty( $classes ) ) {
			return $rendered;
		}

		$target = new \WP_HTML_Tag_Processor( $rendered );
		if ( ! $target->next_tag() ) {
			return $rendered;
		}
		foreach ( $classes as $cls ) {
			$target->add_class( $cls );
		}
		return $target->get_updated_html();
	}

	/**
	 * Render event block with dynamic replacements.
	 *
	 * @param string $block_content Original content.
	 * @param array  $block         Block data.
	 * @return string Rendered content.
	 */
	public static function render_event_block( $block_content, $block ) {
		if ( is_tax( 'event_cal' ) ) {
			return $block_content;
		}

		$event = new Event( get_the_ID() );

		// Add data-event attribute if needed.
		if (
			! empty( $block['attrs']['className'] ) &&
			strpos( $block['attrs']['className'], 'eventkoi-front' ) !== false &&
			strpos( $block_content, 'data-event=' ) === false
		) {
			$id = $event->get_id();

			$block_content = preg_replace_callback(
				'/<(?P<tag>\w+)(?P<before_class>[^>]*)class="(?P<class>[^"]*eventkoi-front[^"]*)"(?P<after_class>[^>]*)>/',
				function ( $matches ) use ( $id ) {
					return sprintf(
						'<%1$s%2$sclass="%3$s" data-event="%4$d"%5$s>',
						$matches['tag'],
						$matches['before_class'],
						$matches['class'],
						$id,
						$matches['after_class']
					);
				},
				$block_content,
				1
			);
		}

		// Handle metadata bindings.
		if (
			isset( $block['blockName'], $block['attrs']['metadata']['bindings']['content']['args']['key'] ) &&
			'core/paragraph' === $block['blockName']
		) {
			$output = self::maybe_render_bound_paragraph( $block, $event );
			if ( null !== $output ) {
				return false !== strpos( $output, '[eventkoi' ) ? do_shortcode( $output ) : $output;
			}
		}

		// Replace other text bindings.
		$allowed_keys = array_keys( \EventKoi\Core\Bindings::get_allowed_keys() );

		if ( self::shows_visitor_text( $block ) ) {
			$block_content = self::keep_shortcodes_as_text( $block_content );
		}

		$has_eventkoi_shortcode = has_shortcode( $block_content, 'eventkoi' )
			|| has_shortcode( $block_content, 'eventkoi_rsvp' )
			|| has_shortcode( $block_content, 'eventkoi_tickets' )
			|| has_shortcode( $block_content, 'eventkoi_checkin' )
			|| has_shortcode( $block_content, 'eventkoi_calendar' );

		if ( $has_eventkoi_shortcode && self::block_holds_shortcode( $block ) ) {
			$block_content = do_shortcode( $block_content );
		}

		// These literal tokens only exist in the plugin's own single-event
		// templates, so the pass is limited to event pages: anywhere else a
		// bare regex sweep rewrites innocent content (page-builder widgets
		// carry the key names inside class attributes). The lookarounds keep
		// tokens embedded in class names or slugs intact even on event pages.
		$is_event_context = 'eventkoi_event' === get_post_type( get_the_ID() );

		// The EventKoi Divi modules name event fields in their own settings
		// ("event_title"). Those must reach the module as written, so the
		// module shortcodes sit out the sweep below.
		$divi_modules  = array();
		$block_content = preg_replace_callback(
			'/\[et_pb_eventkoi_[a-z0-9_]+\b[^\[\]]*\]/i',
			function ( $matches ) use ( &$divi_modules ) {
				$key                  = '__EK_DIVI_MODULE_' . count( $divi_modules ) . '__';
				$divi_modules[ $key ] = $matches[0];

				return $key;
			},
			(string) $block_content
		);

		$kept_names = array();
		if ( ! $has_eventkoi_shortcode && $is_event_context ) {
			$block_content = Bindings::protect_names_in_markup( $block_content, $kept_names );

			foreach ( $allowed_keys as $base_key ) {
				$pattern = '/(?<![\w-])' . preg_quote( $base_key, '/' ) . '(_\d+)?(?![\w-])/';

				$block_content = preg_replace_callback(
					$pattern,
					function ( $matches ) use ( $event ) {
						return $event::render_meta( $matches[0] );
					},
					$block_content
				);
			}
		}

		if ( ! empty( $kept_names ) ) {
			$block_content = strtr( $block_content, $kept_names );
		}

		// Event fields named in the block's own text can hold a shortcode too.
		if ( ! $has_eventkoi_shortcode && $is_event_context && empty( $block['innerBlocks'] ) && false !== strpos( $block_content, '[eventkoi' ) && false !== strpos( $block['innerHTML'] ?? '', 'event_' ) ) {
			$block_content = do_shortcode( $block_content );
		}

		if ( ! empty( $divi_modules ) ) {
			$block_content = strtr( $block_content, $divi_modules );
		}

		$block_content = str_replace(
			'share.png" alt=""',
			'share.png" alt="' . esc_attr__( 'Share this event', 'eventkoi-lite' ) . '"',
			$block_content
		);

		// Only add the presentation attributes once. This filter runs for every
		// nesting level of the template and the needle also matches the output,
		// so a plain str_replace stacked a new copy on each pass.
		$block_content = preg_replace(
			'/(pin|date)\.png" alt=""(?! role="presentation")/',
			'$1.png" alt="" role="presentation" aria-hidden="true"',
			$block_content
		);
		// Templates saved while the old replace was stacking copies keep them
		// in the database, so collapse any repeats back to a single pair.
		$block_content = preg_replace(
			'/( role="presentation" aria-hidden="true"){2,}/',
			'$1',
			$block_content
		);

		// Fix protocol duplication.
		return str_replace(
			array( 'http://http://', 'https://https://', 'http://https://' ),
			array( 'http://', 'https://', 'https://' ),
			$block_content
		);
	}

	/**
	 * Override core/image when eventkoi_event is in context to use event thumbnail.
	 *
	 * @param string $block_content Original content.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public static function render_eventkoi_image( $block_content, $block ) {
		if ( ( $block['blockName'] ?? '' ) !== 'core/image' ) {
			return $block_content;
		}

		$event = $block['context']['eventkoi_event'] ?? null;

		if ( empty( $event ) || empty( $event['thumbnail'] ) ) {
			return $block_content;
		}

		$attrs = $block['attrs'] ?? array();
		$url   = $event['thumbnail'];
		$alt   = ! empty( $attrs['alt'] ) ? $attrs['alt'] : ( $event['title'] ?? '' );

		$classes = array();
		if ( ! empty( $attrs['className'] ) ) {
			$class_list = preg_split( '/\s+/', $attrs['className'] );
			foreach ( (array) $class_list as $cls ) {
				if ( $cls ) {
					$classes[] = sanitize_html_class( $cls );
				}
			}
		}

		$style_pairs = array();
		if ( ! empty( $attrs['style'] ) && is_array( $attrs['style'] ) ) {
			$style_pairs = self::style_array_to_css( $attrs['style'] );
		}
		$style_pairs = array_merge( $style_pairs, self::image_dimension_styles( $attrs ) );

		$style_attr = '';
		if ( ! empty( $style_pairs ) ) {
			$style_attr = ' style="' . esc_attr( implode( ';', $style_pairs ) ) . '"';
		}

		$img_html = sprintf(
			'<img src="%1$s" alt="%2$s"%3$s />',
			esc_url( $url ),
			esc_attr( $alt ),
			$style_attr
		);

		// Wrap in link if event URL present. Like the title, selected-day rows
		// link to the parent event, not one highlighted date.
		if ( ! empty( $event['url'] ) ) {
			$image_url = (string) $event['url'];
			if ( 'selected' === ( $event['standard_type'] ?? '' ) ) {
				$image_url = remove_query_arg( 'event_day', $image_url );
			}
			$img_html = sprintf(
				'<a href="%1$s" class="ek-event-image-link" rel="bookmark">%2$s</a>',
				esc_url( $image_url ),
				$img_html
			);
		}

		$class_attr = ! empty( $classes ) ? ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' : '';

		return sprintf( '<figure%1$s>%2$s</figure>', $class_attr, $img_html );
	}

	/**
	 * Inline styles for the aspect ratio, width, height and scale an Image or
	 * Post Featured Image block was given in the editor, in the same shape
	 * core's featured image renderer emits them.
	 *
	 * @param array $attrs Block attributes.
	 * @return array List of css declarations.
	 */
	private static function image_dimension_styles( $attrs ) {
		$pairs = array();

		$width  = isset( $attrs['width'] ) && '' !== $attrs['width'] && null !== $attrs['width'] ? $attrs['width'] : '';
		$height = isset( $attrs['height'] ) && '' !== $attrs['height'] && null !== $attrs['height'] ? $attrs['height'] : '';

		if ( is_numeric( $width ) ) {
			$width .= 'px';
		}
		if ( is_numeric( $height ) ) {
			$height .= 'px';
		}

		if ( ! empty( $attrs['aspectRatio'] ) ) {
			if ( 'auto' !== $attrs['aspectRatio'] ) {
				$pairs[] = safecss_filter_attr( 'aspect-ratio:' . $attrs['aspectRatio'] );
			}
			$pairs[] = 'width:100%';
		}

		if ( '' !== $height ) {
			$pairs[] = safecss_filter_attr( 'height:' . $height );
		} elseif ( '' !== $width ) {
			$pairs[] = 'height:auto';
		}

		if ( '' !== $width ) {
			$pairs[] = safecss_filter_attr( 'width:' . $width );
		}

		if ( ! empty( $attrs['scale'] ) ) {
			$pairs[] = safecss_filter_attr( 'object-fit:' . $attrs['scale'] );
		}

		return array_values( array_filter( $pairs ) );
	}

	/**
	 * Give an image block bound to the event image the alt text saved with
	 * that picture in the Media Library. With none saved it stays empty.
	 *
	 * @param string $block_content Original content.
	 * @param array  $block         Parsed block.
	 * @return string Modified content.
	 */
	public static function fill_bound_event_image_alt( $block_content, $block ) {
		if ( ( $block['blockName'] ?? '' ) !== 'core/image' ) {
			return $block_content;
		}

		$key = $block['attrs']['metadata']['bindings']['url']['args']['key'] ?? '';

		if ( ! in_array( $key, array( 'event_image_url', 'image_url' ), true ) ) {
			return $block_content;
		}

		$alt_position = strpos( $block_content, 'alt=""' );
		$event_id     = get_the_ID();

		if ( false === $alt_position || ! $event_id || 'eventkoi_event' !== get_post_type( $event_id ) ) {
			return $block_content;
		}

		$image_id = absint( get_post_meta( $event_id, 'image_id', true ) );

		if ( ! $image_id ) {
			$image_id = (int) get_post_thumbnail_id( $event_id );
		}

		$file = $image_id ? wp_basename( (string) wp_get_attachment_url( $image_id ) ) : '';

		// A date with its own picture shows a different file, so the alt text
		// of the event picture would not describe it.
		if ( '' === $file || false === strpos( $block_content, '/' . $file ) ) {
			return $block_content;
		}

		$alt = trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) );

		if ( '' === $alt ) {
			return $block_content;
		}

		return substr_replace( $block_content, 'alt="' . esc_attr( $alt ) . '"', $alt_position, 6 );
	}

	/**
	 * Resolve shortcodes used inside core/image src|href attributes.
	 *
	 * This lets users drop [eventkoi id=... data=event_image_url] into the URL
	 * field without breaking markup.
	 *
	 * @param string $block_content Original content.
	 * @param array  $block         Parsed block.
	 * @return string Modified content.
	 */
	public static function render_shortcodes_in_image_src( $block_content, $block ) {
		if ( ( $block['blockName'] ?? '' ) !== 'core/image' ) {
			return $block_content;
		}

		$attrs = $block['attrs'] ?? array();
		$url   = $attrs['url'] ?? '';

		if ( empty( $url ) || strpos( $url, '[' ) === false ) {
			return $block_content;
		}

		// Only resolve when shortcode is eventkoi and data requests an image URL.
		if ( ! preg_match( '/\\[eventkoi([^\\]]*)\\]/i', $url, $matches ) ) {
			return $block_content;
		}

		$inner     = $matches[1];
		$data_attr = '';

		if ( preg_match( '/data\\s*=\\s*"([^"]+)"/i', $inner, $dmatch ) ) {
			$data_attr = $dmatch[1];
		} elseif ( preg_match( "/data\\s*=\\s*'([^']+)'/i", $inner, $dmatch ) ) {
			$data_attr = $dmatch[1];
		} elseif ( preg_match( '/data\\s*=\\s*([^\\s\\]]+)/i', $inner, $dmatch ) ) {
			$data_attr = $dmatch[1];
		}

		$targets = array_map( 'trim', explode( ',', strtolower( $data_attr ) ) );

		if ( empty( array_intersect( $targets, array( 'image_url', 'event_image_url' ) ) ) ) {
			return $block_content;
		}

		$resolved = trim( wp_strip_all_tags( do_shortcode( $url ) ) );

		if ( empty( $resolved ) || $resolved === $url ) {
			return $block_content;
		}

		$resolved = esc_url_raw( $resolved );

		if ( ! $resolved ) {
			return $block_content;
		}

		// Swap src and href (if present) with the resolved value.
		$block_content = preg_replace(
			'~src="[^"]*"~',
			'src="' . esc_url( $resolved ) . '"',
			$block_content,
			1
		);

		$block_content = preg_replace(
			'~href="[^"]*"~',
			'href="' . esc_url( $resolved ) . '"',
			$block_content,
			1
		);

		// An image left without alt text takes the one saved with the picture
		// in the Media Library. With none saved it stays empty.
		$alt_position = strpos( $block_content, 'alt=""' );

		if ( false !== $alt_position ) {
			$attachment_id = attachment_url_to_postid( $resolved );
			$alt           = $attachment_id ? trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) : '';

			if ( '' !== $alt ) {
				$block_content = substr_replace( $block_content, 'alt="' . esc_attr( $alt ) . '"', $alt_position, 6 );
			}
		}

		return $block_content;
	}

	/**
	 * Track Query Loop instances using the EventKoi namespace.
	 *
	 * Stores queryIds so they can be detected inside query_loop_block_query_vars
	 * when only a WP_Block (e.g., core/post-template) is available.
	 *
	 * @param string|null $pre_render Short-circuit value.
	 * @param array       $block      Parsed block or WP_Block instance.
	 * @return string|null
	 */
	public static function mark_eventkoi_query_loop( $pre_render, $block ) {
		static $ek_query_ids = array();

		$is_query_block = false;
		$attrs          = array();

		if ( is_object( $block ) ) {
			$is_query_block = ( $block->name ?? '' ) === 'core/query';
			$attrs          = $block->attributes ?? array();
		} elseif ( is_array( $block ) ) {
			$is_query_block = ( $block['blockName'] ?? '' ) === 'core/query';
			$attrs          = $block['attrs'] ?? array();
		}

		$is_eventkoi_namespace = ( $attrs['namespace'] ?? '' ) === 'eventkoi/event-query-loop';
		$is_eventkoi_class     = ! empty( $attrs['className'] ) && false !== strpos( $attrs['className'], 'eventkoi-query-loop' );

		if ( $is_query_block && ( $is_eventkoi_namespace || $is_eventkoi_class ) ) {
			$query_id = isset( $attrs['queryId'] ) ? absint( $attrs['queryId'] ) : 0;
			if ( $query_id ) {
				$ek_query_ids[ $query_id ]                 = true;
				self::$event_query_loop_attrs[ $query_id ] = $attrs;
			}
		}

		// Expose cached IDs for the filter to reference.
		self::$event_query_loop_ids = $ek_query_ids;

		return $pre_render;
	}

	/**
	 * Ensure core/query supports EventKoi-specific attributes server-side.
	 *
	 * @param array  $args Block type args.
	 * @param string $name Block type name.
	 * @return array
	 */
	public static function register_core_query_attributes( $args, $name ) {
		if ( 'core/query' !== $name ) {
			return $args;
		}

		if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
			$args['attributes'] = array();
		}

		$args['attributes']['calendars']             = array(
			'type'    => 'array',
			'default' => array(),
		);
		$args['attributes']['startDate']             = array(
			'type'    => 'string',
			'default' => '',
		);
		$args['attributes']['endDate']               = array(
			'type'    => 'string',
			'default' => '',
		);
		$args['attributes']['includeInstances']      = array(
			'type'    => 'boolean',
			'default' => false,
		);
		$args['attributes']['showInstancesForEvent'] = array(
			'type'    => 'boolean',
			'default' => false,
		);
		$args['attributes']['instanceParentId']      = array(
			'type'    => 'integer',
			'default' => 0,
		);
		$args['attributes']['eventkoiSig']           = array(
			'type'    => 'string',
			'default' => '',
		);

		// Ensure namespace survives parsing (needed for variation detection).
		if ( ! isset( $args['attributes']['namespace'] ) ) {
			$args['attributes']['namespace'] = array(
				'type' => 'string',
			);
		}

		return $args;
	}

	/**
	 * Adjust core/query vars for the EventKoi Query Loop variation.
	 *
	 * Applies calendar tax filters and forces the event post type while leaving
	 * the existing template and pagination blocks untouched.
	 *
	 * @param array $query_vars WP_Query args generated by the Query Loop block.
	 * @param array $block      Parsed block data or WP_Block instance.
	 * @return array Filtered query vars.
	 */
	public static function filter_event_query_loop( $query_vars, $block ) {
		$is_object    = is_object( $block );
		$block_name   = $is_object ? ( $block->name ?? '' ) : ( $block['blockName'] ?? '' );
		$attrs        = $is_object ? ( $block->attributes ?? array() ) : ( $block['attrs'] ?? array() );
		$parsed_attrs = array();
		$query_id     = 0;
		$cache_query  = false;

		if ( $is_object && isset( $block->parsed_block['attrs'] ) && is_array( $block->parsed_block['attrs'] ) ) {
			$parsed_attrs = $block->parsed_block['attrs'];
			$query_id     = isset( $block->parsed_block['attrs']['queryId'] ) ? absint( $block->parsed_block['attrs']['queryId'] ) : 0;
		} elseif ( ! $is_object && isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
			$parsed_attrs = $block['attrs'];
			$query_id     = isset( $block['attrs']['queryId'] ) ? absint( $block['attrs']['queryId'] ) : 0;
		}

		// When invoked for inner blocks (e.g., post-template), use cached attrs via queryId.
		if ( ! $query_id && $is_object && isset( $block->context['queryId'] ) ) {
			$query_id = absint( $block->context['queryId'] );
		} elseif ( ! $query_id && ! $is_object && isset( $block['context']['queryId'] ) ) {
			$query_id = absint( $block['context']['queryId'] );
		}

		if ( $query_id && isset( self::$event_query_loop_attrs[ $query_id ] ) ) {
			$parsed_attrs = wp_parse_args( self::$event_query_loop_attrs[ $query_id ], $parsed_attrs );
		}

		// Prefer parsed attributes (full set), fall back to hydrated attributes.
		$attrs = wp_parse_args( $attrs, $parsed_attrs );

		$is_eventkoi = false;

		$is_eventkoi_namespace = ( $attrs['namespace'] ?? '' ) === 'eventkoi/event-query-loop';
		$is_eventkoi_class     = ! empty( $attrs['className'] ) && false !== strpos( $attrs['className'], 'eventkoi-query-loop' );

		if ( 'core/query' === $block_name && ( $is_eventkoi_namespace || $is_eventkoi_class ) ) {
			$is_eventkoi = true;
			if ( $query_id ) {
				$cache_query = true;
			}
		} elseif ( is_object( $block ) && isset( $block->context['queryId'] ) && ! empty( self::$event_query_loop_ids[ $block->context['queryId'] ] ) ) {
			$is_eventkoi = true;
			if ( ! $query_id ) {
				$query_id = absint( $block->context['queryId'] );
			}
			if ( $query_id && isset( self::$event_query_loop_attrs[ $query_id ] ) ) {
				$attrs = wp_parse_args( $attrs, self::$event_query_loop_attrs[ $query_id ] );
			}
		}

		// Cache attrs for this EventKoi query loop for downstream child blocks.
		if ( $cache_query && $query_id ) {
			self::$event_query_loop_ids[ $query_id ]   = true;
			self::$event_query_loop_attrs[ $query_id ] = $attrs;
		}

		if ( ! $is_eventkoi ) {
			return $query_vars;
		}

		$calendar_ids      = array_filter( array_map( 'absint', $attrs['calendars'] ?? array() ) );

		$query_vars['post_type'] = 'eventkoi_event';

		// Do not enforce tax_query here; frontend render uses Calendar::get_events directly.
		unset( $query_vars['tax_query'] );

		/**
		 * Filter the query vars of the EventKoi Query Loop variation.
		 *
		 * Runs after the plugin's own adjustments, so anything set here (for
		 * example a custom tax_query) survives. Note the frontend render fetches
		 * events through Calendar::get_events; use the eventkoi_events_query_args
		 * filter to constrain those results.
		 *
		 * @param array        $query_vars WP_Query args generated by the Query Loop block.
		 * @param array|object $block      Parsed block data or WP_Block instance.
		 * @param array        $attrs      Resolved block attributes.
		 */
		return apply_filters( 'eventkoi_query_loop_query_vars', $query_vars, $block, $attrs );
	}

	/**
	 * Custom frontend render for the EventKoi Query Loop variation.
	 * Uses Calendar::get_events (with instances) instead of WP_Query while preserving saved inner block markup.
	 *
	 * @param string $block_content Default rendered content.
	 * @param array  $block         Parsed block data.
	 * @return string
	 */
	public static function render_eventkoi_query_loop( $block_content, $block ) {
		if ( is_admin() ) {
			return $block_content;
		}

		$block_name = $block['blockName'] ?? '';
		$attrs      = $block['attrs'] ?? array();

		if ( 'core/query' !== $block_name ) {
			return $block_content;
		}

		$is_eventkoi = ( $attrs['namespace'] ?? '' ) === 'eventkoi/event-query-loop';
		if ( ! $is_eventkoi ) {
			return $block_content;
		}

		$query             = $attrs['query'] ?? array();
		$per_page          = isset( $query['perPage'] ) ? absint( $query['perPage'] ) : 6;
		$order             = isset( $query['order'] ) ? sanitize_text_field( $query['order'] ) : 'asc';
		$orderby           = isset( $query['orderBy'] ) ? sanitize_key( $query['orderBy'] ) : 'upcoming';
		$calendar_ids      = array_filter( array_map( 'absint', $attrs['calendars'] ?? array() ) );

		$start_date = ! empty( $attrs['startDate'] ) ? sanitize_text_field( $attrs['startDate'] ) : '';
		$end_date   = ! empty( $attrs['endDate'] ) ? sanitize_text_field( $attrs['endDate'] ) : '';

		$paged = isset( $_GET['ek_page'] ) ? max( 1, absint( $_GET['ek_page'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page number.

		// Event bar (off unless the eventkoi_enable_list_bar filter turns it
		// on and the block opts in).
		$show_bar  = List_Bar::is_enabled() && self::parse_boolean_attribute( $attrs['showEventBar'] ?? false );
		$bar_month = $show_bar ? List_Bar::requested_month() : '';

		if ( '' !== $bar_month ) {
			list( $start_date, $end_date ) = List_Bar::month_range( $bar_month, $start_date, $end_date );
		}

		// Sanitize orderby to allowed values.
		$allowed_orderby = array( 'modified', 'date_modified', 'date', 'publish_date', 'title', 'start_date', 'event_start', 'upcoming', 'past', 'past_events' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'upcoming';
		}
		if ( 'date_modified' === $orderby ) {
			$orderby = 'modified';
		}
		if ( 'publish_date' === $orderby ) {
			$orderby = 'date';
		}
		if ( 'start_date' === $orderby ) {
			$orderby = 'event_start';
		}
		if ( 'past_events' === $orderby ) {
			$orderby = 'past';
		}
		if ( 'upcoming' === $orderby && empty( $query['order'] ) ) {
			$order = 'asc';
		}
		if ( 'past' === $orderby ) {
			$order = 'desc';
		}

		// "Upcoming" puts finished events last, newest first. A month picked in the
		// event bar reads in date order instead, as the calendar's own list does.
		if ( '' !== $bar_month && 'upcoming' === $orderby ) {
			$orderby = 'event_start';
		}

		$event_data = \EventKoi\Core\Calendar::get_events(
			$calendar_ids,
			false,
			array(
				'per_page'    => $per_page,
				'order'       => $order,
				'orderby'     => $orderby,
				'page'        => $paged,
				'start_date'        => $start_date,
				'end_date'          => $end_date,
				'post_status'       => 'publish',
				// A month picked in the event bar shows that whole month, past days included.
				'include_completed' => '' !== $bar_month,
			)
		);

		$events       = $event_data['items'] ?? array();
		$total_events = $event_data['total'] ?? count( $events );
		$total_pages  = $per_page > 0 ? (int) ceil( $total_events / $per_page ) : 1;
		$bar_markup   = '';

		if ( $show_bar ) {
			$bar_markup = List_Bar::render(
				array(
					'month'            => $bar_month,
					'search_calendars' => $calendar_ids,
					'total'            => $total_events,
					'feed_calendars'   => $calendar_ids,
				)
			);
		}

		if ( empty( $events ) ) {
			$empty_markup = self::render_eventkoi_no_results( $block );

			if ( '' === $empty_markup ) {
				$empty_markup = '<p class="ek-no-events">' . esc_html__( 'No events found.', 'eventkoi-lite' ) . '</p>';
			}

			// Keep the bar so a visitor on an empty month can move on.
			if ( '' !== $bar_markup ) {
				$empty_markup = '<div class="eventkoi-query-loop">' . $bar_markup . $empty_markup . '</div>';
			}

			return $empty_markup;
		}

		$wrapper_class     = ! empty( $attrs['className'] ) ? $attrs['className'] : 'eventkoi-query-loop';
		// Preserve the block's wide/full alignment so FSE themes apply the
		// matching width. The custom wrapper replaces the core query markup, so
		// without this the alignwide/alignfull class (and its layout) is lost.
		$loop_align = isset( $attrs['align'] ) ? sanitize_html_class( (string) $attrs['align'] ) : '';
		if ( in_array( $loop_align, array( 'wide', 'full' ), true ) && false === strpos( $wrapper_class, 'align' . $loop_align ) ) {
			$wrapper_class .= ' align' . $loop_align;
		}
		$loop_text_align   = isset( $attrs['textAlign'] ) ? sanitize_html_class( (string) $attrs['textAlign'] ) : '';
		if ( in_array( $loop_text_align, array( 'left', 'center', 'right' ), true ) ) {
			$wrapper_class .= ' has-text-align-' . $loop_text_align;
		}
		$rendered          = '';
		$has_post_template = false;

		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			foreach ( $block['innerBlocks'] as $inner ) {
				$name = $inner['blockName'] ?? '';

				if ( 'core/post-template' === $name ) {
					$rendered         .= self::render_eventkoi_post_template( $inner, $events );
					$has_post_template = true;
					continue;
				}

				if ( 'core/query-pagination' === $name ) {
					// Owns pagination outright. The core pagination block runs
					// its own unfiltered query, so it reports a different total
					// and emits ?query-page links this loop never reads, which
					// makes every page repeat page one. Render ours, or nothing
					// when a single page covers the results.
					if ( $total_pages > 1 ) {
						$rendered .= self::render_eventkoi_pagination( $inner, $paged, $total_pages );
					}
					continue;
				}

				if ( 'core/query-no-results' === $name ) {
					// Rendered standalone, core's no-results block runs its own
					// context-free query against blog posts, so on sites with no
					// published posts it prints even while events are listed.
					// The empty case is handled above; never render it here.
					continue;
				}

				// Render any other saved blocks as-is to preserve order.
				$rendered .= render_block( $inner );
			}
		}

		if ( ! $has_post_template ) {
			return $block_content;
		}

		return self::normalize_preset_styles(
			sprintf(
				'<div class="%1$s">%2$s%3$s</div>',
				esc_attr( $wrapper_class ),
				$bar_markup,
				$rendered
			)
			);
		}

		/**
		 * Parse a block attribute as a strict boolean.
		 *
		 * @param mixed $value Raw block attribute value.
		 * @return bool
		 */
		private static function parse_boolean_attribute( $value ) {
			$filtered = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null !== $filtered ) {
				return (bool) $filtered;
			}

			return ! empty( $value );
		}

		/**
		 * Normalize preset style shorthands (e.g., var:preset|spacing|20) into CSS variables.
	 *
	 * @param string $html HTML string potentially containing shorthand preset vars.
	 * @return string Normalized HTML.
	 */
	private static function normalize_preset_styles( $html ) {
		if ( empty( $html ) ) {
			return $html;
		}

		// Convert shorthand var:preset|spacing|20 to CSS variable var(--wp--preset--spacing--20).
		$html = preg_replace_callback(
			'/var:preset\|([a-z0-9_-]+)\|([a-z0-9_-]+)/i',
			static function ( $matches ) {
				return 'var(--wp--preset--' . $matches[1] . '--' . $matches[2] . ')';
			},
			$html
		);

		// Also normalize occurrences with optional whitespace.
		$html = preg_replace_callback(
			'/var\s*:\s*preset\s*\|\s*([a-z0-9_-]+)\s*\|\s*([a-z0-9_-]+)/i',
			static function ( $matches ) {
				return 'var(--wp--preset--' . $matches[1] . '--' . $matches[2] . ')';
			},
			$html
		);

		return $html;
	}

	/**
	 * Convert a Gutenberg style array into simple CSS declarations.
	 *
	 * Supports common image-related style keys such as border radius.
	 *
	 * @param array $style Style array from block attributes.
	 * @return array List of CSS declaration strings.
	 */
	private static function style_array_to_css( $style ) {
		if ( empty( $style ) || ! is_array( $style ) ) {
			return array();
		}

		$pairs = array();

		foreach ( $style as $key => $value ) {
			// Handle shadow support explicitly (string or array) → box-shadow.
			if ( 'shadow' === $key ) {
				if ( is_array( $value ) ) {
					foreach ( $value as $v ) {
						if ( ! empty( $v ) && ! is_array( $v ) ) {
							$pairs[] = 'box-shadow:' . $v;
						}
					}
				} elseif ( ! empty( $value ) && ! is_array( $value ) ) {
					$pairs[] = 'box-shadow:' . $value;
				}
				continue;
			}

			if ( is_array( $value ) ) {
				switch ( $key ) {
					case 'color':
						if ( ! empty( $value['text'] ) ) {
							$pairs[] = 'color:' . $value['text'];
						}
						if ( ! empty( $value['background'] ) ) {
							$pairs[] = 'background-color:' . $value['background'];
						}
						break;
					case 'typography':
						if ( ! empty( $value['fontSize'] ) ) {
							$pairs[] = 'font-size:' . $value['fontSize'];
						}
						if ( ! empty( $value['lineHeight'] ) ) {
							$pairs[] = 'line-height:' . $value['lineHeight'];
						}
						if ( ! empty( $value['fontStyle'] ) ) {
							$pairs[] = 'font-style:' . $value['fontStyle'];
						}
						break;
					case 'border':
						if ( ! empty( $value['radius'] ) ) {
							if ( is_array( $value['radius'] ) ) {
								foreach ( $value['radius'] as $dir => $v ) {
									if ( empty( $v ) || is_array( $v ) ) {
										continue;
									}
									$normalized_dir = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1-$2', $dir ) );
									$normalized_dir = str_replace( '_', '-', $normalized_dir );
									$pairs[]        = 'border-' . $normalized_dir . '-radius:' . $v;
								}
							} elseif ( ! is_array( $value['radius'] ) ) {
								$pairs[] = 'border-radius:' . $value['radius'];
							}
						}
						if ( ! empty( $value['color'] ) && ! is_array( $value['color'] ) ) {
							$pairs[] = 'border-color:' . $value['color'];
						}
						if ( ! empty( $value['style'] ) && ! is_array( $value['style'] ) ) {
							$pairs[] = 'border-style:' . $value['style'];
						}
						if ( ! empty( $value['width'] ) ) {
							if ( is_array( $value['width'] ) ) {
								foreach ( $value['width'] as $dir => $v ) {
									if ( empty( $v ) || is_array( $v ) ) {
										continue;
									}
									$normalized_dir = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1-$2', $dir ) );
									$normalized_dir = str_replace( '_', '-', $normalized_dir );
									$pairs[]        = 'border-' . $normalized_dir . '-width:' . $v;
								}
							} elseif ( ! is_array( $value['width'] ) ) {
								$pairs[] = 'border-width:' . $value['width'];
							}
						}
						break;
					case 'spacing':
						if ( ! empty( $value['margin'] ) && is_array( $value['margin'] ) ) {
							foreach ( $value['margin'] as $dir => $v ) {
								if ( ! empty( $v ) && ! is_array( $v ) ) {
									$pairs[] = 'margin-' . $dir . ':' . $v;
								}
							}
						}
						if ( ! empty( $value['padding'] ) && is_array( $value['padding'] ) ) {
							foreach ( $value['padding'] as $dir => $v ) {
								if ( ! empty( $v ) && ! is_array( $v ) ) {
									$pairs[] = 'padding-' . $dir . ':' . $v;
								}
							}
						}
						break;
					default:
						foreach ( $value as $sub_key => $sub_value ) {
							if ( empty( $sub_value ) || is_array( $sub_value ) ) {
								continue;
							}
							$pairs[] = $key . '-' . $sub_key . ':' . $sub_value;
						}
						break;
				}
				continue;
			}

			if ( empty( $value ) || is_array( $value ) ) {
				continue;
			}

			$pairs[] = $key . ':' . $value;
		}

		return $pairs;
	}

	/**
	 * Render the saved no-results content from a query loop block.
	 *
	 * Core's no-results block runs its own query when rendered standalone, so
	 * its inner content is rendered directly against this loop's result instead.
	 *
	 * @param array $block Parsed query block.
	 * @return string Markup, or an empty string when no usable content is saved.
	 */
	protected static function render_eventkoi_no_results( $block ) {
		foreach ( $block['innerBlocks'] ?? array() as $inner ) {
			if ( 'core/query-no-results' !== ( $inner['blockName'] ?? '' ) ) {
				continue;
			}

			$content = '';

			foreach ( $inner['innerBlocks'] ?? array() as $child ) {
				$content .= render_block( $child );
			}

			if ( '' !== trim( wp_strip_all_tags( $content ) ) ) {
				return '<div class="wp-block-query-no-results">' . $content . '</div>';
			}
		}

		return '';
	}

	/**
	 * Render pagination respecting the saved block order and attributes.
	 *
	 * @param array $pagination_block Parsed pagination block.
	 * @param int   $paged            Current page number.
	 * @param int   $total_pages      Total pages.
	 * @return string
	 */
	protected static function render_eventkoi_pagination( $pagination_block, $paged, $total_pages ) {
		$attrs       = $pagination_block['attrs'] ?? array();
		$children    = $pagination_block['innerBlocks'] ?? array();
		$class       = array( 'wp-block-query-pagination', 'eventkoi-pagination' );
		$layout      = $attrs['layout']['type'] ?? 'flex';
		$justify     = $attrs['layout']['justifyContent'] ?? '';
		$orientation = $attrs['layout']['orientation'] ?? '';
		$arrow_opt   = $attrs['paginationArrow'] ?? '';
		$show_label  = true;

		if ( isset( $pagination_block['context']['showLabel'] ) ) {
			$show_label = self::parse_boolean_attribute( $pagination_block['context']['showLabel'] );
		} elseif ( isset( $attrs['showLabel'] ) ) {
			$show_label = self::parse_boolean_attribute( $attrs['showLabel'] );
		}

		if ( ! empty( $attrs['className'] ) ) {
			$class[] = sanitize_html_class( $attrs['className'] );
		}

		if ( 'flex' === $layout ) {
			$class[] = 'is-layout-flex';
			$class[] = 'wp-block-query-pagination-is-layout-flex';
		}

		if ( 'vertical' === $orientation ) {
			$class[] = 'is-layout-vertical';
		}

		if ( ! empty( $justify ) ) {
			$class[] = 'is-content-justification-' . sanitize_html_class( $justify );
		}

		if ( empty( $children ) ) {
			$children = array(
				array(
					'blockName' => 'core/query-pagination-previous',
					'attrs'     => array(),
				),
				array(
					'blockName' => 'core/query-pagination-numbers',
					'attrs'     => array(),
				),
				array(
					'blockName' => 'core/query-pagination-next',
					'attrs'     => array(),
				),
			);
		}

		$segments = array();
		foreach ( $children as $child ) {
			$name  = $child['blockName'] ?? '';
			$cattr = $child['attrs'] ?? array();

			if ( 'core/query-pagination-previous' === $name ) {
				$label      = ! empty( $cattr['label'] ) ? $cattr['label'] : __( 'Previous', 'eventkoi-lite' );
				$target     = $paged > 1 ? $paged - 1 : 0;
				$segments[] = self::build_pagination_link( 'previous', $label, $arrow_opt, $target, $show_label );
			} elseif ( 'core/query-pagination-next' === $name ) {
				$label      = ! empty( $cattr['label'] ) ? $cattr['label'] : __( 'Next', 'eventkoi-lite' );
				$target     = $paged < $total_pages ? $paged + 1 : 0;
				$segments[] = self::build_pagination_link( 'next', $label, $arrow_opt, $target, $show_label );
			} elseif ( 'core/query-pagination-numbers' === $name ) {
				$mid_size   = isset( $cattr['midSize'] ) ? max( 0, (int) $cattr['midSize'] ) : 2;
				$segments[] = self::build_pagination_numbers( $paged, $total_pages, $mid_size );
			}
		}

		return sprintf(
			'<nav class="%1$s" aria-label="%2$s">%3$s</nav>',
			esc_attr( implode( ' ', array_filter( $class ) ) ),
			esc_attr__( 'Pagination', 'eventkoi-lite' ),
			implode( '', $segments )
		);
	}

	/**
	 * Build numbered pagination links.
	 *
	 * @param int $current  Current page.
	 * @param int $total    Total pages.
	 * @param int $mid_size Page links to show on each side of current.
	 * @return string
	 */
	protected static function build_pagination_numbers( $current, $total, $mid_size = 2 ) {
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'ek_page', '%#%' ),
				'format'    => '',
				'current'   => $current,
				'total'     => $total,
				'prev_next' => false,
				'type'      => 'array',
				'mid_size'  => $mid_size,
			)
		);

		if ( empty( $links ) || ! is_array( $links ) ) {
			return '';
		}

		$links = array_map( array( __CLASS__, 'mark_current_page_as_link' ), $links );

		return '<div class="wp-block-query-pagination-numbers">' . implode( '', $links ) . '</div>';
	}

	/**
	 * Mark the current page number up as a disabled link.
	 *
	 * It is underlined like the page links around it, so assistive technology
	 * and accessibility checkers should see it as one of them.
	 *
	 * @param string $link One item of paginate_links().
	 * @return string
	 */
	protected static function mark_current_page_as_link( $link ) {
		$tags = new \WP_HTML_Tag_Processor( $link );

		if ( ! $tags->next_tag(
			array(
				'tag_name'   => 'span',
				'class_name' => 'current',
			)
		) ) {
			return $link;
		}

		$tags->set_attribute( 'role', 'link' );
		$tags->set_attribute( 'aria-disabled', 'true' );

		return $tags->get_updated_html();
	}

	/**
	 * Build previous/next pagination link HTML.
	 *
	 * @param string $type       Link type (previous|next).
	 * @param string $label      Link label.
	 * @param string $arrow_opt  Arrow style key.
	 * @param int    $target     Target page number (0 = disabled).
	 * @param bool   $show_label Whether to output the label text.
	 * @return string
	 */
	protected static function build_pagination_link( $type, $label, $arrow_opt, $target, $show_label ) {
		$is_disabled = ( 0 === $target );
		$classes     = array( 'wp-block-query-pagination-' . $type );
		$arrow_html  = '';

		if ( 'arrow' === $arrow_opt || 'chevron' === $arrow_opt ) {
			$arrow_class = ( 'chevron' === $arrow_opt ) ? 'is-arrow-chevron' : 'is-arrow-arrow';
			$arrow_char  = 'previous' === $type
				? ( 'chevron' === $arrow_opt ? '«' : '←' )
				: ( 'chevron' === $arrow_opt ? '»' : '→' );

			$arrow_html = sprintf(
				'<span class="wp-block-query-pagination-%1$s-arrow %2$s" aria-hidden="true">%3$s</span>',
				esc_attr( $type ),
				esc_attr( $arrow_class ),
				esc_html( $arrow_char )
			);
		}

		$label_output = $show_label ? esc_html( $label ) : '';

		if ( $is_disabled ) {
			return sprintf(
				'<span class="%1$s" aria-disabled="true">%2$s%3$s</span>',
				esc_attr( implode( ' ', $classes ) ),
				'previous' === $type ? $arrow_html : '',
				$label_output . ( 'next' === $type ? $arrow_html : '' )
			);
		}

		$url = add_query_arg( 'ek_page', $target );

		return sprintf(
			'<a class="%1$s" href="%2$s">%3$s%4$s</a>',
			esc_attr( implode( ' ', $classes ) ),
			esc_url( $url ),
			'previous' === $type ? $arrow_html : '',
			$label_output . ( 'next' === $type ? $arrow_html : '' )
		);
	}

	/**
	 * Render the post template block with injected event data.
	 *
	 * @param array $post_template_block Parsed post-template block.
	 * @param array $events              Events to render.
	 * @return string
	 */
	protected static function render_eventkoi_post_template( $post_template_block, $events ) {
		$post_template_attrs = $post_template_block['attrs'] ?? array();

		$layout         = $post_template_attrs['layout'] ?? array();
		$layout_type    = $layout['type'] ?? 'default';
		$layout_cols    = isset( $layout['columnCount'] ) ? absint( $layout['columnCount'] ) : 1;
		$template_cls   = array( 'wp-block-post-template' );
		$template_style = '';

		if ( 'grid' === $layout_type ) {
			$template_cls[] = 'is-layout-grid';
			if ( $layout_cols ) {
				$template_cls[] = 'columns-' . $layout_cols;
			}
			// Intentionally no inline grid-template-columns: the columns-N
			// class carries that rule so media queries can collapse it on
			// mobile. gap is kept as an inline var fallback.
			$template_style = 'display:grid;gap:var(--wp--style--block-gap,1.5rem);';
		} else {
			$template_cls[] = 'is-layout-flow';
		}

		if ( ! empty( $post_template_attrs['className'] ) ) {
			$template_cls[] = sanitize_html_class( $post_template_attrs['className'] );
		}

		$template_class_attr = implode( ' ', array_filter( $template_cls ) );

		ob_start();
		?>
		<ul class="<?php echo esc_attr( $template_class_attr ); ?>"<?php echo $template_style ? ' style="' . esc_attr( $template_style ) . '"' : ''; ?>>
			<?php
			foreach ( $events as $event ) :
				// Same classes core's Query Loop gives its rows (post-123, type,
				// status, terms) so a single event can be styled, plus the ids a
				// #buy-tickets link inside the row needs to open the right dialog.
				$row_post_id  = absint( $event['event_id'] ?? ( $event['id'] ?? 0 ) );
				$row_classes  = $row_post_id ? get_post_class( 'wp-block-post', $row_post_id ) : array( 'wp-block-post' );
				$row_instance = 'recurring' === ( $event['date_type'] ?? '' ) ? absint( $event['start_ts'] ?? 0 ) : 0;
				?>
				<li class="<?php echo esc_attr( implode( ' ', $row_classes ) ); ?>"<?php echo $row_post_id ? ' data-event-id="' . (int) $row_post_id . '"' : ''; ?><?php echo $row_instance ? ' data-instance-ts="' . (int) $row_instance . '"' : ''; ?>>
					<?php
					if ( ! empty( $post_template_block['innerBlocks'] ) ) {
						// Core blocks in a row (Title, Excerpt, Date) read the row's event, not the page.
						$row_context = static function ( $context ) use ( $row_post_id ) {
							if ( $row_post_id ) {
								$context['postId']   = $row_post_id;
								$context['postType'] = 'eventkoi_event';
							}
							return $context;
						};
						add_filter( 'render_block_context', $row_context );
						// Cover with "Use featured image" and other template-tag
						// blocks ask for the current post, not the block context.
						$leave_row_post = self::enter_row_post( $row_post_id, $event );
						foreach ( $post_template_block['innerBlocks'] as $row_block ) {
							$prepared = self::inject_event_context( $row_block, $event );
							echo render_block( $prepared ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						$leave_row_post();
						remove_filter( 'render_block_context', $row_context );
					}
					?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php

		return ob_get_clean();
	}

	/**
	 * Make a loop row's event the current post while the row renders.
	 *
	 * Core's own Post Template does this with the_post(). Without it a block
	 * that calls a template tag, such as Cover set to "Use featured image",
	 * reads the page the loop sits on and shows the page's image on every row.
	 * The event's image is also offered as its featured image, since an event
	 * can hold its image without a WordPress thumbnail being set.
	 *
	 * @param int   $row_post_id Event post ID for the row.
	 * @param array $event       Event data for the row.
	 * @return callable Call it after the row to put the previous post back.
	 */
	protected static function enter_row_post( $row_post_id, array $event ) {
		global $post;

		$row_post_id = absint( $row_post_id );
		$row_post    = $row_post_id ? get_post( $row_post_id ) : null;
		if ( ! $row_post instanceof \WP_Post ) {
			return static function () {};
		}

		$previous  = $post;
		$image_url = isset( $event['thumbnail'] ) && is_string( $event['thumbnail'] ) ? $event['thumbnail'] : '';
		$title     = isset( $event['title'] ) && is_string( $event['title'] ) ? $event['title'] : '';

		$thumbnail_id = static function ( $thumbnail_id, $candidate ) use ( $row_post_id ) {
			$candidate_id = $candidate instanceof \WP_Post ? (int) $candidate->ID : absint( $candidate );
			if ( $thumbnail_id || $candidate_id !== $row_post_id ) {
				return $thumbnail_id;
			}

			return absint( get_post_meta( $row_post_id, 'image_id', true ) );
		};

		// An imported event can have an image URL and no attachment at all.
		$thumbnail_html = static function ( $html, $post_id, $thumbnail_id, $size, $attr ) use ( $row_post_id, $image_url, $title ) {
			if ( '' !== $html || absint( $post_id ) !== $row_post_id || '' === $image_url ) {
				return $html;
			}

			$attr       = is_array( $attr ) ? $attr : array();
			$attributes = sprintf( ' src="%s" alt="%s"', esc_url( $image_url ), esc_attr( $attr['alt'] ?? $title ) );
			foreach ( array( 'class', 'style', 'data-object-fit', 'data-object-position' ) as $name ) {
				if ( isset( $attr[ $name ] ) && '' !== (string) $attr[ $name ] ) {
					$attributes .= sprintf( ' %s="%s"', $name, esc_attr( (string) $attr[ $name ] ) );
				}
			}

			return '<img' . $attributes . ' loading="lazy" decoding="async" />';
		};

		add_filter( 'post_thumbnail_id', $thumbnail_id, 10, 2 );
		add_filter( 'post_thumbnail_html', $thumbnail_html, 10, 5 );

		$post = $row_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Same as the_post() in a loop; restored below.
		setup_postdata( $row_post );

		return static function () use ( $previous, $thumbnail_id, $thumbnail_html ) {
			global $post;

			remove_filter( 'post_thumbnail_id', $thumbnail_id, 10 );
			remove_filter( 'post_thumbnail_html', $thumbnail_html, 10 );

			$post = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the post from before the row.
			if ( $previous instanceof \WP_Post ) {
				setup_postdata( $previous );
			}
		};
	}

	/**
	 * Inject event-specific context and attributes into a block tree.
	 *
	 * @param array $block  Parsed block array.
	 * @param array $event  Event data to inject.
	 * @return array Prepared block with context.
	 */
	protected static function inject_event_context( $block, $event ) {
		if ( empty( $block ) || ! is_array( $block ) ) {
			return $block;
		}

		$block['context']                   = isset( $block['context'] ) && is_array( $block['context'] ) ? $block['context'] : array();
		$block['context']['eventkoi_event'] = $event;

		$block_name = $block['blockName'] ?? '';

		if ( 'eventkoi/event-data' === $block_name ) {
			// Already injected above; no further processing needed here.
		} elseif ( 'core/image' === $block_name || 'core/post-featured-image' === $block_name ) {
			$block['attrs'] = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			if ( ! empty( $event['thumbnail'] ) ) {
				if ( 'core/post-featured-image' === $block_name ) {
					$block_name           = 'core/image';
					$block['blockName']   = 'core/image';
					$block['attrs']['id'] = 0;

					if ( ! empty( $event['url'] ) ) {
						$block['attrs']['linkDestination'] = 'custom';
						$block['attrs']['href']            = esc_url_raw( (string) $event['url'] );
					}
				}

				$block['attrs']['url'] = $event['thumbnail'];
				if ( empty( $block['attrs']['alt'] ) ) {
					$block['attrs']['alt'] = $event['title'] ?? '';
				}

				if ( ! empty( $block['innerHTML'] ) ) {
					$block['innerHTML'] = self::replace_img_src(
						$block['innerHTML'],
						$event['thumbnail'],
						$event['title'] ?? ''
					);
				} elseif ( 'core/image' === $block['blockName'] ) {
					$block['innerHTML'] = sprintf(
						'<figure class="wp-block-image"><img src="%1$s" alt="%2$s" loading="lazy" decoding="async" /></figure>',
						esc_url( $event['thumbnail'] ),
						esc_attr( $event['title'] ?? '' )
					);
				}
			}
		}

		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$block['innerBlocks'] = array_map(
				function ( $inner ) use ( $event ) {
					return self::inject_event_context( $inner, $event );
				},
				$block['innerBlocks']
			);
		}

		return $block;
	}

	/**
	 * Replace the first img src in HTML with provided URL/alt.
	 *
	 * @param string $html  Original HTML.
	 * @param string $src   New src URL.
	 * @param string $alt   New alt text.
	 * @return string Modified HTML.
	 */
	private static function replace_img_src( $html, $src, $alt ) {
		if ( empty( $html ) || empty( $src ) ) {
			return $html;
		}

		$replacement = sprintf(
			'<img src="%s" alt="%s" loading="lazy" decoding="async" />',
			esc_url( $src ),
			esc_attr( $alt )
		);

		return preg_replace( '#<img[^>]+>#', $replacement, $html, 1 );
	}

	/**
	 * Render the location field for an event-data block.
	 *
	 * For virtual events the value is a URL, so render it as a clickable link
	 * using the configured link text (matching the block editor preview),
	 * instead of printing the bare URL as plain text. Physical locations keep
	 * their plain-text address line.
	 *
	 * @param array $event The event data array.
	 * @return string Location markup, or empty string.
	 */
	private static function render_location_field_value( $event ) {
		$virtual_url = isset( $event['virtual_url'] ) ? trim( (string) $event['virtual_url'] ) : '';

		if ( '' !== $virtual_url ) {
			$label = ! empty( $event['link_text'] ) ? (string) $event['link_text'] : $virtual_url;

			return sprintf(
				'<div class="ek-event-location--inner"><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></div>',
				esc_url( $virtual_url ),
				esc_html( $label )
			);
		}

		if ( ! empty( $event['location_line'] ) ) {
			return '<div class="ek-event-location--inner">' . esc_html( $event['location_line'] ) . '</div>';
		}

		return '';
	}

	/**
	 * Description HTML for the Event Data block.
	 *
	 * Query Loop rows show the event's excerpt first, like every other event list.
	 * Otherwise, without a word limit the field keeps showing the event summary.
	 * With one, the full description is trimmed to that many words, like core's
	 * Excerpt.
	 *
	 * @param array $event      Normalised event array.
	 * @param array $attributes Block attributes.
	 * @param bool  $in_loop    Whether this is a Query Loop row.
	 * @return string
	 */
	private static function excerpt_field_html( $event, $attributes, $in_loop = false ) {
		$summary = isset( $event['description'] ) ? (string) $event['description'] : '';
		$limit   = isset( $attributes['excerptLength'] ) ? absint( $attributes['excerptLength'] ) : 0;
		$excerpt = $in_loop && ! empty( $event['excerpt'] ) ? (string) $event['excerpt'] : '';

		if ( '' !== $excerpt ) {
			return $limit > 0 ? self::trim_words_html( $excerpt, $limit ) : esc_html( $excerpt );
		}

		if ( $limit < 1 ) {
			return wp_kses_post( $summary );
		}

		$event_id = ! empty( $event['event_id'] ) ? absint( $event['event_id'] ) : absint( $event['id'] ?? 0 );
		$text     = '';

		if ( $event_id ) {
			$event_obj = new Event( $event_id );
			$text      = (string) $event_obj::get_instance_field( 'description' );
		}

		if ( '' === trim( $text ) ) {
			$text = $summary;
		}

		return self::trim_words_html( $text, $limit );
	}

	/**
	 * Plain-text copy of some HTML, cut to a number of words with an ellipsis.
	 *
	 * @param string $html  Source markup.
	 * @param int    $limit Word limit, 1 or more.
	 * @return string Escaped text.
	 */
	private static function trim_words_html( $html, $limit ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xC2\xA0", ' ', $text );

		return esc_html( wp_trim_words( $text, absint( $limit ), '&hellip;' ) );
	}

	/**
	 * Retrieve event field markup for a given event-data block.
	 *
	 * Defaults to rendering the title if no field attribute is provided.
	 *
	 * @param string $field      Field name from the event-data block (e.g. title, timeline, excerpt, location, image).
	 * @param array  $event      The event data array.
	 * @param array  $attributes The parent block attributes.
	 * @param bool   $link_title Whether to wrap titles in a link (used inside Query Loop).
	 * @return string HTML for the given event field, or empty string if hidden.
	 */
	private static function get_event_field_value( $field, $event, $attributes, $link_title = true ) {
		// Default to title if missing or empty.
		if ( empty( $field ) ) {
			$field = 'title';
		}

		$field = strtolower( $field );

		// Normalize aliases.
		$aliases = array(
			'description' => 'excerpt',
			'datetime'    => 'timeline',
		);

		if ( isset( $aliases[ $field ] ) ) {
			$field = $aliases[ $field ];
		}

		if ( empty( $event ) || is_wp_error( $event ) || ! is_array( $event ) ) {
			return '';
		}

		// Selected-day events use `event_day` only to highlight one date on the
		// same event page, so the title should link to the parent event rather
		// than a specific day.
		$title_url = $event['url'] ?? '';
		if ( '' !== $title_url && 'selected' === ( $event['standard_type'] ?? '' ) ) {
			$title_url = remove_query_arg( 'event_day', $title_url );
		}

		$map = array(
			'title'    => ! empty( $event['title'] )
				? sprintf(
					$link_title && ! empty( $title_url )
					? '<span class="ek-event-title--inner"><a href="%1$s" rel="bookmark">%2$s</a></span>'
					: '<span class="ek-event-title--inner">%2$s</span>',
					esc_url( $title_url ),
					esc_html( $event['title'] )
				)
				: '',
			'timeline' => ! empty( $event['datetime'] )
				? ( function () use ( $event ) {
				$is_all_day = self::parse_boolean_attribute( $event['allDay'] ?? false )
					|| self::parse_boolean_attribute( $event['all_day'] ?? false )
					|| self::parse_boolean_attribute( $event['event_days'][0]['all_day'] ?? false )
					|| self::parse_boolean_attribute( $event['recurrence_rules'][0]['all_day'] ?? false );

				$start_iso = $event['start_date_iso'] ?? '';
				$end_iso   = '';

				if ( empty( $start_iso ) && ! empty( $event['event_days'][0]['start_date'] ) ) {
					$start_dt = new \DateTimeImmutable( $event['event_days'][0]['start_date'], new \DateTimeZone( 'UTC' ) );
					$start_iso = $start_dt->format( 'Y-m-d\TH:i:s\Z' );
				}

				if ( empty( $end_iso ) && ! empty( $event['event_days'][0]['end_date'] ) ) {
					$end_dt = new \DateTimeImmutable( $event['event_days'][0]['end_date'], new \DateTimeZone( 'UTC' ) );
					if ( self::parse_boolean_attribute( $event['event_days'][0]['all_day'] ?? false ) ) {
						$end_dt = $end_dt->modify( '+1 day' )->setTime( 0, 0, 0 );
					}
					$end_iso = $end_dt->format( 'Y-m-d\TH:i:s\Z' );
				}

				if ( empty( $start_iso ) && ! empty( $event['start'] ) ) {
					$start_iso = $event['start'];
				}

				if ( empty( $end_iso ) && ! empty( $event['end'] ) ) {
					$end_iso = $event['end'];
				}

				if ( $is_all_day && ! empty( $event['end_real'] ) ) {
					$end_iso = $event['end_real'];
				}

				if ( empty( $start_iso ) && ! empty( $event['recurrence_rules'][0]['start_date'] ) ) {
					$start_dt = new \DateTimeImmutable( $event['recurrence_rules'][0]['start_date'], new \DateTimeZone( 'UTC' ) );
					$start_iso = $start_dt->format( 'Y-m-d\TH:i:s\Z' );
				}

					if ( empty( $end_iso ) && ! empty( $event['recurrence_rules'][0]['end_date'] ) ) {
						$end_dt = new \DateTimeImmutable( $event['recurrence_rules'][0]['end_date'], new \DateTimeZone( 'UTC' ) );
						if ( self::parse_boolean_attribute( $event['recurrence_rules'][0]['all_day'] ?? false ) ) {
							$end_dt = $end_dt->modify( '+1 day' )->setTime( 0, 0, 0 );
						}
						$end_iso = $end_dt->format( 'Y-m-d\TH:i:s\Z' );
					}

				// Absolute fallback to wp_start_ts/wp_end_ts if provided.
				if ( empty( $start_iso ) && ! empty( $event['wp_start_ts'] ) ) {
					$start_iso = gmdate( 'Y-m-d\TH:i:s\Z', (int) $event['wp_start_ts'] );
				}
				if ( empty( $end_iso ) && ! empty( $event['wp_end_ts'] ) ) {
					$end_iso = gmdate( 'Y-m-d\TH:i:s\Z', (int) $event['wp_end_ts'] );
				}

				$tz        = $event['timezone']
					?? $event['timezone_display']
					?? wp_timezone_string();

				$all_day_attrs = '';
					if ( $is_all_day && ! empty( $start_iso ) ) {
						$event_id         = absint( $event['event_id'] ?? ( $event['id'] ?? 0 ) );
						$stored_timezone  = $event_id ? (string) get_post_meta( $event_id, 'timezone', true ) : '';
						$inferred_timezone = function_exists( 'eventkoi_infer_all_day_timezone_from_utc_range' )
							? eventkoi_infer_all_day_timezone_from_utc_range( $start_iso, $end_iso )
							: '';
						$all_day_timezone = (string) ( $event['all_day_timezone'] ?? ( $event['event_days'][0]['all_day_timezone'] ?? '' ) );
						$all_day_start_date = (string) ( $event['all_day_start_date'] ?? ( $event['event_days'][0]['all_day_start_date'] ?? '' ) );
						$all_day_end_date   = (string) ( $event['all_day_end_date'] ?? ( $event['event_days'][0]['all_day_end_date'] ?? '' ) );
						if ( '' === $all_day_timezone ) {
							if ( function_exists( 'eventkoi_all_day_timezone_should_prefer_stored' ) && eventkoi_all_day_timezone_should_prefer_stored( $stored_timezone, $inferred_timezone, $start_iso, $end_iso ) ) {
								$all_day_timezone = $stored_timezone;
							} elseif ( '' !== $inferred_timezone ) {
								$all_day_timezone = $inferred_timezone;
							} else {
								$all_day_timezone = $stored_timezone;
							}
						}
						$all_day_timezone = $all_day_timezone ? $all_day_timezone : $tz;

					try {
						$all_day_tz = new \DateTimeZone( eventkoi_php_timezone( $all_day_timezone ) );
						$start_day = '' !== $all_day_start_date
							? new \DateTimeImmutable( $all_day_start_date, $all_day_tz )
							: ( new \DateTimeImmutable( $start_iso, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $all_day_tz );
						$end_day = '' !== $all_day_end_date
							? new \DateTimeImmutable( $all_day_end_date, $all_day_tz )
							: ( ! empty( $end_iso )
							? ( new \DateTimeImmutable( $end_iso, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $all_day_tz )
							: $start_day );

						if ( ! $end_day || $end_day < $start_day || eventkoi_is_single_all_day_span( $start_day->getTimestamp(), $end_day->getTimestamp() ) ) {
							$end_day = $start_day;
						}

						$all_day_attrs = sprintf(
							' data-all-day-start-date="%1$s" data-all-day-end-date="%2$s" data-all-day-tz="%3$s"',
							esc_attr( $start_day->format( 'Y-m-d' ) ),
							esc_attr( $end_day->format( 'Y-m-d' ) ),
							esc_attr( $all_day_tz->getName() )
						);
					} catch ( \Exception $e ) {
						$all_day_attrs = '';
					}
				}

				$wrapped = sprintf(
					'<span class="ek-datetime" data-start="%1$s" data-end="%2$s" data-tz="%3$s" data-all-day="%4$s"%5$s>%6$s</span>',
					esc_attr( $start_iso ),
					esc_attr( $end_iso ),
					esc_attr( $tz ),
					$is_all_day ? '1' : '0',
					$all_day_attrs,
					wp_kses_post( $event['datetime'] )
				);

				return '<div class="ek-event-timeline--inner">' . $wrapped . '</div>';
				} )()
				: '',
			'excerpt'  => ! empty( $event['description'] ) || ( $link_title && ! empty( $event['excerpt'] ) )
				? '<div class="ek-event-excerpt--inner ek-event-excerpt-default">' . self::excerpt_field_html( $event, $attributes, $link_title ) . '</div>'
				: '',
			'location' => self::render_location_field_value( $event ),
			'image'    => ! empty( $event['thumbnail'] )
				? sprintf(
					'<a href="%1$s" class="ek-event-image-link" rel="bookmark"><img src="%2$s" alt="%3$s" class="rounded-xl w-full h-auto object-cover ek-event-image-default" loading="lazy" decoding="async" /></a>',
					esc_url( $title_url ),
					esc_url( $event['thumbnail'] ),
					esc_attr( $event['title'] ?? '' )
				)
				: '',
		);

		$visibility = array(
			'title'    => array_key_exists( 'showTitle', $attributes ) ? self::parse_boolean_attribute( $attributes['showTitle'] ) : true,
			'timeline' => array_key_exists( 'showDatetime', $attributes ) ? self::parse_boolean_attribute( $attributes['showDatetime'] ) : true,
			'excerpt'  => array_key_exists( 'showDescription', $attributes ) ? self::parse_boolean_attribute( $attributes['showDescription'] ) : true,
			'location' => array_key_exists( 'showLocation', $attributes ) ? self::parse_boolean_attribute( $attributes['showLocation'] ) : true,
			'image'    => array_key_exists( 'showImage', $attributes ) ? self::parse_boolean_attribute( $attributes['showImage'] ) : true,
		);

		if ( array_key_exists( $field, $visibility ) && ! $visibility[ $field ] ) {
			return '';
		}

		// With the daily times switch on, the Date and Time field shows a timed
		// consecutive-days event as its dates, then its start and end time, like
		// the Datetime field does.
		if ( 'timeline' === $field
			&& array_key_exists( 'showDailyTimes', $attributes )
			&& self::parse_boolean_attribute( $attributes['showDailyTimes'] )
			&& ! self::is_all_day_timeline_row( $event ) ) {
			$daily_line = self::render_daily_timeline( $event );

			if ( '' !== $daily_line ) {
				return '<div class="ek-event-timeline--inner">' . $daily_line . '</div>';
			}
		}

		if ( isset( $map[ $field ] ) ) {
			return $map[ $field ];
		}

		// Extended canonical keys (event_*): delegate to the shared renderer
		// so block-data matches what block bindings + builder widgets output.
		if ( 0 === strpos( $field, 'event_' ) && function_exists( 'eventkoi_get_event_data_options' ) ) {
			$allowed = eventkoi_get_event_data_options();
			if ( isset( $allowed[ $field ] ) ) {
					$event_id = isset( $event['event_id'] ) ? absint( $event['event_id'] ) : ( isset( $event['id'] ) ? absint( $event['id'] ) : 0 );
					if ( $event_id > 0 ) {
						$event_day_override          = self::get_selected_event_day_context_index( $event, $event_id );
						$had_event_day_context       = false;
						$previous_event_day_context  = null;
						$event_day_context_container = null;

						if ( null !== $event_day_override ) {
							if ( empty( $GLOBALS['eventkoi_selected_event_day_context'] ) || ! is_array( $GLOBALS['eventkoi_selected_event_day_context'] ) ) {
								$GLOBALS['eventkoi_selected_event_day_context'] = array();
							}

							$event_day_context_container = &$GLOBALS['eventkoi_selected_event_day_context'];
							$had_event_day_context       = array_key_exists( $event_id, $event_day_context_container );
							$previous_event_day_context  = $had_event_day_context ? $event_day_context_container[ $event_id ] : null;
							$event_day_context_container[ $event_id ] = $event_day_override;
						}

						// Per-block PHP date/time format overrides (Event Data block).
						$ek_date_fmt = isset( $attributes['dateFormat'] ) ? trim( (string) $attributes['dateFormat'] ) : '';
						$ek_time_fmt = isset( $attributes['timeFormat'] ) ? trim( (string) $attributes['timeFormat'] ) : '';
						$ek_date_cb  = null;
						$ek_time_cb  = null;
						if ( '' !== $ek_date_fmt ) {
							$ek_date_cb = static function () use ( $ek_date_fmt ) {
								return $ek_date_fmt;
							};
							add_filter( 'eventkoi_resolved_date_format', $ek_date_cb );
						}
						if ( '' !== $ek_time_fmt ) {
							$ek_time_cb = static function () use ( $ek_time_fmt ) {
								return $ek_time_fmt;
							};
							add_filter( 'eventkoi_resolved_time_format', $ek_time_cb );
						}

						// Per-block date display switches (Event Data block), off unless
						// the block turns them on.
						$ek_display_options = array(
							'all_dates'   => in_array( $field, array( 'event_date', 'event_time', 'event_datetime' ), true )
								&& array_key_exists( 'showAllDates', $attributes )
								&& self::parse_boolean_attribute( $attributes['showAllDates'] ),
							'daily_times' => in_array( $field, array( 'event_time', 'event_datetime' ), true )
								&& array_key_exists( 'showDailyTimes', $attributes )
								&& self::parse_boolean_attribute( $attributes['showDailyTimes'] ),
						);
						$ek_previous_display = Event::set_display_options( $ek_display_options );

						try {
							$event_obj = new Event( $event_id );
							$value     = (string) $event_obj::render_meta( $field );
						} finally {
							Event::set_display_options( $ek_previous_display );

							if ( null !== $event_day_override && is_array( $event_day_context_container ) ) {
								if ( $had_event_day_context ) {
									$event_day_context_container[ $event_id ] = $previous_event_day_context;
								} else {
									unset( $event_day_context_container[ $event_id ] );
								}
							}

							if ( $ek_date_cb ) {
								remove_filter( 'eventkoi_resolved_date_format', $ek_date_cb );
							}
							if ( $ek_time_cb ) {
								remove_filter( 'eventkoi_resolved_time_format', $ek_time_cb );
							}
						}

						// The Excerpt field takes the same word limit as Description.
						$excerpt_limit = isset( $attributes['excerptLength'] ) ? absint( $attributes['excerptLength'] ) : 0;
						if ( 'event_excerpt' === $field && $excerpt_limit > 0 && '' !== trim( (string) $value ) ) {
							$value = self::trim_words_html( $value, $excerpt_limit );
						}

						return $value;
					}
				}
			}

			return '';
		}

		/**
		 * Whether the Date and Time field shows this row as an all-day event, by the
		 * same flags its own rendering reads. The daily times switch leaves those as
		 * they are.
		 *
		 * @param array $event Event row payload.
		 * @return bool
		 */
		private static function is_all_day_timeline_row( $event ) {
			return self::parse_boolean_attribute( $event['allDay'] ?? false )
				|| self::parse_boolean_attribute( $event['all_day'] ?? false )
				|| self::parse_boolean_attribute( $event['event_days'][0]['all_day'] ?? false )
				|| self::parse_boolean_attribute( $event['recurrence_rules'][0]['all_day'] ?? false );
		}

		/**
		 * The daily times line for the Date and Time field.
		 *
		 * @param array $event Event row payload.
		 * @return string Markup, or an empty string when the event is not a timed
		 *                consecutive-days event that ends on a later day.
		 */
		private static function render_daily_timeline( $event ) {
			$event_id = isset( $event['event_id'] ) ? absint( $event['event_id'] ) : ( isset( $event['id'] ) ? absint( $event['id'] ) : 0 );

			if ( $event_id <= 0 ) {
				return '';
			}

			$previous_display = Event::set_display_options( array( 'daily_times' => true ) );

			try {
				$event_obj = new Event( $event_id );

				return (string) $event_obj::render_daily_datetime();
			} finally {
				Event::set_display_options( $previous_display );
			}
		}

		/**
		 * Resolve a selected standard event_days index from a query-loop row.
		 *
		 * @param array $event    Event row payload.
		 * @param int   $event_id Event post ID.
		 * @return int|null
		 */
		private static function get_selected_event_day_context_index( $event, $event_id ) {
			if ( ! is_array( $event ) || 'standard' !== ( $event['date_type'] ?? '' ) || 'selected' !== ( $event['standard_type'] ?? '' ) ) {
				return null;
			}

			if ( isset( $event['event_day'] ) && is_numeric( $event['event_day'] ) ) {
				return absint( $event['event_day'] );
			}

			if ( ! empty( $event['id'] ) && is_scalar( $event['id'] ) && preg_match( '/-day(\d+)$/', (string) $event['id'], $matches ) ) {
				return absint( $matches[1] );
			}

			if ( ! empty( $event['url'] ) && is_scalar( $event['url'] ) ) {
				$query = wp_parse_url( html_entity_decode( (string) $event['url'], ENT_QUOTES ), PHP_URL_QUERY );
				if ( is_string( $query ) && '' !== $query ) {
					$params = array();
					parse_str( $query, $params );
					if ( isset( $params['event_day'] ) && is_scalar( $params['event_day'] ) && ctype_digit( (string) $params['event_day'] ) ) {
						return absint( $params['event_day'] );
					}
				}
			}

			// The row already resolved which occurrence it represents, so match that
			// timestamp against the stored days. This needs neither an event_day
			// argument on the permalink nor a per-row day array, both of which a
			// site can lose to custom rewrite rules, and an exact match makes it
			// self-validating. Without it a listing silently falls back to the
			// event's first day and can print a date that has already passed.
			$resolved_ts = isset( $event['start_ts'] ) ? (int) $event['start_ts'] : 0;
			if ( $resolved_ts <= 0 && ! empty( $event['start'] ) && is_scalar( $event['start'] ) ) {
				$resolved_ts = (int) strtotime( (string) $event['start'] );
			}

			if ( $resolved_ts > 0 ) {
				$days = get_post_meta( $event_id, 'event_days', true );

				if ( ! empty( $days ) && is_array( $days ) ) {
					foreach ( array_values( $days ) as $day_index => $day_row ) {
						if ( empty( $day_row['start_date'] ) ) {
							continue;
						}

						if ( (int) strtotime( (string) $day_row['start_date'] ) === $resolved_ts ) {
							return $day_index;
						}
					}
				}
			}

			$row_days = isset( $event['event_days'] ) && is_array( $event['event_days'] ) ? array_values( $event['event_days'] ) : array();
			if ( 1 !== count( $row_days ) || empty( $row_days[0]['start_date'] ) ) {
				return null;
			}

			$row_start_ts = strtotime( (string) $row_days[0]['start_date'] );
			if ( ! $row_start_ts ) {
				return null;
			}

			$stored_days = get_post_meta( $event_id, 'event_days', true );
			if ( empty( $stored_days ) || ! is_array( $stored_days ) ) {
				return null;
			}

			foreach ( array_values( $stored_days ) as $index => $day ) {
				if ( empty( $day['start_date'] ) ) {
					continue;
				}

				$day_start_ts = strtotime( (string) $day['start_date'] );
				if ( $day_start_ts && abs( (int) $day_start_ts - (int) $row_start_ts ) <= 1 ) {
					return (int) $index;
				}
			}

			return null;
		}

	/**
	 * Keep shortcodes in text a visitor typed from running.
	 *
	 * A search or a comment also ends up inside the blocks around it, whose own
	 * shortcodes run. The bracket still shows as a bracket.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function keep_shortcodes_as_text( $html ) {
		$parts = preg_split( '#(<(?:script|style)\b.*?</(?:script|style)>)#is', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return (string) $html;
		}

		foreach ( $parts as $index => $part ) {
			if ( 0 === $index % 2 ) {
				// WordPress turns &#91; back into a bracket after running shortcodes.
				$parts[ $index ] = preg_replace( '#\[(?=/?[a-z])#i', '&#x5B;', $part ) ?? $part;
			}
		}

		return implode( '', $parts );
	}

	/**
	 * Whether a block prints what visitors typed.
	 *
	 * @param array $block Block array.
	 * @return bool
	 */
	private static function shows_visitor_text( $block ) {
		return (bool) preg_match( '#^core/(?:search|query-title|avatar|latest-comments|comment|post-comment)#', $block['blockName'] ?? '' );
	}

	/**
	 * Run the shortcodes an owner wrote inside an event's own text.
	 *
	 * An event that prints itself stops after the first round.
	 *
	 * @param string $html     Rendered event text.
	 * @param int    $event_id Event the text belongs to.
	 * @return string
	 */
	public static function run_shortcodes_in_event_text( $html, $event_id ) {
		static $running = false;

		if ( ! $event_id || false === strpos( (string) $html, '[eventkoi' ) ) {
			return $html;
		}

		if ( $running ) {
			return self::keep_shortcodes_as_text( $html );
		}

		$running = true;
		try {
			return do_shortcode( $html );
		} finally {
			$running = false;
		}
	}

	/**
	 * Whether the site's own content put a shortcode in this block.
	 *
	 * Anything else a block prints can come from a visitor and never runs.
	 *
	 * @param array $block Block array.
	 * @return bool
	 */
	private static function block_holds_shortcode( $block ) {
		$written_by_site = array( 'core/post-title', 'core/post-excerpt', 'core/site-title', 'core/site-tagline', 'core/term-description' );
		if ( ! empty( $block['attrs']['metadata']['bindings'] ) || in_array( $block['blockName'] ?? '', $written_by_site, true ) ) {
			return true;
		}

		return false !== strpos( ( $block['innerHTML'] ?? '' ) . wp_json_encode( $block['attrs'] ?? array() ), '[eventkoi' );
	}

	/**
	 * Render a bound paragraph if matched.
	 *
	 * @param array $block Block array.
	 * @param Event $event Event instance.
	 * @return string|null
	 */
	private static function maybe_render_bound_paragraph( $block, $event ) {
		$key = $block['attrs']['metadata']['bindings']['content']['args']['key'] ?? '';

		if ( 'event_location' === $key ) {
			return self::build_div_wrapper( $block['attrs'], 'eventkoi-locations', $event::rendered_location() );
		}

		if ( 'event_details' === $key ) {
			// `no-eventkoi` exempts the user's rich-text description from Tailwind's
			// scoped preflight, so the host theme keeps styling its headings (h1-h6)
			// instead of preflight flattening them to inherited size/weight.
			return self::build_div_wrapper( $block['attrs'], 'eventkoi-details no-eventkoi', $event::rendered_details() );
		}

		if ( 'event_series_link' === $key ) {
			$content = $event::rendered_series_link();

			return '' === $content ? '' : self::build_div_wrapper( $block['attrs'], 'eventkoi-back-to-series', $content );
		}

		if ( 'event_gmap' === $key ) {
			return '<div class="eventkoi-gmap"></div>';
		}

		if ( 'event_ticket_rsvp' === $key ) {
			$content = $event::rendered_ticket_rsvp();
			if ( '' === $content ) {
				return '';
			}

			if ( strpos( $content, 'eventkoi-front' ) !== false && strpos( $content, 'data-event=' ) === false ) {
				$id      = $event->get_id();
				$content = preg_replace_callback(
					'/<(?P<tag>\w+)(?P<before_class>[^>]*)class="(?P<class>[^"]*eventkoi-front[^"]*)"(?P<after_class>[^>]*)>/',
					function ( $matches ) use ( $id ) {
						return sprintf(
							'<%1$s%2$sclass="%3$s" data-event="%4$d"%5$s>',
							$matches['tag'],
							$matches['before_class'],
							$matches['class'],
							$id,
							$matches['after_class']
						);
					},
					$content,
					1
				);
			}

			return self::build_div_wrapper( $block['attrs'], 'eventkoi-ticket-rsvp', $content );
		}

		return null;
	}

	/**
	 * Render a calendar or list view block.
	 *
	 * @param string $type  'calendar' or 'list'.
	 * @param array  $attrs Block attributes.
	 * @return string HTML output.
	 */
	private static function render_calendar_type( $type, $attrs ) {
		// "Select all calendars" expands at render time so future calendars get
		// picked up automatically across every page where the block is embedded.
		if ( self::parse_boolean_attribute( $attrs['selectAllCalendars'] ?? false ) ) {
			$attrs['calendars'] = self::get_all_calendar_term_ids();
		}

		$cal_id   = eventkoi_resolve_calendar_id( $attrs['calendars'] ?? 0 );
		$calendar = new \EventKoi\Core\Calendar( $cal_id );

		if ( $calendar::is_invalid() ) {
			return self::render_no_calendar_notice();
		}

		if ( 'calendar' === $type ) {
			$args = array(
				'calendars'     => $attrs['calendars'] ?? '',
				'startday'      => ! empty( $attrs['startday'] ) ? esc_attr( $attrs['startday'] ) : $calendar::get_startday(),
				'timeframe'     => ! empty( $attrs['timeframe'] ) ? esc_attr( $attrs['timeframe'] ) : $calendar::get_timeframe(),
				'views'         => ! empty( $attrs['views'] ) ? sanitize_text_field( (string) $attrs['views'] ) : '',
				'color'         => ! empty( $attrs['color'] ) ? esc_attr( $attrs['color'] ) : eventkoi_default_calendar_color(),
				'default_month' => ! empty( $attrs['default_month'] ) ? esc_attr( $attrs['default_month'] ) : '',
				'default_year'  => ! empty( $attrs['default_year'] ) ? esc_attr( $attrs['default_year'] ) : '',
				'context'       => 'block',
			);
		} else {
				$args = array(
					'calendars'        => $attrs['calendars'] ?? '',
					'show_image'       => array_key_exists( 'showImage', $attrs ) && ! self::parse_boolean_attribute( $attrs['showImage'] ) ? 'no' : 'yes',
					'show_location'    => array_key_exists( 'showLocation', $attrs ) && ! self::parse_boolean_attribute( $attrs['showLocation'] ) ? 'no' : 'yes',
					'show_description' => array_key_exists( 'showDescription', $attrs ) && ! self::parse_boolean_attribute( $attrs['showDescription'] ) ? 'no' : 'yes',
					'border_style'     => $attrs['borderStyle'] ?? 'dotted',
					'border_size'      => $attrs['borderSize'] ?? '2px',
				);
		}

		if ( array_key_exists( 'showTimezone', $attrs ) ) {
			$args['show_timezone'] = self::parse_boolean_attribute( $attrs['showTimezone'] );
		}

		$args['layout'] = $attrs['layout'] ?? array();
		$args['align']  = $attrs['align'] ?? '';

		return eventkoi_get_calendar_content( $cal_id, $type, $args );
	}

	/**
	 * Resolve every published `event_cal` term ID. Used by the calendar/list
	 * block "Select all calendars" toggle so newly-created calendars appear on
	 * existing pages without re-saving the block.
	 *
	 * @return int[]
	 */
	private static function get_all_calendar_term_ids() {
		$ids = get_terms(
			array(
				'taxonomy'   => 'event_cal',
				'hide_empty' => false,
				'fields'     => 'ids',
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $ids ) || empty( $ids ) ) {
			return array();
		}
		return array_map( 'intval', $ids );
	}

	/**
	 * Friendly fallback when no calendar can be resolved.
	 *
	 * Admins get an actionable link; visitors just see a plain message.
	 */
	private static function render_no_calendar_notice() {
		$message = esc_html__( 'No calendar is available to display.', 'eventkoi-lite' );

		if ( current_user_can( 'manage_options' ) ) {
			$url      = esc_url( admin_url( 'admin.php?page=eventkoi#/calendars' ) );
			$message .= ' <a href="' . $url . '">' . esc_html__( 'Create a calendar', 'eventkoi-lite' ) . '</a>';
		}

		return '<div class="wp-block-group eventkoi-front"><p>' . $message . '</p></div>';
	}

	/**
	 * Build styled <div> wrapper from block attributes.
	 *
	 * @param array  $attrs     Block attributes.
	 * @param string $css_class Base class name.
	 * @param string $content   Inner content.
	 * @return string HTML output.
	 */
	private static function build_div_wrapper( $attrs, $css_class, $content ) {
		if ( isset( $attrs['className'] ) ) {
			$css_class .= ' ' . sanitize_html_class( $attrs['className'] );
		}

		// Theme fontSize and color class support.
		if ( ! empty( $attrs['fontSize'] ) ) {
			$css_class .= ' has-' . sanitize_html_class( $attrs['fontSize'] ) . '-font-size';
		}
		if ( ! empty( $attrs['textColor'] ) ) {
			$css_class .= ' has-' . sanitize_html_class( $attrs['textColor'] ) . '-color';
		}

		$style = '';
		if ( isset( $attrs['style'] ) && is_array( $attrs['style'] ) ) {
			$style_parts = array();

			if ( ! empty( $attrs['style']['typography']['fontSize'] ) ) {
				$style_parts[] = 'font-size: ' . esc_attr( $attrs['style']['typography']['fontSize'] );
			}

			if ( ! empty( $attrs['style']['color']['text'] ) ) {
				$style_parts[] = 'color: ' . esc_attr( $attrs['style']['color']['text'] );
			}

			if ( ! empty( $attrs['style']['elements']['link']['color']['text'] ) ) {
				$style_parts[] = '--wp--style--color--link: ' . esc_attr( $attrs['style']['elements']['link']['color']['text'] );
			}

			if ( ! empty( $style_parts ) ) {
				$style = ' style="' . esc_attr( implode( '; ', $style_parts ) ) . '"';
			}
		}

		return sprintf(
			'<div class="%1$s"%2$s>%3$s</div>',
			esc_attr( trim( $css_class ) ),
			$style,
			$content
		);
	}

	/**
	 * Get default block-based event template.
	 *
	 * @return string HTML output.
	 */
	public static function get_default_template() {
		$template_path = eventkoi_locate_template( 'event.php' );
		$content       = '';

		// No eventkoi/event.php in the theme: people also copy these.
		if ( EVENTKOI_PLUGIN_DIR . 'templates/parts/event.php' === $template_path ) {
			$content = eventkoi_get_theme_layout( array( 'templates/parts/event.php', 'templates/single-event.php', 'single-event.php' ) );

			// That file is made for block themes and lacks the class our classic spacing needs.
			$content = str_replace( 'class="wp-block-group eventkoi-front"', 'class="wp-block-group eventkoi-front eventkoi-legacy"', $content );
		}

		if ( '' === $content ) {
			ob_start();
			include $template_path;
			$content = ob_get_clean();
		}

		return apply_filters( 'eventkoi_get_default_template', $content );
	}
}
