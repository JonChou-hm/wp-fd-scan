<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;

/**
 * Table of Contents widget — builds a nested, scroll-spying list from the page headings in the browser.
 */
class Table_Of_Contents extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-table-of-contents';
	}

	public function get_title(): string {
		return esc_html__( 'Table of Contents', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-table-of-contents';
	}

	public function get_categories(): array {
		return array( 'xtra-general' );
	}

	public function get_keywords(): array {
		return array( 'toc', 'table of contents', 'contents', 'headings', 'index', 'anchor', 'outline', 'navigation', 'daftar isi', 'scrollspy', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/table-of-contents/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-table-of-contents' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-table-of-contents', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	/* ------------------------------------------------------------------
	 * Controls
	 * ---------------------------------------------------------------- */

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {
		// Source.
		$this->start_controls_section(
			'section_source',
			array(
				'label' => esc_html__( 'Content Source', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'scope',
			array(
				'label'       => esc_html__( 'Find Headings In', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'elementor',
				'options'     => array(
					'elementor' => esc_html__( 'This page\'s Elementor content', 'talindo-addons-for-elementor' ),
					'theme'     => esc_html__( 'Theme main content area', 'talindo-addons-for-elementor' ),
					'custom'    => esc_html__( 'Custom CSS selector', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Headers, footers and the table itself are always ignored.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'custom_selector',
			array(
				'label'       => esc_html__( 'CSS Selector', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '.entry-content, #article',
				'label_block' => true,
				'description' => esc_html__( 'Comma-separated selectors of the container(s) to scan.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'scope' => 'custom' ),
			)
		);

		$this->add_control(
			'heading_levels',
			array(
				'label'       => esc_html__( 'Heading Levels', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => array( 'h2', 'h3' ),
				'options'     => array(
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'h5' => 'H5',
					'h6' => 'H6',
				),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'include_selector',
			array(
				'label'       => esc_html__( 'Only Include (selector)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '.toc-this, .article h2',
				'label_block' => true,
				'description' => esc_html__( 'Optional. When set, only headings that match, or sit inside, these selectors are listed.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'exclude_selector',
			array(
				'label'       => esc_html__( 'Exclude (selector)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '.sidebar, .related-posts',
				'label_block' => true,
				'description' => esc_html__( 'Headings that match, or sit inside, these selectors are skipped.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'ignore_class',
			array(
				'label'       => esc_html__( 'Ignore Headings With Class', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'no-toc',
				'placeholder' => 'no-toc',
				'label_block' => true,
				'description' => esc_html__( 'Add this CSS class to any heading (or its wrapper) to hide it from the table. Several classes: separate with spaces or commas.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'skip_hidden',
			array(
				'label'        => esc_html__( 'Skip Hidden Headings', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Ignores headings inside hidden tabs, responsive-hidden elements, etc.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'min_headings',
			array(
				'label'       => esc_html__( 'Minimum Headings To Show', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'On the live page the table hides itself when fewer headings are found. In the editor you always see a placeholder.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 50,
				'step'        => 1,
				'default'     => 2,
				'separator'   => 'before',
			)
		);

		$this->end_controls_section();

		// Display.
		$this->start_controls_section(
			'section_display',
			array(
				'label' => esc_html__( 'Display', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'preset',
			array(
				'label'   => esc_html__( 'Look', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'card',
				'options' => array(
					'card'    => esc_html__( 'Boxed card', 'talindo-addons-for-elementor' ),
					'minimal' => esc_html__( 'Minimal', 'talindo-addons-for-elementor' ),
					'rail'    => esc_html__( 'Sidebar rail with indicator line', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_title',
			array(
				'label'        => esc_html__( 'Show Title', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Table of Contents', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'     => esc_html__( 'Title HTML Tag', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'div',
				'options'   => array(
					'div' => 'div',
					'p'   => 'p',
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'h5'  => 'H5',
					'h6'  => 'H6',
				),
				'condition' => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_control(
			'title_icon',
			array(
				'label'       => esc_html__( 'Title Icon', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::ICONS,
				'default'     => array(
					'value'   => 'fas fa-list-ul',
					'library' => 'fa-solid',
				),
				'skin'        => 'inline',
				'label_block' => false,
				'condition'   => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_control(
			'list_style',
			array(
				'label'     => esc_html__( 'Markers', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'numbers',
				'options'   => array(
					'numbers' => esc_html__( 'Numbers (1., 1.1, 1.2)', 'talindo-addons-for-elementor' ),
					'bullets' => esc_html__( 'Bullets', 'talindo-addons-for-elementor' ),
					'none'    => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'show_indicator',
			array(
				'label'        => esc_html__( 'Indicator Line', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'A line that slides to the active section. Always on for the Sidebar rail look.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'preset!' => 'rail' ),
			)
		);

		$this->add_control(
			'collapsible',
			array(
				'label'        => esc_html__( 'Collapsible', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'collapsed_default',
			array(
				'label'        => esc_html__( 'Collapsed By Default', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'collapsible' => 'yes' ),
			)
		);

		$this->add_control(
			'collapse_mobile',
			array(
				'label'        => esc_html__( 'Collapse On Mobile', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'collapsible' => 'yes' ),
			)
		);

		$this->add_control(
			'toggle_label',
			array(
				'label'       => esc_html__( 'Toggle Button Label (screen readers)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Toggle table of contents', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => array( 'collapsible' => 'yes' ),
			)
		);

		$this->add_control(
			'back_to_top',
			array(
				'label'        => esc_html__( 'Back To Top Link', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'back_to_top_text',
			array(
				'label'     => esc_html__( 'Link Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Back to top', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'back_to_top' => 'yes' ),
			)
		);

		$this->add_control(
			'nav_label',
			array(
				'label'       => esc_html__( 'Navigation Label (accessibility)', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Announced by screen readers as the name of this navigation landmark.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Table of contents', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'separator'   => 'before',
			)
		);

		$this->end_controls_section();

		// Scrolling.
		$this->start_controls_section(
			'section_scroll',
			array(
				'label' => esc_html__( 'Scrolling & Highlight', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'scroll_spy',
			array(
				'label'        => esc_html__( 'Highlight Active Section', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Marks the section you are reading (aria-current) using IntersectionObserver, no scroll listener.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'spy_zone',
			array(
				'label'       => esc_html__( 'Highlight Zone Height (%)', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'A heading becomes active when it enters the top part of the screen (below the offset).', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( '%' ),
				'range'       => array(
					'%' => array(
						'min' => 10,
						'max' => 90,
					),
				),
				'default'     => array(
					'size' => 40,
					'unit' => '%',
				),
				'condition'   => array( 'scroll_spy' => 'yes' ),
			)
		);

		$this->add_control(
			'smooth_scroll',
			array(
				'label'        => esc_html__( 'Smooth Scrolling', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Automatically disabled for visitors who prefer reduced motion.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_responsive_control(
			'scroll_offset',
			array(
				'label'       => esc_html__( 'Scroll Offset (px)', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Space kept above the heading after jumping to it. Add your sticky header height here, or let the widget detect it below.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min' => 0,
						'max' => 300,
					),
				),
				'default'     => array(
					'size' => 24,
					'unit' => 'px',
				),
				'selectors'   => array( '{{WRAPPER}} .xtra-toc' => '--xtra-toc-extra: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'auto_offset',
			array(
				'label'        => esc_html__( 'Detect Fixed Header', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Adds the height of a fixed or sticky header to the offset automatically.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'update_hash',
			array(
				'label'        => esc_html__( 'Update URL Hash On Click', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'progress_mode',
			array(
				'label'     => esc_html__( 'Reading Progress Bar', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'none',
				'options'   => array(
					'none'   => esc_html__( 'Off', 'talindo-addons-for-elementor' ),
					'inline' => esc_html__( 'Inside the table', 'talindo-addons-for-elementor' ),
					'page'   => esc_html__( 'Top of the page', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'sticky_mode',
			array(
				'label'                => esc_html__( 'Position', 'talindo-addons-for-elementor' ),
				'description'          => esc_html__( 'Sticky keeps the table in view while its parent column scrolls. The parent must be taller than the table and must not use overflow: hidden.', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::SELECT,
				'default'              => 'sticky',
				'tablet_default'       => 'sticky',
				'mobile_default'       => 'static',
				'options'              => array(
					'static' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ),
					'sticky' => esc_html__( 'Sticky (floating)', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'static' => 'position: static;',
					'sticky' => 'position: sticky; align-self: flex-start;',
				),
				'selectors'            => array( '{{WRAPPER}}' => '{{VALUE}}' ),
				'separator'            => 'before',
			)
		);

		$this->add_responsive_control(
			'sticky_top',
			array(
				'label'      => esc_html__( 'Sticky Top Gap (px)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 300,
					),
				),
				'default'    => array(
					'size' => 24,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}}' => 'top: calc(var(--xtra-toc-header, 0px) + {{SIZE}}{{UNIT}});' ),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------
	 * Style helpers
	 * ---------------------------------------------------------------- */

	/**
	 * Responsive dimensions control.
	 *
	 * @param string               $id       Control id.
	 * @param string               $label    Label.
	 * @param string               $selector Selector without {{WRAPPER}}.
	 * @param string               $property CSS property (padding, margin, border-radius).
	 * @param array<string, mixed> $extra    Extra args.
	 */
	private function dims( string $id, string $label, string $selector, string $property, array $extra = array() ): void {
		$this->add_responsive_control(
			$id,
			array_merge(
				array(
					'label'      => $label,
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => ( 'border-radius' === $property ) ? array( 'px', '%', 'em', 'rem' ) : array( 'px', 'em', 'rem', '%' ),
					'selectors'  => array( '{{WRAPPER}} ' . $selector => $property . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				),
				$extra
			)
		);
	}

	/**
	 * Responsive slider control.
	 *
	 * @param string               $id        Control id.
	 * @param string               $label     Label.
	 * @param array<string, mixed> $selectors Selectors.
	 * @param array<string, mixed> $extra     Extra args.
	 */
	private function slider( string $id, string $label, array $selectors, array $extra = array() ): void {
		$this->add_responsive_control(
			$id,
			array_merge(
				array(
					'label'      => $label,
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', 'em', 'rem' ),
					'range'      => array(
						'px'  => array(
							'min' => 0,
							'max' => 200,
						),
						'em'  => array(
							'min'  => 0,
							'max'  => 12,
							'step' => 0.05,
						),
						'rem' => array(
							'min'  => 0,
							'max'  => 12,
							'step' => 0.05,
						),
					),
					'selectors'  => $selectors,
				),
				$extra
			)
		);
	}

	private function color( string $id, string $label, string $selector, string $property = 'color', array $extra = array() ): void {
		$this->add_control(
			$id,
			array_merge(
				array(
					'label'     => $label,
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $selector => $property . ': {{VALUE}};' ),
				),
				$extra
			)
		);
	}

	private function tab( string $id, string $label ): void {
		$this->start_controls_tab( $id, array( 'label' => $label ) );
	}

	private function register_style_controls(): void {
		$this->style_container();
		$this->style_title();
		$this->style_toggle();
		$this->style_list();
		$this->style_links();
		$this->style_markers();
		$this->style_indicator();
		$this->style_progress();
		$this->style_top();
		$this->style_sticky();
	}

	private function style_container(): void {
		$nav = '{{WRAPPER}} .xtra-toc__nav';

		$this->start_controls_section(
			'section_style_container',
			array(
				'label' => esc_html__( 'Container', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'container_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $nav,
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'selector' => $nav,
			)
		);

		$this->dims( 'container_radius', esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ), '.xtra-toc__nav', 'border-radius' );

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_shadow',
				'selector' => $nav,
			)
		);

		$this->dims( 'container_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), '.xtra-toc__nav', 'padding' );

		$this->slider(
			'container_width',
			esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc' => 'max-width: {{SIZE}}{{UNIT}};' ),
			array(
				'size_units' => array( 'px', '%', 'em', 'rem', 'vw' ),
				'range'      => array(
					'px'  => array(
						'min' => 120,
						'max' => 1000,
					),
					'%'   => array(
						'min' => 10,
						'max' => 100,
					),
					'em'  => array(
						'min' => 8,
						'max' => 60,
					),
					'rem' => array(
						'min' => 8,
						'max' => 60,
					),
					'vw'  => array(
						'min' => 10,
						'max' => 100,
					),
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_title(): void {
		$this->start_controls_section(
			'section_style_title',
			array(
				'label'     => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .xtra-toc__title',
			)
		);

		$this->color( 'title_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-toc__title' );

		$this->add_control(
			'title_icon_heading',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->color( 'title_icon_color', esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-toc__icon' );

		$this->slider(
			'title_icon_size',
			esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__icon' => 'font-size: {{SIZE}}{{UNIT}};' )
		);

		$this->slider(
			'title_icon_gap',
			esc_html__( 'Icon Spacing', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__heading' => 'gap: {{SIZE}}{{UNIT}};' )
		);

		$this->add_control(
			'header_heading',
			array(
				'label'     => esc_html__( 'Header Bar', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'header_border',
				'selector' => '{{WRAPPER}} .xtra-toc__header',
			)
		);

		$this->dims( 'header_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), '.xtra-toc__header', 'padding' );

		$this->slider(
			'header_gap',
			esc_html__( 'Space Below Header', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__header' => 'margin-block-end: {{SIZE}}{{UNIT}};' )
		);

		$this->end_controls_section();
	}

	private function style_toggle(): void {
		$btn = '{{WRAPPER}} .xtra-toc__toggle';
		$hov = $btn . ':hover, ' . $btn . ':focus-visible';

		$this->start_controls_section(
			'section_style_toggle',
			array(
				'label'     => esc_html__( 'Toggle Button', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'collapsible' => 'yes' ),
			)
		);

		$this->start_controls_tabs( 'toggle_tabs' );

		$this->tab( 'toggle_tab_normal', esc_html__( 'Normal', 'talindo-addons-for-elementor' ) );
		$this->color( 'toggle_color', esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ), $btn );
		$this->color( 'toggle_bg', esc_html__( 'Background', 'talindo-addons-for-elementor' ), $btn, 'background-color' );
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'toggle_border',
				'selector' => $btn,
			)
		);
		$this->end_controls_tab();

		$this->tab( 'toggle_tab_hover', esc_html__( 'Hover', 'talindo-addons-for-elementor' ) );
		$this->color( 'toggle_color_hover', esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ), $hov );
		$this->color( 'toggle_bg_hover', esc_html__( 'Background', 'talindo-addons-for-elementor' ), $hov, 'background-color' );
		$this->color( 'toggle_border_hover', esc_html__( 'Border Color', 'talindo-addons-for-elementor' ), $hov, 'border-color' );
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->slider(
			'toggle_size',
			esc_html__( 'Button Size', 'talindo-addons-for-elementor' ),
			array( $btn => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			array( 'separator' => 'before' )
		);

		$this->slider(
			'toggle_icon_size',
			esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
			array( $btn . ' svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' )
		);

		$this->dims( 'toggle_radius', esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ), '.xtra-toc__toggle', 'border-radius' );

		$this->end_controls_section();
	}

	private function style_list(): void {
		$this->start_controls_section(
			'section_style_list',
			array(
				'label' => esc_html__( 'List Layout', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->slider(
			'list_gap',
			esc_html__( 'Space Between Items', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__list' => 'gap: {{SIZE}}{{UNIT}};' )
		);

		$this->slider(
			'list_indent',
			esc_html__( 'Indent Per Level', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__list--nested' => 'padding-inline-start: {{SIZE}}{{UNIT}};' )
		);

		$this->slider(
			'list_max_height',
			esc_html__( 'Max Height (scrolls when taller)', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__scroll' => 'max-height: {{SIZE}}{{UNIT}}; overflow-y: auto;' ),
			array(
				'size_units' => array( 'px', 'vh', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 900,
					),
					'vh' => array(
						'min' => 10,
						'max' => 100,
					),
					'em' => array(
						'min' => 5,
						'max' => 60,
					),
				),
			)
		);

		$this->dims( 'list_padding', esc_html__( 'List Padding', 'talindo-addons-for-elementor' ), '.xtra-toc__listwrap', 'padding' );

		$this->end_controls_section();
	}

	private function style_links(): void {
		$link   = '{{WRAPPER}} .xtra-toc__link';
		$hover  = $link . ':hover, ' . $link . ':focus-visible';
		$active = $link . '.is-active';

		$this->start_controls_section(
			'section_style_links',
			array(
				'label' => esc_html__( 'Links', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'link_typography',
				'selector' => $link,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'nested_link_typography',
				'label'    => esc_html__( 'Nested Levels Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-toc__list--nested .xtra-toc__link',
			)
		);

		$this->start_controls_tabs( 'link_tabs' );

		$this->tab( 'link_tab_normal', esc_html__( 'Normal', 'talindo-addons-for-elementor' ) );
		$this->color( 'link_color', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), $link );
		$this->color( 'link_bg', esc_html__( 'Background', 'talindo-addons-for-elementor' ), $link, 'background-color' );
		$this->end_controls_tab();

		$this->tab( 'link_tab_hover', esc_html__( 'Hover', 'talindo-addons-for-elementor' ) );
		$this->color( 'link_color_hover', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), $hover );
		$this->color( 'link_bg_hover', esc_html__( 'Background', 'talindo-addons-for-elementor' ), $hover, 'background-color' );
		$this->end_controls_tab();

		$this->tab( 'link_tab_active', esc_html__( 'Active', 'talindo-addons-for-elementor' ) );
		$this->color( 'link_color_active', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), $active );
		$this->color( 'link_bg_active', esc_html__( 'Background', 'talindo-addons-for-elementor' ), $active, 'background-color' );
		$this->add_control(
			'link_weight_active',
			array(
				'label'     => esc_html__( 'Font Weight', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''    => esc_html__( 'Default', 'talindo-addons-for-elementor' ),
					'400' => '400',
					'500' => '500',
					'600' => '600',
					'700' => '700',
					'800' => '800',
				),
				'selectors' => array( $active => 'font-weight: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->dims( 'link_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), '.xtra-toc__link', 'padding', array( 'separator' => 'before' ) );
		$this->dims( 'link_radius', esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ), '.xtra-toc__link', 'border-radius' );

		$this->add_control(
			'link_transition',
			array(
				'label'      => esc_html__( 'Transition Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.2,
					'unit' => 's',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-toc' => '--xtra-toc-t: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function style_markers(): void {
		$mark = '{{WRAPPER}} .xtra-toc__link::before';

		$this->start_controls_section(
			'section_style_markers',
			array(
				'label'     => esc_html__( 'Numbers / Bullets', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'list_style!' => 'none' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'marker_typography',
				'selector' => $mark,
			)
		);

		$this->color( 'marker_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), $mark );
		$this->color( 'marker_bg', esc_html__( 'Bullet Color', 'talindo-addons-for-elementor' ), $mark, 'background-color', array( 'condition' => array( 'list_style' => 'bullets' ) ) );
		$this->color( 'marker_color_active', esc_html__( 'Active Color', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-toc__link.is-active::before' );
		$this->color(
			'marker_bg_active',
			esc_html__( 'Active Bullet Color', 'talindo-addons-for-elementor' ),
			'{{WRAPPER}} .xtra-toc__link.is-active::before',
			'background-color',
			array( 'condition' => array( 'list_style' => 'bullets' ) )
		);

		$this->slider(
			'marker_gap',
			esc_html__( 'Space After Marker', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__link' => 'gap: {{SIZE}}{{UNIT}};' )
		);

		$this->slider(
			'bullet_size',
			esc_html__( 'Bullet Size', 'talindo-addons-for-elementor' ),
			array( $mark => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			array( 'condition' => array( 'list_style' => 'bullets' ) )
		);

		$this->end_controls_section();
	}

	private function style_indicator(): void {
		$this->start_controls_section(
			'section_style_indicator',
			array(
				'label'      => esc_html__( 'Indicator Line', 'talindo-addons-for-elementor' ),
				'tab'        => Controls_Manager::TAB_STYLE,
				'conditions' => array(
					'relation' => 'or',
					'terms'    => array(
						array(
							'name'     => 'preset',
							'operator' => '==',
							'value'    => 'rail',
						),
						array(
							'name'     => 'show_indicator',
							'operator' => '==',
							'value'    => 'yes',
						),
					),
				),
			)
		);

		$this->color( 'indicator_track', esc_html__( 'Track Color', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-toc', '--xtra-toc-track' );
		$this->color( 'indicator_color', esc_html__( 'Indicator Color', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-toc', '--xtra-toc-accent' );

		$this->slider(
			'indicator_width',
			esc_html__( 'Line Width', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc' => '--xtra-toc-line: {{SIZE}}{{UNIT}};' ),
			array(
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 12,
					),
				),
			)
		);

		$this->end_controls_section();
	}

	private function style_progress(): void {
		$bar = '{{WRAPPER}} .xtra-toc__progress-bar';

		$this->start_controls_section(
			'section_style_progress',
			array(
				'label'     => esc_html__( 'Progress Bar', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'progress_mode!' => 'none' ),
			)
		);

		$this->slider(
			'progress_height',
			esc_html__( 'Height', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__progress' => 'height: {{SIZE}}{{UNIT}};' ),
			array(
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 20,
					),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'progress_bar_bg',
				'label'    => esc_html__( 'Bar Color', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $bar,
			)
		);

		$this->color( 'progress_track', esc_html__( 'Track Color', 'talindo-addons-for-elementor' ), '{{WRAPPER}} .xtra-toc__progress', 'background-color' );

		$this->dims( 'progress_radius', esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ), '.xtra-toc__progress, {{WRAPPER}} .xtra-toc__progress-bar', 'border-radius' );

		$this->slider(
			'progress_top',
			esc_html__( 'Distance From Top', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-toc__progress--page' => 'top: {{SIZE}}{{UNIT}};' ),
			array(
				'size_units' => array( 'px' ),
				'condition'  => array( 'progress_mode' => 'page' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_top(): void {
		$top = '{{WRAPPER}} .xtra-toc__top';
		$hov = $top . ':hover, ' . $top . ':focus-visible';

		$this->start_controls_section(
			'section_style_top',
			array(
				'label'     => esc_html__( 'Back To Top', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'back_to_top' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'top_typography',
				'selector' => $top,
			)
		);

		$this->color( 'top_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), $top );
		$this->color( 'top_color_hover', esc_html__( 'Hover Color', 'talindo-addons-for-elementor' ), $hov );

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'top_border',
				'selector' => $top,
			)
		);

		$this->dims( 'top_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), '.xtra-toc__top', 'padding' );
		$this->dims( 'top_margin', esc_html__( 'Margin', 'talindo-addons-for-elementor' ), '.xtra-toc__top', 'margin' );

		$this->end_controls_section();
	}

	private function style_sticky(): void {
		$this->start_controls_section(
			'section_style_sticky',
			array(
				'label' => esc_html__( 'Sticky State', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'sticky_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'These styles apply only while the table is stuck to the top of the screen (Content > Scrolling > Position: Sticky).', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'sticky_shadow',
				'selector' => '{{WRAPPER}} .xtra-toc.is-stuck .xtra-toc__nav',
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'sticky_bg',
				'label'    => esc_html__( 'Background (stuck)', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-toc.is-stuck .xtra-toc__nav',
			)
		);

		$this->add_control(
			'sticky_z',
			array(
				'label'     => esc_html__( 'Z-Index', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 0,
				'max'       => 9999,
				'step'      => 1,
				'selectors' => array( '{{WRAPPER}}' => 'z-index: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------
	 * Render
	 * ---------------------------------------------------------------- */

	/**
	 * Allow-list helper.
	 *
	 * @param mixed    $value    Raw value.
	 * @param string[] $allowed  Allowed.
	 * @param string   $fallback Fallback.
	 */
	private static function pick( $value, array $allowed, string $fallback ): string {
		return in_array( $value, $allowed, true ) ? (string) $value : $fallback;
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();

		$scope    = self::pick( $s['scope'] ?? 'elementor', array( 'elementor', 'theme', 'custom' ), 'elementor' );
		$preset   = self::pick( $s['preset'] ?? 'card', array( 'card', 'minimal', 'rail' ), 'card' );
		$style    = self::pick( $s['list_style'] ?? 'numbers', array( 'numbers', 'bullets', 'none' ), 'numbers' );
		$progress = self::pick( $s['progress_mode'] ?? 'none', array( 'none', 'inline', 'page' ), 'none' );
		$tag      = self::pick( $s['title_tag'] ?? 'div', array( 'div', 'p', 'h2', 'h3', 'h4', 'h5', 'h6' ), 'div' );

		$levels = array();
		foreach ( (array) ( $s['heading_levels'] ?? array() ) as $lv ) {
			if ( is_string( $lv ) && preg_match( '/^h([2-6])$/', $lv, $m ) ) {
				$levels[] = (int) $m[1];
			}
		}
		$levels = array_values( array_unique( $levels ) );
		sort( $levels );
		if ( empty( $levels ) ) {
			$levels = array( 2, 3 );
		}

		$ignore = array();
		foreach ( preg_split( '/[\s,]+/', (string) ( $s['ignore_class'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) as $cls ) {
			$clean = sanitize_html_class( $cls );
			if ( '' !== $clean ) {
				$ignore[] = $clean;
			}
		}

		$collapsible = ( 'yes' === ( $s['collapsible'] ?? '' ) );
		$min         = isset( $s['min_headings'] ) ? max( 1, min( 50, (int) $s['min_headings'] ) ) : 2;
		$zone        = isset( $s['spy_zone']['size'] ) ? max( 10, min( 90, (int) $s['spy_zone']['size'] ) ) : 40;
		$indicator   = ( 'rail' === $preset || 'yes' === ( $s['show_indicator'] ?? '' ) );
		$show_title  = ( 'yes' === ( $s['show_title'] ?? '' ) );
		$title       = isset( $s['title'] ) ? trim( (string) $s['title'] ) : '';

		$config = array(
			'scope'          => $scope,
			'selector'       => sanitize_text_field( (string) ( $s['custom_selector'] ?? '' ) ),
			'levels'         => $levels,
			'include'        => sanitize_text_field( (string) ( $s['include_selector'] ?? '' ) ),
			'exclude'        => sanitize_text_field( (string) ( $s['exclude_selector'] ?? '' ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			'ignore'         => $ignore,
			'min'            => $min,
			'skipHidden'     => ( 'yes' === ( $s['skip_hidden'] ?? '' ) ),
			'list'           => $style,
			'spy'            => ( 'yes' === ( $s['scroll_spy'] ?? '' ) ),
			'zone'           => $zone,
			'smooth'         => ( 'yes' === ( $s['smooth_scroll'] ?? '' ) ),
			'autoOffset'     => ( 'yes' === ( $s['auto_offset'] ?? '' ) ),
			'hash'           => ( 'yes' === ( $s['update_hash'] ?? '' ) ),
			'progress'       => $progress,
			'indicator'      => $indicator,
			'collapsible'    => $collapsible,
			'collapsed'      => ( $collapsible && 'yes' === ( $s['collapsed_default'] ?? '' ) ),
			'collapseMobile' => ( $collapsible && 'yes' === ( $s['collapse_mobile'] ?? '' ) ),
			'sample'         => array(
				array( 2, __( 'Introduction', 'talindo-addons-for-elementor' ) ),
				array( 2, __( 'Why it matters', 'talindo-addons-for-elementor' ) ),
				array( 3, __( 'Key benefits', 'talindo-addons-for-elementor' ) ),
				array( 3, __( 'Common mistakes', 'talindo-addons-for-elementor' ) ),
				array( 2, __( 'Getting started', 'talindo-addons-for-elementor' ) ),
				array( 2, __( 'Conclusion', 'talindo-addons-for-elementor' ) ),
			),
			'note'           => __( 'Preview only. This list is built automatically from the headings of your page and stays hidden on the live site until enough headings exist.', 'talindo-addons-for-elementor' ),
		);

		$classes = array(
			'xtra-toc',
			'xtra-toc--preset-' . $preset,
			'xtra-toc--list-' . $style,
		);
		if ( $collapsible ) {
			$classes[] = 'xtra-toc--collapsible';
		}
		if ( $indicator ) {
			$classes[] = 'xtra-toc--indicator';
		}

		$this->add_render_attribute(
			'toc',
			array(
				'class'          => $classes,
				'data-xtra-toc'  => wp_json_encode( $config ),
				'data-state'     => 'loading',
			)
		);

		$nav_label = ! empty( $s['nav_label'] ) ? (string) $s['nav_label'] : __( 'Table of contents', 'talindo-addons-for-elementor' );
		$toggle    = ! empty( $s['toggle_label'] ) ? (string) $s['toggle_label'] : __( 'Toggle table of contents', 'talindo-addons-for-elementor' );
		$has_icon  = ( $show_title && ! empty( $s['title_icon']['value'] ) );
		?>
		<div <?php $this->print_render_attribute_string( 'toc' ); ?>>
			<?php if ( 'page' === $progress ) : ?>
				<div class="xtra-toc__progress xtra-toc__progress--page" aria-hidden="true"><span class="xtra-toc__progress-bar"></span></div>
			<?php endif; ?>
			<nav class="xtra-toc__nav" aria-label="<?php echo esc_attr( $nav_label ); ?>">
				<?php if ( ( $show_title && ( '' !== $title || $has_icon ) ) || $collapsible ) : ?>
					<div class="xtra-toc__header">
						<?php if ( $show_title && ( '' !== $title || $has_icon ) ) : ?>
							<div class="xtra-toc__heading">
								<?php if ( $has_icon ) : ?>
									<span class="xtra-toc__icon" aria-hidden="true"><?php Icons_Manager::render_icon( $s['title_icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $title ) : ?>
									<<?php echo esc_attr( $tag ); ?> class="xtra-toc__title"><?php echo esc_html( $title ); ?></<?php echo esc_attr( $tag ); ?>>
								<?php endif; ?>
							</div>
						<?php endif; ?>
						<?php if ( $collapsible ) : ?>
							<button type="button" class="xtra-toc__toggle xtra-focusable" aria-expanded="true" aria-label="<?php echo esc_attr( $toggle ); ?>">
								<svg class="xtra-toc__chevron" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</button>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php if ( 'inline' === $progress ) : ?>
					<div class="xtra-toc__progress xtra-toc__progress--inline" aria-hidden="true"><span class="xtra-toc__progress-bar"></span></div>
				<?php endif; ?>
				<div class="xtra-toc__body">
					<div class="xtra-toc__scroll">
						<div class="xtra-toc__listwrap">
							<span class="xtra-toc__indicator" aria-hidden="true"></span>
							<div class="xtra-toc__root"></div>
						</div>
						<?php if ( 'yes' === ( $s['back_to_top'] ?? '' ) ) : ?>
							<a class="xtra-toc__top xtra-focusable" href="#"><?php echo esc_html( ! empty( $s['back_to_top_text'] ) ? $s['back_to_top_text'] : __( 'Back to top', 'talindo-addons-for-elementor' ) ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</nav>
		</div>
		<?php
	}
}
