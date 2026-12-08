<?php
/**
 * Settings.
 *
 * Fifteen options, saved through the plugin's own REST route rather than the
 * Settings API — the screen is one form and the Settings API's page/section
 * machinery buys nothing here.
 *
 * The defaults are the opinion: the gate on but not blocking, weekly audits.
 * Nothing here lets the plugin change published content on its own.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

$seo_plugin = SMSEO_Content_Source::detect_seo_plugin();

// Search Console: whether the server can connect at all, and what is connected.
$gsc        = SMSEO_Plugin::get_instance()->api->get( '/oauth/google/status' );
$gsc_data   = $gsc['ok'] ? $gsc['data'] : array();
$gsc_ready  = ! empty( $gsc_data['available'] );
$gsc_limit  = isset( $gsc_data['limit'] ) ? (int) $gsc_data['limit'] : 0;
$gsc_conns  = array_values(
	array_filter(
		(array) ( $gsc_data['connections'] ?? array() ),
		function ( $c ) {
			return isset( $c['status'] ) && 'connected' === $c['status'];
		}
	)
);
?>

<section class="smseo-card smseo-settings-group">
	<h2><?php esc_html_e( 'Google Search Console', 'studiometa-seo-audit-fix' ); ?></h2>
	<p class="smseo-field-hint">
		<?php esc_html_e( 'Read-only access to clicks, impressions and positions. It is how the plugin tells whether a change it made actually helped, and which pages are losing traffic.', 'studiometa-seo-audit-fix' ); ?>
	</p>

	<?php if ( ! SMSEO_License::is_connected() ) : ?>
		<p class="smseo-muted">
			<?php esc_html_e( 'The StudioMeta service reads the Search Console data.', 'studiometa-seo-audit-fix' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . SMSEO_Admin::MENU_SLUG . '&tab=license' ) ); ?>"><?php esc_html_e( 'Connect this site (free)', 'studiometa-seo-audit-fix' ); ?></a>
		</p>
	<?php elseif ( ! $gsc_ready ) : ?>
		<p class="smseo-muted"><?php esc_html_e( 'Search Console is not available on this server yet.', 'studiometa-seo-audit-fix' ); ?></p>
	<?php elseif ( $gsc_conns ) : ?>
		<?php foreach ( $gsc_conns as $conn ) : ?>
			<p>
				<strong><?php esc_html_e( 'Connected:', 'studiometa-seo-audit-fix' ); ?></strong>
				<bdi><?php echo esc_html( $conn['property'] ); ?></bdi>
				<span class="smseo-muted smseo-small">
					<?php
					echo esc_html(
						$conn['last_sync_at']
							/* translators: %s: how long ago, e.g. "3 hours" */
							? sprintf( __( 'Last synced %s ago', 'studiometa-seo-audit-fix' ), human_time_diff( strtotime( $conn['last_sync_at'] ) ) )
							: __( 'First sync in progress', 'studiometa-seo-audit-fix' )
					);
					?>
				</span>
				<button type="button" class="smseo-btn smseo-btn-ghost smseo-btn-sm smseo-gsc-disconnect" data-id="<?php echo esc_attr( $conn['id'] ); ?>">
					<?php esc_html_e( 'Disconnect', 'studiometa-seo-audit-fix' ); ?>
				</button>
			</p>
			<?php if ( ! empty( $conn['last_error'] ) ) : ?>
				<p class="smseo-message is-error"><?php echo esc_html( $conn['last_error'] ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
	<?php elseif ( $gsc_limit < 1 ) : ?>
		<p class="smseo-muted"><?php esc_html_e( 'Your plan does not include Search Console.', 'studiometa-seo-audit-fix' ); ?></p>
	<?php else : ?>
		<button type="button" id="smseo-gsc-connect" class="smseo-btn smseo-btn-primary">
			<?php esc_html_e( 'Connect Google Search Console', 'studiometa-seo-audit-fix' ); ?>
		</button>
	<?php endif; ?>
	<p id="smseo-gsc-message" class="smseo-message" aria-live="polite"></p>
</section>

<?php
$bing       = SMSEO_Bing::settings();
$bing_oauth = SMSEO_Bing::connected() ? array( 'available' => false, 'connected' => true ) : SMSEO_Bing::oauth_status();
?>
<section class="smseo-card smseo-settings-group">
	<h2><?php esc_html_e( 'Bing Webmaster Tools', 'studiometa-seo-audit-fix' ); ?></h2>
	<p class="smseo-field-hint">
		<?php esc_html_e( 'Bing also powers ChatGPT search and Copilot, so a page Bing has not indexed is missing from those answers too.', 'studiometa-seo-audit-fix' ); ?>
	</p>

	<?php if ( SMSEO_Bing::connected() ) : ?>
		<?php $stats = SMSEO_Bing::stats(); ?>
		<p>
			<strong><?php esc_html_e( 'Connected:', 'studiometa-seo-audit-fix' ); ?></strong>
			<bdi><?php echo esc_html( $bing['site'] ); ?></bdi>
			<?php if ( ! $bing['verified'] ) : ?>
				<span class="smseo-tag"><?php esc_html_e( 'Not verified in Bing yet', 'studiometa-seo-audit-fix' ); ?></span>
			<?php endif; ?>
			<button type="button" id="smseo-bing-disconnect" class="smseo-btn smseo-btn-ghost smseo-btn-sm"><?php esc_html_e( 'Disconnect', 'studiometa-seo-audit-fix' ); ?></button>
		</p>
		<?php if ( $stats ) : ?>
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: clicks, 2: impressions */
						__( 'Last 28 days on Bing: %1$s clicks, %2$s impressions.', 'studiometa-seo-audit-fix' ),
						number_format_i18n( $stats['clicks'] ),
						number_format_i18n( $stats['impressions'] )
					)
				);
				?>
			</p>
		<?php endif; ?>
		<p>
			<?php
			if ( $bing['sitemap_at'] ) {
				// <bdi> isolates the address: inside a right-to-left sentence a
				// left-to-right URL otherwise drags the neighbouring words around it.
				echo wp_kses(
					sprintf(
						/* translators: 1: sitemap URL, 2: time ago */
						__( 'Sitemap %1$s submitted %2$s ago.', 'studiometa-seo-audit-fix' ),
						'<bdi>' . esc_html( $bing['sitemap'] ) . '</bdi>',
						esc_html( human_time_diff( (int) $bing['sitemap_at'] ) )
					),
					array( 'bdi' => array() )
				);
			} else {
				esc_html_e( 'Sitemap not submitted yet.', 'studiometa-seo-audit-fix' );
			}
			?>
			<button type="button" id="smseo-bing-sitemap" class="smseo-btn smseo-btn-ghost smseo-btn-sm"><?php esc_html_e( 'Submit sitemap', 'studiometa-seo-audit-fix' ); ?></button>
		</p>
	<?php else : ?>
		<?php if ( $bing_oauth['available'] ) : ?>
			<p>
				<button type="button" id="smseo-bing-oauth" class="smseo-btn smseo-btn-primary"><?php esc_html_e( 'Connect Bing with Microsoft', 'studiometa-seo-audit-fix' ); ?></button>
			</p>
			<p class="smseo-field-hint">
				<?php esc_html_e( 'One sign-in, no keys to copy. The site must already be added in Bing Webmaster Tools (Import from Google Search Console there is the quickest way).', 'studiometa-seo-audit-fix' ); ?>
			</p>
		<?php endif; ?>
		<details class="smseo-details"<?php echo $bing_oauth['available'] ? '' : ' open'; ?>>
			<summary><?php echo esc_html( $bing_oauth['available'] ? __( 'Or paste an API key instead', 'studiometa-seo-audit-fix' ) : __( 'Connect with an API key', 'studiometa-seo-audit-fix' ) ); ?></summary>
			<div class="smseo-field">
				<label for="smseo-bing-key"><?php esc_html_e( 'Bing Webmaster API key', 'studiometa-seo-audit-fix' ); ?></label>
				<input type="password" id="smseo-bing-key" class="smseo-input" autocomplete="off" />
				<p class="smseo-field-hint">
					<?php esc_html_e( 'In Bing Webmaster Tools: Settings (gear icon) > API access > API key. The key stays on this site.', 'studiometa-seo-audit-fix' ); ?>
				</p>
			</div>
			<button type="button" id="smseo-bing-connect" class="smseo-btn smseo-btn-primary"><?php esc_html_e( 'Connect Bing', 'studiometa-seo-audit-fix' ); ?></button>
		</details>
	<?php endif; ?>
	<p id="smseo-bing-message" class="smseo-message" aria-live="polite"></p>
