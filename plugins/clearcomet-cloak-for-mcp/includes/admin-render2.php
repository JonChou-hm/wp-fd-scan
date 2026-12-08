<?php
/**
 * Cloak settings screen: Secret key, Access rules, Activity log and Tools panels.
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mask.
 *
 * @param int    $len Key length.
 * @param string $hint Last characters of the key.
 */
function blindpig_admin_mask( $len, $hint = '' ) {
	/* translators: %d: number of characters. */
	return str_repeat( '•', 12 ) . $hint . ' ' . sprintf( __( '(%d characters)', 'clearcomet-cloak-for-mcp' ), $len );
}

/**
 * True if the owner moved over from SpeakEasy MCP or an app still uses the old header, and the transition is still on.
 */
function blindpig_admin_show_legacy_hint() {
	$state = blindpig_admin_state();
	return blindpig_legacy_header_ok() && ( ! empty( $state['migrated_from'] ) || array() !== blindpig_admin_legacy_seen() );
}

/**
 * Part a key.
 *
 * @param array $rows Door rows.
 */
function blindpig_admin_part_a_key( array $rows ) {
	$info = blindpig_admin_key_info();
	$url  = rest_url( 'mcp/mcp-adapter-default-server' );
	foreach ( $rows as $row ) {
		if ( '/mcp' === $row['prefix'] && $row['present'] ) {
			$probe = blindpig_admin_probe_route( $row );
			$url   = '' !== $probe ? rest_url( ltrim( $probe, '/' ) ) : $url;
		}
	}
	$host = sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	?>
	<div class="bp-grid2">
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Secret knock key', 'clearcomet-cloak-for-mcp' ); ?></h2>
			<?php echo $info['any'] ? '<span class="bp-pill bp-green">' . esc_html__( 'On', 'clearcomet-cloak-for-mcp' ) . '</span>' : '<span class="bp-pill bp-gray">' . esc_html__( 'Off', 'clearcomet-cloak-for-mcp' ) . '</span>'; ?>
		</div><div class="inside">
			<p><?php esc_html_e( 'Apps send it in the X-Cloak-Key header. Keys under 20 characters are ignored. Cloak stores only a fingerprint of a key made here (a salted HMAC-SHA256) and compares in constant time, so a key is shown just once, right after it is made.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<?php if ( $info['wpc_exists'] ) : ?>
				<div class="bp-keyrow">
					<div class="bp-keyhead"><b><?php esc_html_e( 'wp-config.php key', 'clearcomet-cloak-for-mcp' ); ?></b> <?php echo blindpig_admin_badge( 'wpconfig' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts. ?></div>
					<div class="bp-keybox"><code class="bp-key"><?php echo esc_html( $info['wpc_name'] . ' · ' . blindpig_admin_mask( $info['wpc_len'] ) ); ?></code></div>
				</div>
			<?php endif; ?>
			<div class="bp-keyrow">
				<div class="bp-keyhead"><b><?php esc_html_e( 'Your key', 'clearcomet-cloak-for-mcp' ); ?></b> <span class="bp-muted"><?php esc_html_e( '(made here)', 'clearcomet-cloak-for-mcp' ); ?></span>
					<?php
					if ( $info['prev_until'] ) {
						/* translators: %s: time. */
						echo '<span class="bp-pill bp-amber">' . esc_html( sprintf( __( 'Old key works until %s', 'clearcomet-cloak-for-mcp' ), blindpig_admin_time( $info['prev_until'] ) ) ) . '</span>';
					}
					?>
				</div>
				<?php if ( $info['settings_live'] ) : ?>
					<div class="bp-keybox"><code class="bp-key"><?php echo esc_html( blindpig_admin_mask( $info['settings_len'], $info['settings_hint'] ) ); ?></code></div>
				<?php else : ?>
					<p class="bp-muted"><?php esc_html_e( 'None yet.', 'clearcomet-cloak-for-mcp' ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( $info['any'] ) : ?>
				<p class="bp-mt"><button class="button" type="button" data-act="key_rotate"><?php esc_html_e( 'Rotate key', 'clearcomet-cloak-for-mcp' ); ?></button> <span class="bp-desc"><?php esc_html_e( 'Makes a new key; the old one keeps working for 24 hours.', 'clearcomet-cloak-for-mcp' ); ?></span></p>
				<p class="bp-mt"><button class="button" type="button" data-act="key_generate" data-confirm="confirmGen"><?php esc_html_e( 'Generate new', 'clearcomet-cloak-for-mcp' ); ?></button> <span class="bp-desc"><?php esc_html_e( 'Old key stops right away.', 'clearcomet-cloak-for-mcp' ); ?></span></p>
				<p class="bp-mt"><button class="button bp-button-delete" type="button" data-act="key_off" data-confirm="confirmOff"><?php esc_html_e( 'Turn knock off', 'clearcomet-cloak-for-mcp' ); ?></button>
					<?php if ( $info['wpc_exists'] ) : ?>
						<span class="bp-desc"><?php esc_html_e( 'The wp-config.php key stays on (locked).', 'clearcomet-cloak-for-mcp' ); ?></span>
					<?php endif; ?></p>
			<?php else : ?>
				<p class="bp-mt"><button class="button button-primary" type="button" data-act="key_generate"><?php esc_html_e( 'Generate a key', 'clearcomet-cloak-for-mcp' ); ?></button> <span class="bp-desc"><?php esc_html_e( 'Makes a 48-character key and shows it once so you can copy it.', 'clearcomet-cloak-for-mcp' ); ?></span></p>
			<?php endif; ?>
			<details class="bp-mt bp-ownkey"><summary><?php esc_html_e( 'Use my own key', 'clearcomet-cloak-for-mcp' ); ?></summary>
				<p class="bp-desc"><?php esc_html_e( 'Paste a key you already use in your apps. At least 20 characters; letters, digits, “_” and “-” only. It replaces the key made here right away.', 'clearcomet-cloak-for-mcp' ); ?></p>
				<div class="bp-addrow"><label class="screen-reader-text" for="bp-ownkey"><?php esc_html_e( 'Your own key', 'clearcomet-cloak-for-mcp' ); ?></label>
					<input type="password" id="bp-ownkey" maxlength="200" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'Paste your key', 'clearcomet-cloak-for-mcp' ); ?>">
					<button class="button" type="button" data-act="key_set"><?php esc_html_e( 'Save my key', 'clearcomet-cloak-for-mcp' ); ?></button></div>
			</details>
		</div></div>
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Setup snippets', 'clearcomet-cloak-for-mcp' ); ?></h2>
			<button class="button button-small" type="button" data-fillkey="1"><?php esc_html_e( 'Fill in my key', 'clearcomet-cloak-for-mcp' ); ?></button></div><div class="inside">
			<b><?php esc_html_e( 'Desktop AI assistant (MCP config file)', 'clearcomet-cloak-for-mcp' ); ?></b>
<?php // phpcs:disable Generic.WhiteSpace, Universal.WhiteSpace.PrecisionAlignment -- snippet indentation inside <pre> is content. ?>
<pre class="bp-code">"<?php echo esc_html( $host ); ?>": {
  "command": "npx",
  "args": ["-y", "@automattic/mcp-wordpress-remote@latest"],
  "env": {
    "WP_API_URL": "<?php echo esc_html( $url ); ?>",
    "WP_API_USERNAME": "your-username",
    "WP_API_PASSWORD": "your-app-password",
    "CUSTOM_HEADERS": "{\"X-Cloak-Key\":\"<span class="bp-k">YOUR_KEY</span>\"}"
  }
}</pre>
			<b class="bp-block bp-mt"><?php esc_html_e( 'curl', 'clearcomet-cloak-for-mcp' ); ?></b>
<pre class="bp-code">curl -H "X-Cloak-Key: <span class="bp-k">YOUR_KEY</span>" -u "your-username:your-app-password" \
  -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"curl","version":"1"}}}' \
  <?php echo esc_html( $url ); ?></pre>
			<b class="bp-block bp-mt"><?php esc_html_e( 'n8n (HTTP Request or MCP Client node)', 'clearcomet-cloak-for-mcp' ); ?></b>
