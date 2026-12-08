<?php
/**
 * Smart Search admin page.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Admin;

use KeyideasUniversalFilterSearch\Core\SearchForms;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Smart Search screen and its tabs.
 */
class SmartSearchPage {

	/**
	 * Option that stores the site-wide Smart Search settings.
	 *
	 * @var string
	 */
	const SETTINGS_OPTION = 'kufs_smart_search_settings';

	/**
	 * Render page markup.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'keyideas-universal-filter-search' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view selection.
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$form_id = isset( $_GET['form_id'] ) ? absint( wp_unslash( $_GET['form_id'] ) ) : 0;
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		$item_id = isset( $_GET['item_id'] ) ? absint( wp_unslash( $_GET['item_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap kufs-admin-page kufs-admin-surface kufs-smart-search-page" data-kufs-smart-search-page>
			<?php self::render_view( $tab, $form_id, self::get_notice(), $section, $item_id ); ?>
		</div>
		<?php
	}

	/**
	 * Render the inside of the page: the editor when a form is requested, otherwise the tabbed page.
	 *
	 * The AJAX view loader renders the same markup, so switching views never reloads the page.
	 *
	 * @param string                $tab     Requested tab slug.
	 * @param int                   $form_id Requested search form ID, 0 for none.
	 * @param array<string,string>  $notice  Notice to show at the top, or empty.
	 * @param string                $section Requested section inside the tab, if the tab has sections.
	 * @param int                   $item_id Requested item inside the section (for example a rule being edited), 0 for none.
	 * @return void
	 */
	private static function render_view( $tab, $form_id, $notice = array(), $section = '', $item_id = 0 ) {
		$tabs        = self::get_tabs();
		$current_tab = isset( $tabs[ $tab ] ) ? $tab : (string) key( $tabs );
		$edit_form   = 'forms' === $current_tab && $form_id ? SearchForms::get( $form_id ) : array();

		if ( ! empty( $edit_form ) ) {
			$args           = self::get_editor_args( $edit_form );
			$args['notice'] = $notice;
			kufs_render_admin_template( 'admin-settings/smart-search/editor', $args );
			return;
		}

		$args = array(
			'tabs'        => $tabs,
			'current_tab' => $current_tab,
			'page_url'    => self::get_page_url(),
			'is_enabled'  => self::is_enabled(),
			'notice'      => $notice,
			'forms'       => 'forms' === $current_tab ? self::get_form_rows() : array(),
			'action_url'  => admin_url( 'admin-post.php' ),
		);

		if ( 'performance' === $current_tab ) {
			$args['settings']            = self::get_settings();
			$args['performance_options'] = self::get_performance_options();
			$args['index']               = array();
}
kufs_render_admin_template( 'admin-settings/smart-search/page', $args );
	}

