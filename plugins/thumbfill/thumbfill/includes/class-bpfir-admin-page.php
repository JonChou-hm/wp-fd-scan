<?php
/**
 * ThumbFill screen (top-level admin menu): pool editor, batch buttons and settings.
 *
 * @package BPFIR
 */

defined( 'ABSPATH' ) || exit;

class BPFIR_Admin_Page {

	const SLUG = 'bpfir';
	const HOOK = 'toplevel_page_bpfir';

	/**
	 * User meta set once the user has seen the guide expanded.
	 */
	const GUIDE_META = 'bpfir_guide_seen';

	/**
	 * @var BPFIR_Assigner[] Keyed by content type.
	 */
	private $assigners;

	/**
	 * @param BPFIR_Assigner[] $assigners Assigners keyed by content type.
	 */
	public function __construct( array $assigners ) {
		$this->assigners = $assigners;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BPFIR_FILE ), array( $this, 'action_links' ) );
	}

	public function add_menu() {
		add_menu_page(
			__( 'ThumbFill – Bulk & Auto Featured Images', 'thumbfill' ),
			__( 'ThumbFill', 'thumbfill' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-format-image'
		);
	}

	/**
	 * @param string $type Content type whose tab to link to.
	 * @return string URL of the plugin's screen.
	 */
	public static function url( $type = 'post' ) {
		return admin_url( 'admin.php?page=' . self::SLUG . ( 'post' === $type ? '' : '&tab=' . $type ) );
	}

	/**
	 * @return string Content type of the tab being shown: 'page' or 'post'.
	 */
	public function current_type() {
		return isset( $_GET['tab'] ) && 'page' === $_GET['tab'] ? 'page' : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab choice only.
	}

	/**
	 * Adds a Settings link in front of the plugin's links on the Plugins screen.
	 *
	 * @param string[] $links Action links keyed by name.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$settings = '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'thumbfill' ) . '</a>';
		return array( 'settings' => $settings ) + $links;
	}

	/**
	 * @param string $hook Current admin screen hook suffix.
	 */
	public function enqueue( $hook ) {
		if ( self::HOOK !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'bpfir-admin', BPFIR_URL . 'assets/admin.js', array( 'jquery', 'wp-i18n' ), BPFIR_VERSION, true );
		wp_set_script_translations( 'bpfir-admin', 'thumbfill' );
		wp_enqueue_style( 'bpfir-admin', BPFIR_URL . 'assets/admin.css', array(), BPFIR_VERSION );
		wp_localize_script( 'bpfir-admin', 'bpfirData', $this->script_data() );
	}

	/**
	 * @return array Data and strings for admin.js (bpfirData) for the current tab.
	 */
	public function script_data() {
		$type = $this->current_type();
		$i18n = array(
			'confirmUndo'  => __( 'Remove the featured images this plugin assigned? Images you set yourself are kept.', 'thumbfill' ),
			/* translators: 1: posts processed so far, 2: total posts. */
			'progress'     => __( 'Processed %1$d of %2$d', 'thumbfill' ),
			'frameTitle'   => __( 'Select images', 'thumbfill' ),
			'frameButton'  => __( 'Add to pool', 'thumbfill' ),
			'removeImage'  => __( 'Remove image', 'thumbfill' ),
			'previewImage' => __( 'Preview image', 'thumbfill' ),
			'poolSaved'    => __( 'Image pool saved.', 'thumbfill' ),
			'autoOn'       => __( 'Automatic assignment turned on.', 'thumbfill' ),
			'autoOff'      => __( 'Automatic assignment turned off.', 'thumbfill' ),
			'saveFailed'   => __( "Couldn't save your changes. Check your connection and try again.", 'thumbfill' ),
			'dismiss'      => __( 'Dismiss this notice.', 'thumbfill' ),
			'assignNone'   => __( 'Select posts to assign', 'thumbfill' ),
		);
		if ( 'page' === $type ) {
			$i18n['confirmUndo'] = __( 'Remove the featured images this plugin assigned to pages? Images you set yourself are kept.', 'thumbfill' );
			$i18n['assignNone'] = __( 'Select pages to assign', 'thumbfill' );
		}
		return array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( 'bpfir_batch' ),
			'type'      => $type,
			'batchSize' => BPFIR_BATCH_SIZE,
			'i18n'      => $i18n,
		);
	}

	/**
	 * Prints one checked list row per item for the Assign images card.
	 *
	 * @param array $items Rows from BPFIR_Assigner::needing_image_items().
	 */
	public static function render_items( array $items ) {
		foreach ( $items as $item ) {
			printf(
				'<li><label><input type="checkbox" value="%1$s" checked> <span class="bpfir-item-title" title="%2$s">%3$s</span> <time datetime="%4$s">%5$s</time></label></li>',
				esc_attr( $item['id'] ),
				esc_attr( $item['title'] ),
				esc_html( $item['title'] ),
				esc_attr( $item['iso'] ),
				esc_html( $item['date'] )
			);
		}
	}

	public function render() {
		$type     = $this->current_type();
		$assigner = $this->assigners[ $type ];
		$pool     = $assigner->pool()->get();
		$needing  = $assigner->count_needing_image();
		$assigned = $assigner->count_assigned();
		$items    = $assigner->needing_image_items( null, BPFIR_ITEMS_LIMIT );
		$listed   = count( $items );
		$more     = self::items_more_text( $listed, $needing );
		$auto     = get_option( bpfir_option( BPFIR_OPT_AUTO, $type ), '0' );
		$empty    = array() === $pool;
		?>
		<div class="wrap bpfir-wrap">
			<div class="bpfir-header">
				<span class="bpfir-badge"><span class="dashicons dashicons-format-image" aria-hidden="true"></span></span>
				<div class="bpfir-heading">
					<h1><?php esc_html_e( 'ThumbFill – Bulk & Auto Featured Images', 'thumbfill' ); ?></h1>
					<p class="bpfir-tagline"><?php esc_html_e( 'Give every post and page a featured image.', 'thumbfill' ); ?></p>
				</div>
				<?php /* translators: %s: plugin version number. */ ?>
				<span class="bpfir-version"><?php echo esc_html( sprintf( __( 'Version %s', 'thumbfill' ), BPFIR_VERSION ) ); ?></span>
			</div>

			<nav class="bpfir-tabs" aria-label="<?php esc_attr_e( 'Content type', 'thumbfill' ); ?>">
				<?php foreach ( array_keys( $this->assigners ) as $tab ) : ?>
					<a class="bpfir-tab<?php echo $tab === $type ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::url( $tab ) ); ?>"<?php echo $tab === $type ? ' aria-current="page"' : ''; ?>><span class="dashicons dashicons-<?php echo 'page' === $tab ? 'admin-page' : 'admin-post'; ?>" aria-hidden="true"></span><?php echo esc_html( get_post_type_object( $tab )->labels->name ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div id="bpfir-notices" class="bpfir-notices" aria-live="polite"></div>

			<?php self::render_guide( $type, $this->guide_open( $empty ) ); ?>

			<div class="bpfir-stats">
				<div class="bpfir-stat">
					<span class="bpfir-stat-label"><?php esc_html_e( 'Missing a featured image', 'thumbfill' ); ?></span>
					<span class="bpfir-stat-value" id="bpfir-stat-needing"><?php echo esc_html( number_format_i18n( $needing ) ); ?></span>
					<a id="bpfir-needing-link" href="<?php echo esc_url( BPFIR_List_Filter::url( $type ) ); ?>"<?php echo 0 === $needing ? ' hidden' : ''; ?>><?php esc_html_e( 'View them', 'thumbfill' ); ?></a>
				</div>
				<div class="bpfir-stat">
					<span class="bpfir-stat-label"><?php esc_html_e( 'Assigned by this plugin', 'thumbfill' ); ?></span>
					<span class="bpfir-stat-value" id="bpfir-stat-assigned"><?php echo esc_html( number_format_i18n( $assigned ) ); ?></span>
				</div>
				<div class="bpfir-stat">
					<span class="bpfir-stat-label"><?php esc_html_e( 'Images in pool', 'thumbfill' ); ?></span>
					<span class="bpfir-stat-value" id="bpfir-stat-pool"><?php echo esc_html( number_format_i18n( count( $pool ) ) ); ?></span>
				</div>
			</div>

			<div class="bpfir-columns">
				<div class="bpfir-main">
					<section class="bpfir-card bpfir-pool-card">
						<div class="bpfir-card-header">
							<h2 class="bpfir-card-title"><?php esc_html_e( 'Image pool', 'thumbfill' ); ?></h2>
							<span id="bpfir-pool-count" class="bpfir-pill"><?php echo esc_html( self::pool_count_text( count( $pool ) ) ); ?></span>
							<button type="button" class="button button-primary bpfir-add-images hide-if-no-js"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add images', 'thumbfill' ); ?></button>
						</div>
						<ul id="bpfir-pool-grid" class="bpfir-pool-grid"<?php echo $empty ? ' hidden' : ''; ?>>
							<?php foreach ( $pool as $id ) : ?>
								<?php $full = wp_get_attachment_image_url( $id, 'large' ) ?: wp_get_attachment_url( $id ); ?>
								<li class="bpfir-thumb" data-id="<?php echo esc_attr( $id ); ?>" data-full="<?php echo esc_url( $full ); ?>" data-title="<?php echo esc_attr( wp_basename( (string) get_attached_file( $id ) ) ); ?>">
									<?php echo wp_get_attachment_image( $id, 'thumbnail' ); ?>
									<div class="bpfir-thumb-actions hide-if-no-js">
										<button type="button" class="bpfir-preview" aria-label="<?php esc_attr_e( 'Preview image', 'thumbfill' ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>
										<button type="button" class="bpfir-remove" aria-label="<?php esc_attr_e( 'Remove image', 'thumbfill' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
									</div>
								</li>
							<?php endforeach; ?>
						</ul>
						<div id="bpfir-pool-empty" class="bpfir-empty"<?php echo $empty ? '' : ' hidden'; ?>>
							<span class="dashicons dashicons-format-gallery" aria-hidden="true"></span>
							<strong><?php esc_html_e( 'Your image pool is empty', 'thumbfill' ); ?></strong>
							<p><?php esc_html_e( 'Add a few images and they’ll be shared out evenly.', 'thumbfill' ); ?></p>
							<button type="button" class="button bpfir-add-images hide-if-no-js"><?php esc_html_e( 'Add images', 'thumbfill' ); ?></button>
						</div>
						<p class="bpfir-hint hide-if-no-js"><?php esc_html_e( 'Changes save automatically.', 'thumbfill' ); ?></p>
					</section>

					<section id="bpfir-assign-card" class="bpfir-card" data-state="<?php echo esc_attr( self::assign_state( count( $pool ), $needing ) ); ?>">
						<h2 class="bpfir-card-title"><?php esc_html_e( 'Assign images', 'thumbfill' ); ?></h2>
						<div class="bpfir-state bpfir-state-empty-pool">
							<p class="description"><?php esc_html_e( 'Add images to the pool first.', 'thumbfill' ); ?></p>
						</div>
						<div class="bpfir-state bpfir-state-ready">
							<p id="bpfir-needing-text"><?php echo esc_html( self::needing_text( $needing, $type ) ); ?></p>
							<fieldset id="bpfir-items-box" class="bpfir-items-box hide-if-no-js">
								<legend class="screen-reader-text"><?php echo esc_html( 'page' === $type ? __( 'Pages to assign', 'thumbfill' ) : __( 'Posts to assign', 'thumbfill' ) ); ?></legend>
								<div class="bpfir-items-frame">
									<label class="bpfir-items-all"><input type="checkbox" id="bpfir-select-all" checked> <span><?php esc_html_e( 'Select all', 'thumbfill' ); ?></span></label>
									<ul id="bpfir-items" class="bpfir-items"><?php self::render_items( $items ); ?></ul>
								</div>
								<p id="bpfir-items-more" class="description"<?php echo '' === $more ? ' hidden' : ''; ?>><?php echo esc_html( $more ); ?></p>
							</fieldset>
							<button type="button" id="bpfir-assign" class="button button-primary hide-if-no-js" data-total="<?php echo esc_attr( $listed ); ?>"><?php echo esc_html( self::assign_button_text( $listed, $type ) ); ?></button>
						</div>
						<div class="bpfir-state bpfir-state-done">
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
							<span id="bpfir-all-done"><?php echo esc_html( self::all_done_text( $type ) ); ?></span>
						</div>
						<progress id="bpfir-assign-progress" class="bpfir-progress" max="<?php echo esc_attr( max( 1, $listed ) ); ?>" value="0" hidden></progress>
						<p id="bpfir-assign-status" class="bpfir-status" aria-live="polite"></p>
					</section>
				</div>

				<div class="bpfir-side">
					<section class="bpfir-card">
						<h2 class="bpfir-card-title"><?php esc_html_e( 'Automatic', 'thumbfill' ); ?></h2>
						<label class="bpfir-switch">
							<input type="checkbox" id="bpfir-auto" role="switch" aria-describedby="bpfir-auto-desc"<?php checked( $auto, '1' ); ?> disabled>
							<span class="bpfir-switch-track" aria-hidden="true"></span>
							<span class="bpfir-switch-label"><?php esc_html_e( 'Assign automatically', 'thumbfill' ); ?></span>
						</label>
						<p id="bpfir-auto-desc" class="description">
							<?php
							if ( 'page' === $type ) {
								esc_html_e( 'New pages get a pool image when they are published.', 'thumbfill' );
							} else {
								esc_html_e( 'New posts get a pool image when they are published.', 'thumbfill' );
							}
							?>
						</p>
					</section>

					<section class="bpfir-card">
						<h2 class="bpfir-card-title"><?php esc_html_e( 'Undo', 'thumbfill' ); ?></h2>
						<p id="bpfir-assigned-text"><?php echo esc_html( self::assigned_text( $assigned, $type ) ); ?></p>
						<button type="button" id="bpfir-unassign" class="button bpfir-danger hide-if-no-js" data-total="<?php echo esc_attr( $assigned ); ?>"<?php echo 0 === $assigned ? ' hidden' : ''; ?>><span class="dashicons dashicons-undo" aria-hidden="true"></span><?php esc_html_e( 'Remove assigned images', 'thumbfill' ); ?></button>
						<progress id="bpfir-unassign-progress" class="bpfir-progress" max="<?php echo esc_attr( max( 1, $assigned ) ); ?>" value="0" hidden></progress>
						<p id="bpfir-unassign-status" class="bpfir-status" aria-live="polite"></p>
					</section>
				</div>
			</div>

			<dialog id="bpfir-preview" class="bpfir-dialog">
				<img alt="">
				<p class="bpfir-dialog-title"></p>
				<button type="button" class="bpfir-dialog-close" aria-label="<?php esc_attr_e( 'Close preview', 'thumbfill' ); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
			</dialog>
		</div>
		<?php
	}

	/**
	 * Whether the guide starts expanded: on the user's first visit, and whenever the tab's pool is empty.
	 * Marks the guide as seen for the current user.
	 *
	 * @param bool $pool_empty Whether the tab's pool has no images.
	 * @return bool
	 */
	public function guide_open( $pool_empty ) {
		$user = get_current_user_id();
		$seen = '1' === get_user_meta( $user, self::GUIDE_META, true );
		if ( ! $seen ) {
			update_user_meta( $user, self::GUIDE_META, '1' );
		}
		return ! $seen || $pool_empty;
	}

	/**
	 * Prints the "How to use" card: four steps, each with an icon.
	 *
	 * @param string $type Content type of the tab.
	 * @param bool   $open Whether the card starts expanded.
	 */
	private static function render_guide( $type, $open ) {
		if ( 'page' === $type ) {
			$fill = __( 'Click “Assign” to give every published page without one a featured image.', 'thumbfill' );
			$auto = __( 'Turn on “Assign automatically” to cover new pages as they are published.', 'thumbfill' );
		} else {
			$fill = __( 'Click “Assign” to give every published post without one a featured image.', 'thumbfill' );
			$auto = __( 'Turn on “Assign automatically” to cover new posts as they are published.', 'thumbfill' );
		}
		$steps = array(
			array( 'images-alt2', __( 'Pick your images', 'thumbfill' ), __( 'Click “Add images” and choose pictures from your Media Library.', 'thumbfill' ) ),
			array( 'yes-alt', __( 'Fill the gaps', 'thumbfill' ), $fill ),
			array( 'update', __( 'Automate it', 'thumbfill' ), $auto ),
			array( 'undo', __( 'Undo anytime', 'thumbfill' ), __( '“Remove assigned images” takes off only the images this plugin added.', 'thumbfill' ) ),
		);
		?>
		<details class="bpfir-card bpfir-guide"<?php echo $open ? ' open' : ''; ?>>
			<summary><span class="dashicons dashicons-editor-help" aria-hidden="true"></span><?php esc_html_e( 'How to use', 'thumbfill' ); ?><span class="dashicons dashicons-arrow-down-alt2 bpfir-guide-toggle" aria-hidden="true"></span></summary>
			<ol class="bpfir-steps">
				<?php foreach ( $steps as $step ) : ?>
					<li><span class="dashicons dashicons-<?php echo esc_attr( $step[0] ); ?>" aria-hidden="true"></span><strong><?php echo esc_html( $step[1] ); ?></strong> <span><?php echo esc_html( $step[2] ); ?></span></li>
				<?php endforeach; ?>
			</ol>
		</details>
		<?php
	}

	/**
	 * @param int $count Images in the pool.
	 * @return string Image count shown beside the pool heading.
	 */
	public static function pool_count_text( $count ) {
		/* translators: %s: number of images. */
		return sprintf( _n( '%s image', '%s images', $count, 'thumbfill' ), number_format_i18n( $count ) );
	}

	/**
	 * @param int $pool_count Images in the pool.
	 * @param int $needing    Items with no featured image.
	 * @return string Which part of the Assign card to show: 'done', 'empty-pool' or 'ready'.
	 */
	public static function assign_state( $pool_count, $needing ) {
		if ( $needing < 1 ) {
			return 'done';
		}
		return $pool_count < 1 ? 'empty-pool' : 'ready';
	}

	/**
	 * @param int    $needing Items with no featured image.
	 * @param string $type    Content type.
	 * @return string Label of the Assign button.
	 */
	public static function assign_button_text( $needing, $type = 'post' ) {
		if ( 'page' === $type ) {
			/* translators: %s: number of pages. */
			return sprintf( _n( 'Assign to %s page', 'Assign to %s pages', $needing, 'thumbfill' ), number_format_i18n( $needing ) );
		}
		/* translators: %s: number of posts. */
		return sprintf( _n( 'Assign to %s post', 'Assign to %s posts', $needing, 'thumbfill' ), number_format_i18n( $needing ) );
	}

	/**
	 * @param string $type Content type.
	 * @return string Message shown when nothing needs an image.
	 */
	public static function all_done_text( $type = 'post' ) {
		if ( 'page' === $type ) {
			return __( 'Every published page has a featured image.', 'thumbfill' );
		}
		return __( 'Every published post has a featured image.', 'thumbfill' );
	}

	/**
	 * Saves a content type's pool and auto-assign setting. A null argument leaves that value as it is.
	 *
	 * @param BPFIR_Assigner $assigner Assigner of the content type.
	 * @param string|null    $raw_pool Comma-separated attachment IDs; '' empties the pool.
	 * @param string|null    $auto     '1' turns automatic assignment on; any other string turns it off.
	 * @return int[] The pool as stored.
	 */
	public static function save_settings( BPFIR_Assigner $assigner, ?string $raw_pool, ?string $auto ) {
		if ( null !== $auto ) {
			update_option( bpfir_option( BPFIR_OPT_AUTO, $assigner->type() ), '1' === $auto ? '1' : '0' );
		}
		if ( null !== $raw_pool ) {
			$assigner->pool()->set( '' === $raw_pool ? array() : explode( ',', $raw_pool ) );
		}
		return $assigner->pool()->get();
	}

	/**
	 * @param int $listed  Rows in the Assign list.
	 * @param int $needing Items with no featured image.
	 * @return string Note under the list when it leaves items out, or ''.
	 */
	public static function items_more_text( $listed, $needing ) {
		if ( $listed >= $needing ) {
			return '';
		}
		/* translators: 1: number of items listed, 2: number of items with no featured image. */
		return sprintf( __( 'Showing the newest %1$s of %2$s.', 'thumbfill' ), number_format_i18n( $listed ), number_format_i18n( $needing ) );
	}

	/**
	 * @param int    $count Items with no featured image.
	 * @param string $type  Content type.
	 * @return string Sentence shown above the Assign button.
	 */
	public static function needing_text( $count, $type = 'post' ) {
		if ( 'page' === $type ) {
			/* translators: %s: number of pages. */
			return sprintf( _n( '%s published page has no featured image.', '%s published pages have no featured image.', $count, 'thumbfill' ), number_format_i18n( $count ) );
		}
		/* translators: %s: number of posts. */
		return sprintf( _n( '%s published post has no featured image.', '%s published posts have no featured image.', $count, 'thumbfill' ), number_format_i18n( $count ) );
	}

	/**
	 * @param int    $count Items carrying this plugin's marker.
	 * @param string $type  Content type.
	 * @return string Sentence shown above the Undo button.
	 */
	public static function assigned_text( $count, $type = 'post' ) {
		if ( 'page' === $type ) {
			/* translators: %s: number of pages. */
			return sprintf( _n( '%s page has an image assigned by this plugin.', '%s pages have images assigned by this plugin.', $count, 'thumbfill' ), number_format_i18n( $count ) );
		}
		/* translators: %s: number of posts. */
		return sprintf( _n( '%s post has an image assigned by this plugin.', '%s posts have images assigned by this plugin.', $count, 'thumbfill' ), number_format_i18n( $count ) );
	}
}
