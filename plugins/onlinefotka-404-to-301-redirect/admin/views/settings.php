<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap of4301-wrap">
	<?php require __DIR__ . '/partials/header.php'; ?>

	<div class="of4301-admin-layout">
	<div class="of4301-admin-main">
	<form method="post" class="of4301-settings-form">
		<?php wp_nonce_field( 'of4301_save_settings', 'of4301_settings_nonce' ); ?>

		<!-- ── REDIRECT SETTINGS ──────────────────────────────── -->
		<div class="of4301-card">
			<div class="of4301-card-header">
				<h3><?php OF4301_Icons::render( 'redirects', 15 ); ?> <?php esc_html_e( 'Redirect Settings', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-settings-rows">

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Enable Redirects', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'Turns on automatic redirecting of 404 pages. When a visitor lands on a broken URL, the plugin will redirect them to the correct page based on your rules.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Tip: You can disable redirects temporarily without losing your rules — logging will continue to work.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_redirect_enabled" value="1" <?php checked( get_option( 'of4301_redirect_enabled', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Redirect Type', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'The HTTP status code sent to browsers and search engines when redirecting.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<div class="of4301-hint-box">
							<ul class="of4301-hint-list">
								<li><strong>301</strong> — <?php esc_html_e( 'Permanent move. Search engines transfer SEO ranking to the new URL. Use this when a page has moved forever.', 'onlinefotka-404-to-301-redirect' ); ?> <span class="of4301-badge of4301-badge--green"><?php esc_html_e( 'Recommended', 'onlinefotka-404-to-301-redirect' ); ?></span></li>
								<li><strong>302</strong> — <?php esc_html_e( 'Temporary move. Search engines keep the original URL indexed. Use for short-term redirects only.', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><strong>307 / 308</strong> — <?php esc_html_e( 'Newer HTTP/1.1 equivalents of 302/301. Use only if you know your server requires them.', 'onlinefotka-404-to-301-redirect' ); ?></li>
							</ul>
						</div>
					</div>
					<div class="of4301-settings-control">
						<select name="of4301_redirect_type" class="of4301-select">
							<?php foreach ( [
								'301' => '301 — Moved Permanently',
								'302' => '302 — Found (Temporary)',
								'307' => '307 — Temporary Redirect',
								'308' => '308 — Permanent Redirect',
							] as $val => $label ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>" <?php selected( get_option( 'of4301_redirect_type', '301' ), $val ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Global Redirect Target', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'A fallback URL where ALL 404 errors are sent if no specific redirect rule matches. Leave empty to show the normal 404 error page instead.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Example: set this to your homepage (https://example.com/) so visitors are never stuck on a dead page. For online shops, try the category or shop page.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<input type="text" name="of4301_redirect_target"
						       value="<?php echo esc_attr( get_option( 'of4301_redirect_target' ) ); ?>"
						       class="of4301-input" placeholder="https://example.com/">
						<p class="of4301-hint"><?php esc_html_e( 'Leave empty to keep the default 404 page.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Ignore Query Strings', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'When enabled, redirect rules are matched against the URL path only — the part after the domain — and any ?parameter=value part is ignored.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<div class="of4301-hint-box">
							<p><?php esc_html_e( 'Example: a rule for /old-page/ will also match /old-page/?ref=newsletter&utm_source=google', 'onlinefotka-404-to-301-redirect' ); ?></p>
							<p><?php esc_html_e( 'Recommended: ON — most broken URLs come from links without query strings.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						</div>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_ignore_query" value="1" <?php checked( get_option( 'of4301_ignore_query', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="of4301-settings-row of4301-settings-row--last">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Exclude Paths', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'URLs matching these paths will never be redirected or logged, even if they return 404. Enter one path per line. Wildcards (* and **) are supported.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<div class="of4301-hint-box">
							<p><strong><?php esc_html_e( 'Examples:', 'onlinefotka-404-to-301-redirect' ); ?></strong></p>
							<ul class="of4301-hint-list">
								<li><code>/wp-admin/</code> — <?php esc_html_e( 'exclude all admin pages', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><code>/feed/*</code> — <?php esc_html_e( 'exclude RSS/Atom feeds', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><code>*.xml</code> — <?php esc_html_e( 'exclude sitemaps and XML files', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><code>/api/**</code> — <?php esc_html_e( 'exclude all API endpoints', 'onlinefotka-404-to-301-redirect' ); ?></li>
							</ul>
						</div>
					</div>
					<div class="of4301-settings-control">
						<textarea name="of4301_exclude_paths" rows="5" class="of4301-textarea of4301-textarea--code"
						          placeholder="/wp-admin/&#10;/feed/&#10;*.xml"><?php echo esc_textarea( get_option( 'of4301_exclude_paths', '' ) ); ?></textarea>
					</div>
				</div>

			</div>
		</div>

		<!-- ── LOGGING ────────────────────────────────────────── -->
		<div class="of4301-card">
			<div class="of4301-card-header">
				<h3><?php OF4301_Icons::render( 'logs', 15 ); ?> <?php esc_html_e( 'Logging', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-settings-rows">

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Enable Logging', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'Records every 404 error to the database with URL, referrer, IP address, and hit count. This data helps you discover which broken links need fixing.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Tip: Keep logging enabled even if redirects are off — the error log is the most useful tool for finding problems on your site.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_log_enabled" value="1" <?php checked( get_option( 'of4301_log_enabled', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Log Retention (days)', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'How many days to keep 404 log entries. Older records are automatically deleted by a daily background task to prevent the database from growing too large.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Recommended: 90 days is a good balance. Set to 0 to keep logs forever (not recommended for high-traffic sites).', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<input type="number" name="of4301_log_retention_days"
						       value="<?php echo esc_attr( get_option( 'of4301_log_retention_days', 90 ) ); ?>"
						       min="0" max="3650" class="of4301-input-short">
						<span class="of4301-input-suffix"><?php esc_html_e( 'days', 'onlinefotka-404-to-301-redirect' ); ?></span>
					</div>
				</div>

				<div class="of4301-settings-row of4301-settings-row--last">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Skip Bots', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'Ignores 404 errors caused by search engine crawlers (Google, Bing, etc.) and other known bots. Bot crawls often generate hundreds of false 404s that clutter your logs.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Recommended: ON — keeps your logs clean so you can focus on real visitor errors.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_log_skip_bots" value="1" <?php checked( get_option( 'of4301_log_skip_bots', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

			</div>
		</div>

		<!-- ── EMAIL NOTIFICATIONS ────────────────────────────── -->
		<div class="of4301-card">
			<div class="of4301-card-header">
				<h3><?php OF4301_Icons::render( 'mail', 15 ); ?> <?php esc_html_e( 'Email Notifications', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-settings-rows">

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Enable Notifications', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'Sends an email alert when a broken URL is hit too many times. Useful for catching problems before they affect many visitors — for example, a bad link in a newsletter or a shared post.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_email_enabled" value="1" <?php checked( get_option( 'of4301_email_enabled', '0' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Notification Email', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'The email address that receives 404 alert notifications. Defaults to your WordPress admin email.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<input type="email" name="of4301_email_address"
						       value="<?php echo esc_attr( get_option( 'of4301_email_address', get_option( 'admin_email' ) ) ); ?>"
						       class="of4301-input">
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Hit Threshold', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'An email is sent only after a single broken URL has been hit this many times within the same day. This prevents email spam from occasional crawlers or random bot probing.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Recommended: 10. Lower values (e.g. 1–3) will generate many emails on busy sites.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<input type="number" name="of4301_email_threshold"
						       value="<?php echo esc_attr( get_option( 'of4301_email_threshold', 10 ) ); ?>"
						       min="1" max="9999" class="of4301-input-short">
						<span class="of4301-input-suffix"><?php esc_html_e( 'hits', 'onlinefotka-404-to-301-redirect' ); ?></span>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Email Cooldown', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'After an alert is sent for a URL, wait at least this many minutes before sending another alert for the same URL. Prevents your inbox from being flooded if a broken link is hit continuously.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Recommended: 60 minutes (1 alert per URL per hour).', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<input type="number" name="of4301_email_cooldown"
						       value="<?php echo esc_attr( get_option( 'of4301_email_cooldown', 60 ) ); ?>"
						       min="1" max="10080" class="of4301-input-short">
						<span class="of4301-input-suffix"><?php esc_html_e( 'minutes', 'onlinefotka-404-to-301-redirect' ); ?></span>
					</div>
				</div>

				<div class="of4301-settings-row of4301-settings-row--last">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Digest Mode', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'Instead of sending one email per event, digest mode batches all 404 alerts into a single summary email sent once a day or once a week.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<div class="of4301-hint-box">
							<ul class="of4301-hint-list">
								<li><strong><?php esc_html_e( 'Off', 'onlinefotka-404-to-301-redirect' ); ?></strong> — <?php esc_html_e( 'get notified immediately when a threshold is crossed', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><strong><?php esc_html_e( 'Daily', 'onlinefotka-404-to-301-redirect' ); ?></strong> — <?php esc_html_e( 'one morning email with all errors from the previous day', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><strong><?php esc_html_e( 'Weekly', 'onlinefotka-404-to-301-redirect' ); ?></strong> — <?php esc_html_e( 'one email per week — ideal for low-traffic sites', 'onlinefotka-404-to-301-redirect' ); ?></li>
							</ul>
						</div>
					</div>
					<div class="of4301-settings-control">
						<select name="of4301_email_digest" class="of4301-select">
							<option value="none"   <?php selected( get_option( 'of4301_email_digest', 'none' ), 'none'   ); ?>><?php esc_html_e( 'Off — send per-event emails', 'onlinefotka-404-to-301-redirect' ); ?></option>
							<option value="daily"  <?php selected( get_option( 'of4301_email_digest' ), 'daily'  ); ?>><?php esc_html_e( 'Daily digest', 'onlinefotka-404-to-301-redirect' ); ?></option>
							<option value="weekly" <?php selected( get_option( 'of4301_email_digest' ), 'weekly' ); ?>><?php esc_html_e( 'Weekly digest', 'onlinefotka-404-to-301-redirect' ); ?></option>
						</select>
					</div>
				</div>

			</div>
		</div>

		<!-- ── WOOCOMMERCE ────────────────────────────────────── -->
		<?php if ( class_exists( 'WooCommerce' ) ) : ?>
		<div class="of4301-card">
			<div class="of4301-card-header">
				<h3><?php OF4301_Icons::render( 'woocommerce', 15 ); ?> <?php esc_html_e( 'WooCommerce', 'onlinefotka-404-to-301-redirect' ); ?> <span class="of4301-badge of4301-badge--purple">WooCommerce</span></h3>
			</div>
			<div class="of4301-settings-rows">

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Auto-redirect deleted products', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'When a product is deleted or goes out of stock and its URL returns 404, the plugin automatically redirects visitors to the product\'s category page. If no category exists, they are sent to the main shop page.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Recommended: ON — prevents losing customers who click old product links from search engines or bookmarks.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_wc_auto_redirect" value="1" <?php checked( get_option( 'of4301_wc_auto_redirect', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Redirect deleted product variants', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'Product variations (e.g. a specific size or color) sometimes have their own URLs. When a variation URL returns 404, redirect the visitor to the parent product page.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Example: /product/t-shirt/?attribute_pa_size=xl → redirects to /product/t-shirt/', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_wc_variant_redirect" value="1" <?php checked( get_option( 'of4301_wc_variant_redirect', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="of4301-settings-row">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Skip WooCommerce AJAX 404s', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'WooCommerce uses background AJAX requests for cart updates, stock checks, and checkout. These can occasionally return 404 and should not trigger a redirect. Enable this to ignore those internal requests.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Recommended: ON — prevents broken checkout or add-to-cart if WooCommerce endpoints are not perfectly configured.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_wc_skip_ajax" value="1" <?php checked( get_option( 'of4301_wc_skip_ajax', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

				<div class="of4301-settings-row of4301-settings-row--last">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Skip REST API 404s', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'The WordPress REST API (/wp-json/…) and WooCommerce Blocks use API calls that may return 404 during normal operation. Redirecting these would break the block editor, product blocks, and headless setups.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint"><?php esc_html_e( 'Recommended: ON — always keep this enabled unless you have a very specific reason to disable it.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_wc_skip_rest" value="1" <?php checked( get_option( 'of4301_wc_skip_rest', '1' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>

			</div>
		</div>
		<?php endif; ?>

		<!-- ── IP BLACKLIST ───────────────────────────────────── -->
		<div class="of4301-card">
			<div class="of4301-card-header">
				<h3><?php OF4301_Icons::render( 'shield-off', 15 ); ?> <?php esc_html_e( 'IP Blacklist', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-settings-rows">
				<div class="of4301-settings-row of4301-settings-row--last">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Blacklisted IPs', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'IP addresses listed here will be completely ignored — their 404 errors will not be logged and they will not be redirected. Useful for blocking noisy scrapers or your own office/staging IPs from polluting the logs.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<div class="of4301-hint-box">
							<p><strong><?php esc_html_e( 'Supported formats:', 'onlinefotka-404-to-301-redirect' ); ?></strong></p>
							<ul class="of4301-hint-list">
								<li><code>192.168.1.100</code> — <?php esc_html_e( 'single IPv4 address', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><code>10.0.0.0/24</code> — <?php esc_html_e( 'IPv4 range (CIDR notation)', 'onlinefotka-404-to-301-redirect' ); ?></li>
								<li><code>2001:db8::1</code> — <?php esc_html_e( 'single IPv6 address', 'onlinefotka-404-to-301-redirect' ); ?></li>
							</ul>
						</div>
					</div>
					<div class="of4301-settings-control">
						<textarea name="of4301_ip_blacklist" rows="5" class="of4301-textarea of4301-textarea--code"
						          placeholder="192.168.1.100&#10;10.0.0.0/24&#10;2001:db8::1"><?php echo esc_textarea( get_option( 'of4301_ip_blacklist', '' ) ); ?></textarea>
					</div>
				</div>
			</div>
		</div>

		<!-- ── DANGER ZONE ────────────────────────────────────── -->
		<div class="of4301-card of4301-card--danger">
			<div class="of4301-card-header">
				<h3><?php OF4301_Icons::render( 'alert', 15 ); ?> <?php esc_html_e( 'Data & Uninstall', 'onlinefotka-404-to-301-redirect' ); ?></h3>
			</div>
			<div class="of4301-settings-rows">
				<div class="of4301-settings-row of4301-settings-row--last">
					<div class="of4301-settings-label">
						<strong><?php esc_html_e( 'Delete all data on uninstall', 'onlinefotka-404-to-301-redirect' ); ?></strong>
						<p><?php esc_html_e( 'When this option is enabled and the plugin is uninstalled (not just deactivated), ALL plugin data is permanently removed from your database — including all 404 logs, redirect rules, and plugin settings.', 'onlinefotka-404-to-301-redirect' ); ?></p>
						<p class="of4301-hint of4301-danger-text"><?php esc_html_e( 'Warning: Deactivating the plugin does NOT delete data. Data is only deleted if you uninstall the plugin while this option is ON. This action cannot be undone.', 'onlinefotka-404-to-301-redirect' ); ?></p>
					</div>
					<div class="of4301-settings-control">
						<label class="of4301-toggle">
							<input type="checkbox" name="of4301_delete_on_uninstall" value="1" <?php checked( get_option( 'of4301_delete_on_uninstall', '0' ), '1' ); ?>>
							<span class="of4301-toggle-slider"></span>
						</label>
					</div>
				</div>
			</div>
		</div>

		<div class="of4301-settings-footer">
			<button type="submit" class="of4301-save-btn">
				<?php OF4301_Icons::render( 'check', 15 ); ?>
				<?php esc_html_e( 'Save Settings', 'onlinefotka-404-to-301-redirect' ); ?>
			</button>
		</div>

	</form>
	</div><!-- /.of4301-admin-main -->
	<div class="of4301-admin-sidebar">
		<?php OF4301_Our_Plugins::render( 'onlinefotka-404-to-301-redirect' ); ?>
	</div><!-- /.of4301-admin-sidebar -->
	</div><!-- /.of4301-admin-layout -->
</div>
