<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scroll Story widget — NYT-style scrollytelling with sticky visuals and chapter-based content.
 */
class Scroll_Story extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-scroll-story'; }
	public function get_title(): string { return esc_html__( 'Scroll Story', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-scroll'; }
	public function get_categories(): array { return array( 'xtra-creative' ); }
	public function get_keywords(): array { return array( 'scroll', 'story', 'scrollytelling', 'sticky', 'chapters', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/scroll-story/'; }
	public function get_script_depends(): array { return array( 'xtra-scroll-story' ); }
	public function get_style_depends(): array { return array( 'xtra-scroll-story', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_chapters_controls();
		$this->register_settings_controls();
		$this->register_style_controls();
	}

	private function register_chapters_controls(): void {

		$this->start_controls_section(
			'section_chapters',
			array(
				'label' => esc_html__( 'Chapters', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Chapter Title', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Chapter Title', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'content',
			array(
				'label'   => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::WYSIWYG,
				'default' => '<p>' . esc_html__( 'Write your chapter content here. It appears as you scroll into view.', 'talindo-addons-for-elementor' ) . '</p>',
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'media_type',
			array(
				'label'   => esc_html__( 'Media Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'image',
				'options' => array(
					'image' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
					'color' => esc_html__( 'Color Background', 'talindo-addons-for-elementor' ),
					'none'  => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'default'   => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'media_type' => 'image' ),
			)
		);

		$repeater->add_control(
			'bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#f3f4f6',
				'condition' => array( 'media_type' => 'color' ),
			)
		);

		$this->add_control(
			'chapters',
			array(
				'label'       => esc_html__( 'Chapters', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'title' => esc_html__( 'Chapter One', 'talindo-addons-for-elementor' ),   'content' => esc_html__( 'Your first chapter.', 'talindo-addons-for-elementor' ),   'media_type' => 'image' ),
					array( 'title' => esc_html__( 'Chapter Two', 'talindo-addons-for-elementor' ),   'content' => esc_html__( 'Your second chapter.', 'talindo-addons-for-elementor' ),  'media_type' => 'color', 'bg_color' => '#ede9fe' ),
					array( 'title' => esc_html__( 'Chapter Three', 'talindo-addons-for-elementor' ), 'content' => esc_html__( 'Your third chapter.', 'talindo-addons-for-elementor' ),  'media_type' => 'image' ),
				),
				'title_field' => '{{ title }}',
			)
		);

		$this->end_controls_section();
	}

	private function register_settings_controls(): void {

		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Layout & Animation', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'image-right',
				'options' => array(
					'image-right' => esc_html__( 'Text Left, Image Right', 'talindo-addons-for-elementor' ),
					'image-left'  => esc_html__( 'Image Left, Text Right', 'talindo-addons-for-elementor' ),
					'full'        => esc_html__( 'Full Width (image bg)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			// NOT 'animation': Elementor reserves that key — any value makes the widget wrapper `elementor-invisible` forever.
			'xtra_animation',
			array(
				'label'   => esc_html__( 'Chapter Transition', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'fade',
				'options' => array(
					'fade'  => esc_html__( 'Fade', 'talindo-addons-for-elementor' ),
					'slide' => esc_html__( 'Slide Up', 'talindo-addons-for-elementor' ),
					'zoom'  => esc_html__( 'Zoom', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_progress',
			array(
				'label'        => esc_html__( 'Show Progress Bar', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_chapter_num',
			array(
				'label'        => esc_html__( 'Show Chapter Number', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_responsive_control(
			'media_col_width',
			array(
				'label'      => esc_html__( 'Media Column Width (%)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'default'    => array( 'size' => 50 ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 80 ) ),
				'condition'  => array( 'layout' => array( 'image-right', 'image-left' ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-scroll-story__media-col' => 'width: {{SIZE}}%;' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'progress_color',
			array(
				'label'     => esc_html__( 'Progress Bar Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-story__progress-fill' => 'background: {{VALUE}};' ),
				'condition' => array( 'show_progress' => 'yes' ),
			)
		);

		$this->add_control(
			'progress_track_color',
			array(
				'label'     => esc_html__( 'Progress Track Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#e5e7eb',
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-story__progress' => 'background: {{VALUE}};' ),
				'condition' => array( 'show_progress' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'progress_height',
			array(
				'label'     => esc_html__( 'Progress Bar Height', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px' ),
				'default'   => array( 'size' => 3 ),
				'range'     => array( 'px' => array( 'min' => 1, 'max' => 12 ) ),
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-story__progress' => 'height: {{SIZE}}{{UNIT}};' ),
				'condition' => array( 'show_progress' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// ── Typography ─────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_typography',
			array(
				'label' => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'chapter_num_typography', 'label' => esc_html__( 'Chapter Number', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-scroll-story__num' )
		);

		$this->add_control(
			'chapter_num_color',
			array(
				'label'     => esc_html__( 'Chapter Number Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-story__num' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'title_typography', 'label' => esc_html__( 'Title', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-scroll-story__title', 'separator' => 'before' )
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Title Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-story__title' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'content_typography', 'label' => esc_html__( 'Content', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-scroll-story__content', 'separator' => 'before' )
		);

		$this->add_control(
			'text_color',
			array(
				'label'     => esc_html__( 'Content Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-scroll-story__content' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Chapter Layout ─────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_chapter',
			array(
				'label' => esc_html__( 'Chapter Layout', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'chapter_padding',
			array(
				'label'      => esc_html__( 'Text Column Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'vh' ),
				'default'    => array( 'top' => '80', 'right' => '60', 'bottom' => '80', 'left' => '60', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-scroll-story__text-col' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'chapter_min_height',
			array(
				'label'      => esc_html__( 'Chapter Min Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'default'    => array( 'size' => 100, 'unit' => 'vh' ),
				'range'      => array( 'px' => array( 'min' => 200, 'max' => 2000 ), 'vh' => array( 'min' => 30, 'max' => 200 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-scroll-story__chapter' => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'chapter_bg',
				'label'    => esc_html__( 'Chapter Background', 'talindo-addons-for-elementor' ),
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-scroll-story__text-col',
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$layout    = esc_attr( $settings['layout'] ?? 'image-right' );
		$animation = esc_attr( $settings['xtra_animation'] ?? 'fade' );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'        => array( 'xtra-scroll-story', 'xtra-scroll-story--' . $layout ),
				'data-layout'  => $layout,
				'data-anim'    => $animation,
				'data-progress'=> ( 'yes' === ( $settings['show_progress'] ?? 'yes' ) ) ? '1' : '0',
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>

			<?php if ( 'yes' === ( $settings['show_progress'] ?? 'yes' ) ) : ?>
			<div class="xtra-scroll-story__progress" role="progressbar" aria-label="<?php esc_attr_e( 'Reading progress', 'talindo-addons-for-elementor' ); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
				<div class="xtra-scroll-story__progress-fill"></div>
			</div>
			<?php endif; ?>

			<div class="xtra-scroll-story__inner">
				<?php foreach ( $settings['chapters'] as $i => $chapter ) :
					$media_type = $chapter['media_type'] ?? 'image';
					$img_url    = ( 'image' === $media_type && ! empty( $chapter['image']['url'] ) ) ? $chapter['image']['url'] : '';
					$bg_color   = 'color' === $media_type ? \Xtra\Addons\Css::color( $chapter['bg_color'] ?? '' ) : '';
					$bg_image   = 'full' === $layout ? \Xtra\Addons\Css::url( $img_url ) : '';
					$num        = $i + 1;
				?>
				<div class="xtra-scroll-story__chapter" data-chapter="<?php echo absint( $num ); ?>">
					<?php if ( 'full' !== $layout ) : ?>
					<div class="xtra-scroll-story__media-col" style="<?php echo $bg_color ? 'background:' . esc_attr( $bg_color ) . ';' : ''; ?>">
						<div class="xtra-scroll-story__media xtra-scroll-story__media--<?php echo esc_attr( $animation ); ?>">
							<?php if ( $img_url ) : ?>
							<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $chapter['title'] ?? '' ); ?>" loading="lazy">
							<?php endif; ?>
						</div>
					</div>
					<?php endif; ?>

					<div class="xtra-scroll-story__text-col"<?php if ( $bg_image ) : ?> style="<?php echo esc_attr( 'background-image:' . $bg_image . ';background-size:cover;background-position:center;' ); ?>"<?php endif; ?>>
						<div class="xtra-scroll-story__text-inner">
							<?php if ( 'yes' === ( $settings['show_chapter_num'] ?? 'yes' ) ) : ?>
							<span class="xtra-scroll-story__num" aria-hidden="true"><?php echo esc_html( sprintf( '%02d', $num ) ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $chapter['title'] ) ) : ?>
							<h2 class="xtra-scroll-story__title"><?php echo esc_html( $chapter['title'] ); ?></h2>
							<?php endif; ?>
							<div class="xtra-scroll-story__content">
								<?php echo wp_kses_post( $chapter['content'] ?? '' ); ?>
							</div>
						</div>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
