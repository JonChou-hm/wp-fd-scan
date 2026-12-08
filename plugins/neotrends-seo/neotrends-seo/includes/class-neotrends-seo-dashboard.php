<?php
/**
 * Admin Dashboard: SEO Overview, Posts List Column, Dashboard Widget, and WebP Optimizer Page.
 *
 * @package NeoTrends_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NeoTrends_SEO_Dashboard {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_widget' ) );
		add_filter( 'manage_posts_columns', array( $this, 'add_seo_column' ) );
		add_action( 'manage_posts_custom_column', array( $this, 'render_seo_column' ), 10, 2 );
	}

	/**
	 * Enqueue admin CSS and JS strictly on NeoTrends SEO admin screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		$allowed_hooks = array(
			'toplevel_page_neotrends-seo',
			'neotrends-seo_page_neotrends-seo-webp',
		);

		if ( ! in_array( $hook_suffix, $allowed_hooks, true ) ) {
			return;
		}

		wp_enqueue_style(
			'neotrends-seo-admin-css',
			NEOTRENDS_SEO_URL . 'assets/css/admin-dashboard.css',
			array(),
			NEOTRENDS_SEO_VERSION
		);

		if ( 'neotrends-seo_page_neotrends-seo-webp' === $hook_suffix ) {
			wp_enqueue_script(
				'neotrends-seo-webp-js',
				NEOTRENDS_SEO_URL . 'assets/js/admin-webp.js',
				array(),
				NEOTRENDS_SEO_VERSION,
				true
			);

			wp_localize_script(
				'neotrends-seo-webp-js',
				'neotrendsSeoWebp',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'neotrends_seo_webp_nonce' ),
					'i18n'    => array(
						'scanning'         => __( 'Scanning...', 'neotrends-seo' ),
						'scanImages'       => __( 'Scan Images', 'neotrends-seo' ),
						'scanningLibrary'  => __( 'Scanning Media Library...', 'neotrends-seo' ),
						'readyToConvert'   => __( 'images ready to convert.', 'neotrends-seo' ),
						'allConverted'     => __( 'All scanned images are already in WebP format!', 'neotrends-seo' ),
						'converting'       => __( 'Converting...', 'neotrends-seo' ),
						'done'             => __( 'Done!', 'neotrends-seo' ),
						'saved'            => __( 'Saved:', 'neotrends-seo' ),
						'networkError'     => __( 'Network error. Please try again.', 'neotrends-seo' ),
						'errorPrefix'      => __( 'Error:', 'neotrends-seo' ),
					),
				)
			);
		}
	}

	/**
	 * Register plugin admin menu pages.
	 */
	public function add_admin_menu() {
		add_menu_page(
			__( 'NeoTrends SEO', 'neotrends-seo' ),
			__( 'NeoTrends SEO', 'neotrends-seo' ),
			'edit_posts',
			'neotrends-seo',
			array( $this, 'render_admin_page' ),
			'dashicons-chart-line',
			80
		);

		add_submenu_page(
			'neotrends-seo',
			__( 'SEO Overview', 'neotrends-seo' ),
			__( 'SEO Overview', 'neotrends-seo' ),
			'edit_posts',
			'neotrends-seo',
			array( $this, 'render_admin_page' )
		);

		add_submenu_page(
			'neotrends-seo',
			__( 'WebP Optimizer', 'neotrends-seo' ),
			__( 'WebP Optimizer', 'neotrends-seo' ),
			'manage_options',
			'neotrends-seo-webp',
			array( $this, 'render_webp_optimizer_page' )
		);
	}

	/**
	 * Render SEO Overview admin page.
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$total           = count( $posts );
		$has_keyword     = 0;
		$has_title       = 0;
		$has_description = 0;

		foreach ( $posts as $post ) {
			if ( ! empty( get_post_meta( $post->ID, '_neotrends_seo_focus_keyword', true ) ) ) {
				$has_keyword++;
			}
			if ( ! empty( get_post_meta( $post->ID, '_neotrends_seo_title', true ) ) ) {
				$has_title++;
			}
			if ( ! empty( get_post_meta( $post->ID, '_neotrends_seo_description', true ) ) ) {
				$has_description++;
			}
		}

		$sitemap_url = home_url( '/neotrends-sitemap.xml' );
		?>
		<div class="wrap neotrends-seo-wrap">
			<h1 class="neotrends-seo-title"><?php esc_html_e( 'NeoTrends SEO Overview', 'neotrends-seo' ); ?></h1>
			<p class="neotrends-seo-subtitle">
				<?php esc_html_e( 'SEO status of your latest published posts.', 'neotrends-seo' ); ?>
				&nbsp;|&nbsp;
				<?php esc_html_e( 'XML Sitemap:', 'neotrends-seo' ); ?>
				<a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $sitemap_url ); ?></a>
			</p>

			<div class="neotrends-seo-cards">
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num color-blue"><?php echo esc_html( $total ); ?></div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'Recent Posts', 'neotrends-seo' ); ?></div>
				</div>
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num color-green"><?php echo esc_html( $has_keyword ); ?></div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'With Focus Keyword', 'neotrends-seo' ); ?></div>
				</div>
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num <?php echo ( $has_title < $total ) ? 'color-amber' : 'color-green'; ?>"><?php echo esc_html( $has_title ); ?></div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'With Custom SEO Title', 'neotrends-seo' ); ?></div>
				</div>
				<div class="neotrends-seo-card">
					<div class="neotrends-seo-num <?php echo ( $has_description < $total ) ? 'color-red' : 'color-green'; ?>"><?php echo esc_html( $has_description ); ?></div>
					<div class="neotrends-seo-lbl"><?php esc_html_e( 'With Meta Description', 'neotrends-seo' ); ?></div>
				</div>
			</div>

			<table class="neotrends-seo-admin-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Post Title', 'neotrends-seo' ); ?></th>
						<th><?php esc_html_e( 'Focus Keyword', 'neotrends-seo' ); ?></th>
						<th><?php esc_html_e( 'SEO Title', 'neotrends-seo' ); ?></th>
						<th><?php esc_html_e( 'Meta Description', 'neotrends-seo' ); ?></th>
						<th><?php esc_html_e( 'Status', 'neotrends-seo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $posts ) ) : ?>
						<tr>
							<td colspan="5" class="neotrends-seo-empty"><?php esc_html_e( 'No published posts found.', 'neotrends-seo' ); ?></td>
						</tr>
					<?php else : ?>
						<?php
						foreach ( $posts as $post ) :
							$keyword   = get_post_meta( $post->ID, '_neotrends_seo_focus_keyword', true );
							$seo_title = get_post_meta( $post->ID, '_neotrends_seo_title', true );
							$seo_desc  = get_post_meta( $post->ID, '_neotrends_seo_description', true );

							$filled = 0;
							if ( ! empty( $keyword ) ) {
								$filled++;
							}
							if ( ! empty( $seo_title ) ) {
								$filled++;
							}
							if ( ! empty( $seo_desc ) ) {
								$filled++;
							}

							if ( 3 === $filled ) {
								$badge_class = 'seo-badge-good';
								$badge_text  = __( 'Complete', 'neotrends-seo' );
							} elseif ( $filled >= 1 ) {
								$badge_class = 'seo-badge-ok';
								$badge_text  = __( 'Partial', 'neotrends-seo' );
							} else {
								$badge_class = 'seo-badge-bad';
								$badge_text  = __( 'Missing', 'neotrends-seo' );
							}
							?>
							<tr>
								<td>
									<a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>">
										<?php echo esc_html( $post->post_title ); ?>
									</a>
								</td>
								<td>
									<?php echo ! empty( $keyword ) ? esc_html( $keyword ) : '<span class="muted">—</span>'; ?>
								</td>
								<td>
									<?php
									if ( ! empty( $seo_title ) ) {
										printf(
											'<span title="%1$s">%2$s</span>',
											esc_attr( $seo_title ),
											/* translators: %d: character count */
											esc_html( sprintf( __( 'Set (%d chars)', 'neotrends-seo' ), mb_strlen( $seo_title ) ) )
										);
									} else {
										echo '<span class="muted">—</span>';
									}
									?>
								</td>
								<td>
									<?php
									if ( ! empty( $seo_desc ) ) {
										printf(
											'<span title="%1$s">%2$s</span>',
											esc_attr( $seo_desc ),
											/* translators: %d: character count */
											esc_html( sprintf( __( 'Set (%d chars)', 'neotrends-seo' ), mb_strlen( $seo_desc ) ) )
										);
									} else {
										echo '<span class="muted">—</span>';
									}
									?>
								</td>
								<td>
									<span class="seo-badge <?php echo esc_attr( $badge_class ); ?>">
										<?php echo esc_html( $badge_text ); ?>
									</span>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Render WebP Image Optimizer admin page.
	 */
	public function render_webp_optimizer_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap neotrends-seo-wrap">
			<h1 class="neotrends-seo-title"><?php esc_html_e( 'WebP Image Optimizer', 'neotrends-seo' ); ?></h1>
			<?php
			if ( class_exists( 'NeoTrends_SEO_WebP' ) ) {
				$webp = new NeoTrends_SEO_WebP();
				$webp->render_optimizer_section();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Register Dashboard summary widget.
	 */
	public function register_dashboard_widget() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'neotrends_seo_overview_widget',
			__( 'NeoTrends SEO Overview', 'neotrends-seo' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render Dashboard summary widget.
	 */
	public function render_dashboard_widget() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'no_found_rows'  => true,
			)
		);

		$total     = count( $posts );
		$optimized = 0;
		$partial   = 0;
		$missing   = 0;

		foreach ( $posts as $post ) {
			$filled = 0;
			if ( ! empty( get_post_meta( $post->ID, '_neotrends_seo_focus_keyword', true ) ) ) {
				$filled++;
			}
			if ( ! empty( get_post_meta( $post->ID, '_neotrends_seo_title', true ) ) ) {
				$filled++;
			}
			if ( ! empty( get_post_meta( $post->ID, '_neotrends_seo_description', true ) ) ) {
				$filled++;
			}

			if ( 3 === $filled ) {
				$optimized++;
			} elseif ( $filled > 0 ) {
				$partial++;
			} else {
				$missing++;
			}
		}

		$pct   = $total > 0 ? (int) round( ( $optimized / $total ) * 100 ) : 0;
		$color = $pct >= 80 ? '#16a34a' : ( $pct >= 50 ? '#ca8a04' : '#dc2626' );
		?>
		<div style="text-align:center; padding:8px 0;">
			<div style="font-size:2.4rem; font-weight:800; color:<?php echo esc_attr( $color ); ?>;"><?php echo esc_html( $pct ); ?>%</div>
			<div style="font-size:12px; color:#64748b; font-weight:600; text-transform:uppercase;"><?php esc_html_e( 'SEO Optimization Rate', 'neotrends-seo' ); ?></div>
		</div>
		<div style="display:flex; justify-content:space-around; margin:12px 0; font-size:13px;">
			<span><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Complete: %d', 'neotrends-seo' ), $optimized ) ); ?></span>
			<span><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Partial: %d', 'neotrends-seo' ), $partial ) ); ?></span>
			<span><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Missing: %d', 'neotrends-seo' ), $missing ) ); ?></span>
		</div>
		<p style="text-align:center; margin-top:12px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=neotrends-seo' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'View Full Report', 'neotrends-seo' ); ?>
			</a>
		</p>
		<?php
	}

	/**
	 * Add SEO status column to Posts table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_seo_column( $columns ) {
		$columns['neotrends_seo_status'] = __( 'SEO', 'neotrends-seo' );
		return $columns;
	}

	/**
	 * Render SEO status badge in Posts list column.
	 *
	 * @param string $column  Column slug.
	 * @param int    $post_id Post ID.
	 */
	public function render_seo_column( $column, $post_id ) {
		if ( 'neotrends_seo_status' !== $column ) {
			return;
		}

		$filled = 0;
		if ( ! empty( get_post_meta( $post_id, '_neotrends_seo_focus_keyword', true ) ) ) {
			$filled++;
		}
		if ( ! empty( get_post_meta( $post_id, '_neotrends_seo_title', true ) ) ) {
			$filled++;
		}
		if ( ! empty( get_post_meta( $post_id, '_neotrends_seo_description', true ) ) ) {
			$filled++;
		}

		if ( 3 === $filled ) {
			echo '<span style="color:#16a34a; font-weight:700;">●</span> ' . esc_html__( 'OK', 'neotrends-seo' );
		} elseif ( $filled > 0 ) {
			echo '<span style="color:#ca8a04; font-weight:700;">●</span> ' . esc_html( $filled . '/3' );
		} else {
			echo '<span style="color:#dc2626; font-weight:700;">●</span> —';
		}
	}
}

new NeoTrends_SEO_Dashboard();
