<?php
/**
 * Element trees for the ready-made Elementor templates.
 *
 * Each layout mirrors the matching block template (single event, event
 * series, calendar page) using only widgets Elementor free renders: the
 * EventKoi Event and Calendar widgets plus core buttons. Layouts are built
 * with flex containers when the site has them and with sections and columns
 * otherwise, so the imported template opens natively in either editor mode.
 *
 * @package EventKoi
 */

namespace EventKoi\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Elementor_Layouts.
 */
class Elementor_Layouts {

	/**
	 * Whether to emit flex containers instead of sections and columns.
	 *
	 * @var bool
	 */
	private $containers;

	/**
	 * Constructor.
	 *
	 * @param bool $containers Emit flex containers.
	 */
	public function __construct( $containers = true ) {
		$this->containers = (bool) $containers;
	}

	/**
	 * Whether Elementor renders flex containers on this site.
	 *
	 * @return bool
	 */
	public static function site_uses_containers() {
		if ( ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance->experiments ) ) {
			return true;
		}

		return (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' );
	}

	/**
	 * Build the element tree for a template key.
	 *
	 * @param string $key Template key: event, series or calendar.
	 * @return array Element tree, or an empty array for an unknown key.
	 */
	public function build( $key ) {
		switch ( $key ) {
			case 'event':
				return $this->event();
			case 'series':
				return $this->series();
			case 'calendar':
				return $this->calendar();
		}

		return array();
	}

	/**
	 * Single event page.
	 *
	 * @return array
	 */
	private function event() {
		return array(
			$this->page(
				array(
					$this->row(
						array(
							$this->column(
								65,
								array(
									$this->event_data(
										array(
											array( 'event_calendar_link', __( '← See all events in', 'eventkoi-lite' ) ),
											'event_title',
										),
										array(
											'event_title_typography_typography' => 'custom',
											'event_title_typography_font_size'  => $this->size( 36 ),
											'event_title_typography_font_weight' => '600',
											'event_title_typography_line_height' => $this->size( 1.2, 'em' ),
										)
									),
								)
							),
							$this->column( 35, $this->action_buttons( 'right' ), 'right' ),
						),
						false,
						16
					),
					$this->row(
						array(
							$this->column(
								65,
								array(
									$this->event_data(
										array( 'event_image', 'event_details', 'event_custom_fields_with_name' ),
										// A gap under the image, as in the block template,
										// so the description does not touch it.
										array( 'event_image_margin' => $this->dimensions( 0, 0, 20, 0 ) )
									),
								)
							),
							$this->column(
								35,
								array(
									$this->event_data(
										array( 'event_datetime_with_summary', 'event_timezone', 'event_location' ),
										array_merge(
											$this->info_box(),
											array(
												'event_timezone_color'  => '#999999',
												// 30px above the location, as in the block template.
												'event_location_margin' => $this->dimensions( 30, 0, 0, 0 ),
											),
											// A container column spaces the two boxes with its
											// gap; in a classic column this adds to Elementor's
											// 20px between widgets.
											$this->containers ? array() : array( '_margin' => $this->dimensions( 0, 0, 10, 0 ) )
										)
									),
									$this->event_data( array( 'event_ticket_rsvp', 'event_gmap' ) ),
								),
								'',
								true
							),
						),
						false,
						0,
						true
					),
				)
			),
		);
	}

	/**
	 * Recurring event series page.
	 *
	 * @return array
	 */
	private function series() {
		return array(
			$this->page(
				array(
					$this->event_data(
						array(
							array( 'event_calendar_link', __( '← See all events in', 'eventkoi-lite' ) ),
							array( 'event_title', __( 'Series:', 'eventkoi-lite' ) ),
							array( 'event_datetime', __( 'Starts on', 'eventkoi-lite' ) ),
							array( 'event_rulesummary', __( 'Runs', 'eventkoi-lite' ) ),
						),
						array(
							'event_title_typography_typography' => 'custom',
							'event_title_typography_font_size'  => $this->size( 32 ),
							'event_title_typography_font_weight' => '600',
							'event_title_typography_line_height' => $this->size( 1.2, 'em' ),
						)
					),
					$this->row( $this->action_buttons( 'left' ), true ),
					$this->event_data( array( 'event_details', 'event_series_dates' ) ),
				)
			),
		);
	}

	/**
	 * Calendar page.
	 *
	 * @return array
	 */
	private function calendar() {
		return array(
			$this->page(
				array(
					$this->widget(
						'eventkoi-calendar',
						array(
							'calendars'     => 'current',
							'timeframe'     => 'month',
							'show_timezone' => 'yes',
						)
					),
				)
			),
		);
	}

