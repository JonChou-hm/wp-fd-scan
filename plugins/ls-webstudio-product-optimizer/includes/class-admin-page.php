<?php
/**
 * LS-WebStudio Optimizer dashboard.
 *
 * Shows the suggestions waiting for review and the changes already applied,
 * and handles the Scan now, Apply, Dismiss and Undo actions. Nothing here
 * changes a product without an explicit click from the merchant, and every
 * Apply stores a backup first so it can be undone.
 *
 * @package AddPlug_CRO
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AddPlug_CRO_Admin_Page
 */
class AddPlug_CRO_Admin_Page {

	/** Dashboard page slug (submenu of WooCommerce). */
	const PAGE_SLUG = 'ls-webstudio-product-optimizer';

	/** Shared nonce action name for every admin-post action of this page. */
	const NONCE_ACTION = 'addplug_cro_manage_suggestion';

	/** Shared nonce field name. */
	const NONCE_FIELD = 'addplug_cro_nonce';

	/** Style handle that carries the inline dashboard CSS. */
	const STYLE_HANDLE = 'addplug-cro-admin';

	/** Option holding the unix timestamp of the last completed scan. */
	const LAST_SCAN_OPTION = 'addplug_cro_last_scan';

	/** Product meta: the product name before a title_rewrite was applied. */
	const BACKUP_TITLE_META = '_addplug_backup_title';

	/** Product meta: the raw description before a description_details block was appended. */
	const BACKUP_DESCRIPTION_DETAILS_META = '_addplug_backup_description_details';

	/** Product meta: JSON map of attachment ID to the alt text it had before image_alt_text was applied. */
	const BACKUP_IMAGE_ALTS_META = '_addplug_backup_image_alts';

	/** Legacy product meta: the description before a description_rewrite (1.1.x and earlier). */
	const BACKUP_DESCRIPTION_META = '_addplug_backup_description';

	/** Legacy attachment meta: the featured image alt before a missing_alt_text (1.1.x and earlier). */
	const BACKUP_IMAGE_ALT_META = '_addplug_backup_image_alt';

	/** Suggestion types that carry a value Apply can write, and that Undo can reverse. */
	const ACTIONABLE_TYPES = array( 'title_rewrite', 'description_details', 'image_alt_text', 'description_rewrite', 'missing_alt_text' );

	/** Advice only types: Apply never touches the store for these. */
	const ADVICE_TYPES = array( 'missing_price', 'missing_image', 'price_anomaly' );

	/** Severity tier per type, mirroring the analyzer. Types not listed are tier 1. */
	const TYPE_TIERS = array(
		'missing_price' => 3,
		'missing_image' => 2,
		'price_anomaly' => 2,
	);

	/**
	 * Singleton instance.
	 *
	 * @var AddPlug_CRO_Admin_Page|null
	 */
	private static $instance = null;

	/**
	 * Hook suffix returned by add_submenu_page(), used to load CSS on this page only.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Products loaded while rendering, keyed by ID (null when the product is gone).
	 *
	 * @var array
	 */
	private static $products = array();

