<?php
/**
 * Cloak settings screen: the page shell (header, Home, wizard, Advanced) and the door-slot switch.
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * The door-slot master switch (inline SVG; no external assets).
 *
 * @param bool $paused Protection is paused.
 * @param bool $locked The switch is locked by wp-config.php.
 */
function blindpig_admin_slot( $paused, $locked ) {
	$on = ! $paused;
	?>
	<div class="bp-sw">
		<div class="bp-slot-wrap">
			<span class="bp-slot-tag" id="bp-slottag" aria-hidden="true"></span>
			<button type="button" class="bp-slot <?php echo $on ? 'is-on' : 'is-off'; ?><?php echo $locked ? ' is-locked' : ''; ?>" id="bp-master" role="switch" aria-checked="<?php echo $on ? 'true' : 'false'; ?>" aria-label="<?php esc_attr_e( 'Cloak protection', 'clearcomet-cloak-for-mcp' ); ?>" aria-describedby="bp-mlabel"<?php echo $locked ? ' aria-disabled="true"' : ''; ?>>
				<?php require __DIR__ . '/slot-svg.php'; ?>
			</button>
		</div>
		<small class="bp-slot-label<?php echo $on ? '' : ' off'; ?>" id="bp-mlabel">
			<?php if ( $on ) : ?>
				<b><?php esc_html_e( 'Door’s shut:', 'clearcomet-cloak-for-mcp' ); ?></b><br><?php esc_html_e( 'strangers see nothing', 'clearcomet-cloak-for-mcp' ); ?>
			<?php else : ?>
				<b><?php esc_html_e( 'Paused:', 'clearcomet-cloak-for-mcp' ); ?></b><br><?php esc_html_e( 'connections are visible', 'clearcomet-cloak-for-mcp' ); ?>
			<?php endif; ?>
		</small>
	</div>
	<?php
}

/**
 * Page.
 */
