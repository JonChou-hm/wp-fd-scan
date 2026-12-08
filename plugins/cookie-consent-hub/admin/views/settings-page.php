<?php
/**
 * Settings screen markup.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

$cchub_connected   = (bool) get_option( 'cchub_connected', false );
$cchub_last_synced = (int) get_option( 'cchub_last_synced', 0 );
$cchub_sub_status  = (string) get_option( 'cchub_sub_status', '' );
$cchub_sub_plan    = (string) get_option( 'cchub_sub_plan', '' );

$cchub_subtitle = $cchub_connected
	? __( 'Settings', 'cookie-consent-hub' )
	: __( 'Not connected', 'cookie-consent-hub' );
?>
<div class="wrap cchub-wrap">

	<?php require CCHUB_PLUGIN_DIR . 'admin/views/brand-header.php'; ?>

	<?php if ( ! $cchub_connected ) : ?>

		<!-- ============ DISCONNECTED: one job, one button ============ -->
		<section class="cchub-panel cchub-empty">
			<h2 class="cchub-panel-title"><?php esc_html_e( 'Connect to start showing your banner', 'cookie-consent-hub' ); ?></h2>
			<p class="cchub-lead">
				<?php esc_html_e( 'Your banner, its wording and its categories all live in your CookieConsentHub account. This plugin puts them on your WordPress site — once it has an API key.', 'cookie-consent-hub' ); ?>
			</p>
			<div class="cchub-actions">
				<a href="<?php echo esc_url( CCHub_Onboarding::url() ); ?>" class="button button-primary cchub-btn">
					<?php esc_html_e( 'Run setup', 'cookie-consent-hub' ); ?>
				</a>
				<a href="<?php echo esc_url( CCHUB_API_KEYS_URL ); ?>" class="button cchub-btn" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Get an API key', 'cookie-consent-hub' ); ?>
				</a>
			</div>
		</section>

	<?php else : ?>

		<!-- ============ STATUS ============ -->
		<section class="cchub-panel">
			<div class="cchub-panel-head">
				<h2 class="cchub-panel-title"><?php esc_html_e( 'Status', 'cookie-consent-hub' ); ?></h2>
				<span class="cchub-badge cchub-badge-ok">
					<span class="cchub-dot"></span><?php esc_html_e( 'Connected', 'cookie-consent-hub' ); ?>
				</span>
			</div>

			<?php $cchub_period = CCHub_Admin::period_fact(); ?>
			<dl class="cchub-facts">
				<div>
					<dt><?php esc_html_e( 'Subscription', 'cookie-consent-hub' ); ?></dt>
					<dd>
						<?php if ( $cchub_sub_status ) : ?>
							<?php
							$cchub_plan_label = CCHub_Admin::plan_label( $cchub_sub_plan );
							echo esc_html( $cchub_plan_label ? $cchub_plan_label : CCHub_Admin::status_label( $cchub_sub_status ) );
							?>
							<?php if ( $cchub_plan_label ) : ?>
								<span class="cchub-muted">&middot; <?php echo esc_html( CCHub_Admin::status_label( $cchub_sub_status ) ); ?></span>
							<?php endif; ?>
						<?php else : ?>
							<span class="cchub-warn-text"><?php esc_html_e( 'None recorded — the banner may not load', 'cookie-consent-hub' ); ?></span>
						<?php endif; ?>
					</dd>
				</div>
				<?php if ( $cchub_period ) : ?>
					<div>
						<dt><?php echo esc_html( $cchub_period['label'] ); ?></dt>
						<dd<?php echo $cchub_period['stale'] ? ' class="cchub-warn-text"' : ''; ?>>
							<?php echo esc_html( $cchub_period['value'] ); ?>
						</dd>
					</div>
				<?php endif; ?>
				<div>
					<dt><?php esc_html_e( 'Last synced', 'cookie-consent-hub' ); ?></dt>
					<dd>
						<?php
						if ( $cchub_last_synced ) {
							printf(
								/* translators: %s: human-readable time difference */
								esc_html__( '%s ago', 'cookie-consent-hub' ),
								esc_html( human_time_diff( $cchub_last_synced ) )
							);
						} else {
							esc_html_e( 'Never', 'cookie-consent-hub' );
						}
						?>
					</dd>
				</div>
			</dl>

			<div class="cchub-result" id="cchub-status-result" role="status" aria-live="polite" hidden>
				<span class="cchub-spinner"></span>
				<span class="cchub-result-text"></span>
			</div>
			<ul class="cchub-result-detail" id="cchub-status-detail" hidden></ul>

			<div class="cchub-actions">
				<button type="button" class="button button-primary cchub-btn" id="cchub-check-btn">
					<?php esc_html_e( 'Check my banner is live', 'cookie-consent-hub' ); ?>
				</button>
				<a href="<?php echo esc_url( CCHUB_DASHBOARD_URL ); ?>" class="button cchub-btn" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Open dashboard', 'cookie-consent-hub' ); ?>
				</a>
				<button type="button" class="button button-link-delete cchub-btn-quiet" id="cchub-disconnect-btn">
					<?php esc_html_e( 'Disconnect', 'cookie-consent-hub' ); ?>
				</button>
			</div>
		</section>

		<!-- ============ BANNER SETTINGS ============ -->
		<section class="cchub-panel">
			<h2 class="cchub-panel-title"><?php esc_html_e( 'Banner', 'cookie-consent-hub' ); ?></h2>
			<p class="cchub-lead">
				<?php esc_html_e( 'The essentials are here. Wording, colours and cookie categories are set in your dashboard.', 'cookie-consent-hub' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( CCHub_Admin::BANNER_GROUP ); ?>

				<div class="cchub-field cchub-switch-row">
					<label class="cchub-toggle">
						<input type="hidden" name="cchub_popup_enabled" value="0" />
						<input type="checkbox" name="cchub_popup_enabled" id="cchub_popup_enabled" value="1"
							<?php checked( get_option( 'cchub_popup_enabled', true ) ); ?> />
						<span class="cchub-toggle-slider"></span>
					</label>
					<div>
						<label class="cchub-label cchub-label-inline" for="cchub_popup_enabled">
							<?php esc_html_e( 'Show the banner', 'cookie-consent-hub' ); ?>
						</label>
						<p class="cchub-help"><?php esc_html_e( 'Turning this off removes the consent script from your pages entirely.', 'cookie-consent-hub' ); ?></p>
					</div>
				</div>

				<div class="cchub-field">
					<label class="cchub-label" for="cchub_popup_region"><?php esc_html_e( 'Who sees it', 'cookie-consent-hub' ); ?></label>
					<select name="cchub_popup_region" id="cchub_popup_region" class="cchub-select">
						<?php
						$cchub_regions        = array(
							'global' => __( 'Everyone', 'cookie-consent-hub' ),
							'eu'     => __( 'EU visitors only', 'cookie-consent-hub' ),
							'eea_uk' => __( 'EEA + UK visitors only', 'cookie-consent-hub' ),
							'us'     => __( 'US visitors only', 'cookie-consent-hub' ),
							'brazil' => __( 'Brazil only (LGPD)', 'cookie-consent-hub' ),
						);
						$cchub_current_region = get_option( 'cchub_popup_region', 'global' );
						foreach ( $cchub_regions as $cchub_val => $cchub_label ) :
							?>
							<option value="<?php echo esc_attr( $cchub_val ); ?>" <?php selected( $cchub_current_region, $cchub_val ); ?>>
								<?php echo esc_html( $cchub_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="cchub-help"><?php esc_html_e( 'Visitors outside the chosen region are never asked, and never gated.', 'cookie-consent-hub' ); ?></p>
				</div>

				<div class="cchub-field">
					<label class="cchub-label" for="cchub_popup_side"><?php esc_html_e( 'Where it sits', 'cookie-consent-hub' ); ?></label>
					<select name="cchub_popup_side" id="cchub_popup_side" class="cchub-select">
						<?php
						$cchub_sides        = array(
							'bottom-right'  => __( 'Bottom right', 'cookie-consent-hub' ),
							'bottom-left'   => __( 'Bottom left', 'cookie-consent-hub' ),
							'bottom-center' => __( 'Bottom centre', 'cookie-consent-hub' ),
							'top-right'     => __( 'Top right', 'cookie-consent-hub' ),
							'top-left'      => __( 'Top left', 'cookie-consent-hub' ),
							'top-center'    => __( 'Top centre', 'cookie-consent-hub' ),
						);
						$cchub_current_side = get_option( 'cchub_popup_side', 'bottom-right' );
						foreach ( $cchub_sides as $cchub_val => $cchub_label ) :
							?>
							<option value="<?php echo esc_attr( $cchub_val ); ?>" <?php selected( $cchub_current_side, $cchub_val ); ?>>
								<?php echo esc_html( $cchub_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="cchub-actions">
					<?php submit_button( __( 'Save banner settings', 'cookie-consent-hub' ), 'primary cchub-btn', 'submit', false ); ?>
					<button type="button" class="button cchub-btn" id="cchub-sync-btn">
						<?php esc_html_e( 'Push to dashboard', 'cookie-consent-hub' ); ?>
					</button>
					<span id="cchub-sync-status" class="cchub-sync-status"></span>
				</div>
			</form>
		</section>

		<!-- ============ SCRIPT BLOCKING ============ -->
		<section class="cchub-panel">
			<h2 class="cchub-panel-title"><?php esc_html_e( 'Tracker blocking', 'cookie-consent-hub' ); ?></h2>
			<p class="cchub-lead">
				<?php esc_html_e( 'Rewrites known tracking tags in your pages before they reach the browser, so they cannot run until a visitor agrees. Stronger than blocking in the browser alone, and it survives page caching.', 'cookie-consent-hub' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( CCHub_Admin::BLOCKING_GROUP ); ?>

				<div class="cchub-field cchub-switch-row">
					<label class="cchub-toggle">
						<input type="hidden" name="cchub_script_blocking" value="0" />
						<input type="checkbox" name="cchub_script_blocking" id="cchub_script_blocking" value="1"
							<?php checked( get_option( 'cchub_script_blocking', true ) ); ?> />
						<span class="cchub-toggle-slider"></span>
					</label>
					<div>
						<label class="cchub-label cchub-label-inline" for="cchub_script_blocking">
							<?php esc_html_e( 'Block trackers before consent', 'cookie-consent-hub' ); ?>
						</label>
						<p class="cchub-help"><?php esc_html_e( 'Turn this off only if a tag you depend on stops working.', 'cookie-consent-hub' ); ?></p>
					</div>
				</div>

				<div class="cchub-actions">
					<?php submit_button( __( 'Save', 'cookie-consent-hub' ), 'primary cchub-btn', 'submit', false ); ?>
				</div>
			</form>

			<details class="cchub-details">
				<summary><?php esc_html_e( 'What gets blocked', 'cookie-consent-hub' ); ?></summary>
				<div class="cchub-pattern-grid">
					<div class="cchub-pattern-group">
						<strong><?php esc_html_e( 'Analytics', 'cookie-consent-hub' ); ?></strong>
						<code>google-analytics.com</code>
						<code>googletagmanager.com/gtag</code>
						<code>hotjar.com</code>
						<code>mixpanel.com</code>
					</div>
					<div class="cchub-pattern-group">
						<strong><?php esc_html_e( 'Marketing', 'cookie-consent-hub' ); ?></strong>
						<code>connect.facebook.net</code>
						<code>tiktok.com/i18n/pixel</code>
						<code>snap.licdn.com</code>
						<code>ads-twitter.com</code>
					</div>
					<div class="cchub-pattern-group">
						<strong><?php esc_html_e( 'Personalisation', 'cookie-consent-hub' ); ?></strong>
						<code>intercom.io</code>
						<code>zendesk.com</code>
						<code>hubspot.com</code>
					</div>
				</div>
				<p class="cchub-help">
					<?php esc_html_e( 'The Google Tag Manager container is intentionally left alone: Consent Mode works by signalling consent to a container that has loaded, so blocking it would suppress the signal rather than the tags.', 'cookie-consent-hub' ); ?>
				</p>
			</details>

			<details class="cchub-details">
				<summary><?php esc_html_e( 'What server-side blocking cannot reach', 'cookie-consent-hub' ); ?></summary>
				<p class="cchub-help">
					<?php esc_html_e( 'Tags added through the normal WordPress script queue are rewritten before the page is sent. These are not, and are left to the banner to hold back in the browser instead:', 'cookie-consent-hub' ); ?>
				</p>
				<ul class="cchub-hint-list">
					<li><?php esc_html_e( 'Tracking code pasted straight into a theme file or a theme "header scripts" box — a Google Tag Manager or Meta Pixel snippet, for example.', 'cookie-consent-hub' ); ?></li>
					<li><?php esc_html_e( 'Tags another plugin prints directly into the page instead of queueing them.', 'cookie-consent-hub' ); ?></li>
					<li><?php esc_html_e( 'Tags inside post or page content, such as a Custom HTML block.', 'cookie-consent-hub' ); ?></li>
					<li><?php esc_html_e( 'Tags that another script loads after the page has already reached the browser.', 'cookie-consent-hub' ); ?></li>
				</ul>
				<?php if ( CCHub_Script_Blocker::coverage_is_partial() ) : ?>
					<p class="cchub-help">
						<?php
						printf(
							/* translators: %s: WordPress version number. */
							esc_html__( 'From WordPress %s onward the plugin can also read the finished page, which covers the first three of those. This site runs an earlier version, so they are held in the browser instead — the banner still stops them, just a moment later.', 'cookie-consent-hub' ),
							'6.9'
						);
						?>
					</p>
				<?php else : ?>
					<p class="cchub-help">
						<?php esc_html_e( 'Your version of WordPress can also hand the plugin the finished page, which covers the first three of those. Some page builders and performance plugins switch that off for the whole site, and when they do, those tags are held in the browser instead.', 'cookie-consent-hub' ); ?>
					</p>
				<?php endif; ?>
				<p class="cchub-help">
					<?php esc_html_e( 'Page caching does not weaken any of this. WP Rocket, W3 Total Cache, LiteSpeed Cache and WP Super Cache each hand the plugin the whole page while the cache is being built, whichever version of WordPress you are on.', 'cookie-consent-hub' ); ?>
				</p>
			</details>
		</section>

	<?php endif; ?>
</div>
