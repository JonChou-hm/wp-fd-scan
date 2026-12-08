<?php
/**
 * The Owldraft Newsletter admin screen, in tabs. Only inputs are stored: everything
 * Resend knows (domains, DNS records, status) is read live through the key.
 *
 * Overview (the default): what a returning owner wants. A checklist while
 * anything is left to do, then subscriber counts and the last newsletters.
 * Its checks are local, plus one Resend call; the tabs below hold the truth.
 *
 * Setup, once, in steps; each depends only on the steps above it:
 *   1. Resend key: create (connect), read (masked), delete (disconnect).
 *      Never update: to change keys, disconnect and connect again.
 *   2. Domains: list, add, view, update. Deleting stays in Resend's dashboard.
 *   3. Your list in Resend: one segment (Owldraft_Newsletter_Setup), and the webhook that brings bounces, complaints and
 *      unsubscribes back (Owldraft_Newsletter_Webhook).
 *   4. Sender addresses: stored on their own, independent of any sending
 *      tool. Each shows a live signal of whether Resend can send from it.
 *      The postal address for the newsletter footer lives here too.
 *   5. Test email: one real email, from either address, to any inbox.
 *   6. Account page: where readers sign in.
 *   7. Help from owldraft.com, both off until ticked: the watch subscriber
 *      and send reports (Owldraft_Newsletter_Watch). The deliverability
 *      check is a button in step 5.
 *
 * Email Design: how every newsletter looks, with a live preview
 * (Owldraft_Newsletter_Design_Admin).
 *
 * There was a Settings tab for 4-6; old links to it (tab=settings) open Setup.
 *
 * Every form posts to admin-post.php and redirects back, so a refresh does
 * not resubmit.
 *
 * @package Owldraft_Newsletter
 */

defined( 'ABSPATH' ) || exit;

final class Owldraft_Newsletter_Admin {

	const SLUG = 'owldraft-newsletter';

	const ACTION = 'owldraft_newsletter_settings';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_post' ) );
		add_filter( 'submenu_file', array( $this, 'submenu_file' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/** This screen's styles, and its script: Copy buttons, and old links to a section. */
	public function enqueue( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'owldraft-newsletter-admin', OWLDRAFT_NEWSLETTER_URL . 'assets/admin.css', array(), OWLDRAFT_NEWSLETTER_VERSION );
		wp_enqueue_script( 'owldraft-newsletter-admin', OWLDRAFT_NEWSLETTER_URL . 'assets/admin.js', array(), OWLDRAFT_NEWSLETTER_VERSION, true );

		// Old links (page=owldraft-newsletter#owldraft-newsletter-addresses) land on the section's tab.
		$sections = array();
		if ( 'overview' === self::tab() ) {
			foreach ( self::sections() as $section => $tab ) {
				$sections[ $section ] = self::url( $tab, array(), $section );
			}
		}

		wp_add_inline_script(
			'owldraft-newsletter-admin',
			'window.owldraftNewsletterAdmin = ' . wp_json_encode(
				array(
					'copied'   => __( 'Copied', 'owldraft-newsletter' ),
					'sections' => (object) $sections,
					'check'    => add_query_arg(
						array(
							'action'   => 'owldraft_newsletter_check',
							'_wpnonce' => wp_create_nonce( 'owldraft_newsletter_check' ),
						),
						admin_url( 'admin-ajax.php' )
					),
				)
			) . ';',
			'before'
		);
	}

	public function admin_menu() {
		add_menu_page(
			__( 'Owldraft Newsletter', 'owldraft-newsletter' ),
			__( 'Newsletter', 'owldraft-newsletter' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-email-alt',
			26
		);

		// The first item names the default tab, not the menu again.
		add_submenu_page( self::SLUG, __( 'Owldraft Newsletter', 'owldraft-newsletter' ), __( 'Overview', 'owldraft-newsletter' ), 'manage_options', self::SLUG, array( $this, 'render' ) );
		add_submenu_page( self::SLUG, __( 'Newsletter Setup', 'owldraft-newsletter' ), __( 'Setup', 'owldraft-newsletter' ), 'manage_options', self::menu_url( 'setup' ) );
		add_submenu_page( self::SLUG, __( 'Newsletter Email Design', 'owldraft-newsletter' ), __( 'Email Design', 'owldraft-newsletter' ), 'manage_options', self::menu_url( Owldraft_Newsletter_Design_Admin::TAB ) );
	}

	/** @return string A tab as a menu entry: relative, as WordPress expects. */
	private static function menu_url( $tab ) {
		return 'admin.php?page=' . self::SLUG . '&tab=' . $tab;
	}

	/** On a tab with its own menu entry, that entry is the current one, not Overview. */
	public function submenu_file( $file ) {
		global $plugin_page;

		return self::SLUG === $plugin_page && 'overview' !== self::tab() ? self::menu_url( self::tab() ) : $file;
	}

	/** @return array<string,string> slug => label, in order. */
	private static function tabs() {
		return array(
			'overview' => __( 'Overview', 'owldraft-newsletter' ),
			'setup'    => __( 'Setup', 'owldraft-newsletter' ),
			Owldraft_Newsletter_Design_Admin::TAB => __( 'Email Design', 'owldraft-newsletter' ),
		);
	}

	/** @return string The tab asked for, Overview when none or unknown. */
	private static function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
		$tab = 'settings' === $tab ? 'setup' : $tab; // The old Settings tab.
		$tab = 'email-template' === $tab ? Owldraft_Newsletter_Design_Admin::TAB : $tab; // Its first name.

		return isset( self::tabs()[ $tab ] ) ? $tab : 'overview';
	}

	/**
	 * Which tab each section lives on. Links from elsewhere (the editor
	 * panel, Subscribers) may still point at page=owldraft-newsletter#section: the
	 * Overview sends them on to the right tab.
	 *
	 * @return array<string,string> section id => tab.
	 */
	private static function sections() {
		return array(
			'owldraft-newsletter-resend'    => 'setup',
			'owldraft-newsletter-domains'   => 'setup',
			'owldraft-newsletter-setup'     => 'setup',
			'owldraft-newsletter-addresses' => 'setup',
			'owldraft-newsletter-test'      => 'setup',
			'owldraft-newsletter-account'   => 'setup',
			'owldraft-newsletter-owldraft'  => 'setup',
		);
	}

	/**
	 * @param string $tab     overview, setup or email-design.
	 * @param array  $args    More query args, such as the domain on Setup.
	 * @param string $section A section id to jump to, without the #.
	 * @return string A tab of this screen.
	 */
	public static function url( $tab = 'overview', array $args = array(), $section = '' ) {
		$args = array_merge( array( 'page' => self::SLUG ), 'overview' === $tab ? array() : array( 'tab' => $tab ), array_filter( $args ) );

		return add_query_arg( $args, admin_url( 'admin.php' ) ) . ( '' !== $section ? '#' . $section : '' );
	}

	/** @return string One domain, on the Setup tab. */
	private static function domain_url( $id ) {
		return self::url( 'setup', array( 'domain' => $id ) );
	}

	/** Resend domain ids are UUIDs. @return string */
	private static function clean_id( $id ) {
		return preg_replace( '/[^a-f0-9-]/', '', strtolower( (string) $id ) );
	}

	/* ---------------------------------------------------------------------
	 * Save.
	 * ------------------------------------------------------------------ */

	public function handle_post() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this.', 'owldraft-newsletter' ) );
		}