	/**
	 * Return the markup for another view (tab or editor) over AJAX, so navigation does not reload the page.
	 *
	 * @return void
	 */
	public function handle_ajax_view() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to access this page.', 'keyideas-universal-filter-search' ) ), 403 );
		}

		check_ajax_referer( 'kufs_smart_search_view' );

		$tab     = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$item_id = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;

		ob_start();
		self::render_view( $tab, $form_id, array(), $section, $item_id );
		wp_send_json_success( array( 'html' => (string) ob_get_clean() ) );
	}

	/**
	 * Handle create, duplicate and delete submissions from the search forms list.
	 *
	 * @return void
	 */
	public function handle_form_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change search forms.', 'keyideas-universal-filter-search' ) );
		}

		check_admin_referer( 'kufs_search_form_action' );

		$notice = self::run_posted_form_action();

		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'         => 'forms',
					'kufs_notice' => $notice,
				),
				self::get_page_url()
			)
		);
		exit;
	}

	/**
	 * Handle create, duplicate and delete over AJAX and return the refreshed list markup.
	 *
	 * @return void
	 */
	public function handle_ajax_form_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to change search forms.', 'keyideas-universal-filter-search' ) ),
				403
			);
		}

		check_ajax_referer( 'kufs_search_form_action' );

		$notice = self::get_notice( self::run_posted_form_action() );

		ob_start();
		kufs_render_admin_template( 'admin-settings/smart-search/forms-list', self::get_forms_list_args() );
		$html = (string) ob_get_clean();

		$payload = array(
			'message' => $notice['message'],
			'html'    => $html,
		);

		if ( 'success' === $notice['type'] ) {
			wp_send_json_success( $payload );
		}

		wp_send_json_error( $payload );
	}

	/**
	 * Save the search form editor (fallback when JavaScript is off) and return to the editor.
	 *
	 * @return void
	 */
	public function handle_save_form() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change search forms.', 'keyideas-universal-filter-search' ) );
		}

		check_admin_referer( 'kufs_save_search_form' );

		$form_id = self::save_posted_form();

		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'         => 'forms',
					'form_id'     => isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0,
					'kufs_notice' => $form_id ? 'saved' : 'error',
				),
				self::get_page_url()
			)
		);
		exit;
	}

	/**
	 * Save the search form editor over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_save_form() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to change search forms.', 'keyideas-universal-filter-search' ) ),
				403
			);
		}

		check_ajax_referer( 'kufs_save_search_form' );

		$form_id = self::save_posted_form();

		if ( ! $form_id ) {
			wp_send_json_error( array( 'message' => self::get_notice( 'error' )['message'] ), 400 );
		}

		$form = SearchForms::get( $form_id );

		wp_send_json_success(
			array(
				'message'            => self::get_notice( 'saved' )['message'],
				'name'               => (string) $form['name'],
				'isActive'           => 'active' === $form['status'],
				'isThemeReplacement' => ! empty( $form['is_theme_replacement'] ),
				'updatedAt'          => (string) $form['updated_at'],
				'config'             => SearchForms::get_config( $form ),
			)
		);
	}

	/**
	 * Return sample searches and categories the live preview shows while the search box is empty.
	 *
	 * Real recent and trending searches come from shoppers once the storefront search is live.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function get_preview_suggestions() {
		return array(
			'recent'     => array( __( 'shirt', 'keyideas-universal-filter-search' ), __( 'sneakers', 'keyideas-universal-filter-search' ), __( 'denim jacket', 'keyideas-universal-filter-search' ) ),
			'trending'   => array( __( 'hoodie', 'keyideas-universal-filter-search' ), __( 'white sneakers', 'keyideas-universal-filter-search' ), __( 'linen shirt', 'keyideas-universal-filter-search' ), __( 'socks', 'keyideas-universal-filter-search' ) ),
			'categories' => array( __( 'Shirts', 'keyideas-universal-filter-search' ), __( 'Shoes', 'keyideas-universal-filter-search' ), __( 'Jackets', 'keyideas-universal-filter-search' ) ),
		);
	}

	/**
	 * Return the sample products the editor's live preview searches, priced in the store currency.
	 *
	 * The third one is out of stock, so the "Hide out-of-stock products" setting shows its effect.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function get_preview_products() {
		$price = static function ( $amount ) {
			$html = function_exists( 'wc_price' ) ? wc_price( $amount ) : number_format_i18n( $amount, 2 );

			return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		};

		return array(
			array(
				'name'     => __( 'Classic Cotton Shirt', 'keyideas-universal-filter-search' ),
				'price'    => $price( 29 ),
				'sku'      => 'SH-101',
				'category' => __( 'Shirts', 'keyideas-universal-filter-search' ),
				'inStock'  => '1',
			),
			array(
				'name'     => __( 'Slim Fit Denim Shirt', 'keyideas-universal-filter-search' ),
				'price'    => $price( 45 ),
				'sku'      => 'SH-204',
				'category' => __( 'Shirts', 'keyideas-universal-filter-search' ),
				'inStock'  => '1',
			),
			array(
				'name'     => __( 'Leather Sneakers', 'keyideas-universal-filter-search' ),
				'price'    => $price( 79 ),
				'sku'      => 'SN-310',
				'category' => __( 'Shoes', 'keyideas-universal-filter-search' ),
				'inStock'  => '',
			),
		);
	}

	/**
	 * Validate and save the posted editor fields. Returns the form ID, or 0 when nothing was saved.
	 *
	 * @return int
	 */
	private static function save_posted_form() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Both callers verify the nonce first.
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;

		if ( ! $form_id || empty( SearchForms::get( $form_id ) ) ) {
			return 0;
		}

		$name   = isset( $_POST['form_name'] ) ? sanitize_text_field( wp_unslash( $_POST['form_name'] ) ) : '';
		$status = isset( $_POST['form_status'] ) && 'inactive' === sanitize_key( wp_unslash( $_POST['form_status'] ) ) ? 'inactive' : 'active';
		$theme  = ! empty( $_POST['is_theme_replacement'] );
		$config = self::sanitize_editor_settings( $_POST );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return SearchForms::update( $form_id, $name, $status, $theme, $config ) ? $form_id : 0;
	}

	/**
	 * Sanitize every editor tab's settings against the allowed choices.
	 *
	 * @param array<string,mixed> $posted Raw posted fields.
	 * @return array<string,mixed>
	 */
	private static function sanitize_editor_settings( $posted ) {
		$defaults = SearchForms::get_default_config();
		$options  = self::get_editor_options();
		$text     = static function ( $key, $fallback, $max = 120 ) use ( $posted ) {
			$value = isset( $posted[ $key ] ) ? sanitize_text_field( wp_unslash( $posted[ $key ] ) ) : '';

			return '' !== $value ? mb_substr( $value, 0, $max ) : $fallback;
		};
		$choice   = static function ( $key, $allowed, $fallback ) use ( $posted ) {
			$value = isset( $posted[ $key ] ) ? sanitize_key( wp_unslash( $posted[ $key ] ) ) : '';

			return isset( $allowed[ $value ] ) ? $value : $fallback;
		};
		$number   = static function ( $key, $min, $max, $fallback ) use ( $posted ) {
			return isset( $posted[ $key ] ) ? min( $max, max( $min, absint( $posted[ $key ] ) ) ) : $fallback;
		};
		$flag     = static function ( $key ) use ( $posted ) {
			return ! empty( $posted[ $key ] );
		};
		$search   = isset( $posted['search_in'] ) && is_array( $posted['search_in'] ) ? array_map( 'sanitize_key', wp_unslash( $posted['search_in'] ) ) : array();
		$search   = array_values( array_diff( array_intersect( array_keys( $options['searchIn'] ), $search ), $options['searchInLocked'] ) );

		$settings = array(
			// General.
			'placeholder'      => $text( 'placeholder', $defaults['placeholder'] ),
			'minChars'         => $number( 'min_chars', 1, 10, $defaults['minChars'] ),
			'typingDelay'      => $number( 'typing_delay', 100, 1500, $defaults['typingDelay'] ),
			'hideOutOfStock'   => $flag( 'hide_out_of_stock' ),
			// Search and relevance.
			'searchIn'         => ! empty( $search ) ? $search : array( 'title' ),
			'matchMode'        => $choice( 'match_mode', $options['matchMode'], $defaults['matchMode'] ),
			'partialWords'     => $flag( 'partial_words' ),
			'defaultSort'      => $choice( 'default_sort', $options['defaultSort'], $defaults['defaultSort'] ),
			// Suggestions.
			'showRecent'       => $flag( 'show_recent' ),
			'recentLimit'      => $number( 'recent_limit', 1, 10, $defaults['recentLimit'] ),
			// Display.
			'layout'           => $choice( 'layout', $options['layout'], $defaults['layout'] ),
			'maxResults'       => $number( 'max_results', 1, $options['maxResultsLimit'], $defaults['maxResults'] ),
			'showImage'        => $flag( 'show_image' ),
			'showPrice'        => $flag( 'show_price' ),
			'highlight'        => $flag( 'highlight' ),
			'viewAll'          => $flag( 'view_all' ),
			// Results page.
			'resultsTarget'    => $choice( 'results_target', $options['resultsTarget'], $defaults['resultsTarget'] ),
			'resultsHeading'   => $text( 'results_heading', $defaults['resultsHeading'], 190 ),
			'noResultsMessage' => $text( 'no_results_message', $defaults['noResultsMessage'], 190 ),
		);
return $settings;
	}

	/**
	 * Return the choices each editor setting offers in this build.
	 *
	 * @return array<string,mixed>
	 */
	private static function get_editor_options() {
		$options = array(
			'searchIn'        => array(
				'title'      => __( 'Product title', 'keyideas-universal-filter-search' ),
				'sku'        => __( 'SKU and variation SKU', 'keyideas-universal-filter-search' ),
				'excerpt'    => __( 'Short description', 'keyideas-universal-filter-search' ),
				'content'    => __( 'Description', 'keyideas-universal-filter-search' ),
				'categories' => __( 'Categories', 'keyideas-universal-filter-search' ),
				'tags'       => __( 'Tags', 'keyideas-universal-filter-search' ),
				'attributes' => __( 'Attributes', 'keyideas-universal-filter-search' ),
				'meta'       => __( 'Custom fields', 'keyideas-universal-filter-search' ),
			),
			// Without Pro, only the title and short description are searched; Pro unlocks the other fields.
			'searchInLocked'  => \kufs_can_search_all_fields() ? array() : array( 'sku', 'content', 'categories', 'tags', 'attributes', 'meta' ),
			'matchMode'       => array(
				'all'   => __( 'All words', 'keyideas-universal-filter-search' ),
				'any'   => __( 'Any word', 'keyideas-universal-filter-search' ),
				'exact' => __( 'Exact phrase', 'keyideas-universal-filter-search' ),
			),
			'defaultSort'     => array(
				'relevance'  => __( 'Relevance', 'keyideas-universal-filter-search' ),
				'newest'     => __( 'Newest', 'keyideas-universal-filter-search' ),
				'price_asc'  => __( 'Price: low to high', 'keyideas-universal-filter-search' ),
				'price_desc' => __( 'Price: high to low', 'keyideas-universal-filter-search' ),
			),
			'layout'          => array(
				'bar'     => __( 'Full search bar', 'keyideas-universal-filter-search' ),
				'icon'    => __( 'Icon that opens a search bar', 'keyideas-universal-filter-search' ),
				'overlay' => __( 'Full-screen overlay', 'keyideas-universal-filter-search' ),
			),
			'maxResultsLimit' => 20,
			'resultsTarget'   => array(
				'shop'        => __( 'Shop page with filters', 'keyideas-universal-filter-search' ),
				'woocommerce' => __( 'WooCommerce search results page', 'keyideas-universal-filter-search' ),
			),
		);
return $options;
	}

