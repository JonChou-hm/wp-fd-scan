<?php
/**
 * Pricing Table Widget
 *
 * Elementor widget for displaying pricing tables.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Icons_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Typography;

/**
 * Class PricingTableWidget
 *
 * Pricing table widget for Elementor.
 */
class PricingTableWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-pricing-table';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Pricing Table', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-price-table';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'pricing', 'table', 'price', 'plan' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_header_controls();
		$this->register_price_controls();
		$this->register_features_controls();
		$this->register_button_controls();
		$this->register_style_controls();
	}

	/**
	 * Register header controls.
	 *
	 * @return void
	 */
	private function register_header_controls(): void {
		$this->start_controls_section(
			'section_header',
			array(
				'label' => esc_html__( 'Header', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'title_eyebrow',
			array(
				'label'       => esc_html__( 'Eyebrow', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Small label above the plan name.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Basic Plan', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'subtitle',
			array(
				'label'   => esc_html__( 'Subtitle', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'For individuals', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'is_featured',
			array(
				'label'        => esc_html__( 'Featured/Popular', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'featured_badge_text',
			array(
				'label'     => esc_html__( 'Badge Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Popular', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'is_featured' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register price controls.
	 *
	 * @return void
	 */
	private function register_price_controls(): void {
		$this->start_controls_section(
			'section_price',
			array(
				'label' => esc_html__( 'Price', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'currency',
			array(
				'label'   => esc_html__( 'Currency Symbol', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '$',
			)
		);

		$this->add_control(
			'price',
			array(
				'label'   => esc_html__( 'Price', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '29',
			)
		);

		$this->add_control(
			'period',
			array(
				'label'   => esc_html__( 'Period', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( '/month', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'period_position',
			array(
				'label'   => esc_html__( 'Period Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inline',
				'choices' => array(
					'inline' => esc_html__( 'Next to the price', 'sweipe-widgets-for-elementor' ),
					'below'  => esc_html__( 'On its own line below', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'original_price',
			array(
				'label'       => esc_html__( 'Original Price', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Show a strikethrough price for discounts.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register features controls.
	 *
	 * @return void
	 */
	private function register_features_controls(): void {
		$this->start_controls_section(
			'section_features',
			array(
				'label' => esc_html__( 'Features', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'feature_text',
			array(
				'label'   => esc_html__( 'Feature', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Feature item', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'feature_icon',
			array(
				'label'   => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-check',
					'library' => 'fa-solid',
				),
			)
		);

		$repeater->add_control(
			'feature_available',
			array(
				'label'        => esc_html__( 'Available', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'features_list',
			array(
				'label'       => esc_html__( 'Features', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'feature_text'      => esc_html__( '10 Users', 'sweipe-widgets-for-elementor' ),
						'feature_available' => 'yes',
					),
					array(
						'feature_text'      => esc_html__( '5GB Storage', 'sweipe-widgets-for-elementor' ),
						'feature_available' => 'yes',
					),
					array(
						'feature_text'      => esc_html__( 'Email Support', 'sweipe-widgets-for-elementor' ),
						'feature_available' => 'yes',
					),
					array(
						'feature_text'      => esc_html__( 'Priority Support', 'sweipe-widgets-for-elementor' ),
						'feature_available' => '',
					),
				),
				'title_field' => '{{{ feature_text }}}',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register button controls.
	 *
	 * @return void
	 */
	private function register_button_controls(): void {
		$this->start_controls_section(
			'section_button',
			array(
				'label' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'   => esc_html__( 'Button Text', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Get Started', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_link',
			array(
				'label'       => esc_html__( 'Button Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://your-link.com', 'sweipe-widgets-for-elementor' ),
				'default'     => array(
					'url' => '#',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register style controls.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		// Card Style Section.
		$this->start_controls_section(
			'section_card_style',
			array(
				'label' => esc_html__( 'Card', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'card_max_width',
			array(
				'label'       => esc_html__( 'Max Width', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%' ),
				'range'       => array(
					'px' => array(
						'min' => 200,
						'max' => 900,
					),
					'%'  => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'description' => esc_html__( 'Capped at 400px; 100% fills a column.', 'sweipe-widgets-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} [data-sweipe-widget]' => '--sweipe-pricing-max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'       => esc_html__( 'Accent', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'description' => esc_html__( 'Ring, badge, ticks and CTA together.', 'sweipe-widgets-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} [data-sweipe-widget]' => '--sweipe-color-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'tier_style',
			array(
				'label'   => esc_html__( 'Tier Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'card',
				'options' => array(
					'card'  => esc_html__( 'Card', 'sweipe-widgets-for-elementor' ),
					'ruled' => esc_html__( 'Ruled (no card)', 'sweipe-widgets-for-elementor' ),
					'bare'  => esc_html__( 'Bare', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'rule_color',
			array(
				'label'       => esc_html__( 'Rule Color', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'description' => esc_html__( 'The line above a ruled tier.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'tier_style' => 'ruled',
				),
				'selectors'   => array(
					'{{WRAPPER}} [data-sweipe-widget]' => '--sweipe-color-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'featured_treatment',
			array(
				'label'     => esc_html__( 'Featured Treatment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'badge',
				'options'   => array(
					'badge'       => esc_html__( 'Badge + ring', 'sweipe-widgets-for-elementor' ),
					'border'      => esc_html__( 'Ring only', 'sweipe-widgets-for-elementor' ),
					'accent-rule' => esc_html__( 'Accent rule on top', 'sweipe-widgets-for-elementor' ),
					'scale'       => esc_html__( 'Scale up', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'is_featured' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'content_align',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} [data-pricing-header]' => 'text-align: {{VALUE}};',
					'{{WRAPPER}} [data-pricing-price]'  => 'text-align: {{VALUE}};',
					'{{WRAPPER}} [data-pricing-button]' => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_position',
			array(
				'label'       => esc_html__( 'Button Position', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'bottom',
				'options'     => array(
					'bottom' => esc_html__( 'Below the features', 'sweipe-widgets-for-elementor' ),
					'top'    => esc_html__( 'Above the features', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'Visual order only; reading order kept.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'button_width',
			array(
				'label'   => esc_html__( 'Button Width', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'block',
				'options' => array(
					'block'  => esc_html__( 'Full width', 'sweipe-widgets-for-elementor' ),
					'inline' => esc_html__( 'Fit to the label', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'card_hover',
			array(
				'label'   => esc_html__( 'Hover Effect', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'lift',
				'options' => array(
					'lift' => esc_html__( 'Lift', 'sweipe-widgets-for-elementor' ),
					'none' => esc_html__( 'None', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		// No default: add_color_control() always writes 'default' AND 'selectors', so a
		// non-empty one here is emitted at (0,4,0) with no media query on every instance
		// and hard-locks the card opaque white — pricing-table.css:18's
		// var(--sweipe-layout-content-bg, #fff) has never once applied.
		$this->add_background_control(
			'card_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-table]'
		);

		$this->add_padding_control(
			'card_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-table]'
		);

		$this->add_border_control( 'card_border', '[data-pricing-table]' );

		$this->add_border_radius_control(
			'card_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-table]'
		);

		$this->add_box_shadow_control( 'card_box_shadow', '[data-pricing-table]' );

		$this->end_controls_section();

		// Header Style Section.
		$this->start_controls_section(
			'section_header_style',
			array(
				'label' => esc_html__( 'Header', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'header_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-header]'
		);

		$this->add_padding_control(
			'header_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-header]'
		);

		$this->add_typography_section(
			'eyebrow',
			esc_html__( 'Eyebrow Typography', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-eyebrow]'
		);

		$this->add_color_control(
			'eyebrow_color',
			esc_html__( 'Eyebrow Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-eyebrow]'
		);

		$this->add_typography_section(
			'title',
			esc_html__( 'Title Typography', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-title]'
		);

		$this->add_color_control(
			'title_color',
			esc_html__( 'Title Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-title]'
		);

		$this->add_typography_section(
			'subtitle',
			esc_html__( 'Subtitle Typography', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-subtitle]'
		);

		$this->add_color_control(
			'subtitle_color',
			esc_html__( 'Subtitle Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-subtitle]'
		);

		$this->end_controls_section();

		// Price Style Section.
		$this->start_controls_section(
			'section_price_style',
			array(
				'label' => esc_html__( 'Price', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'price_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			// The digits carry their own colour in the sheet, so targeting only the
			// container meant this control never reached them — a direct declaration
			// beats inheritance. Both, so the period follows the price by default.
			'[data-pricing-price], {{WRAPPER}} [data-pricing-amount]'
		);

		$this->add_responsive_control(
			'price_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 100,
					),
				),
				// No default: a desktop-only default on a responsive control is emitted
				// with no media query at all, so it beat pricing-table.css:187's
				// @media (max-width:640px) shrink to 2.5rem — the mobile price has
				// never been smaller than the desktop one. The sheet owns the default.
				'selectors'  => array(
					'{{WRAPPER}} [data-pricing-amount]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		// font_size is excluded on purpose: Size above is the responsive control for it,
		// and a group-control copy would give the panel two fields writing one property.
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'amount_typography',
				'label'    => esc_html__( 'Price Typography', 'sweipe-widgets-for-elementor' ),
				'selector' => '{{WRAPPER}} [data-pricing-amount]',
				'exclude'  => array( 'font_size' ),
			)
		);

		$this->add_color_control(
			'currency_color',
			esc_html__( 'Currency Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-currency]'
		);

		$this->add_responsive_control(
			'currency_size',
			array(
				'label'      => esc_html__( 'Currency Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-pricing-currency]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_typography_section(
			'period',
			esc_html__( 'Period Typography', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-period]'
		);

		$this->add_color_control(
			'period_color',
			esc_html__( 'Period Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-period]'
		);

		$this->add_color_control(
			'original_price_color',
			esc_html__( 'Original Price Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-original]'
		);

		$this->end_controls_section();

		// Features Style Section.
		$this->start_controls_section(
			'section_features_style',
			array(
				'label' => esc_html__( 'Features', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'features',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-feature]'
		);

		$this->add_color_control(
			'features_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-feature]'
		);

		$this->add_color_control(
			'features_unavailable_color',
			esc_html__( 'Unavailable Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-feature][data-unavailable]'
		);

		$this->add_color_control(
			'features_icon_color',
			esc_html__( 'Icon Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-feature] [data-feature-icon]'
		);

		$this->add_color_control(
			'features_icon_unavailable_color',
			esc_html__( 'Unavailable Icon Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-feature][data-unavailable] [data-feature-icon]'
		);

		$this->add_responsive_control(
			'features_gap',
			array(
				'label'      => esc_html__( 'Gap Between Features', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-pricing-features]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_padding_control(
			'features_row_padding',
			esc_html__( 'Row Padding', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-feature]'
		);

		$this->add_control(
			'features_unavailable_style',
			array(
				'label'   => esc_html__( 'Excluded Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'muted',
				'options' => array(
					'muted'  => esc_html__( 'Muted', 'sweipe-widgets-for-elementor' ),
					'strike' => esc_html__( 'Muted + strikethrough', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'features_divider',
			array(
				'label'     => esc_html__( 'Row Dividers', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'features_divider_color',
			array(
				'label'     => esc_html__( 'Divider Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'condition' => array(
					'features_divider' => 'yes',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-pricing-feature] + [data-pricing-feature]' => 'border-top-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// Button Style Section.
		$this->start_controls_section(
			'section_button_style',
			array(
				'label' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-button]'
		);

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-button]'
		);

		$this->add_background_control(
			'button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-button]'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_hover_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-button]:hover'
		);

		$this->add_background_control(
			'button_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-button]:hover'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-button]'
		);

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-button]'
		);

		// Without this a secondary CTA — a white button on a white card, which is
		// how a non-featured tier is usually drawn — has no edge at all.
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'button_border',
				'selector' => '{{WRAPPER}} [data-pricing-button]',
			)
		);

		$this->end_controls_section();

		// Featured Badge Style Section.
		$this->start_controls_section(
			'section_badge_style',
			array(
				'label'     => esc_html__( 'Featured Badge', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'is_featured' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'badge',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-badge]'
		);

		$this->add_color_control(
			'badge_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-badge]'
		);

		$this->add_background_control(
			'badge_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-badge]'
		);

		$this->add_padding_control(
			'badge_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-badge]'
		);

		$this->add_border_radius_control(
			'badge_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-pricing-badge]'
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

		$is_featured = 'yes' === $settings['is_featured'];

		$button_link = $settings['button_link'];
		$button_url  = ! empty( $button_link['url'] ) ? $button_link['url'] : '#';

		$modes = sprintf(
			' data-tier-style="%s" data-featured-treatment="%s" data-card-hover="%s"',
			esc_attr( $settings['tier_style'] ?? 'card' ),
			esc_attr( $settings['featured_treatment'] ?? 'badge' ),
			esc_attr( $settings['card_hover'] ?? 'lift' )
		);

		if ( 'top' === ( $settings['button_position'] ?? 'bottom' ) ) {
			$modes .= ' data-button-position="top"';
		}

		if ( 'yes' === ( $settings['features_divider'] ?? '' ) ) {
			$modes .= ' data-features-divider';
		}

		if ( 'strike' === ( $settings['features_unavailable_style'] ?? 'muted' ) ) {
			$modes .= ' data-unavailable-style="strike"';
		}

		if ( 'below' === ( $settings['period_position'] ?? 'inline' ) ) {
			$modes .= ' data-period-position="below"';
		}

		if ( 'inline' === ( $settings['button_width'] ?? 'block' ) ) {
			$modes .= ' data-button-width="inline"';
		}

		// $modes is assembled entirely from esc_attr() calls above.
		echo wp_kses_post( '<div data-sweipe-widget="pricing-table"' . $modes . '>' );
		?>
			<div data-pricing-table <?php echo $is_featured ? 'data-featured' : ''; ?>>
				<?php if ( $is_featured && ! empty( $settings['featured_badge_text'] ) ) : ?>
					<div data-pricing-badge><?php echo esc_html( $settings['featured_badge_text'] ); ?></div>
				<?php endif; ?>

				<div data-pricing-header>
					<?php if ( ! empty( $settings['title_eyebrow'] ) ) : ?>
						<div data-pricing-eyebrow><?php echo esc_html( $settings['title_eyebrow'] ); ?></div>
					<?php endif; ?>

					<?php if ( ! empty( $settings['title'] ) ) : ?>
						<h3 data-pricing-title><?php echo esc_html( $settings['title'] ); ?></h3>
					<?php endif; ?>

					<?php if ( ! empty( $settings['subtitle'] ) ) : ?>
						<div data-pricing-subtitle><?php echo esc_html( $settings['subtitle'] ); ?></div>
					<?php endif; ?>
				</div>

				<div data-pricing-price>
					<?php if ( ! empty( $settings['original_price'] ) ) : ?>
						<span data-pricing-original>
							<?php echo esc_html( $settings['currency'] . $settings['original_price'] ); ?>
						</span>
					<?php endif; ?>

					<?php
					// The currency, the amount and the period are inline, so a newline between
					// them in the template renders as a real space: "$29" came out as "$ 29",
					// a ~6px gap at a 48px price, on top of the margins the sheet already sets.
					// Assembled as one string so the source stays readable without emitting it.
					// An empty currency used to still emit the span, and its margin-right
					// pushed the amount 2px off the alignment everything else follows.
					$price_html = '';
					if ( '' !== (string) ( $settings['currency'] ?? '' ) ) {
						$price_html = '<span data-pricing-currency>' . esc_html( $settings['currency'] ) . '</span>';
					}
					$price_html .= '<span data-pricing-amount>' . esc_html( $settings['price'] ) . '</span>';
					if ( ! empty( $settings['period'] ) ) {
						$price_html .= '<span data-pricing-period>' . esc_html( $settings['period'] ) . '</span>';
					}
					echo wp_kses_post( $price_html );
					?>
				</div>

				<?php if ( ! empty( $settings['features_list'] ) ) : ?>
					<ul data-pricing-features>
						<?php foreach ( $settings['features_list'] as $feature ) : ?>
							<li data-pricing-feature <?php echo 'yes' !== $feature['feature_available'] ? 'data-unavailable' : ''; ?>>
								<?php if ( ! empty( $feature['feature_icon']['value'] ) ) : ?>
									<span data-feature-icon>
										<?php Icons_Manager::render_icon( $feature['feature_icon'], array( 'aria-hidden' => 'true' ) ); ?>
									</span>
								<?php endif; ?>
								<span data-feature-text><?php echo esc_html( $feature['feature_text'] ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php if ( ! empty( $settings['button_text'] ) ) : ?>
					<a href="<?php echo esc_url( $button_url ); ?>"
						data-pricing-button
						<?php echo ! empty( $button_link['is_external'] ) ? 'target="_blank"' : ''; ?>
						<?php echo ! empty( $button_link['nofollow'] ) ? 'rel="nofollow"' : ''; ?>>
						<?php echo esc_html( $settings['button_text'] ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
