<?php
/**
 * Elementor Calendar Widget.
 *
 * @package    EventKoi
 * @subpackage EventKoi\Core\Elementor
 */

namespace EventKoi\Core\Elementor;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor widget that renders the EventKoi calendar.
 */
class Calendar_Widget extends Widget_Base {

	/**
	 * Widget slug.
	 */
	public function get_name() {
		return 'eventkoi-calendar';
	}

	/**
	 * Widget label shown in Elementor.
	 */
	public function get_title() {
		return __( 'EventKoi Calendar', 'eventkoi-lite' );
	}

	/**
	 * Widget icon.
	 */
	public function get_icon() {
		return 'eicon-calendar';
	}

	/**
	 * Widget keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'event', 'calendar', 'schedule', 'eventkoi' );
	}

	/**
	 * Categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'eventkoi' );
	}

	/**
	 * Frontend asset dependencies.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'eventkoi-frontend' );
	}

	/**
	 * Register widget controls.
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_display',
			array(
				'label' => __( 'Calendar Options', 'eventkoi-lite' ),
			)
		);

		$this->add_control(
			'calendars',
			array(
				'label'       => __( 'Select Calendar', 'eventkoi-lite' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $this->get_calendar_options(),
				'multiple'    => false,
				'label_block' => true,
				'default'     => array(),
				'description' => __( 'Leave empty to use the default calendar.', 'eventkoi-lite' ),
			)
		);

		$this->add_control(
			'timeframe',
			array(
				'label'   => __( 'Timeframe defaults to', 'eventkoi-lite' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'month',
				'options' => array(
					'month' => __( 'Month', 'eventkoi-lite' ),
					'week'  => __( 'Week', 'eventkoi-lite' ),
					'list'  => __( 'List', 'eventkoi-lite' ),
				),
			)
		);

		foreach ( array(
			'show_month_view' => __( 'Show Month view', 'eventkoi-lite' ),
			'show_week_view'  => __( 'Show Week view', 'eventkoi-lite' ),
			'show_list_view'  => __( 'Show List view', 'eventkoi-lite' ),
		) as $view_control => $view_label ) {
			$this->add_control(
				$view_control,
				array(
					'label'        => $view_label,
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => __( 'Yes', 'eventkoi-lite' ),
					'label_off'    => __( 'No', 'eventkoi-lite' ),
					'return_value' => 'yes',
					'default'      => 'yes',
				)
			);
		}

		$this->add_control(
			'show_timezone',
			array(
				'label'        => __( 'Show timezone', 'eventkoi-lite' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'eventkoi-lite' ),
				'label_off'    => __( 'No', 'eventkoi-lite' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Show the timezone label above the calendar.', 'eventkoi-lite' ),
			)
		);

		$this->add_control(
			'default_month',
			array(
				'label'       => __( 'Default month to display', 'eventkoi-lite' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'current',
				'options'     => $this->get_month_options(),
				'description' => __( 'Choose a fixed month or use the current month.', 'eventkoi-lite' ),
			)
		);

		$this->add_control(
			'default_year',
			array(
				'label'       => __( 'Default year to display', 'eventkoi-lite' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => '',
				'placeholder' => wp_date( 'Y' ),
				'description' => __( 'Leave empty to follow the current year or enter a four-digit year (e.g. 2025).', 'eventkoi-lite' ),
			)
		);

		$this->add_control(
			'week_starts_on',
			array(
				'label'   => __( 'Week starts on', 'eventkoi-lite' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'monday',
				'options' => $this->get_weekday_options(),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'colors_section',
			array(
				'label' => __( 'Colors', 'eventkoi-lite' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		foreach ( self::color_controls() as $control_id => $label ) {
			$control = array(
				'label' => $label,
				'type'  => Controls_Manager::COLOR,
				'alpha' => false,
			);

			// The calendar is transparent on its own, so inside a coloured
			// container it would read as that colour. Start it white, the
			// way it looks on a plain page; clearing the picker makes it
			// transparent again.
			if ( 'calendar_background_color' === $control_id ) {
				$control['default'] = '#ffffff';
			}

			$this->add_control( $control_id, $control );
		}

		$this->end_controls_section();

		$this->start_controls_section(
			'style_section',
			array(
				'label' => __( "Day's Labels", 'eventkoi-lite' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'label'    => __( 'Typography', 'eventkoi-lite' ),
				'name'     => 'table_header_label',
				'selector' => '{{WRAPPER}} table.fc-scrollgrid .fc-col-header-cell span',
			)
		);

		$this->start_controls_tabs(
			'table_header_label_tabs'
		);

		$this->start_controls_tab(
			'table_header_label_normal_tab',
			array(
				'label' => __( 'Normal', 'eventkoi-lite' ),
			)
		);

		$this->add_control(
			'table_header_label_color',
			array(
				'label'     => __( 'Color', 'eventkoi-lite' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} table.fc-scrollgrid .fc-col-header-cell span' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'table_header_label_bg_color',
			array(
				'label'     => __( 'Background Color', 'eventkoi-lite' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} table.fc-scrollgrid .fc-col-header-cell' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'table_header_label_hover_tab',
			array(
				'label' => __( 'Hover', 'eventkoi-lite' ),
			)
		);

		$this->add_control(
			'table_header_label_hover_color',
			array(
				'label'     => __( 'Color', 'eventkoi-lite' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} table.fc-scrollgrid .fc-col-header-cell:hover span' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'table_header_label_hover_bg_color',
			array(
				'label'     => __( 'Background Color', 'eventkoi-lite' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} table.fc-scrollgrid .fc-col-header-cell:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();

		$this->register_element_style_sections();
	}

	/**
	 * One Style section per calendar element, so each can be styled alone.
	 *
	 * @return void
	 */
	private function register_element_style_sections() {
		foreach ( self::style_elements() as $element_id => $element ) {
			$this->start_controls_section(
				'ek_style_' . $element_id,
				array(
					'label' => $element['label'],
					'tab'   => Controls_Manager::TAB_STYLE,
				)
			);

			if ( ! empty( $element['typography'] ) ) {
				$this->add_group_control(
					\Elementor\Group_Control_Typography::get_type(),
					array(
						'label'          => __( 'Typography', 'eventkoi-lite' ),
						'name'           => 'ek_' . $element_id . '_typography',
						'selector'       => self::typography_selector( $element['typography'] ),
						// The calendar's own text sizes are fixed, so these are
						// written by the widget and need a fresh render.
						'fields_options' => array_fill_keys(
							array_merge( array( 'typography' ), array_keys( self::typography_fields() ) ),
							array( 'render_type' => 'template' )
						),
					)
				);
			}

			if ( ! empty( $element['radius'] ) ) {
				$this->add_control(
					'ek_' . $element_id . '_radius',
					array(
						'label'      => __( 'Corner radius', 'eventkoi-lite' ),
						'type'       => Controls_Manager::SLIDER,
						'size_units' => array( 'px' ),
						'range'      => array(
							'px' => array(
								'min' => 0,
								'max' => 60,
							),
						),
					)
				);
			}

			$has_hover = ! empty( $element['hover'] );

			if ( $has_hover ) {
				$this->start_controls_tabs( 'ek_' . $element_id . '_tabs' );
				$this->start_controls_tab( 'ek_' . $element_id . '_tab_normal', array( 'label' => __( 'Normal', 'eventkoi-lite' ) ) );
			}

			$this->add_element_color_controls( $element_id, $element['normal'] ?? array() );

			if ( $has_hover ) {
				$this->end_controls_tab();
				$this->start_controls_tab( 'ek_' . $element_id . '_tab_hover', array( 'label' => __( 'Hover', 'eventkoi-lite' ) ) );
				$this->add_element_color_controls( $element_id, $element['hover'] );
				$this->end_controls_tab();
				$this->end_controls_tabs();
			}

			foreach ( $element['states'] ?? array() as $state_id => $state ) {
				$this->add_control(
					'ek_' . $element_id . '_' . $state_id . '_heading',
					array(
						'label'     => $state['label'],
						'type'      => Controls_Manager::HEADING,
						'separator' => 'before',
					)
				);
				$this->add_element_color_controls( $element_id, $state['colors'] );
			}

			$this->end_controls_section();
		}
	}

