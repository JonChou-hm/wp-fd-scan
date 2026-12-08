<?php
namespace Xtra\Addons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core plugin singleton — bootstraps all subsystems.
 */
final class Plugin {

	private static ?Plugin $instance = null;

	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->load_dependencies();
		$this->register_hooks();
	}

	/**
	 * Load core class files.
	 */
	private function load_dependencies(): void {
		require_once XTRA_INC . 'Query_Guard.php';
		require_once XTRA_INC . 'Css.php';
		require_once XTRA_INC . 'Loader.php';
		require_once XTRA_INC . 'Assets_Manager.php';
		require_once XTRA_INC . 'Admin/Settings_Page.php';
		require_once XTRA_INC . 'Library/Library_Manager.php';
		require_once XTRA_INC . 'Extensions/Extension_Base.php';
	}

	/**
	 * Register all WordPress/Elementor hooks.
	 */
	private function register_hooks(): void {
		// Widget categories.
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_widget_categories' ) );

		// Widgets.
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );

		// Assets.
		Assets_Manager::instance()->init();

		// Extensions (Xtra Motion and others) — discovered from includes/Extensions/, each switchable in Settings.
		foreach ( Extensions\Extension_Base::discover() as $extension_class ) {
			if ( $extension_class::is_enabled() ) {
				$extension_class::instance()->init();
			}
		}

		// Template Library.
		Library\Library_Manager::instance()->init();

		// Admin.
		if ( is_admin() ) {
			Admin\Settings_Page::instance()->init();
		}

		// Post Grid AJAX — must be registered before wp_ajax_* actions fire (plugins_loaded).
		add_action( 'wp_ajax_xtra_post_grid_query',        array( $this, 'ajax_post_grid_query' ) );
		add_action( 'wp_ajax_nopriv_xtra_post_grid_query', array( $this, 'ajax_post_grid_query' ) );
	}

	/**
	 * AJAX handler for Post Grid filter and load-more.
	 * All query parameters are passed as POST data so no widget-ID lookup is needed.
	 */
	public function ajax_post_grid_query(): void {
		if ( ! check_ajax_referer( 'xtra_post_grid_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce.' ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		// Every value is sanitised here and then limited by Query_Guard: only viewable post types and taxonomies.
		$post_type    = Query_Guard::post_type( sanitize_key( wp_unslash( $_POST['post_type'] ?? 'post' ) ) );
		$per_page     = Query_Guard::per_page( absint( $_POST['posts_per_page'] ?? 6 ) );
		$page         = max( 1, absint( $_POST['page'] ?? 1 ) );
		$orderby      = Query_Guard::orderby( sanitize_key( wp_unslash( $_POST['orderby'] ?? 'date' ) ) );
		$order        = Query_Guard::order( sanitize_key( wp_unslash( $_POST['order'] ?? '' ) ) );
		$skin         = sanitize_html_class( wp_unslash( $_POST['card_skin'] ?? 'classic' ) );
		$category     = sanitize_title( wp_unslash( $_POST['category'] ?? '' ) );
		$taxonomy     = Query_Guard::taxonomy( sanitize_key( wp_unslash( $_POST['taxonomy'] ?? 'category' ) ), $post_type );
		$show_thumb   = 'yes' === sanitize_key( wp_unslash( $_POST['show_thumbnail'] ?? 'yes' ) ) ? 'yes' : '';
		$show_excerpt = 'yes' === sanitize_key( wp_unslash( $_POST['show_excerpt'] ?? 'yes' ) ) ? 'yes' : '';
		$show_meta    = 'yes' === sanitize_key( wp_unslash( $_POST['show_meta'] ?? 'yes' ) ) ? 'yes' : '';
		$rm_text      = sanitize_text_field( wp_unslash( $_POST['read_more_text'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $rm_text ) ) {
			$rm_text = __( 'Read More', 'talindo-addons-for-elementor' );
		}

		$query_args = array(
			'post_type'           => $post_type,
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'orderby'             => $orderby,
			'order'               => $order,
			'post_status'         => 'publish',
			'has_password'        => false,
			'ignore_sticky_posts' => true,
		);

		if ( $category && 'all' !== $category && $taxonomy ) {
			$query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $category,
				),
			);
		}

		$query    = new \WP_Query( $query_args );
		$settings = array(
			'show_thumbnail' => $show_thumb,
			'show_excerpt'   => $show_excerpt,
			'show_meta'      => $show_meta,
			'read_more_text' => $rm_text,
		);

		ob_start();
		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$this->render_post_grid_card( $settings, $skin );
			}
			wp_reset_postdata();
		}
		$html = ob_get_clean();

		wp_send_json_success(
			array(
				'html'      => $html,
				'max_pages' => (int) $query->max_num_pages,
				'found'     => (int) $query->found_posts,
			)
		);
	}

	/**
	 * Render a single post card — mirrors Post_Grid::output_card().
	 *
	 * @param array  $settings Widget display settings.
	 * @param string $skin     Card skin slug.
	 */
	private function render_post_grid_card( array $settings, string $skin ): void {
		$has_thumb   = 'yes' === $settings['show_thumbnail'] && has_post_thumbnail();
		$has_excerpt = 'yes' === $settings['show_excerpt'];
		$has_meta    = 'yes' === $settings['show_meta'];
		?>
		<article class="xtra-post-card xtra-post-card--<?php echo esc_attr( $skin ); ?>">
			<?php if ( $has_thumb ) : ?>
				<a class="xtra-post-card__thumb-link" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true">
					<?php the_post_thumbnail( 'large', array( 'class' => 'xtra-post-card__thumb', 'loading' => 'lazy' ) ); ?>
				</a>
			<?php endif; ?>

			<div class="xtra-post-card__body">
				<?php if ( $has_meta ) : ?>
					<div class="xtra-post-card__meta">
						<span class="xtra-post-card__date">
							<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
						</span>
						<span class="xtra-post-card__author"><?php echo esc_html( get_the_author() ); ?></span>
					</div>
				<?php endif; ?>

				<h3 class="xtra-post-card__title">
					<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
				</h3>

				<?php if ( $has_excerpt ) : ?>
					<p class="xtra-post-card__excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 18, '…' ) ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $settings['read_more_text'] ) ) : ?>
					<a class="xtra-post-card__read-more xtra-focusable" href="<?php the_permalink(); ?>">
						<?php echo esc_html( $settings['read_more_text'] ); ?>
					</a>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}

	/**
	 * Register custom Elementor widget categories.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
	 */
	public function register_widget_categories( \Elementor\Elements_Manager $elements_manager ): void {
		$elements_manager->add_category(
			'xtra-general',
			array(
				'title' => esc_html__( 'Xtra — General', 'talindo-addons-for-elementor' ),
				'icon'  => 'xtra-icon-xea',
			)
		);

		$elements_manager->add_category(
			'xtra-creative',
			array(
				'title' => esc_html__( 'Xtra — Creative', 'talindo-addons-for-elementor' ),
				'icon'  => 'xtra-icon-xea',
			)
		);

		$elements_manager->add_category(
			'xtra-dynamic',
			array(
				'title' => esc_html__( 'Xtra — Dynamic', 'talindo-addons-for-elementor' ),
				'icon'  => 'xtra-icon-xea',
			)
		);

		$elements_manager->add_category(
			'xtra-marketing',
			array(
				'title' => esc_html__( 'Xtra — Marketing', 'talindo-addons-for-elementor' ),
				'icon'  => 'xtra-icon-xea',
			)
		);
	}

	/**
	 * Register all enabled widgets with Elementor.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	public function register_widgets( \Elementor\Widgets_Manager $widgets_manager ): void {
		Loader::instance()->register( $widgets_manager );
	}
}
