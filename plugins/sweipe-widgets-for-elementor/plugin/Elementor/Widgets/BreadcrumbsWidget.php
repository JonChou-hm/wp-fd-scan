<?php
/**
 * Breadcrumbs Widget
 *
 * Elementor widget for displaying navigation breadcrumbs.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class BreadcrumbsWidget
 *
 * Breadcrumbs navigation widget for Elementor.
 */
class BreadcrumbsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-breadcrumbs';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Breadcrumbs', 'sweipe-widgets-for-elementor' );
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
		return array( 'sweipe', 'breadcrumbs', 'navigation', 'path', 'trail' );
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
			'home_text',
			array(
				'label'       => esc_html__( 'Home Text', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Home', 'sweipe-widgets-for-elementor' ),
				'placeholder' => esc_html__( 'Home', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'separator_type',
			array(
				'label'   => esc_html__( 'Separator Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'text',
				'options' => array(
					'text' => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
					'icon' => esc_html__( 'Icon', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'separator_text',
			array(
				'label'     => esc_html__( 'Separator Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '/',
				'condition' => array(
					'separator_type' => 'text',
				),
			)
		);

		$this->add_control(
			'separator_icon',
			array(
				'label'     => esc_html__( 'Separator Icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-chevron-right',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'separator_type' => 'icon',
				),
			)
		);

		$this->add_control(
			'show_home_icon',
			array(
				'label'        => esc_html__( 'Show Home Icon', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'home_icon',
			array(
				'label'     => esc_html__( 'Home Icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'default'   => array(
					'value'   => 'fas fa-home',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'show_home_icon' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_current',
			array(
				'label'        => esc_html__( 'Show Current Page', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'link_current',
			array(
				'label'        => esc_html__( 'Link Current Page', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array(
					'show_current' => 'yes',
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
			'alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'flex-start',
				'selectors' => array(
					'{{WRAPPER}} [data-breadcrumb-list]' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_spacing',
			array(
				'label'      => esc_html__( 'Item Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 50,
						'step' => 1,
					),
					'em' => array(
						'min'  => 0,
						'max'  => 5,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 8,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-breadcrumb-list]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Text Style Section.
		$this->start_controls_section(
			'section_text_style',
			array(
				'label' => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'text',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="breadcrumbs"]'
		);

		$this->add_color_control(
			'text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-breadcrumb-text]'
		);

		$this->end_controls_section();

		// Link Style Section.
		$this->start_controls_section(
			'section_link_style',
			array(
				'label' => esc_html__( 'Links', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'link_color',
			esc_html__( 'Link Color', 'sweipe-widgets-for-elementor' ),
			'[data-breadcrumb-link]'
		);

		$this->add_color_control(
			'link_hover_color',
			esc_html__( 'Link Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-breadcrumb-link]:hover'
		);

		$this->end_controls_section();

		// Separator Style Section.
		$this->start_controls_section(
			'section_separator_style',
			array(
				'label' => esc_html__( 'Separator', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'separator_color',
			esc_html__( 'Separator Color', 'sweipe-widgets-for-elementor' ),
			'[data-breadcrumb-separator]'
		);

		$this->add_responsive_control(
			'separator_size',
			array(
				'label'      => esc_html__( 'Separator Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min'  => 8,
						'max'  => 32,
						'step' => 1,
					),
					'em' => array(
						'min'  => 0.5,
						'max'  => 2,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 14,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-breadcrumb-separator]' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} [data-breadcrumb-separator] svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Current Page Style Section.
		$this->start_controls_section(
			'section_current_style',
			array(
				'label'     => esc_html__( 'Current Page', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_current' => 'yes',
				),
			)
		);

		$this->add_color_control(
			'current_color',
			esc_html__( 'Current Page Color', 'sweipe-widgets-for-elementor' ),
			'[data-breadcrumb-item][data-current] [data-breadcrumb-text]'
		);

		$this->add_control(
			'current_bold',
			array(
				'label'        => esc_html__( 'Bold', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'selectors'    => array(
					'{{WRAPPER}} [data-breadcrumb-item][data-current] [data-breadcrumb-text]' => 'font-weight: 600;',
				),
				'condition'    => array(
					'current_bold' => 'yes',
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
		$settings    = $this->get_settings_for_display();
		$breadcrumbs = $this->get_breadcrumbs( $settings );

		if ( empty( $breadcrumbs ) ) {
			return;
		}

		$separator = $this->get_separator_html( $settings );

		?>
		<nav data-sweipe-widget="breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'sweipe-widgets-for-elementor' ); ?>">
			<ol data-breadcrumb-list>
				<?php
				$count = count( $breadcrumbs );
				$index = 0;

				foreach ( $breadcrumbs as $crumb ) {
					++$index;
					$is_last = ( $index === $count );

					$this->render_breadcrumb_item( $crumb, $is_last, $settings );

					if ( ! $is_last ) {
						echo wp_kses( '<li data-breadcrumb-separator aria-hidden="true">' . $separator . '</li>', self::html_allowed() );
					}
				}
				?>
			</ol>
		</nav>
		<?php
	}

	/**
	 * Get breadcrumbs array based on current context.
	 *
	 * @param array $settings Widget settings.
	 * @return array<array{title: string, url: string, is_current: bool}>
	 */
	private function get_breadcrumbs( array $settings ): array {
		$breadcrumbs = array();

		// Add home.
		$home_title = $settings['home_text'];
		if ( 'yes' === $settings['show_home_icon'] && ! empty( $settings['home_icon']['value'] ) ) {
			$home_title = $this->get_icon_html( $settings['home_icon'] ) . ' ' . $home_title;
		}

		$breadcrumbs[] = array(
			'title'      => $home_title,
			'url'        => home_url( '/' ),
			'is_current' => is_front_page(),
		);

		// Don't continue if we're on the front page.
		if ( is_front_page() ) {
			return $breadcrumbs;
		}

		// Handle different page types.
		if ( is_home() ) {
			// Blog archive page.
			$posts_page_id = get_option( 'page_for_posts' );
			if ( $posts_page_id ) {
				$breadcrumbs[] = array(
					'title'      => get_the_title( $posts_page_id ),
					'url'        => get_permalink( $posts_page_id ),
					'is_current' => true,
				);
			} else {
				$breadcrumbs[] = array(
					'title'      => esc_html__( 'Blog', 'sweipe-widgets-for-elementor' ),
					'url'        => '',
					'is_current' => true,
				);
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			// Taxonomy archive.
			$term = get_queried_object();
			if ( $term ) {
				// Add parent terms.
				$ancestors = get_ancestors( $term->term_id, $term->taxonomy );
				$ancestors = array_reverse( $ancestors );

				foreach ( $ancestors as $ancestor_id ) {
					$ancestor      = get_term( $ancestor_id, $term->taxonomy );
					$breadcrumbs[] = array(
						'title'      => $ancestor->name,
						'url'        => get_term_link( $ancestor ),
						'is_current' => false,
					);
				}

				$breadcrumbs[] = array(
					'title'      => $term->name,
					'url'        => get_term_link( $term ),
					'is_current' => true,
				);
			}
		} elseif ( is_author() ) {
			// Author archive.
			$author        = get_queried_object();
			$breadcrumbs[] = array(
				'title'      => $author->display_name,
				'url'        => get_author_posts_url( $author->ID ),
				'is_current' => true,
			);
		} elseif ( is_date() ) {
			// Date archive.
			if ( is_year() ) {
				$breadcrumbs[] = array(
					'title'      => get_the_date( 'Y' ),
					'url'        => '',
					'is_current' => true,
				);
			} elseif ( is_month() ) {
				$breadcrumbs[] = array(
					'title'      => get_the_date( 'Y' ),
					'url'        => get_year_link( get_the_date( 'Y' ) ),
					'is_current' => false,
				);
				$breadcrumbs[] = array(
					'title'      => get_the_date( 'F' ),
					'url'        => '',
					'is_current' => true,
				);
			} elseif ( is_day() ) {
				$breadcrumbs[] = array(
					'title'      => get_the_date( 'Y' ),
					'url'        => get_year_link( get_the_date( 'Y' ) ),
					'is_current' => false,
				);
				$breadcrumbs[] = array(
					'title'      => get_the_date( 'F' ),
					'url'        => get_month_link( get_the_date( 'Y' ), get_the_date( 'm' ) ),
					'is_current' => false,
				);
				$breadcrumbs[] = array(
					'title'      => get_the_date( 'j' ),
					'url'        => '',
					'is_current' => true,
				);
			}
		} elseif ( is_search() ) {
			// Search results.
			$breadcrumbs[] = array(
				/* translators: %s: search query */
				'title'      => sprintf( esc_html__( 'Search: %s', 'sweipe-widgets-for-elementor' ), get_search_query() ),
				'url'        => '',
				'is_current' => true,
			);
		} elseif ( is_404() ) {
			// 404 page.
			$breadcrumbs[] = array(
				'title'      => esc_html__( 'Page Not Found', 'sweipe-widgets-for-elementor' ),
				'url'        => '',
				'is_current' => true,
			);
		} elseif ( is_singular() ) {
			// Single post, page, or custom post type.
			$post = get_queried_object();

			if ( 'post' === $post->post_type ) {
				// Regular post - add category.
				$categories = get_the_category( $post->ID );
				if ( ! empty( $categories ) ) {
					$category = $categories[0];

					// Add parent categories.
					$ancestors = get_ancestors( $category->term_id, 'category' );
					$ancestors = array_reverse( $ancestors );

					foreach ( $ancestors as $ancestor_id ) {
						$ancestor      = get_term( $ancestor_id, 'category' );
						$breadcrumbs[] = array(
							'title'      => $ancestor->name,
							'url'        => get_term_link( $ancestor ),
							'is_current' => false,
						);
					}

					$breadcrumbs[] = array(
						'title'      => $category->name,
						'url'        => get_term_link( $category ),
						'is_current' => false,
					);
				}
			} elseif ( 'page' !== $post->post_type ) {
				// Custom post type - add archive link if available.
				$post_type_obj = get_post_type_object( $post->post_type );
				if ( $post_type_obj && $post_type_obj->has_archive ) {
					$breadcrumbs[] = array(
						'title'      => $post_type_obj->labels->name,
						'url'        => get_post_type_archive_link( $post->post_type ),
						'is_current' => false,
					);
				}

				// Add taxonomy term if available.
				$taxonomies = get_object_taxonomies( $post->post_type, 'objects' );
				foreach ( $taxonomies as $taxonomy ) {
					if ( $taxonomy->hierarchical ) {
						$terms = get_the_terms( $post->ID, $taxonomy->name );
						if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
							$term          = $terms[0];
							$breadcrumbs[] = array(
								'title'      => $term->name,
								'url'        => get_term_link( $term ),
								'is_current' => false,
							);
							break;
						}
					}
				}
			} else {
				// Page - add ancestors.
				$ancestors = get_post_ancestors( $post->ID );
				$ancestors = array_reverse( $ancestors );

				foreach ( $ancestors as $ancestor_id ) {
					$breadcrumbs[] = array(
						'title'      => get_the_title( $ancestor_id ),
						'url'        => get_permalink( $ancestor_id ),
						'is_current' => false,
					);
				}
			}

			// Add current post/page.
			$breadcrumbs[] = array(
				'title'      => get_the_title( $post->ID ),
				'url'        => get_permalink( $post->ID ),
				'is_current' => true,
			);
		} elseif ( is_post_type_archive() ) {
			// Custom post type archive.
			$post_type_obj = get_queried_object();
			$breadcrumbs[] = array(
				'title'      => $post_type_obj->labels->name,
				'url'        => '',
				'is_current' => true,
			);
		}

		// Filter out current page if setting is disabled.
		if ( 'yes' !== $settings['show_current'] ) {
			$breadcrumbs = array_filter(
				$breadcrumbs,
				function ( $crumb ) {
					return ! $crumb['is_current'];
				}
			);
			$breadcrumbs = array_values( $breadcrumbs );

			// Mark last item as current for styling purposes.
			if ( ! empty( $breadcrumbs ) ) {
				$last_key                             = count( $breadcrumbs ) - 1;
				$breadcrumbs[ $last_key ]['is_current'] = true;
			}
		}

		return $breadcrumbs;
	}

	/**
	 * Render a single breadcrumb item.
	 *
	 * @param array $crumb    Breadcrumb data.
	 * @param bool  $is_last  Whether this is the last item.
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_breadcrumb_item( array $crumb, bool $is_last, array $settings ): void {
		$is_current     = $crumb['is_current'];
		$should_link    = ! empty( $crumb['url'] ) && ( ! $is_current || 'yes' === $settings['link_current'] );
		?>
		<li data-breadcrumb-item<?php echo $is_current ? ' data-current aria-current="page"' : ''; ?>>
			<?php if ( $should_link ) : ?>
				<a data-breadcrumb-link href="<?php echo esc_url( $crumb['url'] ); ?>">
					<?php echo wp_kses_post( $crumb['title'] ); ?>
				</a>
			<?php else : ?>
				<span data-breadcrumb-text><?php echo wp_kses_post( $crumb['title'] ); ?></span>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * Get separator HTML.
	 *
	 * @param array $settings Widget settings.
	 * @return string
	 */
	private function get_separator_html( array $settings ): string {
		if ( 'icon' === $settings['separator_type'] && ! empty( $settings['separator_icon']['value'] ) ) {
			return $this->get_icon_html( $settings['separator_icon'] );
		}

		return esc_html( $settings['separator_text'] );
	}

	/**
	 * Get icon HTML.
	 *
	 * @param array $icon Icon settings from Elementor ICONS control.
	 * @return string
	 */
	private function get_icon_html( array $icon ): string {
		if ( empty( $icon['value'] ) ) {
			return '';
		}

		if ( is_string( $icon['value'] ) ) {
			// Font Awesome icon.
			return '<i class="' . esc_attr( $icon['value'] ) . '" aria-hidden="true"></i>';
		}

		if ( is_array( $icon['value'] ) && ! empty( $icon['value']['url'] ) ) {
			// SVG icon.
			return '<img src="' . esc_url( $icon['value']['url'] ) . '" alt="" aria-hidden="true" />';
		}

		return '';
	}
}
