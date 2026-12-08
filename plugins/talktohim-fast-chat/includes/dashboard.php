<?php
/**
 * Informational TalkToHim dashboard.
 *
 * @package TalkToHimFastChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the main plugin landing page without changing existing tool settings.
 *
 * @return void
 */
function wsnm277_render_dashboard_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'talktohim-fast-chat' ) );
	}

	$config            = wsnm277_v2_config();
	$widget_enabled    = '1' === (string) ( $config['wsnm277_widget_enabled'] ?? '0' );
	$setup             = 'team' === ( $config['contact_setup'] ?? 'single' ) ? 'team' : 'single';
	$primary_number    = ! empty( $config['wsnm277_widget_phone'] );
	$active_operators  = count( wsnm277_get_operators( $config ) );
	$primary_in_team   = '1' === (string) ( $config['include_primary'] ?? '0' ) || '1' === (string) ( $config['primary_fallback'] ?? '0' );
	$contact_ready     = 'single' === $setup ? $primary_number : ( $active_operators > 0 || ( $primary_number && $primary_in_team ) );
	$widget_ready      = $widget_enabled && $contact_ready;

	$send_url      = admin_url( 'admin.php?page=' . WSNM277_SLUG . '-send' );
	$widget_url    = admin_url( 'admin.php?page=' . WSNM277_SLUG . '-widget' );
	$operators_url = admin_url( 'admin.php?page=' . WSNM277_SLUG . '-operators' );
	$settings_url  = admin_url( 'admin.php?page=' . WSNM277_SLUG . '-settings' );
	?>
	<div class="wrap wsnm277-dashboard" id="wsnm277-dashboard">
		<div class="wsnm277-dashboard-heading">
			<div class="wsnm277-dashboard-heading-text">
				<span class="wsnm277-dashboard-eyebrow"><?php esc_html_e( 'TALKTOHIM FAST CHAT', 'talktohim-fast-chat' ); ?></span>
				<h1><?php esc_html_e( 'Dashboard', 'talktohim-fast-chat' ); ?></h1>
				<p><?php esc_html_e( 'Your WhatsApp communication tools, all in one place. Start a quick chat or manage how visitors contact you.', 'talktohim-fast-chat' ); ?></p>
			</div>
			<span class="wsnm277-dashboard-version"><?php echo esc_html( 'v' . WSNM277_VERSION ); ?></span>
		</div>

		<div class="wsnm277-dashboard-tools" aria-label="<?php esc_attr_e( 'Plugin tools', 'talktohim-fast-chat' ); ?>">
			<section class="wsnm277-dashboard-card wsnm277-dashboard-tool-card">
				<span class="wsnm277-dashboard-tool-icon"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></span>
				<h2><?php esc_html_e( 'Send Message', 'talktohim-fast-chat' ); ?></h2>
				<p><?php esc_html_e( 'Want to send a WhatsApp message without saving the number to your contacts? Open Send Message, enter the phone number, and click "Open WhatsApp Chat" to start the conversation.', 'talktohim-fast-chat' ); ?></p>
				<a class="button button-primary wsnm277-dashboard-action" href="<?php echo esc_url( $send_url ); ?>">
					<?php esc_html_e( 'Open Send Message', 'talktohim-fast-chat' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
				</a>
			</section>

			<section class="wsnm277-dashboard-card wsnm277-dashboard-tool-card">
				<span class="wsnm277-dashboard-tool-icon"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span></span>
				<h2><?php esc_html_e( 'Floating Widget', 'talktohim-fast-chat' ); ?></h2>
				<p><?php esc_html_e( 'Add a customizable WhatsApp contact button to your website. Use a single contact or a team with working hours and a responsive popup.', 'talktohim-fast-chat' ); ?></p>
				<a class="button button-primary wsnm277-dashboard-action" href="<?php echo esc_url( $widget_url ); ?>">
					<?php esc_html_e( 'Configure Widget', 'talktohim-fast-chat' ); ?> <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
				</a>
			</section>
		</div>

		<section class="wsnm277-dashboard-card wsnm277-dashboard-overview" aria-labelledby="wsnm277-overview-title">
			<div class="wsnm277-dashboard-section-title">
				<h2 id="wsnm277-overview-title"><?php esc_html_e( 'Widget Overview', 'talktohim-fast-chat' ); ?></h2>
				<p><?php esc_html_e( 'Current settings from your WordPress site.', 'talktohim-fast-chat' ); ?></p>
			</div>
			<div class="wsnm277-dashboard-stats">
				<div class="wsnm277-dashboard-stat">
					<span><?php esc_html_e( 'Widget Status', 'talktohim-fast-chat' ); ?></span>
					<strong class="wsnm277-dashboard-status <?php echo $widget_ready ? 'is-ready' : 'is-inactive'; ?>">
						<span class="wsnm277-dashboard-status-dot" aria-hidden="true"></span>
						<?php
						if ( ! $widget_enabled ) {
							esc_html_e( 'Disabled', 'talktohim-fast-chat' );
						} elseif ( ! $contact_ready ) {
							esc_html_e( 'Needs a contact', 'talktohim-fast-chat' );
						} else {
							esc_html_e( 'Enabled', 'talktohim-fast-chat' );
						}
						?>
					</strong>
				</div>
				<div class="wsnm277-dashboard-stat">
					<span><?php esc_html_e( 'Contact Setup', 'talktohim-fast-chat' ); ?></span>
					<strong><?php echo 'team' === $setup ? esc_html__( 'Operator Team', 'talktohim-fast-chat' ) : esc_html__( 'Single Contact', 'talktohim-fast-chat' ); ?></strong>
				</div>
				<div class="wsnm277-dashboard-stat">
					<span><?php esc_html_e( 'Active Operators', 'talktohim-fast-chat' ); ?></span>
					<strong class="wsnm277-dashboard-stat-number"><?php echo esc_html( number_format_i18n( $active_operators ) ); ?></strong>
				</div>
			</div>
		</section>

		<div class="wsnm277-dashboard-lower">
			<section class="wsnm277-dashboard-card wsnm277-dashboard-getting-started" aria-labelledby="wsnm277-start-title">
				<div class="wsnm277-dashboard-section-title">
					<h2 id="wsnm277-start-title"><?php esc_html_e( 'Getting Started', 'talktohim-fast-chat' ); ?></h2>
					<p><?php esc_html_e( 'A few steps to get the most from TalkToHim.', 'talktohim-fast-chat' ); ?></p>
				</div>
				<ul class="wsnm277-dashboard-checklist">
					<li>
						<span class="dashicons dashicons-yes-alt is-done" aria-hidden="true"></span>
						<div><strong><?php esc_html_e( 'Use the quick chat generator', 'talktohim-fast-chat' ); ?></strong><p><?php esc_html_e( 'Send messages without adding phone numbers to your contacts.', 'talktohim-fast-chat' ); ?></p></div>
						<a href="<?php echo esc_url( $send_url ); ?>"><?php esc_html_e( 'Open', 'talktohim-fast-chat' ); ?></a>
					</li>
					<li>
						<span class="dashicons <?php echo $contact_ready ? 'dashicons-yes-alt is-done' : 'dashicons-marker is-pending'; ?>" aria-hidden="true"></span>
						<div><strong><?php esc_html_e( 'Configure your WhatsApp contact', 'talktohim-fast-chat' ); ?></strong><p><?php esc_html_e( 'Choose Single Contact or Operator Team and provide the relevant numbers.', 'talktohim-fast-chat' ); ?></p></div>
						<a href="<?php echo esc_url( $widget_url ); ?>"><?php esc_html_e( 'Configure', 'talktohim-fast-chat' ); ?></a>
					</li>
					<li>
						<span class="dashicons <?php echo $widget_enabled ? 'dashicons-yes-alt is-done' : 'dashicons-marker is-pending'; ?>" aria-hidden="true"></span>
						<div><strong><?php esc_html_e( 'Enable the floating widget', 'talktohim-fast-chat' ); ?></strong><p><?php esc_html_e( 'Customize the button, visibility, and opening behavior before saving.', 'talktohim-fast-chat' ); ?></p></div>
						<a href="<?php echo esc_url( $widget_url ); ?>"><?php esc_html_e( 'Settings', 'talktohim-fast-chat' ); ?></a>
					</li>
				</ul>
			</section>

			<section class="wsnm277-dashboard-card wsnm277-dashboard-shortcuts" aria-labelledby="wsnm277-shortcuts-title">
				<div class="wsnm277-dashboard-section-title">
					<h2 id="wsnm277-shortcuts-title"><?php esc_html_e( 'Quick Actions', 'talktohim-fast-chat' ); ?></h2>
					<p><?php esc_html_e( 'Go directly to the tool you need.', 'talktohim-fast-chat' ); ?></p>
				</div>
				<a href="<?php echo esc_url( $operators_url ); ?>"><span class="dashicons dashicons-groups" aria-hidden="true"></span><?php esc_html_e( 'Manage Operators', 'talktohim-fast-chat' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
				<a href="<?php echo esc_url( $settings_url ); ?>"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span><?php esc_html_e( 'Quick Chat Settings', 'talktohim-fast-chat' ); ?><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><?php esc_html_e( 'View Website', 'talktohim-fast-chat' ); ?><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
			</section>
		</div>
	</div>
	<?php
}
