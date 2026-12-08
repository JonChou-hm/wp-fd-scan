<?php
defined( 'ABSPATH' ) || exit;

class Primores_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu_last' ), 20 ); // Import goes at the bottom, under Settings.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_primores_save_settings', array( __CLASS__, 'save_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PRIMORES_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ), 20 );
	}

	/** Whether Primo Reservations Pro (sold separately by Republic Salad) is active. */
	public static function has_pro() {
		return defined( 'PRIMORES_PRO_VERSION' );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=primores-settings' ) ) . '">' . esc_html__( 'Settings', 'primo-reservations' ) . '</a>' );
		if ( ! self::has_pro() ) {
			$links[] = '<a href="' . esc_url( PRIMORES_UPGRADE_URL ) . '" target="_blank" rel="noopener" style="font-weight:600">' . esc_html__( 'Go Pro', 'primo-reservations' ) . '</a>';
		}
		return $links;
	}

	/** "Primo Reservations by Republic Salad" at the bottom of the plugin's own admin screens. */
	public static function footer_text( $text ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'primores' ) ) {
			return $text;
		}
		return sprintf(
			/* translators: 1: plugin name, 2: version, 3: link to Republic Salad */
			esc_html__( '%1$s %2$s · Developed by %3$s', 'primo-reservations' ),
			self::has_pro() ? esc_html__( 'Primo Reservations Pro', 'primo-reservations' ) : esc_html__( 'Primo Reservations', 'primo-reservations' ),
			esc_html( PRIMORES_VERSION ),
			'<a href="' . esc_url( PRIMORES_AUTHOR_URL ) . '" target="_blank" rel="noopener">Republic Salad</a>'
		);
	}

	public static function menu() {
		add_menu_page( __( 'Primo Reservations', 'primo-reservations' ), __( 'Primo Reservations', 'primo-reservations' ), Primores_Install::CAP_HOST, 'primores', array( __CLASS__, 'page_dashboard' ), 'dashicons-food', 26 );
		add_submenu_page( 'primores', __( 'Overview', 'primo-reservations' ), __( 'Overview', 'primo-reservations' ), Primores_Install::CAP_HOST, 'primores', array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( 'primores', __( 'Guests', 'primo-reservations' ), __( 'Guests', 'primo-reservations' ), Primores_Install::CAP_MANAGE, 'primores-guests', array( 'Primores_Guests', 'page' ) );
		add_submenu_page( 'primores', __( 'Floor Plan', 'primo-reservations' ), __( 'Floor Plan', 'primo-reservations' ), Primores_Install::CAP_MANAGE, 'primores-floor', array( __CLASS__, 'page_floor' ) );
		add_submenu_page( 'primores', __( 'Guest Emails', 'primo-reservations' ), __( 'Guest Emails', 'primo-reservations' ), Primores_Install::CAP_MANAGE, 'primores-emails', array( 'Primores_Email_Admin', 'page' ) );
		add_submenu_page( 'primores', __( 'Settings', 'primo-reservations' ), __( 'Settings', 'primo-reservations' ), Primores_Install::CAP_MANAGE, 'primores-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function menu_last() {
		add_submenu_page( 'primores', __( 'Import', 'primo-reservations' ), __( 'Import', 'primo-reservations' ), Primores_Install::CAP_MANAGE, 'primores-import', array( 'Primores_Import', 'page' ) );
		if ( ! self::has_pro() ) {
			add_submenu_page( 'primores', __( 'Primo Reservations Pro', 'primo-reservations' ), '<span style="color:#f0b849">' . esc_html__( 'Go Pro', 'primo-reservations' ) . '</span>', Primores_Install::CAP_MANAGE, 'primores-pro', array( __CLASS__, 'page_pro' ) );
		}
	}

	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'primores' ) ) {
			return;
		}
		wp_enqueue_style( 'primores-admin', PRIMORES_URL . 'assets/admin.css', array(), PRIMORES_VERSION );
		if ( false !== strpos( $hook, 'primores-emails' ) ) {
			wp_enqueue_media();
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'primores-email-admin', PRIMORES_URL . 'assets/email-admin.js', array( 'jquery', 'wp-color-picker', 'media-views' ), PRIMORES_VERSION, true );
			wp_localize_script( 'primores-email-admin', 'PRIMORES_EMAILS', array(
				'previewUrl' => esc_url_raw( rest_url( Primores_REST::NS . '/manage/email-preview' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'logoTitle'  => __( 'Email logo', 'primo-reservations' ),
			) );
		}
		if ( false !== strpos( $hook, 'primores-import' ) ) {
			wp_register_script( 'primores-import', PRIMORES_URL . 'assets/import.js', array(), PRIMORES_VERSION, true );
		}
		if ( false !== strpos( $hook, 'primores-settings' ) ) {
			wp_enqueue_media();
			wp_register_script( 'primores-app-icon', false, array( 'media-views' ), PRIMORES_VERSION, true );
			wp_enqueue_script( 'primores-app-icon' );
			wp_add_inline_script( 'primores-app-icon', self::app_icon_script() );
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script( 'wp-color-picker' );
			wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){ $(".hl-color").wpColorPicker(); });' );
		}
		if ( false !== strpos( $hook, 'primores-floor' ) ) {
			wp_enqueue_script( 'primores-floor', PRIMORES_URL . 'assets/floor-editor.js', array(), PRIMORES_VERSION, true );
			wp_localize_script( 'primores-floor', 'PRIMORES_FLOOR', array(
				'rest'  => esc_url_raw( rest_url( Primores_REST::NS ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			) );
		}
	}

	public static function notice() {
		$msg = isset( $_GET['hl_msg'] ) ? sanitize_key( wp_unslash( $_GET['hl_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view parameter; nothing is changed.
		$map = array(
			'saved'   => __( 'Saved.', 'primo-reservations' ),
			'deleted' => __( 'Deleted.', 'primo-reservations' ),
		);
		if ( isset( $map[ $msg ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $map[ $msg ] ) . '</p></div>';
		}
		$err = get_transient( 'primores_admin_error_' . get_current_user_id() );
		if ( $err ) {
			delete_transient( 'primores_admin_error_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( $err ) . '</p></div>';
		}
	}

	/* ---------------- Overview ---------------- */

	public static function page_dashboard() {
		$today = current_datetime()->format( 'Y-m-d' );
		$res   = Primores_DB::reservations_for_date( $today );
		$live  = array_filter( $res, function ( $r ) {
			return ! in_array( $r['status'], array( 'cancelled', 'no_show' ), true );
		} );
		$covers = array_sum( wp_list_pluck( $live, 'party_size' ) );
		$tables = Primores_DB::get_tables();
		$manage = current_user_can( Primores_Install::CAP_MANAGE );
		?>
		<div class="wrap hl-admin">
			<h1><?php echo self::has_pro() ? esc_html__( 'Primo Reservations Pro', 'primo-reservations' ) : esc_html__( 'Primo Reservations', 'primo-reservations' ); ?> <span class="hl-version">v<?php echo esc_html( PRIMORES_VERSION ); ?> · <?php esc_html_e( 'by Republic Salad', 'primo-reservations' ); ?></span></h1>
			<?php self::notice(); ?>
			<?php do_action( 'primores_overview_notices', $manage ); ?>
			<div class="hl-hero">
				<div>
					<h2><?php esc_html_e( 'Host Stand', 'primo-reservations' ); ?></h2>
					<p><?php esc_html_e( 'Take reservations, check guests in and seat tables. Open this on the iPad at the front door, then tap Share → Add to Home Screen.', 'primo-reservations' ); ?></p>
					<p><code><?php echo esc_html( Primores_Hoststand::url() ); ?></code></p>
				</div>
				<a class="button button-primary button-hero" href="<?php echo esc_url( Primores_Hoststand::url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Host Stand', 'primo-reservations' ); ?></a>
			</div>

			<div class="hl-cards">
				<div class="hl-stat"><b><?php echo (int) count( $live ); ?></b><span><?php esc_html_e( 'reservations today', 'primo-reservations' ); ?></span></div>
				<div class="hl-stat"><b><?php echo (int) $covers; ?></b><span><?php esc_html_e( 'covers today', 'primo-reservations' ); ?></span></div>
				<div class="hl-stat"><b><?php echo (int) count( $tables ); ?></b><span><?php esc_html_e( 'tables on floor plan', 'primo-reservations' ); ?></span></div>
				<?php do_action( 'primores_overview_stats' ); ?>
			</div>

			<?php if ( $manage ) : ?>
			<div class="hl-box">
				<h2><?php esc_html_e( 'Getting set up', 'primo-reservations' ); ?></h2>
				<ol class="hl-steps">
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=primores-settings' ) ); ?>"><?php esc_html_e( 'Set your hours, seating times and notification email', 'primo-reservations' ); ?></a></li>
					<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=primores-floor' ) ); ?>"><?php esc_html_e( 'Draw your floor plan (tables and seats)', 'primo-reservations' ); ?></a> <?php echo $tables ? '✓' : ''; ?></li>
					<li><?php esc_html_e( 'Add the booking form to a page: in Elementor search for the "Reservation Booking" widget, or use the shortcode', 'primo-reservations' ); ?> <code>[primores_booking]</code></li>
					<li><?php esc_html_e( 'Give front-of-house staff a WordPress login with the "Host (Reservations)" role. It opens the host stand and nothing else.', 'primo-reservations' ); ?> — <a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add user', 'primo-reservations' ); ?></a></li>
					<?php do_action( 'primores_overview_setup_steps' ); ?>
				</ol>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------- Floor plan ---------------- */

	public static function page_floor() {
		?>
		<div class="wrap hl-admin">
			<h1><?php esc_html_e( 'Floor Plan', 'primo-reservations' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Drag tables to match your dining room. Tap a table to change its name, seats and shape. "Online" tables can be booked from the website; others are kept for the host to assign. When no single table is big enough, tables placed next to each other (on the same floor plan) are pushed together automatically.', 'primo-reservations' ); ?></p>
			<div id="hl-floor-editor"><p><?php esc_html_e( 'Loading…', 'primo-reservations' ); ?></p></div>
		</div>
		<?php
	}

	/* ---------------- Go Pro ---------------- */

	/** What Primo Reservations Pro adds. Shown only while Pro is not installed. */
	public static function page_pro() {
		$features = array(
			array( __( 'Private dining room & chef’s table', 'primo-reservations' ), __( 'Their own booking forms with packages (e.g. $65 or $85 per person) that describe what’s included. Take requests to approve, or let guests book instantly; sell a chef’s counter by the seat.', 'primo-reservations' ) ),
			array( __( 'Analytics', 'primo-reservations' ), __( 'Covers, no-shows, first-time guests and booking pace, month over month and year over year, with CSV export.', 'primo-reservations' ) ),
			array( __( 'Special events', 'primo-reservations' ), __( 'Holidays, closures and ticketed dinners with their own times, capacity and photo cards on the booking form.', 'primo-reservations' ) ),
			array( __( 'Custom guest tags', 'primo-reservations' ), __( 'Create, rename, color and reorder the tags your hosts use (VIP, allergy, regular…).', 'primo-reservations' ) ),
		);
		?>
		<div class="wrap hl-admin hl-pro">
			<h1><?php esc_html_e( 'Primo Reservations Pro', 'primo-reservations' ); ?></h1>
			<p class="hl-pro-lead"><?php esc_html_e( 'Everything in the free version, plus the tools busier restaurants ask for. Pro is a separate add-on from Republic Salad, the developer of Primo Reservations; install it next to this plugin and your reservations, guests and settings stay exactly as they are.', 'primo-reservations' ); ?></p>
			<div class="hl-pro-grid">
				<?php foreach ( $features as $f ) : ?>
					<div class="hl-box"><h2><?php echo esc_html( $f[0] ); ?></h2><p><?php echo esc_html( $f[1] ); ?></p></div>
				<?php endforeach; ?>
			</div>
			<p><a class="button button-primary button-hero" href="<?php echo esc_url( PRIMORES_UPGRADE_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get Primo Reservations Pro', 'primo-reservations' ); ?></a></p>
			<p class="description"><?php esc_html_e( 'Opens republicsalad.com in a new tab.', 'primo-reservations' ); ?></p>
		</div>
		<?php
	}

	/* ---------------- Settings ---------------- */

	public static function page_settings() {
		$s    = Primores_Settings::all();
		$days = array( __( 'Sunday', 'primo-reservations' ), __( 'Monday', 'primo-reservations' ), __( 'Tuesday', 'primo-reservations' ), __( 'Wednesday', 'primo-reservations' ), __( 'Thursday', 'primo-reservations' ), __( 'Friday', 'primo-reservations' ), __( 'Saturday', 'primo-reservations' ) );
		$num  = function ( $name, $min, $max ) use ( $s ) {
			printf( '<input type="number" name="hl[%1$s]" min="%2$d" max="%3$d" value="%4$d" class="small-text">', esc_attr( $name ), (int) $min, (int) $max, (int) $s[ $name ] );
		};
		?>
		<div class="wrap hl-admin">
			<h1><?php esc_html_e( 'Reservation Settings', 'primo-reservations' ); ?></h1>
			<?php self::notice(); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="primores_save_settings">
				<?php wp_nonce_field( 'primores_save_settings' ); ?>

				<div class="hl-box">
					<h2><?php esc_html_e( 'Restaurant', 'primo-reservations' ); ?></h2>
					<table class="form-table">
						<tr><th><?php esc_html_e( 'Name', 'primo-reservations' ); ?></th><td><input type="text" class="regular-text" name="hl[restaurant_name]" value="<?php echo esc_attr( $s['restaurant_name'] ); ?>"></td></tr>
						<tr><th><?php esc_html_e( 'Phone', 'primo-reservations' ); ?></th><td><input type="text" class="regular-text" name="hl[phone]" value="<?php echo esc_attr( $s['phone'] ); ?>"><p class="description"><?php esc_html_e( 'Shown to guests for large parties and in emails.', 'primo-reservations' ); ?></p></td></tr>
						<tr><th><label for="hl-notify-email"><?php esc_html_e( 'Notification emails', 'primo-reservations' ); ?></label></th><td><input type="text" id="hl-notify-email" class="large-text" inputmode="email" autocomplete="off" name="hl[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>" placeholder="manager@yourrestaurant.com, host@yourrestaurant.com">
							<p class="description"><?php esc_html_e( 'Who gets an email when a guest books or cancels online. Add up to 10 addresses, separated by commas. Each person gets their own copy.', 'primo-reservations' ); ?></p></td></tr>
						<tr><th><?php esc_html_e( 'Emails', 'primo-reservations' ); ?></th><td>
							<label><input type="checkbox" name="hl[guest_emails]" value="1" <?php checked( $s['guest_emails'] ); ?>> <?php esc_html_e( 'Send confirmation & cancellation emails to guests', 'primo-reservations' ); ?></label><br>
							<label><input type="checkbox" name="hl[staff_emails]" value="1" <?php checked( $s['staff_emails'] ); ?>> <?php esc_html_e( 'Email the restaurant about new online bookings', 'primo-reservations' ); ?></label>
						</td></tr>
						<tr><th><?php esc_html_e( 'Marketing opt-in', 'primo-reservations' ); ?></th><td>
							<label><input type="checkbox" name="hl[optin_enabled]" value="1" <?php checked( $s['optin_enabled'] ); ?>> <?php esc_html_e( 'Show an "email me news & offers" checkbox on the booking form (unticked by default)', 'primo-reservations' ); ?></label><br>
							<input type="text" class="large-text" name="hl[optin_label]" value="<?php echo esc_attr( $s['optin_label'] ); ?>" placeholder="<?php echo esc_attr( Primores_Settings::optin_label() ); ?>">
							<p class="description"><?php esc_html_e( 'Checkbox wording. Leave blank for the default shown.', 'primo-reservations' ); ?></p>
						</td></tr>
						<tr><th><?php esc_html_e( 'Message on booking form', 'primo-reservations' ); ?></th><td><textarea name="hl[booking_message]" rows="2" class="large-text"><?php echo esc_textarea( $s['booking_message'] ); ?></textarea><p class="description"><?php esc_html_e( 'Optional, e.g. "We hold tables for 15 minutes."', 'primo-reservations' ); ?></p></td></tr>
					</table>
				</div>

				<div class="hl-box" id="app-icon">
					<h2><?php esc_html_e( 'iPad app icon', 'primo-reservations' ); ?></h2>
					<?php
					$icon_id  = (int) $s['app_icon'];
					$icon_url = Primores_Hoststand::icon_url( 180 );
					?>
					<div class="hl-appicon">
						<div class="hl-appicon-preview"><img id="hl-appicon-img" src="<?php echo esc_url( $icon_url ); ?>" alt="" width="90" height="90"><span><?php esc_html_e( 'Host Stand', 'primo-reservations' ); ?></span></div>
						<div>
							<p class="description"><?php esc_html_e( 'The icon the host stand gets when you add it to an iPad Home Screen. It is only used for the host stand, not your website. Use a square image, at least 512 × 512 pixels, with a solid background (the iPad rounds the corners and shows see-through areas as black).', 'primo-reservations' ); ?></p>
							<p id="hl-appicon-source" class="description"><em><?php echo $icon_id ? esc_html__( 'Using your own icon.', 'primo-reservations' ) : ( has_site_icon() ? esc_html__( 'No icon chosen, so the website’s Site Icon is used.', 'primo-reservations' ) : esc_html__( 'No icon chosen, so the built-in Primo icon is used.', 'primo-reservations' ) ); ?></em></p>
							<input type="hidden" name="hl[app_icon]" id="hl-appicon-id" value="<?php echo (int) $icon_id; ?>">
							<p>
								<button type="button" class="button" id="hl-appicon-pick"><?php echo $icon_id ? esc_html__( 'Change icon', 'primo-reservations' ) : esc_html__( 'Choose icon', 'primo-reservations' ); ?></button>
								<button type="button" class="button-link button-link-delete" id="hl-appicon-remove" <?php echo $icon_id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'primo-reservations' ); ?></button>
							</p>
							<p class="description"><?php esc_html_e( 'After saving, update each iPad: press and hold the Host Stand icon → Remove App (only the shortcut is removed), then open the host stand in Safari → Share → Add to Home Screen.', 'primo-reservations' ); ?></p>
						</div>
					</div>
				</div>

				<div class="hl-box">
					<h2><?php esc_html_e( 'Reservation hours', 'primo-reservations' ); ?></h2>
					<p class="description"><?php esc_html_e( 'First and last seating times for each service. Leave a day empty if you are closed. Add a second service for lunch + dinner.', 'primo-reservations' ); ?></p>
					<table class="widefat hl-hours">
						<thead><tr><th></th><th><?php esc_html_e( 'Service 1', 'primo-reservations' ); ?></th><th><?php esc_html_e( 'Service 2 (optional)', 'primo-reservations' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $days as $i => $label ) :
							$p = $s['hours'][ $i ] ?? array(); ?>
							<tr>
								<th><?php echo esc_html( $label ); ?></th>
								<?php for ( $k = 0; $k < 2; $k++ ) : ?>
									<td>
										<input type="time" name="hl[hours][<?php echo (int) $i; ?>][<?php echo (int) $k; ?>][start]" value="<?php echo esc_attr( $p[ $k ]['start'] ?? '' ); ?>">
										–
										<input type="time" name="hl[hours][<?php echo (int) $i; ?>][<?php echo (int) $k; ?>][end]" value="<?php echo esc_attr( $p[ $k ]['end'] ?? '' ); ?>">
									</td>
								<?php endfor; ?>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="hl-box">
					<h2><?php esc_html_e( 'Seating rules', 'primo-reservations' ); ?></h2>
					<table class="form-table">
						<tr><th><?php esc_html_e( 'Time slots every', 'primo-reservations' ); ?></th><td>
							<select name="hl[interval]"><?php foreach ( array( 10, 15, 20, 30 ) as $m ) : ?><option value="<?php echo (int) $m; ?>" <?php selected( (int) $s['interval'], $m ); ?>><?php echo (int) $m; ?> min</option><?php endforeach; ?></select>
						</td></tr>
						<tr><th><?php esc_html_e( 'How long tables are held', 'primo-reservations' ); ?></th><td>
							<?php esc_html_e( '1–2 guests', 'primo-reservations' ); ?> <?php $num( 'duration_small', 15, 600 ); ?> min &nbsp;
							<?php esc_html_e( '3–4 guests', 'primo-reservations' ); ?> <?php $num( 'duration_medium', 15, 600 ); ?> min &nbsp;
							<?php esc_html_e( '5+ guests', 'primo-reservations' ); ?> <?php $num( 'duration_large', 15, 600 ); ?> min
						</td></tr>
						<tr><th><?php esc_html_e( 'Largest party online', 'primo-reservations' ); ?></th><td><?php $num( 'max_party_online', 1, 100 ); ?> <span class="description"><?php esc_html_e( 'Bigger groups are asked to call.', 'primo-reservations' ); ?></span></td></tr>
						<tr><th><?php esc_html_e( 'Max guests arriving per time slot', 'primo-reservations' ); ?></th><td><?php $num( 'max_covers_slot', 0, 1000 ); ?> <span class="description"><?php esc_html_e( 'Paces the kitchen. 0 = no limit.', 'primo-reservations' ); ?></span></td></tr>
						<tr><th><?php esc_html_e( 'Book up to', 'primo-reservations' ); ?></th><td><?php $num( 'window_days', 1, 365 ); ?> <?php esc_html_e( 'days ahead', 'primo-reservations' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Minimum notice', 'primo-reservations' ); ?></th><td><?php $num( 'min_notice', 0, 10080 ); ?> <?php esc_html_e( 'minutes before the reservation', 'primo-reservations' ); ?></td></tr>
					</table>
				</div>
				<div class="hl-box" id="booking-colors">
					<h2><?php esc_html_e( 'Booking form colors', 'primo-reservations' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Colors for the booking form on your website (Elementor widget and shortcode). Leave a color empty to use the default. Colors set in an Elementor widget’s Style tab override these for that widget.', 'primo-reservations' ); ?></p>
					<table class="form-table hl-colors">
						<?php
						$group = '';
						$saved = (array) $s['colors'];
						foreach ( Primores_Settings::color_fields() as $k => $f ) :
							if ( $f[0] !== $group ) :
								$group = $f[0]; ?>
								<tr><th colspan="2" class="hl-color-group"><?php echo esc_html( $group ); ?></th></tr>
							<?php endif; ?>
							<tr><th><?php echo esc_html( $f[1] ); ?></th>
								<td><input type="text" class="hl-color" name="hl[colors][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $saved[ $k ] ?? '' ); ?>" data-default-color=""></td></tr>
						<?php endforeach; ?>
					</table>
				</div>
				<?php submit_button( __( 'Save settings', 'primo-reservations' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Media picker for the iPad app icon on the Settings page. */
	private static function app_icon_script() {
		$l = array(
			'title'  => __( 'iPad app icon', 'primo-reservations' ),
			'button' => __( 'Use this icon', 'primo-reservations' ),
			'change' => __( 'Change icon', 'primo-reservations' ),
			'choose' => __( 'Choose icon', 'primo-reservations' ),
			'own'    => __( 'Using your own icon. Save settings to apply.', 'primo-reservations' ),
			'reset'  => __( 'Icon removed. Save settings to go back to the default.', 'primo-reservations' ),
		);
		return '(function(){var L=' . wp_json_encode( $l ) . ',pick=document.getElementById("hl-appicon-pick");if(!pick)return;'
			. 'var rm=document.getElementById("hl-appicon-remove"),id=document.getElementById("hl-appicon-id"),img=document.getElementById("hl-appicon-img"),src=document.getElementById("hl-appicon-source"),orig=img.src,frame;'
			. 'pick.addEventListener("click",function(){if(!window.wp||!wp.media)return;frame=frame||wp.media({title:L.title,button:{text:L.button},library:{type:"image"},multiple:false});'
			. 'frame.off("select").on("select",function(){var a=frame.state().get("selection").first().toJSON();id.value=a.id;img.src=(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url);rm.hidden=false;pick.textContent=L.change;src.innerHTML="<em></em>";src.firstChild.textContent=L.own;});frame.open();});'
			. 'rm.addEventListener("click",function(){id.value=0;rm.hidden=true;pick.textContent=L.choose;src.innerHTML="<em></em>";src.firstChild.textContent=L.reset;});})();';
	}

	public static function save_settings() {
		if ( ! current_user_can( Primores_Install::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Not allowed.', 'primo-reservations' ), 403 );
		}
		check_admin_referer( 'primores_save_settings' );
		$input = isset( $_POST['hl'] ) ? wp_unslash( $_POST['hl'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every field is sanitized in Primores_Settings::sanitize() on the next line.
		$invalid = array();
		Primores_Settings::split_emails( $input['notify_email'] ?? '', $invalid );
		update_option( 'primores_settings', Primores_Settings::sanitize( (array) $input ) );
		if ( $invalid ) {
			/* translators: %s: the text that isn't a valid email address */
			set_transient( 'primores_admin_error_' . get_current_user_id(), sprintf( __( 'Settings saved, but these notification emails were left out because they are not valid addresses: %s', 'primo-reservations' ), implode( ', ', $invalid ) ), 60 );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=primores-settings&hl_msg=saved' ) );
		exit;
	}
}
