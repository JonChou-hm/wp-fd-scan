<?php
/**
 * Post Navigation Widget
 *
 * Elementor widget for displaying previous/next post navigation.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class PostNavigationWidget
 *
 * Post navigation widget for Elementor.
 */
class PostNavigationWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-post-navigation';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Post Navigation', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-post-navigation';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'post', 'navigation', 'previous', 'next', 'pagination' );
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
	 * Register content controls.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_thumbnail',
			array(
				'label'        => esc_html__( 'Show Thumbnail', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_label',
			array(
				'label'        => esc_html__( 'Show Label', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'prev_label',
			array(
				'label'       => esc_html__( 'Previous Label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Previous', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Previous', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'show_label' => 'yes',
				),
			)
		);

		$this->add_control(
			'next_label',
			array(
				'label'       => esc_html__( 'Next Label', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Next', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Next', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'show_label' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_arrow',
			array(
				'label'        => esc_html__( 'Show Arrow', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_title',
			array(
				'label'        => esc_html__( 'Show Post Title', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'in_same_term',
			array(
				'label'        => esc_html__( 'In Same Category', 'sweipe-widgets-for-elementor' ),
				'description'  => esc_html__( 'Navigate only within the same category/taxonomy.', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'side-by-side',
				'options' => array(
					'side-by-side' => esc_html__( 'Side by Side', 'sweipe-widgets-for-elementor' ),
					'stacked'      => esc_html__( 'Stacked', 'sweipe-widgets-for-elementor' ),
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
		// General Style Section.
		$this->start_controls_section(
			'section_general_style',
			array(
				'label' => esc_html__( 'General', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'item_gap',
			array(
				'label'      => esc_html__( 'Gap Between Items', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 100,
						'step' => 1,
					),
					'em' => array(
						'min'  => 0,
						'max'  => 10,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="post-navigation"]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_background_control(
			'item_background',
			esc_html__( 'Item Background', 'sweipe-widgets-for-elementor' ),
			'[data-nav-item]'
		);

		$this->add_background_control(
			'item_hover_background',
			esc_html__( 'Item Hover Background', 'sweipe-widgets-for-elementor' ),
			'[data-nav-item]:hover'
		);

		$this->add_padding_control(
			'item_padding',
			esc_html__( 'Item Padding', 'sweipe-widgets-for-elementor' ),
			'[data-nav-item]'
		);

		$this->add_border_control(
			'item_border',
			'[data-nav-item]'
		);

		$this->add_border_radius_control(
			'item_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-nav-item]'
		);

		$this->add_box_shadow_control(
			'item_box_shadow',
			'[data-nav-item]'
		);

		$this->end_controls_section();

		// Label Style Section.
		$this->start_controls_section(
			'section_label_style',
			array(
				'label'     => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_label' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'label',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-nav-label]'
		);

		$this->add_color_control(
			'label_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-nav-label]'
		);

		$this->add_color_control(
			'label_hover_color',
			esc_html__( 'Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-nav-item]:hover [data-nav-label]'
		);

		$this->end_controls_section();

		// Title Style Section.
		$this->start_controls_section(
			'section_title_style',
			array(
				'label'     => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_title' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-nav-title]'
		);

		$this->add_color_control(
			'title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-nav-title]'
		);

		$this->add_color_control(
			'title_hover_color',
			esc_html__( 'Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-nav-item]:hover [data-nav-title]'
		);

		$this->end_controls_section();

		// Arrow Style Section.
		$this->start_controls_section(
			'section_arrow_style',
			array(
				'label'     => esc_html__( 'Arrow', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_arrow' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min'  => 10,
						'max'  => 50,
						'step' => 1,
					),
					'em' => array(
						'min'  => 0.5,
						'max'  => 3,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-arrow]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_color_control(
			'arrow_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-nav-arrow]'
		);

		$this->add_color_control(
			'arrow_hover_color',
			esc_html__( 'Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-nav-item]:hover [data-nav-arrow]'
		);

		$this->end_controls_section();

		// Thumbnail Style Section.
		$this->start_controls_section(
			'section_thumbnail_style',
			array(
				'label'     => esc_html__( 'Thumbnail', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_thumbnail' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'thumbnail_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 40,
						'max'  => 150,
						'step' => 1,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 60,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-nav-thumbnail]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_border_radius_control(
			'thumbnail_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-nav-thumbnail]'
		);

		$this->add_border_control(
			'thumbnail_border',
			'[data-nav-thumbnail]'
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		// Only show on singular posts/pages.
		if ( ! is_singular() ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				$this->render_editor_placeholder();
			}
			return;
		}

		$settings     = $this->get_settings_for_display();
		$in_same_term = 'yes' === $settings['in_same_term'];
		$taxonomy     = $this->get_post_taxonomy();

		$prev_post = get_previous_post( $in_same_term, '', $taxonomy );
		$next_post = get_next_post( $in_same_term, '', $taxonomy );

		// Don't render if no previous or next post.
		if ( ! $prev_post && ! $next_post ) {
			return;
		}

		$layout = $settings['layout'];

		?>
		<nav data-sweipe-widget="post-navigation" data-layout="<?php echo esc_attr( $layout ); ?>" aria-label="<?php esc_attr_e( 'Post navigation', 'sweipe-widgets-for-elementor' ); ?>">
			<?php
			if ( $prev_post ) {
				$this->render_nav_item( $prev_post, 'previous', $settings );
			} else {
				echo '<div data-nav-placeholder="previous"></div>';
			}

			if ( $next_post ) {
				$this->render_nav_item( $next_post, 'next', $settings );
			} else {
				echo '<div data-nav-placeholder="next"></div>';
			}
			?>
		</nav>
		<?php
	}

	/**
	 * Render a navigation item.
	 *
	 * @param \WP_Post $post     The post object.
	 * @param string   $type     Navigation type: 'previous' or 'next'.
	 * @param array    $settings Widget settings.
	 * @return void
	 */
	private function render_nav_item( \WP_Post $post, string $type, array $settings ): void {
		$show_thumbnail = 'yes' === $settings['show_thumbnail'];
		$show_label     = 'yes' === $settings['show_label'];
		$show_arrow     = 'yes' === $settings['show_arrow'];
		$show_title     = 'yes' === $settings['show_title'];

		$label      = 'previous' === $type ? $settings['prev_label'] : $settings['next_label'];
		$arrow      = 'previous' === $type ? '←' : '→';
		$rel        = 'previous' === $type ? 'prev' : 'next';
		$permalink  = get_permalink( $post );
		$title      = get_the_title( $post );
		$has_thumb  = $show_thumbnail && has_post_thumbnail( $post );

		?>
		<a data-nav-item="<?php echo esc_attr( $type ); ?>" href="<?php echo esc_url( $permalink ); ?>" rel="<?php echo esc_attr( $rel ); ?>">
			<?php if ( $show_arrow && 'previous' === $type ) : ?>
				<span data-nav-arrow aria-hidden="true"><?php echo esc_html( $arrow ); ?></span>
			<?php endif; ?>

			<?php if ( $has_thumb && 'previous' === $type ) : ?>
				<div data-nav-thumbnail>
					<?php echo get_the_post_thumbnail( $post, 'thumbnail', array( 'alt' => '' ) ); ?>
				</div>
			<?php endif; ?>

			<div data-nav-content>
				<?php if ( $show_label && $label ) : ?>
					<span data-nav-label><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>

				<?php if ( $show_title && $title ) : ?>
					<span data-nav-title><?php echo esc_html( $title ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( $has_thumb && 'next' === $type ) : ?>
				<div data-nav-thumbnail>
					<?php echo get_the_post_thumbnail( $post, 'thumbnail', array( 'alt' => '' ) ); ?>
				</div>
			<?php endif; ?>

			<?php if ( $show_arrow && 'next' === $type ) : ?>
				<span data-nav-arrow aria-hidden="true"><?php echo esc_html( $arrow ); ?></span>
			<?php endif; ?>
		</a>
		<?php
	}

	/**
	 * Get the appropriate taxonomy for the current post type.
	 *
	 * @return string
	 */
	private function get_post_taxonomy(): string {
		$post_type = get_post_type();

		if ( 'post' === $post_type ) {
			return 'category';
		}

		// Get the first hierarchical taxonomy for custom post types.
		$taxonomies = get_object_taxonomies( $post_type, 'objects' );

		foreach ( $taxonomies as $taxonomy ) {
			if ( $taxonomy->hierarchical ) {
				return $taxonomy->name;
			}
		}

		return 'category';
	}

	/**
	 * Render placeholder for the editor.
	 *
	 * @return void
	 */
	private function render_editor_placeholder(): void {
		?>
		<nav data-sweipe-widget="post-navigation" data-layout="side-by-side" aria-label="<?php esc_attr_e( 'Post navigation', 'sweipe-widgets-for-elementor' ); ?>">
			<a data-nav-item="previous" href="#" rel="prev">
				<span data-nav-arrow aria-hidden="true">&#8592;</span>
				<div data-nav-content>
					<span data-nav-label><?php esc_html_e( 'Previous', 'sweipe-widgets-for-elementor' ); ?></span>
					<span data-nav-title><?php esc_html_e( 'Previous Post Title', 'sweipe-widgets-for-elementor' ); ?></span>
				</div>
			</a>
			<a data-nav-item="next" href="#" rel="next">
				<div data-nav-content>
					<span data-nav-label><?php esc_html_e( 'Next', 'sweipe-widgets-for-elementor' ); ?></span>
					<span data-nav-title><?php esc_html_e( 'Next Post Title', 'sweipe-widgets-for-elementor' ); ?></span>
				</div>
				<span data-nav-arrow aria-hidden="true">&#8594;</span>
			</a>
		</nav>
		<?php
	}
}
