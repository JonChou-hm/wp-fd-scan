<?php
/**
 * Smart Search live results endpoint.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Frontend;

use KeyideasUniversalFilterSearch\Admin\SmartSearchPage;
use KeyideasUniversalFilterSearch\Core\SearchEngine;
use KeyideasUniversalFilterSearch\Core\SearchForms;

defined( 'ABSPATH' ) || exit;

/**
 * Answers the search box while the shopper types: matching products as JSON, or a page to go to.
 */
class LiveSearch {

	/**
	 * Script and style handle.
	 */
	const HANDLE = 'kufs-live-search';

	/**
	 * Register the search box script and style, and load them where the "Load scripts" setting says.
	 *
	 * needed: only on pages whose content has the shortcode; a box rendered elsewhere (a widget or
	 * the header) loads them itself when it renders. all: on every page while Smart Search is on.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		$css = file_exists( KUFS_PLUGIN_PATH . 'assets/frontend/css/live-search.min.css' ) ? 'live-search.min.css' : 'live-search.css';

		wp_register_style( self::HANDLE, KUFS_PLUGIN_URL . 'assets/frontend/css/' . $css, array(), self::asset_version( 'css/' . $css ) );
		wp_register_script( self::HANDLE, KUFS_PLUGIN_URL . 'assets/frontend/js/live-search.js', array(), self::asset_version( 'js/live-search.js' ), true );
		$client = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'i18n'    => array(
				'viewAll'      => __( 'View all results', 'keyideas-universal-filter-search' ),
				/* translators: %s: number of products found. */
				'resultsCount' => __( '%s products found', 'keyideas-universal-filter-search' ),
				/* translators: %s: corrected search term. */
				'showingFor'   => __( 'Showing results for %s', 'keyideas-universal-filter-search' ),
				/* translators: %s: suggested search term. */
				'didYouMean'   => __( 'Did you mean %s?', 'keyideas-universal-filter-search' ),
				/* translators: %s: search term. */
				'goTo'         => __( 'Go to "%s"', 'keyideas-universal-filter-search' ),
				'error'        => __( 'Search is not available right now.', 'keyideas-universal-filter-search' ),
				'recent'       => __( 'Recent searches', 'keyideas-universal-filter-search' ),
				'clear'        => __( 'Clear', 'keyideas-universal-filter-search' ),
			),
		);
