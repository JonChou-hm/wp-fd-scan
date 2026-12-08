<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A short checklist for new sites, with one-click creation of the pages
 * that shortcode-based features (My Namelist, Compare, Sibling finder,
 * Root Dictionary) need before they exist on the front end.
 *
 * Page creation is idempotent by design: before creating anything it looks
 * for an existing page (any status) that already contains that shortcode,
 * so clicking twice - or having built the page by hand already - never
 * produces a duplicate.
 *
 * Adding a page to a menu is deliberately NOT automated: classic themes use
 * menu objects and block themes use a navigation block, and silently
 * editing either risks reshuffling a site owner's navigation. The screen
 * links to the right place instead.
 */
class WPNED_Getting_Started {

	private static $instance = null;

	const CREATE_ACTION = 'wpned_create_pages';
	const NONCE_ACTION  = 'wpned_getting_started_nonce';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_admin_page' ) );
		add_action( 'admin_post_' . self::CREATE_ACTION, array( $this, 'handle_create' ) );
	}

	public function add_admin_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Getting Started', 'estasoft-name-catalog' ),
			__( 'Getting Started', 'estasoft-name-catalog' ),
			'edit_pages',
			'wpned-getting-started',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Features added recently and exactly where a site owner finds each one.
	 *
	 * @return array<int, array{title:string, where:string}>
	 */
	public static function whats_new() {
		return array(
			array(
				'title' => __( 'Share my list / names we both like', 'estasoft-name-catalog' ),
				'where'  => __( 'A "Share my list" button appears on your My Namelist page (the page with [wpned_favorites]) once a visitor has saved a name.', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Name Combination Checker', 'estasoft-name-catalog' ),
				'where'  => __( 'Create the page below (or add [wpned_name_combo] to any page).', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Kurdish A-Z bar', 'estasoft-name-catalog' ),
				'where'  => __( 'Settings > Display > A-Z bar alphabet.', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Import aliases and Merge Terms', 'estasoft-name-catalog' ),
				'where'  => __( 'Settings > Import, and Estasoft Name Catalog > Tools > Merge Terms.', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Share previews (Open Graph / Twitter)', 'estasoft-name-catalog' ),
				'where'  => __( 'Settings > SEO.', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Data Quality', 'estasoft-name-catalog' ),
				'where'  => __( 'Estasoft Name Catalog > Tools > Data Quality: which names are missing a meaning, gender, origin, pronunciation or root, with a link to fix each group.', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Swipe mode', 'estasoft-name-catalog' ),
				'where'  => __( 'Create the "Swipe Names" page below (or add [wpned_swipe] to any page; add gender="boy" or origin="kurdish" to narrow it).', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Shortcode builder', 'estasoft-name-catalog' ),
				'where'  => __( 'Further down this page: pick a feature, set its options, copy the shortcode.', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Editor blocks', 'estasoft-name-catalog' ),
				'where'  => __( 'In the block editor, click the + and search for "name directory" or the feature\'s name (for example "Swipe names"). Options are in the sidebar.', 'estasoft-name-catalog' ),
			),
			array(
				'title' => __( 'Undo last import', 'estasoft-name-catalog' ),
				'where'  => __( 'At the bottom of Estasoft Name Catalog > Import Names. Moves the names the last import created to the Trash.', 'estasoft-name-catalog' ),
			),
			// NEW-FEATURES-END
		);
	}

	/**
	 * @return array<string, array{title:string, shortcode:string, description:string}>
	 */
	public static function recommended_pages() {
		return array(
			'favorites' => array(
				'title'       => __( 'My Namelist', 'estasoft-name-catalog' ),
				'shortcode'   => 'wpned_favorites',
				'description' => __( 'Visitors\' saved names, with a print button.', 'estasoft-name-catalog' ),
			),
			'compare'   => array(
				'title'       => __( 'Compare Names', 'estasoft-name-catalog' ),
				'shortcode'   => 'wpned_compare',
				'description' => __( 'Side-by-side comparison of 2-3 names.', 'estasoft-name-catalog' ),
			),
			'sibling'   => array(
				'title'       => __( 'Sibling Name Finder', 'estasoft-name-catalog' ),
				'shortcode'   => 'wpned_sibling_generator',
				'description' => __( 'Suggests names that go well with a chosen one.', 'estasoft-name-catalog' ),
			),
			'roots'     => array(
				'title'       => __( 'Root Dictionary', 'estasoft-name-catalog' ),
				'shortcode'   => 'wpned_roots',
				'description' => __( 'Every root that names are built from, A to Z.', 'estasoft-name-catalog' ),
			),
			'swipe'     => array(
				'title'       => __( 'Swipe Names', 'estasoft-name-catalog' ),
				'shortcode'   => 'wpned_swipe',
				'description' => __( 'Swipe through random names on a phone and save the ones you like.', 'estasoft-name-catalog' ),
			),
			'combo'     => array(
				'title'       => __( 'Name Combination Checker', 'estasoft-name-catalog' ),
				'shortcode'   => 'wpned_name_combo',
				'description' => __( 'A light-hearted check of how a first, middle and last name sound together.', 'estasoft-name-catalog' ),
			),
		);
	}

	/**
	 * ID of any existing page (draft, private, etc. included) whose
	 * content already contains the given shortcode, or 0.
	 *
	 * @param string $shortcode Tag without brackets.
	 * @return int
	 */
	public static function find_page_with_shortcode( $shortcode ) {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( '[' . $shortcode ) . '%';

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ( 'publish', 'draft', 'pending', 'private', 'future' ) AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
				$like
			)
		);
	}

	/**
	 * Creates the recommended pages that don't exist yet.
	 *
	 * @param string[]|null $only Limit to these keys (null = all).
	 * @return array{created:string[], existing:string[], failed:string[]}
	 */
	public static function create_missing( $only = null ) {
		$result = array(
			'created'  => array(),
			'existing' => array(),
			'failed'   => array(),
		);

		foreach ( self::recommended_pages() as $key => $page ) {
			if ( null !== $only && ! in_array( $key, $only, true ) ) {
				continue;
			}

			if ( self::find_page_with_shortcode( $page['shortcode'] ) ) {
				$result['existing'][] = $key;
				continue;
			}

			$id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $page['title'],
					'post_content' => '[' . $page['shortcode'] . ']',
				),
				true
			);

			if ( is_wp_error( $id ) || ! $id ) {
				$result['failed'][] = $key;
			} else {
				$result['created'][] = $key;
			}
		}

		return $result;
	}

	/**
	 * Pure: turns raw facts into the checklist. Kept free of WordPress
	 * calls so the logic can be tested on its own.
	 *
	 * @param int   $name_count Published names.
	 * @param array $page_ids   Recommended-page key => existing page ID (0 if none).
	 * @return array[] Each: array('key','label','done','detail').
	 */
	public static function build_steps( $name_count, array $page_ids ) {
		$pages_total = count( $page_ids );
		$pages_done  = count( array_filter( $page_ids ) );

		return array(
			array(
				'key'    => 'names',
				'label'  => 'Add your names',
				'done'   => $name_count > 0,
				'detail' => $name_count > 0 ? sprintf( '%d published', $name_count ) : 'None yet',
			),
			array(
				'key'    => 'pages',
				'label'  => 'Create the feature pages',
				'done'   => $pages_total > 0 && $pages_done === $pages_total,
				'detail' => sprintf( '%d of %d ready', $pages_done, $pages_total ),
			),
		);
	}

	public function handle_create() {
		check_admin_referer( self::NONCE_ACTION );
		if ( ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to create pages.', 'estasoft-name-catalog' ) );
		}

		$key = isset( $_POST['page_key'] ) ? sanitize_key( wp_unslash( $_POST['page_key'] ) ) : 'all';

		$only = null;
		if ( 'all' !== $key ) {
			$only = array_key_exists( $key, self::recommended_pages() ) ? array( $key ) : array();
		}

		$result = self::create_missing( $only );

		wp_safe_redirect(
			add_query_arg(
				array(
					'wpned_pages_created' => count( $result['created'] ),
					'wpned_pages_failed'  => count( $result['failed'] ),
				),
				admin_url( 'edit.php?post_type=wpned_name&page=wpned-getting-started' )
			)
		);
		exit;
	}

	public function render_admin_page() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}

		$counts     = wp_count_posts( 'wpned_name' );
		$name_count = isset( $counts->publish ) ? (int) $counts->publish : 0;

		$page_ids = array();
		foreach ( self::recommended_pages() as $key => $page ) {
			$page_ids[ $key ] = self::find_page_with_shortcode( $page['shortcode'] );
		}

		$missing = count( array_filter( $page_ids, function ( $id ) {
			return ! $id;
		} ) );

		$steps      = self::build_steps( $name_count, $page_ids );
		$done_count = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );
		$menu_url   = ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ? admin_url( 'site-editor.php?path=%2Fnavigation' ) : admin_url( 'nav-menus.php' );
		$browse_url = get_post_type_archive_link( 'wpned_name' );
		?>
		<div class="wrap">
			<img src="<?php echo esc_url( WPNED_PLUGIN_URL . 'assets/images/logo.svg' ); ?>" alt="<?php esc_attr_e( 'WPNED logo', 'estasoft-name-catalog' ); ?>" class="wpned-brand-logo" width="248" height="58" style="display:block;margin-bottom:1em" />
			<h1><?php esc_html_e( 'Getting Started', 'estasoft-name-catalog' ); ?></h1>

			<div class="notice notice-info inline">
				<p><strong><?php esc_html_e( 'New in this version - and where to find it', 'estasoft-name-catalog' ); ?></strong></p>
				<ul style="list-style:disc;margin-inline-start:1.5em">
					<?php foreach ( self::whats_new() as $item ) : ?>
						<li><strong><?php echo esc_html( $item['title'] ); ?></strong> - <?php echo esc_html( $item['where'] ); ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'If you do not see a change on your site, clear your cache plugin or CDN once - the scripts and styles have a new version number.', 'estasoft-name-catalog' ); ?></p>
			</div>

			<?php if ( isset( $_GET['wpned_pages_created'] ) ) : ?>
				<div class="notice notice-<?php echo ! empty( $_GET['wpned_pages_failed'] ) ? 'warning' : 'success'; ?> is-dismissible"><p>
					<?php
					printf(
						/* translators: %d: number of pages created */
						esc_html( _n( 'Created %d page.', 'Created %d pages.', absint( $_GET['wpned_pages_created'] ), 'estasoft-name-catalog' ) ),
						absint( $_GET['wpned_pages_created'] )
					);
					if ( ! empty( $_GET['wpned_pages_failed'] ) ) {
						echo ' ' . esc_html( sprintf( /* translators: %d: number of pages that could not be created */ __( '%d could not be created.', 'estasoft-name-catalog' ), absint( $_GET['wpned_pages_failed'] ) ) );
					}
					?>
				</p></div>
			<?php endif; ?>

			<p>
				<?php
				printf(
					/* translators: 1: steps done, 2: total steps */
					esc_html__( '%1$d of %2$d setup steps done.', 'estasoft-name-catalog' ),
					(int) $done_count,
					count( $steps )
				);
				?>
			</p>

			<h2>1. <?php esc_html_e( 'Add your names', 'estasoft-name-catalog' ); ?>
				<?php if ( $steps[0]['done'] ) : ?><span style="color:#1e8a3c;">&#10003;</span><?php endif; ?>
			</h2>
			<p>
				<?php
				echo $name_count > 0
					? esc_html( sprintf( /* translators: %d: number of names */ _n( '%d name published.', '%d names published.', $name_count, 'estasoft-name-catalog' ), $name_count ) )
					: esc_html__( 'No names yet.', 'estasoft-name-catalog' );
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=wpned_name' ) ); ?>"><?php esc_html_e( 'Add a name', 'estasoft-name-catalog' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpned_name&page=wpned-import-names' ) ); ?>"><?php esc_html_e( 'Import from a file', 'estasoft-name-catalog' ); ?></a>
			</p>

			<h2>2. <?php esc_html_e( 'Create the feature pages', 'estasoft-name-catalog' ); ?>
				<?php if ( $steps[1]['done'] ) : ?><span style="color:#1e8a3c;">&#10003;</span><?php endif; ?>
			</h2>
			<p><?php esc_html_e( 'Some features only appear once a page holds their shortcode. Create them here in one click - a page that already exists is never duplicated.', 'estasoft-name-catalog' ); ?></p>

			<table class="widefat striped" style="max-width:820px;">
				<tbody>
				<?php foreach ( self::recommended_pages() as $key => $page ) : ?>
					<tr>
						<td>
							<strong><?php echo esc_html( $page['title'] ); ?></strong><br />
							<span class="description"><?php echo esc_html( $page['description'] ); ?></span>
						</td>
						<td style="width:230px;">
							<?php if ( $page_ids[ $key ] ) : ?>
								<span style="color:#1e8a3c;">&#10003; <?php esc_html_e( 'Ready', 'estasoft-name-catalog' ); ?></span>
								&nbsp;<a href="<?php echo esc_url( get_permalink( $page_ids[ $key ] ) ); ?>"><?php esc_html_e( 'View', 'estasoft-name-catalog' ); ?></a>
								&middot; <a href="<?php echo esc_url( get_edit_post_link( $page_ids[ $key ] ) ); ?>"><?php esc_html_e( 'Edit', 'estasoft-name-catalog' ); ?></a>
							<?php else : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
									<?php wp_nonce_field( self::NONCE_ACTION ); ?>
									<input type="hidden" name="action" value="<?php echo esc_attr( self::CREATE_ACTION ); ?>" />
									<input type="hidden" name="page_key" value="<?php echo esc_attr( $key ); ?>" />
									<?php submit_button( __( 'Create page', 'estasoft-name-catalog' ), 'secondary small', 'submit', false ); ?>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $missing > 1 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:1em;">
					<?php wp_nonce_field( self::NONCE_ACTION ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CREATE_ACTION ); ?>" />
					<input type="hidden" name="page_key" value="all" />
					<?php submit_button( sprintf( /* translators: %d: number of pages still to create */ __( 'Create all %d missing pages', 'estasoft-name-catalog' ), $missing ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<h2>3. <?php esc_html_e( 'Add them to your menu', 'estasoft-name-catalog' ); ?></h2>
			<p><?php esc_html_e( 'This one is manual on purpose, so your existing navigation is never rearranged without you seeing it.', 'estasoft-name-catalog' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $menu_url ); ?>"><?php esc_html_e( 'Open menu editor', 'estasoft-name-catalog' ); ?></a></p>

			<?php
			if ( class_exists( 'WPNED_Shortcode_Registry' ) ) {
				WPNED_Shortcode_Registry::render_builder();
			}
			?>

			<h2>4. <?php esc_html_e( 'Look around', 'estasoft-name-catalog' ); ?></h2>
			<p>
				<?php if ( $browse_url ) : ?>
					<a class="button" href="<?php echo esc_url( $browse_url ); ?>"><?php esc_html_e( 'View Browse Names', 'estasoft-name-catalog' ); ?></a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpned_name&page=wpned-settings' ) ); ?>"><?php esc_html_e( 'Settings', 'estasoft-name-catalog' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=wpned_name&page=wpned-diagnostics' ) ); ?>"><?php esc_html_e( 'Diagnostics', 'estasoft-name-catalog' ); ?></a>
			</p>
		</div>
		<?php
	}
}