<pre class="bp-code">Authentication: Generic → Header Auth
  Name:  X-Cloak-Key
  Value: <span class="bp-k">YOUR_KEY</span>
URL: <?php echo esc_html( $url ); ?></pre>
<?php // phpcs:enable ?>
			<p class="bp-desc bp-mt"><?php esc_html_e( 'AI assistants and bots that cannot send a custom header can get in by address instead: add the range they publish on the guest list. A token WordPress has already accepted gets in on its own. A rejected token does not. Unlisted mode lets the address itself answer, so the first anonymous request can be 401 instead of 404.', 'clearcomet-cloak-for-mcp' ); ?></p>
		</div></div>
	</div>
	<?php
}

/**
 * Part a access.
 *
 * @param array $rows Door rows.
 */
function blindpig_admin_part_a_access( array $rows ) {
	unset( $rows );
	$rules = array(
		'admins'        => array( __( 'Logged-in admins', 'clearcomet-cloak-for-mcp' ), __( 'In wp-admin (cookie + valid REST nonce). Keep this on: the block editor uses the abilities door.', 'clearcomet-cloak-for-mcp' ) ),
		'editors'       => array( __( 'Logged-in non-admins who can edit posts', 'clearcomet-cloak-for-mcp' ), __( 'Editors, authors and contributors in wp-admin (cookie + valid REST nonce). On by default. Turn off if you don’t fully trust every account that can write posts.', 'clearcomet-cloak-for-mcp' ) ),
		'app_passwords' => array( __( 'App passwords alone count as a guest pass', 'clearcomet-cloak-for-mcp' ), __( 'Off by default: an app password is the second lock, checked after the door. Turning this on lets any valid app password through the door from anywhere.', 'clearcomet-cloak-for-mcp' ) ),
	);
	?>
	<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Access rules', 'clearcomet-cloak-for-mcp' ); ?></h2></div><div class="inside">
		<?php foreach ( $rules as $rule => $text ) : ?>
			<div class="bp-optrow">
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts.
				echo blindpig_admin_toggle(
					blindpig_access( $rule ),
					$text[0],
					array(
						'act'  => 'access',
						'rule' => $rule,
					)
				);
				?>
				<div><b><?php echo esc_html( $text[0] ); ?></b><span class="bp-desc"><?php echo esc_html( $text[1] ); ?></span></div>
			</div>
		<?php endforeach; ?>
		<div class="bp-flow">
			<div><b><?php esc_html_e( '1. Secret key?', 'clearcomet-cloak-for-mcp' ); ?></b><?php esc_html_e( 'Valid X-Cloak-Key → through', 'clearcomet-cloak-for-mcp' ); ?></div>
			<div><b><?php esc_html_e( '2. Guest list?', 'clearcomet-cloak-for-mcp' ); ?></b><?php esc_html_e( 'Visitor IP in the list → through', 'clearcomet-cloak-for-mcp' ); ?></div>
			<div><b><?php esc_html_e( '3. Logged in?', 'clearcomet-cloak-for-mcp' ); ?></b><?php esc_html_e( 'wp-admin + nonce, per the rules above → through', 'clearcomet-cloak-for-mcp' ); ?></div>
			<div><b><?php esc_html_e( '4. Otherwise', 'clearcomet-cloak-for-mcp' ); ?></b><?php esc_html_e( 'WordPress’s own 404', 'clearcomet-cloak-for-mcp' ); ?></div>
		</div>
		<p class="bp-desc bp-mt"><?php esc_html_e( 'After the door, WordPress still checks the app password.', 'clearcomet-cloak-for-mcp' ); ?></p>
	</div></div>
	<?php
}