	/**
	 * Add the colour pickers of one element state.
	 *
	 * @param string $element_id Element key.
	 * @param array  $colors     Pickers keyed by control suffix.
	 * @return void
	 */
	private function add_element_color_controls( $element_id, array $colors ) {
		foreach ( $colors as $suffix => $color ) {
			$this->add_control(
				'ek_' . $element_id . '_' . $suffix,
				array(
					'label' => $color[0],
					'type'  => Controls_Manager::COLOR,
					'alpha' => false,
				)
			);
		}
	}

	/**
	 * Selector Elementor writes typography and radius rules to.
	 *
	 * @param string $selectors Comma separated selectors inside the calendar.
	 * @return string
	 */
	private static function typography_selector( $selectors ) {
		$out = array();

		foreach ( explode( ',', $selectors ) as $selector ) {
			$out[] = '{{WRAPPER}} .eventkoi-front ' . trim( $selector );
		}

		return implode( ', ', $out );
	}

	/**
	 * The calendar elements that get their own Style section.
	 *
	 * Each colour is array( label, CSS property, selectors ). Selectors are
	 * the classes the calendar prints on its elements.
	 *
	 * @return array<string, array>
	 */
	private static function style_elements() {
		$text       = __( 'Text Color', 'eventkoi-lite' );
		$background = __( 'Background Color', 'eventkoi-lite' );
		$border     = __( 'Border Color', 'eventkoi-lite' );

		$button = static function ( $label, $selector, $typography = true ) use ( $text, $background, $border ) {
			return array(
				'label'      => $label,
				'typography' => $typography ? $selector : '',
				'normal'     => array(
					'color'  => array( $text, 'color', $selector . ', ' . $selector . ' *' ),
					'bg'     => array( $background, 'background-color', $selector ),
					'border' => array( $border, 'border-color', $selector ),
				),
				'hover'      => array(
					'hover_color'  => array( $text, 'color', $selector . ':hover, ' . $selector . ':hover *' ),
					'hover_bg'     => array( $background, 'background-color', $selector . ':hover' ),
					'hover_border' => array( $border, 'border-color', $selector . ':hover' ),
				),
			);
		};

		$plain = static function ( $label, $selector ) use ( $text ) {
			return array(
				'label'      => $label,
				'typography' => $selector,
				'normal'     => array(
					'color' => array( $text, 'color', $selector . ', ' . $selector . ' *' ),
				),
			);
		};

		$day    = '.fc .eventkoi-calendar-day';
		$number = '.eventkoi-calendar-day-number';
		$event  = '.fc .eventkoi-calendar-event';

		return array(
			'nav'           => $button( __( 'Toolbar: Previous and next', 'eventkoi-lite' ), '.eventkoi-calendar-nav-button', false ),
			'period'        => $button( __( 'Toolbar: Month picker', 'eventkoi-lite' ), '.eventkoi-calendar-period' ),
			'today'         => $button( __( 'Toolbar: Today button', 'eventkoi-lite' ), '.eventkoi-calendar-today' ),
			'search'        => array(
				'label'      => __( 'Toolbar: Search box', 'eventkoi-lite' ),
				'typography' => '.eventkoi-calendar-search-input',
				'normal'     => array(
					'color'       => array( $text, 'color', '.eventkoi-calendar-search-input' ),
					'placeholder' => array( __( 'Placeholder Color', 'eventkoi-lite' ), 'color', '.eventkoi-calendar-search-input::placeholder' ),
					'bg'          => array( $background, 'background-color', '.eventkoi-calendar-search-input' ),
					'border'      => array( $border, 'border-color', '.eventkoi-calendar-search-input' ),
				),
			),
			'subscribe'     => $button( __( 'Toolbar: Subscribe button', 'eventkoi-lite' ), '.eventkoi-calendar-subscribe' ),
			'views'         => array(
				'label'      => __( 'Toolbar: View switcher', 'eventkoi-lite' ),
				'typography' => '.eventkoi-calendar-view',
				'normal'     => array(
					'color'  => array( $text, 'color', '.eventkoi-calendar-view:not([data-state="on"])' ),
					'bg'     => array( $background, 'background-color', '.eventkoi-calendar-views' ),
					'border' => array( $border, 'border-color', '.eventkoi-calendar-views' ),
				),
				'states'     => array(
					'active' => array(
						'label'  => __( 'Selected view', 'eventkoi-lite' ),
						'colors' => array(
							'active_color' => array( $text, 'color', '.eventkoi-calendar-view[data-state="on"]' ),
							'active_bg'    => array( $background, 'background-color', '.eventkoi-calendar-view[data-state="on"]' ),
						),
					),
				),
			),
			'timezone'      => array(
				'label'      => __( 'Timezone', 'eventkoi-lite' ),
				'typography' => '.eventkoi-calendar-timezone',
				'normal'     => array(
					'color' => array( $text, 'color', '.eventkoi-calendar-timezone' ),
				),
				'hover'      => array(
					'hover_color' => array( $text, 'color', '.eventkoi-calendar-timezone:hover' ),
				),
			),
			'day'           => array(
				'label'  => __( 'Grid: Day cells', 'eventkoi-lite' ),
				'normal' => array(
					'bg'     => array( $background, 'background-color', $day . ':not(.ek-non-working-day):not(.eventkoi-calendar-day-today)' ),
					'border' => array( $border, 'border-color', $day . ', .fc .eventkoi-calendar-day-header, .fc .fc-scrollgrid' ),
				),
				'states' => array(
					'today'   => array(
						'label'  => __( 'Today', 'eventkoi-lite' ),
						'colors' => array(
							'today_bg' => array( $background, 'background-color', $day . '.eventkoi-calendar-day-today' ),
						),
					),
					'weekend' => array(
						'label'  => __( 'Non-working days', 'eventkoi-lite' ),
						'colors' => array(
							'weekend_bg' => array( $background, 'background-color', $day . '.ek-non-working-day:not(.eventkoi-calendar-day-today)' ),
						),
					),
				),
			),
			'day_number'    => array(
				'label'      => __( 'Grid: Day numbers', 'eventkoi-lite' ),
				'typography' => $number,
				'normal'     => array(
					'color' => array( $text, 'color', '.eventkoi-calendar-day:not(.eventkoi-calendar-day-today):not(.eventkoi-calendar-day-other) ' . $number ),
				),
				'states'     => array(
					'today' => array(
						'label'  => __( 'Today', 'eventkoi-lite' ),
						'colors' => array(
							'today_color' => array( $text, 'color', '.eventkoi-calendar-day-today ' . $number ),
							'today_bg'    => array( $background, 'background-color', '.eventkoi-calendar-day-today ' . $number ),
						),
					),
					'other' => array(
						'label'  => __( 'Other months', 'eventkoi-lite' ),
						'colors' => array(
							'other_color' => array( $text, 'color', '.eventkoi-calendar-day-other ' . $number ),
						),
					),
				),
			),
			'event'         => array(
				'label'      => __( 'Grid: Events', 'eventkoi-lite' ),
				'typography' => $event . ', ' . $event . ' .fc-event-main',
				'normal'     => array(
					'color' => array( __( 'Title Color', 'eventkoi-lite' ), 'color', $event . ', ' . $event . ' .fc-event-main, ' . $event . ' .eventkoi-calendar-event-title' ),
					'time'  => array( __( 'Time Color', 'eventkoi-lite' ), 'color', $event . ' .eventkoi-calendar-event-time' ),
					'bg'    => array( $background, 'background-color', $event ),
				),
				'hover'      => array(
					'hover_color' => array( __( 'Title Color', 'eventkoi-lite' ), 'color', $event . ':hover, ' . $event . ':hover .fc-event-main, ' . $event . ':hover .eventkoi-calendar-event-title' ),
					'hover_bg'    => array( $background, 'background-color', $event . ':hover' ),
				),
			),
			'more'          => $plain( __( 'Grid: More link', 'eventkoi-lite' ), '.fc .eventkoi-calendar-more' ),
			'slot'          => $plain( __( 'Grid: Week time labels', 'eventkoi-lite' ), '.fc .eventkoi-calendar-slot-label' ),
			'list_item'     => array(
				'label'  => __( 'List: Rows', 'eventkoi-lite' ),
				'normal' => array(
					'bg'     => array( $background, 'background-color', '.eventkoi-calendar-list-item' ),
					'border' => array( $border, 'border-color', '.eventkoi-calendar-list-item' ),
				),
			),
			'list_image'    => array(
				'label'  => __( 'List: Image', 'eventkoi-lite' ),
				'radius' => '.eventkoi-calendar-list-image, .eventkoi-calendar-list-image a, .eventkoi-calendar-list-image img, .eventkoi-calendar-list-image div',
			),
			'list_calendar' => $plain( __( 'List: Calendar name', 'eventkoi-lite' ), '.eventkoi-calendar-list-calendar' ),
			'list_title'    => array(
				'label'      => __( 'List: Title', 'eventkoi-lite' ),
				'typography' => '.eventkoi-calendar-list-title, .eventkoi-calendar-list-title a',
				'normal'     => array(
					'color' => array( $text, 'color', '.eventkoi-calendar-list-title, .eventkoi-calendar-list-title a' ),
				),
				'hover'      => array(
					'hover_color' => array( $text, 'color', '.eventkoi-calendar-list-title a:hover' ),
				),
			),
			'list_summary'  => $plain( __( 'List: Summary', 'eventkoi-lite' ), '.eventkoi-calendar-list-summary' ),
			'list_location' => $plain( __( 'List: Location', 'eventkoi-lite' ), '.eventkoi-calendar-list-location' ),
			'list_date'     => $plain( __( 'List: Date', 'eventkoi-lite' ), '.eventkoi-calendar-list-date' ),
		);
	}