		check_admin_referer( self::ACTION );

		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$do = isset( $_POST['owldraft_newsletter_do'] ) ? sanitize_key( wp_unslash( $_POST['owldraft_newsletter_do'] ) ) : '';
		$id = isset( $_POST['owldraft_newsletter_domain_id'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_POST['owldraft_newsletter_domain_id'] ) ) ) : '';
		// phpcs:enable

		$back = self::url( 'setup' );

		switch ( $do ) {
			case 'connect':
				$this->connect();
				break;

			case 'disconnect':
				if ( ! Owldraft_Newsletter_Resend::key_is_constant() ) {
					Owldraft_Newsletter_Resend::update( array( 'api_key' => '' ) );
					Owldraft_Newsletter_Setup::clear();
					$this->notice( 'success', __( 'Resend disconnected. The API key has been removed.', 'owldraft-newsletter' ) );
				}
				break;

			case 'add_domain':
				$back = $this->add_domain();
				break;

			case 'verify_domain':
				$this->verify_domain( $id );
				$back = self::domain_url( $id );
				break;

			case 'addresses':
				$this->save_addresses();
				$back = self::url( 'setup', array(), 'owldraft-newsletter-addresses' );
				break;

			case 'test_email':
				$this->send_test();
				$back = self::url( 'setup', array(), 'owldraft-newsletter-test' );
				break;

			case 'check_deliverability':
				$this->start_check();
				$back = self::url( 'setup', array(), 'owldraft-newsletter-test' );
				break;

			case 'owldraft':
				$this->save_owldraft();
				$back = self::url( 'setup', array(), 'owldraft-newsletter-owldraft' );
				break;

			case 'setup':
				$this->run_setup();
				$back = self::url( 'setup', array(), 'owldraft-newsletter-setup' );
				break;

			case 'account_page':
				$page = isset( $_POST['owldraft_newsletter_account_page'] ) ? (int) $_POST['owldraft_newsletter_account_page'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
				if ( Owldraft_Newsletter_Login::set_account_page( $page ) ) {
					$this->notice( 'success', $page ? __( 'Account page saved.', 'owldraft-newsletter' ) : __( 'No account page now. Subscribe forms will not link to one.', 'owldraft-newsletter' ) );
				} else {
					$this->notice( 'error', __( 'Pick a published page.', 'owldraft-newsletter' ) );
				}
				$back = self::url( 'setup', array(), 'owldraft-newsletter-account' );
				break;

			case 'email_design':
			case 'email_design_reset':
				$this->notice( 'success', Owldraft_Newsletter_Design_Admin::save( 'email_design_reset' === $do ) );
				$back = self::url( Owldraft_Newsletter_Design_Admin::TAB );
				break;

			case 'account_create':
				Owldraft_Newsletter_Login::set_account_page( 0 );
				Owldraft_Newsletter_Login::ensure_account_page();
				$this->notice( 'success', __( 'Account page ready.', 'owldraft-newsletter' ) );
				$back = self::url( 'setup', array(), 'owldraft-newsletter-account' );
				break;
		}

		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * A key is stored only after Resend has accepted it, so a stored key is
	 * always a working one, and a bad paste never replaces a good key.
	 */
	private function connect() {
		if ( Owldraft_Newsletter_Resend::key_is_constant() ) {
			return;
		}

		$key    = isset( $_POST['owldraft_newsletter_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['owldraft_newsletter_api_key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in handle_post().
		$result = Owldraft_Newsletter_Resend::check_key( $key );

		if ( is_wp_error( $result ) ) {
			$this->notice( 'error', $result->get_error_message() );
			return;
		}

		Owldraft_Newsletter_Resend::update( array( 'api_key' => $key ) );
		$this->notice( 'success', __( 'Connected to Resend.', 'owldraft-newsletter' ) );
	}

	/** @return string Where to go next: the new domain, so its DNS records show. */
	private function add_domain() {
		$input = isset( $_POST['owldraft_newsletter_domain_name'] ) ? sanitize_text_field( wp_unslash( $_POST['owldraft_newsletter_domain_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in handle_post().
		$name  = Owldraft_Newsletter_Resend::clean_domain( $input );

		if ( '' === $name ) {
			$this->notice( 'error', __( 'That does not look like a domain. Type it like example.com or news.example.com.', 'owldraft-newsletter' ) );
			return self::url( 'setup' );
		}

		$result = Owldraft_Newsletter_Resend::add_domain( $name );

		if ( is_wp_error( $result ) ) {
			$this->notice( 'error', $result->get_error_message() );
			return self::url( 'setup' );
		}

		/* translators: %s: domain name. */
		$this->notice( 'success', sprintf( __( '%s added to Resend. Now add the DNS records below at your DNS host.', 'owldraft-newsletter' ), $name ) );

		return isset( $result['id'] ) ? self::domain_url( self::clean_id( $result['id'] ) ) : self::url( 'setup' );
	}

	private function verify_domain( $id ) {
		$result = Owldraft_Newsletter_Resend::verify_domain( $id );

		if ( is_wp_error( $result ) ) {
			$this->notice( 'error', $result->get_error_message() );
			return;
		}

		$this->notice( 'success', __( 'Resend is checking the DNS records now. Reload this page in a minute to see the result.', 'owldraft-newsletter' ) );
	}

	/**
	 * Both or neither: a half-saved pair is worse than an unsaved one. Empty is
	 * allowed and means "not set up yet". Saved whatever Resend says: the
	 * signal next to each address tells whether it can send yet.
	 */
	private function save_addresses() {
		$changes = array();

		foreach ( Owldraft_Newsletter_Addresses::fields() as $which => $field ) {
			$value = isset( $_POST[ 'owldraft_newsletter_address_' . $which ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ 'owldraft_newsletter_address_' . $which ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in handle_post().

			if ( '' !== $value && ! is_email( $value ) ) {
				/* translators: %s: field label. */
				$this->notice( 'error', sprintf( __( '%s is not a valid email address. Nothing was saved.', 'owldraft-newsletter' ), $field['label'] ) );
				return;
			}

			$changes[ $which ] = strtolower( sanitize_email( $value ) );
		}

		Owldraft_Newsletter_Addresses::update( $changes );
		Owldraft_Newsletter_Email::update_postal_address( isset( $_POST['owldraft_newsletter_postal_address'] ) ? wp_unslash( $_POST['owldraft_newsletter_postal_address'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- checked in handle_post(), sanitized there.
		$this->notice( 'success', __( 'Addresses saved.', 'owldraft-newsletter' ) );
	}

	/**
	 * One real email through Resend. Nothing is checked here that Resend
	 * checks itself: an unverified domain comes back as Resend's own error.
	 */
	private function send_test() {
		// phpcs:disable WordPress.Security.NonceVerification -- checked in handle_post().
		$which = isset( $_POST['owldraft_newsletter_test_from'] ) ? sanitize_key( wp_unslash( $_POST['owldraft_newsletter_test_from'] ) ) : '';
		$to    = isset( $_POST['owldraft_newsletter_test_to'] ) ? sanitize_email( wp_unslash( $_POST['owldraft_newsletter_test_to'] ) ) : '';
		// phpcs:enable

		$from = Owldraft_Newsletter_Addresses::get( $which );

		if ( '' === $from ) {
			$this->notice( 'error', __( 'Save a sender address first.', 'owldraft-newsletter' ) );
			return;
		}

		if ( ! is_email( $to ) ) {
			$this->notice( 'error', __( 'Type the email address to send the test to.', 'owldraft-newsletter' ) );
			return;
		}

		$fields = Owldraft_Newsletter_Addresses::fields();
		$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$when   = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );

		/* translators: %s: site name. */
		$subject = sprintf( __( 'Test email from %s', 'owldraft-newsletter' ), $site );
		$lines   = array(
			__( 'If you are reading this in your inbox, this site can send email.', 'owldraft-newsletter' ),
			/* translators: 1: address label, e.g. "Newsletter email address". 2: the address. */
			sprintf( __( 'Sent from the %1$s, %2$s, through Resend.', 'owldraft-newsletter' ), strtolower( $fields[ $which ]['label'] ), $from ),
			/* translators: 1: site URL. 2: date and time. */
			sprintf( __( 'Sent by Owldraft Newsletter on %1$s at %2$s.', 'owldraft-newsletter' ), home_url( '/' ), $when ),
			__( 'Landed in spam? Mark it "Not spam", then check the domain\'s DNS records in Newsletter → Setup.', 'owldraft-newsletter' ),
		);

		$html = '<div style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:1.6;color:#1d2327;max-width:560px;margin:0 auto;padding:24px;">'
			. '<h1 style="font-size:22px;margin:0 0 16px;">' . esc_html( $subject ) . '</h1>';
		foreach ( $lines as $line ) {
			$html .= '<p style="margin:0 0 12px;">' . esc_html( $line ) . '</p>';
		}
		$html .= '</div>';

		$id = Owldraft_Newsletter_Resend::send_email(
			array(
				'from'    => $from,
				'to'      => $to,
				'subject' => $subject,
				'html'    => $html,
				'text'    => $subject . "\n\n" . implode( "\n\n", $lines ),
			)
		);

		if ( is_wp_error( $id ) ) {
			$this->notice( 'error', $id->get_error_message() );
			return;
		}

		/* translators: 1: recipient. 2: sender address. */
		$this->notice( 'success', sprintf( __( 'Sent to %1$s from %2$s. Check the inbox, and the spam folder too.', 'owldraft-newsletter' ), $to, $from ) );
		set_transient( 'owldraft_newsletter_last_test_' . get_current_user_id(), $id, 10 * MINUTE_IN_SECONDS );
	}

	/** The deliverability check: the test email, to check@owldraft.com. */
	private function start_check() {
		$which = isset( $_POST['owldraft_newsletter_test_from'] ) ? sanitize_key( wp_unslash( $_POST['owldraft_newsletter_test_from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked in handle_post().
		$from  = Owldraft_Newsletter_Addresses::get( $which );

		if ( '' === $from ) {
			$this->notice( 'error', __( 'Save a sender address first.', 'owldraft-newsletter' ) );
			return;
		}

		$result = Owldraft_Newsletter_Watch::start_check( $from );

		if ( is_wp_error( $result ) ) {
			$this->notice( 'error', $result->get_error_message() );
			return;
		}

		/* translators: %s: sender address. */
		$this->notice( 'success', sprintf( __( 'Check sent from %s. The result shows below in a few seconds.', 'owldraft-newsletter' ), $from ) );
	}

	/** Step 7: both boxes, each saved as ticked or not. */
	private function save_owldraft() {
		// phpcs:disable WordPress.Security.NonceVerification -- checked in handle_post().
		$watch   = ! empty( $_POST['owldraft_newsletter_watch'] );
		$reports = ! empty( $_POST['owldraft_newsletter_reports'] );
		// phpcs:enable

		$result = Owldraft_Newsletter_Watch::set_watching( $watch );
		Owldraft_Newsletter_Watch::set_reports( $reports );

		if ( is_wp_error( $result ) ) {
			$this->notice( 'error', $result->get_error_message() );
			return;
		}

		$this->notice( 'success', __( 'Saved.', 'owldraft-newsletter' ) );
	}

	private function run_setup() {
		$done = Owldraft_Newsletter_Setup::run();

		if ( is_wp_error( $done ) ) {
			$this->notice( 'error', $done->get_error_message() );
			return;
		}

		if ( ! array_sum( $done ) ) {
			$this->notice( 'success', __( 'Everything was already set up in Resend.', 'owldraft-newsletter' ) );
			return;
		}

		/* translators: 1: number created. 2: number updated. 3: number deleted. */
		$this->notice( 'success', sprintf( __( 'Resend is set up: %1$d created, %2$d updated, %3$d deleted.', 'owldraft-newsletter' ), $done['created'], $done['updated'], $done['deleted'] ) );
	}

	/* ---------------------------------------------------------------------
	 * Notices survive the redirect in a short per-user transient, so Resend's
	 * own error text never has to travel in a URL.
	 * ------------------------------------------------------------------ */

	private function notice( $type, $message ) {
		set_transient( 'owldraft_newsletter_notice_' . get_current_user_id(), array( $type, $message ), 60 );
	}

	private function print_notice() {
		$key    = 'owldraft_newsletter_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( ! is_array( $notice ) ) {
			return;
		}

		delete_transient( $key );

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( 'error' === $notice[0] ? 'error' : 'success' ),
			esc_html( $notice[1] )
		);
	}

	/* ---------------------------------------------------------------------
	 * Render.
	 * ------------------------------------------------------------------ */

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab       = self::tab();
		$connected = '' !== Owldraft_Newsletter_Resend::key();
		?>
		<div class="wrap owldraft-newsletter">
			<h1><?php esc_html_e( 'Owldraft Newsletter', 'owldraft-newsletter' ); ?></h1>

			<?php $this->print_notice(); ?>

			<nav class="nav-tab-wrapper owldraft-newsletter-tabs" aria-label="<?php esc_attr_e( 'Newsletter', 'owldraft-newsletter' ); ?>">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="nav-tab <?php echo $slug === $tab ? 'nav-tab-active' : ''; ?>" <?php echo $slug === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			switch ( $tab ) {
				case 'setup':
					$this->setup_tab( $connected );
					break;

				case Owldraft_Newsletter_Design_Admin::TAB:
					Owldraft_Newsletter_Design_Admin::render();
					break;

				default:
					$this->overview_tab( $connected );
			}
			?>
		</div>
		<?php
	}

	/* -- Tabs ------------------------------------------------------------ */

	private function setup_tab( $connected ) {
		$domain_id = isset( $_GET['domain'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_GET['domain'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only view.
		?>
		<h2 id="owldraft-newsletter-resend"><?php esc_html_e( '1. Resend', 'owldraft-newsletter' ); ?></h2>
		<?php $this->connection_form(); ?>

		<h2 id="owldraft-newsletter-domains" class="<?php echo $connected ? '' : 'owldraft-newsletter-locked'; ?>"><?php esc_html_e( '2. Domains', 'owldraft-newsletter' ); ?></h2>
		<?php
		if ( ! $connected ) {
			echo '<p class="description">' . esc_html__( 'Do step 1 first: your domains are read from your Resend account.', 'owldraft-newsletter' ) . '</p>';
		} elseif ( '' !== $domain_id ) {
			$this->domain_view( $domain_id );
		} else {
			$this->domains_list();
		}
		?>

		<h2 id="owldraft-newsletter-setup" class="<?php echo $connected ? '' : 'owldraft-newsletter-locked'; ?>"><?php esc_html_e( '3. Your list in Resend', 'owldraft-newsletter' ); ?></h2>
		<?php $this->setup_section( $connected ); ?>

		<h2 id="owldraft-newsletter-addresses"><?php esc_html_e( '4. Sender addresses', 'owldraft-newsletter' ); ?></h2>
		<?php $this->addresses_form(); ?>

		<h2 id="owldraft-newsletter-test" class="<?php echo $connected ? '' : 'owldraft-newsletter-locked'; ?>"><?php esc_html_e( '5. Test email', 'owldraft-newsletter' ); ?></h2>
		<?php $this->test_form( $connected ); ?>

		<h2 id="owldraft-newsletter-account"><?php esc_html_e( '6. Account page', 'owldraft-newsletter' ); ?></h2>
		<?php $this->account_section(); ?>

		<h2 id="owldraft-newsletter-owldraft"><?php esc_html_e( '7. Help from owldraft.com (optional)', 'owldraft-newsletter' ); ?></h2>
		<?php
		$this->owldraft_section();
	}

	private function overview_tab( $connected ) {
		$steps = $this->checklist( $connected );
		$done  = count( array_filter( wp_list_pluck( $steps, 'done' ) ) );

		if ( $done < count( $steps ) ) {
			$this->checklist_card( $steps, $done );
		} else {
			$active = Owldraft_Newsletter_Subscribers::counts()['active'];
			?>
			<p class="owldraft-newsletter-ready">
				<span class="owldraft-newsletter-pill is-ready">&#10003; <?php esc_html_e( 'Ready to send', 'owldraft-newsletter' ); ?></span>
				<?php
				/* translators: %s: number of subscribers. */
				echo esc_html( sprintf( _n( 'New posts are emailed to %s active subscriber when you publish them.', 'New posts are emailed to %s active subscribers when you publish them.', $active, 'owldraft-newsletter' ), number_format_i18n( $active ) ) );
				?>
				<a href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>"><?php esc_html_e( 'Write a post', 'owldraft-newsletter' ); ?></a>
			</p>
			<?php
		}

		$this->subscriber_numbers();
		$this->recent_newsletters();
	}

	/* -- Overview -------------------------------------------------------- */

	/**
	 * What is left before the first newsletter, in order. Local checks plus
	 * one Resend call (the domain list); the Setup tab checks Resend in full.
	 *
	 * @return array<string,array{label:string,hint:string,done:bool,url:string,action:string}>
	 */
	private function checklist( $connected ) {
		$domains = $connected ? Owldraft_Newsletter_Resend::domains() : array();
		$domains = is_wp_error( $domains ) ? array() : $domains;
		$ready   = array_filter( $domains, array( 'Owldraft_Newsletter_Resend', 'is_ready' ) );

		$senders = true;
		foreach ( Owldraft_Newsletter_Addresses::all() as $address ) {
			$senders = $senders && '' !== $address && Owldraft_Newsletter_Resend::sender_status( $address )['ready'];
		}

		return array(
			'resend'    => array(
				'label'  => __( 'Connect Resend', 'owldraft-newsletter' ),
				'hint'   => __( 'Your own Resend account sends every email. Paste an API key.', 'owldraft-newsletter' ),
				'done'   => $connected,
				'url'    => self::url( 'setup', array(), 'owldraft-newsletter-resend' ),
				'action' => __( 'Connect', 'owldraft-newsletter' ),
			),
			'domain'    => array(
				'label'  => __( 'Verify a sending domain', 'owldraft-newsletter' ),
				'hint'   => __( 'Add your domain to Resend and its DNS records where your DNS is managed.', 'owldraft-newsletter' ),
				'done'   => (bool) $ready,
				'url'    => self::url( 'setup', array(), 'owldraft-newsletter-domains' ),
				'action' => __( 'Add a domain', 'owldraft-newsletter' ),
			),
			'list'      => array(
				'label'  => __( 'Set up your list in Resend', 'owldraft-newsletter' ),
				'hint'   => __( 'One click: a segment, and the webhook that brings unsubscribes back.', 'owldraft-newsletter' ),
				'done'   => Owldraft_Newsletter_Setup::is_done() && Owldraft_Newsletter_Setup::has_key_property() && '' !== Owldraft_Newsletter_Webhook::link()['id'],
				'url'    => self::url( 'setup', array(), 'owldraft-newsletter-setup' ),
				'action' => __( 'Run setup', 'owldraft-newsletter' ),
			),
			'addresses' => array(
				'label'  => __( 'Choose sender addresses', 'owldraft-newsletter' ),
				'hint'   => $senders
					? __( 'Add the postal address printed in every newsletter\'s footer.', 'owldraft-newsletter' )
					: __( 'Both addresses on a verified domain, and the postal address for the footer.', 'owldraft-newsletter' ),
				'done'   => $senders && '' !== Owldraft_Newsletter_Email::postal_address(),
				'url'    => self::url( 'setup', array(), 'owldraft-newsletter-addresses' ),
				'action' => $senders ? __( 'Add postal address', 'owldraft-newsletter' ) : __( 'Set addresses', 'owldraft-newsletter' ),
			),
			'account'   => array(
				'label'  => __( 'Pick an account page', 'owldraft-newsletter' ),
				'hint'   => __( 'Where readers sign in and unsubscribe.', 'owldraft-newsletter' ),
				'done'   => (bool) Owldraft_Newsletter_Login::account_page_id(),
				'url'    => self::url( 'setup', array(), 'owldraft-newsletter-account' ),
				'action' => __( 'Pick a page', 'owldraft-newsletter' ),
			),
		);
	}

	private function checklist_card( array $steps, $done ) {
		$next = true;
		?>
		<div class="owldraft-newsletter-card">
			<h2>
				<?php esc_html_e( 'Get ready to send', 'owldraft-newsletter' ); ?>
				<span class="owldraft-newsletter-count">
					<?php
					/* translators: 1: steps done. 2: all steps. */
					echo esc_html( sprintf( __( '%1$d of %2$d done', 'owldraft-newsletter' ), $done, count( $steps ) ) );
					?>
				</span>
			</h2>
			<ol class="owldraft-newsletter-checklist">
				<?php foreach ( $steps as $step ) : ?>
					<li class="<?php echo $step['done'] ? 'is-done' : ''; ?>">
						<span class="owldraft-newsletter-check" aria-hidden="true"><?php echo $step['done'] ? '&#10003;' : ''; ?></span>
						<div>
							<strong><?php echo esc_html( $step['label'] ); ?></strong>
							<?php if ( $step['done'] ) : ?>
								<span class="screen-reader-text"><?php esc_html_e( '(done)', 'owldraft-newsletter' ); ?></span>
							<?php else : ?>
								<p class="description"><?php echo esc_html( $step['hint'] ); ?></p>
							<?php endif; ?>
						</div>
						<?php if ( ! $step['done'] ) : ?>
							<a class="button <?php echo $next ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $step['url'] ); ?>"><?php echo esc_html( $step['action'] ); ?></a>
							<?php $next = false; ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
		<?php
	}

	private function subscriber_numbers() {
		$counts = Owldraft_Newsletter_Subscribers::counts();
		$list   = admin_url( 'admin.php?page=' . Owldraft_Newsletter_Subscribers_Admin::SLUG );
		?>
		<h2><?php esc_html_e( 'Subscribers', 'owldraft-newsletter' ); ?></h2>
		<div class="owldraft-newsletter-numbers">
			<?php foreach ( Owldraft_Newsletter_Subscribers::statuses() as $status => $label ) : ?>
				<a class="owldraft-newsletter-number" href="<?php echo esc_url( add_query_arg( 'status', $status, $list ) ); ?>">
					<strong><?php echo esc_html( number_format_i18n( $counts[ $status ] ) ); ?></strong>
					<span><?php echo esc_html( $label ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>
		<p>
			<a href="<?php echo esc_url( $list ); ?>">
				<?php
				/* translators: %s: number of subscribers. */
				echo esc_html( sprintf( __( 'All subscribers (%s)', 'owldraft-newsletter' ), number_format_i18n( $counts['all'] ) ) );
				?>
			</a>
		</p>
		<?php
	}

	private function recent_newsletters() {
		$posts  = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 5,
				'meta_key'       => Owldraft_Newsletter_Send::META, // phpcs:ignore WordPress.DB.SlowDBQuery -- five posts, on one admin screen.
				'no_found_rows'  => true,
			)
		);
		$labels = array(
			'sent'    => __( 'Sent', 'owldraft-newsletter' ),
			'sending' => __( 'Sending', 'owldraft-newsletter' ),
			'failed'  => __( 'Failed', 'owldraft-newsletter' ),
		);
		?>
		<h2><?php esc_html_e( 'Latest newsletters', 'owldraft-newsletter' ); ?></h2>
		<?php if ( ! $posts ) : ?>
			<p class="description"><?php esc_html_e( 'None yet. Publish a post and it is emailed to your subscribers.', 'owldraft-newsletter' ); ?></p>
			<?php
			return;
		endif;
		?>
		<table class="widefat striped owldraft-newsletter-recent">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Email', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Status', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Sent to', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'When', 'owldraft-newsletter' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $posts as $post ) : ?>
					<?php
					$record = Owldraft_Newsletter_Send::record( $post->ID );
					$status = $record && isset( $labels[ $record['status'] ] ) ? $record['status'] : 'failed';
					?>
					<tr>
						<td>
							<strong><a href="<?php echo esc_url( get_edit_post_link( $post ) ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?></a></strong>
							<?php if ( ! empty( $record['broadcast'] ) ) : ?>
								<div class="row-actions visible">
									<a href="<?php echo esc_url( Owldraft_Newsletter_Resend::broadcast_url( $record['broadcast'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See it at Resend.com ↗', 'owldraft-newsletter' ); ?></a>
								</div>
							<?php endif; ?>
						</td>
						<td>
							<span class="owldraft-newsletter-pill <?php echo 'sent' === $status ? 'is-ready' : 'is-waiting'; ?>"><?php echo esc_html( $labels[ $status ] ); ?></span>
							<?php if ( 'failed' === $status && ! empty( $record['error'] ) ) : ?>
								<p class="description"><?php echo esc_html( $record['error'] ); ?></p>
							<?php endif; ?>
						</td>
						<td><?php echo isset( $record['count'] ) ? esc_html( number_format_i18n( (int) $record['count'] ) ) : '—'; ?></td>
						<td>
							<?php
							/* translators: %s: time ago, e.g. "5 mins". */
							echo ! empty( $record['time'] ) ? esc_html( sprintf( __( '%s ago', 'owldraft-newsletter' ), human_time_diff( (int) $record['time'] ) ) ) : '—';
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function form_open() {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<?php wp_nonce_field( self::ACTION ); ?>
		<?php
	}

	/* -- Step 1: the key ------------------------------------------------- */

	private function connection_form() {
		$key = Owldraft_Newsletter_Resend::key();

		$this->form_open();
		?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="owldraft-newsletter-api-key"><?php esc_html_e( 'API key', 'owldraft-newsletter' ); ?></label></th>
					<td>
						<?php if ( '' !== $key ) : ?>

							<?php // Connected is read-only: only a key that passed the check is ever stored. ?>
							<code><?php echo esc_html( Owldraft_Newsletter_Resend::mask( $key ) ); ?></code>
							<span class="owldraft-newsletter-pill is-ready"><?php esc_html_e( 'Connected', 'owldraft-newsletter' ); ?></span>

							<?php if ( Owldraft_Newsletter_Resend::key_is_constant() ) : ?>
								<p class="description"><?php esc_html_e( 'Set by OWLDRAFT_NEWSLETTER_RESEND_API_KEY in wp-config.php. Remove the constant to disconnect.', 'owldraft-newsletter' ); ?></p>
							<?php else : ?>
								<p>
									<button type="submit" class="button-link button-link-delete" name="owldraft_newsletter_do" value="disconnect"
										onclick="return confirm('<?php echo esc_js( __( 'Disconnect Resend? This site will stop sending email until a key is added again.', 'owldraft-newsletter' ) ); ?>');">
										<?php esc_html_e( 'Disconnect', 'owldraft-newsletter' ); ?>
									</button>
								</p>
							<?php endif; ?>

						<?php else : ?>

							<?php
							/* Never rendered with a value, and not type="password":
							   a password field makes Chrome offer to save the API
							   key as this site's login. Masking is CSS instead. */
							?>
							<input type="text" id="owldraft-newsletter-api-key" class="regular-text owldraft-newsletter-secret"
								name="owldraft_newsletter_api_key" value=""
								placeholder="re_…"
								spellcheck="false" autocomplete="off" autocapitalize="off" autocorrect="off"
								data-lpignore="true" data-1p-ignore data-bwignore />
							<button type="submit" class="button" name="owldraft_newsletter_do" value="connect"><?php esc_html_e( 'Connect', 'owldraft-newsletter' ); ?></button>
							<p class="description">
								<?php
								printf(
									/* translators: %s: link to Resend's API keys page. */
									esc_html__( 'A Full access key from your own Resend account: %s. It is checked with Resend before it is saved.', 'owldraft-newsletter' ),
									'<a href="https://resend.com/api-keys?new=true" target="_blank" rel="noopener noreferrer">' . esc_html__( 'create one', 'owldraft-newsletter' ) . '</a>'
								);
								?>
							</p>

						<?php endif; ?>
					</td>
				</tr>
			</table>
		</form>
		<?php
	}

	/* -- Step 2: domains ------------------------------------------------- */

	private function status_pill( array $domain ) {
		printf(
			'<span class="owldraft-newsletter-pill %1$s">%2$s</span>',
			Owldraft_Newsletter_Resend::is_ready( $domain ) ? 'is-ready' : 'is-waiting',
			esc_html( Owldraft_Newsletter_Resend::status_label( $domain ) )
		);
	}

	private function domains_list() {
		$domains = Owldraft_Newsletter_Resend::domains();

		if ( is_wp_error( $domains ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $domains->get_error_message() ) . '</p></div>';
			return;
		}

		$names   = wp_list_pluck( $domains, 'name' );
		$suggest = isset( $_GET['add'] ) ? Owldraft_Newsletter_Resend::clean_domain( sanitize_text_field( wp_unslash( $_GET['add'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- prefill only.
		$suggest = '' !== $suggest ? $suggest : Owldraft_Newsletter_Resend::site_domain();
		?>
		<p><?php esc_html_e( 'The domains in your Resend account. Email can only be sent from a domain that is ready.', 'owldraft-newsletter' ); ?></p>

		<?php if ( $domains ) : ?>
			<table class="widefat striped owldraft-newsletter-domains">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Domain', 'owldraft-newsletter' ); ?></th>
						<th><?php esc_html_e( 'Status', 'owldraft-newsletter' ); ?></th>
						<th><?php esc_html_e( 'Region', 'owldraft-newsletter' ); ?></th>
						<th><?php esc_html_e( 'Added', 'owldraft-newsletter' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $domains as $domain ) : ?>
						<?php $id = self::clean_id( isset( $domain['id'] ) ? $domain['id'] : '' ); ?>
						<tr>
							<td>
								<strong><a href="<?php echo esc_url( self::domain_url( $id ) ); ?>"><?php echo esc_html( $domain['name'] ); ?></a></strong>
								<div class="row-actions visible">
									<a href="<?php echo esc_url( self::domain_url( $id ) ); ?>"><?php esc_html_e( 'DNS records & settings', 'owldraft-newsletter' ); ?></a>
									|
									<a href="<?php echo esc_url( Owldraft_Newsletter_Resend::delete_url( $id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Delete in Resend ↗', 'owldraft-newsletter' ); ?></a>
								</div>
							</td>
							<td>
								<?php $this->status_pill( $domain ); ?>
								<?php if ( ! Owldraft_Newsletter_Resend::dmarc( $domain )['found'] ) : ?>
									<a class="owldraft-newsletter-pill is-waiting" href="<?php echo esc_url( self::url( 'setup', array( 'domain' => $id ), 'owldraft-newsletter-dmarc' ) ); ?>"><?php esc_html_e( 'No DMARC', 'owldraft-newsletter' ); ?></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( isset( $domain['region'] ) ? $domain['region'] : '' ); ?></td>
							<td><?php echo esc_html( isset( $domain['created_at'] ) ? mysql2date( get_option( 'date_format' ), $domain['created_at'] ) : '' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No domains in this Resend account yet. Add the one you will send from.', 'owldraft-newsletter' ); ?></p>
		<?php endif; ?>

		<?php $this->form_open(); ?>
			<input type="hidden" name="owldraft_newsletter_do" value="add_domain" />
			<p class="owldraft-newsletter-add">
				<label for="owldraft-newsletter-domain-name"><strong><?php esc_html_e( 'Add a domain', 'owldraft-newsletter' ); ?></strong></label><br />
				<input type="text" id="owldraft-newsletter-domain-name" class="regular-text" name="owldraft_newsletter_domain_name"
					value="<?php echo esc_attr( in_array( $suggest, $names, true ) ? '' : $suggest ); ?>"
					placeholder="example.com" spellcheck="false" autocapitalize="off" />
				<button type="submit" class="button"><?php esc_html_e( 'Add to Resend', 'owldraft-newsletter' ); ?></button>
			</p>
			<p class="description"><?php esc_html_e( 'Resend then gives you a few DNS records to add where your domain\'s DNS is managed (Cloudflare, your registrar…).', 'owldraft-newsletter' ); ?></p>
		</form>
		<?php
	}

	private function domain_view( $id ) {
		$domain = Owldraft_Newsletter_Resend::domain( $id );

		echo '<p><a href="' . esc_url( self::url( 'setup', array(), 'owldraft-newsletter-domains' ) ) . '">' . esc_html__( '← All domains', 'owldraft-newsletter' ) . '</a></p>';

		if ( is_wp_error( $domain ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $domain->get_error_message() ) . '</p></div>';
			return;
		}

		$records = isset( $domain['records'] ) && is_array( $domain['records'] ) ? $domain['records'] : array();
		$ready   = Owldraft_Newsletter_Resend::is_ready( $domain );
		$dmarc   = Owldraft_Newsletter_Resend::dmarc( $domain );
		?>
		<h3 class="owldraft-newsletter-domain-title">
			<?php echo esc_html( $domain['name'] ); ?>
			<?php $this->status_pill( $domain ); ?>
		</h3>

		<?php if ( ! $ready ) : ?>
			<p><?php esc_html_e( 'Add these records where this domain\'s DNS is managed, then press Check again. DNS can take a few minutes to a few hours to show up.', 'owldraft-newsletter' ); ?></p>
			<p class="description"><?php esc_html_e( 'On Cloudflare: set every record to DNS only (grey cloud). A proxied (orange) record makes the check fail.', 'owldraft-newsletter' ); ?></p>
		<?php endif; ?>

		<table class="widefat striped owldraft-newsletter-records">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Type', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Name', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Value', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Priority', 'owldraft-newsletter' ); ?></th>
					<th><?php esc_html_e( 'Status', 'owldraft-newsletter' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $records as $record ) : ?>
					<?php
					$name   = isset( $record['name'] ) && '' !== $record['name'] ? $record['name'] : '@';
					$value  = isset( $record['value'] ) ? (string) $record['value'] : '';
					$status = isset( $record['status'] ) ? (string) $record['status'] : '';
					?>
					<tr>
						<td><?php echo esc_html( isset( $record['type'] ) ? $record['type'] : '' ); ?></td>
						<td><?php $this->copyable( $name ); ?></td>
						<td class="owldraft-newsletter-value"><?php $this->copyable( $value ); ?></td>
						<td><?php echo esc_html( isset( $record['priority'] ) ? $record['priority'] : '' ); ?></td>
						<td><span class="owldraft-newsletter-pill <?php echo 'verified' === $status ? 'is-ready' : 'is-waiting'; ?>"><?php echo esc_html( str_replace( '_', ' ', $status ) ); ?></span></td>
					</tr>
				<?php endforeach; ?>
				<tr id="owldraft-newsletter-dmarc">
					<td>TXT</td>
					<?php if ( $dmarc['found'] ) : ?>
						<td><code>_dmarc.<?php echo esc_html( $dmarc['host'] ); ?></code></td>
						<td class="owldraft-newsletter-value"><code><?php echo esc_html( $dmarc['value'] ); ?></code></td>
						<td></td>
						<td><span class="owldraft-newsletter-pill is-ready"><?php esc_html_e( 'DMARC found', 'owldraft-newsletter' ); ?></span></td>
					<?php else : ?>
						<td><?php $this->copyable( $dmarc['name'] ); ?></td>
						<td class="owldraft-newsletter-value"><?php $this->copyable( Owldraft_Newsletter_Resend::DMARC_SUGGESTED ); ?></td>
						<td></td>
						<td><span class="owldraft-newsletter-pill is-waiting"><?php esc_html_e( 'Recommended', 'owldraft-newsletter' ); ?></span></td>
					<?php endif; ?>
				</tr>
			</tbody>
		</table>

		<?php if ( ! $dmarc['found'] ) : ?>
			<p class="description owldraft-newsletter-dmarc-note">
				<?php esc_html_e( 'DMARC: not needed to send, so Resend does not check it, but Gmail and Yahoo trust a domain more with one, and require it once you send over 5,000 emails a day. p=none never blocks anything: it only tells inboxes this domain checks its mail. One record on your root domain covers every subdomain too. Just added it? It can take up to 30 minutes to show here.', 'owldraft-newsletter' ); ?>
			</p>
		<?php endif; ?>

		<?php $this->form_open(); ?>
			<input type="hidden" name="owldraft_newsletter_domain_id" value="<?php echo esc_attr( $id ); ?>" />
			<p>
				<button type="submit" class="button <?php echo $ready ? '' : 'button-primary'; ?>" name="owldraft_newsletter_do" value="verify_domain"><?php esc_html_e( 'Check again', 'owldraft-newsletter' ); ?></button>
				<a class="owldraft-newsletter-resend-link" href="https://resend.com/domains" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See all domains at Resend.com ↗', 'owldraft-newsletter' ); ?></a>
			</p>
		</form>

		<p class="owldraft-newsletter-delete">
			<?php
			printf(
				/* translators: %s: link to the domain in Resend's dashboard. */
				esc_html__( 'To delete this domain, do it in %s. This plugin never deletes domains: your Resend account may send for other sites too.', 'owldraft-newsletter' ),
				'<a href="' . esc_url( Owldraft_Newsletter_Resend::delete_url( $id ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Resend ↗', 'owldraft-newsletter' ) . '</a>'
			);
			?>
		</p>
		<?php
	}

	/* -- Step 3: sender addresses ---------------------------------------- */

	private function addresses_form() {
		$addresses = Owldraft_Newsletter_Addresses::all();

		$this->form_open();
		?>
			<input type="hidden" name="owldraft_newsletter_do" value="addresses" />
			<table class="form-table" role="presentation">
				<?php foreach ( Owldraft_Newsletter_Addresses::fields() as $which => $field ) : ?>
					<tr>
						<th scope="row"><label for="owldraft-newsletter-address-<?php echo esc_attr( $which ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
						<td>
							<input type="email" id="owldraft-newsletter-address-<?php echo esc_attr( $which ); ?>" class="regular-text"
								name="owldraft_newsletter_address_<?php echo esc_attr( $which ); ?>"
								value="<?php echo esc_attr( $addresses[ $which ] ); ?>"
								placeholder="<?php echo esc_attr( Owldraft_Newsletter_Addresses::suggestion( $which ) ); ?>"
								spellcheck="false" autocomplete="off" />
							<?php $this->address_signal( $addresses[ $which ] ); ?>
							<p class="description"><?php echo esc_html( $field['help'] ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="owldraft-newsletter-postal-address"><?php esc_html_e( 'Postal address', 'owldraft-newsletter' ); ?></label></th>
					<td>
						<textarea id="owldraft-newsletter-postal-address" class="regular-text" name="owldraft_newsletter_postal_address" rows="3"
							placeholder="<?php esc_attr_e( "Your name or business\nStreet, city, postcode\nCountry", 'owldraft-newsletter' ); ?>"><?php echo esc_textarea( Owldraft_Newsletter_Email::postal_address() ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Printed in the footer of every newsletter. Anti-spam laws (CAN-SPAM in the US, CASL in Canada) ask for a real postal address; a PO box is fine.', 'owldraft-newsletter' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="description">
				<?php
				printf(
					/* translators: %s: the site name. */
					esc_html__( 'Emails are sent from “%s”, your site\'s name.', 'owldraft-newsletter' ),
					esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) )
				);
				?>
			</p>
			<?php submit_button( __( 'Save addresses', 'owldraft-newsletter' ) ); ?>
		</form>
		<?php
	}

	/**
	 * The signal next to an address: can it send right now, and if not, the
	 * one step that fixes it. Read live from Resend on every page load.
	 */
	private function address_signal( $email ) {
		if ( '' === $email ) {
			return;
		}

		$status = Owldraft_Newsletter_Resend::sender_status( $email );
		$name   = Owldraft_Newsletter_Addresses::domain_of( $email );
		$id     = isset( $status['domain']['id'] ) ? self::clean_id( $status['domain']['id'] ) : '';
		$link   = '';

		switch ( $status['reason'] ) {
			case 'ready':
				$text = __( 'Can send via Resend', 'owldraft-newsletter' );
				break;

			case 'no_key':
				$text = __( 'Can\'t send yet: connect Resend in Setup', 'owldraft-newsletter' );
				break;

			case 'no_domain':
				/* translators: %s: domain name. */
				$text = sprintf( __( 'Can\'t send yet: %s is not in your Resend account', 'owldraft-newsletter' ), $name );
				$link = sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url( 'setup', array( 'add' => $name ), 'owldraft-newsletter-domain-name' ) ), esc_html__( 'Add it in Setup', 'owldraft-newsletter' ) );
				break;

			case 'not_ready':
				/* translators: 1: domain name. 2: its status, e.g. "Not ready: waiting for DNS". */
				$text = sprintf( __( 'Can\'t send yet: %1$s is %2$s', 'owldraft-newsletter' ), $name, lcfirst( Owldraft_Newsletter_Resend::status_label( $status['domain'] ) ) );
				$link = sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::domain_url( $id ) ), esc_html__( 'See its DNS records', 'owldraft-newsletter' ) );
				break;

			default:
				/* translators: %s: error message. */
				$text = sprintf( __( 'Could not ask Resend: %s', 'owldraft-newsletter' ), $status['error'] );
		}

		printf(
			'<p class="owldraft-newsletter-signal"><span class="owldraft-newsletter-pill %1$s">%2$s %3$s</span> %4$s</p>',
			$status['ready'] ? 'is-ready' : 'is-waiting',
			$status['ready'] ? '&#10003;' : '&#9888;',
			esc_html( $text ),
			wp_kses_post( $link )
		);
	}

	/* -- Step 4: test email ---------------------------------------------- */

	private function test_form( $connected ) {
		if ( ! $connected ) {
			printf(
				'<p class="description">%s</p>',
				sprintf(
					/* translators: %s: link to the Setup tab. */
					esc_html__( '%s first: the test goes out through your Resend account.', 'owldraft-newsletter' ),
					'<a href="' . esc_url( self::url( 'setup', array(), 'owldraft-newsletter-resend' ) ) . '">' . esc_html__( 'Connect Resend in Setup', 'owldraft-newsletter' ) . '</a>'
				)
			);
			return;
		}

		$addresses = array_filter( Owldraft_Newsletter_Addresses::all() );

		if ( ! $addresses ) {
			echo '<p class="description">' . esc_html__( 'Save an address to send from above first.', 'owldraft-newsletter' ) . '</p>';
			return;
		}

		$fields = Owldraft_Newsletter_Addresses::fields();
		$last   = get_transient( 'owldraft_newsletter_last_test_' . get_current_user_id() );

		$this->form_open();
		?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="owldraft-newsletter-test-from"><?php esc_html_e( 'From', 'owldraft-newsletter' ); ?></label></th>
					<td>
						<select id="owldraft-newsletter-test-from" name="owldraft_newsletter_test_from">
							<?php foreach ( $addresses as $which => $address ) : ?>
								<option value="<?php echo esc_attr( $which ); ?>" <?php selected( 'nl', $which ); ?>>
									<?php echo esc_html( $address . ' (' . $fields[ $which ]['label'] . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="owldraft-newsletter-test-to"><?php esc_html_e( 'To', 'owldraft-newsletter' ); ?></label></th>
					<td>
						<input type="email" id="owldraft-newsletter-test-to" class="regular-text" name="owldraft_newsletter_test_to"
							value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" spellcheck="false" />
						<p class="description"><?php esc_html_e( 'Use an inbox you read, ideally Gmail: it is the strictest about spam.', 'owldraft-newsletter' ); ?></p>
					</td>
				</tr>
			</table>
			<p>
				<button type="submit" class="button button-primary" name="owldraft_newsletter_do" value="test_email"><?php esc_html_e( 'Send test email', 'owldraft-newsletter' ); ?></button>
				<?php if ( $last ) : ?>
					<a class="owldraft-newsletter-resend-link" href="<?php echo esc_url( Owldraft_Newsletter_Resend::email_url( $last ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See the last test at Resend.com ↗', 'owldraft-newsletter' ); ?></a>
				<?php endif; ?>
			</p>

			<h3><?php esc_html_e( 'Deliverability check', 'owldraft-newsletter' ); ?></h3>
			<p>
				<button type="submit" class="button" name="owldraft_newsletter_do" value="check_deliverability"><?php esc_html_e( 'Check deliverability', 'owldraft-newsletter' ); ?></button>
			</p>
			<p class="description">
				<?php
				printf(
					/* translators: %s: the check address. */
					esc_html__( 'Sends the test from the address above to %s instead, and shows what the receiving server saw: SPF, DKIM and DMARC. Your inbox can\'t show you that. Only the test email and your site\'s address go to owldraft.com.', 'owldraft-newsletter' ),
					'<code>' . esc_html( Owldraft_Newsletter_Watch::CHECK_TO ) . '</code>'
				);
				?>
			</p>
		</form>
		<?php
		$this->check_result();
	}

	/** The last deliverability check: waiting (the screen polls), arrived, or lost. */
	private function check_result() {
		$check = Owldraft_Newsletter_Watch::check();

		if ( ! $check ) {
			return;
		}

		if ( 'waiting' === $check['state'] ) {
			printf(
				'<p class="owldraft-newsletter-check" data-owldraft-newsletter-check><span class="spinner is-active"></span> %s</p>',
				/* translators: %s: sender address. */
				esc_html( sprintf( __( 'Waiting for the check email from %s to arrive…', 'owldraft-newsletter' ), $check['from'] ) )
			);
			return;
		}

		if ( 'lost' === $check['state'] ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				/* translators: %s: sender address. */
				esc_html( sprintf( __( 'The check email from %s never arrived. Resend may have refused it: look under Emails at Resend.com, then check the domain\'s DNS records in step 2.', 'owldraft-newsletter' ), $check['from'] ) )
			);
			return;
		}
		?>
		<table class="widefat striped owldraft-newsletter-check">
			<caption>
				<?php
				/* translators: 1: sender address. 2: time ago, e.g. "5 mins". */
				echo esc_html( sprintf( __( 'From %1$s, %2$s ago', 'owldraft-newsletter' ), $check['from'], human_time_diff( (int) $check['time'] ) ) );
				?>
			</caption>
			<tbody>
				<?php foreach ( Owldraft_Newsletter_Watch::explain( $check['result'] ) as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
						<td><span class="owldraft-newsletter-pill <?php echo $row['ok'] ? 'is-ready' : 'is-waiting'; ?>"><?php echo esc_html( $row['value'] ); ?></span></td>
						<td><?php echo esc_html( $row['help'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/* -- Step 7: help from owldraft.com --------------------------------- */

	private function owldraft_section() {
		$this->form_open();
		?>
			<input type="hidden" name="owldraft_newsletter_do" value="owldraft" />
			<p><?php esc_html_e( 'Two ways for the plugin\'s makers to keep an eye on your sending. Both are off until you tick them, and you can untick them any time.', 'owldraft-newsletter' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Watch subscriber', 'owldraft-newsletter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="owldraft_newsletter_watch" value="1" <?php checked( Owldraft_Newsletter_Watch::is_watching() ); ?> />
							<?php
							printf(
								/* translators: %s: the watch address. */
								esc_html__( 'Add %s to my list', 'owldraft-newsletter' ),
								'<code>' . esc_html( Owldraft_Newsletter_Watch::SUBSCRIBER ) . '</code>'
							);
							?>
						</label>
						<p class="description"><?php esc_html_e( 'It gets every newsletter, like any reader. If one does not arrive, or arrives failing SPF, DKIM or DMARC, we reply to it and tell you. It counts as one subscriber, at Resend too. Unticking it deletes it from your list.', 'owldraft-newsletter' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Send reports', 'owldraft-newsletter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="owldraft_newsletter_reports" value="1" <?php checked( Owldraft_Newsletter_Watch::reports_on() ); ?> />
							<?php esc_html_e( 'Tell owldraft.com after each newsletter goes out, or fails to', 'owldraft-newsletter' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Your site\'s address, the plugin version, the domain you send from, how many subscribers it went to, and Resend\'s error if it failed. Never a subscriber\'s address, never the post. With the watch subscriber, it is how we know a newsletter should have arrived; on its own, it shows us send errors to fix before you have to report them.', 'owldraft-newsletter' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to owldraft.com's privacy policy. */
					esc_html__( 'What owldraft.com keeps, and for how long: %s.', 'owldraft-newsletter' ),
					'<a href="https://owldraft.com/privacy-policy/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'privacy policy', 'owldraft-newsletter' ) . '</a>'
				);
				?>
			</p>
			<?php submit_button( __( 'Save', 'owldraft-newsletter' ) ); ?>
		</form>
		<?php
	}

	/* -- Step 5: setup -------------------------------------------------- */

	private function setup_section( $connected ) {
		if ( ! $connected ) {
			echo '<p class="description">' . esc_html__( 'Do step 1 first: the segment is made in your Resend account.', 'owldraft-newsletter' ) . '</p>';
			return;
		}

		$status = Owldraft_Newsletter_Setup::status();

		if ( is_wp_error( $status ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $status->get_error_message() ) . '</p></div>';
			return;
		}

		$complete = Owldraft_Newsletter_Setup::is_complete( $status );
		$labels   = array(
			'ready'   => __( 'Ready', 'owldraft-newsletter' ),
			'missing' => __( 'Not in Resend yet', 'owldraft-newsletter' ),
		);
		?>
		<p><?php esc_html_e( 'How your list is organised in Resend. WordPress decides; Resend follows.', 'owldraft-newsletter' ); ?></p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Segment', 'owldraft-newsletter' ); ?></th>
				<td>
					<strong><?php echo esc_html( $status['segment'] ? $status['segment']['name'] : Owldraft_Newsletter_Setup::segment_name() ); ?></strong>
					<span class="owldraft-newsletter-pill <?php echo $status['segment'] ? 'is-ready' : 'is-waiting'; ?>"><?php echo esc_html( $status['segment'] ? $labels['ready'] : $labels['missing'] ); ?></span>
					<p class="description"><?php esc_html_e( 'Every subscriber is in it, and every newsletter is sent to it.', 'owldraft-newsletter' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Unsubscribe links', 'owldraft-newsletter' ); ?></th>
				<td>
					<code><?php echo esc_html( Owldraft_Newsletter_Setup::KEY_PROPERTY ); ?></code>
					<span class="owldraft-newsletter-pill <?php echo $status['key'] ? 'is-ready' : 'is-waiting'; ?>"><?php echo esc_html( $status['key'] ? $labels['ready'] : $labels['missing'] ); ?></span>
					<p class="description"><?php esc_html_e( 'A contact property holding each reader\'s own key, so the Unsubscribe link in every newsletter unsubscribes them in one click, on your site.', 'owldraft-newsletter' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Webhook', 'owldraft-newsletter' ); ?></th>
				<td>
					<?php
					$hook  = $status['webhook'];
					$last  = Owldraft_Newsletter_Webhook::last();
					$hooks = array(
						'ready'   => $labels['ready'],
						'update'  => __( 'Out of date: will be fixed', 'owldraft-newsletter' ),
						'missing' => $labels['missing'],
					);
					?>
					<code><?php echo esc_html( Owldraft_Newsletter_Webhook::endpoint() ); ?></code>
					<span class="owldraft-newsletter-pill <?php echo 'ready' === $hook['state'] ? 'is-ready' : 'is-waiting'; ?>"><?php echo esc_html( $hooks[ $hook['state'] ] ); ?></span>
					<?php if ( $hook['webhook'] ) : ?>
						· <a href="<?php echo esc_url( 'https://resend.com/webhooks/' . rawurlencode( $hook['webhook']['id'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See it at Resend.com ↗', 'owldraft-newsletter' ); ?></a>
					<?php endif; ?>
					<p class="description">
						<?php esc_html_e( 'How bounces, spam complaints and unsubscribes at Resend come back to your Subscribers list, within seconds. An unsubscribe always wins.', 'owldraft-newsletter' ); ?>
						<?php if ( $last ) : ?>
							<br />
							<?php
							/* translators: 1: time ago, e.g. "5 mins". 2: event type, e.g. contact.updated. 3: what came of it. */
							echo esc_html( sprintf( __( 'Last event: %1$s ago, %2$s (%3$s).', 'owldraft-newsletter' ), human_time_diff( $last['time'] ), $last['type'], $last['result'] ) );
							?>
						<?php endif; ?>
					</p>
				</td>
			</tr>
		</table>

		<?php $this->form_open(); ?>
			<input type="hidden" name="owldraft_newsletter_do" value="setup" />
			<p>
				<?php if ( $complete ) : ?>
					<span class="owldraft-newsletter-pill is-ready owldraft-newsletter-done">&#10003; <?php esc_html_e( 'Everything is set up', 'owldraft-newsletter' ); ?></span>
					<button type="submit" class="button"><?php esc_html_e( 'Run setup again', 'owldraft-newsletter' ); ?></button>
				<?php else : ?>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Run setup', 'owldraft-newsletter' ); ?></button>
				<?php endif; ?>
				<a class="owldraft-newsletter-resend-link" href="https://resend.com/audience" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See your audience at Resend.com ↗', 'owldraft-newsletter' ); ?></a>
			</p>
		</form>
		<?php
	}

	/* -- Step 6: account page -------------------------------------------- */

	private function account_section() {
		$page = Owldraft_Newsletter_Login::account_page_id();
		$post = $page ? get_post( $page ) : null;
		?>
		<p><?php esc_html_e( 'Where readers sign in and unsubscribe. They land here after confirming, and every subscribe form links here once they are signed in.', 'owldraft-newsletter' ); ?></p>

		<?php $this->form_open(); ?>
			<input type="hidden" name="owldraft_newsletter_do" value="account_page" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="owldraft-newsletter-account-page"><?php esc_html_e( 'Page', 'owldraft-newsletter' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'name'              => 'owldraft_newsletter_account_page',
								'id'                => 'owldraft-newsletter-account-page',
								'selected'          => absint( $page ),
								'show_option_none'  => esc_html__( '— None —', 'owldraft-newsletter' ),
								'option_none_value' => '0',
							)
						);
						?>
						<button type="submit" class="button"><?php esc_html_e( 'Save', 'owldraft-newsletter' ); ?></button>
						<?php if ( $post ) : ?>
							<a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank"><?php esc_html_e( 'View', 'owldraft-newsletter' ); ?></a>
							· <a href="<?php echo esc_url( get_edit_post_link( $post ) ); ?>"><?php esc_html_e( 'Edit', 'owldraft-newsletter' ); ?></a>
						<?php endif; ?>
						<p class="description">
							<?php
							esc_html_e( 'Any page works. The account panel is added after the page\'s content.', 'owldraft-newsletter' );
							?>
						</p>
					</td>
				</tr>
			</table>
		</form>

		<?php if ( ! $post ) : ?>
			<?php $this->form_open(); ?>
				<input type="hidden" name="owldraft_newsletter_do" value="account_create" />
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create an Account page', 'owldraft-newsletter' ); ?></button></p>
			</form>
		<?php endif; ?>
		<?php
	}

	/** A value with a Copy button, since every DNS record gets pasted somewhere else. */
	private function copyable( $text ) {
		printf(
			'<code>%1$s</code> <button type="button" class="button-link owldraft-newsletter-copy" data-copy="%2$s">%3$s</button>',
			esc_html( $text ),
			esc_attr( $text ),
			esc_html__( 'Copy', 'owldraft-newsletter' )
		);
	}
}
