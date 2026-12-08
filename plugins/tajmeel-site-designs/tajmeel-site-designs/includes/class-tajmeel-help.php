<?php
/**
 * Help page (Support, Tutorials, FAQ, More from Innovationia), setup wizard, guided walkthrough,
 * "What's new" notice and "Buy me a coffee" (WordPress Plugin Building Standard, sections 4 and 7).
 *
 * Nothing here sends anything anywhere: every outside address is a plain link that opens in a new tab
 * only when the person clicks it. Notice choices are kept per user (user meta). The design settings
 * are never written from here, except through the normal "Use this look" form of the main screen.
 *
 * @package Tajmeel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Help, setup and notices.
 */
class Tajmeel_Help {

	/** Help page slug (last item of the plugin menu). */
	const PAGE = 'tajmeel-help';

	/** Setup wizard slug (reached from the notice and the Help page). */
	const SETUP = 'tajmeel-setup';

	/** Per-user notice choices. */
	const META = 'tajmeel_notices';

	/** Option: when the plugin was first turned on (for the 14-day "Buy me a coffee" notice). */
	const ACTIVATED = 'tajmeel_activated';

	/** Buy me a coffee (free version only). */
	const COFFEE = 'https://buymeacoffee.com/talebest';

	/** WordPress.org page of the free plugin (shared by the share buttons). */
	const WPORG = 'https://wordpress.org/plugins/tajmeel-site-designs/';

	/** Hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_tajmeel_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( TAJMEEL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Activation: remember the first activation time once. */
	public static function activate() {
		add_option( self::ACTIVATED, time(), '', false );
	}

	/** Menu: "Choose a design" first, the setup wizard (hidden) and Help last. */
	public static function menu() {
		add_submenu_page( Tajmeel_Admin::PAGE, __( 'Choose a design', 'tajmeel-site-designs' ), __( 'Choose a design', 'tajmeel-site-designs' ), 'manage_options', Tajmeel_Admin::PAGE, array( 'Tajmeel_Admin', 'render' ) );
		add_submenu_page( '', __( 'Tajmeel setup', 'tajmeel-site-designs' ), __( 'Tajmeel setup', 'tajmeel-site-designs' ), 'manage_options', self::SETUP, array( __CLASS__, 'render_setup' ) );
		add_submenu_page( Tajmeel_Admin::PAGE, __( 'Help', 'tajmeel-site-designs' ), __( 'Help', 'tajmeel-site-designs' ), 'manage_options', self::PAGE, array( __CLASS__, 'render_help' ) );
	}

