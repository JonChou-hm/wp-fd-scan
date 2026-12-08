<?php
/**
 * Optional import from Google Business Profile.
 *
 * The site owner connects their own Google Cloud project (one that Google
 * has approved for the Business Profile APIs) with OAuth. The plugin then
 * reads the reviews of one business location and keeps a local copy as
 * ordinary reviews with the source "Google".
 *
 * Nothing here runs unless the owner sets it up; the plugin makes no
 * request to Google otherwise. Each imported review stores Google's review
 * ID, so later syncs update rather than duplicate, and reviews that were
 * entered by hand before connecting are matched on the first run and
 * linked instead of being imported twice.
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WHOLEFEED_GOOGLE_OPTION   = 'wholefeed_google';
const WHOLEFEED_GOOGLE_CRON     = 'wholefeed_google_sync_event';
const WHOLEFEED_GOOGLE_SCOPE    = 'https://www.googleapis.com/auth/business.manage';
const WHOLEFEED_GOOGLE_AUTH     = 'https://accounts.google.com/o/oauth2/v2/auth';
const WHOLEFEED_GOOGLE_TOKEN    = 'https://oauth2.googleapis.com/token';
const WHOLEFEED_GOOGLE_REVOKE   = 'https://oauth2.googleapis.com/revoke';
const WHOLEFEED_GOOGLE_ACCOUNTS = 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts';
const WHOLEFEED_GOOGLE_LOCATION = 'https://mybusinessbusinessinformation.googleapis.com/v1/';
const WHOLEFEED_GOOGLE_REVIEWS  = 'https://mybusiness.googleapis.com/v4/';

/* ------------------------------------------------------------------
 * Option
 * ---------------------------------------------------------------- */

/**
 * Default connection settings.
 *
 * @return array
 */
function wholefeed_google_defaults() {
	return array(
		'client_id'       => '',
		'client_secret'   => '',
		'refresh_token'   => '',
		'access_token'    => '',
		'access_expires'  => 0,
		'account'         => '',
		'location'        => '',
		'location_title'  => '',
		'auto_sync'       => 0,
		'needs_reconnect' => 0,
		'first_sync_done' => 0,
		'skipped'         => array(),
		'last_sync'       => 0,
		'last_result'     => array(),
		'key_changed'     => 0,
		'plain_blocked'   => 0,
	);
}

/**
 * Settings that are private and therefore stored encrypted.
 *
 * @return string[]
 */
function wholefeed_google_private_keys() {
	return array( 'client_id', 'client_secret', 'refresh_token', 'access_token', 'account', 'location' );
}

/**
 * Credentials defined in wp-config.php, which take precedence and are
 * never written to the database.
 *
 * @return array Subset of client_id / client_secret.
 */
function wholefeed_google_constants() {
	$out = array();
	if ( defined( 'WHOLEFEED_GOOGLE_CLIENT_ID' ) && '' !== (string) WHOLEFEED_GOOGLE_CLIENT_ID ) {
		$out['client_id'] = (string) WHOLEFEED_GOOGLE_CLIENT_ID;
	}
	if ( defined( 'WHOLEFEED_GOOGLE_CLIENT_SECRET' ) && '' !== (string) WHOLEFEED_GOOGLE_CLIENT_SECRET ) {
		$out['client_secret'] = (string) WHOLEFEED_GOOGLE_CLIENT_SECRET;
	}
	return $out;
}

/**
 * Current connection settings, decrypted.
 *
 * If a private value cannot be decrypted (the site's security keys have
 * changed since it was saved) it comes back empty and key_changed is set,
 * so the page can ask the owner to enter the secret and reconnect.
 *
 * @return array
 */
function wholefeed_google_get() {
	$saved = get_option( WHOLEFEED_GOOGLE_OPTION, array() );
	$g     = wp_parse_args( is_array( $saved ) ? $saved : array(), wholefeed_google_defaults() );

	foreach ( wholefeed_google_private_keys() as $key ) {
		$stored = (string) $g[ $key ];

		// Saved by a version before encryption. While this server can
		// encrypt, it is read once and moved into encrypted storage (see
		// wholefeed_google_migrate_encryption()); while it can't, it is
		// never used, so a plain credential can't keep working unprotected.
		if ( '' !== $stored && ! wholefeed_is_encrypted( $stored ) && ! wholefeed_crypto_available() ) {
			$g[ $key ]          = '';
			$g['plain_blocked'] = 1;
			continue;
		}

		$plain = wholefeed_decrypt( $stored );
		if ( false === $plain ) {
			$plain            = '';
			$g['key_changed'] = 1;
		}
		$g[ $key ] = $plain;
	}

	return array_merge( $g, wholefeed_google_constants() );
}

/**
 * Merge values into the connection settings and save them, encrypting the
 * private ones.
 *
 * @param array $changes Keys to overwrite.
 * @return array The new settings, decrypted.
 */
function wholefeed_google_update( $changes ) {
	$saved = get_option( WHOLEFEED_GOOGLE_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();
	$new   = array_merge( wholefeed_google_get(), $changes );
	$store = $new;

	foreach ( wholefeed_google_private_keys() as $key ) {
		$old = isset( $saved[ $key ] ) ? (string) $saved[ $key ] : '';

		// A stored value this request cannot read or re-encrypt (keys changed,
		// encryption briefly unavailable) is kept as it is unless it is being
		// replaced on purpose, so saving an unrelated setting never wipes it.
		if ( ! array_key_exists( $key, $changes ) && '' !== $old && ( ! wholefeed_crypto_available() || false === wholefeed_decrypt( $old ) ) ) {
			$store[ $key ] = $old;
			continue;
		}

		$store[ $key ] = wholefeed_encrypt( $new[ $key ] );
	}

	// Worked out on every read; never stored.
	$store['key_changed']   = 0;
	$store['plain_blocked'] = 0;

	// Credentials from wp-config.php stay out of the database.
	foreach ( array_keys( wholefeed_google_constants() ) as $key ) {
		$store[ $key ] = '';
	}

	update_option( WHOLEFEED_GOOGLE_OPTION, $store, false );
	return array_merge( $new, wholefeed_google_constants() );
}

/**
 * Re-save private values that are not sealed with the current key: plain
 * values from before 2.4.3, and values sealed with an earlier key (for
 * example before security keys were added to wp-config.php).
 */
function wholefeed_google_migrate_encryption() {
	$saved = get_option( WHOLEFEED_GOOGLE_OPTION );

	if ( ! is_array( $saved ) || ! wholefeed_crypto_available() ) {
		return;
	}

	wholefeed_crypto_used_old_key( false );
	$g = wholefeed_google_get();

	if ( wholefeed_crypto_used_old_key() && ! $g['key_changed'] ) {
		wholefeed_google_update( array() );
		wholefeed_crypto_used_old_key( false );
		return;
	}

	foreach ( wholefeed_google_private_keys() as $key ) {
		if ( ! empty( $saved[ $key ] ) && ! wholefeed_is_encrypted( $saved[ $key ] ) ) {
			wholefeed_google_update( array() );
			return;
		}
	}
}

/**
 * After the plugin is updated, run the migration on the next request of any
 * kind (front end, cron or admin), so values from older versions do not wait
 * for someone to visit wp-admin. A small autoloaded version marker keeps this
 * to one run per version.
 */
function wholefeed_google_migrate_after_update() {
	if ( wholefeed_legacy_pending() || WHOLEFEED_VERSION === get_option( 'wholefeed_version' ) ) {
		return;
	}
	wholefeed_google_migrate_encryption();
	update_option( 'wholefeed_version', WHOLEFEED_VERSION, true );
}
add_action( 'init', 'wholefeed_google_migrate_after_update', 5 );

/**
 * Whether a refresh token is stored and a location chosen.
 *
 * @return bool
 */
function wholefeed_google_is_connected() {
	$g = wholefeed_google_get();
	return '' !== $g['refresh_token'] && '' !== $g['account'] && '' !== $g['location'];
}

/**
 * The redirect URI the owner registers in Google Cloud.
 *
 * @return string
 */
function wholefeed_google_redirect_uri() {
	return admin_url( 'admin-post.php?action=' . wholefeed_google_callback_action() );
}

/**
 * URL of the Google import page.
 *
 * @param array $args Extra query args.
 * @return string
 */
function wholefeed_google_page_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'post_type' => 'wholefeed_review', 'page' => 'wholefeed-google' ), $args ), admin_url( 'edit.php' ) );
}

/* ------------------------------------------------------------------
 * Admin notices carried across redirects
 * ---------------------------------------------------------------- */

/**
 * Queue a notice for the current user.
 *
 * @param string $type    success|error|warning|info.
 * @param string $message Text.
 */
function wholefeed_google_notice( $type, $message ) {
	set_transient( 'wholefeed_google_notice_' . get_current_user_id(), array( 'type' => $type, 'message' => $message ), 300 );
}

/**
 * Print and clear the queued notice.
 */
function wholefeed_google_print_notice() {
	$key    = 'wholefeed_google_notice_' . get_current_user_id();
	$notice = get_transient( $key );

	if ( ! is_array( $notice ) ) {
		return;
	}

	delete_transient( $key );
	printf(
		'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
		esc_attr( in_array( $notice['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info' ),
		esc_html( $notice['message'] )
	);
}

/* ------------------------------------------------------------------
 * Menu and page
 * ---------------------------------------------------------------- */

/**
 * Add "Google import" under Reviews.
 */
function wholefeed_google_add_page() {
	add_submenu_page(
		'edit.php?post_type=wholefeed_review',
		__( 'Google Business Profile import', 'wholefeed-customer-reviews' ),
		__( 'Google import', 'wholefeed-customer-reviews' ),
		'manage_options',
		'wholefeed-google',
		'wholefeed_google_render_page'
	);
}
add_action( 'admin_menu', 'wholefeed_google_add_page', 12 );

/**
 * Warnings about how private settings are protected on this site.
 *
 * @param array $g Connection settings.
 */
function wholefeed_google_print_security_notices( $g ) {

	if ( defined( 'WHOLEFEED_ENCRYPTION_KEY' ) && is_string( WHOLEFEED_ENCRYPTION_KEY ) && '' !== WHOLEFEED_ENCRYPTION_KEY && strlen( WHOLEFEED_ENCRYPTION_KEY ) < 32 ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'WHOLEFEED_ENCRYPTION_KEY in wp-config.php is shorter than 32 characters, which makes it easier to guess. Replace it with at least 32 random characters, unique to this site. To keep the saved connection, also add define( \'WHOLEFEED_ENCRYPTION_KEY_PREVIOUS\', \'the old key\' ); then open this page once (saved details move to the new key) and remove that line.', 'wholefeed-customer-reviews' ) . '</p></div>';
	}

	if ( $g['key_changed'] ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The saved Google connection could not be decrypted, usually because this site\'s security keys in wp-config.php have changed. Enter the Client ID and Client Secret again, then connect. Your reviews are not affected.', 'wholefeed-customer-reviews' ) . '</p></div>';
	}

	if ( ! wholefeed_crypto_available() ) {
		echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Connecting is turned off: this server cannot encrypt data.', 'wholefeed-customer-reviews' ) . '</strong> ' . esc_html__( 'PHP\'s sodium functions are missing, so the plugin will not store your Google credentials or connection. Ask your host to enable the sodium extension.', 'wholefeed-customer-reviews' )
			. ( ! empty( $g['plain_blocked'] ) ? ' ' . esc_html__( 'Google details saved by an older version of the plugin are not encrypted, so they are not being used and syncing has stopped. Once sodium is enabled they are encrypted automatically and syncing resumes.', 'wholefeed-customer-reviews' ) : '' )
			. '</p></div>';
	} elseif ( 'database' === wholefeed_crypto_key_source() ) {
		echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Connecting is turned off until this site has security keys in wp-config.php.', 'wholefeed-customer-reviews' ) . '</strong> ' . esc_html__( 'Without them, the key that encrypts your Google credentials would sit in the database beside them, so a leaked backup could reveal them. To fix it:', 'wholefeed-customer-reviews' ) . '</p><ol>'
			. '<li>' . wp_kses_post( __( 'Open <a href="https://api.wordpress.org/secret-key/1.1/salt/" target="_blank" rel="noopener">api.wordpress.org/secret-key/1.1/salt/</a>. It shows eight lines of new random keys.', 'wholefeed-customer-reviews' ) ) . '</li>'
			. '<li>' . esc_html__( 'Paste them into wp-config.php, replacing any lines that say "put your unique phrase here". (Or add one line instead: define( \'WHOLEFEED_ENCRYPTION_KEY\', \'any long random text\' );)', 'wholefeed-customer-reviews' ) . '</li>'
			. '</ol><p>' . esc_html__( 'New keys sign everyone out once. Anything already saved here is moved to the new key automatically; you do not need to connect again. An existing connection keeps syncing in the meantime.', 'wholefeed-customer-reviews' ) . '</p></div>';
	}
}