	/**
	 * The Add to calendar and Share buttons the block templates carry.
	 *
	 * @param string $align Button alignment.
	 * @return array
	 */
	private function action_buttons( $align ) {
		$add = $this->button( __( '+ Add to calendar', 'eventkoi-lite' ), '#add-to-cal', $align );

		// A container row spaces them with its gap; side by side in a classic
		// column they would touch.
		if ( ! $this->containers ) {
			$add['settings']['_margin'] = $this->dimensions( 0, 10, 0, 0 );
		}

		return array(
			$add,
			$this->button( __( 'Share', 'eventkoi-lite' ), '#event-share', $align, 'fas fa-share-alt' ),
		);
	}

	/**
	 * Outer wrapper: constrained to 1100px and carrying the eventkoi-front
	 * class so the frontend styles scope to it like the block template.
	 *
	 * @param array $children Child elements.
	 * @return array
	 */
	private function page( array $children ) {
		if ( $this->containers ) {
			return $this->element(
				'container',
				array(
					'content_width'  => 'boxed',
					'boxed_width'    => $this->size( 1100 ),
					'flex_direction' => 'column',
					'flex_gap'       => $this->gap( 30 ),
					'padding'        => $this->dimensions( 40, 30, 40, 30 ),
					'css_classes'    => 'eventkoi-front',
				),
				$children
			);
		}

		// Classic inner sections sit flush against each other; the page
		// container spaces them 30px apart, so they get that as a margin.
		$last = count( $children ) - 1;
		foreach ( array_values( $children ) as $index => $child ) {
			if ( $index < $last && 'section' === ( $child['elType'] ?? '' ) ) {
				$children[ $index ]['settings']['margin'] = $this->dimensions( 0, 0, 30, 0 );
			}
		}

		return $this->element(
			'section',
			array(
				'layout'        => 'boxed',
				'content_width' => $this->size( 1100 ),
				'gap'           => 'no',
				'padding'       => $this->dimensions( 40, 30, 40, 30 ),
				'css_classes'   => 'eventkoi-front',
			),
			array(
				$this->element(
					'column',
					array(
						'_column_size' => 100,
						'_inline_size' => null,
					),
					$children
				),
			)
		);
	}

	/**
	 * A horizontal row of columns.
	 *
	 * @param array $children  Columns, or widgets when $bare is true.
	 * @param bool  $bare      Children are widgets that share one row.
	 * @param int   $phone_gap Gap between stacked columns on phones, when
	 *                         it differs from the 30px between them.
	 * @param bool  $reverse   Whether the second column comes first on phones.
	 * @return array
	 */
	private function row( array $children, $bare = false, $phone_gap = 0, $reverse = false ) {
		if ( $this->containers ) {
			$settings = array(
				'content_width'         => 'full',
				'flex_direction'        => 'row',
				// Widgets sharing a row, like the buttons, stay side by
				// side on phones and wrap when they run out of room.
				'flex_direction_mobile' => $bare ? 'row' : 'column',
				'flex_gap'              => $this->gap( $bare ? 10 : 30 ),
				'flex_wrap'             => $bare ? 'wrap' : 'nowrap',
				'flex_align_items'      => $bare ? 'center' : 'flex-start',
			);

			// No padding, so everything lines up with the title above.
			$settings['padding'] = $this->dimensions( 0, 0, 0, 0 );

			if ( $phone_gap ) {
				$settings['flex_gap_mobile'] = $this->gap( $phone_gap );
			}

			return $this->element( 'container', $settings, $children, true );
		}

		if ( $bare ) {
			// Widgets side by side, as in the block template: inline in one
			// column, not one column each.
			$children = array( $this->column( 100, $children, 'left' ) );
		} elseif ( 2 === count( $children ) ) {
			$children = $this->with_column_gap( $children, $phone_gap ? $phone_gap : 30, $reverse );
		}

		$settings = array(
			'layout' => 'full_width',
			'gap'    => 'no',
		);

		if ( $reverse ) {
			$settings['reverse_order_mobile'] = 'reverse-mobile';
		}

		return $this->element( 'section', $settings, $children, true );
	}

	/**
	 * The block template's 30px between two classic columns. Elementor's
	 * column gaps pad both sides of every column, which moved the content
	 * in from the edges, so the gap is padding on the first column alone,
	 * widened by that padding so the content keeps the block template's
	 * widths. On phones, where the columns stack, it goes under it.
	 *
	 * @param array $columns Two columns.
	 * @param int   $phone   Gap between them on phones.
	 * @param bool  $reverse Whether the second column comes first on phones.
	 * @return array
	 */
	private function with_column_gap( array $columns, $phone = 30, $reverse = false ) {
		$first = (float) ( $columns[0]['settings']['_inline_size'] ?? 50 );
		$width = round( ( 1070 * $first / 100 + 30 ) / 11, 2 );

		$columns[0]['settings']['_inline_size']   = $width;
		$columns[0]['settings']['_column_size']   = self::standard_column_size( $width );
		$columns[0]['settings']['padding']        = $this->dimensions( 0, 30, 0, 0 );
		$columns[0]['settings']['padding_mobile'] = $reverse ? $this->dimensions( $phone, 0, 0, 0 ) : $this->dimensions( 0, 0, $phone, 0 );
		$columns[1]['settings']['_inline_size']   = round( 100 - $width, 2 );
		$columns[1]['settings']['_column_size']   = self::standard_column_size( 100 - $width );

		return $columns;
	}

