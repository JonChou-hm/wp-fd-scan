<?php
/**
 * Yönetim paneli: Ayarlar > 3rkadir Cookie Consent Manager for Google Consent Mode
 *
 * @package R3_ConsentMode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ayarlar menüsüne sayfa ekler.
 */
function r3cm_admin_menu() {
	add_options_page(
		__( '3rkadir Cookie Consent Manager for Google Consent Mode', '3rkadir-cookie-consent-for-google-consent-mode' ),
		__( 'Cookie Consent', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'manage_options',
		'3rkadir-cookie-consent-for-google-consent-mode',
		'r3cm_render_settings_page'
	);
}
add_action( 'admin_menu', 'r3cm_admin_menu' );

/**
 * Eklenti listesine "Ayarlar" bağlantısı ekler.
 *
 * @param array $links Mevcut bağlantılar.
 * @return array
 */
function r3cm_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=3rkadir-cookie-consent-for-google-consent-mode' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', '3rkadir-cookie-consent-for-google-consent-mode' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( R3CM_FILE ), 'r3cm_action_links' );

/**
 * Eklenti listesindeki satıra destek bağlantısı ekler.
 *
 * @param array  $links Mevcut bağlantılar.
 * @param string $file  Eklenti dosyası.
 * @return array
 */
function r3cm_row_meta( $links, $file ) {
	if ( plugin_basename( R3CM_FILE ) === $file ) {
		$links[] = '<a href="' . esc_url( 'mailto:' . R3CM_SUPPORT_EMAIL ) . '">' . esc_html__( 'Support', '3rkadir-cookie-consent-for-google-consent-mode' ) . '</a>';
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'r3cm_row_meta', 10, 2 );

/**
 * Ayarı Settings API ile kaydeder (nonce, options.php tarafından doğrulanır).
 */
function r3cm_register_settings() {
	register_setting(
		'r3cm_group',
		R3CM_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'r3cm_sanitize_options',
			'default'           => r3cm_defaults(),
		)
	);
}
add_action( 'admin_init', 'r3cm_register_settings' );

/**
 * Gelen ayarları temizler.
 *
 * @param mixed $input Form verisi.
 * @return array
 */
function r3cm_sanitize_options( $input ) {
	$defaults = r3cm_defaults();
	$presets  = r3cm_theme_presets();
	$input    = is_array( $input ) ? $input : array();
	$output   = array();

	$output['enabled']     = empty( $input['enabled'] ) ? '0' : '1';
	$output['footer_link'] = empty( $input['footer_link'] ) ? '0' : '1';

	$theme           = ( isset( $input['theme'] ) && is_string( $input['theme'] ) ) ? sanitize_key( $input['theme'] ) : $defaults['theme'];
	$output['theme'] = isset( $presets[ $theme ] ) ? $theme : $defaults['theme'];

	$days                  = ( isset( $input['expiry_days'] ) && is_scalar( $input['expiry_days'] ) ) ? absint( $input['expiry_days'] ) : 0;
	$output['expiry_days'] = in_array( $days, r3cm_expiry_choices(), true ) ? (string) $days : $defaults['expiry_days'];

	// Boş ya da varsayılana eşit metinler boş saklanır; böylece varsayılan çevrilebilir kalır.
	foreach ( r3cm_text_keys() as $key ) {
		$value          = ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) ? sanitize_text_field( $input[ $key ] ) : '';
		$output[ $key ] = ( '' === $value || $value === $defaults[ $key ] ) ? '' : $value;
	}

	$output['policy_url'] = ( isset( $input['policy_url'] ) && is_string( $input['policy_url'] ) ) ? esc_url_raw( trim( $input['policy_url'] ) ) : '';

	// Boş ya da tema rengine eşit değerler boş saklanır; renk temayı takip eder.
	foreach ( array( 'bg_color', 'text_color', 'accent_color', 'reject_color' ) as $key ) {
		$color = ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) ? sanitize_hex_color( $input[ $key ] ) : '';
		if ( $color && 0 === strcasecmp( $color, $presets[ $output['theme'] ][ $key ] ) ) {
			$color = '';
		}
		$output[ $key ] = $color ? $color : '';
	}

	return $output;
}