/**
 * Error text from Google, made safe to keep and show: plain text on one
 * line, at most 300 characters. (It is escaped again when shown.)
 *
 * @param mixed $text Text from Google's response.
 * @return string
 */
function wholefeed_google_clean_detail( $text ) {
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( is_scalar( $text ) ? (string) $text : '' ) ) );

	if ( function_exists( 'mb_strlen' ) ) {
		return mb_strlen( $text ) > 300 ? mb_substr( $text, 0, 299 ) . '…' : $text;
	}

	return strlen( $text ) > 300 ? substr( $text, 0, 299 ) . '…' : $text;
}

/**
 * Keep the list of locations to choose from for ten minutes, encrypted:
 * it holds the account and location identifiers.
 *
 * @param array $locations From wholefeed_google_list_locations().
 */
function wholefeed_google_store_locations( $locations ) {
	$sealed = wholefeed_encrypt( (string) wp_json_encode( $locations ) );

	if ( '' !== $sealed ) {
		set_transient( 'wholefeed_google_locations_' . get_current_user_id(), $sealed, 600 );
	}
}

/**
 * The stored list of locations, if it is still there.
 *
 * @return array|false
 */
function wholefeed_google_load_locations() {
	$sealed = get_transient( 'wholefeed_google_locations_' . get_current_user_id() );
	$plain  = is_string( $sealed ) ? wholefeed_decrypt( $sealed ) : false;
	$list   = is_string( $plain ) ? json_decode( $plain, true ) : null;

	return is_array( $list ) ? $list : false;
}

/**
 * Render the page.
 */