	/**
	 * One column of a row.
	 *
	 * @param int    $width    Width in percent.
	 * @param array  $children Widgets.
	 * @param string $inline   left or right to lay the widgets out side by
	 *                         side with that alignment, as the block template
	 *                         does with its buttons. Empty stacks them.
	 * @param bool   $first_on_phones Whether it comes first when the row
	 *                                stacks on phones.
	 * @return array
	 */
	private function column( $width, array $children, $inline = '', $first_on_phones = false ) {
		$justify = 'right' === $inline ? 'flex-end' : 'flex-start';

		if ( $this->containers ) {
			$settings = array(
				'content_width'  => 'full',
				'width'          => $this->size( $width, '%' ),
				'width_mobile'   => $this->size( 100, '%' ),
				'flex_direction' => 'column',
				'flex_gap'       => $this->gap( 30 ),
				// A wrapping column sizes its widgets at a narrower width
				// first and keeps that height, which left a gap under the
				// ticket box on phones.
				'flex_wrap'      => 'nowrap',
				// Elementor pads containers 10px by default, which put the
				// content 20px in from where the block template has it.
				'padding'        => $this->dimensions( 0, 0, 0, 0 ),
			);

			if ( '' !== $inline ) {
				$settings = array_merge(
					$settings,
					array(
						// So the frontend styles can split the row between
						// the buttons on phones.
						'css_classes'                 => self::actions_class( $inline ),
						'flex_direction'              => 'row',
						'flex_wrap'                   => 'wrap',
						'flex_gap'                    => $this->gap( 10 ),
						'flex_justify_content'        => $justify,
						'flex_justify_content_mobile' => 'flex-start',
						'flex_align_items'            => 'flex-start',
					)
				);
			}

			if ( $first_on_phones ) {
				$settings['_flex_order_mobile'] = 'start';
			}

			return $this->element( 'container', $settings, $children, true );
		}

		// Elementor only ships CSS for its standard column sizes, so the
		// nearest one is the fallback and the exact width goes on
		// _inline_size, which Elementor writes out as the column's own CSS.
		$settings = array(
			'_column_size' => self::standard_column_size( $width ),
			'_inline_size' => 100 === (int) $width ? null : (int) $width,
		);

		if ( '' !== $inline ) {
			$settings['align']        = $justify;
			$settings['align_mobile'] = 'flex-start';
			$settings['css_classes']  = self::actions_class( $inline );
		}

		return $this->element( 'column', $settings, $children );
	}

	/**
	 * Class of a column holding the Add to calendar and Share buttons. In
	 * the event header, where they sit on the right, they also split the row
	 * in halves on phones, as the block template does.
	 *
	 * @param string $inline left or right.
	 * @return string
	 */
	private static function actions_class( $inline ) {
		return 'right' === $inline ? 'eventkoi-actions eventkoi-actions--split' : 'eventkoi-actions';
	}

	/**
	 * The standard Elementor column size closest to a width.
	 *
	 * @param int $width Width in percent.
	 * @return int
	 */
	private static function standard_column_size( $width ) {
		$closest = 100;

		foreach ( array( 10, 11, 12, 14, 16, 20, 25, 30, 33, 40, 50, 60, 66, 70, 75, 80, 83, 90, 100 ) as $size ) {
			if ( abs( $size - $width ) < abs( $closest - $width ) ) {
				$closest = $size;
			}
		}

		return $closest;
	}

	/**
	 * An EventKoi Event widget showing the given data types for the current event.
	 *
	 * @param array $types    Data type keys in display order; an entry may be
	 *                        array( key, label ) to print text before the value.
	 * @param array $settings Extra widget settings (style controls).
	 * @return array
	 */
	private function event_data( array $types, array $settings = array() ) {
		$items = array();

		foreach ( $types as $type ) {
			$label = '';
			if ( is_array( $type ) ) {
				list( $type, $label ) = $type;
			}

			$items[] = array(
				'_id'       => self::id(),
				'data_type' => $type,
				'label'     => $label,
				'show'      => 'yes',
			);
		}

		return $this->widget(
			'eventkoi-event',
			array_merge(
				array(
					'event_id'         => '0',
					'event_data_items' => $items,
				),
				$settings
			)
		);
	}