	/**
	 * Whether the screen is one of this plugin's own screens.
	 *
	 * @return bool
	 */
	public static function own_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return in_array( $screen->id, array( 'toplevel_page_' . Tajmeel_Admin::PAGE, 'tajmeel_page_' . self::PAGE, 'admin_page_' . self::SETUP ), true )
			|| false !== strpos( (string) $screen->id, self::PAGE ) || false !== strpos( (string) $screen->id, self::SETUP );
	}

	/**
	 * Styles and the walkthrough on this plugin's screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) && false === strpos( (string) $hook, self::SETUP ) && 'toplevel_page_' . Tajmeel_Admin::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'tajmeel-admin', TAJMEEL_URL . 'assets/css/admin.css', array(), TAJMEEL_VERSION );
		wp_enqueue_script( 'tajmeel-help', TAJMEEL_URL . 'assets/js/admin-help.js', array(), TAJMEEL_VERSION, true );
		wp_add_inline_script(
			'tajmeel-help',
			'window.tajmeelHelp=' . wp_json_encode(
				array(
					'copied' => __( 'Copied. You can paste it into the form.', 'tajmeel-site-designs' ),
					'next'   => __( 'Next', 'tajmeel-site-designs' ),
					'done'   => __( 'Finish', 'tajmeel-site-designs' ),
					'close'  => __( 'Close the walkthrough', 'tajmeel-site-designs' ),
					/* translators: 1: step number, 2: number of steps. */
					'step'   => __( 'Step %1$s of %2$s', 'tajmeel-site-designs' ),
					'tour'   => self::tour_steps(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Guided walkthrough of the main screen: element selector and text for each step.
	 *
	 * @return array
	 */
	private static function tour_steps() {
		return array(
			array( '#tajmeel-h-main', __( 'Here are your designs. Each card shows one design with its name and a short description.', 'tajmeel-site-designs' ) ),
			array( '.tajmeel-previews', __( 'Preview light or Preview dark opens your home page in a new tab with that design. Only you see it, and it saves nothing.', 'tajmeel-site-designs' ) ),
			array( '.tajmeel-use', __( 'Choose "The design\'s own tone", light or dark, then click "Use this look". Every visitor sees it from now on.', 'tajmeel-site-designs' ) ),
			array( '#tajmeel-h-safety', __( 'Changed your mind? "Return to my old look" stops the design. "Go back one step" brings back the look before.', 'tajmeel-site-designs' ) ),
			array( '#tajmeel-h-check', __( 'The site check tells you what works with your theme. Nothing here changes your site.', 'tajmeel-site-designs' ) ),
		);
	}

	/**
	 * Per-user notice choices.
	 *
	 * @return array
	 */
	private static function seen() {
		$v = get_user_meta( get_current_user_id(), self::META, true );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * Remember one choice for the current user.
	 *
	 * @param string $key   Notice key.
	 * @param string $value Value.
	 */
	private static function remember( $key, $value ) {
		$v         = self::seen();
		$v[ $key ] = $value;
		update_user_meta( get_current_user_id(), self::META, $v );
	}

	/**
	 * Dismiss link (a nonce-checked POST through admin-post.php). Prints escaped HTML.
	 *
	 * @param string $key Notice key.
	 */
	private static function print_dismiss_form( $key ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tajmeel-dismiss">'
			. '<input type="hidden" name="action" value="tajmeel_dismiss" />'
			. '<input type="hidden" name="key" value="' . esc_attr( $key ) . '" />';
		wp_nonce_field( 'tajmeel_dismiss' );
		echo '<button type="submit" class="button-link">' . esc_html__( 'Dismiss this notice', 'tajmeel-site-designs' ) . '</button></form>';
	}

	/** Notices, only on this plugin's screens and the Plugins screen: setup (until done or skipped) and What's new (once per version, this plugin's screens only). */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( false === get_option( self::ACTIVATED ) ) {
			// Updated from a version before 1.3.0: the site already has Tajmeel, so skip the setup and show What's new.
			add_option( self::ACTIVATED, time() );
			self::remember( 'setup', '1' );
		}
		$seen   = self::seen();
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$where  = $screen ? (string) $screen->id : '';
		$own    = self::own_screen();
		if ( empty( $seen['setup'] ) && ( $own || 'plugins' === $where ) && false === strpos( $where, self::SETUP ) ) {
			echo '<div class="notice notice-info tajmeel-notice"><p><strong>' . esc_html__( 'Welcome to Tajmeel.', 'tajmeel-site-designs' ) . '</strong> '
				. esc_html__( 'A short setup helps you pick your first design. It takes about two minutes.', 'tajmeel-site-designs' ) . '</p><p>'
				. '<a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=' . self::SETUP ) ) . '">' . esc_html__( 'Start setup', 'tajmeel-site-designs' ) . '</a> '
				. '</p>';
			self::print_dismiss_form( 'setup' );
			echo '</div>';
			return;
		}
		if ( ! $own ) {
			return;
		}
		if ( ! empty( $seen['setup'] ) && ( empty( $seen['version'] ) || version_compare( $seen['version'], TAJMEEL_VERSION, '<' ) ) ) {
			echo '<div class="notice notice-info tajmeel-notice"><p><strong>'
				/* translators: %s: version number. */
				. esc_html( sprintf( __( 'What’s new in Tajmeel %s', 'tajmeel-site-designs' ), TAJMEEL_VERSION ) ) . '</strong></p><ul class="tajmeel-list">';
			foreach ( self::whats_new() as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul>';
			self::print_dismiss_form( 'version' );
			echo '</div>';
		}
	}

	/** Dismiss a notice for this user. */
	public static function handle_dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tajmeel-site-designs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tajmeel_dismiss' );
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		if ( in_array( $key, array( 'setup', 'coffee' ), true ) ) {
			self::remember( $key, '1' );
		} elseif ( 'version' === $key || 'setup_done' === $key ) {
			self::remember( 'setup', '1' );
			self::remember( 'version', TAJMEEL_VERSION );
		}
		$to = 'setup_done' === $key ? admin_url( 'admin.php?page=' . Tajmeel_Admin::PAGE ) : wp_get_referer();
		wp_safe_redirect( $to ? $to : admin_url( 'admin.php?page=' . Tajmeel_Admin::PAGE ) );
		exit;
	}

	/**
	 * What's new in this version (the release notes, in plain words).
	 *
	 * @return string[]
	 */
	public static function whats_new() {
		return array(
			__( 'New: a Help page with support buttons, step-by-step tutorials, a guided walkthrough and answers to common questions.', 'tajmeel-site-designs' ),
			__( 'New: a short setup that helps you pick your first design.', 'tajmeel-site-designs' ),
			__( 'New: on a demo site, a small arrow shows first-time visitors where to try a new look.', 'tajmeel-site-designs' ),
			__( 'Fixed: boxes now have inner space, so text no longer touches the design’s frame.', 'tajmeel-site-designs' ),
		);
	}

	/**
	 * Plugins page: Help link next to Deactivate.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Help', 'tajmeel-site-designs' ) . '</a>' );
		return $links;
	}

	/**
	 * Plugins page: "Buy me a coffee" under the plugin's name.
	 *
	 * @param string[] $meta Row meta.
	 * @param string   $file Plugin file.
	 * @return string[]
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( TAJMEEL_FILE ) === $file ) {
			$meta[] = '<a href="' . esc_url( self::COFFEE ) . '" target="_blank" rel="noopener">' . esc_html__( 'Buy me a coffee', 'tajmeel-site-designs' ) . '</a>';
		}
		return $meta;
	}

	/**
	 * Address on innovationia.ca in the admin's language (English, French or Arabic page).
	 *
	 * @param string $path Path such as support/report-a-bug/.
	 * @return string
	 */
	public static function site_url( $path ) {
		$lang = substr( (string) get_user_locale(), 0, 2 );
		$pre  = in_array( $lang, array( 'fr', 'ar' ), true ) ? $lang . '/' : '';
		return 'https://innovationia.ca/' . $pre . ltrim( $path, '/' );
	}

	/**
	 * Support form address with the plugin, form type and versions only (no site address, no personal data).
	 *
	 * @param string $path Form path.
	 * @param string $type Form type.
	 * @return string
	 */
	private static function form_url( $path, $type ) {
		global $wp_version;
		return add_query_arg(
			array(
				'plugin' => 'tajmeel',
				'type'   => $type,
				'pv'     => TAJMEEL_VERSION,
				'wp'     => $wp_version,
				'php'    => PHP_VERSION,
			),
			self::site_url( $path )
		);
	}

	/**
	 * Site details the person may copy into a form (they are never sent by the plugin).
	 *
	 * @return string
	 */
	private static function site_details() {
		global $wp_version;
		$theme = wp_get_theme();
		$lines = array(
			'Tajmeel ' . TAJMEEL_VERSION,
			'WordPress ' . $wp_version,
			'PHP ' . PHP_VERSION,
			'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'Admin language: ' . get_user_locale(),
		);
		return implode( "\n", $lines );
	}

	/** Shared header bar with the screen tabs. */
	public static function header() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab is shown only.
		$tabs = array(
			Tajmeel_Admin::PAGE => __( 'Choose a design', 'tajmeel-site-designs' ),
			self::PAGE          => __( 'Help', 'tajmeel-site-designs' ),
		);
		?>
		<div class="tajmeel-header">
			<img class="tajmeel-logo" src="<?php echo esc_url( TAJMEEL_URL . 'assets/img/tajmeel-icon-64.png' ); ?>" width="32" height="32" alt="" />
			<h1><?php esc_html_e( 'Tajmeel', 'tajmeel-site-designs' ); ?></h1>
			<span class="tajmeel-version">
				<?php
				/* translators: %s: version number. */
				echo esc_html( sprintf( __( 'Version %s', 'tajmeel-site-designs' ), TAJMEEL_VERSION ) );
				?>
			</span>
			<nav class="tajmeel-tabs" aria-label="<?php esc_attr_e( 'Tajmeel screens', 'tajmeel-site-designs' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a class="tajmeel-tab<?php echo $slug === $page ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" <?php echo $slug === $page ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<hr class="wp-header-end" />
		<?php
	}

	/** Tutorials: title, who it is for, before you start, steps, what you should see, if something goes wrong. */
	public static function tutorials() {
		return array(
			array(
				'title'  => __( 'Preview a design', 'tajmeel-site-designs' ),
				'who'    => __( 'For: site owners who want to see a design before visitors do.', 'tajmeel-site-designs' ),
				'before' => __( 'Before you start: be signed in as an administrator.', 'tajmeel-site-designs' ),
				'steps'  => array(
					__( 'In the left menu, click Tajmeel › Choose a design.', 'tajmeel-site-designs' ),
					__( 'On a design card, click "Preview light" or "Preview dark".', 'tajmeel-site-designs' ),
					__( 'Your home page opens in a new tab with that design. Click around your site.', 'tajmeel-site-designs' ),
				),
				'see'    => __( 'What you should see: a small "Preview" label on the page. Only you see this preview, and nothing is saved.', 'tajmeel-site-designs' ),
				'wrong'  => __( 'If something goes wrong: close the preview tab. Your site has not changed.', 'tajmeel-site-designs' ),
			),
			array(
				'title'  => __( 'Use a design for your whole site', 'tajmeel-site-designs' ),
				'who'    => __( 'For: site owners who picked a design.', 'tajmeel-site-designs' ),
				'before' => __( 'Before you start: preview the design first.', 'tajmeel-site-designs' ),
				'steps'  => array(
					__( 'Go to Tajmeel › Choose a design.', 'tajmeel-site-designs' ),
					__( 'On the design card, choose "The design\'s own tone", "Light" or "Dark".', 'tajmeel-site-designs' ),
					__( 'Click "Use this look".', 'tajmeel-site-designs' ),
					__( 'If your site uses a page cache, clear it. The message on the screen shows how.', 'tajmeel-site-designs' ),
				),
				'see'    => __( 'What you should see: "Done. Your site now shows the new look." Every visitor sees it.', 'tajmeel-site-designs' ),
				'wrong'  => __( 'If something goes wrong: click "Return to my old look". Your pages, menus and theme settings were never changed.', 'tajmeel-site-designs' ),
			),
			array(
				'title'  => __( 'Return to your old look', 'tajmeel-site-designs' ),
				'who'    => __( 'For: site owners who want their own look back.', 'tajmeel-site-designs' ),
				'before' => __( 'Before you start: nothing is needed.', 'tajmeel-site-designs' ),
				'steps'  => array(
					__( 'Go to Tajmeel › Choose a design.', 'tajmeel-site-designs' ),
					__( 'In the box "Return to my old look", click "Return to my old look". Or click "Go back one step" to get the look before.', 'tajmeel-site-designs' ),
				),
				'see'    => __( 'What you should see: "Done. Your site shows its old look again."', 'tajmeel-site-designs' ),
				'wrong'  => __( 'If you cannot open wp-admin: add define( \'TAJMEEL_DISABLE\', true ); to wp-config.php. Your site then shows its own look.', 'tajmeel-site-designs' ),
			),
		);
	}

	/**
	 * Questions and answers (the same text goes in the readme FAQ and on innovationia.ca).
	 *
	 * @return array
	 */
	public static function faq() {
		return array(
			array( __( 'Does Tajmeel change my pages or my theme settings?', 'tajmeel-site-designs' ), __( 'No. It adds a design on top of your theme. Turn it off or click "Return to my old look" and your old look is back.', 'tajmeel-site-designs' ) ),
			array( __( 'Which themes work?', 'tajmeel-site-designs' ), __( 'Avada gets the full result. Other themes, such as Twenty Twenty-Five, get colours, fonts, buttons, form fields, the header and the footer. The site check on the main screen tells you what works with your theme.', 'tajmeel-site-designs' ) ),
			array( __( 'How many designs are free?', 'tajmeel-site-designs' ), __( 'One: Nordic Dala, in light and dark. More designs are sold as add-ons. Each add-on is a small plugin that adds one design.', 'tajmeel-site-designs' ) ),
			array( __( 'I changed the design but visitors still see the old look.', 'tajmeel-site-designs' ), __( 'Your site or your host keeps a copy of your pages (a cache). Clear it. The message after each change shows how, step by step.', 'tajmeel-site-designs' ) ),
			array( __( 'Does Tajmeel send data anywhere?', 'tajmeel-site-designs' ), __( 'No. Fonts and pictures come with the plugin. Links to innovationia.ca open only when you click them.', 'tajmeel-site-designs' ) ),
			array( __( 'What happens when I delete the plugin?', 'tajmeel-site-designs' ), __( 'Your site shows its own look. The settings stay, unless you ticked "Also delete this plugin\'s settings" on the main screen.', 'tajmeel-site-designs' ) ),
		);
	}

	/** Help page. */
	public static function render_help() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'support'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab is shown only.
		$tabs = array(
			'support'   => __( 'Support', 'tajmeel-site-designs' ),
			'tutorials' => __( 'Tutorials', 'tajmeel-site-designs' ),
			'faq'       => __( 'FAQ', 'tajmeel-site-designs' ),
			'more'      => __( 'More from Innovationia', 'tajmeel-site-designs' ),
		);
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'support';
		?>
		<div class="wrap tajmeel-wrap">
			<?php self::header(); ?>
			<nav class="nav-tab-wrapper tajmeel-help-tabs" aria-label="<?php esc_attr_e( 'Help sections', 'tajmeel-site-designs' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<?php
					$tab_url = add_query_arg(
						array(
							'page' => self::PAGE,
							'tab'  => $key,
						),
						admin_url( 'admin.php' )
					);
					?>
					<a class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $tab_url ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'tutorials' === $tab ) {
				self::tab_tutorials();
			} elseif ( 'faq' === $tab ) {
				self::tab_faq();
			} elseif ( 'more' === $tab ) {
				self::tab_more();
			} else {
				self::tab_support();
			}
			?>
		</div>
		<?php
	}

	/** Support tab. */
	private static function tab_support() {
		?>
		<section class="tajmeel-box tajmeel-box-main" aria-labelledby="tajmeel-h-support">
			<h2 id="tajmeel-h-support"><?php esc_html_e( 'Support', 'tajmeel-site-designs' ); ?></h2>
			<p><?php esc_html_e( 'Each button opens a form on innovationia.ca in a new tab. The plugin sends nothing by itself. We answer within 5 working days.', 'tajmeel-site-designs' ); ?></p>
			<p class="tajmeel-row">
				<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( self::form_url( 'support/report-a-bug/', 'bug' ) ); ?>"><?php esc_html_e( 'Report a bug', 'tajmeel-site-designs' ); ?></a>
				<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( self::form_url( 'support/request/', 'theme' ) ); ?>"><?php esc_html_e( 'Request a function or theme', 'tajmeel-site-designs' ); ?></a>
				<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( self::form_url( 'support/contact/', 'contact' ) ); ?>"><?php esc_html_e( 'Contact the developer', 'tajmeel-site-designs' ); ?></a>
			</p>
			<p><a target="_blank" rel="noopener" href="<?php echo esc_url( self::site_url( 'support/' ) ); ?>"><?php esc_html_e( 'All support on innovationia.ca', 'tajmeel-site-designs' ); ?></a></p>
			<h3><?php esc_html_e( 'Site details', 'tajmeel-site-designs' ); ?></h3>
			<p><?php esc_html_e( 'You may copy these details and paste them into a form. They are not sent by the plugin.', 'tajmeel-site-designs' ); ?></p>
			<textarea id="tajmeel-details" class="large-text code" rows="5" readonly><?php echo esc_textarea( self::site_details() ); ?></textarea>
			<p><button type="button" class="button" data-tajmeel-copy="tajmeel-details"><?php esc_html_e( 'Copy site details', 'tajmeel-site-designs' ); ?></button> <span class="tajmeel-copied" role="status"></span></p>
		</section>
		<section class="tajmeel-box tajmeel-box-safety" aria-labelledby="tajmeel-h-new">
			<h2 id="tajmeel-h-new">
				<?php
				/* translators: %s: version number. */
				echo esc_html( sprintf( __( 'What’s new in Tajmeel %s', 'tajmeel-site-designs' ), TAJMEEL_VERSION ) );
				?>
			</h2>
			<ul class="tajmeel-list">
				<?php foreach ( self::whats_new() as $line ) : ?>
					<li><?php echo esc_html( $line ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SETUP ) ); ?>"><?php esc_html_e( 'Run the setup again', 'tajmeel-site-designs' ); ?></a></p>
		</section>
		<?php
	}

	/** Tutorials tab. */
	private static function tab_tutorials() {
		?>
		<section class="tajmeel-box tajmeel-box-main" aria-labelledby="tajmeel-h-tour">
			<h2 id="tajmeel-h-tour"><?php esc_html_e( 'Guided walkthrough', 'tajmeel-site-designs' ); ?></h2>
			<p><?php esc_html_e( 'A short tour of the main screen, one part at a time. It changes nothing.', 'tajmeel-site-designs' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Tajmeel_Admin::PAGE . '&tajmeel_tour=1' ) ); ?>"><?php esc_html_e( 'Start the walkthrough', 'tajmeel-site-designs' ); ?></a>
				<a target="_blank" rel="noopener" href="<?php echo esc_url( self::site_url( 'tajmeel/tutorials/' ) ); ?>"><?php esc_html_e( 'Tutorials on innovationia.ca', 'tajmeel-site-designs' ); ?></a></p>
		</section>
		<?php foreach ( self::tutorials() as $i => $t ) : ?>
			<section class="tajmeel-box tajmeel-box-advanced" aria-labelledby="tajmeel-h-tut-<?php echo (int) $i; ?>">
				<h2 id="tajmeel-h-tut-<?php echo (int) $i; ?>"><?php echo esc_html( $t['title'] ); ?></h2>
				<p><?php echo esc_html( $t['who'] ); ?></p>
				<p><?php echo esc_html( $t['before'] ); ?></p>
				<ol>
					<?php foreach ( $t['steps'] as $step ) : ?>
						<li><?php echo esc_html( $step ); ?></li>
					<?php endforeach; ?>
				</ol>
				<p><?php echo esc_html( $t['see'] ); ?></p>
				<p><?php echo esc_html( $t['wrong'] ); ?></p>
			</section>
		<?php endforeach; ?>
		<?php
	}

	/** FAQ tab. */
	private static function tab_faq() {
		?>
		<section class="tajmeel-box tajmeel-box-main" aria-labelledby="tajmeel-h-faq">
			<h2 id="tajmeel-h-faq"><?php esc_html_e( 'Common questions', 'tajmeel-site-designs' ); ?></h2>
			<?php foreach ( self::faq() as $qa ) : ?>
				<details class="tajmeel-faq"><summary><?php echo esc_html( $qa[0] ); ?></summary><p><?php echo esc_html( $qa[1] ); ?></p></details>
			<?php endforeach; ?>
			<p><a target="_blank" rel="noopener" href="<?php echo esc_url( self::site_url( 'tajmeel/faq/' ) ); ?>"><?php esc_html_e( 'FAQ on innovationia.ca', 'tajmeel-site-designs' ); ?></a></p>
		</section>
		<?php
	}

	/** More from Innovationia tab. */
	private static function tab_more() {
		$share = rawurlencode( self::WPORG );
		$text  = rawurlencode( __( 'Tajmeel gives a WordPress site a ready-made design in one click.', 'tajmeel-site-designs' ) );
		$links = array(
			'Email'    => 'mailto:?subject=' . rawurlencode( 'Tajmeel' ) . '&body=' . $text . '%20' . $share,
			'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $share,
			'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $share,
			'X'        => 'https://x.com/intent/post?url=' . $share . '&text=' . $text,
			'WhatsApp' => 'https://wa.me/?text=' . $text . '%20' . $share,
		);
		?>
		<section class="tajmeel-box tajmeel-box-main" aria-labelledby="tajmeel-h-more">
			<h2 id="tajmeel-h-more"><?php esc_html_e( 'More from Innovationia', 'tajmeel-site-designs' ); ?></h2>
			<p><a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( self::site_url( 'pricing/' ) ); ?>"><?php esc_html_e( 'See Innovationia packages', 'tajmeel-site-designs' ); ?></a>
				<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( 'https://innovationia.ca/tajmeel/' ); ?>"><?php esc_html_e( 'Get more designs', 'tajmeel-site-designs' ); ?></a></p>
			<h3><?php esc_html_e( 'Share this plugin', 'tajmeel-site-designs' ); ?></h3>
			<p class="tajmeel-row">
				<?php foreach ( $links as $label => $url ) : ?>
					<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $url, array( 'https', 'mailto' ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</p>
			<h3><?php esc_html_e( 'Buy me a coffee', 'tajmeel-site-designs' ); ?></h3>
			<p><?php esc_html_e( 'Tajmeel is free. A coffee says thank you and helps us make more designs.', 'tajmeel-site-designs' ); ?>
				<a target="_blank" rel="noopener" href="<?php echo esc_url( self::COFFEE ); ?>"><?php esc_html_e( 'Buy me a coffee', 'tajmeel-site-designs' ); ?></a></p>
		</section>
		<?php
	}

	/** Setup wizard: 1 welcome and language, 2 choose a design, 3 quick check, 4 finish. Every step can be skipped. */
	public static function render_setup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$step  = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which step is shown only.
		$step  = max( 1, min( 4, $step ) );
		$next  = admin_url( 'admin.php?page=' . self::SETUP . '&step=' . ( $step + 1 ) );
		$s     = Tajmeel_Settings::get();
		$packs = Tajmeel_Registry::packs();
		?>
		<div class="wrap tajmeel-wrap tajmeel-setup">
			<?php self::header(); ?>
			<section class="tajmeel-box tajmeel-box-main" aria-labelledby="tajmeel-h-setup">
				<p class="tajmeel-steps">
					<?php
					/* translators: 1: step number, 2: number of steps. */
					echo esc_html( sprintf( __( 'Step %1$s of %2$s', 'tajmeel-site-designs' ), $step, 4 ) );
					?>
				</p>
				<?php if ( 1 === $step ) : ?>
					<h2 id="tajmeel-h-setup"><?php esc_html_e( 'Welcome', 'tajmeel-site-designs' ); ?></h2>
					<p><?php esc_html_e( 'Tajmeel gives your whole site a ready-made design: colours, fonts, buttons, cards, the header and the footer. Your pages do not move, and you can always return to your old look.', 'tajmeel-site-designs' ); ?></p>
					<p>
						<?php
						/* translators: %s: language code such as en_US. */
						echo esc_html( sprintf( __( 'Tajmeel uses your admin language when a translation exists (now: %s).', 'tajmeel-site-designs' ), get_user_locale() ) );
						?>
						<a href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>"><?php esc_html_e( 'Change my language', 'tajmeel-site-designs' ); ?></a>
					</p>
				<?php elseif ( 2 === $step ) : ?>
					<h2 id="tajmeel-h-setup"><?php esc_html_e( 'Choose a design', 'tajmeel-site-designs' ); ?></h2>
					<p><?php esc_html_e( 'Preview first if you like. "Use this look" shows the design to every visitor.', 'tajmeel-site-designs' ); ?></p>
					<div class="tajmeel-cards">
						<?php foreach ( $packs as $slug => $pack ) : ?>
							<?php $name = Tajmeel_Registry::text( $pack['name'] ); ?>
							<div class="tajmeel-card<?php echo esc_attr( $slug === $s['design'] ? ' is-current' : '' ); ?>">
								<?php if ( '' !== $pack['preview'] ) : ?>
									<img src="<?php echo esc_url( Tajmeel_Registry::url( $pack, $pack['preview'] ) ); ?>" alt="" loading="lazy" />
								<?php endif; ?>
								<h3><?php echo esc_html( $name ); ?></h3>
								<p class="tajmeel-previews"><a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( Tajmeel_Admin::preview_url( $slug ) ); ?>"><?php esc_html_e( 'Preview', 'tajmeel-site-designs' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></a></p>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tajmeel-use">
									<input type="hidden" name="action" value="tajmeel_apply" />
									<input type="hidden" name="design" value="<?php echo esc_attr( $slug ); ?>" />
									<input type="hidden" name="tajmeel_from" value="setup" />
									<?php wp_nonce_field( 'tajmeel_apply' ); ?>
									<button type="submit" class="button button-primary"><?php esc_html_e( 'Use this look', 'tajmeel-site-designs' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></button>
								</form>
							</div>
						<?php endforeach; ?>
					</div>
				<?php elseif ( 3 === $step ) : ?>
					<h2 id="tajmeel-h-setup"><?php esc_html_e( 'Quick check', 'tajmeel-site-designs' ); ?></h2>
					<?php if ( '' !== $s['design'] ) : ?>
						<p><?php esc_html_e( 'Your design is on. Open your site in a new tab to see it.', 'tajmeel-site-designs' ); ?> <a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Open my site', 'tajmeel-site-designs' ); ?></a></p>
					<?php else : ?>
						<p><?php esc_html_e( 'No design is on yet. You can choose one any time on the main screen.', 'tajmeel-site-designs' ); ?></p>
					<?php endif; ?>
					<p><?php esc_html_e( 'If visitors still see the old look, clear your page cache. The main screen shows how.', 'tajmeel-site-designs' ); ?></p>
				<?php else : ?>
					<h2 id="tajmeel-h-setup"><?php esc_html_e( 'All set', 'tajmeel-site-designs' ); ?></h2>
					<p><?php esc_html_e( 'You can change the design, preview others or return to your old look any time.', 'tajmeel-site-designs' ); ?></p>
					<p>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=tutorials' ) ); ?>"><?php esc_html_e( 'Read the tutorials', 'tajmeel-site-designs' ); ?></a> ·
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Tajmeel_Admin::PAGE . '&tajmeel_tour=1' ) ); ?>"><?php esc_html_e( 'Start the walkthrough', 'tajmeel-site-designs' ); ?></a>
					</p>
				<?php endif; ?>
				<div class="tajmeel-row tajmeel-setup-nav">
					<?php if ( $step < 4 ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( $next ); ?>"><?php echo esc_html( 2 === $step ? __( 'Skip this step', 'tajmeel-site-designs' ) : __( 'Next', 'tajmeel-site-designs' ) ); ?></a>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="tajmeel_dismiss" />
						<input type="hidden" name="key" value="setup_done" />
						<?php wp_nonce_field( 'tajmeel_dismiss' ); ?>
						<button type="submit" class="button<?php echo 4 === $step ? ' button-primary' : ''; ?>"><?php echo esc_html( 4 === $step ? __( 'Finish', 'tajmeel-site-designs' ) : __( 'Skip setup', 'tajmeel-site-designs' ) ); ?></button>
					</form>
				</div>
			</section>
		</div>
		<?php
	}
}