	/**
	 * Every per-element colour picker: control id => array( property, selectors ).
	 *
	 * @return array<string, array>
	 */
	private static function element_colors() {
		$colors = array();

		foreach ( self::style_elements() as $element_id => $element ) {
			$groups = array( $element['normal'] ?? array(), $element['hover'] ?? array() );

			foreach ( $element['states'] ?? array() as $state ) {
				$groups[] = $state['colors'];
			}

			foreach ( $groups as $group ) {
				foreach ( $group as $suffix => $color ) {
					$colors[ 'ek_' . $element_id . '_' . $suffix ] = array( $color[1], $color[2] );
				}
			}
		}

		return $colors;
	}

	/**
	 * Rules for the per-element colour pickers.
	 *
	 * The calendar stylesheet fixes many of its colours, and the widget's
	 * general Text and Buttons colours are written against the wrapper id.
	 * A single element's own colour has to win over both, so its rule names
	 * the wrapper id twice.
	 *
	 * @param string $wrapper_id Id of the widget wrapper.
	 * @param array  $settings   Widget settings.
	 * @return string CSS, or an empty string when no element colour is set.
	 */
	private static function element_css( $wrapper_id, array $settings ) {
		$id   = '#' . sanitize_html_class( $wrapper_id );
		$root = $id . $id . ' .eventkoi-front ';
		$css  = '';

		foreach ( self::element_colors() as $control_id => $color ) {
			$value = sanitize_hex_color( (string) ( $settings[ $control_id ] ?? '' ) );

			if ( ! $value ) {
				continue;
			}

			$selectors = array();
			foreach ( explode( ',', $color[1] ) as $selector ) {
				$selectors[] = $root . trim( $selector );
			}

			$css .= implode( ',', $selectors ) . '{' . $color[0] . ':' . $value . '!important}';
		}

		foreach ( self::style_elements() as $element_id => $element ) {
			if ( ! empty( $element['typography'] ) ) {
				$css .= self::typography_css( $root, $element['typography'], 'ek_' . $element_id . '_typography', $settings );
			}

			if ( ! empty( $element['radius'] ) ) {
				$radius = self::css_size( $settings[ 'ek_' . $element_id . '_radius' ] ?? null );
				if ( '' !== $radius ) {
					$css .= self::prefix_selectors( $root, $element['radius'] ) . '{border-radius:' . $radius . '!important}';
				}
			}
		}

		return $css;
	}

