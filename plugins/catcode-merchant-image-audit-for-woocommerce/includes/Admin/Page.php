<?php
/**
 * WooCommerce → Merchant Image Audit: overview, product list, settings.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Admin;

use CatcodeMia\Core\Csv;
use CatcodeMia\Core\Gla;
use CatcodeMia\Core\Scanner;
use CatcodeMia\Core\Settings;
use CatcodeMia\Core\Store;

defined( 'ABSPATH' ) || exit;

class Page {

	public const SLUG = 'catcode-mia';

	public const NONCE = 'catcode_mia_admin';

	/** Google's help page about the new minimum. */
	public const GOOGLE_HELP = 'https://support.google.com/merchants/answer/16989427';

	/** @var string */
	private $hook_suffix = '';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_catcode_mia_save', array( $this, 'save' ) );
		add_action( 'admin_post_catcode_mia_csv', array( $this, 'csv' ) );
		add_action( 'wp_ajax_catcode_mia_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_catcode_mia_gla_restore', array( $this, 'ajax_gla_restore' ) );
	}

	public function menu(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Merchant Image Audit', 'catcode-merchant-image-audit-for-woocommerce' ),
			__( 'Merchant Image Audit', 'catcode-merchant-image-audit-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/** @param string $hook Current admin page. */
	public function assets( $hook ): void {
		if ( '' === $this->hook_suffix || $hook !== $this->hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'catcode-mia-admin', CATCODE_MIA_URL . 'assets/css/admin.css', array(), CATCODE_MIA_VERSION );
		wp_enqueue_script( 'catcode-mia-admin', CATCODE_MIA_URL . 'assets/js/admin.js', array(), CATCODE_MIA_VERSION, true );
		$cfg = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::NONCE ),
			'listUrl' => self::url( 'list' ),
			'homeUrl' => self::url(),
			'i18n'    => array(
				'network'  => __( 'Could not reach the server. Try again in a moment.', 'catcode-merchant-image-audit-for-woocommerce' ),
				/* translators: 1: products done, 2: products in total. */
				'progress' => __( 'Checked %1$s of %2$s products…', 'catcode-merchant-image-audit-for-woocommerce' ),
				'finished' => __( 'Done. Loading the results…', 'catcode-merchant-image-audit-for-woocommerce' ),
				/* translators: %s: number of products. */
				'handled'  => __( 'Products handled: %s…', 'catcode-merchant-image-audit-for-woocommerce' ),
				'confirm'  => __( 'Change the images of these products? Every change can be undone from this screen.', 'catcode-merchant-image-audit-for-woocommerce' ),
				'confirmU' => __( 'Return all changed products to the images they had before?', 'catcode-merchant-image-audit-for-woocommerce' ),
			),
		);
		wp_localize_script( 'catcode-mia-admin', 'catcodeMia', $cfg );
	}

	/**
	 * @param string              $tab  Tab.
	 * @param array<string,mixed> $args Extra query arguments.
	 */
	public static function url( string $tab = '', array $args = array() ): string {
		$args = array_merge( array( 'page' => self::SLUG ), '' !== $tab ? array( 'tab' => $tab ) : array(), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}


	/* ---------------------------------------------------------------- screens */

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab switch, read-only.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'overview';
		$tabs = array(
			'overview' => __( 'Overview', 'catcode-merchant-image-audit-for-woocommerce' ),
			'list'     => __( 'Products', 'catcode-merchant-image-audit-for-woocommerce' ),
			'settings' => __( 'Settings', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}

		echo '<div class="wrap catcode-mia-admin">';
		echo '<h1>' . esc_html__( 'Merchant Image Audit', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message after redirect, read-only.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p></div>';
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( 'overview' === $key ? '' : $key ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		switch ( $tab ) {
			case 'list':
				$this->render_list();
				break;
			case 'settings':
				$this->render_settings();
				break;
			default:
				$this->render_overview();
		}
		echo '</div>';
	}

	/* ---------------------------------------------------------------- overview */

	private function render_overview(): void {
		$state = Scanner::state();

		echo '<div class="catcode-mia-card">';
		echo '<h2>' . esc_html__( 'What Google requires', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Google Merchant Center is raising the minimum size of product images (image_link and additional_image_link) to 500×500 pixels for all product categories. Merchant Center shows the warning "Image too small for upcoming enforcement" since 14 April 2026; enforcement starts on 31 January 2027.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p>';
		echo '<p>' . esc_html__( 'Google says it will optimize some images smaller than 500×500 itself, but does not say which ones. The reliable fix is an image of at least 500×500 px; Google recommends about 1500×1500 px.', 'catcode-merchant-image-audit-for-woocommerce' ) . ' ';
		echo '<a href="' . esc_url( self::GOOGLE_HELP ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Merchant Center Help', 'catcode-merchant-image-audit-for-woocommerce' ) . '</a></p>';
		echo '</div>';

		echo '<div class="catcode-mia-card" id="catcode-mia-scan">';
		echo '<h2>' . esc_html__( 'Audit', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h2>';
		if ( 'running' === $state['status'] ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: products done, 2: products in total. */
					__( 'An audit is in progress: %1$s of %2$s products checked.', 'catcode-merchant-image-audit-for-woocommerce' ),
					number_format_i18n( (int) $state['done'] ),
					number_format_i18n( (int) $state['total'] )
				)
			) . '</p>';
		} elseif ( (int) $state['finished'] > 0 ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: date and time of the last audit. */
					__( 'Last full audit: %s.', 'catcode-merchant-image-audit-for-woocommerce' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $state['finished'] )
				)
			);
			if ( Settings::is_on( 'rescan_on_save' ) ) {
				echo ' ' . esc_html__( 'Products saved since then are re-checked on save.', 'catcode-merchant-image-audit-for-woocommerce' );
			}
			echo '</p>';
		} else {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: number of products. */
					__( 'Products to check: %s. The audit reads the size WordPress stored for each image and does not change anything in the shop.', 'catcode-merchant-image-audit-for-woocommerce' ),
					number_format_i18n( Scanner::count_products() )
				)
			) . '</p>';
		}
		echo '<p class="catcode-mia-actions">';
		if ( 'running' === $state['status'] ) {
			echo '<button type="button" class="button button-primary" id="catcode-mia-scan-continue">' . esc_html__( 'Continue the audit', 'catcode-merchant-image-audit-for-woocommerce' ) . '</button> ';
		}
		echo '<button type="button" class="button' . ( 'running' === $state['status'] ? '' : ' button-primary' ) . '" id="catcode-mia-scan-start">' . esc_html( (int) $state['finished'] > 0 || 'running' === $state['status'] ? __( 'Run the audit again', 'catcode-merchant-image-audit-for-woocommerce' ) : __( 'Run the audit', 'catcode-merchant-image-audit-for-woocommerce' ) ) . '</button>';
		echo '</p>';
		echo '<div class="catcode-mia-progress" id="catcode-mia-progress" hidden><div class="catcode-mia-progress__bar"></div></div>';
		echo '<p id="catcode-mia-scan-msg" class="catcode-mia-msg" aria-live="polite"></p>';
		echo '</div>';

		if ( ! Scanner::has_results() ) {
			$this->render_gla_restore();
			return;
		}

		$s = Store::summary();
		echo '<div class="catcode-mia-card">';
		echo '<h2>' . esc_html(
			sprintf(
				/* translators: 1: minimum width, 2: minimum height. */
				__( 'Result for the minimum of %1$d×%2$d px', 'catcode-merchant-image-audit-for-woocommerce' ),
				Settings::min_width(),
				Settings::min_height()
			)
		) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: products and variations, 2: products. */
				__( 'Checked: %1$s offers (simple products and variations) in %2$s products.', 'catcode-merchant-image-audit-for-woocommerce' ),
				number_format_i18n( $s['items'] ),
				number_format_i18n( $s['products'] )
			)
		) . '</p>';

		$rows = array(
			array( 'ok', __( 'Main image is large enough', 'catcode-merchant-image-audit-for-woocommerce' ), $s['v_ok'], '' ),
			array( 'fixable', __( 'Main image too small, a large one is in the gallery', 'catcode-merchant-image-audit-for-woocommerce' ), $s['v_fixable'], __( 'Make the large gallery image the main image (or let a feed use it).', 'catcode-merchant-image-audit-for-woocommerce' ) ),
			array( 'small', __( 'No image large enough', 'catcode-merchant-image-audit-for-woocommerce' ), $s['v_small'], __( 'These offers need a new photo or a larger original.', 'catcode-merchant-image-audit-for-woocommerce' ) ),
			array( 'bad', __( 'Main image unusable', 'catcode-merchant-image-audit-for-woocommerce' ), $s['v_bad'], __( 'The file is missing, in a format Google does not accept, or over 64 megapixels / 16 MB.', 'catcode-merchant-image-audit-for-woocommerce' ) ),
			array( 'none', __( 'No image', 'catcode-merchant-image-audit-for-woocommerce' ), $s['v_none'], '' ),
			array( 'extra', __( 'Main image fine, but some gallery images are too small or unusable', 'catcode-merchant-image-audit-for-woocommerce' ), $s['extra_bad'], __( 'They are sent as additional_image_link and fall under the same minimum.', 'catcode-merchant-image-audit-for-woocommerce' ) ),
		);
		echo '<table class="widefat striped catcode-mia-summary"><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr class="catcode-mia-v-' . esc_attr( $r[0] ) . '"><th scope="row">' . esc_html( $r[1] );
			if ( '' !== $r[3] ) {
				echo '<span class="description">' . esc_html( $r[3] ) . '</span>';
			}
			echo '</th><td class="num">';
			if ( 'ok' !== $r[0] && $r[2] > 0 ) {
				echo '<a href="' . esc_url( self::url( 'list', array( 'filter' => $r[0] ) ) ) . '">' . esc_html( number_format_i18n( $r[2] ) ) . '</a>';
			} else {
				echo esc_html( number_format_i18n( $r[2] ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Images', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h3>';
		echo '<ul class="catcode-mia-facts">';
		echo '<li>' . esc_html( sprintf( /* translators: %s: number. */ __( 'Different images used by products: %s', 'catcode-merchant-image-audit-for-woocommerce' ), number_format_i18n( $s['images'] ) ) ) . '</li>';
		echo '<li>' . esc_html( sprintf( /* translators: %s: number. */ __( 'Too small: %s', 'catcode-merchant-image-audit-for-woocommerce' ), number_format_i18n( $s['img_small'] ) ) ) . '</li>';
		echo '<li>' . esc_html( sprintf( /* translators: %s: number. */ __( 'Unusable (missing file, format, over the limits): %s', 'catcode-merchant-image-audit-for-woocommerce' ), number_format_i18n( $s['img_bad'] ) ) ) . '</li>';
		echo '<li>' . esc_html( sprintf( /* translators: %s: number. */ __( 'Large enough, but under the recommended 1500×1500: %s', 'catcode-merchant-image-audit-for-woocommerce' ), number_format_i18n( $s['img_rec'] ) ) ) . '</li>';
		echo '</ul>';

		if ( $s['better'] > 0 ) {
			echo '<h3>' . esc_html__( 'Larger originals found', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h3>';
			echo '<p>' . esc_html__( 'Often a small product image is a thumbnail (a file name ending in -300x300) that was uploaded or imported as an image of its own, while the full picture is still on the site.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p>';
			echo '<ul class="catcode-mia-facts">';
			echo '<li>' . esc_html( sprintf( /* translators: %s: number. */ __( 'In the media library: %s', 'catcode-merchant-image-audit-for-woocommerce' ), number_format_i18n( $s['better_lib'] ) ) ) . '</li>';
			echo '<li>' . esc_html( sprintf( /* translators: %s: number. */ __( 'As a file next to it, not in the media library: %s', 'catcode-merchant-image-audit-for-woocommerce' ), number_format_i18n( $s['better_file'] ) ) ) . '</li>';
			echo '<li>' . esc_html( sprintf( /* translators: %s: number. */ __( 'Cropped in the WordPress image editor, the original is kept ("Restore original image"): %s', 'catcode-merchant-image-audit-for-woocommerce' ), number_format_i18n( $s['better_edit'] ) ) ) . '</li>';
			echo '</ul>';
			echo '<p><a class="button" href="' . esc_url( self::url( 'list', array( 'filter' => 'better' ) ) ) . '">' . esc_html__( 'Show these products', 'catcode-merchant-image-audit-for-woocommerce' ) . '</a></p>';
		}
		echo '</div>';

		$this->render_export();
		$this->render_gla_restore();
	}

	private function render_export(): void {
		echo '<div class="catcode-mia-card">';
		echo '<h2>' . esc_html__( 'Export to CSV', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'One line per image: product, SKU, image URL, size, what is wrong and where a larger original is. Opens in Excel and Google Sheets; hand it to whoever re-shoots or replaces the photos.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'catcode_mia_csv' );
		echo '<input type="hidden" name="action" value="catcode_mia_csv">';
		echo '<p><label><input type="radio" name="scope" value="problems" checked> ' . esc_html__( 'Only the problems', 'catcode-merchant-image-audit-for-woocommerce' ) . '</label><br>';
		echo '<label><input type="radio" name="scope" value="all"> ' . esc_html__( 'All products and images', 'catcode-merchant-image-audit-for-woocommerce' ) . '</label></p>';
		echo '<p><label><input type="radio" name="delimiter" value="," checked> ' . esc_html__( 'Comma separated', 'catcode-merchant-image-audit-for-woocommerce' ) . '</label><br>';
		echo '<label><input type="radio" name="delimiter" value=";"> ' . esc_html__( 'Semicolon separated (Excel with a comma as the decimal separator)', 'catcode-merchant-image-audit-for-woocommerce' ) . '</label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Download CSV', 'catcode-merchant-image-audit-for-woocommerce' ) . '</button></p>';
		echo '</form></div>';
	}

	private function render_gla_restore(): void {
		$count = Gla::excluded_count();
		if ( $count < 1 ) {
			return;
		}
		echo '<div class="catcode-mia-card">';
		echo '<h2>' . esc_html__( 'Google for WooCommerce', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: number of products. */
				__( 'Products this plugin set to "Don\'t Sync and show" because they had no large image: %s. Return them to the visibility they had before:', 'catcode-merchant-image-audit-for-woocommerce' ),
				number_format_i18n( $count )
			)
		) . '</p>';
		echo '<p><button type="button" class="button" id="catcode-mia-gla-restore" data-total="' . esc_attr( (string) $count ) . '">' . esc_html__( 'Sync them again', 'catcode-merchant-image-audit-for-woocommerce' ) . '</button></p>';
		echo '<p id="catcode-mia-gla-msg" class="catcode-mia-msg" aria-live="polite"></p>';
		echo '</div>';
	}


	/* ---------------------------------------------------------------- product list */

	private function render_list(): void {
		if ( ! Scanner::has_results() && 'running' !== Scanner::state()['status'] ) {
			echo '<div class="catcode-mia-card"><p>' . esc_html__( 'Run the audit first.', 'catcode-merchant-image-audit-for-woocommerce' ) . ' <a class="button button-primary" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Overview', 'catcode-merchant-image-audit-for-woocommerce' ) . '</a></p></div>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['filter'] ) ) : 'problems';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$filters = array(
			'problems' => __( 'All problems', 'catcode-merchant-image-audit-for-woocommerce' ),
			'fixable'  => __( 'Large image in the gallery', 'catcode-merchant-image-audit-for-woocommerce' ),
			'small'    => __( 'No image large enough', 'catcode-merchant-image-audit-for-woocommerce' ),
			'bad'      => __( 'Unusable', 'catcode-merchant-image-audit-for-woocommerce' ),
			'none'     => __( 'No image', 'catcode-merchant-image-audit-for-woocommerce' ),
			'extra'    => __( 'Small gallery images', 'catcode-merchant-image-audit-for-woocommerce' ),
			'better'   => __( 'Larger original found', 'catcode-merchant-image-audit-for-woocommerce' ),
			'all'      => __( 'Everything', 'catcode-merchant-image-audit-for-woocommerce' ),
		);
		if ( ! isset( $filters[ $filter ] ) ) {
			$filter = 'problems';
		}

		echo '<ul class="subsubsub">';
		$links = array();
		foreach ( $filters as $key => $label ) {
			$links[] = '<li><a href="' . esc_url( self::url( 'list', array( 'filter' => $key ) ) ) . '"' . ( $key === $filter ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo implode( ' |</li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '</ul><div class="clear"></div>';

		$page   = Store::items( $filter, $paged );
		$images = Store::images_for( $page['rows'] );

		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: number of offers. */
				_n( '%s offer', '%s offers', $page['total'], 'catcode-merchant-image-audit-for-woocommerce' ),
				number_format_i18n( $page['total'] )
			)
		) . '</p>';

		echo '<table class="widefat striped catcode-mia-list"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Product', 'catcode-merchant-image-audit-for-woocommerce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Verdict', 'catcode-merchant-image-audit-for-woocommerce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Images Google gets', 'catcode-merchant-image-audit-for-woocommerce' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Action', 'catcode-merchant-image-audit-for-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( ! $page['rows'] ) {
			echo '<tr><td colspan="4">' . esc_html__( 'Nothing here.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</td></tr>';
		}

		$verdicts = Csv::verdict_labels();
		$statuses = Csv::status_labels();
		$roles    = Csv::role_labels();
		$betters  = Csv::better_labels();

		foreach ( $page['rows'] as $item ) {
			$pid     = (int) $item['product_id'];
			$parent  = (int) $item['parent_id'];
			$product = wc_get_product( $pid );
			$edit_id = $parent > 0 ? $parent : $pid;
			$name    = $product ? $product->get_name() : '#' . $pid;
			$sku     = $product ? (string) $product->get_sku() : '';

			echo '<tr><td class="catcode-mia-product">';
			echo '<a href="' . esc_url( (string) get_edit_post_link( $edit_id ) ) . '"><strong>' . esc_html( wp_strip_all_tags( $name ) ) . '</strong></a>';
			echo '<span class="description">ID ' . esc_html( (string) $pid );
			if ( '' !== $sku ) {
				echo ' · SKU ' . esc_html( $sku );
			}
			echo '</span></td>';

			echo '<td class="catcode-mia-v-' . esc_attr( $item['verdict'] ) . '"><strong>' . esc_html( isset( $verdicts[ $item['verdict'] ] ) ? $verdicts[ $item['verdict'] ] : $item['verdict'] ) . '</strong></td>';

			echo '<td><div class="catcode-mia-images">';
			$slots = Csv::rows_for_item( $item, isset( $images[ $pid ] ) ? $images[ $pid ] : array() );
			if ( ! $slots ) {
				echo '<span class="description">' . esc_html__( 'No image', 'catcode-merchant-image-audit-for-woocommerce' ) . '</span>';
			}
			foreach ( $slots as $img ) {
				$att = (int) $img['attachment_id'];
				echo '<figure class="catcode-mia-img is-' . esc_attr( $img['status'] ) . '">';
				$thumb = wp_get_attachment_image( $att, array( 60, 60 ), false, array( 'loading' => 'lazy' ) );
				if ( '' !== $thumb ) {
					echo '<a href="' . esc_url( (string) wp_get_attachment_url( $att ) ) . '" target="_blank" rel="noopener">' . $thumb . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup.
				}
				echo '<figcaption><span>' . esc_html( isset( $roles[ $img['_slot'] ] ) ? $roles[ $img['_slot'] ] : '' ) . '</span>';
				echo '<span>' . esc_html( (int) $img['width'] . '×' . (int) $img['height'] ) . '</span>';
				echo '<span class="catcode-mia-status">' . esc_html( isset( $statuses[ $img['status'] ] ) ? $statuses[ $img['status'] ] : $img['status'] ) . '</span>';
				if ( '' !== $img['better_kind'] ) {
					echo '<span class="catcode-mia-better">' . esc_html(
						sprintf(
							/* translators: 1: width × height, 2: where the original is. */
							__( 'Larger original %1$s: %2$s', 'catcode-merchant-image-audit-for-woocommerce' ),
							(int) $img['better_w'] . '×' . (int) $img['better_h'],
							isset( $betters[ $img['better_kind'] ] ) ? $betters[ $img['better_kind'] ] : ''
						)
					) . '</span>';
				}
				echo '</figcaption></figure>';
			}
			echo '</div></td>';

			echo '<td class="catcode-mia-act">';
			echo '<a class="button button-small" href="' . esc_url( (string) get_edit_post_link( $edit_id ) ) . '">' . esc_html__( 'Edit product', 'catcode-merchant-image-audit-for-woocommerce' ) . '</a>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $page['total'] / Store::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', self::url( 'list', array( 'filter' => $filter ) ) ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
	}

	/* ---------------------------------------------------------------- settings */

	private function render_settings(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="catcode-mia-card">';
		wp_nonce_field( 'catcode_mia_save' );
		echo '<input type="hidden" name="action" value="catcode_mia_save">';
		echo '<h2>' . esc_html__( 'Audit', 'catcode-merchant-image-audit-for-woocommerce' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row">' . esc_html__( 'Minimum size, px', 'catcode-merchant-image-audit-for-woocommerce' ) . '</th><td>';
		echo '<label>' . esc_html__( 'Width', 'catcode-merchant-image-audit-for-woocommerce' ) . ' <input type="number" class="small-text" name="min_width" min="1" max="10000" value="' . esc_attr( (string) Settings::min_width() ) . '"></label> ';
		echo '<label>' . esc_html__( 'Height', 'catcode-merchant-image-audit-for-woocommerce' ) . ' <input type="number" class="small-text" name="min_height" min="1" max="10000" value="' . esc_attr( (string) Settings::min_height() ) . '"></label>';
		echo '<p class="description">' . esc_html__( 'Google Merchant Center: 500×500 from 31 January 2027. Raise it to check against your own standard (for example 1500 for Google\'s recommendation); run the audit again after a change.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p></td></tr>';

		echo '<tr><th scope="row">' . esc_html__( 'Products to check', 'catcode-merchant-image-audit-for-woocommerce' ) . '</th><td>';
		$current = Settings::statuses();
		foreach ( Settings::status_choices() as $key => $label ) {
			echo '<label class="catcode-mia-inline"><input type="checkbox" name="statuses[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $current, true ), true, false ) . '> ' . esc_html( $label ) . '</label> ';
		}
		echo '<p class="description">' . esc_html__( 'Feeds normally send only published products. Disabled variations are never checked.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p></td></tr>';

		$this->checkbox( 'check_files', __( 'Check that files exist', 'catcode-merchant-image-audit-for-woocommerce' ), __( 'An image whose file is gone from the server is reported as missing. Switch off if your images are moved to cloud storage (S3, Bunny and the like) and are not kept on the server.', 'catcode-merchant-image-audit-for-woocommerce' ) );
		$this->checkbox( 'rescan_on_save', __( 'Keep the results up to date', 'catcode-merchant-image-audit-for-woocommerce' ), __( 'A product is checked again when it is saved or when one of its images is edited.', 'catcode-merchant-image-audit-for-woocommerce' ) );

		echo '<tr><th scope="row"><label for="catcode-mia-batch">' . esc_html__( 'Products per step', 'catcode-merchant-image-audit-for-woocommerce' ) . '</label></th><td>';
		echo '<input type="number" class="small-text" id="catcode-mia-batch" name="batch" min="1" max="200" value="' . esc_attr( (string) Settings::int( 'batch' ) ) . '">';
		echo '<p class="description">' . esc_html__( 'Lower it if the audit stops with a server timeout.', 'catcode-merchant-image-audit-for-woocommerce' ) . '</p></td></tr>';
		echo '</table>';


		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save settings', 'catcode-merchant-image-audit-for-woocommerce' ) . '</button></p>';
		echo '</form>';
	}

	private function checkbox( string $key, string $label, string $help = '', bool $locked = false ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $key ) . '" value="yes"' . checked( Settings::is_on( $key ), true, false ) . disabled( $locked, true, false ) . '> ' . esc_html__( 'On', 'catcode-merchant-image-audit-for-woocommerce' ) . '</label>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}


	/* ---------------------------------------------------------------- actions */

	private static function guard( string $action ): void {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'catcode-merchant-image-audit-for-woocommerce' ) );
		}
	}

	public function save(): void {
		self::guard( 'catcode_mia_save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- self::guard() checked the nonce.
		$patch = array(
			'min_width'      => isset( $_POST['min_width'] ) ? max( 1, min( 10000, absint( $_POST['min_width'] ) ) ) : Settings::GOOGLE_MIN,
			'min_height'     => isset( $_POST['min_height'] ) ? max( 1, min( 10000, absint( $_POST['min_height'] ) ) ) : Settings::GOOGLE_MIN,
			'batch'          => isset( $_POST['batch'] ) ? max( 1, min( 200, absint( $_POST['batch'] ) ) ) : 25,
			'check_files'    => isset( $_POST['check_files'] ) ? 'yes' : 'no',
			'rescan_on_save' => isset( $_POST['rescan_on_save'] ) ? 'yes' : 'no',
		);
		$statuses          = isset( $_POST['statuses'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['statuses'] ) ) : array();
		$statuses          = array_values( array_intersect( $statuses, array_keys( Settings::status_choices() ) ) );
		$patch['statuses'] = $statuses ? $statuses : array( 'publish' );

		// phpcs:enable

		Settings::update( $patch );
		wp_safe_redirect( self::url( 'settings', array( 'saved' => 1 ) ) );
		exit;
	}

	public function csv(): void {
		self::guard( 'catcode_mia_csv' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- self::guard() checked the nonce.
		$problems  = ! ( isset( $_POST['scope'] ) && 'all' === sanitize_key( wp_unslash( (string) $_POST['scope'] ) ) );
		$delimiter = isset( $_POST['delimiter'] ) && ';' === sanitize_text_field( wp_unslash( (string) $_POST['delimiter'] ) ) ? ';' : ',';
		// phpcs:enable
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$name = sanitize_file_name( 'merchant-images-' . $host . '-' . wp_date( 'Y-m-d' ) . '.csv' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		Csv::write( $out, $problems, $delimiter );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see above.
		exit;
	}

	private static function ajax_guard(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'catcode-merchant-image-audit-for-woocommerce' ) ), 403 );
		}
	}

	/** op=start begins a new audit, op=step checks the next batch. */
	public function ajax_scan(): void {
		self::ajax_guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_guard() checked the nonce.
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( (string) $_POST['op'] ) ) : 'step';
		$state = 'start' === $op ? Scanner::start( 'admin' ) : Scanner::state();
		if ( 'running' === $state['status'] ) {
			$state = Scanner::step();
		}
		wp_send_json_success(
			array(
				'status' => (string) $state['status'],
				'done'   => (int) $state['done'],
				'total'  => (int) $state['total'],
			)
		);
	}

	/** Return the products this plugin stopped syncing to Google for WooCommerce, in batches. */
	public function ajax_gla_restore(): void {
		self::ajax_guard();
		$left = Gla::restore_batch( 25 );
		wp_send_json_success( array( 'left' => $left ) );
	}
}