function blindpig_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to see this page.', 'clearcomet-cloak-for-mcp' ) );
	}
	$paused  = blindpig_paused();
	$locked  = blindpig_disabled();
	$rows    = blindpig_admin_door_rows();
	$parts   = blindpig_admin_parts();
	$state   = blindpig_admin_state();
	$entries = blindpig_guest_entries();
	$set_up  = blindpig_admin_is_set_up();
	$present = array();
	foreach ( $rows as $r ) {
		if ( $r['present'] ) {
			$present[] = $r;
		}
	}
	$claude      = blindpig_presets()['claude'];
	$saved       = blindpig_settings();
	$saved_modes = ( isset( $saved['modes'] ) && is_array( $saved['modes'] ) ) ? $saved['modes'] : array();
	$others      = array();
	foreach ( $entries as $g ) {
		if ( 'claude' !== $g['preset'] ) {
			$others[] = '' !== $g['label'] ? $g['label'] : $g['cidr'];
		}
	}
	$start = 'home';
	$strs  = blindpig_admin_js_strings();
	if ( $paused && ! empty( $state['setup_pending'] ) && ! $locked ) {
		$big_title = $strs['setupTitle'];
		$big_sub   = $strs['setupSub'];
	} elseif ( $paused ) {
		$big_title = $strs['offTitle'];
		$big_sub   = $strs['offSub'];
	} else {
		$big_title = $strs['onTitle'];
		$big_sub   = $strs['onSub'];
	}
	// Parts are built by our own render functions, which escape every value as they go.
	?>
	<div class="wrap bp-wrap" id="bp-wrap" data-start="<?php echo esc_attr( $start ); ?>">
		<h1 class="screen-reader-text"><?php esc_html_e( 'Cloak for MCP', 'clearcomet-cloak-for-mcp' ); ?></h1>
		<div class="bp-head">
			<div class="bp-door" aria-hidden="true"></div>
			<div><div class="bp-crumb"><?php esc_html_e( 'Settings', 'clearcomet-cloak-for-mcp' ); ?></div><div class="bp-title"><?php esc_html_e( 'Cloak for MCP', 'clearcomet-cloak-for-mcp' ); ?></div><div class="bp-tagline"><?php esc_html_e( 'Hidden routes answer 404. Your browser still gets in with the REST nonce.', 'clearcomet-cloak-for-mcp' ); ?></div></div>
			<nav class="bp-hr" aria-label="<?php esc_attr_e( 'Cloak sections', 'clearcomet-cloak-for-mcp' ); ?>"><a href="#home"><?php esc_html_e( 'Home', 'clearcomet-cloak-for-mcp' ); ?></a><a href="#advanced-doors"><?php esc_html_e( 'Advanced', 'clearcomet-cloak-for-mcp' ); ?></a><span class="bp-badge">v<?php echo esc_html( BLINDPIG_VERSION ); ?></span></nav>
		</div>
		<div class="bp-toast" role="status" aria-live="polite"></div>

		<section class="bp-view bp-home" id="bp-v-home">
			<div class="bp-big<?php echo $paused ? ' off' : ''; ?>" id="bp-bigcard">
				<div class="bp-lockbig" id="bp-lockic" aria-hidden="true"><?php echo $paused ? '🔓' : '🔒'; ?></div>
				<div>
					<h2 id="bp-bigtitle"><?php echo esc_html( $big_title ); ?></h2>
					<p id="bp-bigsub"><?php echo esc_html( $big_sub ); ?></p>
					<?php if ( $locked ) : ?>
						<p class="bp-lockednote"><?php echo blindpig_admin_lock_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> <?php echo esc_html( sprintf( /* translators: %s: constant name, e.g. CLOAK_DISABLED. */ __( 'Switched off by %s in wp-config.php. Remove that line to use the switch.', 'clearcomet-cloak-for-mcp' ), blindpig_const_name( 'DISABLED' ) ) ); ?></p>
					<?php endif; ?>
				</div>
				<?php blindpig_admin_slot( $paused, $locked ); ?>
			</div>
			<div data-part="home-body"><?php echo $parts['home-body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while rendering. ?></div>
		</section>

		<div class="bp-modal-bg" id="bp-modal" role="dialog" aria-modal="true" aria-labelledby="bp-modal-title"><div class="bp-modal">
			<h3 id="bp-modal-title"><?php esc_html_e( 'Add a helper', 'clearcomet-cloak-for-mcp' ); ?></h3>
			<label class="bp-fl" for="bp-hn"><?php esc_html_e( 'Name', 'clearcomet-cloak-for-mcp' ); ?></label><input type="text" id="bp-hn" maxlength="60" placeholder="<?php esc_attr_e( 'e.g. My office computer', 'clearcomet-cloak-for-mcp' ); ?>">
			<label class="bp-fl" for="bp-ha"><?php esc_html_e( 'It connects from this address', 'clearcomet-cloak-for-mcp' ); ?></label><input type="text" id="bp-ha" maxlength="50" placeholder="<?php esc_attr_e( 'e.g. 198.51.100.24', 'clearcomet-cloak-for-mcp' ); ?>">
			<p class="bp-desc"><?php esc_html_e( 'Ask whoever runs the helper for its “IP address”. A range like 198.51.100.0/24 works too.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<p class="bp-err" role="alert"></p>
			<div class="bp-acts"><button class="button" type="button" data-close="bp-modal"><?php esc_html_e( 'Cancel', 'clearcomet-cloak-for-mcp' ); ?></button><button class="button button-primary" type="button" data-act="guest_add"><?php esc_html_e( 'Add helper', 'clearcomet-cloak-for-mcp' ); ?></button></div>
		</div></div>

		<div class="bp-modal-bg" id="bp-keymodal" role="dialog" aria-modal="true" aria-labelledby="bp-keymodal-title"><div class="bp-modal">
			<h3 id="bp-keymodal-title"><?php esc_html_e( 'Your new secret key', 'clearcomet-cloak-for-mcp' ); ?></h3>
			<p class="bp-keybox"><code class="bp-key bp-newkey-val"></code></p>
			<p class="bp-desc"><?php esc_html_e( 'This is the only time Cloak shows this key: it keeps just a fingerprint, so nobody can read it back later. Copy it into your app now. It goes in the X-Cloak-Key header.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<div class="bp-acts"><span class="bp-muted bp-copied" role="status"></span><button class="button button-primary" type="button" data-copykey="new"><?php esc_html_e( 'Copy key', 'clearcomet-cloak-for-mcp' ); ?></button><button class="button" type="button" data-close="bp-keymodal"><?php esc_html_e( 'Done', 'clearcomet-cloak-for-mcp' ); ?></button></div>
		</div></div>

		<section class="bp-view" id="bp-v-wizard"><div class="bp-wiz">
			<div class="bp-wstep bp-active" data-s="1">
				<div class="bp-steps"><i class="on"></i><i></i><i></i></div>
				<h2><?php esc_html_e( 'Which connections should Cloak hide?', 'clearcomet-cloak-for-mcp' ); ?></h2>
				<p><?php esc_html_e( 'Protection is already on for the usual MCP and Abilities routes. These steps only change which doors stay hidden and who gets in. Skipping leaves the current settings as they are.', 'clearcomet-cloak-for-mcp' ); ?></p>
				<?php if ( $present ) : ?>
					<p class="bp-mt"><b><?php esc_html_e( 'We found these on your site:', 'clearcomet-cloak-for-mcp' ); ?></b></p>
					<?php foreach ( $present as $r ) : ?>
						<label class="bp-ck"><input type="checkbox" data-wdoor="<?php echo esc_attr( $r['prefix'] ); ?>"<?php checked( ( $r['locked'] || isset( $saved_modes[ $r['prefix'] ] ) ) ? 'open' !== $r['mode'] : true ); ?><?php disabled( $r['locked'] ); ?>><span><?php echo esc_html( $r['name'] ); ?>
							<?php echo $r['locked'] ? blindpig_admin_badge( 'wpconfig' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts. ?>
							<small><code><?php echo esc_html( $r['prefix'] ); ?></code> · <?php echo esc_html( $r['by'] ); ?></small></span></label>
					<?php endforeach; ?>
				<?php else : ?>
					<p class="bp-mt"><?php esc_html_e( 'We didn’t find any AI connections yet. Cloak will hide the usual ones (the MCP Adapter and the Abilities API) as soon as they’re installed.', 'clearcomet-cloak-for-mcp' ); ?></p>
				<?php endif; ?>
				<div class="bp-acts"><button type="button" class="button-link" data-act="wizard_skip"><?php esc_html_e( 'Not now', 'clearcomet-cloak-for-mcp' ); ?></button><button type="button" class="button button-primary button-large" data-go="2"><?php esc_html_e( 'Next', 'clearcomet-cloak-for-mcp' ); ?></button></div>
			</div>
			<div class="bp-wstep" data-s="2">
				<div class="bp-steps"><i class="on"></i><i class="on"></i><i></i></div>
				<h2><?php esc_html_e( 'Who should still get in?', 'clearcomet-cloak-for-mcp' ); ?></h2>
				<p><?php esc_html_e( 'Everyone else gets an ordinary “not found”. You can change all of this later.', 'clearcomet-cloak-for-mcp' ); ?></p>
				<label class="bp-ck"><input type="checkbox" id="bp-w-admins"<?php checked( $set_up ? blindpig_access( 'admins' ) : true ); ?>><span><?php esc_html_e( 'You, when logged in', 'clearcomet-cloak-for-mcp' ); ?><small><?php esc_html_e( 'While you’re logged in to WordPress as an admin, your dashboard and block editor keep using these connections. Keep this on.', 'clearcomet-cloak-for-mcp' ); ?></small></span></label>
				<?php if ( blindpig_has_live_key() ) : ?>
					<div class="bp-ck bp-ck-info"><span><?php esc_html_e( 'Apps with your secret key', 'clearcomet-cloak-for-mcp' ); ?><small><?php esc_html_e( 'You already have a key; it keeps working. Manage it under Advanced > Secret key.', 'clearcomet-cloak-for-mcp' ); ?></small></span></div>
				<?php else : ?>
					<label class="bp-ck"><input type="checkbox" id="bp-w-knock"><span><?php esc_html_e( 'Apps with a secret key: make a key now', 'clearcomet-cloak-for-mcp' ); ?><small><?php esc_html_e( 'For your own apps and scripts that can send a header (X-Cloak-Key). You can copy the key on the next screen, or paste your own key later under Advanced > Secret key.', 'clearcomet-cloak-for-mcp' ); ?></small></span></label>
				<?php endif; ?>
				<?php if ( $others ) : ?>
					<p class="bp-desc">
						<?php
						/* translators: %s: names of guests already on the list. */
						echo esc_html( sprintf( __( 'Already on your guest list: %s. They stay as they are.', 'clearcomet-cloak-for-mcp' ), implode( ', ', $others ) ) );
						?>
					</p>
				<?php endif; ?>
				<fieldset class="bp-whelper"><legend><b><?php esc_html_e( 'Add a helper by address', 'clearcomet-cloak-for-mcp' ); ?></b> <span class="bp-muted"><?php esc_html_e( '(optional)', 'clearcomet-cloak-for-mcp' ); ?></span></legend>
					<p class="bp-desc"><?php esc_html_e( 'A server or tool that connects from a fixed address. Ask whoever runs it for its IP address.', 'clearcomet-cloak-for-mcp' ); ?></p>
					<label class="bp-fl" for="bp-w-hn"><?php esc_html_e( 'Name', 'clearcomet-cloak-for-mcp' ); ?></label><input type="text" id="bp-w-hn" maxlength="60" placeholder="<?php esc_attr_e( 'e.g. My automation server', 'clearcomet-cloak-for-mcp' ); ?>">
					<label class="bp-fl" for="bp-w-ha"><?php esc_html_e( 'IP address or range', 'clearcomet-cloak-for-mcp' ); ?></label><input type="text" id="bp-w-ha" maxlength="50" placeholder="<?php esc_attr_e( 'e.g. 198.51.100.24', 'clearcomet-cloak-for-mcp' ); ?>">
				</fieldset>
				<p class="bp-err" role="alert" id="bp-w-err"></p>
				<div class="bp-acts"><button type="button" class="button button-large" data-go="1"><?php esc_html_e( 'Back', 'clearcomet-cloak-for-mcp' ); ?></button><button type="button" class="button button-primary button-large" data-act="wizard_finish"><?php esc_html_e( 'Finish and turn on', 'clearcomet-cloak-for-mcp' ); ?></button></div>
			</div>
			<div class="bp-wstep" data-s="3">
				<div class="bp-steps"><i class="on"></i><i class="on"></i><i class="on"></i></div>
				<h2><?php esc_html_e( 'All set 🎉', 'clearcomet-cloak-for-mcp' ); ?></h2>
				<p><?php esc_html_e( 'Protection is on. We ran a quick check with the real rules:', 'clearcomet-cloak-for-mcp' ); ?></p>
				<div class="bp-checkout" data-results="wizard"></div>
				<div class="bp-mt bp-wkey bp-newkey" style="display:none">
					<p><b><?php esc_html_e( 'Your new secret key', 'clearcomet-cloak-for-mcp' ); ?></b></p>
					<p class="bp-keybox"><code class="bp-key bp-newkey-val"></code> <button class="button" type="button" data-copykey="new"><?php esc_html_e( 'Copy key', 'clearcomet-cloak-for-mcp' ); ?></button> <span class="bp-muted bp-copied" role="status"></span></p>
					<p class="bp-desc"><?php esc_html_e( 'This is the only time Cloak shows this key: it keeps just a fingerprint. Copy it into your app now (it goes in the X-Cloak-Key header). Lost it? Make a new one any time.', 'clearcomet-cloak-for-mcp' ); ?></p>
				</div>
				<p class="bp-desc"><?php esc_html_e( 'Something not right? Click the door slot on Home to pause Cloak instantly.', 'clearcomet-cloak-for-mcp' ); ?></p>
				<div class="bp-acts"><button type="button" class="button button-large" data-go="2"><?php esc_html_e( 'Back', 'clearcomet-cloak-for-mcp' ); ?></button><a class="button button-primary button-large" href="#home"><?php esc_html_e( 'Go to Cloak home', 'clearcomet-cloak-for-mcp' ); ?></a></div>
			</div>
		</div></section>

		<section class="bp-view" id="bp-v-advanced">
			<div class="bp-advwarn">⚙️ <b><?php esc_html_e( 'Advanced settings, for technical users.', 'clearcomet-cloak-for-mcp' ); ?></b> <?php esc_html_e( 'All optional: Cloak already protects your site without any of this. Use it to let in apps with a secret key, extra addresses, or sites behind Cloudflare.', 'clearcomet-cloak-for-mcp' ); ?> <a href="#home"><?php esc_html_e( 'Back to Home', 'clearcomet-cloak-for-mcp' ); ?></a>
				<?php if ( blindpig_wpconfig_constants() ) : ?>
					<span class="bp-muted">
						<?php
						/* translators: %s: constant names. */
						echo esc_html( sprintf( __( 'wp-config.php overrides on: %s (locked below).', 'clearcomet-cloak-for-mcp' ), implode( ', ', blindpig_wpconfig_constants() ) ) );
						?>
					</span>
				<?php endif; ?>
			</div>
			<nav class="bp-subnav">
				<a href="#advanced-doors" data-a="doors"><?php esc_html_e( 'Doors', 'clearcomet-cloak-for-mcp' ); ?></a><a href="#advanced-guests" data-a="guests"><?php esc_html_e( 'Guest list', 'clearcomet-cloak-for-mcp' ); ?></a><a href="#advanced-key" data-a="key"><?php esc_html_e( 'Secret key', 'clearcomet-cloak-for-mcp' ); ?></a><a href="#advanced-access" data-a="access"><?php esc_html_e( 'Access rules', 'clearcomet-cloak-for-mcp' ); ?></a><a href="#advanced-log" data-a="log"><?php esc_html_e( 'Activity log', 'clearcomet-cloak-for-mcp' ); ?></a><a href="#advanced-tools" data-a="tools"><?php esc_html_e( 'Tools', 'clearcomet-cloak-for-mcp' ); ?></a>
			</nav>
			<?php foreach ( array( 'doors', 'guests', 'key', 'access', 'log', 'tools' ) as $panel ) : ?>
				<div class="bp-apanel" id="bp-a-<?php echo esc_attr( $panel ); ?>" data-part="a-<?php echo esc_attr( $panel ); ?>"><?php echo $parts[ 'a-' . $panel ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while rendering. ?></div>
			<?php endforeach; ?>
		</section>
		<noscript><p class="notice notice-warning"><?php esc_html_e( 'This settings screen needs JavaScript.', 'clearcomet-cloak-for-mcp' ); ?></p></noscript>
	</div>
	<?php
}