	/**
	 * Get the singleton instance.
	 *
	 * @return AddPlug_CRO_Admin_Page
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: hook the menu, assets, links and admin-post handlers.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'removable_query_args', array( __CLASS__, 'removable_query_args' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ADDPLUG_CRO_PLUGIN_FILE ), array( __CLASS__, 'add_plugin_action_links' ) );

		add_action( 'admin_post_addplug_cro_scan_now', array( __CLASS__, 'handle_scan_now' ) );
		add_action( 'admin_post_addplug_cro_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_addplug_cro_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'admin_post_addplug_cro_undo', array( __CLASS__, 'handle_undo' ) );
	}

	/**
	 * Register the dashboard as a WooCommerce submenu item.
	 */
	public function register_menu() {
		$hook_suffix = add_submenu_page(
			'woocommerce',
			__( 'LS-WebStudio Optimizer', 'ls-webstudio-product-optimizer' ),
			__( 'LS-WebStudio Optimizer', 'ls-webstudio-product-optimizer' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);

		self::$hook_suffix = is_string( $hook_suffix ) ? $hook_suffix : '';
	}

	/**
	 * Load the dashboard CSS, on this page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( '' === self::$hook_suffix || $hook_suffix !== self::$hook_suffix ) {
			return;
		}

		wp_register_style( self::STYLE_HANDLE, false, array(), ADDPLUG_CRO_VERSION );
		wp_enqueue_style( self::STYLE_HANDLE );
		wp_add_inline_style( self::STYLE_HANDLE, self::inline_css() );
	}

	/**
	 * Let WordPress strip the notice arguments from the address bar after the
	 * page loads, so a refresh does not show the same notice again.
	 *
	 * @param array $args Removable query argument names.
	 * @return array
	 */
	public static function removable_query_args( $args ) {
		$args   = (array) $args;
		$args[] = 'addplug_notice';
		$args[] = 'addplug_new';
		$args[] = 'addplug_resolved';
		return $args;
	}

	/**
	 * Prepend an "Open dashboard" link to this plugin's row on the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function add_plugin_action_links( $links ) {
		$links = (array) $links;

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $links;
		}

		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
				esc_html__( 'Open dashboard', 'ls-webstudio-product-optimizer' )
			)
		);

		return $links;
	}

	/* ------------------------------------------------------------------ *
	 * Rendering
	 * ------------------------------------------------------------------ */

	/**
	 * Render the dashboard: header, notices, suggestions to review, applied changes.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ls-webstudio-product-optimizer' ) );
		}

		$pending = self::sort_by_priority( self::get_suggestions_by_status( 'pending' ) );
		$applied = self::get_suggestions_by_status( 'applied' );
		?>
		<div class="wrap addplug-cro-wrap">
			<h1><?php esc_html_e( 'LS-WebStudio Optimizer', 'ls-webstudio-product-optimizer' ); ?></h1>
			<hr class="wp-header-end" />

			<?php self::render_transient_notice(); ?>

			<p class="addplug-cro-intro"><?php esc_html_e( 'Every suggestion is based on data already in your store. Nothing changes until you click Apply, and every applied change can be undone.', 'ls-webstudio-product-optimizer' ); ?></p>

			<?php self::render_scan_bar(); ?>

			<h2>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of suggestions */
						__( 'Suggestions to review (%d)', 'ls-webstudio-product-optimizer' ),
						count( $pending )
					)
				);
				?>
			</h2>
			<?php self::render_suggestions_table( $pending, 'pending' ); ?>

			<h2><?php esc_html_e( 'Applied changes', 'ls-webstudio-product-optimizer' ); ?></h2>
			<?php self::render_suggestions_table( $applied, 'applied' ); ?>
		</div>
		<?php
	}

	/**
	 * Render the status line (last and next scan) next to the Scan now button.
	 */
	private static function render_scan_bar() {
		$last_scan = absint( get_option( self::LAST_SCAN_OPTION, 0 ) );
		$next_scan = wp_next_scheduled( ADDPLUG_CRO_CRON_HOOK );

		if ( $last_scan ) {
			$last_text = sprintf(
				/* translators: %s: human readable time, for example 5 minutes */
				__( 'Last scan: %s ago.', 'ls-webstudio-product-optimizer' ),
				human_time_diff( $last_scan, time() )
			);
		} else {
			$last_text = __( 'No scan has run yet.', 'ls-webstudio-product-optimizer' );
		}

		if ( $next_scan ) {
			$next_text = sprintf(
				/* translators: %s: date and time */
				__( 'Next automatic scan: %s.', 'ls-webstudio-product-optimizer' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next_scan )
			);
		} else {
			$next_text = __( 'No automatic scan is scheduled.', 'ls-webstudio-product-optimizer' );
		}
		?>
		<div class="addplug-cro-scanbar">
			<p class="addplug-cro-status"><?php echo esc_html( $last_text . ' ' . $next_text ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="addplug_cro_scan_now" />
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Scan now', 'ls-webstudio-product-optimizer' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the notice for the action that redirected here, if any. The
	 * address bar only carries a short code and counts; the text itself is
	 * always looked up here, so it cannot be injected through the URL.
	 */
	private static function render_transient_notice() {
		if ( empty( $_GET['addplug_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$code = sanitize_key( wp_unslash( $_GET['addplug_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'scanned' === $code ) {
			$new      = isset( $_GET['addplug_new'] ) ? absint( $_GET['addplug_new'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$resolved = isset( $_GET['addplug_resolved'] ) ? absint( $_GET['addplug_resolved'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$type     = 'success';
			$message  = self::scan_message( $new, $resolved );
		} else {
			$messages = self::notice_messages();
			if ( ! isset( $messages[ $code ] ) ) {
				return;
			}
			list( $type, $message ) = $messages[ $code ];
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Build the notice shown after a manual scan.
	 *
	 * @param int $new      Number of suggestions added.
	 * @param int $resolved Number of pending suggestions cleared as already fixed.
	 * @return string
	 */
	private static function scan_message( $new, $resolved ) {
		if ( $new > 0 ) {
			$message = sprintf(
				/* translators: %d: number of new suggestions */
				_n( 'Scan complete. %d new suggestion was added.', 'Scan complete. %d new suggestions were added.', $new, 'ls-webstudio-product-optimizer' ),
				$new
			);
		} else {
			$message = __( 'Scan complete. Nothing new to suggest.', 'ls-webstudio-product-optimizer' );
		}

		if ( $resolved > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of suggestions cleared */
				_n( '%d suggestion was cleared because the issue is already fixed.', '%d suggestions were cleared because the issues are already fixed.', $resolved, 'ls-webstudio-product-optimizer' ),
				$resolved
			);
		}

		return $message;
	}

	/**
	 * Every notice this page can show after a redirect, keyed by code.
	 * Each entry is array( notice type, message ).
	 *
	 * @return array
	 */
	private static function notice_messages() {
		return array(
			'applied'          => array( 'success', __( 'Change applied. You can undo it at any time under Applied changes.', 'ls-webstudio-product-optimizer' ) ),
			'dismissed'        => array( 'success', __( 'Suggestion dismissed.', 'ls-webstudio-product-optimizer' ) ),
			'undone'           => array( 'success', __( 'Change undone. The original value is back.', 'ls-webstudio-product-optimizer' ) ),
			'not_found'        => array( 'error', __( 'Suggestion not found.', 'ls-webstudio-product-optimizer' ) ),
			'not_pending'      => array( 'error', __( 'This suggestion is no longer waiting for review.', 'ls-webstudio-product-optimizer' ) ),
			'not_applied'      => array( 'error', __( 'This suggestion has not been applied, so there is nothing to undo.', 'ls-webstudio-product-optimizer' ) ),
			'product_missing'  => array( 'error', __( 'This product no longer exists.', 'ls-webstudio-product-optimizer' ) ),
			'alt_present'      => array( 'warning', __( 'These images already have alt text, so nothing was changed.', 'ls-webstudio-product-optimizer' ) ),
			'outdated'         => array( 'warning', __( 'This product changed after the last scan, so nothing was applied. Click Scan now for an updated suggestion.', 'ls-webstudio-product-optimizer' ) ),
			'details_changed'  => array( 'warning', __( 'The description was edited after the details list was added, so it was left as it is. If the list is still there, you can remove it in the product editor.', 'ls-webstudio-product-optimizer' ) ),
			'scan_busy'        => array( 'warning', __( 'A scan is already running. Please wait a minute, then refresh this page.', 'ls-webstudio-product-optimizer' ) ),
			'scan_failed'      => array( 'error', __( 'The scan could not be completed. Please try again in a few minutes.', 'ls-webstudio-product-optimizer' ) ),
			'no_fix'           => array( 'error', __( 'This suggestion has no automatic fix.', 'ls-webstudio-product-optimizer' ) ),
			'load_failed'      => array( 'error', __( 'Could not load the product for this suggestion.', 'ls-webstudio-product-optimizer' ) ),
			'no_image'         => array( 'error', __( 'This product has no image to add alt text to.', 'ls-webstudio-product-optimizer' ) ),
			'no_image_restore' => array( 'error', __( 'This product no longer has an image, so its alt text cannot be restored.', 'ls-webstudio-product-optimizer' ) ),
			'unknown_type'     => array( 'error', __( 'Unknown suggestion type.', 'ls-webstudio-product-optimizer' ) ),
		);
	}

	/**
	 * Translated column headings, keyed by column ID.
	 *
	 * @return array
	 */
	private static function column_labels() {
		return array(
			'product'   => __( 'Product', 'ls-webstudio-product-optimizer' ),
			'issue'     => __( 'Issue', 'ls-webstudio-product-optimizer' ),
			'why'       => __( 'Why it matters', 'ls-webstudio-product-optimizer' ),
			'current'   => __( 'Current', 'ls-webstudio-product-optimizer' ),
			'suggested' => __( 'Suggested', 'ls-webstudio-product-optimizer' ),
			'actions'   => __( 'Actions', 'ls-webstudio-product-optimizer' ),
		);
	}

	/**
	 * Render a table of suggestions, or its empty state.
	 *
	 * @param array  $rows   Suggestion rows (DB objects).
	 * @param string $bucket 'pending' or 'applied'.
	 */
	private static function render_suggestions_table( array $rows, $bucket ) {
		if ( empty( $rows ) ) {
			$empty = 'pending' === $bucket
				? __( 'Nothing needs your attention right now. The next scan runs automatically, or you can click Scan now at any time.', 'ls-webstudio-product-optimizer' )
				: __( 'No changes applied yet.', 'ls-webstudio-product-optimizer' );

			echo '<p class="addplug-cro-empty">' . esc_html( $empty ) . '</p>';
			return;
		}

		$columns = self::column_labels();
		?>
		<table class="widefat striped addplug-cro-table">
			<thead>
				<tr>
					<?php foreach ( $columns as $column_id => $label ) : ?>
						<th scope="col" class="<?php echo esc_attr( 'addplug-cro-col-' . $column_id ); ?>"><?php echo esc_html( $label ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $rows as $row ) {
					self::render_suggestion_row( $row, $bucket, $columns );
				}
				?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render one suggestion row with its action buttons.
	 *
	 * @param object $row     Suggestion row (DB object).
	 * @param string $bucket  'pending' or 'applied'.
	 * @param array  $columns Column labels from column_labels().
	 */
	private static function render_suggestion_row( $row, $bucket, array $columns ) {
		$data    = self::normalize_row( $row );
		$product = self::get_product( $data['product_id'] );
		?>
		<tr>
			<td class="addplug-cro-col-product" data-colname="<?php echo esc_attr( $columns['product'] ); ?>">
				<?php self::render_product_cell( $data['product_id'], $product ); ?>
			</td>
			<td class="addplug-cro-col-issue" data-colname="<?php echo esc_attr( $columns['issue'] ); ?>">
				<strong><?php echo esc_html( $data['title'] ); ?></strong>
			</td>
			<td class="addplug-cro-col-why" data-colname="<?php echo esc_attr( $columns['why'] ); ?>">
				<?php echo esc_html( $data['reasoning'] ); ?>
			</td>
			<?php // Product values can be in any language, so these cells take their direction from their own text. ?>
			<td class="addplug-cro-col-current" dir="auto" data-colname="<?php echo esc_attr( $columns['current'] ); ?>">
				<?php self::render_current_value( $data ); ?>
			</td>
			<td class="addplug-cro-col-suggested" dir="auto" data-colname="<?php echo esc_attr( $columns['suggested'] ); ?>">
				<?php self::render_suggested_value( $data ); ?>
			</td>
			<td class="addplug-cro-col-actions" data-colname="<?php echo esc_attr( $columns['actions'] ); ?>">
				<?php
				if ( 'pending' === $bucket ) {
					if ( $product && self::can_apply( $data ) ) {
						self::render_action_form( 'addplug_cro_apply', $data['id'], __( 'Apply', 'ls-webstudio-product-optimizer' ), 'button button-primary' );
					}
					self::render_action_form( 'addplug_cro_dismiss', $data['id'], __( 'Dismiss', 'ls-webstudio-product-optimizer' ), 'button' );
				} elseif ( $product && in_array( $data['type'], self::ACTIONABLE_TYPES, true ) ) {
					// Undo needs the product (all backups live on it or on its images).
					self::render_action_form( 'addplug_cro_undo', $data['id'], __( 'Undo', 'ls-webstudio-product-optimizer' ), 'button' );
				}
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render the product cell: thumbnail, name linked to the editor, sales count.
	 *
	 * @param int             $product_id Product ID stored on the suggestion.
	 * @param WC_Product|null $product    Loaded product, or null when it no longer exists.
	 */
	private static function render_product_cell( $product_id, $product ) {
		if ( ! $product ) {
			self::render_muted(
				sprintf(
					/* translators: %d: product ID */
					__( 'Deleted product #%d', 'ls-webstudio-product-optimizer' ),
					$product_id
				)
			);
			return;
		}

		// The name sits right next to the thumbnail, so the image itself is decorative here.
		$thumb_attr = array(
			'class' => 'addplug-cro-thumb',
			'alt'   => '',
		);
		$image_id   = absint( $product->get_image_id() );
		$thumbnail  = $image_id ? wp_get_attachment_image( $image_id, array( 40, 40 ), false, $thumb_attr ) : '';
		if ( '' === $thumbnail ) {
			$thumbnail = wc_placeholder_img( array( 40, 40 ), $thumb_attr );
		}

		$name = trim( (string) $product->get_name() );
		if ( '' === $name ) {
			$name = sprintf(
				/* translators: %d: product ID */
				__( 'Product #%d', 'ls-webstudio-product-optimizer' ),
				$product_id
			);
		}

		$edit_link   = get_edit_post_link( $product_id );
		$sales_count = (int) $product->get_total_sales();
		$sales       = sprintf(
			/* translators: %d: number of sales */
			_n( '%d sale', '%d sales', $sales_count, 'ls-webstudio-product-optimizer' ),
			$sales_count
		);
		?>
		<div class="addplug-cro-product">
			<?php echo wp_kses_post( $thumbnail ); ?>
			<div>
				<?php if ( $edit_link ) : ?>
					<a class="addplug-cro-product-name" dir="auto" href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( $name ); ?></a>
				<?php else : ?>
					<span class="addplug-cro-product-name" dir="auto"><?php echo esc_html( $name ); ?></span>
				<?php endif; ?>
				<span class="addplug-cro-meta"><?php echo esc_html( $sales ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Current cell.
	 *
	 * @param array $data Normalized suggestion data.
	 */
	private static function render_current_value( array $data ) {
		$value = $data['current_value'];

		if ( 'image_alt_text' === $data['type'] ) {
			$count = count( self::decode_alt_proposal( $data['proposed_value'] ) );
			if ( $count > 0 ) {
				echo esc_html(
					sprintf(
						/* translators: %d: number of images */
						_n( '%d image without alt text', '%d images without alt text', $count, 'ls-webstudio-product-optimizer' ),
						$count
					)
				);
				return;
			}
		} elseif ( in_array( $data['type'], array( 'description_details', 'description_rewrite' ), true ) && '' !== trim( (string) $value ) ) {
			echo esc_html( wp_trim_words( (string) $value, 30 ) );
			return;
		}

		if ( null === $value ) {
			self::render_muted( __( 'None', 'ls-webstudio-product-optimizer' ) );
		} elseif ( '' === trim( (string) $value ) ) {
			self::render_muted( __( 'Empty', 'ls-webstudio-product-optimizer' ) );
		} else {
			echo esc_html( (string) $value );
		}
	}

	/**
	 * Print a short muted placeholder such as "Empty" or "Needs a manual check".
	 *
	 * @param string $text Text to show (already translated).
	 */
	private static function render_muted( $text ) {
		echo '<span class="addplug-cro-muted">' . esc_html( $text ) . '</span>';
	}

	/**
	 * Render the Suggested cell.
	 *
	 * @param array $data Normalized suggestion data.
	 */
	private static function render_suggested_value( array $data ) {
		$proposed = (string) $data['proposed_value'];
		$manual   = __( 'Needs a manual check', 'ls-webstudio-product-optimizer' );

		if ( '' === trim( $proposed ) ) {
			self::render_muted( $manual );
			return;
		}

		if ( 'image_alt_text' === $data['type'] ) {
			$entries = self::decode_alt_proposal( $proposed );
			if ( empty( $entries ) ) {
				self::render_muted( $manual );
				return;
			}
			echo '<ul class="addplug-cro-list">';
			foreach ( $entries as $entry ) {
				echo '<li>' . esc_html( $entry['alt'] ) . '</li>';
			}
			echo '</ul>';
			return;
		}

		if ( 'description_details' === $data['type'] ) {
			echo '<div class="addplug-cro-details">' . wp_kses_post( $proposed ) . '</div>';
			return;
		}

		echo esc_html( $proposed );
	}

	/**
	 * Render one small POST form with a single button for an admin-post action.
	 *
	 * @param string $action        admin-post action name.
	 * @param int    $suggestion_id Suggestion row ID.
	 * @param string $label         Button label (already translated).
	 * @param string $button_class  Button CSS classes.
	 */
	private static function render_action_form( $action, $suggestion_id, $label, $button_class ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>" />
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD ); ?>
			<input type="hidden" name="suggestion_id" value="<?php echo esc_attr( $suggestion_id ); ?>" />
			<button type="submit" class="<?php echo esc_attr( $button_class ); ?>"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Small, RTL aware stylesheet for this page.
	 *
	 * @return string
	 */
	private static function inline_css() {
		return implode(
			"\n",
			array(
				'.addplug-cro-intro{max-width:48em;font-size:14px;margin:16px 0 8px}',
				'.addplug-cro-scanbar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px;margin:0 0 24px}',
				'.addplug-cro-scanbar form{margin:0}',
				'.addplug-cro-status{margin:0;color:#646970}',
				'.addplug-cro-wrap h2{margin-block:28px 12px}',
				'.addplug-cro-table{table-layout:fixed}',
				'.addplug-cro-table th,.addplug-cro-table td{text-align:start;vertical-align:top;overflow-wrap:anywhere}',
				'.addplug-cro-table .addplug-cro-col-product{width:19%}',
				'.addplug-cro-table .addplug-cro-col-issue{width:14%}',
				'.addplug-cro-table .addplug-cro-col-why{width:25%}',
				'.addplug-cro-table .addplug-cro-col-current{width:14%}',
				'.addplug-cro-table .addplug-cro-col-suggested{width:17%}',
				'.addplug-cro-table .addplug-cro-col-actions{width:11%}',
				'.addplug-cro-product{display:flex;align-items:flex-start;gap:10px}',
				'.addplug-cro-product img{flex:none;width:40px;height:40px;object-fit:cover;border:1px solid #dcdcde;border-radius:4px;background:#f6f7f7}',
				'.addplug-cro-product-name{font-weight:600}',
				'.addplug-cro-meta{display:block;margin-block-start:2px;color:#646970;font-size:12px}',
				'.addplug-cro-muted{color:#646970;font-style:italic}',
				// Hebrew and Arabic fonts have no true italic, so the slant is left out there.
				'.rtl .addplug-cro-muted{font-style:normal}',
				'.addplug-cro-table ul{margin:0;padding-inline-start:1.25em;list-style:disc}',
				'.addplug-cro-table li{margin:0 0 2px}',
				'.addplug-cro-col-actions form{display:inline-block;margin-block-end:4px;margin-inline-end:4px}',
				'@media screen and (max-width:782px){',
				'.addplug-cro-table{table-layout:auto}',
				'.addplug-cro-table thead{display:none}',
				'.addplug-cro-table tr,.addplug-cro-table td{display:block;width:auto}',
				'.addplug-cro-table td::before{content:attr(data-colname);display:block;margin-block-end:2px;font-weight:600}',
				'.addplug-cro-table td.addplug-cro-col-product::before{display:none}',
				'}',
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Data helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Normalize a DB row into the shape the rendering helpers use.
	 *
	 * @param object $row Suggestion row.
	 * @return array
	 */
	private static function normalize_row( $row ) {
		return array(
			'id'             => (int) $row->id,
			'type'           => (string) $row->type,
			'product_id'     => (int) $row->product_id,
			'title'          => (string) $row->title,
			'reasoning'      => (string) $row->reasoning,
			'current_value'  => $row->current_value,
			'proposed_value' => $row->proposed_value,
		);
	}

	/**
	 * Load a product once per request for rendering.
	 *
	 * @param int $product_id Product ID.
	 * @return WC_Product|null
	 */
	private static function get_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return null;
		}

		if ( ! array_key_exists( $product_id, self::$products ) ) {
			$product                       = wc_get_product( $product_id );
			self::$products[ $product_id ] = $product instanceof WC_Product ? $product : null;
		}

		return self::$products[ $product_id ];
	}

	/**
	 * Order suggestions the same way the analyzer ranks them: severity tier
	 * first, then the product's sales, then the oldest product ID.
	 *
	 * @param array $rows Suggestion rows (DB objects).
	 * @return array
	 */
	private static function sort_by_priority( array $rows ) {
		usort(
			$rows,
			static function ( $a, $b ) {
				$by_tier = self::type_tier( $b->type ) <=> self::type_tier( $a->type );
				if ( 0 !== $by_tier ) {
					return $by_tier;
				}

				$by_sales = self::product_sales( $b->product_id ) <=> self::product_sales( $a->product_id );
				if ( 0 !== $by_sales ) {
					return $by_sales;
				}

				$by_product = (int) $a->product_id <=> (int) $b->product_id;
				return 0 !== $by_product ? $by_product : (int) $a->id <=> (int) $b->id;
			}
		);

		return $rows;
	}

	/**
	 * Severity tier of a suggestion type.
	 *
	 * @param string $type Suggestion type.
	 * @return int
	 */
	private static function type_tier( $type ) {
		return isset( self::TYPE_TIERS[ $type ] ) ? self::TYPE_TIERS[ $type ] : 1;
	}

	/**
	 * Total sales of a product, 0 when it no longer exists.
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	private static function product_sales( $product_id ) {
		$product = self::get_product( $product_id );
		return $product ? (int) $product->get_total_sales() : 0;
	}

	/**
	 * Whether a pending suggestion can be applied with one click.
	 *
	 * @param array $data Normalized suggestion data.
	 * @return bool
	 */
	private static function can_apply( array $data ) {
		if ( ! in_array( $data['type'], self::ACTIONABLE_TYPES, true ) ) {
			return false;
		}

		if ( '' === trim( (string) $data['proposed_value'] ) ) {
			return false;
		}

		if ( 'image_alt_text' === $data['type'] ) {
			return ! empty( self::decode_alt_proposal( $data['proposed_value'] ) );
		}

		return true;
	}

	/**
	 * Decode an image_alt_text proposal into a clean list of entries.
	 *
	 * @param string|null $proposed JSON stored in proposed_value: { "images": [ { "id": 12, "alt": "..." } ] }.
	 * @return array List of array( 'id' => int, 'alt' => string ).
	 */
	private static function decode_alt_proposal( $proposed ) {
		$decoded = json_decode( (string) $proposed, true );
		if ( ! is_array( $decoded ) || empty( $decoded['images'] ) || ! is_array( $decoded['images'] ) ) {
			return array();
		}

		$entries = array();
		foreach ( $decoded['images'] as $image ) {
			if ( ! is_array( $image ) || empty( $image['id'] ) || ! isset( $image['alt'] ) || ! is_scalar( $image['alt'] ) ) {
				continue;
			}

			$image_id = absint( $image['id'] );
			$alt      = trim( (string) $image['alt'] );
			if ( $image_id && '' !== $alt ) {
				$entries[] = array(
					'id'  => $image_id,
					'alt' => $alt,
				);
			}
		}

		return $entries;
	}

	/**
	 * Read the image alt backup map of a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array Attachment ID => alt text before Apply.
	 */
	private static function get_image_alt_backup( $product_id ) {
		$raw     = get_post_meta( $product_id, self::BACKUP_IMAGE_ALTS_META, true );
		$decoded = ( is_string( $raw ) && '' !== $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$backup = array();
		foreach ( $decoded as $image_id => $alt ) {
			$image_id = absint( $image_id );
			if ( $image_id && is_scalar( $alt ) ) {
				$backup[ $image_id ] = (string) $alt;
			}
		}

		return $backup;
	}

	/**
	 * Save the image alt backup map of a product, or delete it when empty.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $backup     Attachment ID => alt text before Apply.
	 */
	private static function save_image_alt_backup( $product_id, array $backup ) {
		if ( empty( $backup ) ) {
			delete_post_meta( $product_id, self::BACKUP_IMAGE_ALTS_META );
			return;
		}

		// update_post_meta() unslashes its value, and JSON escapes use backslashes, so slash it first.
		update_post_meta( $product_id, self::BACKUP_IMAGE_ALTS_META, wp_slash( wp_json_encode( $backup, JSON_FORCE_OBJECT ) ) );
	}

	/**
	 * Fetch suggestion rows for a given status, newest first.
	 *
	 * @param string $status One of pending, applied, dismissed, undone, resolved.
	 * @return array
	 */
	private static function get_suggestions_by_status( $status ) {
		global $wpdb;

		$table = $wpdb->prefix . ADDPLUG_CRO_TABLE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status
			)
		);

		return $results ? $results : array();
	}

	/**
	 * Fetch a single suggestion row by ID.
	 *
	 * @param int $id Suggestion row ID.
	 * @return object|null
	 */
	private static function get_suggestion( $id ) {
		global $wpdb;

		$table = $wpdb->prefix . ADDPLUG_CRO_TABLE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			)
		);
	}

	/**
	 * Move a suggestion from one status to another, only if it still has the
	 * expected status. Because the check and the change happen in a single
	 * query, a double click cannot apply or undo the same suggestion twice.
	 *
	 * @param int    $id   Suggestion row ID.
	 * @param string $from Expected current status.
	 * @param string $to   New status.
	 * @return bool True when the row was changed.
	 */
	private static function transition_status( $id, $from, $to ) {
		global $wpdb;

		$table = $wpdb->prefix . ADDPLUG_CRO_TABLE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table,
			array( 'status' => $to ),
			array(
				'id'     => $id,
				'status' => $from,
			),
			array( '%s' ),
			array( '%d', '%s' )
		);

		return is_int( $updated ) && $updated > 0;
	}

	/* ------------------------------------------------------------------ *
	 * admin-post action handlers
	 * ------------------------------------------------------------------ */

	/**
	 * Handle the Scan now button: run the same analysis as the weekly cron.
	 */
	public static function handle_scan_now() {
		self::guard_request();

		// Suggestion text is stored, and parts of it (alt text, detail labels)
		// end up on the storefront on Apply, so a manual scan uses the site
		// language, exactly like the weekly scan, not this user's own language.
		$switched = switch_to_locale( get_locale() );
		$result   = AddPlug_CRO_Scheduler::run_analysis();
		if ( $switched ) {
			restore_previous_locale();
		}

		$status = ( is_array( $result ) && isset( $result['status'] ) ) ? $result['status'] : 'failed';
		if ( 'busy' === $status ) {
			self::redirect_with_notice( 'scan_busy' );
		}
		if ( 'done' !== $status ) {
			self::redirect_with_notice( 'scan_failed' );
		}

		$new      = isset( $result['new'] ) ? absint( $result['new'] ) : 0;
		$resolved = isset( $result['resolved'] ) ? absint( $result['resolved'] ) : 0;

		self::redirect_with_notice(
			'scanned',
			array(
				'addplug_new'      => $new,
				'addplug_resolved' => $resolved,
			)
		);
	}

	/**
	 * Handle the Apply action. Type, product and value always come from the
	 * stored suggestion, never from the request.
	 */
	public static function handle_apply() {
		self::guard_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in guard_request() above.
		$suggestion_id = isset( $_POST['suggestion_id'] ) ? absint( $_POST['suggestion_id'] ) : 0;
		$row           = $suggestion_id ? self::get_suggestion( $suggestion_id ) : null;

		if ( ! $row ) {
			self::redirect_with_notice( 'not_found' );
		}

		if ( 'pending' !== $row->status || ! self::transition_status( $suggestion_id, 'pending', 'applied' ) ) {
			self::redirect_with_notice( 'not_pending' );
		}

		$result = self::apply_suggestion_to_product( (int) $row->product_id, (string) $row->type, $row->proposed_value, $row->current_value );

		if ( is_wp_error( $result ) ) {
			// A suggestion that no longer fits the product is closed, so the
			// next scan can make a fresh one. Any other failure leaves it
			// waiting for review.
			$code = $result->get_error_code();
			self::transition_status( $suggestion_id, 'applied', in_array( $code, array( 'alt_present', 'outdated' ), true ) ? 'resolved' : 'pending' );
			self::redirect_with_notice( $code );
		}

		self::redirect_with_notice( 'applied' );
	}

	/**
	 * Handle the Dismiss action. The store is never touched.
	 */
	public static function handle_dismiss() {
		self::guard_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in guard_request() above.
		$suggestion_id = isset( $_POST['suggestion_id'] ) ? absint( $_POST['suggestion_id'] ) : 0;
		$row           = $suggestion_id ? self::get_suggestion( $suggestion_id ) : null;

		if ( ! $row ) {
			self::redirect_with_notice( 'not_found' );
		}

		if ( 'pending' !== $row->status || ! self::transition_status( $suggestion_id, 'pending', 'dismissed' ) ) {
			self::redirect_with_notice( 'not_pending' );
		}

		self::redirect_with_notice( 'dismissed' );
	}

	/**
	 * Handle the Undo action for a previously applied suggestion.
	 */
	public static function handle_undo() {
		self::guard_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce already verified in guard_request() above.
		$suggestion_id = isset( $_POST['suggestion_id'] ) ? absint( $_POST['suggestion_id'] ) : 0;
		$row           = $suggestion_id ? self::get_suggestion( $suggestion_id ) : null;

		if ( ! $row ) {
			self::redirect_with_notice( 'not_found' );
		}

		if ( 'applied' !== $row->status || ! self::transition_status( $suggestion_id, 'applied', 'undone' ) ) {
			self::redirect_with_notice( 'not_applied' );
		}

		$result = self::undo_suggestion( (int) $row->product_id, (string) $row->type, $row->proposed_value );

		if ( is_wp_error( $result ) ) {
			self::transition_status( $suggestion_id, 'undone', 'applied' );
			self::redirect_with_notice( $result->get_error_code() );
		}

		// A string result is a notice code for an undo that finished with a caveat.
		self::redirect_with_notice( is_string( $result ) ? $result : 'undone' );
	}

	/**
	 * Shared guard for every admin-post handler: capability plus nonce.
	 * Dies with a 403 rather than returning, since the caller relies on
	 * this to stop execution before touching any data.
	 */
	private static function guard_request() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'You do not have permission to perform this action.', 'ls-webstudio-product-optimizer' ),
				esc_html__( 'Forbidden', 'ls-webstudio-product-optimizer' ),
				array( 'response' => 403 )
			);
		}

		check_admin_referer( self::NONCE_ACTION, self::NONCE_FIELD );
	}

	/**
	 * Redirect back to the dashboard with a notice code, then stop.
	 *
	 * @param string $code  Notice code, a key of notice_messages() or 'scanned'.
	 * @param array  $extra Extra integer query arguments (scan counts).
	 */
	private static function redirect_with_notice( $code, array $extra = array() ) {
		$url = add_query_arg(
			array_merge(
				array(
					'page'           => self::PAGE_SLUG,
					'addplug_notice' => sanitize_key( $code ),
				),
				array_map( 'absint', $extra )
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Build a WP_Error whose code doubles as the notice code.
	 *
	 * @param string $code Key of notice_messages().
	 * @return WP_Error
	 */
	private static function error( $code ) {
		$messages = self::notice_messages();
		return new WP_Error( $code, isset( $messages[ $code ] ) ? $messages[ $code ][1] : $code );
	}

	/* ------------------------------------------------------------------ *
	 * Apply and Undo
	 * ------------------------------------------------------------------ */

	/**
	 * Apply one suggestion to the live product, backing up what it replaces
	 * so Undo can restore it.
	 *
	 * @param int         $product_id     WooCommerce product ID.
	 * @param string      $type           Suggestion type.
	 * @param string|null $proposed_value Stored proposed value (null for advice only).
	 * @param string|null $current_value  Stored value the suggestion was based on.
	 * @return true|WP_Error
	 */
	private static function apply_suggestion_to_product( $product_id, $type, $proposed_value, $current_value = null ) {
		$proposed = is_string( $proposed_value ) ? $proposed_value : '';

		// Advice only suggestions (missing_price, missing_image, price_anomaly)
		// never carry a value to write, so there is nothing to apply.
		if ( ! in_array( $type, self::ACTIONABLE_TYPES, true ) || '' === trim( $proposed ) ) {
			return self::error( 'no_fix' );
		}

		$product = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof WC_Product ) {
			return self::error( 'product_missing' );
		}

		switch ( $type ) {
			case 'title_rewrite':
				// The proposal extends the title as it was at scan time. If the
				// merchant renamed the product since, applying it would undo
				// their change.
				if ( null !== $current_value && self::plain( $product->get_name( 'edit' ) ) !== self::plain( $current_value ) ) {
					return self::error( 'outdated' );
				}
				update_post_meta( $product_id, self::BACKUP_TITLE_META, wp_slash( $product->get_name( 'edit' ) ) );
				$product->set_name( sanitize_text_field( $proposed ) );
				$product->save();
				return true;

			case 'description_details':
				return self::apply_description_details( $product, $proposed );

			case 'image_alt_text':
				return self::apply_image_alt_text( $product, $proposed );

			case 'description_rewrite':
				// Legacy type from 1.1.x and earlier: replaces the whole description.
				update_post_meta( $product_id, self::BACKUP_DESCRIPTION_META, $product->get_description() );
				$product->set_description( wp_kses_post( (string) $proposed_value ) );
				$product->save();
				return true;

			case 'missing_alt_text':
				// Legacy type from 1.1.x and earlier: sets the featured image alt.
				$image_id = $product->get_image_id();
				if ( ! $image_id ) {
					return self::error( 'no_image' );
				}
				$current_alt = get_post_meta( $image_id, '_wp_attachment_image_alt', true );
				update_post_meta( $image_id, self::BACKUP_IMAGE_ALT_META, $current_alt );
				update_post_meta( $image_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $proposed_value ) );
				return true;
		}

		return self::error( 'unknown_type' );
	}

	/**
	 * Append the details block below the existing description. The
	 * merchant's own text and HTML are kept exactly as they are; only the
	 * appended block is filtered.
	 *
	 * @param WC_Product $product  Product.
	 * @param string     $proposed Details block HTML from the analyzer.
	 * @return true
	 */
	private static function apply_description_details( WC_Product $product, $proposed ) {
		$raw   = (string) $product->get_description( 'edit' );
		$block = wp_kses_post( $proposed );

		update_post_meta( $product->get_id(), self::BACKUP_DESCRIPTION_DETAILS_META, wp_slash( $raw ) );

		$product->set_description( '' === trim( $raw ) ? $block : $raw . "\n\n" . $block );
		$product->save();
		return true;
	}

	/**
	 * Fill in alt text on the product's own images that have none. An image
	 * that already has alt text is never overwritten.
	 *
	 * @param WC_Product $product  Product.
	 * @param string     $proposed JSON proposal from the analyzer.
	 * @return true|WP_Error
	 */
	private static function apply_image_alt_text( WC_Product $product, $proposed ) {
		$product_id = $product->get_id();
		$own_images = array_map( 'absint', array_merge( array( $product->get_image_id( 'edit' ) ), $product->get_gallery_image_ids( 'edit' ) ) );
		$backup     = self::get_image_alt_backup( $product_id );
		$changed    = 0;

		foreach ( self::decode_alt_proposal( $proposed ) as $entry ) {
			$image_id = $entry['id'];
			$alt      = sanitize_text_field( $entry['alt'] );

			if ( '' === $alt || ! in_array( $image_id, $own_images, true ) || 'attachment' !== get_post_type( $image_id ) ) {
				continue;
			}

			$current = (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true );
			if ( '' !== trim( $current ) ) {
				continue;
			}

			// Keep the oldest backup if this image was already filled in by an earlier suggestion.
			if ( ! array_key_exists( $image_id, $backup ) ) {
				$backup[ $image_id ] = $current;
			}

			update_post_meta( $image_id, '_wp_attachment_image_alt', wp_slash( $alt ) );
			++$changed;
		}

		if ( 0 === $changed ) {
			return self::error( 'alt_present' );
		}

		self::save_image_alt_backup( $product_id, $backup );
		return true;
	}

	/**
	 * Reverse a previously applied suggestion using its backup.
	 *
	 * @param int         $product_id     WooCommerce product ID.
	 * @param string      $type           Suggestion type.
	 * @param string|null $proposed_value Stored proposed value of the suggestion.
	 * @return true|string|WP_Error True when undone, a notice code when undone
	 *                              with a caveat, or an error when nothing changed.
	 */
	private static function undo_suggestion( $product_id, $type, $proposed_value ) {
		if ( ! $product_id || in_array( $type, self::ADVICE_TYPES, true ) ) {
			// Nothing was written to the store on Apply, so there is nothing to restore.
			return true;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return self::error( 'load_failed' );
		}

		switch ( $type ) {
			case 'title_rewrite':
				if ( metadata_exists( 'post', $product_id, self::BACKUP_TITLE_META ) ) {
					$product->set_name( (string) get_post_meta( $product_id, self::BACKUP_TITLE_META, true ) );
					$product->save();
				}
				delete_post_meta( $product_id, self::BACKUP_TITLE_META );
				return true;

			case 'description_details':
				return self::undo_description_details( $product, (string) $proposed_value );

			case 'image_alt_text':
				self::undo_image_alt_text( $product_id, $proposed_value );
				return true;

			case 'description_rewrite':
				// Legacy type from 1.1.x and earlier.
				if ( metadata_exists( 'post', $product_id, self::BACKUP_DESCRIPTION_META ) ) {
					$backup = get_post_meta( $product_id, self::BACKUP_DESCRIPTION_META, true );
					$product->set_description( is_string( $backup ) ? $backup : $product->get_description() );
					$product->save();
				}
				delete_post_meta( $product_id, self::BACKUP_DESCRIPTION_META );
				return true;

			case 'missing_alt_text':
				// Legacy type from 1.1.x and earlier.
				$image_id = $product->get_image_id();
				if ( ! $image_id ) {
					return self::error( 'no_image_restore' );
				}
				if ( metadata_exists( 'post', $image_id, self::BACKUP_IMAGE_ALT_META ) ) {
					$backup = get_post_meta( $image_id, self::BACKUP_IMAGE_ALT_META, true );
					update_post_meta( $image_id, '_wp_attachment_image_alt', is_string( $backup ) ? $backup : '' );
				}
				delete_post_meta( $image_id, self::BACKUP_IMAGE_ALT_META );
				return true;
		}

		return self::error( 'unknown_type' );
	}

	/**
	 * Take back a details list that Apply appended to the description.
	 *
	 * When the description is exactly what Apply left, the saved original is
	 * restored. Otherwise only the list is removed, so anything the merchant
	 * wrote since then stays. Saving the product in the editor can reformat
	 * the list (indentation, line breaks, encoded characters), so the list is
	 * matched loosely. When it cannot be found at all, the description is not
	 * touched: restoring the old copy would throw away the merchant's edits.
	 *
	 * @param WC_Product $product  Product.
	 * @param string     $proposed Details block HTML stored on the suggestion.
	 * @return true|string True when undone, or the 'details_changed' notice code
	 *                     when the description was left as it is.
	 */
	private static function undo_description_details( WC_Product $product, $proposed ) {
		$product_id = $product->get_id();
		$current    = (string) $product->get_description( 'edit' );
		$block      = trim( wp_kses_post( $proposed ) );
		$has_backup = metadata_exists( 'post', $product_id, self::BACKUP_DESCRIPTION_DETAILS_META );
		$backup     = $has_backup ? (string) get_post_meta( $product_id, self::BACKUP_DESCRIPTION_DETAILS_META, true ) : '';
		$outcome    = true;

		$untouched = $has_backup && '' !== $block && (
			$current === $backup . "\n\n" . $block || ( '' === trim( $backup ) && $current === $block )
		);

		if ( $untouched ) {
			$product->set_description( $backup );
			$product->save();
		} else {
			$without = self::remove_details_block( $current, $block );
			if ( null !== $without ) {
				$product->set_description( $without );
				$product->save();
			} else {
				$outcome = 'details_changed';
			}
		}

		delete_post_meta( $product_id, self::BACKUP_DESCRIPTION_DETAILS_META );
		return $outcome;
	}

	/**
	 * Remove the last copy of a details block from a description, together
	 * with the blank lines in front of it. Whitespace between tags and the
	 * encoding of special characters may differ from the stored block.
	 *
	 * @param string $description Current description.
	 * @param string $block       Details block HTML.
	 * @return string|null The description without the block, or null when it was not found.
	 */
	private static function remove_details_block( $description, $block ) {
		if ( '' === $block ) {
			return null;
		}

		$tokens = preg_split( '/(<[^>]+>)/', $block, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $tokens ) ) {
			return null;
		}

		$parts = array();
		foreach ( $tokens as $token ) {
			if ( '<' === $token[0] ) {
				$parts[] = preg_quote( $token, '/' );
			} elseif ( '' !== trim( $token ) ) {
				$parts[] = self::loose_text_pattern( trim( $token ) );
			}
		}

		$space   = '(?:\s|&nbsp;|&#0*160;|\x{00A0})*';
		$pattern = '/' . $space . implode( $space, $parts ) . '/u';

		if ( ! preg_match_all( $pattern, $description, $matches, PREG_OFFSET_CAPTURE ) || empty( $matches[0] ) ) {
			return null;
		}

		$last = end( $matches[0] );
		return substr( $description, 0, $last[1] ) . substr( $description, $last[1] + strlen( $last[0] ) );
	}

	/**
	 * Regex for a piece of text that also matches its HTML encoded forms,
	 * such as &amp; for & or &#039; for an apostrophe, and any run of
	 * whitespace for a space.
	 *
	 * @param string $text Text from the stored block, possibly with entities.
	 * @return string Regex fragment, for a pattern with the u modifier and / delimiters.
	 */
	private static function loose_text_pattern( $text ) {
		$variants = array(
			'&' => '(?:&|&amp;|&#0*38;|&#x0*26;)',
			'<' => '(?:<|&lt;|&#0*60;)',
			'>' => '(?:>|&gt;|&#0*62;)',
			'"' => '(?:"|&quot;|&#0*34;)',
			"'" => '(?:\'|&#0*39;|&apos;|&#x0*27;)',
		);

		$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$chars   = preg_split( '//u', $decoded, -1, PREG_SPLIT_NO_EMPTY );
		$pattern = '';
		$in_gap  = false;

		foreach ( (array) $chars as $char ) {
			if ( 1 === preg_match( '/^[\s\x{00A0}]$/u', $char ) ) {
				if ( ! $in_gap ) {
					$pattern .= '(?:\s|&nbsp;|&#0*160;|\x{00A0})+';
					$in_gap   = true;
				}
				continue;
			}

			$in_gap   = false;
			$pattern .= isset( $variants[ $char ] ) ? $variants[ $char ] : preg_quote( $char, '/' );
		}

		return $pattern;
	}

	/**
	 * Plain text form of a title for comparisons: tags removed, entities
	 * decoded, and whitespace collapsed, the same way the scan reads it.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function plain( $value ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
	}

	/**
	 * Restore the alt text of the images one image_alt_text suggestion filled in.
	 * Images belonging to another applied suggestion stay in the backup map, and
	 * an image whose alt text the merchant has rewritten since is left alone.
	 *
	 * @param int         $product_id     Product ID.
	 * @param string|null $proposed_value Stored JSON proposal of the suggestion.
	 */
	private static function undo_image_alt_text( $product_id, $proposed_value ) {
		$backup = self::get_image_alt_backup( $product_id );

		$applied = array();
		foreach ( self::decode_alt_proposal( $proposed_value ) as $entry ) {
			$applied[ $entry['id'] ] = sanitize_text_field( $entry['alt'] );
		}

		foreach ( $backup as $image_id => $previous ) {
			if ( ! empty( $applied ) && ! isset( $applied[ $image_id ] ) ) {
				continue;
			}

			unset( $backup[ $image_id ] );

			if ( 'attachment' !== get_post_type( $image_id ) ) {
				continue;
			}

			$current = (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true );
			if ( isset( $applied[ $image_id ] ) && $current !== $applied[ $image_id ] ) {
				continue;
			}

			update_post_meta( $image_id, '_wp_attachment_image_alt', wp_slash( $previous ) );
		}

		self::save_image_alt_backup( $product_id, $backup );
	}
}
