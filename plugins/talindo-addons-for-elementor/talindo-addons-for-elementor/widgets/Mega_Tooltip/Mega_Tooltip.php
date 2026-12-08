<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mega Tooltip widget — rich text tooltip with image, button and custom position.
 */
class Mega_Tooltip extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-mega-tooltip'; }
	public function get_title(): string { return esc_html__( 'Mega Tooltip', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-info-circle-o'; }
	public function get_categories(): array { return array( 'xtra-general' ); }
	public function get_keywords(): array { return array( 'tooltip', 'popover', 'hover', 'rich', 'mega', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/mega-tooltip/'; }
	public function get_script_depends(): array { return array( 'xtra-mega-tooltip' ); }
	public function get_style_depends(): array { return array( 'xtra-mega-tooltip', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_trigger_controls();
		$this->register_tooltip_controls();
		$this->register_style_controls();
	}

	private function register_trigger_controls(): void {

		$this->start_controls_section(
			'section_trigger',
			array(
				'label' => esc_html__( 'Trigger Element', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'trigger_type',
			array(
				'label'   => esc_html__( 'Trigger Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'text',
				'options' => array(
					'text'   => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
					'icon'   => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
					'button' => esc_html__( 'Button', 'talindo-addons-for-elementor' ),
					'image'  => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'trigger_text',
			array(
				'label'     => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => esc_html__( 'Hover me', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'trigger_type' => array( 'text', 'button' ) ),
			)
		);

		$this->add_control(
			'trigger_icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::ICONS,
				'default'   => array( 'value' => 'fas fa-info-circle', 'library' => 'fa-solid' ),
				'condition' => array( 'trigger_type' => array( 'icon', 'button' ) ),
			)
		);

		$this->add_control(
			'trigger_image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'trigger_type' => 'image' ),
			)
		);

		$this->add_control(
			'trigger_event',
			array(
				'label'   => esc_html__( 'Open On', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'hover',
				'options' => array(
					'hover' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ),
					'click' => esc_html__( 'Click', 'talindo-addons-for-elementor' ),
					'focus' => esc_html__( 'Focus', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_tooltip_controls(): void {

		$this->start_controls_section(
			'section_tooltip',
			array(
				'label' => esc_html__( 'Tooltip Content', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'content_type',
			array(
				'label'   => esc_html__( 'Content Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'text',
				'options' => array(
					'text'  => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
					'rich'  => esc_html__( 'Rich Text', 'talindo-addons-for-elementor' ),
					'media' => esc_html__( 'Image + Text', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'content_text',
			array(
				'label'     => esc_html__( 'Tooltip Text', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXTAREA,
				'default'   => esc_html__( 'This is a helpful tooltip message.', 'talindo-addons-for-elementor' ),
				'rows'      => 4,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'content_type' => array( 'text', 'media' ) ),
			)
		);

		$this->add_control(
			'content_html',
			array(
				'label'     => esc_html__( 'Rich Content', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::WYSIWYG,
				'default'   => '<strong>' . esc_html__( 'Pro tip!', 'talindo-addons-for-elementor' ) . '</strong><br>' . esc_html__( 'Add links, lists and formatting here.', 'talindo-addons-for-elementor' ),
				'condition' => array( 'content_type' => 'rich' ),
			)
		);

		$this->add_control(
			'content_image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'content_type' => 'media' ),
			)
		);

		$this->add_control(
			'content_title',
			array(
				'label'     => esc_html__( 'Tooltip Title', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '',
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'content_type' => array( 'rich', 'media' ) ),
			)
		);

		$this->add_control(
			'tooltip_position',
			array(
				'label'   => esc_html__( 'Position', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'top',
				'options' => array(
					'top'    => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'left'   => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right'  => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'auto'   => esc_html__( 'Auto (flip when clipped)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			// NOT 'animation': Elementor reserves that key — any value makes the widget wrapper `elementor-invisible` forever.
			'xtra_animation',
			array(
				'label'   => esc_html__( 'Animation', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'fade',
				'options' => array(
					'fade'     => esc_html__( 'Fade', 'talindo-addons-for-elementor' ),
					'scale'    => esc_html__( 'Scale', 'talindo-addons-for-elementor' ),
					'shift-up'   => esc_html__( 'Shift Up', 'talindo-addons-for-elementor' ),
					'shift-away' => esc_html__( 'Shift Away', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'max_width',
			array(
				'label'      => esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'default'    => array( 'size' => 280 ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 600 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-mega-tooltip__box' => 'max-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style_trigger',
			array(
				'label' => esc_html__( 'Trigger Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'trigger_typography', 'selector' => '{{WRAPPER}} .xtra-mega-tooltip__trigger' )
		);

		$this->add_control(
			'trigger_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-mega-tooltip__trigger' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'trigger_underline',
			array(
				'label'        => esc_html__( 'Dotted Underline', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'trigger_type' => 'text' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_tooltip',
			array(
				'label' => esc_html__( 'Tooltip Box', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'tooltip_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-mega-tooltip__box',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#1f2937' ),
				),
			)
		);

		$this->add_control(
			'tooltip_text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#f9fafb',
				'selectors' => array( '{{WRAPPER}} .xtra-mega-tooltip__box' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'tooltip_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '12', 'right' => '16', 'bottom' => '12', 'left' => '16', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-mega-tooltip__box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'tooltip_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '8', 'right' => '8', 'bottom' => '8', 'left' => '8', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-mega-tooltip__box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'tooltip_border', 'selector' => '{{WRAPPER}} .xtra-mega-tooltip__box' )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'           => 'tooltip_shadow',
				'selector'       => '{{WRAPPER}} .xtra-mega-tooltip__box',
				'fields_options' => array(
					'box_shadow_type' => array( 'default' => 'yes' ),
					'box_shadow'      => array( 'default' => array( 'horizontal' => 0, 'vertical' => 10, 'blur' => 30, 'spread' => 0, 'color' => 'rgba(0,0,0,0.3)' ) ),
				),
			)
		);

		$this->add_responsive_control(
			'tooltip_max_width',
			array(
				'label'      => esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vw' ),
				'default'    => array( 'size' => 280 ),
				'range'      => array( 'px' => array( 'min' => 100, 'max' => 600 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-mega-tooltip__box' => 'max-width: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		// ── Tooltip Typography ─────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_tooltip_text',
			array(
				'label' => esc_html__( 'Tooltip Content', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'tooltip_title_typography', 'label' => esc_html__( 'Title', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-mega-tooltip__title' )
		);

		$this->add_control(
			'tooltip_title_color',
			array(
				'label'     => esc_html__( 'Title Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-mega-tooltip__title' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'tooltip_body_typography', 'label' => esc_html__( 'Body Text', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-mega-tooltip__text, {{WRAPPER}} .xtra-mega-tooltip__html', 'separator' => 'before' )
		);

		$this->end_controls_section();

		// ── Trigger (Button-specific) ──────────────────────────────────────
		$this->start_controls_section(
			'section_style_trigger_btn',
			array(
				'label'     => esc_html__( 'Trigger Button Style', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'trigger_type' => 'button' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'trigger_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-mega-tooltip__trigger',
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			)
		);

		$this->add_responsive_control(
			'trigger_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-mega-tooltip__trigger' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'trigger_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-mega-tooltip__trigger' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$trigger_type  = isset( $settings['trigger_type'] ) ? sanitize_key( $settings['trigger_type'] ) : 'text';
		if ( ! in_array( $trigger_type, array( 'text', 'icon', 'button', 'image' ), true ) ) {
			$trigger_type = 'text';
		}
		$content_type  = isset( $settings['content_type'] ) ? sanitize_key( $settings['content_type'] ) : 'text';
		if ( ! in_array( $content_type, array( 'text', 'rich', 'media' ), true ) ) {
			$content_type = 'text';
		}
		$position      = esc_attr( $settings['tooltip_position'] ?? 'top' );
		$animation     = esc_attr( $settings['xtra_animation'] ?? 'fade' );
		$event         = esc_attr( $settings['trigger_event'] ?? 'hover' );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'         => 'xtra-mega-tooltip',
				'data-position' => $position,
				'data-animation'=> $animation,
				'data-event'    => $event,
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<span class="xtra-mega-tooltip__trigger<?php echo ( 'text' === $trigger_type && 'yes' === ( $settings['trigger_underline'] ?? 'yes' ) ) ? ' xtra-mega-tooltip__trigger--underline' : ''; ?>"
				role="<?php echo 'click' === $event ? 'button' : 'note'; ?>"
				tabindex="0"
				aria-describedby="xtra-tt-<?php echo esc_attr( $this->get_id() ); ?>"
				aria-expanded="false">
				<?php
				$trigger_icon_setting = isset( $settings['trigger_icon'] ) && is_array( $settings['trigger_icon'] ) ? $settings['trigger_icon'] : array();
				$icon_value      = isset( $trigger_icon_setting['value'] ) ? (string) $trigger_icon_setting['value'] : '';
				$icon_renderable = '' !== trim( $icon_value );

				if ( in_array( $trigger_type, array( 'icon', 'button' ), true ) && $icon_renderable ) {
					\Elementor\Icons_Manager::render_icon( $trigger_icon_setting, array( 'aria-hidden' => 'true' ) );
				} elseif ( 'icon' === $trigger_type && ! $icon_renderable ) {
					$icon_fallback = array(
						'value'   => 'fas fa-info-circle',
						'library' => 'fa-solid',
					);
					\Elementor\Icons_Manager::render_icon( $icon_fallback, array( 'aria-hidden' => 'true' ) );
				}

				if ( in_array( $trigger_type, array( 'text', 'button' ), true ) ) {
					$trigger_txt = isset( $settings['trigger_text'] ) ? (string) $settings['trigger_text'] : '';
					if ( '' !== $trigger_txt ) {
						echo esc_html( $trigger_txt );
					}
				}

				if ( 'image' === $trigger_type ) {
					$img = isset( $settings['trigger_image'] ) && is_array( $settings['trigger_image'] ) ? $settings['trigger_image'] : array();
					$url = isset( $img['url'] ) ? (string) $img['url'] : '';
					if ( '' === $url && ! empty( $img['id'] ) ) {
						$url = (string) wp_get_attachment_image_url( absint( $img['id'] ), 'full' );
					}
					if ( '' !== $url ) {
						printf(
							'<img class="xtra-mega-tooltip__trigger-media" src="%s" alt="" loading="lazy" decoding="async" />',
							esc_url( $url )
						);
					}
				}
				?>
			</span>

			<div class="xtra-mega-tooltip__box xtra-mega-tooltip__box--<?php echo esc_attr( $content_type ); ?>"
				id="xtra-tt-<?php echo esc_attr( $this->get_id() ); ?>"
				role="tooltip"
				aria-hidden="true">

				<?php if ( ! empty( $settings['content_title'] ) ) : ?>
				<strong class="xtra-mega-tooltip__title"><?php echo esc_html( $settings['content_title'] ); ?></strong>
				<?php endif; ?>

				<?php if ( 'media' === $content_type ) :
					$cimg = isset( $settings['content_image'] ) && is_array( $settings['content_image'] ) ? $settings['content_image'] : array();
					$c_url = isset( $cimg['url'] ) ? (string) $cimg['url'] : '';
					if ( '' === $c_url && ! empty( $cimg['id'] ) ) {
						$c_url = (string) wp_get_attachment_image_url( absint( $cimg['id'] ), 'full' );
					}
					if ( '' !== $c_url ) :
					?>
				<img class="xtra-mega-tooltip__image" src="<?php echo esc_url( $c_url ); ?>" alt="" loading="lazy">
				<?php
					endif;
				endif;
				?>

				<?php if ( 'rich' === $content_type && ! empty( $settings['content_html'] ) ) : ?>
				<div class="xtra-mega-tooltip__html"><?php echo wp_kses_post( $settings['content_html'] ); ?></div>
				<?php else : ?>
				<p class="xtra-mega-tooltip__text"><?php echo esc_html( $settings['content_text'] ?? '' ); ?></p>
				<?php endif; ?>

				<span class="xtra-mega-tooltip__arrow" data-popper-arrow aria-hidden="true"></span>
			</div>
		</div>
		<?php
	}
}