/**
 * Why.
 *
 * @param string $why Reason code.
 */
function blindpig_admin_why( $why ) {
	$map = array(
		'stranger'     => __( 'Stranger', 'clearcomet-cloak-for-mcp' ),
		'key'          => __( 'Secret key', 'clearcomet-cloak-for-mcp' ),
		'legacy_key'   => __( 'Secret key (old header)', 'clearcomet-cloak-for-mcp' ),
		'login'        => __( 'Logged in', 'clearcomet-cloak-for-mcp' ),
		'app_password' => __( 'App password', 'clearcomet-cloak-for-mcp' ),
	);
	if ( isset( $map[ $why ] ) ) {
		return $map[ $why ];
	}
	if ( 0 === strpos( $why, 'guest:' ) ) {
		/* translators: %s: guest name. */
		return sprintf( __( 'Guest: %s', 'clearcomet-cloak-for-mcp' ), substr( $why, 6 ) );
	}
	return $why;
}

/**
 * Part a log.
 *
 * @param array $rows Door rows.
 */
function blindpig_admin_part_a_log( array $rows ) {
	unset( $rows );
	$log     = get_option( 'blindpig_log', array() );
	$entries = ( is_array( $log ) && isset( $log['e'] ) && is_array( $log['e'] ) ) ? array_reverse( $log['e'] ) : array();
	$c24     = blindpig_log_24h();
	$c7      = array( 0, 0 );
	if ( is_array( $log ) && isset( $log['d'] ) && is_array( $log['d'] ) ) {
		foreach ( $log['d'] as $d => $c ) {
			if ( (string) $d >= gmdate( 'Ymd', time() - 6 * DAY_IN_SECONDS ) && is_array( $c ) ) {
				$c7[0] += (int) ( $c[0] ?? 0 );
				$c7[1] += (int) ( $c[1] ?? 0 );
			}
		}
	}
	?>
	<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Activity log', 'clearcomet-cloak-for-mcp' ); ?></h2>
		<div class="bp-hdr-r">
			<?php
			/* translators: 1: turned away (24h), 2: welcome (24h), 3: turned away (7 days), 4: welcome (7 days). */
			echo esc_html( sprintf( __( '24 hours: %1$s turned away, %2$s welcome · 7 days: %3$s turned away, %4$s welcome', 'clearcomet-cloak-for-mcp' ), number_format_i18n( $c24[0] ), number_format_i18n( $c24[1] ), number_format_i18n( $c7[0] ), number_format_i18n( $c7[1] ) ) );
			?>
			<button class="button button-small" type="button" data-act="log_clear" data-confirm="confirmClr"><?php esc_html_e( 'Clear log', 'clearcomet-cloak-for-mcp' ); ?></button></div></div>
	<div class="inside bp-flush">
		<?php if ( array() === $entries ) : ?>
			<p class="bp-pad bp-muted"><?php esc_html_e( 'Nothing yet. Visits to hidden doors will show up here.', 'clearcomet-cloak-for-mcp' ); ?></p>
		<?php else : ?>
			<table class="widefat striped bp-table"><thead><tr><th><?php esc_html_e( 'Time', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'IP', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Door', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Result', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Why', 'clearcomet-cloak-for-mcp' ); ?></th></tr></thead><tbody>
			<?php foreach ( $entries as $e ) : ?>
				<?php
				if ( ! is_array( $e ) || count( $e ) < 5 ) {
					continue;
				}
				?>
				<tr><td><?php echo esc_html( blindpig_admin_time( $e[0] ) ); ?></td><td><code><?php echo esc_html( (string) $e[1] ); ?></code></td><td><code><?php echo esc_html( (string) $e[2] ); ?></code></td>
					<td><?php echo 'blocked' === $e[3] ? '<span class="bp-pill bp-red">' . esc_html__( 'Turned away', 'clearcomet-cloak-for-mcp' ) . '</span>' : '<span class="bp-pill bp-green">' . esc_html__( 'Welcome', 'clearcomet-cloak-for-mcp' ) . '</span>'; ?></td>
					<td><?php echo esc_html( blindpig_admin_why( (string) $e[4] ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
		<p class="bp-desc bp-pad"><?php esc_html_e( 'Keeps the last 200 visits to hidden doors. The same address, door and result is recorded at most once a minute, so counts are visits, not raw requests. No headers or keys are ever recorded. Deleting the plugin deletes the log.', 'clearcomet-cloak-for-mcp' ); ?></p>
	</div></div>
	<?php
}

/**
 * Part a tools.
 *
 * @param array $rows Door rows.
 */
function blindpig_admin_part_a_tools( array $rows ) {
	unset( $rows );
	$consts = array(
		'DISABLED' => array( __( 'Emergency off switch: nothing is hidden', 'clearcomet-cloak-for-mcp' ), "define( 'CLOAK_DISABLED', true );" ),
		'KEY'      => array( __( 'A secret key (20+ characters) that always works', 'clearcomet-cloak-for-mcp' ), "define( 'CLOAK_KEY', 'your-long-random-key' );" ),
		'GUESTS'   => array( __( 'Extra guest addresses, as IPs or CIDRs', 'clearcomet-cloak-for-mcp' ), "define( 'CLOAK_GUESTS', array( '203.0.113.7', '198.51.100.0/24' ) );" ),
		'MODES'    => array( __( 'Door modes: open, unlisted or lights_out', 'clearcomet-cloak-for-mcp' ), "define( 'CLOAK_MODES', array( '/acme/v1' => 'lights_out' ) );" ),
	);
	?>
	<div class="bp-grid2">
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Tools', 'clearcomet-cloak-for-mcp' ); ?></h2></div><div class="inside">
			<p><button class="button" type="button" data-act="export"><?php esc_html_e( 'Export settings', 'clearcomet-cloak-for-mcp' ); ?></button> <span class="bp-desc"><?php esc_html_e( 'A JSON file of the choices made on this screen. Never includes any key.', 'clearcomet-cloak-for-mcp' ); ?></span></p>
			<p class="bp-mt"><label class="button" for="bp-import"><?php esc_html_e( 'Import settings', 'clearcomet-cloak-for-mcp' ); ?></label>
				<input type="file" id="bp-import" accept=".json,application/json" class="screen-reader-text"> <span class="bp-desc"><?php esc_html_e( 'Replaces this screen’s choices. Keys, wp-config.php settings and the on/off state are never changed.', 'clearcomet-cloak-for-mcp' ); ?></span></p>
		</div></div>
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Advanced: wp-config.php overrides', 'clearcomet-cloak-for-mcp' ); ?></h2></div><div class="inside">
			<p class="bp-desc"><?php esc_html_e( 'Optional. Add these lines to wp-config.php (above “That’s all, stop editing!”) to pin a setting in code. A setting pinned this way shows as locked here. They take effect once protection is on, except CLOAK_DISABLED, which always switches protection off. Values are never shown here.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<table class="widefat striped bp-table bp-mt"><thead><tr><th><?php esc_html_e( 'Setting', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Example', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'On this site', 'clearcomet-cloak-for-mcp' ); ?></th></tr></thead><tbody>
			<?php foreach ( $consts as $c => $text ) : ?>
				<?php $set_as = blindpig_const_name( $c ); ?>
				<tr><td><code><?php echo esc_html( 'CLOAK_' . $c ); ?></code><br><span class="bp-muted bp-small"><?php echo esc_html( $text[0] ); ?></span></td>
					<td><code class="bp-small"><?php echo esc_html( $text[1] ); ?></code></td>
					<td>
						<?php
						if ( '' === $set_as ) {
							echo '<span class="bp-muted">' . esc_html__( 'not set', 'clearcomet-cloak-for-mcp' ) . '</span>';
						} elseif ( 'CLOAK_' . $c === $set_as ) {
							echo '<b>' . esc_html__( 'set (locked)', 'clearcomet-cloak-for-mcp' ) . '</b>';
						} else {
							echo '<b>' . esc_html__( 'set under an older name (locked)', 'clearcomet-cloak-for-mcp' ) . '</b>';
						}
						?>
					</td></tr>
			<?php endforeach; ?>
			</tbody></table>
			<p class="bp-desc bp-mt">
				<?php
				/* translators: %s: version number. */
				echo esc_html( sprintf( __( 'Cloak %s', 'clearcomet-cloak-for-mcp' ), BLINDPIG_VERSION ) );
				?>
			</p>
		</div></div>
	</div>
	<?php
}