wp_localize_script( self::HANDLE, 'kufsLiveSearch', $client );

		$settings = SmartSearchPage::get_settings();

		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$post = get_post();

		// A box that replaces theme search sits in the header of every page, so it loads everywhere.
		if ( 'all' === $settings['assetLoading'] || self::get_replacement_form() || ( is_singular() && $post && has_shortcode( (string) $post->post_content, 'kufs_live_search' ) ) ) {
			self::load_assets();
		}
	}

	/**
	 * Return the active form set to replace theme search, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get_replacement_form() {
		static $form = false;

		if ( false === $form ) {
			$form = null;

			foreach ( SearchForms::get_all() as $row ) {
				if ( ! empty( $row['is_theme_replacement'] ) && 'active' === $row['status'] ) {
					$form = $row;
					break;
				}
			}
		}

		return $form;
	}

	/**
	 * Swap the theme's search boxes for the replacement form while Smart Search is on.
	 *
	 * Covers WordPress's search form (get_search_form), WooCommerce's product search form and widget,
	 * and the Search and Product Search blocks. Themes that print their own search HTML are not
	 * covered; there the shortcode goes into the header instead.
	 *
	 * @return void
	 */
	public static function register_theme_replacement() {
		$settings = SmartSearchPage::get_settings();

		if ( empty( $settings['enabled'] ) || ! self::get_replacement_form() || ! function_exists( 'wc_get_page_permalink' ) ) {
			return;
		}

		add_filter( 'get_product_search_form', array( __CLASS__, 'render_replacement' ), 99 );
		add_filter( 'get_search_form', array( __CLASS__, 'render_replacement' ), 99 );
		add_filter( 'render_block_woocommerce/product-search', array( __CLASS__, 'render_replacement' ), 99 );
		add_filter( 'render_block_core/search', array( __CLASS__, 'render_replacement' ), 99 );
	}

	/**
	 * Return the replacement search box in place of a theme search form or block.
	 *
	 * @param string $html The theme's search HTML.
	 * @return string
	 */
	public static function render_replacement( $html ) {
		$form = self::get_replacement_form();

		if ( ! $form || is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $html;
		}

		return self::render_box( (int) $form['id'], SearchForms::get_config( $form ) );
	}

	/**
	 * Load the registered script and style.
	 *
	 * @return void
	 */
	private static function load_assets() {
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Render [kufs_live_search id="N"].
	 *
	 * Nothing is shown when Smart Search is off, or the form does not exist or is inactive.
	 *
	 * @param array<string,mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		$atts     = shortcode_atts( array( 'id' => 0 ), $atts, 'kufs_live_search' );
		$settings = SmartSearchPage::get_settings();
		$form     = absint( $atts['id'] ) ? SearchForms::get( absint( $atts['id'] ) ) : null;

		if ( empty( $settings['enabled'] ) || empty( $form ) || 'active' !== $form['status'] || ! function_exists( 'wc_get_page_permalink' ) ) {
			return '';
		}

		return self::render_box( (int) $form['id'], SearchForms::get_config( $form ) );
	}

	/**
	 * Return the HTML of one search box.
	 *
	 * Without JavaScript it is a normal search form that opens the results page.
	 *
	 * @param int                 $form_id Search form ID.
	 * @param array<string,mixed> $config  Search form settings.
	 * @return string
	 */
	public static function render_box( $form_id, $config ) {
		static $instance = 0;

		++$instance;
		self::load_assets();

		$layout = 'bar';

		if ( in_array( $config['layout'], array( 'icon', 'overlay' ), true ) ) {
			$layout = $config['layout'];
		}

		$id         = 'kufs-live-search-' . $instance;
		$is_wc      = 'woocommerce' === $config['resultsTarget'];
		$action     = $is_wc ? home_url( '/' ) : wc_get_page_permalink( 'shop' );
		$input_name = $is_wc ? 's' : 'kufs_search';
		$client     = array(
			'formId'      => $form_id,
			'layout'      => $layout,
			'minChars'    => max( 1, (int) $config['minChars'] ),
			'typingDelay' => max( 0, (int) $config['typingDelay'] ),
			'highlight'   => ! empty( $config['highlight'] ),
			'showRecent'  => ! empty( $config['showRecent'] ),
			'recentLimit' => max( 1, min( 10, (int) $config['recentLimit'] ) ),
		);
$search_svg = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>';

		ob_start();
		?>
		<div class="kufs-ls kufs-ls--<?php echo esc_attr( $layout ); ?>" data-kufs-live-search="<?php echo esc_attr( wp_json_encode( $client ) ); ?>">
			<?php if ( 'bar' !== $layout ) : ?>
				<button type="button" class="kufs-ls__toggle" aria-expanded="false" aria-controls="<?php echo esc_attr( $id . '-panel' ); ?>" data-kufs-ls-open>
					<?php echo wp_kses( $search_svg, kufs_get_allowed_html() ); ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Open search', 'keyideas-universal-filter-search' ); ?></span>
				</button>
			<?php endif; ?>
			<div class="kufs-ls__panel" id="<?php echo esc_attr( $id . '-panel' ); ?>"<?php echo 'bar' !== $layout ? ' hidden' : ''; ?><?php echo 'overlay' === $layout ? ' role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Search products', 'keyideas-universal-filter-search' ) . '"' : ''; ?>>
				<form class="kufs-ls__form" role="search" method="get" action="<?php echo esc_url( $action ); ?>">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Search products', 'keyideas-universal-filter-search' ); ?></label>
					<span class="kufs-ls__icon"><?php echo wp_kses( $search_svg, kufs_get_allowed_html() ); ?></span>
					<input
						type="search"
						id="<?php echo esc_attr( $id ); ?>"
						class="kufs-ls__input"
						name="<?php echo esc_attr( $input_name ); ?>"
						placeholder="<?php echo esc_attr( $config['placeholder'] ); ?>"
						maxlength="100"
						autocomplete="off"
						role="combobox"
						aria-autocomplete="list"
						aria-expanded="false"
						aria-controls="<?php echo esc_attr( $id . '-results' ); ?>"
						required
					/>
					<?php if ( $is_wc ) : ?>
						<input type="hidden" name="post_type" value="product" />
					<?php endif; ?>
					<?php // Tells the results page which form's settings to use. ?>
					<input type="hidden" name="kufs_form" value="<?php echo esc_attr( (string) $form_id ); ?>" />
					<span class="kufs-ls__spinner" aria-hidden="true"></span>
					<?php // Enter submits the form; the button stays for screen readers and keyboard users. ?>
					<button type="submit" class="kufs-ls__submit screen-reader-text"><?php esc_html_e( 'Search', 'keyideas-universal-filter-search' ); ?></button>
					<?php if ( 'bar' !== $layout ) : ?>
						<button type="button" class="kufs-ls__close" data-kufs-ls-close>
							<span aria-hidden="true">&times;</span>
							<span class="screen-reader-text"><?php esc_html_e( 'Close search', 'keyideas-universal-filter-search' ); ?></span>
						</button>
					<?php endif; ?>
				</form>
				<div class="kufs-ls__results" id="<?php echo esc_attr( $id . '-results' ); ?>" role="listbox" aria-label="<?php esc_attr_e( 'Search suggestions', 'keyideas-universal-filter-search' ); ?>" hidden></div>
				<div class="screen-reader-text" aria-live="polite" data-kufs-ls-status></div>
			</div>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Return a file's modified time as its version, so browsers fetch it again after an update.
	 *
	 * @param string $file Path under assets/frontend/.
	 * @return string
	 */
	private static function asset_version( $file ) {
		$path = KUFS_PLUGIN_PATH . 'assets/frontend/' . $file;

		return file_exists( $path ) ? (string) filemtime( $path ) : KUFS_VERSION;
	}

	/**
	 * Return live results for one search form.
	 *
	 * Request (GET): form_id, term.
	 *
	 * Public, with no nonce on purpose: it only returns products anyone can see on the shop page,
	 * changes nothing, and a nonce would stop working on pages served from a full-page cache.
	 *
	 * @return void
	 */
	public static function handle_ajax() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only public endpoint, see above.
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		$term    = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$settings = SmartSearchPage::get_settings();
		$form     = $form_id ? SearchForms::get( $form_id ) : null;

		if ( empty( $settings['enabled'] ) || empty( $form ) || 'active' !== $form['status'] ) {
			wp_send_json_error( array( 'message' => __( 'This search box is not available.', 'keyideas-universal-filter-search' ) ), 404 );
		}

		$config  = SearchForms::get_config( $form );
		$filters = array();