/**
 * Yönetim sayfası için dosyaları yükler.
 *
 * @param string $hook_suffix Geçerli admin sayfası.
 */
function r3cm_admin_assets( $hook_suffix ) {
	if ( 'settings_page_3rkadir-cookie-consent-for-google-consent-mode' !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_style(
		'r3cm-admin',
		R3CM_URL . 'assets/css/admin.css',
		array( 'wp-color-picker' ),
		R3CM_VERSION
	);

	wp_enqueue_script(
		'r3cm-admin',
		R3CM_URL . 'assets/js/admin.js',
		array( 'wp-color-picker' ),
		R3CM_VERSION,
		true
	);
}
add_action( 'admin_enqueue_scripts', 'r3cm_admin_assets' );

/**
 * Ayarları varsayılana döndürür (nonce + yetki kontrollü).
 */
function r3cm_handle_reset() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', '3rkadir-cookie-consent-for-google-consent-mode' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'r3cm_reset_action', 'r3cm_reset_nonce' );

	delete_option( R3CM_OPTION );

	wp_safe_redirect(
		add_query_arg(
			array(
				'page'  => '3rkadir-cookie-consent-for-google-consent-mode',
				'reset' => '1',
			),
			admin_url( 'options-general.php' )
		)
	);
	exit;
}
add_action( 'admin_post_r3cm_reset', 'r3cm_handle_reset' );

/**
 * Ayar sayfasını çizer.
 */
