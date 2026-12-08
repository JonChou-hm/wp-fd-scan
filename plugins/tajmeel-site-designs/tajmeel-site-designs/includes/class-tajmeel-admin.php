<?php
/**
 * Admin screen: choose a design, preview it privately, use it, return to the old look, site check.
 *
 * Every change is a POST to admin-post.php with a nonce and the manage_options capability.
 * Links (admin bar, preview) never change anything: at most they open a confirm box here.
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Tajmeel_Admin {

	/** Screen slug. */
	const PAGE = 'tajmeel';

	/** Brand colour (provisional until brand and design stage). */
	const BRAND = '#2A1B4A';

	/** Hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_colour' ) );
		add_action( 'admin_post_tajmeel_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_tajmeel_undo', array( __CLASS__, 'handle_undo' ) );
		add_action( 'admin_post_tajmeel_options', array( __CLASS__, 'handle_options' ) );
		add_action( 'admin_notices', array( __CLASS__, 'paused_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'missing_notice' ) );
	}

	/** Menu: own top item. */
	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 2a8 8 0 0 0 0 16c1.1 0 1.7-.8 1.7-1.6 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.9.7-1.6 1.6-1.6h1.9A3.6 3.6 0 0 0 18 9.1C18 5.2 14.4 2 10 2zM5.5 10a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6zm2.4-3.3a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6zm4.2 0a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6zm2.4 3.3a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6z"/></svg>'
		);
		add_menu_page(
			__( 'Tajmeel', 'tajmeel-site-designs' ),
			__( 'Tajmeel', 'tajmeel-site-designs' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' ),
			$icon,
			59
		);
	}

	/**
	 * Styles on this plugin's screen only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'tajmeel-admin', TAJMEEL_URL . 'assets/css/admin.css', array(), TAJMEEL_VERSION );
	}

	/** The plugin's own menu block in its brand colour, on every admin colour scheme (Admin look rule). */
	public static function menu_colour() {
		$id  = '#toplevel_page_' . self::PAGE;
		$css = $id . ',' . $id . ' > a,' . $id . ' .wp-submenu{background:' . self::BRAND . '}'
			. $id . ' > a,' . $id . ' > a .wp-menu-name,' . $id . ' > a div.wp-menu-image:before{color:#fff}'
			. $id . '.current > a,' . $id . ' > a:hover,' . $id . '.wp-has-current-submenu > a{background:#3D2766;color:#fff}';
		wp_register_style( 'tajmeel-menu', false, array(), TAJMEEL_VERSION );
		wp_enqueue_style( 'tajmeel-menu' );
		wp_add_inline_style( 'tajmeel-menu', $css );
	}

	/** Notice when the chosen design is not installed any more (for example an add-on was turned off). */
	public static function missing_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::notice_screen() ) {
			return;
		}
		$s = Tajmeel_Settings::get();
		if ( '' === $s['design'] || Tajmeel_Registry::get( $s['design'] ) ) {
			return;
		}
		/* translators: %s: design slug. */
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'Tajmeel: the design "%s" is not installed any more (maybe its add-on was turned off), so your site shows its own look.', 'tajmeel-site-designs' ), $s['design'] ) ) . '</p></div>';
	}

	/**
	 * Warnings show only on this plugin's screens and on the Plugins screen.
	 *
	 * @return bool
	 */
	private static function notice_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return Tajmeel_Help::own_screen() || ( $screen && 'plugins' === $screen->id );
	}

	/** Notice when the plugin is paused (this plugin's screens and the Plugins screen only). */
	public static function paused_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::notice_screen() ) {
			return;
		}
		$why = Tajmeel_Front::paused();
		if ( 'baytroots' === $why ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Tajmeel is paused: Baytroots Pro designs are active on this site, and both use the same design classes. Turn one of them off.', 'tajmeel-site-designs' ) . '</p></div>';
		} elseif ( 'constant' === $why ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Tajmeel is switched off by the emergency switch in wp-config.php (TAJMEEL_DISABLE). Your site shows its own look.', 'tajmeel-site-designs' ) . '</p></div>';
		}
	}

	/**
	 * Refuse unless the person manages the site and the nonce is right.
	 *
	 * @param string $action Nonce action.
	 */
	private static function check( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change the site design.', 'tajmeel-site-designs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the screen with a message key.
	 *
	 * @param string $msg Message key.
	 */
	private static function back( $msg ) {
		// From the setup wizard: go on to its quick check step. The value only picks the page to return to.
		$from = isset( $_POST['tajmeel_from'] ) ? sanitize_key( wp_unslash( $_POST['tajmeel_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in self::check() before every back().
		if ( 'setup' === $from && in_array( $msg, array( 'applied', 'restored' ), true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . Tajmeel_Help::SETUP . '&step=3' ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'tajmeel_msg', $msg, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}

	/** After a change: clear caches and remember which ones were asked, for the message. */
	private static function after_change() {
		set_transient( 'tajmeel_purged_' . get_current_user_id(), Tajmeel_Cache::purge(), 120 );
	}

	/** Use a design, or "off" = return to my old look. */
	public static function handle_apply() {
		self::check( 'tajmeel_apply' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked in self::check() above.
		$design = isset( $_POST['design'] ) ? sanitize_key( wp_unslash( $_POST['design'] ) ) : '';
		$tone   = isset( $_POST['tone'] ) ? sanitize_key( wp_unslash( $_POST['tone'] ) ) : 'pack';
		// phpcs:enable
		$tone = in_array( $tone, array( 'pack', 'light', 'dark' ), true ) ? $tone : 'pack';
		if ( 'off' === $design ) {
			$ok = Tajmeel_Settings::apply( '', 'pack' );
			if ( $ok ) {
				self::after_change();
			}
			self::back( $ok ? 'restored' : 'error' );
		}
		if ( ! Tajmeel_Registry::get( $design ) ) {
			self::back( 'error' );
		}
		$ok = Tajmeel_Settings::apply( $design, $tone );
		if ( $ok ) {
			self::after_change();
		}
		self::back( $ok ? 'applied' : 'error' );
	}

	/** Go back one step. */
	public static function handle_undo() {
		self::check( 'tajmeel_undo' );
		$ok = Tajmeel_Settings::undo();
		if ( $ok ) {
			self::after_change();
		}
		self::back( $ok ? 'undone' : 'nothing' );
	}

	/** Other options. */
	public static function handle_options() {
		self::check( 'tajmeel_options' );
		Tajmeel_Settings::set_delete_on_uninstall( ! empty( $_POST['delete_on_uninstall'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in self::check() above.
		self::back( 'saved' );
	}

	/**
	 * Name of a stored look.
	 *
	 * @param string $design Slug or ''.
	 * @param string $tone   pack|light|dark.
	 * @return string
	 */
	private static function look_name( $design, $tone ) {
		if ( '' === $design ) {
			return __( 'Your own look (no design)', 'tajmeel-site-designs' );
		}
		$pack = Tajmeel_Registry::get( $design );
		$name = $pack ? Tajmeel_Registry::text( $pack['name'] ) : $design;
		if ( 'pack' === $tone ) {
			return $name;
		}
		/* translators: 1: design name, 2: Light or Dark. */
		return sprintf( __( '%1$s (%2$s)', 'tajmeel-site-designs' ), $name, Tajmeel_Front::tone_label( $tone ) );
	}

	/**
	 * A private preview address on the home page.
	 *
	 * @param string $slug Slug or off.
	 * @param string $tone light|dark|''.
	 * @return string
	 */
	public static function preview_url( $slug, $tone = '' ) {
		$args = array( Tajmeel_Front::PREVIEW => $slug );
		if ( '' !== $tone ) {
			$args[ Tajmeel_Front::TONE ] = $tone;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Tone choices.
	 *
	 * @param string $name     Field id suffix.
	 * @param string $selected Selected tone.
	 * @return void Prints escaped HTML.
	 */
	private static function print_tone_select( $name, $selected ) {
		$opts = array(
			'pack'  => __( "The design's own tone", 'tajmeel-site-designs' ),
			'light' => __( 'Light', 'tajmeel-site-designs' ),
			'dark'  => __( 'Dark', 'tajmeel-site-designs' ),
		);
		$id   = 'tajmeel-tone-' . $name;
		echo '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html__( 'Tone', 'tajmeel-site-designs' ) . '</label><select name="tone" id="' . esc_attr( $id ) . '">';
		foreach ( $opts as $v => $label ) {
			echo '<option value="' . esc_attr( $v ) . '"';
			selected( $selected, $v );
			echo '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/** The screen. */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Tajmeel_Settings::get();
		$packs = Tajmeel_Registry::packs();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: message keys and the confirm box; nothing is changed by a GET.
		$msg     = isset( $_GET['tajmeel_msg'] ) ? sanitize_key( wp_unslash( $_GET['tajmeel_msg'] ) ) : '';
		$confirm = isset( $_GET['confirm'] ) ? sanitize_key( wp_unslash( $_GET['confirm'] ) ) : '';
		$c_tone  = isset( $_GET['tone'] ) ? sanitize_key( wp_unslash( $_GET['tone'] ) ) : 'pack';
		// phpcs:enable
		$c_tone = in_array( $c_tone, array( 'pack', 'light', 'dark' ), true ) ? $c_tone : 'pack';
		$post   = admin_url( 'admin-post.php' );
		?>
		<div class="wrap tajmeel-wrap">
			<?php Tajmeel_Help::header(); ?>
			<?php
			self::messages( $msg );
			if ( '' !== $confirm && ( 'off' === $confirm || isset( $packs[ $confirm ] ) ) ) {
				self::confirm_box( $confirm, $c_tone, $s, $post );
			}
			?>

			<section class="tajmeel-box tajmeel-box-main" aria-labelledby="tajmeel-h-main">
				<h2 id="tajmeel-h-main"><?php esc_html_e( 'Choose a design', 'tajmeel-site-designs' ); ?></h2>
				<p class="tajmeel-now">
					<?php
					/* translators: %s: name of the look the site shows now. */
					echo esc_html( sprintf( __( 'Your site shows now: %s', 'tajmeel-site-designs' ), self::look_name( $s['design'], $s['tone'] ) ) );
					?>
				</p>
				<p><?php esc_html_e( 'Preview opens your home page in a new tab. Only you see a preview, and it saves nothing.', 'tajmeel-site-designs' ); ?></p>
				<div class="tajmeel-cards">
					<?php foreach ( $packs as $slug => $pack ) : ?>
						<?php
						$name   = Tajmeel_Registry::text( $pack['name'] );
						$is_now = $slug === $s['design'];
						?>
						<div class="tajmeel-card<?php echo esc_attr( $is_now ? ' is-current' : '' ); ?>">
							<?php if ( '' !== $pack['preview'] ) : ?>
								<img src="<?php echo esc_url( Tajmeel_Registry::url( $pack, $pack['preview'] ) ); ?>" alt="" loading="lazy" />
							<?php endif; ?>
							<h3><?php echo esc_html( $name ); ?></h3>
							<?php if ( $is_now ) : ?>
								<p class="tajmeel-current"><?php esc_html_e( 'In use now', 'tajmeel-site-designs' ); ?></p>
							<?php endif; ?>
							<p class="tajmeel-tagline"><?php echo esc_html( Tajmeel_Registry::text( $pack['tagline'] ) ); ?></p>
							<p class="tajmeel-previews">
								<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( self::preview_url( $slug, 'light' ) ); ?>">
									<?php esc_html_e( 'Preview light', 'tajmeel-site-designs' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span>
								</a>
								<?php if ( isset( $pack['palette']['dark'] ) ) : ?>
									<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( self::preview_url( $slug, 'dark' ) ); ?>">
										<?php esc_html_e( 'Preview dark', 'tajmeel-site-designs' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span>
									</a>
								<?php endif; ?>
							</p>
							<form method="post" action="<?php echo esc_url( $post ); ?>" class="tajmeel-use">
								<input type="hidden" name="action" value="tajmeel_apply" />
								<input type="hidden" name="design" value="<?php echo esc_attr( $slug ); ?>" />
								<?php wp_nonce_field( 'tajmeel_apply' ); ?>
								<?php self::print_tone_select( $slug, $is_now ? $s['tone'] : 'pack' ); ?>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Use this look', 'tajmeel-site-designs' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></button>
							</form>
						</div>
					<?php endforeach; ?>
					<?php if ( ! $packs ) : ?>
						<p><?php esc_html_e( 'No designs were found.', 'tajmeel-site-designs' ); ?></p>
					<?php endif; ?>
				</div>
				<p class="tajmeel-more"><?php esc_html_e( 'More designs are sold as add-ons. Each add-on is a small plugin that adds its design here.', 'tajmeel-site-designs' ); ?>
					<a href="<?php echo esc_url( 'https://innovationia.ca/tajmeel/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get more designs', 'tajmeel-site-designs' ); ?></a></p>
			</section>

			<section class="tajmeel-box tajmeel-box-safety" aria-labelledby="tajmeel-h-safety">
				<h2 id="tajmeel-h-safety"><?php esc_html_e( 'Return to my old look', 'tajmeel-site-designs' ); ?></h2>
				<p><?php esc_html_e( 'This plugin never changes your pages, menus or theme settings. Returning to your old look simply stops the design.', 'tajmeel-site-designs' ); ?></p>
				<div class="tajmeel-row">
					<form method="post" action="<?php echo esc_url( $post ); ?>">
						<input type="hidden" name="action" value="tajmeel_apply" />
						<input type="hidden" name="design" value="off" />
						<?php wp_nonce_field( 'tajmeel_apply' ); ?>
						<button type="submit" class="button button-primary" <?php disabled( '', $s['design'] ); ?>><?php esc_html_e( 'Return to my old look', 'tajmeel-site-designs' ); ?></button>
					</form>
					<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( self::preview_url( 'off' ) ); ?>"><?php esc_html_e( 'Preview my old look', 'tajmeel-site-designs' ); ?></a>
					<?php if ( $s['history'] ) : ?>
						<form method="post" action="<?php echo esc_url( $post ); ?>">
							<input type="hidden" name="action" value="tajmeel_undo" />
							<?php wp_nonce_field( 'tajmeel_undo' ); ?>
							<button type="submit" class="button">
								<?php
								/* translators: %s: name of the previous look. */
								echo esc_html( sprintf( __( 'Go back one step (to: %s)', 'tajmeel-site-designs' ), self::look_name( $s['history'][0]['design'], $s['history'][0]['tone'] ) ) );
								?>
							</button>
						</form>
					<?php endif; ?>
				</div>
				<?php if ( $s['history'] ) : ?>
					<h3><?php esc_html_e( 'Last looks', 'tajmeel-site-designs' ); ?></h3>
					<ol class="tajmeel-history">
						<?php foreach ( $s['history'] as $h ) : ?>
							<li>
								<?php
								/* translators: 1: look name, 2: date and time it was replaced. */
								echo esc_html( sprintf( __( '%1$s, until %2$s', 'tajmeel-site-designs' ), self::look_name( $h['design'], $h['tone'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $h['time'] ) ) );
								?>
							</li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
				<h3><?php esc_html_e( 'If your site cannot be used', 'tajmeel-site-designs' ); ?></h3>
				<p><?php esc_html_e( 'Add this line to wp-config.php, above the line that says "That\'s all, stop editing". Your site then shows its own look until you remove the line.', 'tajmeel-site-designs' ); ?></p>
				<p><code>define( 'TAJMEEL_DISABLE', true );</code></p>
			</section>

			<section class="tajmeel-box tajmeel-box-advanced" aria-labelledby="tajmeel-h-check">
				<h2 id="tajmeel-h-check"><?php esc_html_e( 'Site check', 'tajmeel-site-designs' ); ?></h2>
				<?php self::site_check(); ?>
				<h3><?php esc_html_e( 'When the plugin is deleted', 'tajmeel-site-designs' ); ?></h3>
				<form method="post" action="<?php echo esc_url( $post ); ?>">
					<input type="hidden" name="action" value="tajmeel_options" />
					<?php wp_nonce_field( 'tajmeel_options' ); ?>
					<label><input type="checkbox" name="delete_on_uninstall" value="1" <?php checked( $s['delete_on_uninstall'] ); ?> /> <?php esc_html_e( 'Also delete this plugin\'s settings', 'tajmeel-site-designs' ); ?></label>
					<p><button type="submit" class="button"><?php esc_html_e( 'Save', 'tajmeel-site-designs' ); ?></button></p>
				</form>
			</section>
		</div>
		<?php
	}

	/**
	 * Messages after a change.
	 *
	 * @param string $msg Key.
	 */
	private static function messages( $msg ) {
		$texts = array(
			'applied'  => __( 'Done. Your site now shows the new look.', 'tajmeel-site-designs' ),
			'restored' => __( 'Done. Your site shows its old look again.', 'tajmeel-site-designs' ),
			'undone'   => __( 'Done. Your site went back one step.', 'tajmeel-site-designs' ),
			'saved'    => __( 'Saved.', 'tajmeel-site-designs' ),
			'nothing'  => __( 'There is no earlier look to go back to.', 'tajmeel-site-designs' ),
			'error'    => __( 'Nothing was changed. Please try again.', 'tajmeel-site-designs' ),
		);
		if ( ! isset( $texts[ $msg ] ) ) {
			return;
		}
		$class = 'error' === $msg || 'nothing' === $msg ? 'notice-warning' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( $texts[ $msg ] ) . '</p>';
		$key    = 'tajmeel_purged_' . get_current_user_id();
		$purged = get_transient( $key );
		if ( in_array( $msg, array( 'applied', 'restored', 'undone' ), true ) ) {
			delete_transient( $key );
			if ( is_array( $purged ) && $purged ) {
				/* translators: %s: list of cache tools. */
				echo '<p>' . esc_html( sprintf( __( 'We asked these caches to clear: %s.', 'tajmeel-site-designs' ), implode( ', ', array_map( 'sanitize_text_field', $purged ) ) ) ) . '</p>';
				echo '<p>' . esc_html__( 'If your host or Cloudflare also keeps a copy of your pages, clear it too.', 'tajmeel-site-designs' ) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'If your site or your host uses a page cache, please clear it so every visitor sees the change.', 'tajmeel-site-designs' ) . '</p>';
			}
			self::cache_help();
		}
		echo '</div>';
	}

	/**
	 * Confirm box for links from the admin bar (a link never changes anything by itself).
	 *
	 * @param string $confirm Slug or off.
	 * @param string $tone    Tone.
	 * @param array  $s       Settings.
	 * @param string $post    admin-post address.
	 */
	private static function confirm_box( $confirm, $tone, array $s, $post ) {
		$name = 'off' === $confirm ? self::look_name( '', 'pack' ) : self::look_name( $confirm, $tone );
		?>
		<section class="tajmeel-box tajmeel-box-safety tajmeel-confirm" aria-labelledby="tajmeel-h-confirm">
			<h2 id="tajmeel-h-confirm"><?php esc_html_e( 'Please confirm', 'tajmeel-site-designs' ); ?></h2>
			<p>
				<?php
				/* translators: 1: look the site shows now, 2: new look. */
				echo esc_html( sprintf( __( 'Change your site from "%1$s" to "%2$s"? Every visitor will see it.', 'tajmeel-site-designs' ), self::look_name( $s['design'], $s['tone'] ), $name ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( $post ); ?>">
				<input type="hidden" name="action" value="tajmeel_apply" />
				<input type="hidden" name="design" value="<?php echo esc_attr( $confirm ); ?>" />
				<input type="hidden" name="tone" value="<?php echo esc_attr( $tone ); ?>" />
				<?php wp_nonce_field( 'tajmeel_apply' ); ?>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Yes, change it', 'tajmeel-site-designs' ); ?></button>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>"><?php esc_html_e( 'Cancel', 'tajmeel-site-designs' ); ?></a>
			</form>
		</section>
		<?php
	}

	/**
	 * "How do I clear the cache?": short steps, opened with one click. The cache plugins found on this site come first.
	 */
	private static function cache_help() {
		$steps = array(
			'LiteSpeed Cache'            => __( 'LiteSpeed Cache: in the black bar at the top of the screen, point at the LiteSpeed icon and click "Purge All".', 'tajmeel-site-designs' ),
			'WP Rocket'                  => __( 'WP Rocket: in the black bar at the top, point at "WP Rocket" and click "Clear cache" (or "Clear and preload cache").', 'tajmeel-site-designs' ),
			'W3 Total Cache'             => __( 'W3 Total Cache: in the black bar at the top, point at "Performance" and click "Purge All Caches".', 'tajmeel-site-designs' ),
			'WP Super Cache'             => __( 'WP Super Cache: in the black bar at the top, click "Delete Cache".', 'tajmeel-site-designs' ),
			'SiteGround Speed Optimizer' => __( 'SiteGround Speed Optimizer: in the black bar at the top, click "Purge SG Cache".', 'tajmeel-site-designs' ),
			'WP Fastest Cache'           => __( 'WP Fastest Cache: in the black bar at the top, point at "WP Fastest Cache" and click "Delete Cache".', 'tajmeel-site-designs' ),
		);
		$found = array_intersect_key( $steps, array_flip( Tajmeel_Cache::detected() ) );
		echo '<details class="tajmeel-howto"><summary>' . esc_html__( 'How do I clear the cache?', 'tajmeel-site-designs' ) . '</summary><ol>';
		foreach ( $found as $text ) {
			echo '<li>' . esc_html( $text ) . '</li>';
		}
		if ( ! $found ) {
			echo '<li>' . esc_html__( 'A cache plugin: look in the black bar at the top of the screen for its name, then click its "Purge" or "Clear cache" button.', 'tajmeel-site-designs' ) . '</li>';
		}
		echo '<li>' . esc_html__( 'Your host: sign in to your hosting control panel (for example Hostinger hPanel), open your website, find "Cache" or "Cache Manager", and click "Purge All".', 'tajmeel-site-designs' ) . '</li>';
		echo '<li>' . esc_html__( 'Cloudflare (only if you use it): open your site in Cloudflare, go to Caching > Configuration, and click "Purge Everything".', 'tajmeel-site-designs' ) . '</li>';
		echo '<li>' . esc_html__( 'Then check: open your site in a private window, or press Ctrl+F5 (Windows) or Cmd+Shift+R (Mac) to reload the page fresh.', 'tajmeel-site-designs' ) . '</li>';
		echo '</ol></details>';
	}

	/** Read-only site check. */
	private static function site_check() {
		$rows = array();
		if ( Tajmeel_Check::is_avada() ) {
			/* translators: %s: Avada version. */
			$rows[] = array( 'ok', sprintf( __( 'Theme: Avada %s. Designs give a full result with Avada.', 'tajmeel-site-designs' ), Tajmeel_Check::avada_version() ) );
		} else {
			$rows[] = array( 'warn', __( 'Theme: not Avada. Colours, fonts, buttons, fields, the header and the footer get the design. Parts that only Avada has are not styled.', 'tajmeel-site-designs' ) );
		}
		if ( Tajmeel_Front::demo_site() ) {
			$rows[] = array( 'info', __( 'Demo site switch is ON (wp-config.php). Every visitor sees a "Customize the look" button and can try each design. Their choice stays in their own browser; the site’s settings do not change.', 'tajmeel-site-designs' ) );
		}
		$caches = Tajmeel_Cache::detected();
		$rows[] = $caches
			/* translators: %s: list of cache tools. */
			? array( 'ok', sprintf( __( 'Caches found: %s. They are asked to clear after each change.', 'tajmeel-site-designs' ), implode( ', ', $caches ) ) )
			: array( 'info', __( 'No cache plugin found. If your host has its own page cache, clear it after each change.', 'tajmeel-site-designs' ) );
		$rows[] = Tajmeel_Check::baytroots_designs()
			? array( 'warn', __( 'Baytroots Pro designs are active, so this plugin is paused.', 'tajmeel-site-designs' ) )
			: array( 'ok', __( 'No other design plugin found.', 'tajmeel-site-designs' ) );
		echo '<ul class="tajmeel-check">';
		foreach ( $rows as $r ) {
			echo '<li class="is-' . esc_attr( $r[0] ) . '">' . esc_html( $r[1] ) . '</li>';
		}
		echo '</ul>';
		self::cache_help();

		$rules = Tajmeel_Check::important_rules();
		echo '<h3>' . esc_html__( 'Rules that may block a design', 'tajmeel-site-designs' ) . '</h3>';
		if ( ! $rules ) {
			echo '<p>' . esc_html__( 'None found in Avada Custom CSS or Additional CSS.', 'tajmeel-site-designs' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Your own CSS has these rules marked !important. They can stop a design from changing these parts. This plugin never edits them; you can remove them yourself if you want the design there.', 'tajmeel-site-designs' ) . '</p>';
		echo '<table class="widefat striped tajmeel-rules"><thead><tr><th scope="col">' . esc_html__( 'Where', 'tajmeel-site-designs' ) . '</th><th scope="col">' . esc_html__( 'Selector', 'tajmeel-site-designs' ) . '</th><th scope="col">' . esc_html__( 'Property', 'tajmeel-site-designs' ) . '</th></tr></thead><tbody>';
		foreach ( $rules as $r ) {
			$where = 'avada' === $r['source'] ? __( 'Avada Custom CSS', 'tajmeel-site-designs' ) : __( 'Additional CSS', 'tajmeel-site-designs' );
			echo '<tr><td>' . esc_html( $where ) . '</td><td><code>' . esc_html( $r['selector'] ) . '</code></td><td><code>' . esc_html( $r['property'] ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
	}
}