	/**
	 * Typography fields the widget writes: field => CSS property.
	 *
	 * @return array<string, string>
	 */
	private static function typography_fields() {
		return array(
			'font_family'     => 'font-family',
			'font_size'       => 'font-size',
			'font_weight'     => 'font-weight',
			'text_transform'  => 'text-transform',
			'font_style'      => 'font-style',
			'text_decoration' => 'text-decoration',
			'line_height'     => 'line-height',
			'letter_spacing'  => 'letter-spacing',
			'word_spacing'    => 'word-spacing',
		);
	}

	/**
	 * Put the calendar root in front of each selector of a list.
	 *
	 * @param string $root      Root selector, with a trailing space.
	 * @param string $selectors Comma separated selectors.
	 * @return string
	 */
	private static function prefix_selectors( $root, $selectors ) {
		$out = array();

		foreach ( explode( ',', $selectors ) as $selector ) {
			$out[] = $root . trim( $selector );
		}

		return implode( ',', $out );
	}

	/**
	 * A slider value as a CSS length.
	 *
	 * @param mixed $value Slider value: size and unit.
	 * @return string Length such as 12px, or an empty string.
	 */
	private static function css_size( $value ) {
		if ( ! is_array( $value ) || ! isset( $value['size'] ) || '' === $value['size'] || ! is_numeric( $value['size'] ) ) {
			return '';
		}

		$unit = (string) ( $value['unit'] ?? 'px' );
		if ( ! in_array( $unit, array( 'px', 'em', 'rem', 'vw', 'vh', '%', '' ), true ) ) {
			$unit = 'px';
		}

		return ( 0 + $value['size'] ) . $unit;
	}

