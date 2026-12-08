<?php
/**
 * Admin screens: the generator, batch history, settings and the connection.
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

/**
 * WordPress admin integration.
 */
class Cormak_Blog_Admin {

	const PAGE = 'cormak-blog';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CORMAK_BLOG_FILE ), array( __CLASS__, 'plugin_links' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_state' ), 10, 2 );
	}

	public static function page_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	private static function icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect x="15" y="15" width="70" height="22" rx="11" fill="#a7aaad"/><rect x="15" y="15" width="22" height="70" rx="11" fill="#a7aaad"/><rect x="15" y="63" width="70" height="22" rx="11" fill="#a7aaad"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Menu icon data URI.
	}

	public static function menu() {
		$capability = Cormak_Blog_Rest::capability();
		add_menu_page(
			__( 'Cormak – AI Blog Generator', 'cormak-ai-blog-generator' ),
			__( 'AI Blog', 'cormak-ai-blog-generator' ),
			$capability,
			self::PAGE,
			array( __CLASS__, 'page' ),
			self::icon(),
			26
		);
		add_submenu_page( self::PAGE, __( 'Generate articles', 'cormak-ai-blog-generator' ), __( 'Generate articles', 'cormak-ai-blog-generator' ), $capability, self::PAGE, array( __CLASS__, 'page' ) );
		add_submenu_page( self::PAGE, __( 'Batches', 'cormak-ai-blog-generator' ), __( 'Batches', 'cormak-ai-blog-generator' ), $capability, self::PAGE . '&tab=history', '__return_null' );
		add_submenu_page( self::PAGE, __( 'Settings', 'cormak-ai-blog-generator' ), __( 'Settings', 'cormak-ai-blog-generator' ), 'manage_options', self::PAGE . '&tab=settings', '__return_null' );
	}

	public static function plugin_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Generate articles', 'cormak-ai-blog-generator' ) . '</a>',
			'<a href="' . esc_url( self::page_url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Settings', 'cormak-ai-blog-generator' ) . '</a>'
		);
		return $links;
	}

	/** “Cormak AI” label in the posts list next to imported articles. */
	public static function post_state( $states, $post ) {
		if ( $post instanceof WP_Post && get_post_meta( $post->ID, Cormak_Blog_Importer::META_ARTICLE, true ) ) {
			$states['cormak_blog'] = __( 'Cormak', 'cormak-ai-blog-generator' );
		}
		return $states;
	}

	// ─── Actions: connect, OAuth return, disconnect, save settings ─────────

	public static function handle_actions() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the OAuth return is verified by its single-use state.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( isset( $_GET['code'], $_GET['state'] ) ) {
			$done = Cormak_Blog_Client::complete_authorization( sanitize_text_field( wp_unslash( $_GET['code'] ) ), sanitize_text_field( wp_unslash( $_GET['state'] ) ) );
			wp_safe_redirect( self::page_url( is_wp_error( $done ) ? array( 'cormak_error' => rawurlencode( $done->get_error_message() ) ) : array( 'cormak_connected' => 1 ) ) );
			exit;
		}
		if ( isset( $_GET['error'], $_GET['state'] ) ) {
			delete_transient( 'cormak_blog_oauth_' . sanitize_text_field( wp_unslash( $_GET['state'] ) ) );
			wp_safe_redirect( self::page_url( array( 'cormak_error' => 'access_denied' ) ) );
			exit;
		}
		// phpcs:enable
		$action = isset( $_REQUEST['cormak_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['cormak_action'] ) ) : '';
		if ( ! $action ) {
			return;
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'cormak_blog_' . $action ) ) {
			wp_safe_redirect( self::page_url( array( 'cormak_error' => 'link_expired' ) ) );
			exit;
		}
		if ( 'connect' === $action ) {
			if ( ! Cormak_Blog_Client::redirect_allowed() ) {
				wp_safe_redirect( self::page_url( array( 'cormak_error' => 'https_required' ) ) );
				exit;
			}
			$url = Cormak_Blog_Client::begin_authorization();
			if ( is_wp_error( $url ) ) {
				wp_safe_redirect( self::page_url( array( 'cormak_error' => rawurlencode( $url->get_error_message() ) ) ) );
				exit;
			}
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Cormak consent screen.
			exit;
		}
		if ( 'disconnect' === $action ) {
			Cormak_Blog_Client::disconnect();
			wp_safe_redirect( self::page_url( array( 'cormak_disconnected' => 1 ) ) );
			exit;
		}
		if ( 'save' === $action ) {
			Cormak_Blog_Settings::save( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above; every field is sanitized in save().
			wp_safe_redirect(
				self::page_url(
					array(
						'tab'          => 'settings',
						'cormak_saved' => 1,
					)
				)
			);
			exit;
		}
	}

	// ─── Notices ───────────────────────────────────────────────────────────

	public static function notices() {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_options' ) || Cormak_Blog_Client::is_connected() ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Cormak – AI Blog Generator is installed. Connect your Cormak account to start writing articles.', 'cormak-ai-blog-generator' ) . ' <a href="' . esc_url( self::page_url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Connect Cormak', 'cormak-ai-blog-generator' ) . '</a></p></div>';
	}

	public static function error_text( $code ) {
		$texts = array(
			'access_denied'      => __( 'The connection was cancelled on the Cormak page.', 'cormak-ai-blog-generator' ),
			'https_required'     => __( 'Cormak can only connect to a WordPress admin served over HTTPS.', 'cormak-ai-blog-generator' ),
			'link_expired'       => __( 'The link has expired. Try again.', 'cormak-ai-blog-generator' ),
			'state_mismatch'     => __( 'The connection was started in another session. Press “Connect” again.', 'cormak-ai-blog-generator' ),
			'scope_not_granted'  => __( 'The blog permission was not granted on the Cormak page.', 'cormak-ai-blog-generator' ),
			'connection_expired' => __( 'The connection has expired. Connect again.', 'cormak-ai-blog-generator' ),
			'insufficient_scope' => __( 'This connection has no blog permission. Disconnect and connect again.', 'cormak-ai-blog-generator' ),
		);
		return $texts[ $code ] ?? sprintf(
			/* translators: %s: technical error code */
			__( 'Could not connect to Cormak (%s). Try again in a minute.', 'cormak-ai-blog-generator' ),
			$code
		);
	}

	// ─── Page ──────────────────────────────────────────────────────────────

	public static function page() {
		if ( ! Cormak_Blog_Rest::can_use() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only flags after a verified redirect.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'generate';
		if ( 'settings' === $tab && ! current_user_can( 'manage_options' ) ) {
			$tab = 'generate';
		}
		echo '<div class="wrap cormak-blog">';
		echo '<h1 class="cormak-blog__title"><img src="' . esc_url( CORMAK_BLOG_URL . 'assets/logo-mark.svg' ) . '" alt="" width="28" height="28"> ' . esc_html__( 'Cormak – AI Blog Generator', 'cormak-ai-blog-generator' ) . '</h1>';
		if ( isset( $_GET['cormak_connected'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cormak is connected. Describe your blog below and generate the first articles.', 'cormak-ai-blog-generator' ) . '</p></div>';
		}
		if ( isset( $_GET['cormak_disconnected'] ) ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Cormak is disconnected.', 'cormak-ai-blog-generator' ) . '</p></div>';
		}
		if ( isset( $_GET['cormak_saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cormak-ai-blog-generator' ) . '</p></div>';
		}
		if ( isset( $_GET['cormak_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( self::error_text( sanitize_key( wp_unslash( $_GET['cormak_error'] ) ) ) ) . '</p></div>';
		}
		// phpcs:enable
		$tabs = array(
			'generate' => __( 'Generate', 'cormak-ai-blog-generator' ),
			'history'  => __( 'Batches', 'cormak-ai-blog-generator' ),
		);
		if ( current_user_can( 'manage_options' ) ) {
			$tabs['settings'] = __( 'Settings', 'cormak-ai-blog-generator' );
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::page_url( 'generate' === $key ? array() : array( 'tab' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		if ( 'settings' === $tab ) {
			self::connection_card();
			self::settings_form();
		} elseif ( ! Cormak_Blog_Client::is_connected() ) {
			self::connect_prompt();
		} else {
			// The generator and history are rendered by assets/app.js.
			echo '<div id="cormak-blog-app" data-view="' . esc_attr( 'history' === $tab ? 'history' : 'generate' ) . '"><p class="cormak-blog__loading">' . esc_html__( 'Loading…', 'cormak-ai-blog-generator' ) . '</p></div>';
			echo '<noscript><p>' . esc_html__( 'The generator needs JavaScript.', 'cormak-ai-blog-generator' ) . '</p></noscript>';
		}
		echo '</div>';
	}

	private static function connect_button() {
		return '<a class="button button-primary button-hero" href="' . esc_url( wp_nonce_url( self::page_url( array( 'cormak_action' => 'connect' ) ), 'cormak_blog_connect' ) ) . '">' . esc_html__( 'Connect Cormak', 'cormak-ai-blog-generator' ) . '</a>';
	}

	private static function connect_prompt() {
		echo '<div class="cormak-blog__card cormak-blog__hero">';
		echo '<h2>' . esc_html__( 'A month of blog posts in one click', 'cormak-ai-blog-generator' ) . '</h2>';
		echo '<ul class="cormak-blog__points">';
		echo '<li>' . esc_html__( 'Topic ideas that do not repeat your existing posts', 'cormak-ai-blog-generator' ) . '</li>';
		echo '<li>' . esc_html__( 'Full SEO articles from 500 to 3,000 words: headings, lists, FAQ, meta title and description', 'cormak-ai-blog-generator' ) . '</li>';
		echo '<li>' . esc_html__( 'AI cover image with alt text, categories, tags and links to your own posts', 'cormak-ai-blog-generator' ) . '</li>';
		echo '<li>' . esc_html__( 'Drafts, instant publishing or a schedule — one post a day, a week, as you like', 'cormak-ai-blog-generator' ) . '</li>';
		echo '</ul>';
		if ( current_user_can( 'manage_options' ) ) {
			if ( ! Cormak_Blog_Client::redirect_allowed() ) {
				echo '<p class="cormak-blog__warn">' . esc_html__( 'This admin is not served over HTTPS. Cormak can only connect to HTTPS sites.', 'cormak-ai-blog-generator' ) . '</p>';
			}
			echo '<p>' . self::connect_button() . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in connect_button().
			echo '<p class="description">' . esc_html__( 'You sign in on cormak.app and approve the connection there; your password never reaches WordPress. New accounts get free articles to try.', 'cormak-ai-blog-generator' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Ask a site administrator to connect a Cormak account on the Settings tab.', 'cormak-ai-blog-generator' ) . '</p>';
		}
		echo '</div>';
	}

	private static function connection_card() {
		echo '<div class="cormak-blog__card">';
		echo '<h2>' . esc_html__( 'Cormak account', 'cormak-ai-blog-generator' ) . '</h2>';
		if ( ! Cormak_Blog_Client::is_connected() ) {
			echo '<p>' . esc_html__( 'Connect your Cormak account to generate articles. You sign in on cormak.app and approve the connection there; your password never reaches WordPress.', 'cormak-ai-blog-generator' ) . '</p>';
			if ( ! Cormak_Blog_Client::redirect_allowed() ) {
				echo '<p class="cormak-blog__warn">' . esc_html__( 'This admin is not served over HTTPS. Cormak can only connect to HTTPS sites.', 'cormak-ai-blog-generator' ) . '</p>';
			}
			echo '<p>' . self::connect_button() . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in connect_button().
			echo '<p class="description">' . esc_html__( 'No account yet? It is created on the same page.', 'cormak-ai-blog-generator' ) . '</p>';
			echo '</div>';
			return;
		}
		$account = Cormak_Blog_Client::account();
		if ( is_wp_error( $account ) ) {
			echo '<p class="cormak-blog__warn">' . esc_html( self::error_text( $account->get_error_message() ) ) . '</p>';
		} else {
			$connection = is_array( $account['connection'] ?? null ) ? $account['connection'] : array();
			$rows       = array(
				__( 'Account', 'cormak-ai-blog-generator' )            => (string) ( $account['email'] ?? '—' ),
				__( 'Plan', 'cormak-ai-blog-generator' )               => ucfirst( (string) ( $account['plan'] ?? 'free' ) ),
				__( 'AI credits', 'cormak-ai-blog-generator' )         => number_format_i18n( (int) ( $account['available_ai_credits'] ?? 0 ) ),
				__( 'Free articles left', 'cormak-ai-blog-generator' ) => number_format_i18n( (int) ( $account['free_articles_left'] ?? 0 ) ),
			);
			if ( isset( $connection['daily_limit'] ) ) {
				$rows[ __( 'Articles today', 'cormak-ai-blog-generator' ) ] = sprintf( '%s / %s', number_format_i18n( (int) ( $connection['used_today'] ?? 0 ) ), number_format_i18n( (int) $connection['daily_limit'] ) );
			}
			if ( ! empty( $connection['expires_at'] ) ) {
				$rows[ __( 'Connection valid until', 'cormak-ai-blog-generator' ) ] = wp_date( get_option( 'date_format' ), strtotime( (string) $connection['expires_at'] ) );
			}
			echo '<table class="cormak-blog__facts"><tbody>';
			foreach ( $rows as $label => $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
			echo '</tbody></table>';
			$links = (array) ( $account['links'] ?? array() );
			echo '<p>';
			if ( ! empty( $links['billing'] ) ) {
				echo '<a class="button" href="' . esc_url( $links['billing'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Buy credits', 'cormak-ai-blog-generator' ) . '</a> ';
			}
			if ( ! empty( $links['connections'] ) ) {
				echo '<a class="button" href="' . esc_url( $links['connections'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Change the daily limit', 'cormak-ai-blog-generator' ) . '</a> ';
			}
			echo '</p>';
		}
		echo '<p><a class="button button-link-delete" href="' . esc_url( wp_nonce_url( self::page_url( array( 'cormak_action' => 'disconnect' ) ), 'cormak_blog_disconnect' ) ) . '">' . esc_html__( 'Disconnect', 'cormak-ai-blog-generator' ) . '</a></p>';
		echo '</div>';
	}

	private static function checkbox( $name, $checked, $label ) {
		echo '<label class="cormak-blog__check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $checked, true, false ) . '> ' . esc_html( $label ) . '</label>';
	}

	private static function select( $id, $name, array $options, $current ) {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	public static function authors() {
		$out = array( 0 => __( 'The person who starts the batch', 'cormak-ai-blog-generator' ) );
		foreach ( get_users(
			array(
				'capability' => 'edit_posts',
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
				'orderby'    => 'display_name',
			)
		) as $user ) {
			$out[ (int) $user->ID ] = $user->display_name;
		}
		return $out;
	}

	public static function categories() {
		$out = array( 0 => __( '— Default category —', 'cormak-ai-blog-generator' ) );
		foreach ( get_categories(
			array(
				'hide_empty' => false,
				'number'     => 300,
			)
		) as $term ) {
			$out[ (int) $term->term_id ] = $term->name;
		}
		return $out;
	}

	private static function settings_form() {
		$s = Cormak_Blog_Settings::get();
		echo '<form class="cormak-blog__card" method="post" action="' . esc_url( self::page_url( array( 'tab' => 'settings' ) ) ) . '">';
		wp_nonce_field( 'cormak_blog_save' );
		echo '<input type="hidden" name="cormak_action" value="save">';

		echo '<h2>' . esc_html__( 'Article defaults', 'cormak-ai-blog-generator' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="cb-language">' . esc_html__( 'Language', 'cormak-ai-blog-generator' ) . '</label></th><td>';
		self::select( 'cb-language', 'language', Cormak_Blog_Settings::languages(), $s['language'] );
		echo '</td></tr>';
		$words = array();
		foreach ( Cormak_Blog_Settings::WORDS as $count ) {
			/* translators: %s: number of words */
			$words[ $count ] = sprintf( __( '%s words', 'cormak-ai-blog-generator' ), number_format_i18n( $count ) );
		}
		echo '<tr><th scope="row"><label for="cb-words">' . esc_html__( 'Length', 'cormak-ai-blog-generator' ) . '</label></th><td>';
		self::select( 'cb-words', 'words', $words, $s['words'] );
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="cb-style">' . esc_html__( 'Style', 'cormak-ai-blog-generator' ) . '</label></th><td>';
		self::select( 'cb-style', 'style', Cormak_Blog_Settings::style_labels(), $s['style'] );
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="cb-audience">' . esc_html__( 'Audience', 'cormak-ai-blog-generator' ) . '</label></th><td><input id="cb-audience" class="regular-text" name="audience" maxlength="300" value="' . esc_attr( $s['audience'] ) . '" placeholder="' . esc_attr__( 'For example: small business owners in Texas', 'cormak-ai-blog-generator' ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="cb-about">' . esc_html__( 'About your business', 'cormak-ai-blog-generator' ) . '</label></th><td><textarea id="cb-about" class="large-text" rows="3" maxlength="2000" name="about">' . esc_textarea( $s['about'] ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Used by the “My business” mode: what you sell, where, for whom. Only facts written here are used — the AI does not invent prices or addresses.', 'cormak-ai-blog-generator' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Cover images', 'cormak-ai-blog-generator' ) . '</th><td>';
		self::checkbox( 'with_images', $s['with_images'], __( 'Generate a cover image for every article', 'cormak-ai-blog-generator' ) );
		echo '</td></tr>';
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Publishing', 'cormak-ai-blog-generator' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		$types = Cormak_Blog_Settings::post_types();
		if ( count( $types ) > 1 ) {
			echo '<tr><th scope="row"><label for="cb-type">' . esc_html__( 'Post type', 'cormak-ai-blog-generator' ) . '</label></th><td>';
			self::select( 'cb-type', 'post_type', $types, $s['post_type'] );
			echo '</td></tr>';
		}
		echo '<tr><th scope="row"><label for="cb-status">' . esc_html__( 'Finished articles', 'cormak-ai-blog-generator' ) . '</label></th><td>';
		self::select( 'cb-status', 'status', Cormak_Blog_Settings::status_labels(), $s['status'] );
		echo '<p class="cormak-blog__row">';
		echo '<label for="cb-interval">' . esc_html__( 'Schedule: one post every', 'cormak-ai-blog-generator' ) . '</label> <input id="cb-interval" type="number" class="small-text" min="1" max="720" name="interval_hours" value="' . esc_attr( (string) $s['interval_hours'] ) . '"> ' . esc_html__( 'hours, first at', 'cormak-ai-blog-generator' ) . ' <input type="time" name="publish_time" value="' . esc_attr( $s['publish_time'] ) . '" aria-label="' . esc_attr__( 'Time of day', 'cormak-ai-blog-generator' ) . '">';
		echo '</p></td></tr>';
		echo '<tr><th scope="row"><label for="cb-author">' . esc_html__( 'Author', 'cormak-ai-blog-generator' ) . '</label></th><td>';
		self::select( 'cb-author', 'author', self::authors(), $s['author'] );
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="cb-category">' . esc_html__( 'Category', 'cormak-ai-blog-generator' ) . '</label></th><td>';
		self::select( 'cb-category', 'category', self::categories(), $s['category'] );
		self::checkbox( 'create_categories', $s['create_categories'], __( 'Use the category the AI suggests (created if missing)', 'cormak-ai-blog-generator' ) );
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Options', 'cormak-ai-blog-generator' ) . '</th><td>';
		self::checkbox( 'auto_import', $s['auto_import'], __( 'Add finished articles to WordPress automatically (also when this page is closed)', 'cormak-ai-blog-generator' ) );
		self::checkbox( 'add_tags', $s['add_tags'], __( 'Add tags', 'cormak-ai-blog-generator' ) );
		self::checkbox( 'internal_links', $s['internal_links'], __( 'Link to my existing posts inside the text', 'cormak-ai-blog-generator' ) );
		self::checkbox( 'blocks', $s['blocks'], __( 'Save as Gutenberg blocks', 'cormak-ai-blog-generator' ) );
		self::checkbox( 'cover_in_content', $s['cover_in_content'], __( 'Also put the cover at the top of the text (for themes that hide the featured image)', 'cormak-ai-blog-generator' ) );
		$seo = Cormak_Blog_Settings::seo_plugin_name();
		self::checkbox(
			'seo_meta',
			$s['seo_meta'],
			$seo
				/* translators: %s: SEO plugin name, e.g. Yoast SEO */
				? sprintf( __( 'Fill the SEO title, meta description and focus keyword in %s', 'cormak-ai-blog-generator' ), $seo )
				: __( 'Fill SEO fields when Yoast SEO, Rank Math, SEOPress or The SEO Framework is active', 'cormak-ai-blog-generator' )
		);
		if ( 'aioseo' === Cormak_Blog_Settings::seo_plugin() ) {
			echo '<p class="description">' . esc_html__( 'All in One SEO keeps its fields in its own table; the plugin does not write them yet. The meta description is still saved with the post.', 'cormak-ai-blog-generator' ) . '</p>';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'On the site', 'cormak-ai-blog-generator' ) . '</th><td>';
		self::checkbox( 'faq_schema', $s['faq_schema'], __( 'Add FAQ structured data (schema.org FAQPage) to articles with questions', 'cormak-ai-blog-generator' ) );
		self::checkbox( 'meta_fallback', $s['meta_fallback'], __( 'Print the meta description when no SEO plugin is active', 'cormak-ai-blog-generator' ) );
		echo '</td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'cormak-ai-blog-generator' ) );
		echo '</form>';
	}

	// ─── Script data ───────────────────────────────────────────────────────

	public static function assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page detection only.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== $_GET['page'] ) {
			return;
		}
		wp_enqueue_style( 'cormak-blog', CORMAK_BLOG_URL . 'assets/admin.css', array(), CORMAK_BLOG_VERSION );
		if ( ! Cormak_Blog_Client::is_connected() || ! Cormak_Blog_Rest::can_use() ) {
			return;
		}
		$s = Cormak_Blog_Settings::get();
		wp_enqueue_script( 'cormak-blog-app', CORMAK_BLOG_URL . 'assets/app.js', array(), CORMAK_BLOG_VERSION, true );
		wp_localize_script(
			'cormak-blog-app',
			'CormakBlog',
			array(
				'rest'        => esc_url_raw( rest_url( Cormak_Blog_Rest::NS ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'pageUrl'     => self::page_url(),
				'settingsUrl' => current_user_can( 'manage_options' ) ? self::page_url( array( 'tab' => 'settings' ) ) : '',
				'defaults'    => array(
					'language'    => $s['language'],
					'words'       => (int) $s['words'],
					'style'       => $s['style'],
					'audience'    => $s['audience'],
					'about'       => $s['about'],
					'with_images' => (bool) $s['with_images'],
					'import'      => Cormak_Blog_Settings::options_for_user( Cormak_Blog_Settings::import_options( array(), $s ), get_current_user_id() ),
				),
				'languages'   => Cormak_Blog_Settings::languages(),
				'styles'      => Cormak_Blog_Settings::style_labels(),
				'statuses'    => Cormak_Blog_Settings::status_labels(),
				'postTypes'   => Cormak_Blog_Settings::post_types(),
				'authors'     => self::authors(),
				'categories'  => self::categories(),
				'seoPlugin'   => Cormak_Blog_Settings::seo_plugin_name(),
				'locale'      => str_replace( '_', '-', get_user_locale() ),
				'i18n'        => self::strings(),
			)
		);
	}

	private static function strings() {
		return array(
			'credits'         => __( 'AI credits', 'cormak-ai-blog-generator' ),
			'freeLeft'        => __( 'Free articles left', 'cormak-ai-blog-generator' ),
			'today'           => __( 'Articles today', 'cormak-ai-blog-generator' ),
			'refresh'         => __( 'Refresh', 'cormak-ai-blog-generator' ),
			'buy'             => __( 'Buy credits', 'cormak-ai-blog-generator' ),
			'step1'           => __( 'What should the articles be about?', 'cormak-ai-blog-generator' ),
			'modeTopic'       => __( 'A topic or niche', 'cormak-ai-blog-generator' ),
			'modeKeywords'    => __( 'Keywords', 'cormak-ai-blog-generator' ),
			'modeBusiness'    => __( 'My business', 'cormak-ai-blog-generator' ),
			'phTopic'         => __( 'For example: home coffee brewing for beginners — equipment, beans, mistakes', 'cormak-ai-blog-generator' ),
			'phKeywords'      => __( 'One search phrase per line, for example: best espresso machine for home', 'cormak-ai-blog-generator' ),
			'phBusiness'      => __( 'What you sell, where and for whom. Articles will help your customers and lead to your services.', 'cormak-ai-blog-generator' ),
			'count'           => __( 'Articles', 'cormak-ai-blog-generator' ),
			'length'          => __( 'Length', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of words */
			'words'           => __( '%s words', 'cormak-ai-blog-generator' ),
			'style'           => __( 'Style', 'cormak-ai-blog-generator' ),
			'language'        => __( 'Language', 'cormak-ai-blog-generator' ),
			'more'            => __( 'Audience, keywords and cover', 'cormak-ai-blog-generator' ),
			'audience'        => __( 'Audience', 'cormak-ai-blog-generator' ),
			'phAudience'      => __( 'Who reads it: beginners, parents, IT managers…', 'cormak-ai-blog-generator' ),
			'keywords'        => __( 'Must-use keywords', 'cormak-ai-blog-generator' ),
			'phKeywordsLine'  => __( 'Comma-separated', 'cormak-ai-blog-generator' ),
			'withImages'      => __( 'AI cover image for every article', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of credits */
			'imageCost'       => __( '+%s credits per cover', 'cormak-ai-blog-generator' ),
			'suggest'         => __( 'Suggest topics', 'cormak-ai-blog-generator' ),
			'suggestHint'     => __( 'Free. Topics skip what is already on your site.', 'cormak-ai-blog-generator' ),
			'ownTopics'       => __( 'I have my own topics', 'cormak-ai-blog-generator' ),
			'planning'        => __( 'Finding topics… usually 10–40 seconds.', 'cormak-ai-blog-generator' ),
			'step2'           => __( 'Topics', 'cormak-ai-blog-generator' ),
			'topicsHint'      => __( 'Edit, remove or add topics. One article is written per topic.', 'cormak-ai-blog-generator' ),
			'pasteTopics'     => __( 'One topic per line', 'cormak-ai-blog-generator' ),
			'useTopics'       => __( 'Use these topics', 'cormak-ai-blog-generator' ),
			'addTopic'        => __( 'Add a topic', 'cormak-ai-blog-generator' ),
			'remove'          => __( 'Remove', 'cormak-ai-blog-generator' ),
			'step3'           => __( 'Publishing', 'cormak-ai-blog-generator' ),
			'status'          => __( 'Finished articles', 'cormak-ai-blog-generator' ),
			'every'           => __( 'One post every', 'cormak-ai-blog-generator' ),
			'hoursFrom'       => __( 'hours, first at', 'cormak-ai-blog-generator' ),
			'postType'        => __( 'Post type', 'cormak-ai-blog-generator' ),
			'category'        => __( 'Category', 'cormak-ai-blog-generator' ),
			'aiCategory'      => __( 'Use the category the AI suggests', 'cormak-ai-blog-generator' ),
			'author'          => __( 'Author', 'cormak-ai-blog-generator' ),
			'autoImport'      => __( 'Add finished articles to WordPress automatically', 'cormak-ai-blog-generator' ),
			'tags'            => __( 'Add tags', 'cormak-ai-blog-generator' ),
			'links'           => __( 'Link to my existing posts', 'cormak-ai-blog-generator' ),
			/* translators: %s: SEO plugin name */
			'seo'             => __( 'Fill SEO fields in %s', 'cormak-ai-blog-generator' ),
			/* translators: %1$s: number of articles, %2$s: credits per article */
			'quote'           => __( '%1$s articles × %2$s credits', 'cormak-ai-blog-generator' ),
			/* translators: %1$s: number of covers, %2$s: credits per cover */
			'quoteImages'     => __( 'covers %1$s × %2$s credits', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of free articles */
			'quoteFree'       => __( '%s free', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of credits */
			'quoteTotal'      => __( 'Up to %s credits', 'cormak-ai-blog-generator' ),
			'quoteNote'       => __( 'Credits are spent only when you press the button. A failed article is refunded.', 'cormak-ai-blog-generator' ),
			/* translators: %1$s: number of articles, %2$s: number of credits */
			'generate'        => __( 'Generate %1$s articles · %2$s credits', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of credits */
			'generateOne'     => __( 'Generate 1 article · %s credits', 'cormak-ai-blog-generator' ),
			'starting'        => __( 'Adding to the queue…', 'cormak-ai-blog-generator' ),
			'notEnough'       => __( 'Not enough credits for this batch. Lower the number of articles or buy credits.', 'cormak-ai-blog-generator' ),
			'consent'         => __( 'Allow AI processing in your Cormak account settings first.', 'cormak-ai-blog-generator' ),
			'openSettings'    => __( 'Open Cormak settings', 'cormak-ai-blog-generator' ),
			'jobTitle'        => __( 'Batch', 'cormak-ai-blog-generator' ),
			/* translators: %1$s: finished articles, %2$s: all articles */
			'progress'        => __( '%1$s of %2$s ready', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of articles */
			'writing'         => __( 'writing %s', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of articles */
			'failedN'         => __( 'failed %s', 'cormak-ai-blog-generator' ),
			'autoNote'        => __( 'Finished articles are added to WordPress automatically. You can close this page — the queue keeps working in Cormak.', 'cormak-ai-blog-generator' ),
			'manualNote'      => __( 'Preview finished articles and add the ones you like to WordPress.', 'cormak-ai-blog-generator' ),
			'sQueued'         => __( 'Queued', 'cormak-ai-blog-generator' ),
			'sRunning'        => __( 'Writing', 'cormak-ai-blog-generator' ),
			'sComplete'       => __( 'Ready', 'cormak-ai-blog-generator' ),
			'sFailed'         => __( 'Failed', 'cormak-ai-blog-generator' ),
			'sCancelled'      => __( 'Cancelled', 'cormak-ai-blog-generator' ),
			'sImported'       => __( 'In WordPress', 'cormak-ai-blog-generator' ),
			'pDraft'          => __( 'Draft', 'cormak-ai-blog-generator' ),
			'pPublish'        => __( 'Published', 'cormak-ai-blog-generator' ),
			/* translators: %s: date and time */
			'pFuture'         => __( 'Scheduled for %s', 'cormak-ai-blog-generator' ),
			'pPending'        => __( 'Pending review', 'cormak-ai-blog-generator' ),
			'pTrash'          => __( 'In trash', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of words */
			'wordsN'          => __( '%s words', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of credits */
			'creditsN'        => __( '%s credits', 'cormak-ai-blog-generator' ),
			'free'            => __( 'free', 'cormak-ai-blog-generator' ),
			'preview'         => __( 'Preview', 'cormak-ai-blog-generator' ),
			'import'          => __( 'Add to WordPress', 'cormak-ai-blog-generator' ),
			/* translators: %s: number of articles */
			'importAll'       => __( 'Add all ready (%s)', 'cormak-ai-blog-generator' ),
			'importing'       => __( 'Adding…', 'cormak-ai-blog-generator' ),
			'edit'            => __( 'Edit', 'cormak-ai-blog-generator' ),
			'view'            => __( 'View', 'cormak-ai-blog-generator' ),
			'retry'           => __( 'Retry', 'cormak-ai-blog-generator' ),
			'retryFailed'     => __( 'Retry failed', 'cormak-ai-blog-generator' ),
			'cancel'          => __( 'Stop the queue', 'cormak-ai-blog-generator' ),
			'cancelConfirm'   => __( 'Stop the articles that have not started yet? Their credits are returned.', 'cormak-ai-blog-generator' ),
			'newBatch'        => __( 'New batch', 'cormak-ai-blog-generator' ),
			'close'           => __( 'Close', 'cormak-ai-blog-generator' ),
			/* translators: %s: reason */
			'imageFailed'     => __( 'No cover: %s', 'cormak-ai-blog-generator' ),
			'history'         => __( 'Batches', 'cormak-ai-blog-generator' ),
			'historyEmpty'    => __( 'No batches yet.', 'cormak-ai-blog-generator' ),
			'open'            => __( 'Open', 'cormak-ai-blog-generator' ),
			'fromHere'        => __( 'this site', 'cormak-ai-blog-generator' ),
			'fromWeb'         => __( 'Cormak app', 'cormak-ai-blog-generator' ),
			'fromPlugin'      => __( 'plugin', 'cormak-ai-blog-generator' ),
			'loadMore'        => __( 'Show older', 'cormak-ai-blog-generator' ),
			'metaTitle'       => __( 'SEO title', 'cormak-ai-blog-generator' ),
			'metaDescription' => __( 'Meta description', 'cormak-ai-blog-generator' ),
			'focusKeyword'    => __( 'Focus keyword', 'cormak-ai-blog-generator' ),
			'slug'            => __( 'Slug', 'cormak-ai-blog-generator' ),
			'tagsLabel'       => __( 'Tags', 'cormak-ai-blog-generator' ),
			'linksLabel'      => __( 'Links to your posts', 'cormak-ai-blog-generator' ),
			'loading'         => __( 'Loading…', 'cormak-ai-blog-generator' ),
			/* translators: %s: technical error code */
			'error'           => __( 'Something went wrong (%s). Try again.', 'cormak-ai-blog-generator' ),
			'errors'          => array(
				'not_connected'            => __( 'Cormak is not connected. Connect it on the Settings tab.', 'cormak-ai-blog-generator' ),
				'forbidden'                => __( 'Your WordPress role does not allow these import settings. Check the post type, author, publishing, category and tag options, or ask an administrator.', 'cormak-ai-blog-generator' ),
				'network'                  => __( 'Could not reach Cormak. Check the connection and try again.', 'cormak-ai-blog-generator' ),
				'limit_reached'            => __( 'Not enough credits. Buy credits or lower the number of articles.', 'cormak-ai-blog-generator' ),
				'generation_limit_reached' => __( 'The daily article limit of this connection is reached. Raise it in Cormak or continue tomorrow.', 'cormak-ai-blog-generator' ),
				'content_blocked'          => __( 'Cormak cannot write about this topic. Change the description or the topics.', 'cormak-ai-blog-generator' ),
				'ai_consent_required'      => __( 'Allow AI processing in your Cormak account settings first.', 'cormak-ai-blog-generator' ),
				'blog_disabled'            => __( 'The Blog Generator is paused in Cormak for maintenance. Try again later.', 'cormak-ai-blog-generator' ),
				'blog_not_available'       => __( 'Cormak does not offer the Blog Generator for plugins yet. Update the plugin or try again later.', 'cormak-ai-blog-generator' ),
				'blog_unavailable'         => __( 'Cormak is temporarily unavailable. Try again in a minute.', 'cormak-ai-blog-generator' ),
				'queue_full'               => __( 'Too many articles are already in your queue. Wait until some are finished.', 'cormak-ai-blog-generator' ),
				'topics_failed'            => __( 'Could not find topics this time. Try again or add your own topics.', 'cormak-ai-blog-generator' ),
				'rate_limit_reached'       => __( 'Too many requests. Wait a minute and try again.', 'cormak-ai-blog-generator' ),
				'quote_changed'            => __( 'The price has changed. Check the new total and press the button again.', 'cormak-ai-blog-generator' ),
				'prompt_required'          => __( 'Describe what the articles should be about.', 'cormak-ai-blog-generator' ),
				'invalid_topics'           => __( 'Add at least one topic of 3 characters or more.', 'cormak-ai-blog-generator' ),
				'duplicate_topics'         => __( 'Two topics are almost the same. Change or remove one.', 'cormak-ai-blog-generator' ),
				'insufficient_scope'       => __( 'This connection has no blog permission. Disconnect and connect again.', 'cormak-ai-blog-generator' ),
				'invalid_token'            => __( 'The connection has expired. Connect again on the Settings tab.', 'cormak-ai-blog-generator' ),
				'access_revoked'           => __( 'The connection was disconnected in Cormak. Connect again on the Settings tab.', 'cormak-ai-blog-generator' ),
				'account_unavailable'      => __( 'The Cormak account is unavailable.', 'cormak-ai-blog-generator' ),
				'account_blocked'          => __( 'Generation is blocked for this Cormak account. Contact Cormak support.', 'cormak-ai-blog-generator' ),
				'job_not_found'            => __( 'This batch is not available to this connection.', 'cormak-ai-blog-generator' ),
				'import_in_progress'       => __( 'This article is being added right now.', 'cormak-ai-blog-generator' ),
				'post_insert_failed'       => __( 'WordPress could not save the post.', 'cormak-ai-blog-generator' ),
				'article_not_ready'        => __( 'The article is not finished yet.', 'cormak-ai-blog-generator' ),
				'image_download_failed'    => __( 'the image could not be downloaded', 'cormak-ai-blog-generator' ),
				'image_save_failed'        => __( 'the media library rejected the image', 'cormak-ai-blog-generator' ),
				'text_too_short'           => __( 'The text came out too short. Retry — failed articles are refunded.', 'cormak-ai-blog-generator' ),
			),
		);
	}
}
