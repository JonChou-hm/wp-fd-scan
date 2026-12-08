<?php
/**
 * Admin screens: settings page, posts column, editor box, bulk generation.
 *
 * @package GuveShortLinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything the site owner sees inside wp-admin.
 */
class GuveSL_Admin {

	const PAGE = 'guve-short-links';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_guvesl_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_guvesl_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_post_guvesl_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_guvesl_create_one', array( __CLASS__, 'handle_create_one' ) );
		add_action( 'wp_ajax_guvesl_backfill', array( __CLASS__, 'ajax_backfill' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'admin_init', array( __CLASS__, 'columns' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GUVESL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings page URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * "Short links" menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Short links', 'guve-short-links' ),
			__( 'Short links', 'guve-short-links' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' ),
			'dashicons-admin-links',
			26
		);
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'guve-short-links' ) . '</a>' );
		return $links;
	}

	/**
	 * Copy button and bulk generation script.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		$is_ours = 'toplevel_page_' . self::PAGE === $hook;
		$is_list = $screen && in_array( $screen->base, array( 'edit', 'post' ), true ) && in_array( $screen->post_type, GuveSL_Links::post_types(), true );

		if ( ! $is_ours && ! $is_list ) {
			return;
		}

		wp_enqueue_style( 'guvesl-admin', GUVESL_URL . 'assets/admin.css', array(), GUVESL_VERSION );
		wp_enqueue_script( 'guvesl-admin', GUVESL_URL . 'assets/admin.js', array(), GUVESL_VERSION, true );
		wp_localize_script(
			'guvesl-admin',
			'guvesl',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'guvesl_backfill' ),
				'copied'  => __( 'Copied!', 'guve-short-links' ),
				/* translators: 1: links created so far, 2: errors so far. */
				'progress' => __( 'Working… links created: %1$d. Errors: %2$d.', 'guve-short-links' ),
				/* translators: 1: links created, 2: errors. */
				'done'     => __( 'Done. Links created: %1$d. Errors: %2$d.', 'guve-short-links' ),
			)
		);
	}

	/**
	 * Settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$key       = (string) get_option( 'guvesl_api_key', '' );
		$account   = (string) get_option( 'guvesl_account_name', '' );
		$settings  = GuveSL_Links::settings();
		$connected = '' !== $key;
		?>
		<div class="wrap guvesl-wrap">
			<h1><?php esc_html_e( 'Short links', 'guve-short-links' ); ?></h1>
			<p class="guvesl-lead"><?php esc_html_e( 'Every post you publish gets a short link on your own domain at Guve. The link shows up in the posts list, in the editor and wherever WordPress uses the shortlink.', 'guve-short-links' ); ?></p>

			<?php if ( ! $connected ) : ?>
				<div class="guvesl-card">
					<h2><?php esc_html_e( '1. Connect your Guve account', 'guve-short-links' ); ?></h2>
					<p><?php esc_html_e( 'Copy your API key from your Guve account and paste it below. The key stays only on this site.', 'guve-short-links' ); ?></p>
					<p><a class="button" href="https://guve.io/account-api" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get my API key at Guve', 'guve-short-links' ); ?></a></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="guvesl_connect" />
						<?php wp_nonce_field( 'guvesl_connect' ); ?>
						<label for="guvesl_api_key" class="screen-reader-text"><?php esc_html_e( 'API key', 'guve-short-links' ); ?></label>
						<input type="password" id="guvesl_api_key" name="guvesl_api_key" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'API key', 'guve-short-links' ); ?>" required />
						<?php submit_button( __( 'Connect', 'guve-short-links' ), 'primary', 'submit', false ); ?>
					</form>
					<p class="description"><?php esc_html_e( "Don't have an account yet?", 'guve-short-links' ); ?> <a href="https://guve.io/register" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create one at Guve', 'guve-short-links' ); ?></a></p>
				</div>
				<?php
				echo '</div>';
				return;
			endif;

			$domains = ( new GuveSL_API() )->get_domains();
			?>
			<div class="guvesl-card">
				<h2><?php esc_html_e( 'Guve account', 'guve-short-links' ); ?></h2>
				<p>
					<?php
					/* translators: %s: Guve account name. */
					echo esc_html( sprintf( __( 'Connected as %s.', 'guve-short-links' ), $account ? $account : '—' ) );
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="guvesl_disconnect" />
					<?php wp_nonce_field( 'guvesl_disconnect' ); ?>
					<?php submit_button( __( 'Disconnect', 'guve-short-links' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<div class="guvesl-card">
				<h2><?php esc_html_e( '2. Settings', 'guve-short-links' ); ?></h2>
				<?php if ( is_wp_error( $domains ) ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( $domains->get_error_message() ); ?></p></div>
				<?php elseif ( empty( $domains ) ) : ?>
					<div class="notice notice-warning inline"><p>
						<?php esc_html_e( 'Your Guve account has no active domain yet. Short links use your own domain: add it at Guve and wait for it to be approved, then come back here.', 'guve-short-links' ); ?>
						<a href="https://guve.io/domains" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Add a domain at Guve', 'guve-short-links' ); ?></a>
					</p></div>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="guvesl_save" />
						<?php wp_nonce_field( 'guvesl_save' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="guvesl_domain"><?php esc_html_e( 'Domain', 'guve-short-links' ); ?></label></th>
								<td>
									<select id="guvesl_domain" name="domain_id">
										<?php foreach ( $domains as $domain ) : ?>
											<option value="<?php echo esc_attr( $domain['id'] ); ?>" <?php selected( '' !== $settings['domain_url'] && (int) $settings['domain_id'] === $domain['id'] ); ?>><?php echo esc_html( $domain['host'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Domains come straight from your Guve account.', 'guve-short-links' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Link name', 'guve-short-links' ); ?></th>
								<td>
									<fieldset>
										<label><input type="radio" name="alias" value="random" <?php checked( $settings['alias'], 'random' ); ?> /> <?php esc_html_e( 'Short and random (example: yourdomain.com/k3x9a)', 'guve-short-links' ); ?></label><br />
										<label><input type="radio" name="alias" value="slug" <?php checked( $settings['alias'], 'slug' ); ?> /> <?php esc_html_e( 'From the post title (example: yourdomain.com/my-post-title)', 'guve-short-links' ); ?></label>
									</fieldset>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Content types', 'guve-short-links' ); ?></th>
								<td>
									<fieldset>
										<?php
										foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
											if ( 'attachment' === $type->name ) {
												continue;
											}
											printf(
												'<label><input type="checkbox" name="post_types[]" value="%1$s" %2$s /> %3$s</label><br />',
												esc_attr( $type->name ),
												checked( in_array( $type->name, (array) $settings['post_types'], true ), true, false ),
												esc_html( $type->labels->name )
											);
										}
										?>
									</fieldset>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Automatic', 'guve-short-links' ); ?></th>
								<td><label><input type="checkbox" name="auto_create" value="1" <?php checked( ! empty( $settings['auto_create'] ) ); ?> /> <?php esc_html_e( 'Create the short link as soon as content is published', 'guve-short-links' ); ?></label></td>
							</tr>
						</table>
						<?php submit_button( __( 'Save settings', 'guve-short-links' ) ); ?>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( GuveSL_Links::is_ready() ) : ?>
				<div class="guvesl-card">
					<h2><?php esc_html_e( '3. Content published before', 'guve-short-links' ); ?></h2>
					<?php $missing = self::missing_count(); ?>
					<p>
						<?php
						/* translators: %d: number of published items without a short link. */
						echo esc_html( sprintf( _n( '%d published item has no short link yet.', '%d published items have no short link yet.', $missing, 'guve-short-links' ), $missing ) );
						?>
					</p>
					<?php if ( $missing > 0 ) : ?>
						<p><button type="button" class="button button-primary" id="guvesl-backfill"><?php esc_html_e( 'Create the missing links', 'guve-short-links' ); ?></button></p>
						<p id="guvesl-backfill-status" aria-live="polite"></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Published items without a short link.
	 *
	 * @param int $limit 0 for a count, otherwise return up to $limit ids.
	 * @return int|int[]
	 */
	private static function missing( $limit = 0 ) {
		$types = GuveSL_Links::post_types();
		if ( empty( $types ) ) {
			return $limit ? array() : 0;
		}

		$query = new WP_Query(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => $limit ? $limit : 1,
				'no_found_rows'          => $limit ? true : false,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- runs only on demand in the admin.
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'     => GuveSL_Links::META_URL,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => GuveSL_Links::META_ERROR,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		return $limit ? array_map( 'intval', $query->posts ) : (int) $query->found_posts;
	}

	/**
	 * Count of published items without a short link (ignores the ones that already failed).
	 *
	 * @return int
	 */
	private static function missing_count() {
		return (int) self::missing( 0 );
	}

	/**
	 * Creates links for older content, a few per call.
	 */
	public static function ajax_backfill() {
		check_ajax_referer( 'guvesl_backfill', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'guve-short-links' ) ), 403 );
		}

		$created = 0;
		$errors  = 0;
		$message = '';

		foreach ( self::missing( 10 ) as $post_id ) {
			$result = GuveSL_Links::create( $post_id );
			if ( is_wp_error( $result ) ) {
				++$errors;
				$message = $result->get_error_message();
			} else {
				++$created;
			}
		}

		wp_send_json_success(
			array(
				'created' => $created,
				'errors'  => $errors,
				'message' => $message,
				'left'    => self::missing_count(),
			)
		);
	}

	/**
	 * Saves the API key after checking it with Guve.
	 */
	public static function handle_connect() {
		check_admin_referer( 'guvesl_connect' );
		self::guard();

		$key = isset( $_POST['guvesl_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['guvesl_api_key'] ) ) : '';
		$key = preg_replace( '/[^A-Za-z0-9]/', '', $key );

		if ( '' === $key ) {
			self::back( 'empty_key' );
		}

		$user = ( new GuveSL_API( $key ) )->get_user();
		if ( is_wp_error( $user ) ) {
			set_transient( 'guvesl_error_' . get_current_user_id(), $user->get_error_message(), 60 );
			self::back( 'connect_failed' );
		}

		update_option( 'guvesl_api_key', $key, false );
		update_option( 'guvesl_account_name', sanitize_text_field( isset( $user['name'] ) ? $user['name'] : '' ), false );

		/* Pick the first domain right away when there is only one. */
		$domains = ( new GuveSL_API( $key ) )->get_domains();
		if ( ! is_wp_error( $domains ) && 1 === count( $domains ) ) {
			$settings               = GuveSL_Links::settings();
			$settings['domain_id']  = $domains[0]['id'];
			$settings['domain_url'] = esc_url_raw( $domains[0]['url'] );
			update_option( 'guvesl_settings', $settings, false );
		}

		self::back( 'connected' );
	}

	/**
	 * Forgets the API key.
	 */
	public static function handle_disconnect() {
		check_admin_referer( 'guvesl_disconnect' );
		self::guard();
		delete_option( 'guvesl_api_key' );
		delete_option( 'guvesl_account_name' );
		self::back( 'disconnected' );
	}

	/**
	 * Saves domain, link name and content types.
	 */
	public static function handle_save() {
		check_admin_referer( 'guvesl_save' );
		self::guard();

		$settings  = GuveSL_Links::settings();
		$domain_id = isset( $_POST['domain_id'] ) ? absint( $_POST['domain_id'] ) : 0;
		$domains   = ( new GuveSL_API() )->get_domains();

		if ( is_wp_error( $domains ) ) {
			set_transient( 'guvesl_error_' . get_current_user_id(), $domains->get_error_message(), 60 );
			self::back( 'save_failed' );
		}

		foreach ( $domains as $domain ) {
			if ( $domain['id'] === $domain_id ) {
				$settings['domain_id']  = $domain_id;
				$settings['domain_url'] = esc_url_raw( $domain['url'] );
			}
		}

		$alias             = isset( $_POST['alias'] ) ? sanitize_key( wp_unslash( $_POST['alias'] ) ) : 'random';
		$settings['alias'] = in_array( $alias, array( 'random', 'slug' ), true ) ? $alias : 'random';

		$types                  = isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array();
		$settings['post_types'] = array_values( array_filter( $types, 'post_type_exists' ) );

		$settings['auto_create'] = empty( $_POST['auto_create'] ) ? 0 : 1;

		update_option( 'guvesl_settings', $settings, false );
		self::back( 'saved' );
	}

	/**
	 * "Create short link" for a single post (posts list and editor box).
	 */
	public static function handle_create_one() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		check_admin_referer( 'guvesl_create_one_' . $post_id );

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'guve-short-links' ) );
		}

		delete_post_meta( $post_id, GuveSL_Links::META_ERROR );
		$result = GuveSL_Links::create( $post_id );

		if ( is_wp_error( $result ) ) {
			set_transient( 'guvesl_error_' . get_current_user_id(), $result->get_error_message(), 60 );
		}

		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'edit.php' ) );
		exit;
	}

	/**
	 * Capability check for the settings forms (the nonce is checked by each handler).
	 */
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'guve-short-links' ) );
		}
	}

	/**
	 * Back to the settings page with a message.
	 *
	 * @param string $message Message code.
	 */
	private static function back( $message ) {
		wp_safe_redirect( self::page_url( array( 'guvesl' => $message ) ) );
		exit;
	}

	/**
	 * Messages after actions, and a reminder while the site is not connected.
	 */
	public static function notices() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$error = get_transient( 'guvesl_error_' . get_current_user_id() );
		if ( $error ) {
			delete_transient( 'guvesl_error_' . get_current_user_id() );
			echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html__( 'Short links:', 'guve-short-links' ) . '</strong> ' . esc_html( $error ) . '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		$code     = isset( $_GET['guvesl'] ) ? sanitize_key( wp_unslash( $_GET['guvesl'] ) ) : '';
		$messages = array(
			'connected'    => __( 'Connected to Guve.', 'guve-short-links' ),
			'disconnected' => __( 'Disconnected from Guve.', 'guve-short-links' ),
			'saved'        => __( 'Settings saved.', 'guve-short-links' ),
			'empty_key'    => __( 'Paste your API key.', 'guve-short-links' ),
		);

		if ( isset( $messages[ $code ] ) ) {
			$type = 'empty_key' === $code ? 'error' : 'success';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $messages[ $code ] ) . '</p></div>';
		}

		$screen = get_current_screen();
		if ( current_user_can( 'manage_options' ) && ! GuveSL_Links::is_ready() && $screen && in_array( $screen->base, array( 'dashboard', 'plugins', 'edit' ), true ) ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Short links: connect this site to your Guve account to create short links automatically.', 'guve-short-links' ) . ' <a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Connect now', 'guve-short-links' ) . '</a></p></div>';
		}
	}

	/**
	 * "Short link" column in the lists of each enabled content type.
	 */
	public static function columns() {
		foreach ( GuveSL_Links::post_types() as $type ) {
			add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'add_column' ) );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'date' === $key ) {
				$new['guvesl_short_url'] = __( 'Short link', 'guve-short-links' );
			}
		}
		if ( ! isset( $new['guvesl_short_url'] ) ) {
			$new['guvesl_short_url'] = __( 'Short link', 'guve-short-links' );
		}
		return $new;
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id Post id.
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'guvesl_short_url' !== $column ) {
			return;
		}
		self::render_link( $post_id, false );
	}

	/**
	 * Box in the editor sidebar.
	 */
	public static function meta_box() {
		foreach ( GuveSL_Links::post_types() as $type ) {
			add_meta_box(
				'guvesl_box',
				__( 'Short link', 'guve-short-links' ),
				array( __CLASS__, 'render_box' ),
				$type,
				'side',
				'high'
			);
		}
	}

	/**
	 * @param WP_Post $post Post.
	 */
	public static function render_box( $post ) {
		self::render_link( $post->ID, true );
	}

	/**
	 * Link with copy button, or the reason it is missing.
	 *
	 * @param int  $post_id Post id.
	 * @param bool $box     Editor box (bigger).
	 */
	private static function render_link( $post_id, $box ) {
		$short_url = GuveSL_Links::get( $post_id );

		if ( '' !== $short_url ) {
			printf(
				'<span class="guvesl-link%1$s"><a href="%2$s" target="_blank" rel="noopener noreferrer">%3$s</a> <button type="button" class="button-link guvesl-copy" data-url="%2$s">%4$s</button></span>',
				$box ? ' guvesl-link-box' : '',
				esc_url( $short_url ),
				esc_html( preg_replace( '#^https?://#', '', $short_url ) ),
				esc_html__( 'Copy', 'guve-short-links' )
			);
			return;
		}

		if ( 'publish' !== get_post_status( $post_id ) ) {
			echo $box ? '<p>' . esc_html__( 'The short link is created when you publish.', 'guve-short-links' ) . '</p>' : '—';
			return;
		}

		$error = (string) get_post_meta( $post_id, GuveSL_Links::META_ERROR, true );
		if ( '' !== $error ) {
			echo '<span class="guvesl-error" title="' . esc_attr( $error ) . '">' . esc_html__( 'Not created', 'guve-short-links' ) . '</span> ';
		}

		if ( GuveSL_Links::is_ready() && current_user_can( 'edit_post', $post_id ) ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'guvesl_create_one',
						'post'   => $post_id,
					),
					admin_url( 'admin-post.php' )
				),
				'guvesl_create_one_' . $post_id
			);
			echo '<a href="' . esc_url( $url ) . '">' . ( '' !== $error ? esc_html__( 'Try again', 'guve-short-links' ) : esc_html__( 'Create short link', 'guve-short-links' ) ) . '</a>';
		} else {
			echo '—';
		}
	}
}