/**
	 * Return the arguments the search form editor template needs.
	 *
	 * @param array<string,mixed> $form Search form row.
	 * @return array<string,mixed>
	 */
	private static function get_editor_args( $form ) {
		return array(
			'form'       => $form,
			'config'     => SearchForms::get_config( $form ),
			'options'    => self::get_editor_options(),
			'shortcode'  => SearchForms::get_shortcode( (int) $form['id'] ),
			'list_url'   => add_query_arg( 'tab', 'forms', self::get_page_url() ),
			'shop_url'   => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
			'search_url' => home_url( '/' ),
			'action_url' => admin_url( 'admin-post.php' ),
			'notice'     => self::get_notice(),
		);
	}

	/**
	 * Run the create, duplicate or delete action named in the request and return its notice key.
	 *
	 * @return string
	 */
	private static function run_posted_form_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Both callers verify the nonce first.
		$action  = isset( $_POST['form_action'] ) ? sanitize_key( wp_unslash( $_POST['form_action'] ) ) : '';
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'create' === $action ) {
			return SearchForms::create( __( 'New search form', 'keyideas-universal-filter-search' ) ) ? 'created' : 'error';
		}

		if ( 'duplicate' === $action && $form_id ) {
			return SearchForms::duplicate( $form_id ) ? 'duplicated' : 'error';
		}

		if ( 'delete' === $action && $form_id ) {
			return SearchForms::delete( $form_id ) ? 'deleted' : 'error';
		}

		return 'error';
	}

	/**
	 * Return the arguments the search forms list template needs.
	 *
	 * @return array<string,mixed>
	 */
	private static function get_forms_list_args() {
		return array(
			'forms'      => self::get_form_rows(),
			'action_url' => admin_url( 'admin-post.php' ),
			'page_url'   => self::get_page_url(),
		);
	}

	/**
	 * Set one search form active or inactive over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_form_status() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to change search forms.', 'keyideas-universal-filter-search' ) ),
				403
			);
		}

		check_ajax_referer( 'kufs_search_form_status' );

		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

		if ( ! $form_id || ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid search form status request.', 'keyideas-universal-filter-search' ) ), 400 );
		}

		if ( empty( SearchForms::get( $form_id ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Search form not found.', 'keyideas-universal-filter-search' ) ), 404 );
		}

		if ( ! SearchForms::set_status( $form_id, $status ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not update the search form status.', 'keyideas-universal-filter-search' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'status'    => $status,
				'updatedAt' => (string) SearchForms::get( $form_id )['updated_at'],
			)
		);
	}

	/**
	 * Save the site-wide on/off switch over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to change Smart Search.', 'keyideas-universal-filter-search' ) ),
				403
			);
		}

		check_ajax_referer( 'kufs_smart_search_toggle' );

		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_key( wp_unslash( $_POST['enabled'] ) );

		self::update_settings( array( 'enabled' => $enabled ) );

		wp_send_json_success( array( 'enabled' => self::is_enabled() ) );
	}

	/**
	 * Return the site-wide Smart Search settings with defaults filled in.
	 *
	 * Other keys in the option (such as stop words) are read by their own owners.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_settings() {
		$saved   = get_option( self::SETTINGS_OPTION, array() );
		$saved   = is_array( $saved ) ? $saved : array();
		$options = self::get_performance_options();

		$settings = array(
			'enabled'      => isset( $saved['enabled'] ) ? (bool) $saved['enabled'] : true,
			'cacheMinutes' => isset( $saved['cacheMinutes'] ) && isset( $options['cacheMinutes'][ (string) $saved['cacheMinutes'] ] ) ? (int) $saved['cacheMinutes'] : 10,
			'assetLoading' => isset( $saved['assetLoading'] ) && isset( $options['assetLoading'][ $saved['assetLoading'] ] ) ? (string) $saved['assetLoading'] : 'needed',
		);
return $settings;
	}

	/**
	 * Return the choices the Performance tab offers.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function get_performance_options() {
		$options = array(
			'cacheMinutes' => array(
				'0'  => __( 'Off', 'keyideas-universal-filter-search' ),
				'5'  => __( '5 minutes', 'keyideas-universal-filter-search' ),
				'10' => __( '10 minutes', 'keyideas-universal-filter-search' ),
				'30' => __( '30 minutes', 'keyideas-universal-filter-search' ),
				'60' => __( '1 hour', 'keyideas-universal-filter-search' ),
			),
			'assetLoading' => array(
				'needed' => __( 'Only on pages with a search box (faster)', 'keyideas-universal-filter-search' ),
				'all'    => __( 'On every page', 'keyideas-universal-filter-search' ),
			),
		);
return $options;
	}

	/**
	 * Save the Performance tab (fallback when JavaScript is off) and return to it.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change Smart Search.', 'keyideas-universal-filter-search' ) );
		}

		check_admin_referer( 'kufs_save_smart_search_settings' );

		self::save_posted_settings();

		wp_safe_redirect(
			add_query_arg(
				array(
					'tab'         => 'performance',
					'kufs_notice' => 'settings_saved',
				),
				self::get_page_url()
			)
		);
		exit;
	}

	/**
	 * Save the Performance tab over AJAX.
	 *
	 * @return void
	 */
	public function handle_ajax_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to change Smart Search.', 'keyideas-universal-filter-search' ) ), 403 );
		}

		check_ajax_referer( 'kufs_save_smart_search_settings' );

		$payload = array(
			'message'  => self::get_notice( 'settings_saved' )['message'],
			'settings' => self::save_posted_settings(),
		);