function r3cm_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$options  = r3cm_get_options();
	$defaults = r3cm_defaults();
	$presets  = r3cm_theme_presets();
	$name     = R3CM_OPTION;

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Yalnızca bildirim göstermek için okunuyor.
	$was_reset = isset( $_GET['reset'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['reset'] ) );

	$tabs = array(
		'general'    => __( 'General', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'texts'      => __( 'Texts', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'appearance' => __( 'Appearance', '3rkadir-cookie-consent-for-google-consent-mode' ),
	);

	$text_fields = array(
		'button_accept' => __( 'Accept button text', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'button_reject' => __( 'Reject button text', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'button_prefs'  => __( 'Preferences button text', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'button_save'   => __( 'Save selection button text', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'policy_text'   => __( 'Policy link text', '3rkadir-cookie-consent-for-google-consent-mode' ),
	);

	$colors = array(
		'bg_color'     => __( 'Background color', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'text_color'   => __( 'Text color', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'accent_color' => __( 'Accent color (Accept button)', '3rkadir-cookie-consent-for-google-consent-mode' ),
		'reject_color' => __( 'Reject button color', '3rkadir-cookie-consent-for-google-consent-mode' ),
	);
	?>
	<div class="wrap r3cm-admin" id="r3cm-admin">
		<h1 class="screen-reader-text"><?php echo esc_html__( '3rkadir Cookie Consent Manager for Google Consent Mode', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></h1>

		<?php if ( $was_reset ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Settings have been reset to defaults.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p></div>
		<?php endif; ?>

		<header class="r3cm-hero">
			<div class="r3cm-logo" aria-hidden="true">3<span>R</span></div>
			<div class="r3cm-hero__text">
				<p class="r3cm-hero__title">
					<?php echo esc_html__( '3rkadir Cookie Consent Manager for Google Consent Mode', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>
					<span class="r3cm-pill"><?php echo esc_html( 'v' . R3CM_VERSION ); ?></span>
				</p>
				<p class="r3cm-hero__sub"><?php echo esc_html__( 'Cookie consent manager compatible with Google Consent Mode v2', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
			</div>
			<span class="r3cm-hero__badge"><?php echo esc_html( 'Consent Mode v2' ); ?></span>
		</header>

		<div class="r3cm-tabs" role="tablist" aria-label="<?php echo esc_attr__( 'Settings tabs', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>">
			<?php foreach ( $tabs as $slug => $label ) : ?>
				<button type="button" class="r3cm-tab" role="tab" id="r3cm-tab-<?php echo esc_attr( $slug ); ?>" aria-controls="r3cm-panel-<?php echo esc_attr( $slug ); ?>" aria-selected="<?php echo 'general' === $slug ? 'true' : 'false'; ?>" data-r3cm-tab="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></button>
			<?php endforeach; ?>
		</div>

		<form method="post" action="options.php" class="r3cm-body">
			<?php settings_fields( 'r3cm_group' ); ?>

			<!-- General -->
			<section class="r3cm-panel" role="tabpanel" id="r3cm-panel-general" aria-labelledby="r3cm-tab-general">
				<div class="r3cm-card">
					<div class="r3cm-card__body">
						<div class="r3cm-row r3cm-row--inline">
							<div class="r3cm-row__info">
								<label class="r3cm-row__label" for="r3cm-enabled"><?php echo esc_html__( 'Banner', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></label>
								<p class="r3cm-row__help"><?php echo esc_html__( 'Enable the banner and the Consent Mode v2 code', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>. <?php echo esc_html__( 'If disabled, no banner is shown and no consent code is added to your site.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
							</div>
							<span class="r3cm-switch">
								<input type="checkbox" id="r3cm-enabled" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( '1', (string) $options['enabled'] ); ?> />
								<span class="r3cm-switch__track" aria-hidden="true"></span>
							</span>
						</div>
						<div class="r3cm-row r3cm-row--inline">
							<div class="r3cm-row__info">
								<label class="r3cm-row__label" for="r3cm-footer-link"><?php echo esc_html__( 'Cookie Preferences link', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></label>
								<p class="r3cm-row__help"><?php echo esc_html__( 'Automatically add a "Cookie Preferences" link to the bottom of the page', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>. <?php echo esc_html__( 'Visitors can click the link to change their decision later. If you turn it off, you can add a link with the data-r3cm-open attribute to your own menu.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
							</div>
							<span class="r3cm-switch">
								<input type="checkbox" id="r3cm-footer-link" name="<?php echo esc_attr( $name ); ?>[footer_link]" value="1" <?php checked( '1', (string) $options['footer_link'] ); ?> />
								<span class="r3cm-switch__track" aria-hidden="true"></span>
							</span>
						</div>
						<div class="r3cm-row">
							<div class="r3cm-row__info">
								<span class="r3cm-row__label" id="r3cm-expiry-label"><?php echo esc_html__( 'Preference validity period', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></span>
								<p class="r3cm-row__help"><?php echo esc_html__( 'When the period ends, the visitor is asked for consent again.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
							</div>
							<div class="r3cm-seg" role="radiogroup" aria-labelledby="r3cm-expiry-label">
								<?php foreach ( r3cm_expiry_choices() as $days ) : ?>
									<label class="r3cm-seg__item">
										<input type="radio" name="<?php echo esc_attr( $name ); ?>[expiry_days]" value="<?php echo esc_attr( $days ); ?>" <?php checked( (int) $options['expiry_days'], $days ); ?> />
										<span>
											<?php
											/* translators: %d: number of days. */
											echo esc_html( sprintf( __( '%d Days', '3rkadir-cookie-consent-for-google-consent-mode' ), $days ) );
											?>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
				</div>

				<div class="r3cm-card">
					<div class="r3cm-card__head">
						<h2 class="r3cm-card__title"><?php echo esc_html__( 'Google Consent Mode Status', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></h2>
					</div>
					<div class="r3cm-card__body">
						<div
							id="r3cm-status"
							data-days="<?php echo esc_attr( $options['expiry_days'] ); ?>"
							data-none="<?php echo esc_attr__( 'No saved preference in this browser (default: denied).', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>"
							data-expired="<?php echo esc_attr__( 'The saved preference has expired; the visitor will be asked again.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>"
							data-valid-until="<?php echo esc_attr__( 'Preference valid until:', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>"
							data-reset-msg="<?php echo esc_attr__( 'Preference cleared. The banner will appear again when you reopen the site.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>"
						>
							<ul class="r3cm-status">
								<li data-status="analytics" class="is-denied"><span class="r3cm-status__icon" aria-hidden="true">&#10007;</span><span><?php echo esc_html__( 'Analytics Permissions', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></span></li>
								<li data-status="marketing" class="is-denied"><span class="r3cm-status__icon" aria-hidden="true">&#10007;</span><span><?php echo esc_html__( 'Marketing Permissions', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></span></li>
							</ul>
							<p class="r3cm-status-note" id="r3cm-status-note"></p>
							<div class="r3cm-actions">
								<button type="button" class="r3cm-btn" id="r3cm-reset-consent"><?php echo esc_html__( 'Reset Cookie Preference', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></button>
								<a class="r3cm-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html__( 'Open site', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></a>
							</div>
							<p class="r3cm-note" id="r3cm-reset-msg" role="status" aria-live="polite"></p>
							<p class="r3cm-note">
								<?php echo esc_html__( 'This area is for information and testing only. Because the preference is stored in the browser (localStorage), only the status in the browser you are currently using is shown here; resetting also affects only this browser and does not touch visitors\' preferences.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>
							</p>
						</div>
					</div>
				</div>
			</section>

			<!-- Texts -->
			<section class="r3cm-panel" role="tabpanel" id="r3cm-panel-texts" aria-labelledby="r3cm-tab-texts">
				<div class="r3cm-card">
					<div class="r3cm-card__head">
						<h2 class="r3cm-card__title"><?php echo esc_html__( 'Texts', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></h2>
						<p class="r3cm-card__desc"><?php echo esc_html__( 'If you leave the text fields empty, the default (translatable) text is used.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
					</div>
					<div class="r3cm-card__body">
						<div class="r3cm-fields">
							<div class="r3cm-field r3cm-field--wide">
								<label class="r3cm-field__label" for="r3cm-banner-text"><?php echo esc_html__( 'Banner text', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></label>
								<textarea id="r3cm-banner-text" class="r3cm-input" name="<?php echo esc_attr( $name ); ?>[banner_text]" rows="3" placeholder="<?php echo esc_attr( $defaults['banner_text'] ); ?>"><?php echo esc_textarea( $options['banner_text'] ); ?></textarea>
							</div>
							<?php foreach ( $text_fields as $key => $label ) : ?>
								<div class="r3cm-field">
									<label class="r3cm-field__label" for="r3cm-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
									<input type="text" id="r3cm-<?php echo esc_attr( $key ); ?>" class="r3cm-input" name="<?php echo esc_attr( $name ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $options[ $key ] ); ?>" placeholder="<?php echo esc_attr( $defaults[ $key ] ); ?>" />
								</div>
							<?php endforeach; ?>
							<div class="r3cm-field r3cm-field--wide">
								<label class="r3cm-field__label" for="r3cm-policy-url"><?php echo esc_html__( 'Cookie policy URL', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></label>
								<input type="url" id="r3cm-policy-url" class="r3cm-input" name="<?php echo esc_attr( $name ); ?>[policy_url]" value="<?php echo esc_attr( $options['policy_url'] ); ?>" placeholder="https://" />
								<p class="r3cm-field__help"><?php echo esc_html__( 'If left empty, the WordPress Privacy Policy page is used (if set).', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
							</div>
						</div>
					</div>
				</div>
			</section>

			<!-- Appearance -->
			<section class="r3cm-panel" role="tabpanel" id="r3cm-panel-appearance" aria-labelledby="r3cm-tab-appearance">
				<div class="r3cm-card">
					<div class="r3cm-card__head">
						<h2 class="r3cm-card__title"><?php echo esc_html__( 'Theme', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></h2>
					</div>
					<div class="r3cm-card__body">
						<div class="r3cm-themes" role="radiogroup" aria-label="<?php echo esc_attr__( 'Banner theme', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>">
							<label class="r3cm-theme">
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[theme]" value="dark" <?php checked( 'dark', $options['theme'] ); ?> />
								<span class="r3cm-theme__box">
									<span class="r3cm-theme__swatch r3cm-theme__swatch--dark"><i></i><b></b></span>
									<span class="r3cm-theme__name"><?php echo esc_html__( 'Dark Theme', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></span>
								</span>
							</label>
							<label class="r3cm-theme">
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[theme]" value="light" <?php checked( 'light', $options['theme'] ); ?> />
								<span class="r3cm-theme__box">
									<span class="r3cm-theme__swatch r3cm-theme__swatch--light"><i></i><b></b></span>
									<span class="r3cm-theme__name"><?php echo esc_html__( 'Light Theme', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></span>
								</span>
							</label>
						</div>
					</div>
				</div>

				<div class="r3cm-card">
					<div class="r3cm-card__head">
						<h2 class="r3cm-card__title"><?php echo esc_html__( 'Appearance', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></h2>
						<p class="r3cm-card__desc"><?php echo esc_html__( 'If you leave the colors empty, the preset colors of the selected theme (Dark / Light) are used.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
					</div>
					<div class="r3cm-card__body">
						<div class="r3cm-fields">
							<?php foreach ( $colors as $key => $label ) : ?>
								<div class="r3cm-field">
									<label class="r3cm-field__label" for="r3cm-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
									<input type="text" id="r3cm-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $options[ $key ] ); ?>" class="r3cm-color" data-r3cm-color="<?php echo esc_attr( $key ); ?>" data-default-color="<?php echo esc_attr( $presets[ $options['theme'] ][ $key ] ); ?>" />
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				</div>

				<div class="r3cm-card">
					<div class="r3cm-card__head">
						<h2 class="r3cm-card__title"><?php echo esc_html__( 'Preview', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></h2>
						<p class="r3cm-card__desc"><?php echo esc_html__( 'See your theme, color and text changes here before saving.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
					</div>
					<div class="r3cm-card__body">
						<div class="r3cm-preview" id="r3cm-preview" data-presets="<?php echo esc_attr( wp_json_encode( $presets ) ); ?>">
							<div class="r3cm-preview__stage" aria-hidden="true">
								<i></i><i></i><i></i>
								<div class="r3cm-preview__banner">
									<p class="r3cm-preview__text"><span data-r3cm-pv="banner_text"></span> <u data-r3cm-pv="policy_text"></u></p>
									<div class="r3cm-preview__btns">
										<span class="r3cm-preview__prefs" data-r3cm-pv="button_prefs"></span>
										<span class="r3cm-preview__reject" data-r3cm-pv="button_reject"></span>
										<span class="r3cm-preview__accept" data-r3cm-pv="button_accept"></span>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</section>

			<div class="r3cm-savebar">
				<p><?php echo esc_html__( 'Settings are saved together for all tabs.', '3rkadir-cookie-consent-for-google-consent-mode' ); ?></p>
				<?php submit_button( __( 'Save Changes', '3rkadir-cookie-consent-for-google-consent-mode' ), 'primary r3cm-btn r3cm-btn--primary', 'r3cm_save', false ); ?>
			</div>
		</form>

		<div class="r3cm-footer">
			<p>
				<?php echo esc_html__( 'Developer: 3rkadir. For questions and support requests:', '3rkadir-cookie-consent-for-google-consent-mode' ); ?>
				<a href="<?php echo esc_url( 'mailto:' . R3CM_SUPPORT_EMAIL ); ?>"><?php echo esc_html( R3CM_SUPPORT_EMAIL ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="r3cm_reset" />
				<?php wp_nonce_field( 'r3cm_reset_action', 'r3cm_reset_nonce' ); ?>
				<?php submit_button( __( 'Reset settings to defaults', '3rkadir-cookie-consent-for-google-consent-mode' ), 'secondary r3cm-btn', 'r3cm_reset_btn', false ); ?>
			</form>
		</div>
	</div>
	<?php
}
