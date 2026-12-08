<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Admin_Status {

	public static function render() {
		$s     = Settings::all();
		$index = Plugin::instance()->index();
		if ( Plugin::is_passive() ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Search Desk is paused by another plugin. Product search uses WordPress search until that plugin is done.', 'search-desk' ) . '</p></div>';
		} elseif ( ! $s['enabled'] ) {
			echo '<div class="searchdesk-card searchdesk-onoff"><h2>' . esc_html__( 'Search Desk is off', 'search-desk' ) . '</h2><p>' . esc_html__( 'Your shop uses WordPress search. The index stays up to date, so turning Search Desk on takes effect at once.', 'search-desk' ) . '</p>';
			self::button( 'turn_on', __( 'Turn on', 'search-desk' ), true );
			echo '</div>';
		} elseif ( get_option( Plugin::WELCOME, false ) ) {
			$text = self::only_native() ? __( 'Search in your shop now uses Search Desk. Your catalog is larger than the built-in index handles quickly, so searches use WordPress search with SKU matching.', 'search-desk' ) : __( 'Your index is ready, and the results page of your shop now uses Search Desk: ranked results with typo tolerance and synonyms.', 'search-desk' );
			echo '<div class="searchdesk-card searchdesk-welcome"><h2>' . esc_html__( 'Search Desk is on', 'search-desk' ) . '</h2><p>' . esc_html( $text ) . '</p>';
			echo '<p id="searchdesk-welcome-home" data-check="1" aria-live="polite">' . esc_html__( 'Checking the search field on your home page…', 'search-desk' ) . '</p><div class="searchdesk-actions">';
			self::button( 'welcome_done', __( 'Got it', 'search-desk' ), true );
			self::button( 'turn_off', __( 'Turn off', 'search-desk' ), false );
			echo '</div></div>';
		} elseif ( ! get_option( Plugin::LIVE, false ) ) {
			echo '<div class="searchdesk-card"><h2>' . esc_html__( 'Getting ready', 'search-desk' ) . '</h2><p>' . esc_html__( 'Search Desk is indexing your products. When the index is ready, it switches itself on for your shop. Until then, your shop uses WordPress search.', 'search-desk' ) . '</p></div>';
		}
		do_action( 'search_desk_admin_search_top' );

		$langs   = Languages::all();
		$several = count( $langs ) > 1 || 'default' !== $langs[0];
		$other   = false;
		foreach ( $langs as $lang ) {
			$other = $other || ! in_array( Plugin::instance()->searcher()->backend( $lang )->id(), array( 'option', 'native' ), true );
		}
		echo '<div class="searchdesk-card" id="index"><h2>' . esc_html( $other ? __( 'Built-in index', 'search-desk' ) : __( 'Index', 'search-desk' ) ) . '</h2>';
		echo '<table class="widefat striped searchdesk-status"><thead><tr>' . ( $several ? '<th scope="col">' . esc_html__( 'Language', 'search-desk' ) . '</th>' : '' ) . '<th scope="col">' . esc_html__( 'Status', 'search-desk' ) . '</th><th scope="col">' . esc_html__( 'Products', 'search-desk' ) . '</th><th scope="col">' . esc_html__( 'Size (limit)', 'search-desk' ) . '</th><th scope="col">' . esc_html__( 'Last built', 'search-desk' ) . '</th></tr></thead><tbody>';
		$building = false;
		foreach ( $langs as $lang ) {
			$st       = $index->status( $lang );
			$building = $building || in_array( $st['status'], array( 'building', 'missing' ), true ) || ! empty( $st['queued'] );
			$size     = $st['bytes'] ? sprintf(
				/* translators: 1: index size, 2: size limit, both like "1.2 MB" */
				__( '%1$s of %2$s', 'search-desk' ),
				size_format( $st['bytes'], 1 ),
				size_format( $st['max_bytes'], 0 )
			) : '–';
			$built = $st['built_at'] ? sprintf(
				/* translators: %s: time, e.g. "5 minutes" */
				__( '%s ago', 'search-desk' ),
				human_time_diff( (int) $st['built_at'] )
			) : '–';
			echo '<tr>' . ( $several ? '<td>' . esc_html( strtoupper( str_replace( '_', '-', $lang ) ) ) . '</td>' : '' ) . '<td>' . wp_kses_post( self::badge( $st ) ) . '</td><td>' . esc_html( number_format_i18n( (int) $st['products'] ) ) . '</td><td>' . esc_html( $size ) . '</td><td>' . esc_html( $built ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html( self::answered_by( $langs ) ) . '</p>';
		foreach ( $langs as $lang ) {
			do_action( 'search_desk_admin_status_card', $lang );
		}
		echo '<p class="searchdesk-progress" id="searchdesk-progress" aria-live="polite"' . ( $building ? ' data-building="1"' : '' ) . '></p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="search_desk_rebuild">';
		wp_nonce_field( Admin::NONCE );
		echo '<p><button type="submit" class="button">' . esc_html( $other ? __( 'Rebuild built-in index', 'search-desk' ) : __( 'Rebuild index', 'search-desk' ) ) . '</button> ' . wp_kses( Admin::tip( __( 'Builds the index again from all published products in the background. Search keeps using the current index until the new one is ready. Example: after importing many products.', 'search-desk' ) ), Admin::TIP_HTML ) . '</p></form></div>';
		do_action( 'search_desk_admin_search_after_index' );
		Pro_Notes::print_search_card();

		self::render_places( $s );

		echo '<div class="searchdesk-card" id="try"><h2>' . esc_html__( 'Try a search', 'search-desk' ) . '</h2><p class="description">' . esc_html__( 'Shows the first products a shopper gets for a search, in the same order as the suggestions and the results page.', 'search-desk' ) . '</p>';
		echo '<form class="searchdesk-try" id="searchdesk-try"><label for="searchdesk-try-q" class="screen-reader-text">' . esc_html__( 'Search for', 'search-desk' ) . '</label><input type="search" id="searchdesk-try-q" class="regular-text" maxlength="80" autocomplete="off"> <button type="submit" class="button">' . esc_html__( 'Search', 'search-desk' ) . '</button></form>';
		echo '<div id="searchdesk-try-result" aria-live="polite"></div></div>';
	}

	private static function answered_by( array $langs ) {
		$names = array();
		foreach ( $langs as $lang ) {
			$backend = Plugin::instance()->searcher()->backend( $lang );
			if ( 'option' === $backend->id() ) {
				$name = __( 'this built-in index', 'search-desk' );
			} elseif ( 'native' === $backend->id() ) {
				$name = 'too_large' === Plugin::instance()->index()->status( $lang )['status'] ? __( 'WordPress search with SKU matching', 'search-desk' ) : __( 'WordPress search with SKU matching, until this index is ready', 'search-desk' );
			} else {
				$name = (string) apply_filters( 'search_desk_backend_label', __( 'another index (see below)', 'search-desk' ), $backend );
			}
			$names[ $name ] = true;
		}
		/* translators: %l: list of index names */
		return wp_sprintf( __( 'Searches are answered by %l.', 'search-desk' ), array_keys( $names ) );
	}

	private static function only_native() {
		foreach ( Languages::all() as $lang ) {
			if ( 'native' !== Plugin::instance()->searcher()->backend( $lang )->id() || 'too_large' !== Plugin::instance()->index()->status( $lang )['status'] ) {
				return false;
			}
		}
		return true;
	}

	private static function render_places( array $s ) {
		$on    = __( 'On', 'search-desk' );
		$off   = __( 'Off', 'search-desk' );
		$items = array(
			__( 'WordPress Search block', 'search-desk' ) => $s['attach_core'],
			__( 'WooCommerce Product Search block', 'search-desk' ) => $s['attach_wc'],
			__( 'Theme search form', 'search-desk' )      => $s['attach_theme'],
		);
		if ( did_action( 'elementor/loaded' ) ) {
			$items[ __( 'Elementor Search widget', 'search-desk' ) ] = $s['attach_elementor'];
		}
		echo '<div class="searchdesk-card" id="places"><h2>' . esc_html__( 'Where suggestions appear', 'search-desk' ) . '</h2>';
		if ( ! $s['enabled'] || Plugin::is_passive() ) {
			echo '<p>' . esc_html__( 'Suggestions are off while Search Desk is off.', 'search-desk' ) . '</p></div>';
			return;
		}
		if ( ! $s['suggestions'] ) {
			echo '<p>' . esc_html__( 'Live suggestions are off (Settings → Suggestions). The results page still uses Search Desk.', 'search-desk' ) . '</p></div>';
			return;
		}
		echo '<ul class="searchdesk-places">';
		foreach ( $items as $label => $state ) {
			echo '<li><span class="searchdesk-badge ' . esc_attr( $state ? 'is-on' : 'is-off' ) . '">' . esc_html( $state ? $on : $off ) . '</span> ' . esc_html( $label ) . '</li>';
		}
		echo '<li><span class="searchdesk-badge is-on">' . esc_html( $on ) . '</span> ' . esc_html__( 'Search Desk block “Product Search (Search Desk)” and the shortcode [search_desk]', 'search-desk' ) . '</li>';
		if ( '' !== $s['custom_selector'] ) {
			echo '<li><span class="searchdesk-badge is-on">' . esc_html( $on ) . '</span> ' . esc_html__( 'Other search fields:', 'search-desk' ) . ' <code>' . esc_html( $s['custom_selector'] ) . '</code></li>';
		}
		echo '</ul><p><button type="button" class="button" id="searchdesk-check-home">' . esc_html__( 'Check my home page', 'search-desk' ) . '</button></p><p id="searchdesk-check-result" aria-live="polite"></p></div>';
	}

	private static function badge( array $st ) {
		$labels = array(
			'ready'     => array( 'is-on', __( 'Ready', 'search-desk' ) ),
			'stale'     => array( 'is-wait', __( 'Updating', 'search-desk' ) ),
			'building'  => array( 'is-wait', __( 'Building', 'search-desk' ) ),
			'missing'   => array( 'is-wait', __( 'Waiting to build', 'search-desk' ) ),
			'outdated'  => array( 'is-wait', __( 'Rebuilding after an update', 'search-desk' ) ),
			'too_large' => array( 'is-off', __( 'Uses WordPress search', 'search-desk' ) ),
		);
		$b      = isset( $labels[ $st['status'] ] ) ? $labels[ $st['status'] ] : $labels['missing'];
		$html   = '<span class="searchdesk-badge ' . esc_attr( $b[0] ) . '">' . esc_html( $b[1] ) . '</span>';
		if ( 'building' === $st['status'] && ! empty( $st['building']['total'] ) ) {
			$html .= ' ' . esc_html(
				sprintf(
					/* translators: 1: products done, 2: all products */
					__( '%1$s of %2$s products', 'search-desk' ),
					number_format_i18n( (int) $st['building']['done'] ),
					number_format_i18n( (int) $st['building']['total'] )
				)
			);
		}
		if ( 'ready' === $st['status'] && $st['memory_limit'] > 0 && $st['mem'] > 0.4 * $st['memory_limit'] ) {
			$html .= '<br><span class="description">' . esc_html(
				sprintf(
					/* translators: 1: memory a search needs, 2: PHP memory limit, both like "30 MB" */
					__( 'Searches need about %1$s of memory, a large part of this server’s limit (%2$s). If pages fail to load, raise the PHP memory limit or turn off “Description” under Settings.', 'search-desk' ),
					size_format( (int) $st['mem'], 0 ),
					size_format( (int) $st['memory_limit'], 0 )
				)
			) . '</span>';
		}
		if ( 'too_large' === $st['status'] ) {
			$html .= '<br><span class="description">' . esc_html( 'time' === $st['reason'] ? __( 'Searching this many products takes too long on this server.', 'search-desk' ) : __( 'The catalog is larger than the built-in index handles quickly.', 'search-desk' ) ) . '</span>';
		}
		return $html;
	}

	private static function button( $action, $label, $primary ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="searchdesk-inline-form"><input type="hidden" name="action" value="' . esc_attr( 'search_desk_' . $action ) . '">';
		wp_nonce_field( Admin::NONCE );
		echo '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	private static function check_ajax() {
		if ( ! check_ajax_referer( Admin::AJAX_NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'bad_nonce' ), 403 );
		}
		if ( ! current_user_can( Admin::CAP ) ) {
			wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
		}
	}

	public static function ajax_build_step() {
		self::check_ajax();
		$index = Plugin::instance()->index();
		if ( $index->has_work() ) {
			$index->run_batch( 10.0 );
		}
		if ( ! $index->has_work() ) {
			Plugin::instance()->manager()->process();
		}
		$rows = array();
		foreach ( Languages::all() as $lang ) {
			$st     = $index->status( $lang );
			$rows[] = array(
				'lang'   => $lang,
				'status' => $st['status'],
				'done'   => isset( $st['building']['done'] ) ? (int) $st['building']['done'] : (int) $st['products'],
				'total'  => isset( $st['building']['total'] ) ? (int) $st['building']['total'] : (int) $st['products'],
			);
		}
		wp_send_json_success(
			array(
				'more'  => $index->has_work(),
				'langs' => $rows,
			)
		);
	}

	public static function ajax_try() {
		self::check_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw   = isset( $_POST['q'] ) && is_string( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$check = Request_Guard::validate( $raw );
		if ( ! $check['valid'] ) {
			wp_send_json_error( array( 'code' => $check['reason'] ), 400 );
		}
		$q      = Query::from_input( $check['query'], 'results', Languages::default_language() );
		$result = Plugin::instance()->searcher()->search( $q, 6 );
		$items  = array();
		foreach ( $result->ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$items[] = array(
					'title' => html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ),
					'url'   => esc_url_raw( (string) get_permalink( $id ) ),
					'sku'   => (string) $product->get_sku(),
				);
			}
		}
		wp_send_json_success(
			array(
				'items' => $items,
				'total' => Plugin::instance()->searcher()->search( $q )->total,
			)
		);
	}

	public static function ajax_check_home() {
		self::check_ajax();
		$html = self::fetch_home();
		if ( null === $html ) {
			wp_send_json_error( array( 'code' => 'unreachable' ) );
		}
		wp_send_json_success(
			array(
				'fields' => self::count_fields( $html ),
				'script' => false !== strpos( $html, 'assets/js/search-desk.js' ),
			)
		);
	}

	public static function count_fields( $html ) {
		$count     = 0;
		$elementor = Settings::get( 'attach_elementor' ) && did_action( 'elementor/loaded' );
		if ( preg_match_all( '#<input\b[^>]*>#i', $html, $inputs ) ) {
			foreach ( $inputs[0] as $input ) {
				if ( false !== strpos( $input, Forms::ATTRIBUTE . '="1"' ) || ( $elementor && preg_match( '#class="[^"]*\b(e-search-input|elementor-search-form__input)\b#', $input ) ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	public static function fetch_home() {
		$url  = home_url( '/' );
		$home = wp_parse_url( $url );
		for ( $hop = 0; $hop < 4; $hop++ ) {
			if ( ! self::same_site( $url, $home ) ) {
				return null;
			}
			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'limit_response_size' => 2 * MB_IN_BYTES,
					'cookies'             => array(),
					'headers'             => array( 'Cache-Control' => 'no-cache' ),
				)
			);
			if ( is_wp_error( $response ) ) {
				return null;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 300 && $code < 400 ) {
				$location = (string) wp_remote_retrieve_header( $response, 'location' );
				if ( '' === $location ) {
					return null;
				}
				$url = 0 === strpos( $location, '/' ) && 0 !== strpos( $location, '//' ) ? $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $location : $location;
				continue;
			}
			return 200 === $code ? (string) wp_remote_retrieve_body( $response ) : null;
		}
		return null;
	}

	public static function same_site( $url, $home ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || strtolower( $parts['host'] ) !== strtolower( (string) $home['host'] ) ) {
			return false;
		}
		$port = static function ( $p ) {
			return isset( $p['port'] ) ? (int) $p['port'] : ( 'https' === strtolower( (string) $p['scheme'] ) ? 443 : 80 );
		};
		$a    = $port( $parts );
		$b    = $port( $home );
		return $a === $b || ( in_array( $a, array( 80, 443 ), true ) && in_array( $b, array( 80, 443 ), true ) );
	}
}