wp_send_json_success( $payload );
	}

	/**
	 * Validate and save the posted Performance fields, and return the saved settings.
	 *
	 * @return array<string,mixed>
	 */
	private static function save_posted_settings() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Both callers verify the nonce first.
		$options = self::get_performance_options();
		$cache   = isset( $_POST['cache_minutes'] ) ? (string) absint( wp_unslash( $_POST['cache_minutes'] ) ) : '10';
		$loading = isset( $_POST['asset_loading'] ) ? sanitize_key( wp_unslash( $_POST['asset_loading'] ) ) : 'needed';
		$changes = array(
			'cacheMinutes' => isset( $options['cacheMinutes'][ $cache ] ) ? (int) $cache : 10,
			'assetLoading' => isset( $options['assetLoading'][ $loading ] ) ? $loading : 'needed',
		);
// phpcs:enable WordPress.Security.NonceVerification.Missing

		self::update_settings( $changes );

		return self::get_settings();
	}
/**
	 * Merge changed keys into the saved settings. Keys this build does not know are kept.
	 *
	 * @param array<string,mixed> $changes Settings to change.
	 * @return void
	 */
	private static function update_settings( $changes ) {
		$saved = get_option( self::SETTINGS_OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		update_option( self::SETTINGS_OPTION, array_merge( $saved, $changes ), false );
	}

	/**
	 * Check whether Smart Search is switched on for the site.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return self::get_settings()['enabled'];
	}

	/**
	 * Return the Smart Search admin URL without a tab.
	 *
	 * @return string
	 */
	public static function get_page_url() {
		return admin_url( 'admin.php?page=' . AdminMenu::SMART_SEARCH_PAGE_SLUG );
	}

	/**
	 * Return the search forms prepared for the list table.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function get_form_rows() {
		return array_map(
			static function ( $form ) {
				$id = absint( $form['id'] );

				return array(
					'id'                   => $id,
					'name'                 => (string) $form['name'],
					'shortcode'            => SearchForms::get_shortcode( $id ),
					'is_active'            => 'active' === $form['status'],
					'is_theme_replacement' => ! empty( $form['is_theme_replacement'] ),
					'updated_at'           => (string) $form['updated_at'],
					'edit_url'             => add_query_arg(
						array(
							'tab'     => 'forms',
							'form_id' => $id,
						),
						self::get_page_url()
					),
				);
			},
			SearchForms::get_all()
		);
	}

	/**
	 * Return the notice for a list action key, read from the redirect query arg when none is given.
	 *
	 * @param string|null $notice Notice key, or null to read kufs_notice from the URL.
	 * @return array{type?: string, message?: string}
	 */
	private static function get_notice( $notice = null ) {
		if ( null === $notice ) {
			$notice = isset( $_GET['kufs_notice'] ) ? sanitize_key( wp_unslash( $_GET['kufs_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice after a redirect.
		}

		$messages = array(
			'created'        => array( 'success', __( 'Search form created.', 'keyideas-universal-filter-search' ) ),
			'duplicated'     => array( 'success', __( 'Search form duplicated. The copy starts inactive.', 'keyideas-universal-filter-search' ) ),
			'deleted'        => array( 'success', __( 'Search form deleted.', 'keyideas-universal-filter-search' ) ),
			'saved'          => array( 'success', __( 'Search form saved.', 'keyideas-universal-filter-search' ) ),
			'settings_saved' => array( 'success', __( 'Performance settings saved.', 'keyideas-universal-filter-search' ) ),
			'error'          => array( 'error', __( 'Something went wrong. Please try again.', 'keyideas-universal-filter-search' ) ),
		);
if ( ! isset( $messages[ $notice ] ) ) {
			return array();
		}

		return array(
			'type'    => $messages[ $notice ][0],
			'message' => $messages[ $notice ][1],
		);
	}

	/**
	 * Return the tabs available in this build, keyed by tab slug.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function get_tabs() {
		$tabs = array(
			'forms' => array(
				'label'       => __( 'Search forms', 'keyideas-universal-filter-search' ),
				'title'       => __( 'Search forms', 'keyideas-universal-filter-search' ),
				'description' => __( 'Each search form is one search box with its own shortcode and settings.', 'keyideas-universal-filter-search' ),
			),
		);
$tabs['performance'] = array(
			'label'       => __( 'Performance', 'keyideas-universal-filter-search' ),
			'title'       => __( 'Performance', 'keyideas-universal-filter-search' ),
			'description' => __( 'Settings that make search faster across the whole site.', 'keyideas-universal-filter-search' ),
		);

		return $tabs;
	}

}
