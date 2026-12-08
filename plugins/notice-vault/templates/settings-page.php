<?php
/**
 * Settings Page Template
 *
 * @package Notice_Vault
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$notice_vault_storage = \Notice_Vault\Core\Plugin::get_instance()->get_storage();
$notice_vault_total   = $notice_vault_storage->count();
$notice_vault_unread  = $notice_vault_storage->get_unread_count();
$notice_vault_options = get_option( \Notice_Vault\Admin\Settings_Page::OPTION_NAME, array() );

// Field defaults.
$notice_vault_popup_style = isset( $notice_vault_options['popup_style'] ) ? $notice_vault_options['popup_style'] : 'slide-right';
$notice_vault_expire_days = isset( $notice_vault_options['auto_expire_days'] ) ? (int) $notice_vault_options['auto_expire_days'] : 30;
$notice_vault_types       = \Notice_Vault\Notices\Notice_Classifier::get_types();

$notice_vault_actions = array(
	'popup'   => __( 'Show in popup', 'notice-vault' ),
	'nothing' => __( 'Do nothing', 'notice-vault' ),
);

$notice_vault_popup_styles = array(
	'slide-right' => __( 'Slide from Right', 'notice-vault' ),
	'modal'       => __( 'Modal (Centered)', 'notice-vault' ),
	'panel'       => __( 'Slide from Right (Large)', 'notice-vault' ),
);
?>

<div class="wrap notice-vault-settings-wrap">
	<h1 class="screen-reader-text"><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<?php
	// Don't call settings_errors() here — wp-admin/options-head.php already renders
	// the "Settings saved." notice for every sub-page of options-general.php, so
	// calling it again would duplicate the notice (two divs with the same id,
	// which also fails HTML validation).
	?>

	<div class="notice-vault-app">

		<!-- Hero -->
		<header class="nv-hero">
			<div class="nv-hero__icon" aria-hidden="true">
				<img src="<?php echo esc_url( NOTICE_VAULT_PLUGIN_URL . 'assets/img/notice-vault-icon.png' ); ?>"
					alt=""
					width="56"
					height="56" />
			</div>
			<div class="nv-hero__copy">
				<h2 class="nv-hero__title"><?php esc_html_e( 'Notice Vault', 'notice-vault' ); ?></h2>
				<p class="nv-hero__subtitle">
					<?php esc_html_e( 'Capture admin notices into one tidy place. Configure how each type is handled below.', 'notice-vault' ); ?>
				</p>
			</div>
			<span class="nv-hero__version"><?php echo esc_html( 'v' . NOTICE_VAULT_VERSION ); ?></span>
		</header>

		<form method="post" action="options.php" id="notice-vault-settings-form">
			<?php settings_fields( \Notice_Vault\Admin\Settings_Page::OPTION_GROUP ); ?>

			<div class="nv-layout">

				<!-- Main column -->
				<div class="nv-layout__main">

					<!-- Notice Type Rules card -->
					<section class="nv-card">
						<header class="nv-card__head">
							<h3 class="nv-card__title"><?php esc_html_e( 'Notice Type Rules', 'notice-vault' ); ?></h3>
							<p class="nv-card__subtitle"><?php esc_html_e( 'Choose how each kind of admin notice is handled.', 'notice-vault' ); ?></p>
						</header>
						<div class="nv-card__body">
							<div class="nv-rules">
								<?php
								foreach ( $notice_vault_types as $notice_vault_rule_type => $notice_vault_rule_label ) :
									$notice_vault_rule_stored = isset( $notice_vault_options[ 'notice_' . $notice_vault_rule_type ] ) ? $notice_vault_options[ 'notice_' . $notice_vault_rule_type ] : 'popup';
									// Map any leftover legacy `hide` value to `popup` so the segmented
									// control highlights a real option until the migration writes it back.
									$notice_vault_rule_value   = ( 'hide' === $notice_vault_rule_stored ) ? 'popup' : $notice_vault_rule_stored;
									$notice_vault_rule_options = $notice_vault_actions;
									$notice_vault_rule_name    = \Notice_Vault\Admin\Settings_Page::OPTION_NAME . '[notice_' . $notice_vault_rule_type . ']';
									?>
									<div class="nv-rule" data-type="<?php echo esc_attr( $notice_vault_rule_type ); ?>">
										<div class="nv-rule__label">
											<span class="nv-rule__dot" aria-hidden="true"></span>
											<span><?php echo esc_html( $notice_vault_rule_label ); ?></span>
										</div>
										<div class="nv-segment" role="radiogroup" aria-label="<?php echo esc_attr( $notice_vault_rule_label ); ?>">
											<input type="hidden" name="<?php echo esc_attr( $notice_vault_rule_name ); ?>" value="<?php echo esc_attr( $notice_vault_rule_value ); ?>" />
											<?php foreach ( $notice_vault_rule_options as $notice_vault_opt_value => $notice_vault_opt_label ) : ?>
												<button type="button"
													class="nv-segment__btn<?php echo esc_attr( $notice_vault_rule_value === $notice_vault_opt_value ? ' is-active' : '' ); ?>"
													role="radio"
													aria-checked="<?php echo esc_attr( $notice_vault_rule_value === $notice_vault_opt_value ? 'true' : 'false' ); ?>"
													data-value="<?php echo esc_attr( $notice_vault_opt_value ); ?>">
													<?php echo esc_html( $notice_vault_opt_label ); ?>
												</button>
											<?php endforeach; ?>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</section>

					<!-- Popup Appearance card -->
					<section class="nv-card">
						<header class="nv-card__head">
							<h3 class="nv-card__title"><?php esc_html_e( 'Popup Appearance', 'notice-vault' ); ?></h3>
							<p class="nv-card__subtitle"><?php esc_html_e( 'Pick how the notices popup appears on screen.', 'notice-vault' ); ?></p>
						</header>
						<div class="nv-card__body">
							<div class="nv-style-picker" role="radiogroup" aria-label="<?php esc_attr_e( 'Popup style', 'notice-vault' ); ?>">
								<?php
								foreach ( $notice_vault_popup_styles as $notice_vault_style_value => $notice_vault_style_label ) :
									$notice_vault_style_is_active = $notice_vault_popup_style === $notice_vault_style_value;
									$notice_vault_style_name      = \Notice_Vault\Admin\Settings_Page::OPTION_NAME . '[popup_style]';
									?>
									<label class="nv-style<?php echo $notice_vault_style_is_active ? ' is-active' : ''; ?>" data-value="<?php echo esc_attr( $notice_vault_style_value ); ?>" tabindex="0">
										<input type="radio"
											name="<?php echo esc_attr( $notice_vault_style_name ); ?>"
											value="<?php echo esc_attr( $notice_vault_style_value ); ?>"
											<?php checked( $notice_vault_style_is_active ); ?>
										/>
										<span class="nv-style__preview" aria-hidden="true"></span>
										<span class="nv-style__name"><?php echo esc_html( $notice_vault_style_label ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					</section>

					<!-- Advanced card -->
					<section class="nv-card">
						<header class="nv-card__head">
							<h3 class="nv-card__title"><?php esc_html_e( 'Advanced', 'notice-vault' ); ?></h3>
							<p class="nv-card__subtitle"><?php esc_html_e( 'Fine-tune retention and cleanup behavior.', 'notice-vault' ); ?></p>
						</header>
						<div class="nv-card__body">
							<div class="nv-field">
								<label for="nv-auto-expire" class="nv-field__label"><?php esc_html_e( 'Auto-expire notices after', 'notice-vault' ); ?></label>
								<div class="nv-field__row">
									<input type="number" id="nv-auto-expire" class="nv-input"
										name="<?php echo esc_attr( \Notice_Vault\Admin\Settings_Page::OPTION_NAME . '[auto_expire_days]' ); ?>"
										value="<?php echo esc_attr( (string) $notice_vault_expire_days ); ?>"
										min="1" max="365" />
									<span class="nv-suffix"><?php esc_html_e( 'days', 'notice-vault' ); ?></span>
								</div>
								<p class="nv-field__hint">
									<?php esc_html_e( 'Notices older than this are removed automatically by a daily background task. Between 1 and 365 days.', 'notice-vault' ); ?>
								</p>
							</div>
						</div>
					</section>

					<!-- Sticky save bar -->
					<?php
					// Only confirm "saved" right after an actual save; options.php redirects
					// back with settings-updated=true. On a normal load there is nothing to
					// confirm yet, so the hint starts empty; admin.js fills it on edit/submit.
					$notice_vault_just_saved = isset( $_GET['settings-updated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					?>
					<div class="nv-save" id="notice-vault-save-bar">
						<span class="nv-save__hint" id="notice-vault-save-hint">
							<?php
							if ( $notice_vault_just_saved ) {
								esc_html_e( 'All changes saved.', 'notice-vault' );
							}
							?>
						</span>
						<?php
						submit_button(
							__( 'Save changes', 'notice-vault' ),
							'primary',
							'submit',
							false,
							array(
								'class' => 'nv-btn',
								'id'    => 'notice-vault-submit',
							)
						);
						?>
					</div>

				</div>

				<!-- Side rail -->
				<aside class="nv-layout__side">

					<section class="nv-card nv-card--side">
						<header class="nv-card__head">
							<h3 class="nv-card__title"><?php esc_html_e( 'At a glance', 'notice-vault' ); ?></h3>
						</header>
						<div class="nv-card__body">
							<div class="nv-stats">
								<div class="nv-stat">
									<div class="nv-stat__value"><?php echo esc_html( (string) $notice_vault_total ); ?></div>
									<div class="nv-stat__label"><?php esc_html_e( 'Total', 'notice-vault' ); ?></div>
								</div>
								<div class="nv-stat">
									<div class="nv-stat__value nv-stat__value--accent"><?php echo esc_html( (string) $notice_vault_unread ); ?></div>
									<div class="nv-stat__label"><?php esc_html_e( 'Unread', 'notice-vault' ); ?></div>
								</div>
							</div>
						</div>
					</section>

					<section class="nv-card nv-card--side">
						<header class="nv-card__head">
							<h3 class="nv-card__title"><?php esc_html_e( 'How it works', 'notice-vault' ); ?></h3>
						</header>
						<div class="nv-card__body">
							<ol class="nv-steps">
								<li class="nv-steps__item">
									<span class="nv-steps__num">1</span>
									<span><?php esc_html_e( 'Configure how each notice type is handled.', 'notice-vault' ); ?></span>
								</li>
								<li class="nv-steps__item">
									<span class="nv-steps__num">2</span>
									<span><?php esc_html_e( 'Admin notices are captured automatically.', 'notice-vault' ); ?></span>
								</li>
								<li class="nv-steps__item">
									<span class="nv-steps__num">3</span>
									<span><?php esc_html_e( 'View them anytime via the bell icon in the admin bar.', 'notice-vault' ); ?></span>
								</li>
							</ol>
						</div>
					</section>

				</aside>

			</div>
		</form>

	</div>
</div>
