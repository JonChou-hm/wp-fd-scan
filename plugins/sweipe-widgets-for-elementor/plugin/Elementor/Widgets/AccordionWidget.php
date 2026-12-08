<?php
/**
 * Accordion Widget
 *
 * A disclosure list built on <details>/<summary>, so keyboard and screen-reader
 * behaviour comes from the element rather than from JavaScript.
 *
 * Exists because nine demo specs were each reimplementing the same skin on top of
 * Elementor's core accordion — kill the box, rule the rows, restyle the tab title
 * and content, recolour the icon — and every one of them needed `!important` to
 * do it, because that is what fighting a core widget's own sheet costs. Owning the
 * markup removes the fight instead of winning it.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Icons_Manager;

/**
 * Class AccordionWidget
 */
class AccordionWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-accordion';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Accordion', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-accordion';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'accordion', 'faq', 'toggle', 'details', 'disclosure' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	/**
	 * Content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'items_section',
			array(
				'label' => esc_html__( 'Items', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'item_title',
			array(
				'label'       => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Accordion item', 'sweipe-widgets-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'item_content',
			array(
				'label'   => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::WYSIWYG,
				'default' => '',
			)
		);

		$repeater->add_control(
			'item_open',
			array(
				'label'        => esc_html__( 'Open by default', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Items', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ item_title }}}',
				'default'     => array(
					array( 'item_title' => esc_html__( 'Accordion item', 'sweipe-widgets-for-elementor' ) ),
				),
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'       => esc_html__( 'Title HTML tag', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'h3',
				'options'     => array(
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
				),
				'description' => esc_html__( 'A heading here joins the page outline; use div if these are not sections.', 'sweipe-widgets-for-elementor' ),
				'separator'   => 'before',
			)
		);

		// <details name> is what makes a real one-at-a-time group, and the browser
		// enforces it without a line of JavaScript. Not the default: closing the row
		// a reader just opened, because they opened another, is a surprise more often
		// than it is a feature.
		$this->add_control(
			'close_others',
			array(
				'label'        => esc_html__( 'One open at a time', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style controls.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		$this->start_controls_section(
			'list_style_section',
			array(
				'label' => esc_html__( 'List', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// `ruled` is the default because it is what all nine demos hand-wrote. `boxed`
		// is the Elementor look, kept for anyone who wants it.
		$this->add_control(
			'list_style',
			array(
				'label'   => esc_html__( 'Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'ruled',
				'options' => array(
					'ruled' => esc_html__( 'Ruled rows', 'sweipe-widgets-for-elementor' ),
					'boxed' => esc_html__( 'Boxed cards', 'sweipe-widgets-for-elementor' ),
					'bare'  => esc_html__( 'Bare', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_color_control(
			'rule_color',
			esc_html__( 'Rule color', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="accordion"]',
			'--sweipe-accordion-rule'
		);

		$this->add_control(
			'rule_width',
			array(
				'label'      => esc_html__( 'Rule width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 8,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="accordion"]' => '--sweipe-accordion-rule-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_background_control(
			'item_background',
			esc_html__( 'Item background', 'sweipe-widgets-for-elementor' ),
			'[data-accordion-item]'
		);

		$this->add_border_radius_control(
			'item_radius',
			esc_html__( 'Item radius', 'sweipe-widgets-for-elementor' ),
			'[data-accordion-item]'
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'title_style_section',
			array(
				'label' => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section( 'title', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-accordion-title]' );
		$this->add_color_control( 'title_color', esc_html__( 'Color', 'sweipe-widgets-for-elementor' ), '[data-accordion-title]' );
		$this->add_color_control( 'title_hover_color', esc_html__( 'Hover color', 'sweipe-widgets-for-elementor' ), '[data-accordion-summary]:hover [data-accordion-title]' );
		$this->add_color_control( 'title_active_color', esc_html__( 'Open color', 'sweipe-widgets-for-elementor' ), '[data-accordion-item][open] [data-accordion-title]' );
		$this->add_padding_control( 'title_padding', esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ), '[data-accordion-summary]' );

		$this->end_controls_section();

		$this->start_controls_section(
			'content_style_section',
			array(
				'label' => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section( 'content', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-accordion-content]' );
		$this->add_color_control( 'content_color', esc_html__( 'Color', 'sweipe-widgets-for-elementor' ), '[data-accordion-content]' );
		$this->add_padding_control( 'content_padding', esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ), '[data-accordion-content]' );

		// A measure control, not a width: prose at the full width of a 1200px container
		// is unreadable, and every one of the nine demos capped it by hand.
		$this->add_responsive_control(
			'content_max_width',
			array(
				'label'      => esc_html__( 'Content measure', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'ch' ),
				'range'      => array(
					'px' => array(
						'min' => 240,
						'max' => 1200,
					),
					'ch' => array(
						'min' => 20,
						'max' => 120,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-accordion-content]' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'icon_style_section',
			array(
				'label' => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'icon_closed',
			array(
				'label'   => esc_html__( 'Closed', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-plus',
					'library' => 'fa-solid',
				),
			)
		);

		$this->add_control(
			'icon_open',
			array(
				'label'   => esc_html__( 'Open', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-minus',
					'library' => 'fa-solid',
				),
			)
		);

		$this->add_control(
			'icon_position',
			array(
				'label'   => esc_html__( 'Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'end',
				'options' => array(
					'end'   => esc_html__( 'After the title', 'sweipe-widgets-for-elementor' ),
					'start' => esc_html__( 'Before the title', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_color_control( 'icon_color', esc_html__( 'Color', 'sweipe-widgets-for-elementor' ), '[data-accordion-icon]' );
		$this->add_color_control( 'icon_active_color', esc_html__( 'Open color', 'sweipe-widgets-for-elementor' ), '[data-accordion-item][open] [data-accordion-icon]' );

		$this->add_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 8,
						'max' => 48,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-accordion-icon]' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-accordion-icon] svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$items    = $settings['items'] ?? array();

		if ( empty( $items ) || ! is_array( $items ) ) {
			return;
		}

		$tag     = $this->title_tag( (string) ( $settings['title_tag'] ?? 'h3' ) );
		$style   = (string) ( $settings['list_style'] ?? 'ruled' );
		$icon_at = 'start' === ( $settings['icon_position'] ?? 'end' ) ? 'start' : 'end';

		// A stable per-instance name, so two accordions on one page do not close
		// each other's rows. get_id() is Elementor's element id, unique per document.
		$group_id = 'yes' === ( $settings['close_others'] ?? '' ) ? $this->get_id() : '';

		printf(
			'<div data-sweipe-widget="accordion" data-list-style="%s" data-icon-position="%s">',
			esc_attr( $style ),
			esc_attr( $icon_at )
		);

		foreach ( $items as $item ) {
			$title = (string) ( $item['item_title'] ?? '' );
			if ( '' === trim( $title ) ) {
				continue;
			}

			echo '<details data-accordion-item';
			if ( 'yes' === ( $item['item_open'] ?? '' ) ) {
				echo ' open';
			}
			if ( '' !== $group_id ) {
				echo ' name="sweipe-accordion-' . esc_attr( $group_id ) . '"';
			}
			echo '>';
			echo '<summary data-accordion-summary>';

			if ( 'start' === $icon_at ) {
				self::print_icon( $settings );
			}

			printf(
				'<%1$s data-accordion-title>%2$s</%1$s>',
				esc_attr( $tag ),
				wp_kses_post( $title )
			);

			if ( 'end' === $icon_at ) {
				self::print_icon( $settings );
			}

			echo '</summary>';
			echo '<div data-accordion-content>' . wp_kses_post( (string) ( $item['item_content'] ?? '' ) ) . '</div>';
			echo '</details>';
		}

		echo '</div>';
	}

	/**
	 * Both icons render, and CSS shows the one that matches the row's state —
	 * a <details> has no state hook other than [open], and swapping markup would
	 * need JavaScript this widget does not otherwise want.
	 *
	 * @param array<string,mixed> $settings Widget settings.
	 * @return void
	 */
	private static function print_icon( array $settings ): void {
		echo '<span data-accordion-icon aria-hidden="true">';

		foreach ( array( 'closed', 'open' ) as $state ) {
			$icon = $settings[ 'icon_' . $state ] ?? array();
			if ( empty( $icon['value'] ) ) {
				continue;
			}
			echo '<span data-accordion-icon-' . esc_attr( $state ) . '>';
			Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
			echo '</span>';
		}

		echo '</span>';
	}

	/**
	 * Allow-list the title tag.
	 *
	 * @param string $tag Requested tag.
	 * @return string
	 */
	private function title_tag( string $tag ): string {
		$allowed = array( 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span' );

		return in_array( $tag, $allowed, true ) ? $tag : 'h3';
	}
}
