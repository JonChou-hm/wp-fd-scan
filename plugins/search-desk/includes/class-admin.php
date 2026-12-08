<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Admin {

	const PAGE        = 'search-desk';
	const SCREEN      = 'woocommerce_page_search-desk';
	const CAP         = 'manage_woocommerce';
	const NONCE       = 'search_desk_admin';
	const AJAX_NONCE  = 'search_desk_ajax';
	const PLUGIN_PAGE = 'https://wedoingood.com/plugins/search-desk/';
	const SUPPORT_URL = 'https://wordpress.org/support/plugin/search-desk/';
	const NOTICE_META = 'search_desk_notice_hidden_until';
	const ACTIVATED   = 'search_desk_activated_notice';

	const TIP_HTML = array(
		'span' => array(
			'class'      => true,
			'tabindex'   => true,
			'role'       => true,
			'aria-label' => true,
			'data-tip'   => true,
		),
	);

	private static $form_state = null;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SEARCH_DESK_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy' ) );
		add_action( 'admin_notices', array( __CLASS__, 'too_large_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'activated_notice' ) );
		Pro_Notes::init();
		foreach ( array( 'save', 'synonyms', 'rebuild', 'turn_off', 'turn_on', 'welcome_done', 'hide_notice' ) as $action ) {
			add_action( 'admin_post_search_desk_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		foreach ( array( 'build_step', 'try', 'check_home' ) as $action ) {
			add_action( 'wp_ajax_search_desk_' . $action, array( Admin_Status::class, 'ajax_' . $action ) );
		}
	}

	public static function menu() {
		$hook = add_submenu_page( 'woocommerce', __( 'Search Desk', 'search-desk' ), __( 'Search Desk', 'search-desk' ), self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'help' ) );
		}
	}

	public static function url( $tab = 'search', array $args = array() ) {
		$query = array( 'page' => self::PAGE );
		if ( 'search' !== $tab && '' !== $tab ) {
			$query['tab'] = sanitize_key( $tab );
		}
		return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
	}

	public static function tabs() {
		$tabs = array(
			'search'   => __( 'Search', 'search-desk' ),
			'settings' => __( 'Settings', 'search-desk' ),
			'synonyms' => __( 'Synonyms', 'search-desk' ),
		);
		$extra = apply_filters( 'search_desk_admin_tabs', array() );
		foreach ( is_array( $extra ) ? $extra : array() as $slug => $label ) {
			$slug = is_string( $slug ) ? sanitize_key( $slug ) : '';
			if ( '' !== $slug && ! isset( $tabs[ $slug ] ) && is_string( $label ) && '' !== trim( $label ) ) {
				$tabs[ $slug ] = $label;
			}
		}
		return $tabs;
	}

	public static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'search';
		return isset( self::tabs()[ $tab ] ) ? $tab : 'search';
	}

	public static function action_links( $links ) {
		if ( is_array( $links ) && current_user_can( self::CAP ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'search-desk' ) . '</a>' );
		}
		return $links;
	}

	public static function row_meta( $links, $file ) {
		if ( is_array( $links ) && plugin_basename( SEARCH_DESK_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( self::SUPPORT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support forum', 'search-desk' ) . '</a>';
		}
		return $links;
	}

	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( __( 'Search Desk', 'search-desk' ), wp_kses_post( '<p>' . implode( '</p><p>', array_map( 'esc_html', self::privacy_paragraphs() ) ) . '</p>' ) );
	}

	public static function privacy_paragraphs() {
		$ga  = (bool) Settings::get( 'ga_event' );
		$out = array(
			'search' => $ga
				? __( 'The product search of this shop does not store what you search for and does not link searches to you. Search phrases are sent to this website and, as described below, to Google Analytics.', 'search-desk' )
				: __( 'The product search of this shop does not store what you search for and does not link searches to you. Search phrases are sent only to this website.', 'search-desk' ),
			'limit'  => __( 'To protect the shop from too many requests, a scrambled form of your IP address, which cannot be turned back into the address, is kept for up to two minutes while you search.', 'search-desk' ),
		);
		if ( $ga ) {
			$out['analytics'] = __( 'If this shop uses Google Analytics or Google Tag Manager, the words you search for are also sent there as a “search” event, under the same terms as the rest of the site’s analytics. Searches that look like an email address, a phone, card or bank account number are not sent.', 'search-desk' );
		}
		$filtered = apply_filters( 'search_desk_privacy_paragraphs', $out );
		return is_array( $filtered ) ? array_values( array_filter( array_map( 'strval', $filtered ) ) ) : array_values( $out );
	}

	public static function assets( $hook ) {
		if ( self::SCREEN !== $hook ) {
			return;
		}
		wp_enqueue_style( 'search-desk-admin', SEARCH_DESK_URL . 'assets/css/admin.css', array(), SEARCH_DESK_VERSION );
		wp_enqueue_script( 'search-desk-admin', SEARCH_DESK_URL . 'assets/js/admin.js', array( 'wp-i18n' ), SEARCH_DESK_VERSION, true );
		wp_set_script_translations( 'search-desk-admin', 'search-desk' );
		wp_add_inline_script(
			'search-desk-admin',
			'window.searchDeskAdmin = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::AJAX_NONCE ),
				)
			) . ';',
			'before'
		);
	}

	public static function help() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$steps = array(
			__( 'Search Desk indexes your products in the background right after activation. The Search tab shows the progress.', 'search-desk' ),
			__( 'When the index is ready, Search Desk switches itself on: the results page uses its ranking, and the search fields your theme already has show live suggestions.', 'search-desk' ),
			__( 'No search field in your theme? Add the “Product Search (Search Desk)” block or the shortcode [search_desk] where shoppers should search.', 'search-desk' ),
			__( 'Use “Try a search” on the Search tab to see what shoppers get, and Synonyms for words your shoppers use that your products do not.', 'search-desk' ),
		);
		$html  = '<ol>';
		foreach ( $steps as $step ) {
			$html .= '<li>' . esc_html( $step ) . '</li>';
		}
		$html .= '</ol>';
		$screen->add_help_tab(
			array(
				'id'      => 'search-desk-start',
				'title'   => __( 'Getting started', 'search-desk' ),
				'content' => $html,
			)
		);
		$faq  = array(
			__( 'Where do I find Search Desk after installing it?', 'search-desk' ) => __( 'In the admin menu, go to WooCommerce → Search Desk. You can also click “Settings” under the plugin’s name on the Plugins screen.', 'search-desk' ),
			__( 'Which search fields show suggestions?', 'search-desk' ) => __( 'The WordPress Search block, the WooCommerce Product Search block, your theme’s search form, the Elementor Search widget, our own block and the [search_desk] shortcode. The first four can be turned off one by one under Settings → Suggestions.', 'search-desk' ),
			__( 'Why do I not see a product I just added?', 'search-desk' ) => __( 'Changes are added to the index within a minute, usually at once when you save the product yourself. If not, press “Rebuild index” on the Search tab.', 'search-desk' ),
			__( 'What happens with a very large catalog?', 'search-desk' ) => __( 'When a language’s index grows past its size limit, Search Desk uses WordPress search with SKU matching for that language, so search keeps working. The Search tab says so.', 'search-desk' ),
			__( 'Does Search Desk send data anywhere?', 'search-desk' ) => __( 'No. Searches stay on your site. Only if you turn on the Google Analytics event, and your site already uses Google Analytics or Google Tag Manager, the search phrase is sent there as a “search” event.', 'search-desk' ),
		);
		$html = '';
		foreach ( $faq as $question => $answer ) {
			$html .= '<h3>' . esc_html( (string) $question ) . '</h3><p>' . esc_html( (string) $answer ) . '</p>';
		}
		$screen->add_help_tab(
			array(
				'id'      => 'search-desk-faq',
				'title'   => __( 'FAQ', 'search-desk' ),
				'content' => $html,
			)
		);
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'More help', 'search-desk' ) . '</strong></p>'
			. '<p><a href="' . esc_url( Pro_Notes::page_url( 'help-tab' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Plugin page', 'search-desk' ) . '</a></p>'
			. '<p><a href="' . esc_url( self::SUPPORT_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support forum', 'search-desk' ) . '</a></p>'
		);
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$tab = self::current_tab();
		echo '<div class="wrap searchdesk-admin"><h1 class="wp-heading-inline">' . esc_html__( 'Search Desk', 'search-desk' ) . '</h1><hr class="wp-header-end">';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Search Desk sections', 'search-desk' ) . '">';
		foreach ( self::tabs() as $slug => $label ) {
			echo '<a class="nav-tab' . ( $slug === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $slug ) ) . '"' . ( $slug === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		self::result_notice();
		if ( 'search' === $tab ) {
			Admin_Status::render();
		} elseif ( 'settings' === $tab ) {
			self::render_settings();
		} elseif ( 'synonyms' === $tab ) {
			self::render_synonyms();
		} else {
			do_action( 'search_desk_admin_tab', $tab );
		}
		echo '</div>';
	}

	private static function result_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$done  = isset( $_GET['done'] ) && is_string( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$error = isset( $_GET['error'] ) && '1' === $_GET['error'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $error && ! empty( self::form_state()['errors'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Settings not saved. Fix the marked fields.', 'search-desk' ) . '</p></div>';
			return;
		}
		$messages = array(
			'saved'    => __( 'Settings saved.', 'search-desk' ),
			'rebuild'  => __( 'Settings saved. The index is being rebuilt with the new fields; search keeps using the current index until then.', 'search-desk' ),
			'synonyms' => __( 'Synonyms saved.', 'search-desk' ),
			'skipped'  => __( 'Synonyms saved.', 'search-desk' ),
			'rebuilt'  => __( 'Rebuilding the index. Search keeps working while it runs.', 'search-desk' ),
			'off'      => __( 'Search Desk is off. Your shop uses WordPress search again.', 'search-desk' ),
			'on'       => __( 'Search Desk is on.', 'search-desk' ),
		);
		if ( ! isset( $messages[ $done ] ) ) {
			return;
		}
		$lines = 'skipped' === $done ? self::synonyms_report() : array();
		echo '<div class="notice ' . ( empty( $lines ) ? 'notice-success' : 'notice-warning' ) . ' is-dismissible"><p>' . esc_html( $messages[ $done ] ) . '</p>';
		foreach ( $lines as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}
		echo '</div>';
	}

	private static function synonyms_report() {
		$key    = 'search_desk_synonyms_report_' . get_current_user_id();
		$report = get_transient( $key );
		delete_transient( $key );
		$out = array();
		if ( ! is_array( $report ) ) {
			return $out;
		}
		$quote = static function ( $text ) {
			/* translators: %s: text the shop typed */
			return sprintf( __( '“%s”', 'search-desk' ), (string) $text );
		};
		if ( ! empty( $report['skipped'] ) ) {
			$out[] = wp_sprintf(
				/* translators: %l: list of lines */
				__( 'Not saved: %l. A line needs at least two different single words.', 'search-desk' ),
				array_map( $quote, array_slice( (array) $report['skipped'], 0, 10 ) )
			);
		}
		if ( ! empty( $report['dropped'] ) ) {
			$out[] = wp_sprintf(
				/* translators: %l: list of phrases */
				__( 'Left out of their lines: %l. Synonyms are single words: write “tshirt” instead of “t shirt”.', 'search-desk' ),
				array_map( $quote, array_slice( (array) $report['dropped'], 0, 10 ) )
			);
		}
		return $out;
	}

	public static function tip( $text ) {
		return '<span class="searchdesk-tip" tabindex="0" role="img" aria-label="' . esc_attr( $text ) . '" data-tip="' . esc_attr( $text ) . '">?</span>';
	}

	public static function print_tip( $text ) {
		echo wp_kses( self::tip( $text ), self::TIP_HTML );
	}

	private static function checkbox_row( $name, $checked, $label, $tip, $row = '' ) {
		$id = 'searchdesk-' . str_replace( array( '[', ']', '_' ), array( '-', '', '-' ), $name );
		if ( '' === $row ) {
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $checked, true, false ) . '> ' . wp_kses( self::tip( $tip ), self::TIP_HTML ) . '</td></tr>';
			return;
		}
		echo '<tr><th scope="row">' . esc_html( $row ) . '</th><td><label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $checked, true, false ) . '> ' . esc_html( $label ) . '</label> ' . wp_kses( self::tip( $tip ), self::TIP_HTML ) . '</td></tr>';
	}

	public static function form_state( $fresh = false ) {
		if ( null === self::$form_state || $fresh ) {
			$key              = 'search_desk_form_' . get_current_user_id();
			$state            = get_transient( $key );
			self::$form_state = array(
				'errors' => is_array( $state ) && isset( $state['errors'] ) && is_array( $state['errors'] ) ? array_map( 'strval', $state['errors'] ) : array(),
				'values' => is_array( $state ) && isset( $state['values'] ) && is_array( $state['values'] ) ? $state['values'] : array(),
			);
			delete_transient( $key );
		}
		return self::$form_state;
	}

	public static function field_error( $name ) {
		$errors = self::form_state()['errors'];
		return isset( $errors[ $name ] ) ? $errors[ $name ] : '';
	}

	public static function error_attributes( $name, $id ) {
		return '' === self::field_error( $name ) ? '' : ' aria-invalid="true" aria-describedby="' . esc_attr( $id . '-error' ) . '"';
	}

	public static function input_html( $tag = 'input' ) {
		return array(
			$tag => array(
				'type'             => true,
				'id'               => true,
				'name'             => true,
				'value'            => true,
				'min'              => true,
				'max'              => true,
				'step'             => true,
				'class'            => true,
				'maxlength'        => true,
				'pattern'          => true,
				'spellcheck'       => true,
				'rows'             => true,
				'placeholder'      => true,
				'aria-invalid'     => true,
				'aria-describedby' => true,
			),
		);
	}

	public static function print_field_error( $name, $id ) {
		$error = self::field_error( $name );
		if ( '' !== $error ) {
			echo '<p class="searchdesk-field-error" id="' . esc_attr( $id . '-error' ) . '">' . esc_html( $error ) . '</p>';
		}
	}

	private static function number_row( $name, $label, $value, $min, $max, $tip ) {
		$id = 'searchdesk-' . str_replace( '_', '-', $name );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo wp_kses( '<input type="number" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" step="1" class="small-text" value="' . esc_attr( (string) $value ) . '"' . self::error_attributes( $name, $id ) . '>', self::input_html() );
		echo ' ' . wp_kses( self::tip( $tip ), self::TIP_HTML );
		self::print_field_error( $name, $id );
		echo '</td></tr>';
	}

	private static function render_settings() {
		$typed = self::form_state()['values'];
		$s     = array_merge( Settings::all(), $typed );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="searchdesk-settings" novalidate>';
		echo '<input type="hidden" name="action" value="search_desk_save">';
		echo '<button type="submit" class="searchdesk-default-submit" tabindex="-1" aria-hidden="true">' . esc_html__( 'Save changes', 'search-desk' ) . '</button>';
		wp_nonce_field( self::NONCE );

		echo '<div class="searchdesk-card" id="search"><h2>' . esc_html__( 'Search', 'search-desk' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		self::checkbox_row( 'enabled', (bool) $s['enabled'], __( 'Use Search Desk for product search', 'search-desk' ), __( 'Off: your shop uses the normal WordPress search again; the index stays up to date, so turning it back on works at once. Example: turn it off for a minute to compare results.', 'search-desk' ), __( 'Search Desk', 'search-desk' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Several words', 'search-desk' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Several words', 'search-desk' ) . '</legend>';
		echo '<label><input type="radio" name="match_mode" value="any"' . checked( 'any', $s['match_mode'], false ) . '> ' . esc_html__( 'Any word', 'search-desk' ) . '</label><br>';
		echo '<label><input type="radio" name="match_mode" value="all"' . checked( 'all', $s['match_mode'], false ) . '> ' . esc_html__( 'All words', 'search-desk' ) . '</label> ';
		echo wp_kses( self::tip( __( '“Any word”: “black bag” finds black products and bags, best matches first. “All words”: only products with both words.', 'search-desk' ) ), self::TIP_HTML ) . '</fieldset></td></tr>';
		self::checkbox_row( 'fuzzy', (bool) $s['fuzzy'], __( 'Tolerate typos', 'search-desk' ), __( 'Finds words with one or two wrong letters when nothing matches exactly. Example: “bakcpack” finds “backpack”.', 'search-desk' ) );
		self::checkbox_row( 'plural', (bool) $s['plural'], __( 'Match singular and plural', 'search-desk' ), __( 'Example: “dresses” finds “dress”. Works for English, German, French, Spanish, Italian, Portuguese, Dutch, Polish, Ukrainian, Turkish and Greek.', 'search-desk' ) );
		self::checkbox_row( 'tag_narrowing', (bool) $s['tag_narrowing'], __( 'Several tags narrow the results', 'search-desk' ), __( 'When a search has two or more words that are tags, only the products with the most of those tags stay. Example: “leather black” shows only products tagged both “leather” and “black” when there are any.', 'search-desk' ) );
		echo '</tbody></table>';
		Pro_Notes::print_line( 'search' );
		echo '</div>';

		$sources = array(
			'sku'               => array( __( 'SKU and variation SKU', 'search-desk' ), __( 'Finds the product by its own SKU or any variation’s SKU; variations are not shown separately. A search that is exactly one SKU lists only that product. Example: “BAG-BLK-02”.', 'search-desk' ) ),
			'product_cat'       => array( __( 'Category names', 'search-desk' ), __( 'Example: “Backpacks”.', 'search-desk' ) ),
			'product_tag'       => array( __( 'Tag names', 'search-desk' ), __( 'Example: “travel”.', 'search-desk' ) ),
			'attributes'        => array( __( 'Attributes and variation values', 'search-desk' ), __( 'Example: “Bordeaux”, “Leather”.', 'search-desk' ) ),
			'short_description' => array( __( 'Short description', 'search-desk' ), __( 'Example: “water-resistant”.', 'search-desk' ) ),
			'description'       => array( __( 'Description', 'search-desk' ), __( 'Turn off if long texts make results too broad. Example: “commuting”.', 'search-desk' ) ),
			'custom_fields'     => array( __( 'Custom fields', 'search-desk' ), __( 'Only the keys listed below are searched. Example: _material.', 'search-desk' ) ),
		);
		echo '<div class="searchdesk-card" id="fields"><h2>' . esc_html__( 'What is searched', 'search-desk' ) . '</h2><p class="description">' . esc_html__( 'The product name is always searched. Changing these fields rebuilds the index in the background.', 'search-desk' ) . '</p><table class="form-table" role="presentation"><tbody>';
		foreach ( $sources as $key => $source ) {
			self::checkbox_row( 'sources[' . $key . ']', ! empty( $s['sources'][ $key ] ), $source[0], $source[1] );
		}
		$keys = is_array( $s['custom_field_keys'] ) ? implode( "\n", $s['custom_field_keys'] ) : (string) $s['custom_field_keys'];
		echo '<tr><th scope="row"><label for="searchdesk-custom-keys">' . esc_html__( 'Custom field keys', 'search-desk' ) . '</label></th><td>';
		echo wp_kses( '<textarea id="searchdesk-custom-keys" name="custom_field_keys" rows="3" class="regular-text code" spellcheck="false"' . self::error_attributes( 'custom_field_keys', 'searchdesk-custom-keys' ) . '>', self::input_html( 'textarea' ) ) . esc_textarea( $keys ) . '</textarea> ';
		echo wp_kses( self::tip( __( 'Names of product custom fields to search, one per line, up to 20. Find them under Products → Edit → Custom Fields (turn it on in Screen Options) or ask your developer. Example: _material', 'search-desk' ) ), self::TIP_HTML );
		self::print_field_error( 'custom_field_keys', 'searchdesk-custom-keys' );
		echo '</td></tr></tbody></table>';
		Pro_Notes::print_line( 'fields' );
		echo '</div>';

		echo '<div class="searchdesk-card" id="results"><h2>' . esc_html__( 'Results page', 'search-desk' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="searchdesk-default-sort">' . esc_html__( 'Default order on the results page', 'search-desk' ) . '</label></th><td><select id="searchdesk-default-sort" name="default_sort"><option value="relevance"' . selected( 'relevance', $s['default_sort'], false ) . '>' . esc_html__( 'Relevance (best matches first)', 'search-desk' ) . '</option><option value="store"' . selected( 'store', $s['default_sort'], false ) . '>' . esc_html__( 'Store default sorting', 'search-desk' ) . '</option></select> ';
		echo wp_kses( self::tip( __( 'Shoppers can still choose price or newness in the sorting menu. Example: “Relevance” shows the product named “Black backpack” above a product that only mentions black in its description.', 'search-desk' ) ), self::TIP_HTML ) . '</td></tr>';
		self::checkbox_row( 'results_products_only', (bool) $s['results_products_only'], __( 'Results page shows products only', 'search-desk' ), __( 'Every search on the site lists products, the blog search too. Example: a search no longer lists blog posts or pages. If your blog needs its own search, turn this off.', 'search-desk' ) );
		self::checkbox_row( 'respect_out_of_stock', (bool) $s['respect_out_of_stock'], __( 'Follow “Hide out of stock items”', 'search-desk' ), __( 'Uses WooCommerce → Settings → Products → Inventory. Example: when that option is on, sold-out products do not appear in search either.', 'search-desk' ) );
		if ( did_action( 'elementor/loaded' ) ) {
			echo '<tr><th scope="row"><label for="searchdesk-query-id">' . esc_html__( 'Elementor Query ID', 'search-desk' ) . '</label></th><td>';
			echo wp_kses( '<input type="text" id="searchdesk-query-id" name="elementor_query_id" class="regular-text code" value="' . esc_attr( (string) $s['elementor_query_id'] ) . '" maxlength="64"' . self::error_attributes( 'elementor_query_id', 'searchdesk-query-id' ) . '>', self::input_html() ) . ' ';
			echo wp_kses( self::tip( __( 'Example: put search_desk in the Query ID of the Loop Grid or Products widget of your search results template.', 'search-desk' ) ), self::TIP_HTML );
			self::print_field_error( 'elementor_query_id', 'searchdesk-query-id' );
			echo '</td></tr>';
		} else {
			echo '<input type="hidden" name="elementor_query_id" value="' . esc_attr( (string) $s['elementor_query_id'] ) . '">';
		}
		echo '</tbody></table>';
		Pro_Notes::print_line( 'results' );
		echo '</div>';

		echo '<div class="searchdesk-card" id="suggestions"><h2>' . esc_html__( 'Suggestions', 'search-desk' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		self::checkbox_row( 'suggestions', (bool) $s['suggestions'], __( 'Live suggestions', 'search-desk' ), __( 'Products appear while typing. Example: typing “bac” shows “Backpack 15”.', 'search-desk' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Add suggestions to', 'search-desk' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Add suggestions to', 'search-desk' ) . '</legend>';
		$attach = array(
			'attach_core'  => __( 'WordPress Search block', 'search-desk' ),
			'attach_wc'    => __( 'WooCommerce Product Search block', 'search-desk' ),
			'attach_theme' => __( 'Theme search form', 'search-desk' ),
		);
		if ( did_action( 'elementor/loaded' ) ) {
			$attach['attach_elementor'] = __( 'Elementor Search widget', 'search-desk' );
		}
		foreach ( $attach as $key => $label ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( ! empty( $s[ $key ] ), true, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		if ( ! did_action( 'elementor/loaded' ) ) {
			echo '<input type="hidden" name="attach_elementor" value="' . esc_attr( (string) $s['attach_elementor'] ) . '">';
		}
		echo wp_kses( self::tip( __( 'Example: the search field in your header shows suggestions without being replaced. Turn one off if your theme already has its own live search there.', 'search-desk' ) ), self::TIP_HTML ) . '</fieldset></td></tr>';
		echo '<tr><th scope="row"><label for="searchdesk-selector">' . esc_html__( 'Other search fields', 'search-desk' ) . '</label></th><td>';
		echo wp_kses( '<input type="text" id="searchdesk-selector" name="custom_selector" class="regular-text code" maxlength="200" value="' . esc_attr( (string) $s['custom_selector'] ) . '" spellcheck="false"' . self::error_attributes( 'custom_selector', 'searchdesk-selector' ) . '>', self::input_html() ) . ' ';
		echo wp_kses( self::tip( __( 'Only if your theme has a search field that shows no suggestions. Ask your theme developer for its CSS selector. The suggestion script then loads on every page. Example: .header-search input[type=search]', 'search-desk' ) ), self::TIP_HTML );
		self::print_field_error( 'custom_selector', 'searchdesk-selector' );
		echo '</td></tr>';
		self::number_row( 'min_chars', __( 'Start after (characters)', 'search-desk' ), $s['min_chars'], 1, 5, __( '1 to 5. Example: 2 shows suggestions after “ba”.', 'search-desk' ) );
		self::number_row( 'max_results', __( 'Products in suggestions', 'search-desk' ), $s['max_results'], 1, 12, __( '1 to 12. Example: 6 shows the six best matches and a link to all results.', 'search-desk' ) );
		self::checkbox_row( 'suggest_terms', (bool) $s['suggest_terms'], __( 'Show categories and tags in suggestions', 'search-desk' ), __( 'Up to three matching categories and three tags under the products. Example: “Backpacks (24)”.', 'search-desk' ) );
		self::checkbox_row( 'ga_event', (bool) $s['ga_event'], __( 'Send searches to Google Analytics', 'search-desk' ), __( 'Only if Google Analytics or Google Tag Manager is already on your site; Search Desk loads nothing itself. Sends the event “search” with the search phrase. Searches that look like an email address, a phone, card or bank account number are not sent.', 'search-desk' ) );
		echo '</tbody></table>';
		Pro_Notes::print_line( 'suggestions' );
		echo '</div>';

		$cards = apply_filters( 'search_desk_settings_cards', array() );
		foreach ( is_array( $cards ) ? $cards : array() as $card ) {
			if ( is_callable( $card ) ) {
				call_user_func( $card );
			}
		}
		do_action( 'search_desk_settings_card_html' );

		echo '<div class="searchdesk-card" id="plugin-data"><h2>' . esc_html__( 'Plugin data', 'search-desk' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		self::checkbox_row( 'delete_data', (bool) $s['delete_data'], __( 'Delete settings and synonyms when deleting the plugin', 'search-desk' ), __( 'The search index is always removed when the plugin is deleted. Products and orders are never touched.', 'search-desk' ), __( 'Deleting Search Desk', 'search-desk' ) );
		do_action( 'search_desk_plugin_data_rows' );
		echo '</tbody></table></div>';
		do_action( 'search_desk_settings_after_data' );

		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'search-desk' ) . '</button></p></form>';
	}

	private static function render_synonyms() {
		$lines = array();
		foreach ( Synonyms::groups() as $group ) {
			$lines[] = implode( ' | ', $group );
		}
		echo '<div class="searchdesk-card" id="synonyms"><h2>' . esc_html__( 'Synonyms', 'search-desk' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Words in one line find each other, in both directions. One group per line, single words separated by “|” or commas. Example: sofa | couch | settee', 'search-desk' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="search_desk_synonyms">';
		wp_nonce_field( self::NONCE );
		echo '<label for="searchdesk-synonyms" class="screen-reader-text">' . esc_html__( 'Synonym groups', 'search-desk' ) . '</label>';
		echo '<textarea id="searchdesk-synonyms" name="synonyms" rows="14" class="large-text code" spellcheck="false" placeholder="' . esc_attr( __( 'sofa | couch | settee', 'search-desk' ) . "\n" . __( 'hoodie | sweatshirt', 'search-desk' ) ) . '">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea>';
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: 1: number of groups, 2: most groups, 3: most words per group */
				_n( '%1$s group. At most %2$s groups with %3$s single words each.', '%1$s groups. At most %2$s groups with %3$s single words each.', count( $lines ), 'search-desk' ),
				number_format_i18n( count( $lines ) ),
				number_format_i18n( Synonyms::MAX_GROUPS ),
				number_format_i18n( Synonyms::MAX_WORDS )
			)
		) . '</p>';
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'search-desk' ) . '</button></p></form>';
		Pro_Notes::print_line( 'synonyms' );
		echo '</div>';
		do_action( 'search_desk_synonyms_after' );
	}

	private static function check() {
		if ( ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), self::NONCE ) ) {
			wp_die( esc_html__( 'The link has expired. Reload the page and try again.', 'search-desk' ), '', array( 'response' => 403 ) );
		}
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'search-desk' ), '', array( 'response' => 403 ) );
		}
	}

	private static function posted_flag( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) && '1' === $_POST[ $name ] ? 1 : 0;
	}

	private static function posted_or( $name, $fallback, $multi = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $name ] ) ? self::posted_text( $name, $multi ) : $fallback;
	}

	private static function posted_text( $name, $multi = false ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST[ $name ] ) || ! is_string( $_POST[ $name ] ) ) {
			return '';
		}
		return $multi ? sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	public static function handle_save() {
		self::check();
		$before  = Settings::document_signature();
		$sources = array();
		$posted  = isset( $_POST['sources'] ) && is_array( $_POST['sources'] ) ? map_deep( wp_unslash( $_POST['sources'] ), 'sanitize_key' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		foreach ( Settings::SOURCES as $source ) {
			$sources[ $source ] = isset( $posted[ $source ] ) && '1' === $posted[ $source ] ? 1 : 0;
		}
		$current = Settings::all();
		$values  = array(
			'enabled'               => self::posted_flag( 'enabled' ),
			'sources'               => $sources,
			'custom_field_keys'     => self::posted_or( 'custom_field_keys', implode( "\n", $current['custom_field_keys'] ), true ),
			'match_mode'            => self::posted_text( 'match_mode' ),
			'fuzzy'                 => self::posted_flag( 'fuzzy' ),
			'plural'                => self::posted_flag( 'plural' ),
			'tag_narrowing'         => self::posted_flag( 'tag_narrowing' ),
			'respect_out_of_stock'  => self::posted_flag( 'respect_out_of_stock' ),
			'default_sort'          => self::posted_text( 'default_sort' ),
			'results_products_only' => self::posted_flag( 'results_products_only' ),
			'suggestions'           => self::posted_flag( 'suggestions' ),
			'attach_core'           => self::posted_flag( 'attach_core' ),
			'attach_wc'             => self::posted_flag( 'attach_wc' ),
			'attach_theme'          => self::posted_flag( 'attach_theme' ),
			'attach_elementor'      => self::posted_flag( 'attach_elementor' ),
			'custom_selector'       => self::posted_or( 'custom_selector', $current['custom_selector'] ),
			'min_chars'             => self::posted_or( 'min_chars', (string) $current['min_chars'] ),
			'max_results'           => self::posted_or( 'max_results', (string) $current['max_results'] ),
			'suggest_terms'         => self::posted_flag( 'suggest_terms' ),
			'ga_event'              => self::posted_flag( 'ga_event' ),
			'elementor_query_id'    => self::posted_text( 'elementor_query_id' ),
			'delete_data'           => self::posted_flag( 'delete_data' ),
		);
		foreach ( array( 'match_mode', 'default_sort', 'elementor_query_id' ) as $key ) {
			if ( '' === $values[ $key ] ) {
				$values[ $key ] = $current[ $key ];
			}
		}
		$values['match_mode']   = in_array( $values['match_mode'], array( 'any', 'all' ), true ) ? $values['match_mode'] : $current['match_mode'];
		$values['default_sort'] = in_array( $values['default_sort'], array( 'relevance', 'store' ), true ) ? $values['default_sort'] : $current['default_sort'];
		$errors = apply_filters( 'search_desk_settings_errors', self::validate( $values ) );
		if ( is_array( $errors ) && ! empty( $errors ) ) {
			ksort( $errors );
			set_transient(
				'search_desk_form_' . get_current_user_id(),
				array(
					'errors' => array_map( 'strval', $errors ),
					'values' => $values,
				),
				5 * MINUTE_IN_SECONDS
			);
			self::$form_state = null;
			wp_safe_redirect( self::url( 'settings', array( 'error' => '1' ) ) );
			exit;
		}
		Settings::save( $values );

		do_action( 'search_desk_save_settings' );

		$done = 'saved';
		if ( Settings::document_signature() !== $before ) {
			do_action( 'search_desk_products_changed', array(), 'settings' );
			Plugin::instance()->index()->rebuild( '' );
			$done = 'rebuild';
		}
		wp_safe_redirect( self::url( 'settings', array( 'done' => $done ) ) );
		exit;
	}

	public static function validate( array $values ) {
		$errors = array();
		foreach ( array(
			'min_chars'   => array( 1, 5, __( 'Use a number from 1 to 5.', 'search-desk' ) ),
			'max_results' => array( 1, 12, __( 'Use a number from 1 to 12.', 'search-desk' ) ),
		) as $key => $rule ) {
			$value = trim( (string) $values[ $key ] );
			if ( ! preg_match( '/^\d{1,3}$/', $value ) || (int) $value < $rule[0] || (int) $value > $rule[1] ) {
				$errors[ $key ] = $rule[2];
			}
		}
		$bad  = array();
		$good = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) $values['custom_field_keys'] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( Settings::meta_keys( array( $line ) ) ) {
				$good[ $line ] = true;
			} else {
				/* translators: %s: text the shop typed */
				$bad[] = sprintf( __( '“%s”', 'search-desk' ), $line );
			}
		}
		if ( ! empty( $bad ) ) {
			$errors['custom_field_keys'] = wp_sprintf(
				/* translators: %l: list of keys */
				__( 'Not saved: %l. A key has only letters, digits, “-” and “_”, without spaces.', 'search-desk' ),
				array_slice( $bad, 0, 5 )
			);
		} elseif ( count( $good ) > Settings::MAX_CUSTOM_KEYS ) {
			/* translators: %d: most keys */
			$errors['custom_field_keys'] = sprintf( __( 'At most %d keys, one per line.', 'search-desk' ), Settings::MAX_CUSTOM_KEYS );
		}
		if ( '' !== trim( (string) $values['custom_selector'] ) && '' === Settings::selector( (string) $values['custom_selector'] ) ) {
			$errors['custom_selector'] = __( 'This is not a valid CSS selector. Example: .header-search input[type=search]', 'search-desk' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', (string) $values['elementor_query_id'] ) ) {
			$errors['elementor_query_id'] = __( 'Use only letters, digits, “-” and “_”. Example: search_desk', 'search-desk' );
		}
		return $errors;
	}

	public static function handle_synonyms() {
		self::check();
		$parsed = Synonyms::parse( self::posted_text( 'synonyms', true ) );
		Synonyms::save( $parsed['groups'] );
		$report = array(
			'skipped' => $parsed['skipped_lines'],
			'dropped' => $parsed['dropped'],
		);
		if ( ! empty( $report['skipped'] ) || ! empty( $report['dropped'] ) ) {
			set_transient( 'search_desk_synonyms_report_' . get_current_user_id(), $report, 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::url( 'synonyms', array( 'done' => empty( $report['skipped'] ) && empty( $report['dropped'] ) ? 'synonyms' : 'skipped' ) ) );
		exit;
	}

	public static function handle_rebuild() {
		self::check();
		$lang = self::posted_text( 'lang' );
		Plugin::instance()->index()->rebuild( '' === $lang ? '' : $lang );
		wp_safe_redirect( self::url( 'search', array( 'done' => 'rebuilt' ) ) );
		exit;
	}

	public static function handle_turn_off() {
		self::check();
		Settings::update( array( 'enabled' => 0 ) );
		delete_option( Plugin::WELCOME );
		wp_safe_redirect( self::url( 'search', array( 'done' => 'off' ) ) );
		exit;
	}

	public static function handle_turn_on() {
		self::check();
		Settings::update( array( 'enabled' => 1 ) );
		wp_safe_redirect( self::url( 'search', array( 'done' => 'on' ) ) );
		exit;
	}

	public static function handle_welcome_done() {
		self::check();
		delete_option( Plugin::WELCOME );
		wp_safe_redirect( self::url( 'search' ) );
		exit;
	}

	public static function handle_hide_notice() {
		self::check();
		update_user_meta( get_current_user_id(), self::NOTICE_META, time() + 30 * DAY_IN_SECONDS );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : self::url( 'search' ) );
		exit;
	}

	public static function too_large_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! current_user_can( self::CAP ) || self::SCREEN !== $screen->id ) {
			return;
		}
		if ( (int) get_user_meta( get_current_user_id(), self::NOTICE_META, true ) > time() ) {
			return;
		}
		$index = Plugin::instance()->index();
		$large = false;
		foreach ( Languages::all() as $lang ) {
			$large = $large || 'too_large' === $index->status( $lang )['status'];
		}
		if ( ! $large ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Your catalog is larger than Search Desk’s built-in index handles quickly. Search uses WordPress search with SKU matching. You can raise the limit with a filter if your server is fast.', 'search-desk' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="search_desk_hide_notice">';
		wp_nonce_field( self::NONCE );
		echo '<p><button type="submit" class="button-link">' . esc_html__( 'Hide for 30 days', 'search-desk' ) . '</button></p></form></div>';
	}

	public static function activated_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( self::CAP ) || ! get_option( self::ACTIVATED ) ) {
			return;
		}
		delete_option( self::ACTIVATED );
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Search Desk is indexing your products and switches itself on when the index is ready.', 'search-desk' ) . ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open WooCommerce → Search Desk', 'search-desk' ) . '</a></p></div>';
	}
}