wp_send_json_success( self::get_response( $term, $config, $form_id, $filters ) );
	}
/**
	 * Build the live results for a term.
	 *
	 * @param string                                  $term    Search term as typed.
	 * @param array<string,mixed>                     $config  Search form settings.
	 * @param int                                     $form_id Search form ID, sent on to the results page.
	 * @param array<string,array<int,string>|string>  $filters Chosen dropdown filters, if any.
	 * @return array<string,mixed>
	 */
	public static function get_response( $term, $config, $form_id = 0, $filters = array() ) {
		$result = SearchEngine::search( $term, $config );
		$ids    = $result['ids'];
$response = array(
			'term'       => $result['term'],
			'redirect'   => '' !== $result['redirect'] ? esc_url_raw( $result['redirect'] ) : '',
			'corrected'  => $result['corrected'],
			'suggestion' => $result['suggestion'],
			'total'      => count( $ids ),
			'products'   => array(),
			'viewAllUrl' => '',
			'noResults'  => '',
		);

		$length    = function_exists( 'mb_strlen' ) ? mb_strlen( $result['term'] ) : strlen( $result['term'] );
		$min_chars = isset( $config['minChars'] ) ? max( 1, (int) $config['minChars'] ) : 2;

		// A redirect, or a term too short to search, has no product list and no "not found" message.
		if ( '' !== $response['redirect'] || $length < $min_chars ) {
			return $response;
		}

		$limit = isset( $config['maxResults'] ) ? max( 1, min( 20, (int) $config['maxResults'] ) ) : 5;

		$words = array();
foreach ( $ids as $product_id ) {
			if ( count( $response['products'] ) >= $limit ) {
				break;
			}

			$product = wc_get_product( $product_id );

			if ( ! $product ) {
				continue;
			}
$response['products'][] = self::format_product( $product, $config );
		}
if ( empty( $response['products'] ) ) {
			$response['noResults'] = str_replace( '{term}', $result['term'], (string) $config['noResultsMessage'] );
		} elseif ( ! empty( $config['viewAll'] ) ) {
			$carry                  = ! empty( $config['carryFilters'] ) ? $filters : array();
			$response['viewAllUrl'] = self::get_results_url( '' !== $result['corrected'] ? $result['corrected'] : $result['term'], $config, $form_id, $carry );
		}

		return $response;
	}

	/**
	 * Return the URL of the full results page for a term.
	 *
	 * shop: the shop page with filters (?kufs_search=). woocommerce: WooCommerce product search (?s=).
	 * The form ID tells the results page which settings to use; chosen filters come along when given.
	 *
	 * @param string                                 $term    Search term.
	 * @param array<string,mixed>                    $config  Search form settings.
	 * @param int                                    $form_id Search form ID.
	 * @param array<string,array<int,string>|string> $filters Filter choices to keep on the results page.
	 * @return string
	 */
	public static function get_results_url( $term, $config, $form_id = 0, $filters = array() ) {
		if ( isset( $config['resultsTarget'] ) && 'woocommerce' === $config['resultsTarget'] ) {
			$base   = home_url( '/' );
			$params = array(
				's'         => $term,
				'post_type' => 'product',
			);
		} else {
			$base   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
			$params = array( 'kufs_search' => $term );
		}

		if ( $form_id ) {
			$params['kufs_form'] = (int) $form_id;
		}

		$params = array_merge( $params, $filters );

		return $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}
/**
	 * Return the data the dropdown shows for one product. Each field is included only when the form shows it.
	 *
	 * @param \WC_Product         $product Product or variation.
	 * @param array<string,mixed> $config  Search form settings.
	 * @param string              $name    Name to show instead of the product's own (variations).
	 * @return array<string,mixed>
	 */
	private static function format_product( $product, $config, $name = '' ) {
		$item = array(
			'id'   => $product->get_id(),
			'name' => '' !== $name ? $name : wp_strip_all_tags( $product->get_name() ),
			'url'  => $product->get_permalink(),
		);

		if ( ! empty( $config['showImage'] ) ) {
			$image         = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_gallery_thumbnail' ) : '';
			$item['image'] = $image ? $image : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );
		}

		if ( ! empty( $config['showPrice'] ) ) {
			$item['priceHtml'] = wp_kses_post( $product->get_price_html() );
		}
return $item;
	}
}