	/**
	 * Style controls that draw the date and location box of the block template.
	 *
	 * @return array
	 */
	private function info_box() {
		return array(
			'_background_background' => 'classic',
			'_background_color'      => '#f3f3f3',
			'_border_border'         => 'solid',
			'_border_width'          => $this->dimensions( 1, 1, 1, 1 ),
			'_border_color'          => '#eeeeee',
			'_border_radius'         => $this->dimensions( 10, 10, 10, 10 ),
			'_padding'               => $this->dimensions( 30, 30, 30, 30 ),
		);
	}

	/**
	 * A core button styled like the outline buttons of the block template.
	 *
	 * @param string $text  Button text.
	 * @param string $url   Link URL.
	 * @param string $align left or right.
	 * @param string $icon  Optional Font Awesome class.
	 * @return array
	 */
	private function button( $text, $url, $align, $icon = '' ) {
		$settings = array(
			'text'                               => $text,
			'link'                               => array(
				'url'               => $url,
				'is_external'       => '',
				'nofollow'          => '',
				'custom_attributes' => '',
			),
			'size'                               => 'sm',
			'align'                              => $align,
			'button_text_color'                  => '#2d2d2d',
			'background_background'              => 'classic',
			'background_color'                   => '#ffffff',
			'hover_color'                        => '#2d2d2d',
			'button_background_hover_background' => 'classic',
			'button_background_hover_color'      => '#f3f3f3',
			'button_hover_border_color'          => '#dcdcdc',
			'border_border'                      => 'solid',
			'border_width'                       => $this->dimensions( 1, 1, 1, 1 ),
			'border_color'                       => '#dcdcdc',
			'border_radius'                      => $this->dimensions( 10, 10, 10, 10 ),
			'text_padding'                       => $this->dimensions( 10, 20, 10, 20 ),
			// The size the block template's buttons use.
			'typography_typography'              => 'custom',
			'typography_font_size'               => $this->size( 14 ),
		);

		// Narrower on phones in the event header, where each button has half
		// the row.
		if ( 'right' === $align ) {
			$settings['text_padding_mobile'] = $this->dimensions( 10, 10, 10, 10 );
		}

		// The button is an inline item, not a full-width block, so a pair of
		// them sits side by side in a flex row and in a classic column.
		$settings['_element_width'] = 'auto';
		$settings['align_mobile']   = 'left';

		if ( '' !== $icon ) {
			$settings['selected_icon'] = array(
				'value'   => $icon,
				'library' => 'fa-solid',
			);
			$settings['icon_align']    = 'left';
		}

		return $this->widget( 'button', $settings );
	}

	/**
	 * A widget node.
	 *
	 * @param string $type     Widget type.
	 * @param array  $settings Widget settings.
	 * @return array
	 */
	private function widget( $type, array $settings ) {
		return array(
			'id'         => self::id(),
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $settings,
			'elements'   => array(),
			'isInner'    => false,
		);
	}

	/**
	 * A structural node.
	 *
	 * @param string $type     section, column or container.
	 * @param array  $settings Element settings.
	 * @param array  $children Child elements.
	 * @param bool   $inner    Whether the node is nested inside another of its kind.
	 * @return array
	 */
	private function element( $type, array $settings, array $children, $inner = false ) {
		return array(
			'id'       => self::id(),
			'elType'   => $type,
			'settings' => $settings,
			'elements' => array_values( $children ),
			'isInner'  => (bool) $inner,
		);
	}

	/**
	 * A sized value.
	 *
	 * @param int|float $size Size.
	 * @param string    $unit Unit.
	 * @return array
	 */
	private function size( $size, $unit = 'px' ) {
		return array(
			'unit'  => $unit,
			'size'  => $size,
			'sizes' => array(),
		);
	}

	/**
	 * A flex gap.
	 *
	 * @param int $gap Gap in pixels.
	 * @return array
	 */
	private function gap( $gap ) {
		return array(
			'column'   => (string) $gap,
			'row'      => (string) $gap,
			'isLinked' => true,
			'unit'     => 'px',
			'size'     => $gap,
		);
	}

	/**
	 * A four-sided dimension.
	 *
	 * @param int $top    Top.
	 * @param int $right  Right.
	 * @param int $bottom Bottom.
	 * @param int $left   Left.
	 * @return array
	 */
	private function dimensions( $top, $right, $bottom, $left ) {
		return array(
			'unit'     => 'px',
			'top'      => (string) $top,
			'right'    => (string) $right,
			'bottom'   => (string) $bottom,
			'left'     => (string) $left,
			'isLinked' => ( $top === $right && $right === $bottom && $bottom === $left ),
		);
	}

	/**
	 * A fresh element id in Elementor's own format.
	 *
	 * @return string
	 */
	public static function id() {
		return substr( md5( wp_generate_uuid4() ), 0, 7 );
	}
}