</section>

<form id="smseo-settings" class="smseo-card">
	<?php wp_nonce_field( 'smseo_settings', 'smseo_settings_nonce' ); ?>

	<section class="smseo-settings-group">
		<h2><?php esc_html_e( 'Auditing', 'studiometa-seo-audit-fix' ); ?></h2>

		<div class="smseo-field">
			<label for="smseo-schedule"><?php esc_html_e( 'Audit schedule', 'studiometa-seo-audit-fix' ); ?></label>
			<select id="smseo-schedule" name="smseo_schedule" class="smseo-input">
				<?php
				$schedule = get_option( 'smseo_schedule', 'weekly' );
				$choices  = array(
					'off'     => __( 'Manual only', 'studiometa-seo-audit-fix' ),
					'daily'   => __( 'Daily', 'studiometa-seo-audit-fix' ),
					'weekly'  => __( 'Weekly', 'studiometa-seo-audit-fix' ),
					'monthly' => __( 'Monthly', 'studiometa-seo-audit-fix' ),
				);
				foreach ( $choices as $value => $label ) {
					printf(
						'<option value="%s" %s>%s</option>',
						esc_attr( $value ),
						selected( $schedule, $value, false ),
						esc_html( $label )
					);
				}
				?>
			</select>
			<p class="smseo-field-hint">
				<?php
				esc_html_e(
					'Pages that have not changed since the last audit are scored from cache and cost nothing against your quota, so a frequent schedule is cheaper than it looks.',
					'studiometa-seo-audit-fix'
				);
				?>
			</p>
		</div>

		<div class="smseo-field">
			<label for="smseo-excluded-paths"><?php esc_html_e( 'Pages to leave out of audits', 'studiometa-seo-audit-fix' ); ?></label>
			<?php // dir="ltr": these are addresses, and a right-to-left box would scramble the slashes. ?>
			<textarea id="smseo-excluded-paths" name="smseo_excluded_paths" class="smseo-input" rows="4" dir="ltr"
				placeholder="/fa/nowruz-1405/&#10;/*nowruz-1405&#10;/fa/gallery/*"><?php echo esc_textarea( (string) get_option( 'smseo_excluded_paths', '' ) ); ?></textarea>
			<p class="smseo-field-hint">
				<?php
				esc_html_e(
					'One address per line. A star stands for any text, so /*nowruz-1405 covers every language. These pages are not scored, get no suggestions and do not count against your page quota. The pages stay on your site; to take one off your site, unpublish it in WordPress.',
					'studiometa-seo-audit-fix'
				);
				?>
			</p>
		</div>
	</section>

	<section class="smseo-settings-group">
		<h2><?php esc_html_e( 'Weekly report', 'studiometa-seo-audit-fix' ); ?></h2>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_weekly_report" value="1"
					<?php checked( get_option( 'smseo_weekly_report', 1 ) ); ?> />
				<span><?php esc_html_e( 'Email me a weekly report every Monday', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
			<p class="smseo-field-hint">
				<?php esc_html_e( 'What was found, what changed on the site, whether earlier changes helped, search traffic, and anything waiting for your decision.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		</div>

		<div class="smseo-field">
			<label for="smseo-report-email"><?php esc_html_e( 'Send it to', 'studiometa-seo-audit-fix' ); ?></label>
			<input type="email" id="smseo-report-email" name="smseo_report_email" class="smseo-input"
				value="<?php echo esc_attr( get_option( 'smseo_report_email', '' ) ); ?>"
				placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
			<p class="smseo-field-hint">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=smseo&smseo_report_preview=1' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview this week\'s report', 'studiometa-seo-audit-fix' ); ?></a>
				·
				<button type="button" id="smseo-report-send" class="smseo-btn smseo-btn-ghost smseo-btn-sm"><?php esc_html_e( 'Send it now', 'studiometa-seo-audit-fix' ); ?></button>
				<span id="smseo-report-message" class="smseo-message" aria-live="polite"></span>
			</p>
		</div>
	</section>

	<?php
	// The weekly work the plugin may start on its own, and its budget. The
	// service keeps both; this shows what it holds.
	$autopilot = SMSEO_License::is_connected() ? SMSEO_Autopilot::status() : null;
	if ( $autopilot ) :
		$ap_set    = (array) $autopilot['settings'];
		$ap_limits = (array) $autopilot['limits'];
		$ap_used   = (array) $autopilot['used'];
		$ap_last   = $autopilot['last_run'] ? (array) $autopilot['last_run'] : null;
		?>
		<section class="smseo-settings-group" id="smseo-autopilot">
			<h2><?php esc_html_e( 'Autopilot', 'studiometa-seo-audit-fix' ); ?></h2>

			<div class="smseo-field">
				<label class="smseo-toggle">
					<input type="checkbox" name="smseo_autopilot" value="1" <?php checked( ! empty( $ap_set['enabled'] ) ); ?> />
					<span><?php esc_html_e( 'Let the plugin do the weekly work on its own', 'studiometa-seo-audit-fix' ); ?></span>
				</label>
				<p class="smseo-field-hint">
					<?php esc_html_e( 'After each weekly audit it asks your AI questions again, and starts an improvement run for the search you are closest to winning. Everything it writes waits for your OK: it never publishes or changes the site. It uses only what you allow below each month, and skips a step the budget left cannot cover.', 'studiometa-seo-audit-fix' ); ?>
				</p>
				<?php if ( 'off' === get_option( 'smseo_schedule', 'weekly' ) ) : ?>
					<p class="smseo-inline-note"><?php esc_html_e( 'It runs after the scheduled audit, which is off. Choose a schedule under Auditing.', 'studiometa-seo-audit-fix' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="smseo-field smseo-field-inline">
				<label for="smseo-autopilot-rewrites"><?php esc_html_e( 'Rewrites per month it may use', 'studiometa-seo-audit-fix' ); ?></label>
				<input type="number" min="0" max="<?php echo (int) $ap_limits['rewrites']; ?>" step="1" id="smseo-autopilot-rewrites" name="smseo_autopilot_rewrites" class="smseo-input smseo-input-num"
					value="<?php echo (int) $ap_set['rewrites']; ?>" />
				<p class="smseo-field-hint">
					<?php
					printf(
						/* translators: %s: the plan's rewrites per month */
						esc_html__( 'Your plan has %s a month. An improvement run uses one.', 'studiometa-seo-audit-fix' ),
						esc_html( number_format_i18n( (int) $ap_limits['rewrites'] ) )
					);
					?>
				</p>
			</div>

			<div class="smseo-field smseo-field-inline">
				<label for="smseo-autopilot-searches"><?php esc_html_e( 'AI searches per month it may use', 'studiometa-seo-audit-fix' ); ?></label>
				<input type="number" min="0" max="<?php echo (int) $ap_limits['searches']; ?>" step="1" id="smseo-autopilot-searches" name="smseo_autopilot_searches" class="smseo-input smseo-input-num"
					value="<?php echo (int) $ap_set['searches']; ?>" />
				<p class="smseo-field-hint">
					<?php
					printf(
						/* translators: %s: the plan's AI searches per month */
						esc_html__( 'Your plan has %s a month. Asking your questions again uses one per question; an improvement run uses one.', 'studiometa-seo-audit-fix' ),
						esc_html( number_format_i18n( (int) $ap_limits['searches'] ) )
					);
					?>
				</p>
			</div>

			<p class="smseo-field-hint">
				<?php
				printf(
					/* translators: 1: rewrites used, 2: AI searches used, 3: date the month resets */
					esc_html__( 'Used by the autopilot this month: %1$s rewrites, %2$s AI searches. Resets on %3$s.', 'studiometa-seo-audit-fix' ),
					esc_html( number_format_i18n( (int) $ap_used['rewrites'] ) ),
					esc_html( number_format_i18n( (int) $ap_used['searches'] ) ),
					esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $ap_used['period_end'] ) ) )
				);
				?>
			</p>
			<?php if ( $ap_last ) : ?>
				<p class="smseo-field-hint">
					<?php
					printf(
						/* translators: %s: time since the last weekly run */
						esc_html__( 'Last weekly run %s ago:', 'studiometa-seo-audit-fix' ),
						esc_html( human_time_diff( strtotime( (string) $ap_last['started_at'] ) ) )
					);
					$ap_lines = SMSEO_Autopilot::describe_run( (array) $ap_last['actions'], (array) $ap_last['skipped'] );
					echo ' ' . esc_html( $ap_lines ? implode( ' ', $ap_lines ) : __( 'nothing was needed.', 'studiometa-seo-audit-fix' ) );
					?>
				</p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<section class="smseo-settings-group" id="smseo-display">
		<h2><?php esc_html_e( 'On your pages', 'studiometa-seo-audit-fix' ); ?></h2>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_show_byline" value="1" <?php checked( get_option( 'smseo_show_byline', 0 ) ); ?> />
				<span><?php esc_html_e( 'Show the author\'s name at the top of each article', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
			<p class="smseo-field-hint">
				<?php esc_html_e( 'A line "By {name}" (and "Updated {date}" when the article was changed later), with the name of the WordPress user who wrote it. Search engines and AI answers trust a page with a named person behind it. Leave it off if your theme already shows the author.', 'studiometa-seo-audit-fix' ); ?>
			</p>
		</div>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_archive_header" value="1" <?php checked( get_option( 'smseo_archive_header', 0 ) ); ?> />
				<span><?php esc_html_e( 'Show the title and description at the top of category and tag pages', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
			<p class="smseo-field-hint">
				<?php esc_html_e( 'The category\'s name as the page\'s main heading, and its description below it. Turn it on if your category pages show neither; the plugin can write the descriptions (Tasks).', 'studiometa-seo-audit-fix' ); ?>
			</p>
		</div>
	</section>

	<section class="smseo-settings-group">
		<h2><?php esc_html_e( 'Applying changes', 'studiometa-seo-audit-fix' ); ?></h2>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_indexnow" value="1"
					<?php checked( get_option( 'smseo_indexnow', 0 ) ); ?> />
				<span><?php esc_html_e( 'Tell Bing when a change is applied (IndexNow)', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
			<p class="smseo-field-hint">
				<?php
				esc_html_e( 'Off by default. When on, the URL of a changed page is sent to api.indexnow.org so Bing, Yandex and other IndexNow search engines re-read it within minutes instead of days; this site answers one address with a random key so they can verify it. Google does not use IndexNow; it picks changes up on its own crawl.', 'studiometa-seo-audit-fix' );
				$last = get_option( 'smseo_indexnow_last' );
				if ( is_array( $last ) && ! empty( $last['at'] ) ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: %s: time since last notification */
							__( 'Last notified %s ago.', 'studiometa-seo-audit-fix' ),
							human_time_diff( (int) $last['at'] )
						)
					);
				}
				?>
			</p>
		</div>
	</section>

	<section class="smseo-settings-group">
		<h2><?php esc_html_e( 'Editor', 'studiometa-seo-audit-fix' ); ?></h2>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_gate_enabled" value="1"
					<?php checked( get_option( 'smseo_gate_enabled', 1 ) ); ?> />
				<span><?php esc_html_e( 'Show the SEO panel while writing', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
		</div>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_gate_block_publish" value="1"
					<?php checked( get_option( 'smseo_gate_block_publish', 0 ) ); ?> />
				<span><?php esc_html_e( 'Hold a post as a draft when there is a critical problem', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
			<p class="smseo-field-hint">
				<?php
				esc_html_e(
					'Off by default. Administrators are never blocked, and a post is only held when the panel has actually scored it.',
					'studiometa-seo-audit-fix'
				);
				?>
			</p>
		</div>
	</section>

	<section class="smseo-settings-group">
		<h2><?php esc_html_e( 'Answer engines', 'studiometa-seo-audit-fix' ); ?></h2>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_llms_txt_enabled" value="1"
					<?php checked( get_option( 'smseo_llms_txt_enabled', 0 ) ); ?> />
				<span><?php esc_html_e( 'Publish /llms.txt', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
		</div>

		<div class="smseo-field">
			<label class="smseo-toggle">
				<input type="checkbox" name="smseo_schema_on" value="1"
					<?php checked( ! get_option( SMSEO_Schema::OFF_OPTION, 0 ) ); ?>
					<?php disabled( (bool) $seo_plugin ); ?> />
				<span><?php esc_html_e( 'Add structured data to pages and posts', 'studiometa-seo-audit-fix' ); ?></span>
			</label>
			<?php if ( $seo_plugin ) : ?>
				<p class="smseo-field-hint">
					<?php
					printf(
						/* translators: %s: the detected SEO plugin's slug */
						esc_html__( 'Disabled because %s already outputs structured data. Two sets on one page is worse than one, and is a problem this plugin would then report.', 'studiometa-seo-audit-fix' ),
						esc_html( $seo_plugin )
					);
					?>
				</p>
			<?php endif; ?>
		</div>
	</section>

	<section class="smseo-settings-group">
		<h2><?php esc_html_e( 'Detected on this site', 'studiometa-seo-audit-fix' ); ?></h2>
		<dl class="smseo-facts">
			<dt><?php esc_html_e( 'SEO plugin', 'studiometa-seo-audit-fix' ); ?></dt>
			<dd>
				<?php
				echo esc_html(
					$seo_plugin ? $seo_plugin : __( 'none — SEO Audit & Fix writes the descriptions and structured data itself', 'studiometa-seo-audit-fix' )
				);
				?>
			</dd>
			<dt><?php esc_html_e( 'Translation plugin', 'studiometa-seo-audit-fix' ); ?></dt>
			<dd>
				<?php
				$i18n = SMSEO_I18n::detect_plugin();
				echo esc_html( $i18n ? $i18n : __( 'none', 'studiometa-seo-audit-fix' ) );
				?>
			</dd>
			<dt><?php esc_html_e( 'Site language', 'studiometa-seo-audit-fix' ); ?></dt>
			<dd><code><?php echo esc_html( SMSEO_I18n::primary_locale() ); ?></code></dd>
		</dl>
	</section>

	<p class="smseo-card-foot">
		<button type="submit" class="smseo-btn smseo-btn-primary">
			<?php esc_html_e( 'Save settings', 'studiometa-seo-audit-fix' ); ?>
		</button>
		<span id="smseo-settings-message" class="smseo-message" role="status" aria-live="polite"></span>
	</p>
</form>
