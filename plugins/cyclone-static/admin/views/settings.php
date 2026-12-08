<?php
defined( 'ABSPATH' ) || exit;
// This file is a template included into a method scope, not the global scope.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$opts       = Cyclone_Options::get_all();
$upload_dir = wp_upload_dir();
?>
<div class="wrap cyclone-wrap">
	<h1>
	  <img src="<?php echo esc_url( CYCLONE_PLUGIN_URL . 'assets/logo.svg' ); ?>" alt="Cyclone Static" class="cyclone-logo" />
	  <span class="cyclone-page-title"><?php esc_html_e( 'Settings', 'cyclone-static' ); ?></span>
	</h1>

	<div id="cyclone-feedback" class="cyclone-feedback" style="display:none;"></div>

	<form id="cyclone-settings-form">
		<?php wp_nonce_field( 'cyclone_ajax', 'nonce' ); ?>

		<!-- General -->
		<div class="cyclone-section">
			<h2><?php esc_html_e( 'General', 'cyclone-static' ); ?></h2>
			<div class="notice notice-info inline" style="margin:0 0 16px;padding:8px 12px;"><p>
				<strong><?php esc_html_e( 'Before removing or deactivating any plugin that has widgets in your sidebars:', 'cyclone-static' ); ?></strong>
				<?php esc_html_e( 'Cyclone Static automatically regenerates all cached pages whenever widget areas or sidebar assignments change. If you remove a plugin whose widgets were the only content in a sidebar, that sidebar area becomes empty — and most themes will collapse an empty sidebar into a full-width layout. The freshly regenerated static files will then reflect that collapsed layout for all visitors.', 'cyclone-static' ); ?>
				<?php echo wp_kses( __( 'To avoid this: <strong>replace or reassign any widgets from the plugin you are removing before you deactivate it.</strong> If you have already removed the plugin and your sidebar has disappeared, go to Appearance &rarr; Widgets, add at least one widget to the affected sidebar area, then return here and run <strong>Purge All</strong> followed by <strong>Regenerate All</strong>.', 'cyclone-static' ), [ 'strong' => [] ] ); ?>
			</p></div>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Static Caching', 'cyclone-static' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="enabled" value="1" <?php checked( $opts['enabled'] ); ?> />
							<?php esc_html_e( 'Enable static HTML caching', 'cyclone-static' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'When disabled, the .htaccess rules are removed and all traffic goes through WordPress normally. Your cached files are preserved for when you re-enable.', 'cyclone-static' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="cache_dir"><?php esc_html_e( 'Cache Directory', 'cyclone-static' ); ?></label></th>
					<td>
						<input type="text" id="cache_dir" name="cache_dir"
							value="<?php echo esc_attr( $opts['cache_dir'] ); ?>"
							placeholder="<?php echo esc_attr( $upload_dir['basedir'] . '/cyclone-static' ); ?>"
							class="large-text" />
						<p class="description"><?php
						/* translators: %s: path to the uploads directory */
						echo wp_kses( sprintf( __( 'Absolute path where static files are stored. Must be inside %s. Leave blank for the default.', 'cyclone-static' ), '<code>' . esc_html( $upload_dir['basedir'] ) . '</code>' ), [ 'code' => [] ] ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Content Types', 'cyclone-static' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="include_categories" value="1" <?php checked( $opts['include_categories'] ); ?> />
							<?php esc_html_e( 'Cache category archive pages', 'cyclone-static' ); ?>
						</label><br />
						<label>
							<input type="checkbox" name="include_tags" value="1" <?php checked( $opts['include_tags'] ); ?> />
							<?php esc_html_e( 'Cache tag archive pages', 'cyclone-static' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Archive pages are regenerated automatically when their terms change.', 'cyclone-static' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<!-- Exclusions -->
		<div class="cyclone-section">
			<h2><?php esc_html_e( 'Excluded URLs', 'cyclone-static' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><label for="excluded_patterns"><?php esc_html_e( 'URL Path Patterns', 'cyclone-static' ); ?></label></th>
					<td>
						<textarea id="excluded_patterns" name="excluded_patterns" rows="8" class="large-text code"><?php echo esc_textarea( implode( "\n", (array) $opts['excluded_patterns'] ) ); ?></textarea>
						<p class="description">
							<?php echo wp_kses( __( 'One URL path prefix per line (e.g. <code>shop/cart</code>, <code>members/</code>). Matched paths will always be served by WordPress. Do not include the leading slash. <strong>Note:</strong> wp-admin, wp-login.php, wp-json, and xmlrpc.php are always excluded regardless of this setting.', 'cyclone-static' ), [ 'code' => [], 'strong' => [] ] ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<!-- Security -->
		<div class="cyclone-section">
			<h2><?php esc_html_e( 'Security', 'cyclone-static' ); ?></h2>
			<table class="form-table">
				<tr>
					<th>xmlrpc.php</th>
					<td>
						<label>
							<input type="checkbox" name="block_xmlrpc" value="1" <?php checked( $opts['block_xmlrpc'] ); ?> />
							<?php esc_html_e( 'Block xmlrpc.php with a 403 Forbidden response', 'cyclone-static' ); ?>
						</label>
						<p class="description"><?php esc_html_e( "xmlrpc.php is a common target for brute-force attacks. Leave this unchecked if you use Jetpack — Jetpack relies on XML-RPC for its full feature set. Jetpack's own brute-force protection covers xmlrpc.php without blocking itself.", 'cyclone-static' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<!-- Background processing -->
		<div class="cyclone-section">
			<h2><?php esc_html_e( 'Background Processing', 'cyclone-static' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><label for="cron_interval"><?php esc_html_e( 'Cron Interval', 'cyclone-static' ); ?></label></th>
					<td>
						<input type="number" id="cron_interval" name="cron_interval" min="30" max="3600"
							value="<?php echo esc_attr( $opts['cron_interval'] ); ?>" style="width:100px;" />
						<span class="description"> <?php esc_html_e( 'seconds between queue processing runs (minimum 30)', 'cyclone-static' ); ?></span>
					</td>
				</tr>
				<tr>
					<th><label for="cron_batch_size"><?php esc_html_e( 'Batch Size', 'cyclone-static' ); ?></label></th>
					<td>
						<input type="number" id="cron_batch_size" name="cron_batch_size" min="1" max="50"
							value="<?php echo esc_attr( $opts['cron_batch_size'] ); ?>" style="width:100px;" />
						<span class="description"> <?php esc_html_e( 'pages cached per cron run. Lower values reduce server load during caching.', 'cyclone-static' ); ?></span>
					</td>
				</tr>
				<tr>
					<th><label for="cron_throttle_ms"><?php esc_html_e( 'Throttle Delay', 'cyclone-static' ); ?></label></th>
					<td>
						<input type="number" id="cron_throttle_ms" name="cron_throttle_ms" min="0" max="5000"
							value="<?php echo esc_attr( $opts['cron_throttle_ms'] ); ?>" style="width:100px;" />
						<span class="description"> <?php esc_html_e( 'milliseconds to pause between pages in a batch. Prevents cache generation from overwhelming the server and affecting live visitors (default: 500).', 'cyclone-static' ); ?></span>
					</td>
				</tr>
			</table>
		</div>

		<!-- CDN — available in Pro -->
		<div class="cyclone-section">
			<h2><?php esc_html_e( 'CDN Integration', 'cyclone-static' ); ?></h2>
			<div class="notice notice-info inline" style="margin:0;padding:10px 14px;">
				<p><?php echo wp_kses( sprintf(
					/* translators: %s: link to Cyclone Static Pro */
					__( '<strong>Available in Cyclone Static Pro.</strong> Automatic cache purging for Bunny.net, Cloudflare, KeyCDN, and Amazon CloudFront. <a href="%s" target="_blank">Get Cyclone Static Pro &rarr;</a>', 'cyclone-static' ),
					esc_url( 'https://kryptonmediagroup.com/cyclone-static' )
				), [ 'strong' => [], 'a' => [ 'href' => [], 'target' => [] ] ] ); ?></p>
			</div>
		</div>

		<!-- Dynamic Shortcodes — available in Pro -->
		<div class="cyclone-section">
			<h2><?php esc_html_e( 'Dynamic Shortcodes', 'cyclone-static' ); ?></h2>
			<div class="notice notice-info inline" style="margin:0;padding:10px 14px;">
				<p><?php echo wp_kses( sprintf(
					/* translators: %s: link to Cyclone Static Pro */
					__( '<strong>Available in Cyclone Static Pro.</strong> Keep shortcode-generated content live inside static pages — output is fetched fresh from WordPress on every page load while visitors see the cached version instantly. <a href="%s" target="_blank">Get Cyclone Static Pro &rarr;</a>', 'cyclone-static' ),
					esc_url( 'https://kryptonmediagroup.com/cyclone-static' )
				), [ 'strong' => [], 'a' => [ 'href' => [], 'target' => [] ] ] ); ?></p>
			</div>
		</div>

		<!-- Advanced -->
		<div class="cyclone-section">
			<h2><?php esc_html_e( 'Advanced', 'cyclone-static' ); ?></h2>
			<table class="form-table">
				<tr>
					<th><label for="disk_warn_pct"><?php esc_html_e( 'Disk Space — Caution Threshold', 'cyclone-static' ); ?></label></th>
					<td>
						<input type="number" id="disk_warn_pct" name="disk_warn_pct" min="1" max="99"
							value="<?php echo esc_attr( $opts['disk_warn_pct'] ); ?>" style="width:80px;" />
						<span><?php esc_html_e( '% free remaining', 'cyclone-static' ); ?></span>
						<p class="description"><?php esc_html_e( 'Show a yellow caution indicator when free disk space falls to or below this percentage. Default: 20%.', 'cyclone-static' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="disk_critical_pct"><?php esc_html_e( 'Disk Space — Critical Threshold', 'cyclone-static' ); ?></label></th>
					<td>
						<input type="number" id="disk_critical_pct" name="disk_critical_pct" min="1" max="99"
							value="<?php echo esc_attr( $opts['disk_critical_pct'] ); ?>" style="width:80px;" />
						<span><?php esc_html_e( '% free remaining', 'cyclone-static' ); ?></span>
						<p class="description"><?php esc_html_e( 'Show a red critical indicator when free disk space falls to or below this percentage. Default: 10%.', 'cyclone-static' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="loopback_url"><?php esc_html_e( 'Loopback Base URL', 'cyclone-static' ); ?></label></th>
					<td>
						<input type="url" id="loopback_url" name="loopback_url"
							value="<?php echo esc_attr( $opts['loopback_url'] ); ?>"
							class="regular-text"
							placeholder="https://<?php echo esc_attr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? 'yoursite.com' ) ) ); ?>" />
						<p class="description"><?php echo wp_kses( __( "Override the base URL used when fetching pages for caching. Leave blank to use your WordPress site URL. Useful if the server can't reach itself via the public hostname (try <code>http://localhost</code> or <code>http://127.0.0.1</code>).", 'cyclone-static' ), [ 'code' => [] ] ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Force HTTP for Loopback', 'cyclone-static' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="force_http_loopback" value="1" <?php checked( $opts['force_http_loopback'] ); ?> />
							<?php esc_html_e( 'Force HTTP (not HTTPS) for the 127.0.0.1 loopback fallback', 'cyclone-static' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Enable this if your server only listens on port 80 locally even though the public site uses HTTPS.', 'cyclone-static' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<p class="submit">
			<button type="button" id="cyclone-save-settings" class="button button-primary"><?php esc_html_e( 'Save Settings', 'cyclone-static' ); ?></button>
		</p>
	</form>

	<!-- Nginx configuration snippet -->
	<div class="cyclone-section">
		<h2>
			<button type="button" class="button-link" id="cyclone-nginx-toggle"
				aria-expanded="false"
				data-label="<?php esc_attr_e( 'Nginx Configuration', 'cyclone-static' ); ?>"
				style="font-size:1em;font-weight:600;color:#1d2327;text-decoration:none;">
				&#9654; <?php esc_html_e( 'Nginx Configuration', 'cyclone-static' ); ?>
			</button>
		</h2>
		<div id="cyclone-nginx-guide" style="display:none;">
			<p><?php echo wp_kses( __( 'Cyclone Static manages its own <code>.htaccess</code> rules automatically on Apache. If your server runs <strong>Nginx</strong>, add the following block to your site\'s server block configuration (e.g. inside <code>/etc/nginx/sites-available/yoursite.conf</code>). Place it <strong>before</strong> the <code>location /</code> block that passes requests to PHP-FPM.', 'cyclone-static' ), [ 'code' => [], 'strong' => [] ] ); ?></p>
			<?php
			$cache_dir = Cyclone_Options::get_cache_dir();
			$home_host = wp_parse_url( home_url(), PHP_URL_HOST ) ?? 'yoursite.com';
			?>
			<pre style="background:#1d2327;color:#f0f0f0;padding:16px;overflow:auto;font-size:12px;border-radius:4px;line-height:1.6;"># BEGIN Cyclone Static
set $cyclone_cache "<?php echo esc_html( $cache_dir ); ?>";
set $cyclone_file  "";
set $cyclone_enc   "";
set $no_cache      0;

# Bypass cache for logged-in users, POST requests, and query strings
if ($http_cookie ~* "wordpress_logged_in") { set $no_cache 1; }
if ($http_cookie ~* "comment_author_")     { set $no_cache 1; }
if ($request_method = POST)                { set $no_cache 1; }
if ($query_string != "")                   { set $no_cache 1; }

# Select the best pre-compressed variant
if ($no_cache = 0) {
    set $cyclone_file "$cyclone_cache$request_uri/index.html";
}
if ($no_cache = 0) {
    # Prefer Brotli; fall back to gzip; fall back to plain
    if ($http_accept_encoding ~* "br") {
        set $cyclone_enc  "br";
        set $cyclone_file "$cyclone_cache$request_uri/index.html.br";
    }
}
if ($no_cache = 0) {
    if ($cyclone_enc != "br") {
        if ($http_accept_encoding ~* "gzip") {
            set $cyclone_enc  "gzip";
            set $cyclone_file "$cyclone_cache$request_uri/index.html.gz";
        }
    }
}

# Serve the cached file if it exists
location / {
    try_files $cyclone_file @wordpress;
    add_header Content-Encoding $cyclone_enc;
    add_header Vary Accept-Encoding;
    add_header X-Cache-By "Cyclone Static";
    default_type text/html;
}

location @wordpress {
    fastcgi_pass unix:/run/php/php8.x-fpm.sock; # adjust to your PHP-FPM socket
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
}
# END Cyclone Static</pre>
			<p class="description"><?php echo wp_kses( __( '<strong>Note:</strong> Replace <code>php8.x-fpm.sock</code> with your actual PHP-FPM socket path. Brotli files (<code>.br</code>) are only generated when the <code>php-brotli</code> extension is installed on your server — if absent, Nginx will fall back to gzip automatically.', 'cyclone-static' ), [ 'strong' => [], 'code' => [] ] ); ?></p>
		</div>
	</div>

	<!-- Removing W3 Total Cache guide -->
	<div class="cyclone-section">
		<h2>
			<button type="button" class="button-link" id="cyclone-w3tc-toggle"
				aria-expanded="false"
				data-label="<?php esc_attr_e( 'Removing W3 Total Cache', 'cyclone-static' ); ?>"
				style="font-size:1em;font-weight:600;color:#1d2327;text-decoration:none;">
				&#9654; <?php esc_html_e( 'Removing W3 Total Cache', 'cyclone-static' ); ?>
			</button>
		</h2>
		<div id="cyclone-w3tc-guide" style="display:none;">
			<p><?php echo wp_kses( __( 'Cyclone Static makes W3 Total Cache\'s page caching redundant — anonymous visitors never reach PHP, so W3TC\'s cache is never consulted. However, <strong>do not simply deactivate W3TC.</strong> W3TC modifies the HTML of your pages in ways that get frozen into Cyclone\'s static files. Removing W3TC without first reversing those modifications will break your site.', 'cyclone-static' ), [ 'strong' => [] ] ); ?></p>

			<h3><?php esc_html_e( 'What breaks if you skip the steps below', 'cyclone-static' ); ?></h3>
			<ul style="list-style:disc;margin-left:1.5em;">
				<li><strong><?php esc_html_e( 'JS and CSS stop loading', 'cyclone-static' ); ?></strong> — <?php echo wp_kses( __( 'If W3TC\'s Minify feature was active, it combined your JavaScript and CSS into files stored under <code>wp-content/cache/minify/</code> and rewrote every page\'s asset tags to reference them. Those paths are frozen in your static files. When W3TC is removed it deletes that directory — every cached page will silently fail to load its styles and scripts.', 'cyclone-static' ), [ 'code' => [] ] ); ?></li>
				<li><strong><?php esc_html_e( 'CDN asset URLs may break later', 'cyclone-static' ); ?></strong> — <?php esc_html_e( 'If W3TC was rewriting image and asset URLs to a CDN hostname, those rewritten URLs are frozen in your static files. They keep working as long as the CDN pull zone exists, but create a hidden dependency.', 'cyclone-static' ); ?></li>
			</ul>

			<h3><?php esc_html_e( 'Safe removal — follow these steps in order', 'cyclone-static' ); ?></h3>
			<ol style="list-style:decimal;margin-left:1.5em;">
				<li><?php echo wp_kses( __( '<strong>Disable W3TC Minify.</strong> In W3TC settings, turn off JS, CSS, and HTML minification and save. WordPress will now render pages with your original, unmodified asset URLs.', 'cyclone-static' ), [ 'strong' => [] ] ); ?></li>
				<li><?php echo wp_kses( __( '<strong>Disable W3TC CDN URL rewriting.</strong> In W3TC &rarr; CDN settings, disable CDN integration (or at minimum turn off URL rewriting) and save. Asset URLs will revert to your own domain.', 'cyclone-static' ), [ 'strong' => [] ] ); ?></li>
				<li><?php echo wp_kses( __( '<strong>Regenerate all static files.</strong> In Cyclone Static &rarr; Dashboard, click <strong>Discover from Sitemap</strong>. Wait until Queue Depth reaches zero. This rebuilds every static file with clean, W3TC-free URLs baked in.', 'cyclone-static' ), [ 'strong' => [] ] ); ?></li>
				<li><?php echo wp_kses( __( '<strong>Verify.</strong> Visit any page on your site, view its source, and search for <code>cache/minify</code> or your CDN hostname. Neither should appear.', 'cyclone-static' ), [ 'strong' => [], 'code' => [] ] ); ?></li>
				<li><?php echo wp_kses( __( '<strong>Now deactivate and delete W3TC.</strong> W3TC removes its own .htaccess block cleanly. Cyclone Static\'s rules are unaffected.', 'cyclone-static' ), [ 'strong' => [] ] ); ?></li>
			</ol>

			<h3><?php esc_html_e( 'After removal — restore browser cache headers', 'cyclone-static' ); ?></h3>
			<p><?php echo wp_kses( __( 'W3TC was setting <code>Cache-Control</code> and <code>Expires</code> headers for your images, CSS, and JS. Without them, browsers request assets more frequently. Add the following block to your <code>.htaccess</code> file, above the Cyclone Static block:', 'cyclone-static' ), [ 'code' => [] ] ); ?></p>
			<pre style="background:#f6f7f7;padding:10px;overflow:auto;font-size:12px;"># BEGIN Browser Cache
&lt;IfModule mod_expires.c&gt;
    ExpiresActive On
    ExpiresByType text/css                "access plus 1 year"
    ExpiresByType application/javascript  "access plus 1 year"
    ExpiresByType image/jpeg              "access plus 1 year"
    ExpiresByType image/png               "access plus 1 year"
    ExpiresByType image/webp              "access plus 1 year"
    ExpiresByType image/gif               "access plus 1 year"
    ExpiresByType image/svg+xml           "access plus 1 year"
    ExpiresByType font/woff2              "access plus 1 year"
    ExpiresByType font/woff               "access plus 1 year"
&lt;/IfModule&gt;
# END Browser Cache</pre>

			<h3><?php esc_html_e( 'CDN purging after W3TC removal', 'cyclone-static' ); ?></h3>
			<p><?php echo wp_kses( sprintf(
				/* translators: %s: link to Cyclone Static Pro */
				__( 'If W3TC was purging your CDN, <a href="%s" target="_blank">Cyclone Static Pro</a> supports direct integration with Bunny.net, Cloudflare, KeyCDN, and Amazon CloudFront. Configure it before deactivating W3TC so CDN purging continues uninterrupted.', 'cyclone-static' ),
				esc_url( 'https://kryptonmediagroup.com/cyclone-static' )
			), [ 'a' => [ 'href' => [], 'target' => [] ] ] ); ?></p>

			<h3><?php esc_html_e( 'Replacing W3TC\'s other features', 'cyclone-static' ); ?></h3>
			<table style="border-collapse:collapse;width:100%;">
				<tr style="border-bottom:1px solid #ddd;"><td style="padding:6px 8px;"><strong><?php esc_html_e( 'Page caching', 'cyclone-static' ); ?></strong></td><td style="padding:6px 8px;"><?php esc_html_e( 'Cyclone Static — already better', 'cyclone-static' ); ?></td></tr>
				<tr style="border-bottom:1px solid #ddd;"><td style="padding:6px 8px;"><strong><?php esc_html_e( 'JS/CSS minification', 'cyclone-static' ); ?></strong></td><td style="padding:6px 8px;"><?php esc_html_e( 'Autoptimize plugin (lightweight, no page cache involvement)', 'cyclone-static' ); ?></td></tr>
				<tr style="border-bottom:1px solid #ddd;"><td style="padding:6px 8px;"><strong><?php esc_html_e( 'CDN purging', 'cyclone-static' ); ?></strong></td><td style="padding:6px 8px;"><?php esc_html_e( 'Cyclone Static — Bunny.net, Cloudflare, and KeyCDN supported directly', 'cyclone-static' ); ?></td></tr>
				<tr style="border-bottom:1px solid #ddd;"><td style="padding:6px 8px;"><strong><?php esc_html_e( 'Browser cache headers', 'cyclone-static' ); ?></strong></td><td style="padding:6px 8px;"><?php esc_html_e( '.htaccess mod_expires block (see above)', 'cyclone-static' ); ?></td></tr>
				<tr><td style="padding:6px 8px;"><strong><?php esc_html_e( 'Database/object caching', 'cyclone-static' ); ?></strong></td><td style="padding:6px 8px;"><?php esc_html_e( 'Redis Object Cache plugin (only matters for logged-in admin users)', 'cyclone-static' ); ?></td></tr>
			</table>
		</div>
	</div>
	<div class="cyclone-section" style="border-color:#dc3232;">
		<h2 style="color:#dc3232;"><?php esc_html_e( 'Danger Zone', 'cyclone-static' ); ?></h2>
		<p><?php esc_html_e( 'These actions are irreversible. Use with caution.', 'cyclone-static' ); ?></p>
		<button id="cyclone-clear-all" class="button cyclone-btn-danger">&#10005; <?php esc_html_e( 'Clear All Cached Files', 'cyclone-static' ); ?></button>
		<span class="description"> <?php esc_html_e( 'Removes all static files from disk and purges the CDN. WordPress will serve all traffic until files are regenerated.', 'cyclone-static' ); ?></span>
	</div>
</div><!-- .cyclone-wrap -->