function wholefeed_google_render_page() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	wholefeed_google_migrate_encryption();

	$g         = wholefeed_google_get();
	$connected = wholefeed_google_is_connected();
	$has_creds = '' !== $g['client_id'] && '' !== $g['client_secret'];
	$admin_post = admin_url( 'admin-post.php' );
	?>
	<div class="wrap if-google-wrap">
		<h1><?php esc_html_e( 'Google Business Profile import', 'wholefeed-customer-reviews' ); ?></h1>

		<?php wholefeed_google_print_notice(); ?>
		<?php wholefeed_google_print_security_notices( $g ); ?>

		<p style="max-width: 760px;">
			<?php esc_html_e( 'Copy the reviews from one Google Business Profile location into this site and keep them up to date. This is optional and uses your own Google Cloud project: the plugin never talks to Google unless you connect it here, and nothing is shared with anyone else.', 'wholefeed-customer-reviews' ); ?>
		</p>

		<?php
		// Preview of a pending sync, if one was just prepared.
		if ( isset( $_GET['preview'] ) && wholefeed_google_render_preview() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag; the plan itself is in a per-user transient.
			echo '</div>';
			return;
		}
		?>

		<?php if ( $connected ) : ?>
			<div class="card" style="max-width: 760px; padding: 16px 20px;">
				<h2 style="margin-top: 0;"><?php esc_html_e( 'Connected', 'wholefeed-customer-reviews' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: business location name */
							__( 'Location: %s', 'wholefeed-customer-reviews' ),
							'' !== $g['location_title'] ? $g['location_title'] : $g['location']
						)
					);
					?>
				</p>
				<?php if ( $g['needs_reconnect'] ) : ?>
					<div class="notice notice-error inline">
						<p><?php esc_html_e( 'Google no longer accepts this site\'s connection, so syncing has stopped. Reconnect to carry on; your reviews, location and settings are kept.', 'wholefeed-customer-reviews' ); ?></p>
						<form method="post" action="<?php echo esc_url( $admin_post ); ?>" style="margin: 0 0 10px;">
							<input type="hidden" name="action" value="wholefeed_google_connect">
							<?php wp_nonce_field( 'wholefeed_google_connect' ); ?>
							<?php submit_button( __( 'Reconnect', 'wholefeed-customer-reviews' ), 'primary', 'submit', false, wholefeed_crypto_secure() ? '' : array( 'disabled' => 'disabled' ) ); ?>
						</form>
					</div>
				<?php endif; ?>
				<?php wholefeed_google_render_last_result( $g ); ?>

				<div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 12px;">
					<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="if-reviews-once">
						<input type="hidden" name="action" value="wholefeed_google_preview">
						<?php wp_nonce_field( 'wholefeed_google_preview' ); ?>
						<?php submit_button( __( 'Preview sync', 'wholefeed-customer-reviews' ), 'primary', 'submit', false ); ?>
					</form>
					<?php if ( $g['first_sync_done'] ) : ?>
						<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="if-reviews-once">
							<input type="hidden" name="action" value="wholefeed_google_sync">
							<?php wp_nonce_field( 'wholefeed_google_sync' ); ?>
							<?php submit_button( __( 'Sync now', 'wholefeed-customer-reviews' ), 'secondary', 'submit', false ); ?>
						</form>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( $admin_post ); ?>" class="if-reviews-confirm" data-confirm="<?php esc_attr_e( 'Disconnect from Google? Imported reviews stay on this site; they just stop updating.', 'wholefeed-customer-reviews' ); ?>">
						<input type="hidden" name="action" value="wholefeed_google_disconnect">
						<?php wp_nonce_field( 'wholefeed_google_disconnect' ); ?>
						<?php submit_button( __( 'Disconnect', 'wholefeed-customer-reviews' ), 'link-delete', 'submit', false ); ?>
					</form>
				</div>
				<p class="description" style="margin-top: 10px;">
					<?php esc_html_e( 'Preview shows what a sync would do before anything changes. Use it the first time, and whenever you have added reviews by hand since.', 'wholefeed-customer-reviews' ); ?>
				</p>

				<form method="post" action="<?php echo esc_url( $admin_post ); ?>" style="margin-top: 16px; border-top: 1px solid #dcdcde; padding-top: 12px;">
					<input type="hidden" name="action" value="wholefeed_google_settings">
					<?php wp_nonce_field( 'wholefeed_google_settings' ); ?>
					<label>
						<input type="checkbox" name="auto_sync" value="1" <?php checked( $g['auto_sync'] ); ?>>
						<?php esc_html_e( 'Sync automatically once a day', 'wholefeed-customer-reviews' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'New reviews are imported, edited reviews are updated, and reviews that have disappeared from Google are flagged in the Reviews list. Reviews you hide, pin or categorise keep those settings.', 'wholefeed-customer-reviews' ); ?></p>
					<?php submit_button( __( 'Save', 'wholefeed-customer-reviews' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

		<?php elseif ( $has_creds && '' !== $g['refresh_token'] ) : ?>
			<?php wholefeed_google_render_location_picker(); ?>

		<?php else : ?>
			<h2><?php esc_html_e( 'Step 1: Google Cloud project', 'wholefeed-customer-reviews' ); ?></h2>
			<p style="max-width: 760px;">
				<?php esc_html_e( 'Google must approve your project before it can read reviews. Setup takes about an hour, plus a wait of days to weeks for the approval. You only do it once per site.', 'wholefeed-customer-reviews' ); ?>
			</p>
			<details class="if-help if-setup-guide" style="max-width: 760px; margin-bottom: 16px;" <?php echo $has_creds ? '' : 'open'; ?>>
				<summary><?php esc_html_e( 'How to get a Client ID and Client Secret (six steps)', 'wholefeed-customer-reviews' ); ?></summary>
				<ol>
					<li>
						<strong><?php esc_html_e( 'Check you qualify.', 'wholefeed-customer-reviews' ); ?></strong>
						<?php esc_html_e( 'Google requires a Business Profile that is verified, at least 60 days old and lists this website. Do every step below signed in to the Google account that owns or manages that profile. For the least risk, connect with an account that is a Manager of the profile rather than its Owner: if the connection were ever misused, a Manager cannot remove the owner or transfer the profile.', 'wholefeed-customer-reviews' ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Create a Cloud project.', 'wholefeed-customer-reviews' ); ?></strong>
						<?php echo wp_kses_post( __( 'At <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">console.cloud.google.com</a> create a new project (any name). Note the <em>project number</em> shown on its dashboard.', 'wholefeed-customer-reviews' ) ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Ask Google for Business Profile API access.', 'wholefeed-customer-reviews' ); ?></strong>
						<?php echo wp_kses_post( __( 'Fill in <a href="https://support.google.com/business/contact/api_default" target="_blank" rel="noopener">Google\'s access request form</a>, choosing "Application for Basic API Access", with the project number and the email address that owns or manages the profile. Google checks each request by hand, which takes a few days to a few weeks. To check progress, open "IAM & Admin → Quotas" in the project: 0 for the Business Profile APIs means not yet approved, 300 means approved.', 'wholefeed-customer-reviews' ) ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Enable three APIs.', 'wholefeed-customer-reviews' ); ?></strong>
						<?php esc_html_e( 'Open "APIs & Services → Library" and enable My Business Account Management API and My Business Business Information API. The third, Google My Business API, only appears in the Library once Google has approved your request; enable it then.', 'wholefeed-customer-reviews' ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Set up the consent screen so the connection does not expire.', 'wholefeed-customer-reviews' ); ?></strong>
						<?php esc_html_e( 'Open "Google Auth Platform" (older consoles call it "OAuth consent screen"). Enter an app name and your email address for support and contact. Under "Data access", add the scope https://www.googleapis.com/auth/business.manage. For the audience, choose the option that matches your account:', 'wholefeed-customer-reviews' ); ?>
						<ul>
							<li><?php echo wp_kses_post( __( '<strong>Google Workspace account</strong> (your email is on your own domain): choose <strong>Internal</strong>. That is all: there is no warning screen and the connection does not expire.', 'wholefeed-customer-reviews' ) ); ?></li>
							<li><?php echo wp_kses_post( __( '<strong>Personal Google account</strong> (gmail.com): choose <strong>External</strong>, then on the Audience page click <strong>Publish app</strong> and confirm. If you leave the app in "Testing", Google ends the connection after 7 days and you must reconnect every week. Publishing needs no review by Google for your own use. You will see a "Google hasn\'t verified this app" screen once, when you connect: click Advanced → Go to (your app name).', 'wholefeed-customer-reviews' ) ); ?></li>
						</ul>
					</li>
					<li>
						<strong><?php esc_html_e( 'Create the credentials.', 'wholefeed-customer-reviews' ); ?></strong>
						<?php esc_html_e( 'Under "Clients" (or "Credentials → Create credentials → OAuth client ID") choose "Web application", and paste the redirect URI shown below into "Authorised redirect URIs", exactly as shown. Google then shows a Client ID and Client Secret: copy both into the fields below and click Save and continue.', 'wholefeed-customer-reviews' ); ?>
					</li>
				</ol>
				<h4 style="margin: 16px 0 6px;"><?php esc_html_e( 'If your Google account is managed by a Workspace administrator', 'wholefeed-customer-reviews' ); ?></h4>
				<p class="description" style="max-width: 720px;">
					<?php esc_html_e( 'Two Workspace policies can block the connection: an API controls setting that blocks unapproved apps, and a Google Cloud session policy that forces a new sign-in every few hours (often 16). Marking this app as trusted fixes both. An administrator does this in the Admin console:', 'wholefeed-customer-reviews' ); ?>
				</p>
				<ol>
					<li><?php esc_html_e( 'Security → Access and data control → API controls → "Manage Third-Party App Access" → "Add app" → search by the Client ID from step 6 → select it → set access to Trusted for the organisation (or the unit the connecting account belongs to) → save.', 'wholefeed-customer-reviews' ); ?></li>
					<li><?php esc_html_e( 'Security → Access and data control → Google Cloud session control: if "Require reauthentication" is on, tick "Exempt trusted apps" and save. (This plugin does not use Google Cloud scopes, so the policy should not apply to it, but the exemption removes any doubt.)', 'wholefeed-customer-reviews' ); ?></li>
				</ol>
				<p class="description"><?php esc_html_e( 'If the connection ever stops working, this page tells you and shows a Reconnect button. No reviews are lost.', 'wholefeed-customer-reviews' ); ?></p>
				<h4 style="margin: 16px 0 6px;"><?php esc_html_e( 'Keeping the connection safe', 'wholefeed-customer-reviews' ); ?></h4>
				<ul style="list-style: disc; margin-left: 1.4em;">
					<li><?php esc_html_e( 'Do not add other people to the Cloud project: anyone on it can see the Client Secret.', 'wholefeed-customer-reviews' ); ?></li>
					<li><?php esc_html_e( 'Now and then, check myaccount.google.com/permissions for the account you connected, and remove the app there when a site is retired. Disconnecting here does the same.', 'wholefeed-customer-reviews' ); ?></li>
				</ul>
			</details>

			<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
				<input type="hidden" name="action" value="wholefeed_google_credentials">
				<?php wp_nonce_field( 'wholefeed_google_credentials' ); ?>
				<table class="form-table" role="presentation" style="max-width: 760px;">
					<tr>
						<th scope="row"><?php esc_html_e( 'Redirect URI', 'wholefeed-customer-reviews' ); ?></th>
						<td>
							<code style="user-select: all;"><?php echo esc_html( wholefeed_google_redirect_uri() ); ?></code>
							<p class="description"><?php esc_html_e( 'Paste this into the OAuth client\'s authorised redirect URIs, exactly as shown.', 'wholefeed-customer-reviews' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wholefeed_google_client_id"><?php esc_html_e( 'Client ID', 'wholefeed-customer-reviews' ); ?></label></th>
						<td>
							<?php if ( defined( 'WHOLEFEED_GOOGLE_CLIENT_ID' ) && '' !== (string) WHOLEFEED_GOOGLE_CLIENT_ID ) : ?>
								<p><?php esc_html_e( 'Set in wp-config.php (WHOLEFEED_GOOGLE_CLIENT_ID).', 'wholefeed-customer-reviews' ); ?></p>
							<?php else : ?>
								<input type="text" id="wholefeed_google_client_id" name="client_id" class="large-text code" value="<?php echo esc_attr( $g['client_id'] ); ?>" autocomplete="off" spellcheck="false" autocapitalize="none" autocorrect="off">
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wholefeed_google_client_secret"><?php esc_html_e( 'Client Secret', 'wholefeed-customer-reviews' ); ?></label></th>
						<td>
							<?php if ( defined( 'WHOLEFEED_GOOGLE_CLIENT_SECRET' ) && '' !== (string) WHOLEFEED_GOOGLE_CLIENT_SECRET ) : ?>
								<p><?php esc_html_e( 'Set in wp-config.php (WHOLEFEED_GOOGLE_CLIENT_SECRET).', 'wholefeed-customer-reviews' ); ?></p>
							<?php else : ?>
								<input type="password" id="wholefeed_google_client_secret" name="client_secret" class="large-text code" value="" placeholder="<?php echo '' !== $g['client_secret'] ? esc_attr__( 'Saved. Leave blank to keep it.', 'wholefeed-customer-reviews' ) : ''; ?>" autocomplete="new-password">
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'The Client ID, Client Secret and Google connection are stored encrypted, with a key from this site\'s wp-config.php, so a copy of the database alone cannot reveal them. To keep the ID and secret out of the database entirely, define WHOLEFEED_GOOGLE_CLIENT_ID and WHOLEFEED_GOOGLE_CLIENT_SECRET in wp-config.php.', 'wholefeed-customer-reviews' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( $has_creds ? __( 'Save', 'wholefeed-customer-reviews' ) : __( 'Save and continue', 'wholefeed-customer-reviews' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2 style="margin-top: 32px;"><?php esc_html_e( 'Step 2: Connect', 'wholefeed-customer-reviews' ); ?></h2>
			<?php if ( ! wholefeed_crypto_secure() ) : ?>
				<p class="description"><?php esc_html_e( 'Connecting is turned off on this site; see the message at the top of the page.', 'wholefeed-customer-reviews' ); ?></p>
			<?php elseif ( $has_creds ) : ?>
				<p style="max-width: 760px;"><?php esc_html_e( 'Google will ask you to sign in as the profile\'s owner or manager and allow this site to read its reviews. If you see "Google hasn\'t verified this app", that is your own app: click Advanced, then "Go to" your app name.', 'wholefeed-customer-reviews' ); ?></p>
				<form method="post" action="<?php echo esc_url( $admin_post ); ?>">
					<input type="hidden" name="action" value="wholefeed_google_connect">
					<?php wp_nonce_field( 'wholefeed_google_connect' ); ?>
					<?php submit_button( __( 'Connect to Google', 'wholefeed-customer-reviews' ), 'primary', 'submit', false ); ?>
				</form>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Save a Client ID and Client Secret first.', 'wholefeed-customer-reviews' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>

		<hr style="margin: 28px 0; max-width: 760px;">
		<h2><?php esc_html_e( 'How the sync treats your reviews', 'wholefeed-customer-reviews' ); ?></h2>
		<ul style="max-width: 760px; list-style: disc; margin-left: 1.4em;">
			<li><?php esc_html_e( 'On the first sync, reviews already on this site with the source "Google" are matched to your profile by reviewer name, rating and text. You approve each match in the preview, and matched reviews are linked, not imported again.', 'wholefeed-customer-reviews' ); ?></li>
			<li><?php esc_html_e( 'Once a review is linked or imported it is tracked by Google\'s review ID, so later edits on either side never create a copy. "Sync now" and the daily sync import new Google reviews, and link one automatically when it closely matches an unlinked review here. Use "Preview sync" if you want to check first.', 'wholefeed-customer-reviews' ); ?></li>
			<li><?php esc_html_e( 'Linked reviews take Google\'s version of the reviewer name, rating, text and date, now and whenever the reviewer edits them. Hidden, pinned and category settings are yours and are never touched.', 'wholefeed-customer-reviews' ); ?></li>
			<li><?php esc_html_e( 'A review that disappears from Google is kept here and marked "No longer on Google" in the Reviews list. You decide whether to keep, hide or delete it.', 'wholefeed-customer-reviews' ); ?></li>
			<li><?php esc_html_e( 'Every review on the profile is imported, including low ratings. One can be hidden only if it is spam or fake, abusive or offensive, contains personal information, is not about this business, or is a duplicate; it still counts in the summary header, and visitors are told it is not shown.', 'wholefeed-customer-reviews' ); ?></li>
		</ul>
	</div>
	<?php
}

/**
 * Show the result of the last sync.
 *
 * @param array $g Settings.
 */
function wholefeed_google_render_last_result( $g ) {

	if ( empty( $g['last_sync'] ) ) {
		echo '<p class="description">' . esc_html__( 'Not synced yet.', 'wholefeed-customer-reviews' ) . '</p>';
		return;
	}

	$r = wp_parse_args( (array) $g['last_result'], array( 'imported' => 0, 'updated' => 0, 'linked' => 0, 'missing' => 0, 'total' => 0, 'error' => '' ) );

	echo '<p>' . esc_html(
		sprintf(
			/* translators: %s: date and time */
			__( 'Last sync: %s.', 'wholefeed-customer-reviews' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $g['last_sync'] )
		)
	) . ' ';

	if ( '' !== $r['error'] ) {
		echo '<span style="color:#b32d2e">' . esc_html( $r['error'] ) . '</span>';
	} else {
		echo esc_html(
			sprintf(
				/* translators: 1: total on Google, 2: imported, 3: updated, 4: linked, 5: no longer on Google */
				__( '%1$d reviews on Google: %2$d imported, %3$d updated, %4$d linked to existing reviews, %5$d no longer on Google.', 'wholefeed-customer-reviews' ),
				(int) $r['total'],
				(int) $r['imported'],
				(int) $r['updated'],
				(int) $r['linked'],
				(int) $r['missing']
			) . wholefeed_google_describe_failed( $r )
		);
	}

	echo '</p>';
}

/**
 * Location chooser, shown after OAuth when the account has several locations.
 */
function wholefeed_google_render_location_picker() {

	$locations = wholefeed_google_load_locations();

	if ( ! is_array( $locations ) ) {
		$locations = wholefeed_google_list_locations();

		if ( is_wp_error( $locations ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $locations->get_error_message() ) . '</p></div>';
			wholefeed_google_render_disconnect_only();
			return;
		}

		wholefeed_google_store_locations( $locations );
	}

	if ( empty( $locations ) ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Google returned no business locations for this account. Sign in with an account that owns or manages the profile.', 'wholefeed-customer-reviews' ) . '</p></div>';
		wholefeed_google_render_disconnect_only();
		return;
	}
	?>
	<h2 id="if-google-location-heading"><?php esc_html_e( 'Step 3: Choose the location', 'wholefeed-customer-reviews' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="wholefeed_google_location">
		<?php wp_nonce_field( 'wholefeed_google_location' ); ?>
		<select name="location" style="min-width: 360px;" aria-labelledby="if-google-location-heading">
			<?php foreach ( $locations as $index => $loc ) : ?>
				<option value="<?php echo esc_attr( $index ); ?>">
					<?php echo esc_html( $loc['title'] . ( '' !== $loc['address'] ? ' — ' . $loc['address'] : '' ) ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Use this location', 'wholefeed-customer-reviews' ), 'primary', 'submit', false ); ?>
	</form>
	<?php
	wholefeed_google_render_disconnect_only();
}

/**
 * A lone disconnect button for half-finished states.
 */
function wholefeed_google_render_disconnect_only() {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top: 12px;">
		<input type="hidden" name="action" value="wholefeed_google_disconnect">
		<?php wp_nonce_field( 'wholefeed_google_disconnect' ); ?>
		<?php submit_button( __( 'Start again', 'wholefeed-customer-reviews' ), 'link-delete', 'submit', false ); ?>
	</form>
	<?php
}

/* ------------------------------------------------------------------
 * Form handlers
 * ---------------------------------------------------------------- */

/**
 * Shared guard for every handler.
 *
 * @param string $action Nonce action.
 */
function wholefeed_google_guard( $action ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'wholefeed-customer-reviews' ) );
	}
	check_admin_referer( $action );
}

/**
 * Save Client ID and Client Secret.
 */
function wholefeed_google_handle_credentials() {
	wholefeed_google_guard( 'wholefeed_google_credentials' );
	check_admin_referer( 'wholefeed_google_credentials' ); // Also checked by the guard; repeated where the form data is read.

	$id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
	$secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';

	// The saved secret is never sent back to the page, so a blank field keeps it.
	if ( '' === $secret ) {
		$secret = wholefeed_google_get()['client_secret'];
	}

	// Values defined in wp-config.php win.
	$constants = wholefeed_google_constants();
	$id        = isset( $constants['client_id'] ) ? $constants['client_id'] : $id;
	$secret    = isset( $constants['client_secret'] ) ? $constants['client_secret'] : $secret;

	wholefeed_google_update( array( 'client_id' => $id, 'client_secret' => $secret, 'key_changed' => 0 ) );

	if ( '' === $id || '' === $secret ) {
		wholefeed_google_notice( 'warning', __( 'Both the Client ID and the Client Secret are needed before connecting.', 'wholefeed-customer-reviews' ) );
	} else {
		wholefeed_google_notice( 'success', __( 'Credentials saved. Now connect to Google.', 'wholefeed-customer-reviews' ) );
	}

	wp_safe_redirect( wholefeed_google_page_url() );
	exit;
}
add_action( 'admin_post_wholefeed_google_credentials', 'wholefeed_google_handle_credentials' );

/**
 * Send the owner to Google's consent screen.
 */
function wholefeed_google_handle_connect() {
	wholefeed_google_guard( 'wholefeed_google_connect' );

	if ( ! wholefeed_crypto_secure() ) {
		wholefeed_google_notice( 'error', __( 'Connecting is turned off until this site can store the connection securely. See the message on this page.', 'wholefeed-customer-reviews' ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	$g = wholefeed_google_get();

	if ( '' === $g['client_id'] || '' === $g['client_secret'] ) {
		wholefeed_google_notice( 'error', __( 'Save a Client ID and Client Secret first.', 'wholefeed-customer-reviews' ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	$state = wp_generate_password( 32, false, false );
	set_transient( 'wholefeed_google_state_' . get_current_user_id(), $state, 600 );

	$url = add_query_arg(
		array_map(
			'rawurlencode',
			array(
				'client_id'              => $g['client_id'],
				'redirect_uri'           => wholefeed_google_redirect_uri(),
				'response_type'          => 'code',
				'scope'                  => WHOLEFEED_GOOGLE_SCOPE,
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'true',
				'state'                  => $state,
			)
		),
		WHOLEFEED_GOOGLE_AUTH
	);

	wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- external OAuth endpoint by design.
	exit;
}
add_action( 'admin_post_wholefeed_google_connect', 'wholefeed_google_handle_connect' );

/**
 * Google sends the owner back here with a code (or an error).
 */
function wholefeed_google_handle_callback() {

	// The address carries a one-time sign-in code: keep it out of caches and
	// out of the Referer header of anything this response leads to.
	nocache_headers();
	if ( ! headers_sent() ) {
		header( 'Referrer-Policy: no-referrer' );
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'wholefeed-customer-reviews' ) );
	}

	$state_key = 'wholefeed_google_state_' . get_current_user_id();
	$expected  = get_transient( $state_key );
	delete_transient( $state_key );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the OAuth state parameter is the CSRF token here.
	$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
	$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
	$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
	// phpcs:enable

	if ( ! $expected || ! hash_equals( (string) $expected, $state ) ) {
		wholefeed_google_notice( 'error', __( 'The sign-in could not be verified. Please try connecting again.', 'wholefeed-customer-reviews' ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	if ( '' !== $error ) {
		/* translators: %s: error code from Google, such as access_denied */
		wholefeed_google_notice( 'error', sprintf( __( 'Google did not grant access (%s).', 'wholefeed-customer-reviews' ), sanitize_key( $error ) ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	if ( '' === $code ) {
		wholefeed_google_notice( 'error', __( 'The sign-in could not be verified. Please try connecting again.', 'wholefeed-customer-reviews' ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	$g     = wholefeed_google_get();
	$token = wholefeed_google_token_request(
		array(
			'code'          => $code,
			'client_id'     => $g['client_id'],
			'client_secret' => $g['client_secret'],
			'redirect_uri'  => wholefeed_google_redirect_uri(),
			'grant_type'    => 'authorization_code',
		)
	);

	if ( is_wp_error( $token ) ) {
		wholefeed_google_notice( 'error', $token->get_error_message() );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	if ( empty( $token['refresh_token'] ) ) {
		wholefeed_google_notice( 'error', __( 'Google did not give this site lasting access. Remove the app at myaccount.google.com/permissions, then click Connect to Google again.', 'wholefeed-customer-reviews' ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	wholefeed_google_update(
		array(
			'refresh_token'   => $token['refresh_token'],
			'access_token'    => $token['access_token'],
			'access_expires'  => time() + (int) $token['expires_in'],
			'needs_reconnect' => 0,
		)
	);

	// Reconnecting: keep the location and everything synced so far.
	if ( '' !== $g['location'] ) {
		/* translators: %s: business location name */
		wholefeed_google_notice( 'success', sprintf( __( 'Reconnected to "%s". Syncing will carry on as before.', 'wholefeed-customer-reviews' ), '' !== $g['location_title'] ? $g['location_title'] : $g['location'] ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	// Pick the location now when there is only one.
	$locations = wholefeed_google_list_locations();

	if ( ! is_wp_error( $locations ) && 1 === count( $locations ) ) {
		wholefeed_google_select_location( $locations[0] );
		/* translators: %s: business location name */
		wholefeed_google_notice( 'success', sprintf( __( 'Connected to "%s". Click Preview sync to see what the first sync would do.', 'wholefeed-customer-reviews' ), $locations[0]['title'] ) );
	} else {
		if ( ! is_wp_error( $locations ) ) {
			wholefeed_google_store_locations( $locations );
		}
		wholefeed_google_notice( 'success', __( 'Signed in to Google. Choose the location to import from.', 'wholefeed-customer-reviews' ) );
	}

	wp_safe_redirect( wholefeed_google_page_url() );
	exit;
}
add_action( 'admin_post_wholefeed_google_callback', 'wholefeed_google_handle_callback' );
add_action( 'admin_post_nopriv_wholefeed_google_callback', 'auth_redirect' );

/**
 * Store the chosen location.
 */
function wholefeed_google_handle_location() {
	wholefeed_google_guard( 'wholefeed_google_location' );
	check_admin_referer( 'wholefeed_google_location' ); // Also checked by the guard; repeated where the form data is read.

	$locations = wholefeed_google_load_locations();
	$index     = isset( $_POST['location'] ) ? (int) $_POST['location'] : -1;

	if ( ! is_array( $locations ) || ! isset( $locations[ $index ] ) ) {
		wholefeed_google_notice( 'error', __( 'That location list has expired. Please choose again.', 'wholefeed-customer-reviews' ) );
		delete_transient( 'wholefeed_google_locations_' . get_current_user_id() );
	} else {
		wholefeed_google_select_location( $locations[ $index ] );
		delete_transient( 'wholefeed_google_locations_' . get_current_user_id() );
		/* translators: %s: business location name */
		wholefeed_google_notice( 'success', sprintf( __( 'Connected to "%s". Click Preview sync to see what the first sync would do.', 'wholefeed-customer-reviews' ), $locations[ $index ]['title'] ) );
	}

	wp_safe_redirect( wholefeed_google_page_url() );
	exit;
}
add_action( 'admin_post_wholefeed_google_location', 'wholefeed_google_handle_location' );

/**
 * Persist a location choice.
 *
 * @param array $loc One entry from wholefeed_google_list_locations().
 */
function wholefeed_google_select_location( $loc ) {
	wholefeed_google_update(
		array(
			'account'         => $loc['account'],
			'location'        => $loc['location'],
			'location_title'  => $loc['title'],
			'first_sync_done' => 0,
			'skipped'         => array(),
			'last_sync'       => 0,
			'last_result'     => array(),
		)
	);
}

/**
 * Save the auto-sync switch.
 */
function wholefeed_google_handle_settings() {
	wholefeed_google_guard( 'wholefeed_google_settings' );
	check_admin_referer( 'wholefeed_google_settings' ); // Also checked by the guard; repeated where the form data is read.

	$auto = ! empty( $_POST['auto_sync'] ) ? 1 : 0;
	wholefeed_google_update( array( 'auto_sync' => $auto ) );
	wholefeed_google_schedule( $auto );

	wholefeed_google_notice( 'success', $auto ? __( 'Automatic sync is on. It runs about once a day when the site has visitors, starting after you have applied your first preview.', 'wholefeed-customer-reviews' ) : __( 'Automatic sync is off.', 'wholefeed-customer-reviews' ) );
	wp_safe_redirect( wholefeed_google_page_url() );
	exit;
}
add_action( 'admin_post_wholefeed_google_settings', 'wholefeed_google_handle_settings' );

/**
 * Ask Google to revoke a refresh token. The token is forgotten here either
 * way; on failure the owner is told to remove access in their account.
 *
 * @param string $token Refresh token.
 * @return bool Whether Google confirmed it (or there was nothing to revoke).
 */
function wholefeed_google_revoke( $token ) {
	if ( '' === (string) $token ) {
		return true;
	}
	$response = wp_remote_post(
		WHOLEFEED_GOOGLE_REVOKE,
		array( 'timeout' => 15, 'body' => array( 'token' => $token ) )
	);
	if ( is_wp_error( $response ) ) {
		return false;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	// 400 invalid_token: Google had already forgotten it, which is the goal.
	return 200 === $code || ( 400 === $code && false !== strpos( wp_remote_retrieve_body( $response ), 'invalid_token' ) );
}

/**
 * Revoke and forget the connection. Credentials and reviews stay.
 */
function wholefeed_google_handle_disconnect() {
	wholefeed_google_guard( 'wholefeed_google_disconnect' );

	$g = wholefeed_google_get();

	$revoked = wholefeed_google_revoke( $g['refresh_token'] );

	wholefeed_google_update(
		array(
			'refresh_token'   => '',
			'access_token'    => '',
			'access_expires'  => 0,
			'account'         => '',
			'location'        => '',
			'location_title'  => '',
			'auto_sync'       => 0,
			'needs_reconnect' => 0,
			'first_sync_done' => 0,
		)
	);
	wholefeed_google_schedule( 0 );
	delete_transient( 'wholefeed_google_locations_' . get_current_user_id() );
	delete_transient( 'wholefeed_google_plan_' . get_current_user_id() );

	if ( $revoked ) {
		wholefeed_google_notice( 'success', __( 'Disconnected. Imported reviews remain on this site.', 'wholefeed-customer-reviews' ) );
	} else {
		wholefeed_google_notice( 'warning', __( 'Disconnected here, and imported reviews remain on this site, but Google could not be reached to cancel the connection. To be sure, remove the app at myaccount.google.com/permissions.', 'wholefeed-customer-reviews' ) );
	}
	wp_safe_redirect( wholefeed_google_page_url() );
	exit;
}
add_action( 'admin_post_wholefeed_google_disconnect', 'wholefeed_google_handle_disconnect' );

/**
 * Fetch reviews and build a plan for the owner to approve.
 */
function wholefeed_google_handle_preview() {
	wholefeed_google_guard( 'wholefeed_google_preview' );

	$reviews = wholefeed_google_fetch_reviews();

	if ( is_wp_error( $reviews ) ) {
		wholefeed_google_notice( 'error', $reviews->get_error_message() );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	$plan = wholefeed_google_build_plan( $reviews );
	set_transient( 'wholefeed_google_plan_' . get_current_user_id(), $plan, HOUR_IN_SECONDS );

	wp_safe_redirect( wholefeed_google_page_url( array( 'preview' => 1 ) ) );
	exit;
}
add_action( 'admin_post_wholefeed_google_preview', 'wholefeed_google_handle_preview' );

/**
 * The owner's choices from the preview form.
 *
 * Changed choices arrive as one JSON field, decisions = {"<Google review ID>": "<choice>"};
 * the older one-field-per-row form (decision[<id>]) is still understood.
 *
 * @param array $post Submitted form fields (slashed, as in $_POST).
 * @return array Google review ID => choice, sanitised.
 */
function wholefeed_google_parse_decisions( $post ) {

	$decisions = array();

	// Changed choices arrive as one JSON field ({"<google review id>": "<decision>"}).
	if ( isset( $post['decisions'] ) ) {
		$posted = json_decode( (string) wp_unslash( $post['decisions'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each element is sanitised below.
		if ( is_array( $posted ) ) {
			foreach ( $posted as $review_id => $decision ) {
				if ( is_scalar( $decision ) ) {
					$decisions[ sanitize_text_field( (string) $review_id ) ] = sanitize_text_field( (string) $decision );
				}
			}
		}
	}

	if ( isset( $post['decision'] ) && is_array( $post['decision'] ) ) {
		foreach ( wp_unslash( $post['decision'] ) as $review_id => $decision ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per element below.
			$decisions[ sanitize_text_field( (string) $review_id ) ] = sanitize_text_field( (string) $decision );
		}
	}

	return $decisions;
}

/**
 * Apply the approved plan.
 */
function wholefeed_google_handle_apply() {
	wholefeed_google_guard( 'wholefeed_google_apply' );

	$key  = 'wholefeed_google_plan_' . get_current_user_id();
	$plan = get_transient( $key );

	if ( ! is_array( $plan ) || empty( $plan['reviews'] ) ) {
		wholefeed_google_notice( 'error', __( 'The preview has expired. Click Preview sync to run it again.', 'wholefeed-customer-reviews' ) );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	$decisions = wholefeed_google_parse_decisions( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in wholefeed_google_guard().

	if ( ! wholefeed_google_lock() ) {
		wholefeed_google_notice( 'error', wholefeed_google_locked_error()->get_error_message() );
		wp_safe_redirect( wholefeed_google_page_url() );
		exit;
	}

	// Claim the plan before using it, so it can only ever be applied once.
	delete_transient( $key );

	try {
		$result = wholefeed_google_apply_plan( $plan, $decisions );
	} finally {
		wholefeed_google_unlock();
	}

	wholefeed_google_record_result( $result );
	wholefeed_google_notice( 'success', wholefeed_google_describe_result( $result ) );
	wp_safe_redirect( wholefeed_google_page_url() );
	exit;
}
add_action( 'admin_post_wholefeed_google_apply', 'wholefeed_google_handle_apply' );

/**
 * Sync without a preview (new reviews are imported, strong matches linked).
 */
function wholefeed_google_handle_sync() {
	wholefeed_google_guard( 'wholefeed_google_sync' );

	$result = wholefeed_google_run_sync();

	if ( is_wp_error( $result ) ) {
		wholefeed_google_notice( 'error', $result->get_error_message() );
	} else {
		wholefeed_google_notice( 'success', wholefeed_google_describe_result( $result ) );
	}

	wp_safe_redirect( wholefeed_google_page_url() );
	exit;
}
add_action( 'admin_post_wholefeed_google_sync', 'wholefeed_google_handle_sync' );

/* ------------------------------------------------------------------
 * Preview table
 * ---------------------------------------------------------------- */

/**
 * Render the pending plan. Returns false when there is none.
 *
 * @return bool
 */
function wholefeed_google_render_preview() {

	$plan = get_transient( 'wholefeed_google_plan_' . get_current_user_id() );

	if ( ! is_array( $plan ) ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The preview has expired. Click Preview sync to run it again.', 'wholefeed-customer-reviews' ) . '</p></div>';
		return false;
	}

	$reviews   = $plan['reviews'];
	$matches   = $plan['matches'];
	$existing  = $plan['existing'];
	$unmatched = $plan['unmatched_existing'];

	$counts = array( 'import' => 0, 'link' => 0, 'update' => 0, 'same' => 0, 'hide' => 0 );

	foreach ( $reviews as $r ) {
		$counts[ 0 === strpos( $r['default'], 'hide:' ) ? 'hide' : $r['default'] ]++;
	}
	?>
	<h2><?php esc_html_e( 'Preview', 'wholefeed-customer-reviews' ); ?></h2>
	<p style="max-width: 760px;">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: total, 2: to import, 3: to link, 4: to update, 5: unchanged */
				__( '%1$d reviews on Google. Proposed: import %2$d as new reviews, link %3$d to reviews already on this site, update %4$d that changed on Google, leave %5$d unchanged.', 'wholefeed-customer-reviews' ),
				count( $reviews ),
				$counts['import'],
				$counts['link'],
				$counts['update'],
				$counts['same']
			)
		);
		?>
		<?php
		if ( $counts['hide'] > 0 ) {
			echo ' ' . esc_html(
				sprintf(
					/* translators: %d: number of reviews */
					_n( '%d review that was skipped before is imported as hidden, waiting for you to choose a reason (or show it).', '%d reviews that were skipped before are imported as hidden, waiting for you to choose a reason (or show them).', $counts['hide'], 'wholefeed-customer-reviews' ),
					$counts['hide']
				)
			);
		}
		?>
		<?php esc_html_e( 'Check the matches, change any action, then apply. Every Google review is imported; one can only be kept off the website for one of the moderation reasons, never for its rating.', 'wholefeed-customer-reviews' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="if-google-apply-form" class="if-reviews-once" data-not-chosen="<?php esc_attr_e( 'Pick a review from the list for each row set to "Link to another Google review".', 'wholefeed-customer-reviews' ); ?>">
		<input type="hidden" name="action" value="wholefeed_google_apply">
		<?php wp_nonce_field( 'wholefeed_google_apply' ); ?>
		<?php // Choices are sent as one field: one field per row would hit PHP's max_input_vars on large profiles. ?>
		<input type="hidden" name="decisions" id="if-google-decisions" value="">
		<noscript><div class="notice notice-warning inline"><p><?php esc_html_e( 'Turn on JavaScript to change the actions below; without it, Apply uses the proposed actions.', 'wholefeed-customer-reviews' ); ?></p></div></noscript>

		<?php submit_button( __( 'Apply', 'wholefeed-customer-reviews' ), 'primary', 'submit', false ); ?>
		<a class="button" href="<?php echo esc_url( wholefeed_google_page_url() ); ?>" style="margin-left: 6px;"><?php esc_html_e( 'Cancel', 'wholefeed-customer-reviews' ); ?></a>

		<table class="widefat striped if-google-preview" style="margin-top: 12px;">
			<thead>
				<tr>
					<th style="width: 40%;"><?php esc_html_e( 'On Google', 'wholefeed-customer-reviews' ); ?></th>
					<th style="width: 32%;"><?php esc_html_e( 'On this site', 'wholefeed-customer-reviews' ); ?></th>
					<th><?php esc_html_e( 'Action', 'wholefeed-customer-reviews' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			// Every Google review on the site not yet linked, so any of them can be linked by hand.
			$linkable = array();
			foreach ( $existing as $post_id => $e ) {
				if ( '' === $e['google_id'] ) {
					$linkable[ $post_id ] = $e;
				}
			}
			uasort(
				$linkable,
				function ( $a, $b ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
			);
			?>
			<?php foreach ( $reviews as $r ) : ?>
				<?php
				$candidates = isset( $matches[ $r['id'] ] ) ? $matches[ $r['id'] ] : array();
				$default    = $r['default'];
				$linked     = isset( $r['linked_post'] ) ? (int) $r['linked_post'] : 0;
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( $r['name'] ); ?></strong>
						<span class="if-admin-stars" aria-hidden="true"><?php echo esc_html( str_repeat( '★', $r['rating'] ) . str_repeat( '☆', 5 - $r['rating'] ) ); ?></span>
						<span class="description"><?php echo esc_html( wholefeed_format_date( $r['date'] ) ); ?></span>
						<div class="description"><?php echo esc_html( wholefeed_google_excerpt( $r['text'] ) ); ?></div>
					</td>
					<td>
						<?php if ( $linked && isset( $existing[ $linked ] ) ) : ?>
							<?php wholefeed_google_render_existing_cell( $existing[ $linked ], 'update' === $default ? __( 'Linked, changed on Google', 'wholefeed-customer-reviews' ) : __( 'Linked', 'wholefeed-customer-reviews' ) ); ?>
						<?php elseif ( ! empty( $candidates ) ) : ?>
							<?php
							$best = $candidates[0];
							wholefeed_google_render_existing_cell(
								$existing[ $best['post_id'] ],
								$best['strong'] ? __( 'Looks like the same review', 'wholefeed-customer-reviews' ) : __( 'Possibly the same review', 'wholefeed-customer-reviews' )
							);
							?>
						<?php else : ?>
							<span class="if-admin-hidden">&mdash;</span>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $linked ) : ?>
							<?php echo esc_html( 'update' === $default ? __( 'Update from Google', 'wholefeed-customer-reviews' ) : __( 'No change', 'wholefeed-customer-reviews' ) ); ?>
						<?php else : ?>
							<select class="if-google-decision" data-review-id="<?php echo esc_attr( $r['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: reviewer name */ __( 'Action for the review by %s', 'wholefeed-customer-reviews' ), $r['name'] ) ); ?>">
								<option value="import" <?php selected( 'import', $default ); ?>><?php esc_html_e( 'Import as a new review', 'wholefeed-customer-reviews' ); ?></option>
								<?php foreach ( $candidates as $c ) : ?>
									<?php $e = $existing[ $c['post_id'] ]; ?>
									<option value="link:<?php echo esc_attr( $c['post_id'] ); ?>" <?php selected( 'link' === $default && $c === $candidates[0] ); ?>>
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: reviewer name, 2: review date */
												__( 'Link to existing: %1$s (%2$s)', 'wholefeed-customer-reviews' ),
												$e['name'],
												wholefeed_format_date( $e['date'] )
											)
										);
										?>
									</option>
								<?php endforeach; ?>
								<?php if ( ! empty( $linkable ) ) : ?>
									<option value="other"><?php esc_html_e( 'Link to another Google review on this site…', 'wholefeed-customer-reviews' ); ?></option>
								<?php endif; ?>
								<optgroup label="<?php esc_attr_e( 'Import, but hidden because it is:', 'wholefeed-customer-reviews' ); ?>">
									<?php foreach ( wholefeed_hide_reasons() as $reason_key => $reason_label ) : ?>
										<option value="<?php echo esc_attr( 'hide:' . $reason_key ); ?>" <?php selected( 'hide:' . $reason_key, $default ); ?>><?php echo esc_html( $reason_label ); ?></option>
									<?php endforeach; ?>
								</optgroup>
								<?php if ( 'hide:' . WHOLEFEED_REASON_NEEDED === $default ) : ?>
									<option value="<?php echo esc_attr( $default ); ?>" selected><?php esc_html_e( 'Import, hidden (reason needed)', 'wholefeed-customer-reviews' ); ?></option>
								<?php endif; ?>
							</select>
							<?php if ( ! empty( $linkable ) ) : ?>
								<input type="text" class="if-google-link-other regular-text" list="if-google-linkable" hidden style="margin-top: 6px;" placeholder="<?php esc_attr_e( 'Type a name, then pick from the list', 'wholefeed-customer-reviews' ); ?>" aria-label="<?php esc_attr_e( 'Review on this site to link to', 'wholefeed-customer-reviews' ); ?>">
							<?php endif; ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php // One shared list of linkable reviews, instead of a copy in every row. ?>
		<datalist id="if-google-linkable">
			<?php foreach ( $linkable as $post_id => $e ) : ?>
				<option value="<?php echo esc_attr( sprintf( /* translators: 1: reviewer name, 2: star rating, 3: review date, 4: review ID */ __( '%1$s, %2$d stars (%3$s) #%4$d', 'wholefeed-customer-reviews' ), $e['name'], $e['rating'], '' !== $e['date'] ? wholefeed_format_date( $e['date'] ) : __( 'no date', 'wholefeed-customer-reviews' ), $post_id ) ); ?>"></option>
			<?php endforeach; ?>
		</datalist>

		<?php if ( ! empty( $unmatched ) ) : ?>
			<h3 style="margin-top: 24px;"><?php esc_html_e( 'Google reviews on this site that were not found on the profile', 'wholefeed-customer-reviews' ); ?></h3>
			<p class="description" style="max-width: 760px;"><?php esc_html_e( 'These keep their source "Google" and are left alone. They may have been removed from Google, or entered under a different name; you can link one above by choosing it in the Action column.', 'wholefeed-customer-reviews' ); ?></p>
			<ul style="list-style: disc; margin-left: 1.4em;">
				<?php foreach ( $unmatched as $post_id ) : ?>
					<?php $e = $existing[ $post_id ]; ?>
					<li>
						<a href="<?php echo esc_url( get_edit_post_link( $post_id ) ); ?>"><?php echo esc_html( $e['name'] ); ?></a>,
						<?php echo esc_html( wholefeed_format_date( $e['date'] ) ); ?>,
						<?php echo esc_html( wholefeed_google_excerpt( $e['text'], 90 ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<p style="margin-top: 16px;">
			<?php submit_button( __( 'Apply', 'wholefeed-customer-reviews' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( wholefeed_google_page_url() ); ?>" style="margin-left: 6px;"><?php esc_html_e( 'Cancel', 'wholefeed-customer-reviews' ); ?></a>
		</p>
	</form>
	<?php
	return true;
}

/**
 * One existing review, summarised for the preview.
 *
 * @param array  $e     Existing review summary.
 * @param string $label Short status label.
 */
function wholefeed_google_render_existing_cell( $e, $label ) {
	?>
	<em class="description"><?php echo esc_html( $label ); ?></em><br>
	<a href="<?php echo esc_url( get_edit_post_link( $e['id'] ) ); ?>"><?php echo esc_html( $e['name'] ); ?></a>
	<span class="if-admin-stars" aria-hidden="true"><?php echo esc_html( str_repeat( '★', $e['rating'] ) . str_repeat( '☆', 5 - $e['rating'] ) ); ?></span>
	<span class="description"><?php echo esc_html( wholefeed_format_date( $e['date'] ) ); ?></span>
	<div class="description"><?php echo esc_html( wholefeed_google_excerpt( $e['text'] ) ); ?></div>
	<?php
}

/**
 * Shorten text for tables.
 *
 * @param string $text   Text.
 * @param int    $length Characters.
 * @return string
 */
function wholefeed_google_excerpt( $text, $length = 160 ) {
	$text = preg_replace( '/\s+/u', ' ', trim( (string) $text ) );

	if ( '' === $text ) {
		return __( '(rating only, no text)', 'wholefeed-customer-reviews' );
	}

	return mb_strlen( $text ) > $length ? mb_substr( $text, 0, $length - 1 ) . '…' : $text;
}

/* ------------------------------------------------------------------
 * Google API
 * ---------------------------------------------------------------- */

/**
 * POST to the token endpoint.
 *
 * @param array $body Form fields.
 * @return array|WP_Error Decoded response.
 */
function wholefeed_google_token_request( $body ) {

	$response = wp_remote_post(
		WHOLEFEED_GOOGLE_TOKEN,
		array(
			'timeout' => 20,
			'body'    => $body,
		)
	);

	if ( is_wp_error( $response ) ) {
		/* translators: %s: error message */
		return new WP_Error( 'wholefeed_google_http', sprintf( __( 'Could not reach Google: %s', 'wholefeed-customer-reviews' ), wholefeed_google_clean_detail( $response->get_error_message() ) ) );
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	$code = (int) wp_remote_retrieve_response_code( $response );

	if ( 200 !== $code || ! is_array( $data ) || empty( $data['access_token'] ) ) {
		$detail = is_array( $data ) && ! empty( $data['error'] ) ? $data['error'] . ( ! empty( $data['error_description'] ) ? ': ' . $data['error_description'] : '' ) : (string) $code;
		$detail = wholefeed_google_clean_detail( $detail );
		/* translators: %s: error detail from Google */
		return new WP_Error( 'wholefeed_google_token', sprintf( __( 'Google rejected the sign-in (%s). Check the Client ID, Client Secret and redirect URI.', 'wholefeed-customer-reviews' ), $detail ), array( 'detail' => $detail ) );
	}

	return $data;
}

/**
 * A valid access token, refreshing when needed.
 *
 * @return string|WP_Error
 */
function wholefeed_google_access_token() {

	$g = wholefeed_google_get();

	if ( '' === $g['refresh_token'] ) {
		return new WP_Error( 'wholefeed_google_not_connected', __( 'Not connected to Google.', 'wholefeed-customer-reviews' ) );
	}

	if ( '' !== $g['access_token'] && (int) $g['access_expires'] > time() + 60 ) {
		return $g['access_token'];
	}

	$token = wholefeed_google_token_request(
		array(
			'refresh_token' => $g['refresh_token'],
			'client_id'     => $g['client_id'],
			'client_secret' => $g['client_secret'],
			'grant_type'    => 'refresh_token',
		)
	);

	if ( is_wp_error( $token ) ) {
		$detail = $token->get_error_data();
		if ( is_array( $detail ) && isset( $detail['detail'] ) && false !== strpos( $detail['detail'], 'invalid_grant' ) ) {
			wholefeed_google_update( array( 'needs_reconnect' => 1, 'access_token' => '', 'access_expires' => 0 ) );
			return new WP_Error( 'wholefeed_google_reconnect', __( 'Google no longer accepts this site\'s connection (it may have expired or been revoked). Click Reconnect on the Google import page.', 'wholefeed-customer-reviews' ) );
		}
		return $token;
	}

	wholefeed_google_update(
		array(
			'access_token'    => $token['access_token'],
			'access_expires'  => time() + (int) $token['expires_in'],
			'needs_reconnect' => 0,
		)
	);

	return $token['access_token'];
}

/**
 * Authenticated GET returning decoded JSON.
 *
 * @param string $url   Endpoint.
 * @param array  $query Query args.
 * @return array|WP_Error
 */
function wholefeed_google_api_get( $url, $query = array() ) {

	// Account and location names come from Google; refuse anything odd in the path.
	if ( ! preg_match( '#^https://[a-z]+\.googleapis\.com/v\d+/[A-Za-z0-9_/-]+$#', $url ) ) {
		return new WP_Error( 'wholefeed_google_bad_url', __( 'Unexpected account or location name from Google.', 'wholefeed-customer-reviews' ) );
	}

	$token = wholefeed_google_access_token();

	if ( is_wp_error( $token ) ) {
		return $token;
	}

	$response = wp_remote_get(
		add_query_arg( array_map( 'rawurlencode', $query ), $url ),
		array(
			'timeout' => 30,
			'headers' => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ),
		)
	);

	if ( is_wp_error( $response ) ) {
		/* translators: %s: error message */
		return new WP_Error( 'wholefeed_google_http', sprintf( __( 'Could not reach Google: %s', 'wholefeed-customer-reviews' ), wholefeed_google_clean_detail( $response->get_error_message() ) ) );
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 !== $code ) {
		$message = is_array( $data ) && isset( $data['error']['message'] ) ? wholefeed_google_clean_detail( $data['error']['message'] ) : '';

		if ( 403 === $code && '' === $message ) {
			$message = __( 'Permission denied. Check that the APIs are enabled and the project has been approved for Business Profile access.', 'wholefeed-customer-reviews' );
		}

		/* translators: 1: HTTP status, 2: message from Google */
		return new WP_Error( 'wholefeed_google_api', sprintf( __( 'Google returned an error (%1$d): %2$s', 'wholefeed-customer-reviews' ), $code, $message ) );
	}

	return is_array( $data ) ? $data : array();
}

/**
 * Every location the signed-in account can manage.
 *
 * @return array|WP_Error List of [account, location, title, address].
 */
function wholefeed_google_list_locations() {

	$accounts = wholefeed_google_api_get( WHOLEFEED_GOOGLE_ACCOUNTS, array( 'pageSize' => 20 ) );

	if ( is_wp_error( $accounts ) ) {
		return $accounts;
	}

	$out = array();

	foreach ( (array) ( isset( $accounts['accounts'] ) ? $accounts['accounts'] : array() ) as $account ) {

		if ( empty( $account['name'] ) ) {
			continue;
		}

		$page_token = '';
		$pages      = 0;

		do {
			$query = array( 'readMask' => 'name,title,storefrontAddress', 'pageSize' => 100 );

			if ( '' !== $page_token ) {
				$query['pageToken'] = $page_token;
			}

			$locations = wholefeed_google_api_get( WHOLEFEED_GOOGLE_LOCATION . $account['name'] . '/locations', $query );

			if ( is_wp_error( $locations ) ) {
				return $locations;
			}

			foreach ( (array) ( isset( $locations['locations'] ) ? $locations['locations'] : array() ) as $loc ) {

				if ( empty( $loc['name'] ) ) {
					continue;
				}

				$address = '';

				if ( ! empty( $loc['storefrontAddress'] ) && is_array( $loc['storefrontAddress'] ) ) {
					$parts = array();
					foreach ( array( 'addressLines', 'locality', 'administrativeArea' ) as $field ) {
						if ( empty( $loc['storefrontAddress'][ $field ] ) ) {
							continue;
						}
						$parts[] = is_array( $loc['storefrontAddress'][ $field ] ) ? implode( ', ', $loc['storefrontAddress'][ $field ] ) : $loc['storefrontAddress'][ $field ];
					}
					$address = implode( ', ', $parts );
				}

				$out[] = array(
					'account'  => sanitize_text_field( $account['name'] ),
					'location' => sanitize_text_field( $loc['name'] ),
					'title'    => sanitize_text_field( isset( $loc['title'] ) ? $loc['title'] : $loc['name'] ),
					'address'  => sanitize_text_field( $address ),
				);
			}

			$page_token = isset( $locations['nextPageToken'] ) ? (string) $locations['nextPageToken'] : '';
			$pages++;
		} while ( '' !== $page_token && $pages < 20 );
	}

	return $out;
}

/**
 * All reviews of the connected location, normalised.
 *
 * @return array|WP_Error Each: id, name, rating, text, date (Y-m-d), updated (string).
 */
function wholefeed_google_fetch_reviews() {

	$g = wholefeed_google_get();

	if ( ! wholefeed_google_is_connected() ) {
		return new WP_Error( 'wholefeed_google_not_connected', __( 'Not connected to Google.', 'wholefeed-customer-reviews' ) );
	}

	$stars = array( 'ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5 );
	$out   = array();
	$token = '';
	$pages = 0;

	do {
		$query = array( 'pageSize' => 50 );

		if ( '' !== $token ) {
			$query['pageToken'] = $token;
		}

		$data = wholefeed_google_api_get( WHOLEFEED_GOOGLE_REVIEWS . $g['account'] . '/' . $g['location'] . '/reviews', $query );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		foreach ( (array) ( isset( $data['reviews'] ) ? $data['reviews'] : array() ) as $review ) {

			if ( empty( $review['reviewId'] ) ) {
				continue;
			}

			$rating = isset( $review['starRating'], $stars[ $review['starRating'] ] ) ? $stars[ $review['starRating'] ] : 0;

			if ( $rating < 1 ) {
				continue;
			}

			$name = isset( $review['reviewer']['displayName'] ) ? sanitize_text_field( $review['reviewer']['displayName'] ) : '';

			if ( '' === $name ) {
				$name = __( 'A Google user', 'wholefeed-customer-reviews' );
			}

			$created = isset( $review['createTime'] ) ? strtotime( $review['createTime'] ) : false;
			$updated = isset( $review['updateTime'] ) ? (string) $review['updateTime'] : ( isset( $review['createTime'] ) ? (string) $review['createTime'] : '' );

			$out[] = array(
				'id'      => sanitize_text_field( $review['reviewId'] ),
				'name'    => $name,
				'rating'  => $rating,
				'text'    => sanitize_textarea_field( isset( $review['comment'] ) ? $review['comment'] : '' ),
				'date'    => $created ? wp_date( 'Y-m-d', $created ) : '',
				'updated' => sanitize_text_field( $updated ),
			);
		}

		$token = isset( $data['nextPageToken'] ) ? (string) $data['nextPageToken'] : '';
		$pages++;
	} while ( '' !== $token && $pages < 200 );

	/**
	 * Filter the normalised reviews fetched from Google before matching.
	 *
	 * @param array $out Reviews.
	 */
	return apply_filters( 'wholefeed_google_fetched_reviews', $out );
}

/* ------------------------------------------------------------------
 * Matching
 * ---------------------------------------------------------------- */

/**
 * Summaries of every local review with the source "Google".
 *
 * @return array Keyed by post ID: id, name, rating, text, date, google_id, updated.
 */
function wholefeed_google_local_reviews() {

	$ids = get_posts(
		array(
			'post_type'      => 'wholefeed_review',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, bounded by the review count.
				array( 'key' => '_wholefeed_source', 'value' => 'google' ),
			),
		)
	);

	update_meta_cache( 'post', $ids );

	$out = array();

	foreach ( $ids as $id ) {
		$out[ $id ] = array(
			'id'        => (int) $id,
			'name'      => (string) get_post_meta( $id, '_wholefeed_reviewer_name', true ),
			'rating'    => (int) get_post_meta( $id, '_wholefeed_rating', true ),
			'text'      => (string) get_post_meta( $id, '_wholefeed_review_text', true ),
			'date'      => (string) get_post_meta( $id, '_wholefeed_review_date', true ),
			'google_id' => (string) get_post_meta( $id, '_wholefeed_google_review_id', true ),
			'updated'   => (string) get_post_meta( $id, '_wholefeed_google_updated', true ),
		);
	}

	return $out;
}

/**
 * Lower-case, single-spaced, punctuation-free text for comparison.
 *
 * @param string $value Text.
 * @return string
 */
function wholefeed_google_normalise( $value ) {
	static $memo = array();

	$value = (string) $value;

	// The matcher compares every Google review with many local ones; the
	// same names and texts are normalised over and over, so remember them.
	if ( isset( $memo[ $value ] ) ) {
		return $memo[ $value ];
	}

	$normal = wholefeed_strtolower( $value );
	$normal = preg_replace( '/[^\p{L}\p{N}\s]/u', '', $normal );
	$normal = trim( preg_replace( '/\s+/u', ' ', (string) $normal ) );

	if ( count( $memo ) > 20000 ) {
		$memo = array();
	}
	$memo[ $value ] = $normal;

	return $normal;
}

/**
 * Do two reviewer names refer to the same person?
 *
 * Exact after normalising, or the same first name with one side's
 * surname abbreviated ("Jane Smith" and "Jane S.").
 *
 * @param string $a Name.
 * @param string $b Name.
 * @return bool
 */
function wholefeed_google_names_match( $a, $b ) {

	$a = wholefeed_google_normalise( $a );
	$b = wholefeed_google_normalise( $b );

	if ( '' === $a || '' === $b ) {
		return false;
	}

	if ( $a === $b ) {
		return true;
	}

	$pa = explode( ' ', $a );
	$pb = explode( ' ', $b );

	if ( $pa[0] !== $pb[0] ) {
		return false;
	}

	if ( 1 === count( $pa ) || 1 === count( $pb ) ) {
		return true; // "Jane" and "Jane Smith".
	}

	$la = end( $pa );
	$lb = end( $pb );

	return 0 === strpos( $la, $lb ) || 0 === strpos( $lb, $la );
}

/**
 * How alike two reviews are, 0..1.
 *
 * @param array $google Normalised Google review.
 * @param array $local  Local summary.
 * @return float
 */
function wholefeed_google_similarity( $google, $local ) {

	if ( ! wholefeed_google_names_match( $google['name'], $local['name'] ) ) {
		return 0.0;
	}

	$gt = wholefeed_google_normalise( $google['text'] );
	$lt = wholefeed_google_normalise( $local['text'] );

	$days = null;

	if ( '' !== $google['date'] && '' !== $local['date'] ) {
		$days = abs( ( strtotime( $google['date'] ) - strtotime( $local['date'] ) ) / DAY_IN_SECONDS );
	}

	if ( '' !== $gt && '' !== $lt ) {

		if ( $gt === $lt ) {
			$score = 1.0;
		} elseif ( ( mb_strlen( $gt ) >= 20 && wholefeed_str_contains( $lt, $gt ) ) || ( mb_strlen( $lt ) >= 20 && wholefeed_str_contains( $gt, $lt ) ) ) {
			$score = 0.92;
		} else {
			$ga = mb_substr( $gt, 0, 1500 );
			$la = mb_substr( $lt, 0, 1500 );
			$gl = strlen( $ga );
			$ll = strlen( $la );

			// similar_text() can at best score 2 * shorter / (both lengths);
			// skip the (slow) comparison when that cannot reach the 0.6 bar.
			if ( 2 * min( $gl, $ll ) / max( 1, $gl + $ll ) < 0.6 ) {
				$score = 0.0;
			} else {
				similar_text( $ga, $la, $percent );
				$score = $percent / 100;
				if ( $score < 0.6 ) {
					$score = 0.0;
				}
			}
		}
	} elseif ( '' === $gt && '' === $lt ) {
		// Rating-only reviews: name, rating and a close date is all there is.
		// Without a close date it is still worth offering as a possible match.
		$score = ( null !== $days && $days <= 45 ) ? 0.86 : 0.65;
	} else {
		$score = 0.3; // One has text, the other does not.
	}

	if ( $score <= 0 ) {
		return 0.0;
	}

	if ( $google['rating'] !== $local['rating'] ) {
		$score = min( $score, 0.55 );
	}

	if ( null !== $days ) {
		if ( $days <= 45 ) {
			$score = min( 1.0, $score + 0.04 );
		} elseif ( $days > 400 ) {
			$score -= 0.15;
		}
	}

	return max( 0.0, $score );
}

/**
 * Compare the fetched reviews with what is on the site.
 *
 * @param array $google_reviews From wholefeed_google_fetch_reviews().
 * @return array {
 *   reviews:            Google reviews with 'default' (import|link|update|same|hide:<reason>) and 'linked_post'.
 *   matches:            Google ID => list of [post_id, score, strong], best first.
 *   existing:           Local summaries keyed by post ID.
 *   unmatched_existing: Local post IDs with no link and no candidate.
 * }
 */
function wholefeed_google_build_plan( $google_reviews ) {

	$g        = wholefeed_google_get();
	$skipped  = array_flip( (array) $g['skipped'] );
	$existing = wholefeed_google_local_reviews();
	$by_gid   = array();
	$unlinked = array();

	foreach ( $existing as $post_id => $e ) {
		if ( '' !== $e['google_id'] ) {
			$by_gid[ $e['google_id'] ] = $post_id;
		} else {
			$unlinked[ $post_id ] = $e;
		}
	}

	// Score (Google review, unlinked local review) pairs. Names only match
	// when their first word does (see wholefeed_google_names_match()), so
	// group local reviews by it and only compare within a group.
	$pairs   = array();
	$buckets = array();

	foreach ( $unlinked as $post_id => $e ) {
		$first = strtok( wholefeed_google_normalise( $e['name'] ), ' ' );
		if ( false !== $first && '' !== $first ) {
			$buckets[ $first ][ $post_id ] = $e;
		}
	}

	foreach ( $google_reviews as $gi => $review ) {

		if ( isset( $by_gid[ $review['id'] ] ) ) {
			continue;
		}

		$first = strtok( wholefeed_google_normalise( $review['name'] ), ' ' );

		if ( false === $first || ! isset( $buckets[ $first ] ) ) {
			continue;
		}

		foreach ( $buckets[ $first ] as $post_id => $e ) {
			$score = wholefeed_google_similarity( $review, $e );
			if ( $score >= 0.5 ) {
				$pairs[] = array( 'gi' => $gi, 'post_id' => $post_id, 'score' => $score );
			}
		}
	}

	usort(
		$pairs,
		function ( $a, $b ) {
			return $b['score'] <=> $a['score'];
		}
	);

	// Greedy: each local review is offered as the best candidate once.
	$matches     = array();
	$claimed     = array();
	$claimed_gi  = array();

	foreach ( $pairs as $pair ) {
		$gid = $google_reviews[ $pair['gi'] ]['id'];

		if ( isset( $claimed[ $pair['post_id'] ] ) && $claimed[ $pair['post_id'] ] !== $gid ) {
			continue;
		}

		if ( ! isset( $matches[ $gid ] ) ) {
			$matches[ $gid ] = array();
		}

		if ( count( $matches[ $gid ] ) >= 3 ) {
			continue;
		}

		$matches[ $gid ][] = array(
			'post_id' => $pair['post_id'],
			'score'   => $pair['score'],
			'strong'  => $pair['score'] >= 0.85,
		);

		if ( ! isset( $claimed_gi[ $gid ] ) && $pair['score'] >= 0.85 ) {
			$claimed[ $pair['post_id'] ] = $gid;
			$claimed_gi[ $gid ]          = $pair['post_id'];
		}
	}

	$reviews = array();

	foreach ( $google_reviews as $review ) {

		$review['linked_post'] = 0;

		if ( isset( $by_gid[ $review['id'] ] ) ) {
			$post_id               = $by_gid[ $review['id'] ];
			$review['linked_post'] = $post_id;
			$review['default']     = ( $existing[ $post_id ]['updated'] !== $review['updated'] ) ? 'update' : 'same';
		} elseif ( isset( $skipped[ $review['id'] ] ) ) {
			// Skipped by a version before 3.0.0, when a review could be left
			// out entirely. Every review is now imported; this one hidden
			// until someone gives a reason (or shows it).
			$review['default'] = 'hide:' . WHOLEFEED_REASON_NEEDED;
		} elseif ( isset( $matches[ $review['id'] ] ) && $matches[ $review['id'] ][0]['strong'] ) {
			$review['default'] = 'link';
		} else {
			$review['default'] = 'import';
		}

		$reviews[] = $review;
	}

	$offered = array();
	foreach ( $matches as $list ) {
		foreach ( $list as $c ) {
			$offered[ $c['post_id'] ] = true;
		}
	}

	$unmatched_existing = array();
	foreach ( $unlinked as $post_id => $e ) {
		if ( ! isset( $offered[ $post_id ] ) ) {
			$unmatched_existing[] = $post_id;
		}
	}

	return array(
		'reviews'            => $reviews,
		'matches'            => $matches,
		'existing'           => $existing,
		'unmatched_existing' => $unmatched_existing,
	);
}

/* ------------------------------------------------------------------
 * Applying changes
 * ---------------------------------------------------------------- */

/**
 * Carry out a plan, with the owner's per-review decisions.
 *
 * @param array $plan      From wholefeed_google_build_plan().
 * @param array $decisions Google ID => import | hide:<reason> | link:<post_id>. Missing IDs use the plan's default.
 * @return array Counts: total, imported, hidden (of those imported), updated, linked, missing, failed.
 */
function wholefeed_google_apply_plan( $plan, $decisions = array() ) {

	$g        = wholefeed_google_get();
	$skipped  = array_flip( (array) $g['skipped'] );
	$existing = $plan['existing'];
	$result   = array( 'total' => count( $plan['reviews'] ), 'imported' => 0, 'hidden' => 0, 'updated' => 0, 'linked' => 0, 'missing' => 0, 'failed' => 0, 'error' => '' );
	$seen     = array();
	$taken    = array();

	// The plan may be out of date: a preview stays valid for an hour, and a
	// sync may have imported or linked reviews since. Check the database, not
	// the plan, for what is already here.
	$on_site = wholefeed_google_linked_ids();
	$linked  = array_flip( $on_site );

	wholefeed_begin_bulk();

	foreach ( $plan['reviews'] as $review ) {

		$seen[ $review['id'] ] = true;

		if ( ! empty( $review['linked_post'] ) ) {
			if ( 'update' === $review['default'] ) {
				wholefeed_google_write_review( (int) $review['linked_post'], $review );
				$result['updated']++;
			}
			continue;
		}

		$decision = isset( $decisions[ $review['id'] ] ) ? $decisions[ $review['id'] ] : $review['default'];

		// Anything other than the choices the preview offers means "use the
		// default". "Reason needed" can only come from the plan itself.
		$hide_choice = 0 === strpos( $decision, 'hide:' ) && isset( wholefeed_hide_reasons()[ substr( $decision, 5 ) ] );
		if ( ! in_array( $decision, array( 'import', 'link' ), true ) && ! preg_match( '/^link:\d+$/', $decision ) && ! $hide_choice ) {
			$decision = $review['default'];
		}

		if ( 'link' === $decision ) {
			$decision = isset( $plan['matches'][ $review['id'] ][0] ) ? 'link:' . $plan['matches'][ $review['id'] ][0]['post_id'] : 'import';
		}

		// Every Google review is imported. A hidden one carries its reason.
		$hide_reason = '';
		if ( 0 === strpos( $decision, 'hide:' ) ) {
			$hide_reason = substr( $decision, 5 );
			$decision    = 'import';
		}

		unset( $skipped[ $review['id'] ] );

		// Already on the site (added since the plan was made): refresh that
		// review instead of adding a second copy.
		if ( isset( $on_site[ $review['id'] ] ) ) {
			wholefeed_google_write_review( $on_site[ $review['id'] ], $review );
			$result['updated']++;
			continue;
		}

		if ( 0 === strpos( $decision, 'link:' ) ) {
			$post_id = (int) substr( $decision, 5 );

			// Any Google review on this site that is not linked yet can be
			// linked (the preview lists them all), each to one Google review.
			if ( isset( $existing[ $post_id ] ) && ! isset( $linked[ $post_id ] ) && ! isset( $taken[ $post_id ] ) && 'wholefeed_review' === get_post_type( $post_id ) ) {
				$taken[ $post_id ]        = true;
				$on_site[ $review['id'] ] = $post_id;
				$linked[ $post_id ]       = $review['id'];
				wholefeed_google_write_review( $post_id, $review );
				$result['linked']++;
				continue;
			}

			$decision = 'import';
		}

		if ( 'import' === $decision ) {
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'   => 'wholefeed_review',
						'post_status' => 'publish',
						'post_title'  => $review['name'],
						'meta_input'  => array(
							'_wholefeed_reviewer_name'      => $review['name'],
							'_wholefeed_review_date'        => $review['date'],
							'_wholefeed_rating'             => $review['rating'],
							'_wholefeed_review_text'        => $review['text'],
							'_wholefeed_source'             => 'google',
							'_wholefeed_source_label'       => '',
							'_wholefeed_review_url'         => '',
							'_wholefeed_display_on_website' => '' === $hide_reason ? '1' : '0',
							'_wholefeed_hidden_reason'      => $hide_reason,
							'_wholefeed_pinned'             => '0',
							'_wholefeed_google_review_id'   => $review['id'],
							'_wholefeed_google_updated'     => $review['updated'],
						),
					)
				),
				true
			);

			if ( is_wp_error( $post_id ) || ! $post_id ) {
				$result['failed']++;
			} else {
				$result['imported']++;
				if ( '' !== $hide_reason ) {
					$result['hidden']++;
				}
				$on_site[ $review['id'] ] = (int) $post_id;
				$linked[ (int) $post_id ] = $review['id'];
			}
		}
	}

	// Flag linked reviews that Google no longer returns; clear the flag on ones it does.
	foreach ( $existing as $post_id => $e ) {

		if ( '' === $e['google_id'] && ! isset( $taken[ $post_id ] ) ) {
			continue;
		}

		if ( isset( $seen[ $e['google_id'] ] ) || isset( $taken[ $post_id ] ) ) {
			delete_post_meta( $post_id, '_wholefeed_google_missing' );
		} else {
			update_post_meta( $post_id, '_wholefeed_google_missing', '1' );
			$result['missing']++;
		}
	}

	wholefeed_google_update( array( 'skipped' => array_keys( $skipped ), 'first_sync_done' => 1 ) );
	wholefeed_end_bulk();

	return $result;
}

/**
 * Overwrite a local review with Google's current version, keeping local choices.
 *
 * @param int   $post_id Review post.
 * @param array $review  Normalised Google review.
 */
function wholefeed_google_write_review( $post_id, $review ) {

	update_post_meta( $post_id, '_wholefeed_reviewer_name', wp_slash( $review['name'] ) );
	update_post_meta( $post_id, '_wholefeed_rating', $review['rating'] );
	update_post_meta( $post_id, '_wholefeed_review_text', wp_slash( $review['text'] ) );
	update_post_meta( $post_id, '_wholefeed_source', 'google' );
	update_post_meta( $post_id, '_wholefeed_google_review_id', $review['id'] );
	update_post_meta( $post_id, '_wholefeed_google_updated', $review['updated'] );
	delete_post_meta( $post_id, '_wholefeed_google_missing' );

	if ( '' !== $review['date'] ) {
		update_post_meta( $post_id, '_wholefeed_review_date', $review['date'] );
	}

	$post = get_post( $post_id );

	if ( $post && ( '' === trim( $post->post_title ) || $post->post_title !== $review['name'] ) ) {
		wp_update_post( array( 'ID' => $post_id, 'post_title' => $review['name'] ) );
	}
}

/**
 * Fetch and apply in one go, using the plan's defaults (strong matches link, the rest import).
 *
 * @return array|WP_Error Result counts.
 */
function wholefeed_google_run_sync() {

	if ( ! wholefeed_google_lock() ) {
		return wholefeed_google_locked_error();
	}

	try {
		wholefeed_google_migrate_encryption();

		$reviews = wholefeed_google_fetch_reviews();

		if ( is_wp_error( $reviews ) ) {
			wholefeed_google_record_result( array( 'error' => $reviews->get_error_message() ) );
			return $reviews;
		}

		$plan   = wholefeed_google_build_plan( $reviews );
		$result = wholefeed_google_apply_plan( $plan, array() );

		wholefeed_google_record_result( $result );

		return $result;
	} finally {
		wholefeed_google_unlock();
	}
}

/**
 * Take the sync lock, so only one sync or Apply writes reviews at a time
 * (the daily sync, "Sync now" and Apply in another tab could otherwise
 * import the same Google reviews twice).
 *
 * The lock is a row in the options table, inserted with INSERT IGNORE:
 * only one request can create it, even at the same instant. This is how
 * WordPress locks its own upgrades (WP_Upgrader::create_lock()). The
 * object cache can't be used: without a persistent cache it only lasts
 * one request. A lock older than 15 minutes is from a sync that died and
 * is taken over.
 *
 * @return bool True if this request now holds the lock.
 */
function wholefeed_google_lock() {
	global $wpdb;

	$name = 'wholefeed_google_sync_lock';

	for ( $attempt = 0; $attempt < 2; $attempt++ ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an atomic insert is the lock; a cached read could not be.
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'no' )", $name, (string) time() ) ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must read the row itself, not a cached copy.
		$since = (string) $wpdb->get_var( $wpdb->prepare( "SELECT `option_value` FROM `{$wpdb->options}` WHERE `option_name` = %s", $name ) );

		if ( '' !== $since && (int) $since > time() - 15 * MINUTE_IN_SECONDS ) {
			return false;
		}

		// Stale: remove it, but only if nobody has replaced it meanwhile.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-delete on the lock row.
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE `option_name` = %s AND `option_value` = %s", $name, $since ) );
	}

	return false;
}

/**
 * Release the sync lock.
 */
function wholefeed_google_unlock() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock row is never cached (see wholefeed_google_lock()).
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE `option_name` = %s", 'wholefeed_google_sync_lock' ) );
}

/**
 * The error shown when another sync holds the lock.
 *
 * @return WP_Error
 */
function wholefeed_google_locked_error() {
	return new WP_Error( 'wholefeed_google_locked', __( 'Another sync is running (the daily sync, or Sync now or Apply in another tab). Wait a minute, then try again.', 'wholefeed-customer-reviews' ) );
}

/**
 * Google review IDs already on this site, read fresh from the database.
 *
 * @return array<string, int> Google review ID => post ID.
 */
function wholefeed_google_linked_ids() {

	$ids = get_posts(
		array(
			'post_type'      => 'wholefeed_review',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only, bounded by the review count.
				array(
					'key'     => '_wholefeed_google_review_id',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);

	update_meta_cache( 'post', $ids );

	$out = array();
	foreach ( $ids as $id ) {
		$out[ (string) get_post_meta( $id, '_wholefeed_google_review_id', true ) ] = (int) $id;
	}

	return $out;
}

/**
 * Remember when and how the last sync went.
 *
 * @param array $result Counts, or ['error' => message].
 */
function wholefeed_google_record_result( $result ) {
	wholefeed_google_update(
		array(
			'last_sync'   => time(),
			'last_result' => wp_parse_args( $result, array( 'total' => 0, 'imported' => 0, 'hidden' => 0, 'updated' => 0, 'linked' => 0, 'missing' => 0, 'failed' => 0, 'error' => '' ) ),
		)
	);
}

/**
 * One sentence about a result.
 *
 * @param array $result Counts.
 * @return string
 */
function wholefeed_google_describe_result( $result ) {
	return sprintf(
		/* translators: 1: imported, 2: updated, 3: linked, 4: no longer on Google */
		__( 'Sync finished: %1$d imported, %2$d updated, %3$d linked to existing reviews, %4$d no longer on Google.', 'wholefeed-customer-reviews' ),
		(int) $result['imported'],
		(int) $result['updated'],
		(int) $result['linked'],
		(int) $result['missing']
	) . ( ! empty( $result['hidden'] )
		/* translators: %d: number of reviews */
		? ' ' . sprintf( _n( '%d of the imported reviews is hidden for the reason you chose.', '%d of the imported reviews are hidden for the reasons you chose.', (int) $result['hidden'], 'wholefeed-customer-reviews' ), (int) $result['hidden'] )
		: '' ) . wholefeed_google_describe_failed( $result );
}

/**
 * " N could not be saved..." when an import failed, else ''.
 *
 * @param array $result Counts.
 * @return string
 */
function wholefeed_google_describe_failed( $result ) {
	$failed = isset( $result['failed'] ) ? (int) $result['failed'] : 0;

	if ( $failed < 1 ) {
		return '';
	}

	/* translators: %d: number of reviews */
	return ' ' . sprintf( _n( '%d review could not be saved; run the sync again to retry it.', '%d reviews could not be saved; run the sync again to retry them.', $failed, 'wholefeed-customer-reviews' ), $failed );
}

/* ------------------------------------------------------------------
 * Scheduled sync
 * ---------------------------------------------------------------- */

/**
 * Turn the daily event on or off.
 *
 * @param bool $on Whether to schedule.
 */
function wholefeed_google_schedule( $on ) {

	$next = wp_next_scheduled( WHOLEFEED_GOOGLE_CRON );

	if ( $on && ! $next ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', WHOLEFEED_GOOGLE_CRON );
	} elseif ( ! $on && $next ) {
		wp_clear_scheduled_hook( WHOLEFEED_GOOGLE_CRON );
	}
}

/**
 * The daily run.
 */
function wholefeed_google_cron_sync() {

	$g = wholefeed_google_get();

	if ( ! $g['auto_sync'] || ! wholefeed_google_is_connected() || ! $g['first_sync_done'] ) {
		return;
	}

	wholefeed_google_run_sync();
}
add_action( WHOLEFEED_GOOGLE_CRON, 'wholefeed_google_cron_sync' );

/**
 * Deactivation: drop the scheduled event (settings and reviews stay).
 */
function wholefeed_google_deactivate() {
	wp_clear_scheduled_hook( WHOLEFEED_GOOGLE_CRON );
}
register_deactivation_hook( WHOLEFEED_FILE, 'wholefeed_google_deactivate' );

/**
 * Put the daily event back when automatic sync is on but nothing is
 * scheduled. Deactivating the plugin removes the event, and reactivating
 * it, or switching to the WordPress.org copy (whose own activation is
 * skipped while the other copy is still running), does not add it back.
 */
function wholefeed_google_restore_schedule() {

	if ( wp_next_scheduled( WHOLEFEED_GOOGLE_CRON ) ) {
		return;
	}

	$g = wholefeed_google_get();

	if ( $g['auto_sync'] && wholefeed_google_is_connected() ) {
		wholefeed_google_schedule( true );
	}
}
add_action( 'admin_init', 'wholefeed_google_restore_schedule' );

/* ------------------------------------------------------------------
 * Admin list and edit screen hints
 * ---------------------------------------------------------------- */

/**
 * Note synced and missing reviews in the Source column.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 */
function wholefeed_google_column_note( $column, $post_id ) {

	if ( 'wholefeed_source' !== $column || '' === (string) get_post_meta( $post_id, '_wholefeed_google_review_id', true ) ) {
		return;
	}

	if ( '1' === get_post_meta( $post_id, '_wholefeed_google_missing', true ) ) {
		echo '<br><span class="if-admin-warn" title="' . esc_attr__( 'The last sync did not find this review on your Google Business Profile. It may have been removed by the reviewer or by Google.', 'wholefeed-customer-reviews' ) . '">' . esc_html__( 'No longer on Google', 'wholefeed-customer-reviews' ) . '</span>';
	} else {
		echo '<br><span class="if-admin-hidden">' . esc_html__( 'Synced', 'wholefeed-customer-reviews' ) . '</span>';
	}
}
add_action( 'manage_wholefeed_review_posts_custom_column', 'wholefeed_google_column_note', 11, 2 );

/**
 * Tell the editor that some fields will be overwritten by the next sync.
 *
 * @param WP_Post $post Review being edited.
 */
function wholefeed_google_edit_notice( $post ) {

	if ( ! $post || 'wholefeed_review' !== $post->post_type || '' === (string) get_post_meta( $post->ID, '_wholefeed_google_review_id', true ) ) {
		return;
	}

	$missing = '1' === get_post_meta( $post->ID, '_wholefeed_google_missing', true );
	?>
	<div class="notice notice-info inline" style="margin: 0 0 16px;">
		<p>
			<?php
			if ( $missing ) {
				esc_html_e( 'This review was imported from Google but the last sync no longer found it on your profile. It is kept as it was; hide or delete it if you prefer.', 'wholefeed-customer-reviews' );
			} else {
				esc_html_e( 'This review is synced from Google. The reviewer name, rating, text and date are replaced with Google\'s current version at each sync, so edits to those fields here will not last. Showing, hiding, pinning and categories are kept.', 'wholefeed-customer-reviews' );
			}
			?>
		</p>
	</div>
	<?php
}
add_action( 'edit_form_after_title', 'wholefeed_google_edit_notice' );

/**
 * Styles for the Google import page.
 *
 * @param string $hook Current admin page hook.
 */
function wholefeed_google_assets( $hook ) {

	if ( 'wholefeed_review_page_wholefeed-google' !== $hook ) {
		return;
	}

	wp_enqueue_script( 'wholefeed-google-preview', WHOLEFEED_URL . 'assets/js/google-preview.js', array(), wholefeed_asset_version( 'assets/js/google-preview.js' ), true );

	wp_add_inline_style(
		'common',
		'.if-google-wrap .if-admin-stars{color:#f5a623;letter-spacing:1px;font-size:14px;margin:0 6px}'
		. '.if-google-wrap .if-admin-hidden{color:#a7aaad}'
		. '.if-google-wrap .if-help summary{cursor:pointer;color:#2271b1}'
		. '.if-google-wrap .if-help summary:hover{color:#135e96}'
		. '.if-google-wrap .if-help ol{margin:10px 0 0 1.4em}'
		. '.if-google-wrap .if-help li{margin-bottom:8px}'
		. '.if-google-wrap .if-setup-guide{background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:12px 16px}'
		. '.if-google-wrap .if-setup-guide[open] summary{margin-bottom:6px}'
		. '.if-google-wrap .if-setup-guide ol ul{list-style:disc;margin:6px 0 0 1.2em}'
		. '.if-google-wrap .if-setup-guide ol ul li{margin-bottom:6px}'
		. '.if-google-wrap .if-google-preview td{vertical-align:top}'
		. '.if-google-wrap .if-google-preview select{max-width:100%}'
	);
}
add_action( 'admin_enqueue_scripts', 'wholefeed_google_assets' );