	/**
	 * Declarations for one set of typography values.
	 *
	 * @param array  $values Typography values keyed by field.
	 * @param string $suffix Device suffix, such as _tablet, or empty.
	 * @return string
	 */
	private static function typography_declarations( array $values, $suffix = '' ) {
		$out = '';

		foreach ( self::typography_fields() as $field => $property ) {
			$value = $values[ $field . $suffix ] ?? '';

			if ( is_array( $value ) ) {
				$value = self::css_size( $value );
			} elseif ( '' !== $suffix ) {
				// Only the sizes change per device.
				continue;
			} elseif ( 'font_family' === $field ) {
				$value = trim( (string) preg_replace( '/[^\p{L}\p{N} _-]/u', '', (string) $value ) );
				$value = '' !== $value ? '"' . $value . '",sans-serif' : '';
			} else {
				$value = (string) preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $value ) );
			}

			if ( '' !== $value ) {
				$out .= $property . ':' . $value . '!important;';
			}
		}

		return $out;
	}

	/**
	 * Rules for one element's Typography control.
	 *
	 * @param string $root      Root selector, with a trailing space.
	 * @param string $selectors Comma separated selectors of the element.
	 * @param string $prefix    Control name of the typography group.
	 * @param array  $settings  Widget settings.
	 * @return string
	 */
	private static function typography_css( $root, $selectors, $prefix, array $settings ) {
		$values = array();

		if ( ! empty( $settings['__ek_global_typography'][ $prefix ] ) ) {
			$values = (array) $settings['__ek_global_typography'][ $prefix ];
		} elseif ( 'custom' === ( $settings[ $prefix . '_typography' ] ?? '' ) ) {
			$length = strlen( $prefix ) + 1;
			foreach ( $settings as $key => $value ) {
				if ( 0 === strpos( (string) $key, $prefix . '_' ) ) {
					$values[ substr( (string) $key, $length ) ] = $value;
				}
			}
		}

		if ( empty( $values ) ) {
			return '';
		}

		$selector = self::prefix_selectors( $root, $selectors );
		$base     = self::typography_declarations( $values );
		$css      = '' !== $base ? $selector . '{' . $base . '}' : '';

		// The timezone label and its underline are drawn by ::before, so a
		// text decoration choice has to land there and not on the button.
		if ( '.eventkoi-calendar-timezone' === $selectors ) {
			$decoration = (string) preg_replace( '/[^a-z-]/', '', strtolower( (string) ( $values['text_decoration'] ?? '' ) ) );

			if ( '' !== $decoration ) {
				$css .= $selector . '{text-decoration:none!important;}' . $selector . '::before{text-decoration:' . $decoration . '!important;}';
			}
		}

		foreach ( self::breakpoints() as $name => $query ) {
			$device = self::typography_declarations( $values, '_' . $name );
			if ( '' !== $device ) {
				$css .= '@media(' . $query . '){' . $selector . '{' . $device . '}}';
			}
		}

		return $css;
	}

	/**
	 * Elementor's active breakpoints as media conditions, widest first.
	 *
	 * @return array<string, string> Device name => condition.
	 */
	private static function breakpoints() {
		if ( ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance->breakpoints ) ) {
			return array();
		}

		$max = array();
		$min = array();

		foreach ( \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints() as $name => $breakpoint ) {
			$value = absint( $breakpoint->get_value() );
			if ( 'min' === $breakpoint->get_direction() ) {
				$min[ sanitize_key( $name ) ] = 'min-width:' . $value . 'px';
			} else {
				$max[ $value ] = array( sanitize_key( $name ), 'max-width:' . $value . 'px' );
			}
		}

		krsort( $max );

		$out = $min;
		foreach ( $max as $entry ) {
			$out[ $entry[0] ] = $entry[1];
		}

		return $out;
	}

	/**
	 * Look up the site typography presets picked for the element controls.
	 *
	 * A preset is stored as a reference, like a global colour, so the render
	 * reads its values from the active kit.
	 *
	 * @param array $globals Global references keyed by control id.
	 * @return array<string, array> Typography values keyed by control name.
	 */
	private static function global_typography( array $globals ) {
		$found = array();

		if ( empty( $globals ) || ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance->kits_manager ) ) {
			return $found;
		}

		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit_for_frontend();
		if ( ! $kit || ! method_exists( $kit, 'get_settings_for_display' ) ) {
			return $found;
		}

		$presets = array();
		foreach ( array( 'system_typography', 'custom_typography' ) as $group ) {
			foreach ( (array) $kit->get_settings_for_display( $group ) as $item ) {
				$id = sanitize_key( (string) ( $item['_id'] ?? '' ) );
				if ( '' !== $id ) {
					$presets[ $id ] = $item;
				}
			}
		}

		foreach ( array_keys( self::style_elements() ) as $element_id ) {
			$prefix    = 'ek_' . $element_id . '_typography';
			$reference = (string) ( $globals[ $prefix . '_typography' ] ?? '' );

			if ( '' === $reference ) {
				continue;
			}

			parse_str( (string) wp_parse_url( $reference, PHP_URL_QUERY ), $parts );
			$preset_id = sanitize_key( (string) ( $parts['id'] ?? '' ) );

			if ( '' === $preset_id || empty( $presets[ $preset_id ] ) ) {
				continue;
			}

			$values = array();
			foreach ( $presets[ $preset_id ] as $key => $value ) {
				if ( 0 === strpos( (string) $key, 'typography_' ) ) {
					$values[ substr( (string) $key, 11 ) ] = $value;
				}
			}

			$found[ $prefix ] = $values;
		}

		return $found;
	}

	/**
	 * Render widget output.
	 */
	protected function render() {
		$settings = self::resolve_global_colors( $this->get_settings_for_display(), (array) $this->get_settings( '__globals__' ) );

		$settings['__ek_global_typography'] = self::global_typography( (array) $this->get_settings( '__globals__' ) );

		$selection = $settings['calendars'] ?? array();
		// "Current calendar" only means something on a calendar page; anywhere
		// else (a category archive, the editor) the default calendar is shown
		// instead of whatever term is queried.
		$current = $this->is_current_calendar_selection( $selection ) && is_tax( 'event_cal' );

		$args = array(
			'calendars'     => $current ? array() : $this->sanitize_calendar_selection( $selection ),
			'startday'      => $this->sanitize_week_start( $settings['week_starts_on'] ?? '' ),
			'timeframe'     => $this->sanitize_timeframe( $settings['timeframe'] ?? '' ),
			'views'         => $this->get_visible_views( $settings ),
			'default_month' => $this->normalize_default_month( $settings['default_month'] ?? 'current' ),
			'default_year'  => $this->normalize_default_year( $settings['default_year'] ?? '' ),
			'context'       => 'block',
		);

		$args['show_timezone'] = ( 'no' === ( $settings['show_timezone'] ?? 'yes' ) ) ? false : true;

		// The accent is the calendar's own colour (today marker, event chips),
		// so it rides the same argument the shortcode and block use.
		$accent = sanitize_hex_color( (string) ( $settings['calendar_accent_color'] ?? '' ) );
		if ( $accent ) {
			$args['color'] = $accent;
		}

		// With "Current calendar" the id is left to the page: on a calendar
		// archive the queried calendar wins, elsewhere the default one does.
		$calendar_id = $current
			? 0
			: \eventkoi_resolve_calendar_id( (int) get_option( 'eventkoi_default_event_cal', 0 ) );

		// A calendar page keeps that calendar's own display, timeframe, week
		// start and views, exactly as the built-in page does; the widget's
		// defaults would otherwise override them.
		$display = 'calendar';
		if ( $current ) {
			$display = '';
			unset( $args['startday'], $args['timeframe'], $args['views'] );
		}

		// The other colours feed the calendar's own design tokens. They are
		// set on a wrapper so every element inside picks them up, in the
		// editor preview and on the page alike.
		$style      = self::color_style( $settings );
		$wrapper_id = 'eventkoi-elementor-calendar-' . uniqid();
		$extra_css  = self::text_css( $wrapper_id, $settings ) . self::button_css( $wrapper_id, $settings ) . self::element_css( $wrapper_id, $settings );

		if ( '' !== $extra_css ) {
			// The grid's day numbers, headings and event titles, and the
			// toolbar buttons, carry fixed colours of their own, so the Text
			// and Buttons pickers need rules that reach them.
			echo '<style>' . $extra_css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from sanitized hex colours and a generated id.
		}

		echo '<div id="' . esc_attr( $wrapper_id ) . '" class="eventkoi-elementor-calendar"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';
		echo wp_kses_post(
			eventkoi_get_calendar_content( $calendar_id, $display, $args )
		);
		echo '</div>';
	}

	/**
	 * Swap Elementor global colour references for their current values.
	 *
	 * A colour picked from the site's global palette is stored as a
	 * reference under __globals__ and the plain setting stays empty, so the
	 * render has to look the colour up in the active kit.
	 *
	 * @param array $settings Widget settings.
	 * @param array $globals  Global references keyed by control id.
	 * @return array Settings with the referenced colours filled in.
	 */
	private static function resolve_global_colors( array $settings, array $globals ) {
		if ( empty( $globals ) ) {
			return $settings;
		}

		$palette = self::kit_colors();

		foreach ( array_merge( array_keys( self::color_controls() ), array_keys( self::element_colors() ) ) as $control_id ) {
			$reference = (string) ( $globals[ $control_id ] ?? '' );

			if ( '' === $reference || ! empty( $settings[ $control_id ] ) ) {
				continue;
			}

			$query = (string) wp_parse_url( $reference, PHP_URL_QUERY );
			parse_str( $query, $parts );
			$color_id = sanitize_key( (string) ( $parts['id'] ?? '' ) );

			if ( '' !== $color_id && isset( $palette[ $color_id ] ) ) {
				$settings[ $control_id ] = $palette[ $color_id ];
			}
		}

		return $settings;
	}

	/**
	 * The active kit's global colours, keyed by their id.
	 *
	 * @return array<string, string> Hex colours.
	 */
	private static function kit_colors() {
		if ( ! class_exists( '\Elementor\Plugin' ) || empty( \Elementor\Plugin::$instance->kits_manager ) ) {
			return array();
		}

		$kit = \Elementor\Plugin::$instance->kits_manager->get_active_kit_for_frontend();
		if ( ! $kit || ! method_exists( $kit, 'get_settings_for_display' ) ) {
			return array();
		}

		$colors = array();

		foreach ( array( 'system_colors', 'custom_colors' ) as $group ) {
			foreach ( (array) $kit->get_settings_for_display( $group ) as $item ) {
				$id  = sanitize_key( (string) ( $item['_id'] ?? '' ) );
				$hex = sanitize_hex_color( (string) ( $item['color'] ?? '' ) );

				if ( '' !== $id && $hex ) {
					$colors[ $id ] = $hex;
				}
			}
		}

		return $colors;
	}

	/**
	 * Rules that paint the calendar grid's own text with the Text colour.
	 *
	 * Day headings, day numbers, event titles and the search box have fixed
	 * colours in the calendar stylesheet, so the Text token alone does not
	 * reach them. Today's number (white on the accent) and the muted numbers
	 * of other months are left alone.
	 *
	 * @param string $wrapper_id Id of the widget wrapper.
	 * @param array  $settings   Widget settings.
	 * @return string CSS, or an empty string when Text is not set.
	 */
	private static function text_css( $wrapper_id, array $settings ) {
		$text = sanitize_hex_color( (string) ( $settings['calendar_text_color'] ?? '' ) );

		if ( ! $text ) {
			return '';
		}

		$root      = '#' . sanitize_html_class( $wrapper_id ) . ' .eventkoi-front ';
		$selectors = array(
			$root . '.fc .fc-col-header-cell-cushion',
			$root . '.fc .fc-daygrid-day:not(.fc-day-other):not(.fc-day-today) .fc-daygrid-day-number',
			$root . '.fc .fc-daygrid-event',
			$root . '.fc .fc-event-title',
			$root . '.fc .fc-list-event-title a',
			$root . 'input[type="search"]',
		);

		return implode( ',', $selectors ) . '{color:' . $text . '!important}';
	}

	/**
	 * Rules that paint the toolbar buttons with the Buttons colours.
	 *
	 * The toolbar (previous, next, month, Today, Subscribe) uses the
	 * background token on purpose, so it sits flat on the calendar. The
	 * Buttons pickers override exactly those buttons; view toggles and
	 * event chips keep their own colours.
	 *
	 * @param string $wrapper_id Id of the widget wrapper.
	 * @param array  $settings   Widget settings.
	 * @return string CSS, or an empty string when neither picker is set.
	 */
	private static function button_css( $wrapper_id, array $settings ) {
		$background = sanitize_hex_color( (string) ( $settings['calendar_button_color'] ?? '' ) );
		$text       = sanitize_hex_color( (string) ( $settings['calendar_button_text_color'] ?? '' ) );

		if ( ! $background && ! $text ) {
			return '';
		}

		$selector     = '#' . sanitize_html_class( $wrapper_id ) . ' .eventkoi-front button.bg-background';
		$declarations = array();

		if ( $background ) {
			$declarations[] = 'background-color:' . $background . '!important';
			$declarations[] = 'border-color:' . $background . '!important';
		}

		if ( $text ) {
			$declarations[] = 'color:' . $text . '!important';
		}

		return $selector . '{' . implode( ';', $declarations ) . '}'
			. $selector . ':hover{filter:brightness(0.95)}'
			. $selector . ' *{color:inherit!important}';
	}

	/**
	 * The colour pickers offered under Style, keyed by control id.
	 *
	 * @return array<string, string>
	 */
	private static function color_controls() {
		return array(
			'calendar_background_color'  => __( 'Calendar background', 'eventkoi-lite' ),
			'calendar_text_color'        => __( 'Text', 'eventkoi-lite' ),
			'calendar_button_color'      => __( 'Buttons', 'eventkoi-lite' ),
			'calendar_button_text_color' => __( 'Button text', 'eventkoi-lite' ),
			'calendar_accent_color'      => __( 'Accent', 'eventkoi-lite' ),
		);
	}

	/**
	 * Inline design-token overrides for the chosen colours.
	 *
	 * The calendar paints itself from HSL tokens (background, foreground,
	 * primary ...), so each picked colour is converted to the triplet those
	 * tokens expect. Unset pickers leave the token untouched.
	 *
	 * @param array $settings Widget settings.
	 * @return string CSS declarations, or an empty string.
	 */
	private static function color_style( $settings ) {
		$tokens = array(
			'calendar_background_color'  => array( '--eventkoi-background', '--eventkoi-card', '--eventkoi-popover' ),
			'calendar_text_color'        => array( '--eventkoi-foreground', '--eventkoi-card-foreground', '--eventkoi-popover-foreground', '--eventkoi-secondary-foreground', '--eventkoi-accent-foreground' ),
			'calendar_button_color'      => array( '--eventkoi-primary' ),
			'calendar_button_text_color' => array( '--eventkoi-primary-foreground' ),
		);

		$declarations = array();

		// The calendar itself is transparent so it sits on whatever the page
		// gives it; a chosen background has to paint the widget as well as
		// feed the tokens the buttons and popovers read.
		$background = sanitize_hex_color( (string) ( $settings['calendar_background_color'] ?? '' ) );
		if ( $background ) {
			$declarations[] = 'background-color:' . $background;
		}

		foreach ( $tokens as $control_id => $names ) {
			$hsl = self::hex_to_hsl( (string) ( $settings[ $control_id ] ?? '' ) );

			if ( '' === $hsl ) {
				continue;
			}

			foreach ( $names as $name ) {
				$declarations[] = $name . ':' . $hsl;
			}
		}

		return implode( ';', $declarations );
	}

	/**
	 * Convert a hex colour to the "h s% l%" triplet the design tokens use.
	 *
	 * @param string $hex Colour such as #1a2b3c or #abc.
	 * @return string Triplet, or an empty string for anything unreadable.
	 */
	private static function hex_to_hsl( $hex ) {
		$hex = sanitize_hex_color( $hex );

		if ( ! $hex ) {
			return '';
		}

		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		$r = hexdec( substr( $hex, 0, 2 ) ) / 255;
		$g = hexdec( substr( $hex, 2, 2 ) ) / 255;
		$b = hexdec( substr( $hex, 4, 2 ) ) / 255;

		$max   = max( $r, $g, $b );
		$min   = min( $r, $g, $b );
		$delta = $max - $min;
		$l     = ( $max + $min ) / 2;
		$h     = 0;
		$s     = 0;

		if ( $delta > 0 ) {
			$s = $delta / ( 1 - abs( 2 * $l - 1 ) );

			if ( $max === $r ) {
				$h = fmod( ( $g - $b ) / $delta, 6 );
			} elseif ( $max === $g ) {
				$h = ( $b - $r ) / $delta + 2;
			} else {
				$h = ( $r - $g ) / $delta + 4;
			}

			$h *= 60;

			if ( $h < 0 ) {
				$h += 360;
			}
		}

		return sprintf( '%s %s%% %s%%', round( $h, 1 ), round( $s * 100, 1 ), round( $l * 100, 1 ) );
	}

	/**
	 * Return available calendars.
	 *
	 * @return array
	 */
	private function get_calendar_options() {
		$options = array();
		$terms   = get_terms(
			array(
				'taxonomy'   => 'event_cal',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $options;
		}

		foreach ( $terms as $term ) {
			$options[ (string) $term->term_id ] = eventkoi_decode_term_name( $term->name );
		}

		// On a calendar page this follows the calendar being viewed, so one
		// template serves every calendar; anywhere else it is the default one.
		$options['current'] = __( 'Current calendar', 'eventkoi-lite' );

		return $options;
	}

	/**
	 * Map of month choices.
	 *
	 * @return array
	 */
	private function get_month_options() {
		return array(
			'current'   => __( 'Current month', 'eventkoi-lite' ),
			'january'   => __( 'January', 'eventkoi-lite' ),
			'february'  => __( 'February', 'eventkoi-lite' ),
			'march'     => __( 'March', 'eventkoi-lite' ),
			'april'     => __( 'April', 'eventkoi-lite' ),
			'may'       => __( 'May', 'eventkoi-lite' ),
			'june'      => __( 'June', 'eventkoi-lite' ),
			'july'      => __( 'July', 'eventkoi-lite' ),
			'august'    => __( 'August', 'eventkoi-lite' ),
			'september' => __( 'September', 'eventkoi-lite' ),
			'october'   => __( 'October', 'eventkoi-lite' ),
			'november'  => __( 'November', 'eventkoi-lite' ),
			'december'  => __( 'December', 'eventkoi-lite' ),
		);
	}

	/**
	 * Weekday choices.
	 *
	 * @return array
	 */
	private function get_weekday_options() {
		return array(
			'monday'    => __( 'Monday', 'eventkoi-lite' ),
			'tuesday'   => __( 'Tuesday', 'eventkoi-lite' ),
			'wednesday' => __( 'Wednesday', 'eventkoi-lite' ),
			'thursday'  => __( 'Thursday', 'eventkoi-lite' ),
			'friday'    => __( 'Friday', 'eventkoi-lite' ),
			'saturday'  => __( 'Saturday', 'eventkoi-lite' ),
			'sunday'    => __( 'Sunday', 'eventkoi-lite' ),
		);
	}

	/**
	 * Sanitize timeframe value.
	 *
	 * @param string $value Provided value.
	 */
	private function sanitize_timeframe( $value ) {
		$value = strtolower( (string) $value );

		return in_array( $value, array( 'month', 'week', 'list' ), true ) ? $value : 'month';
	}

	/**
	 * Build the visible-views CSV from the three Show view switchers.
	 *
	 * Empty string means every view stays visible, matching the default.
	 *
	 * @param array $settings Widget settings.
	 * @return string CSV of month,week,list subset or ''.
	 */
	private function get_visible_views( $settings ) {
		$views = array();
		foreach ( array( 'month', 'week', 'list' ) as $view_key ) {
			if ( 'yes' === ( $settings[ 'show_' . $view_key . '_view' ] ?? 'yes' ) ) {
				$views[] = $view_key;
			}
		}

		return ( count( $views ) < 3 && ! empty( $views ) ) ? implode( ',', $views ) : '';
	}

	/**
	 * Sanitize the selected week day.
	 *
	 * @param string $value Provided value.
	 *
	 * @return string
	 */
	private function sanitize_week_start( $value ) {
		$value   = strtolower( (string) $value );
		$options = array_keys( $this->get_weekday_options() );

		return in_array( $value, $options, true ) ? $value : 'monday';
	}

	/**
	 * Normalize month value for the renderer.
	 *
	 * @param string $value Month selected in control.
	 *
	 * @return string
	 */
	private function normalize_default_month( $value ) {
		$value = strtolower( (string) $value );

		if ( 'current' === $value || empty( $value ) ) {
			return '';
		}

		$options = array_keys( $this->get_month_options() );

		return in_array( $value, $options, true ) ? $value : '';
	}

	/**
	 * Normalize the year value.
	 *
	 * @param string $value Control value.
	 *
	 * @return string
	 */
	private function normalize_default_year( $value ) {
		$value = trim( (string) $value );

		if ( empty( $value ) ) {
			return '';
		}

		return preg_match( '/^\d{4}$/', $value ) ? $value : '';
	}

	/**
	 * Whether the selection asks for the calendar of the page being viewed.
	 *
	 * @param array|string $calendars Selected calendars. A single-select control passes a scalar.
	 *
	 * @return bool
	 */
	private function is_current_calendar_selection( $calendars ) {
		if ( is_scalar( $calendars ) ) {
			return in_array( 'current', array_map( 'trim', explode( ',', (string) $calendars ) ), true );
		}

		return is_array( $calendars ) && in_array( 'current', array_map( 'strval', $calendars ), true );
	}

	/**
	 * Cast selected calendars to integers.
	 *
	 * @param array|string $calendars Selected calendars. A single-select control passes a scalar.
	 *
	 * @return array
	 */
	private function sanitize_calendar_selection( $calendars ) {
		if ( empty( $calendars ) ) {
			return array();
		}

		// A single-select SELECT2 stores its value as a scalar, so an
		// array-only guard silently threw the builder's calendar choice
		// away and every embed fell back to the site default calendar.
		if ( is_scalar( $calendars ) ) {
			$calendars = array_map( 'trim', explode( ',', (string) $calendars ) );
		}

		if ( ! is_array( $calendars ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map( 'absint', $calendars )
			)
		);
	}
}
