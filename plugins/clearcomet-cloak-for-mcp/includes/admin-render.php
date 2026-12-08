<?php
/**
 * Cloak settings screen: re-renderable parts (Home body and the Advanced panels).
 *
 * @package Clearcomet_Cloak_For_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Time.
 *
 * @param int $t Unix time.
 */
function blindpig_admin_time( $t ) {
	return wp_date( 'M j, g:i A T', (int) $t );
}

/**
 * Lock icon.
 */
function blindpig_admin_lock_icon() {
	return '<svg class="bp-ico" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M5 9V7a5 5 0 0 1 10 0v2h1v9H4V9zm2 0h6V7a3 3 0 0 0-6 0z"/></svg>';
}

/**
 * Source badge: "Locked" (wp-config.php) or "Preset". Returns safe HTML.
 *
 * @param string $src Source: wpconfig or preset.
 */
function blindpig_admin_badge( $src ) {
	if ( 'wpconfig' === $src ) {
		return '<span class="bp-pill bp-amber bp-nodot" title="' . esc_attr__( 'Set in wp-config.php; change it there.', 'clearcomet-cloak-for-mcp' ) . '">' . blindpig_admin_lock_icon() . esc_html__( 'Locked: wp-config.php', 'clearcomet-cloak-for-mcp' ) . '</span>';
	}
	if ( 'preset' === $src ) {
		return '<span class="bp-pill bp-blue bp-nodot" title="' . esc_attr__( 'Added from a Cloak preset. You can switch it off or remove it.', 'clearcomet-cloak-for-mcp' ) . '">' . esc_html__( 'Preset', 'clearcomet-cloak-for-mcp' ) . '</span>';
	}
	return '';
}

/**
 * True when a preset id is already on the guest list (on or off).
 *
 * @param string $id Preset id.
 */
function blindpig_admin_has_preset( $id ) {
	foreach ( blindpig_guest_entries() as $g ) {
		if ( blindpig_preset_for( $g['cidr'] ) === $id ) {
			return true;
		}
	}
	return false;
}

/**
 * A toggle switch. Returns safe HTML.
 *
 * @param bool   $on       Checked.
 * @param string $label    Accessible label.
 * @param array  $data     data-* attributes.
 * @param bool   $disabled Disabled.
 */
function blindpig_admin_toggle( $on, $label, array $data, $disabled = false ) {
	$attrs = '';
	foreach ( $data as $k => $v ) {
		$attrs .= ' data-' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
	}
	return '<label class="bp-tog"><input type="checkbox"' . ( $on ? ' checked' : '' ) . ( $disabled ? ' disabled' : '' ) . $attrs
		. ' aria-label="' . esc_attr( $label ) . '"><span aria-hidden="true"></span></label>';
}

/**
 * Re-renderable parts of the screen, keyed by data-part id.
 */
function blindpig_admin_parts() {
	$rows  = blindpig_admin_door_rows();
	$parts = array();
	foreach ( array( 'home-body', 'a-doors', 'a-guests', 'a-key', 'a-access', 'a-log', 'a-tools' ) as $id ) {
		ob_start();
		call_user_func( 'blindpig_admin_part_' . str_replace( '-', '_', $id ), $rows );
		$parts[ $id ] = ob_get_clean();
	}
	return $parts;
}

/**
 * Part home body.
 *
 * @param array $rows Door rows.
 */
function blindpig_admin_part_home_body( array $rows ) {
	unset( $rows );
	$counts = blindpig_log_24h();
	?>
	<div class="bp-foot bp-foot-simple">
		<span>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: number of strangers turned away. */
					_n( 'Last 24 hours: <b>%s stranger turned away</b>', 'Last 24 hours: <b>%s strangers turned away</b>', (int) $counts[0], 'clearcomet-cloak-for-mcp' ),
					number_format_i18n( $counts[0] )
				),
				array( 'b' => array() )
			);
			?>
		</span>
		<a href="#advanced-doors"><?php esc_html_e( 'Advanced (optional) →', 'clearcomet-cloak-for-mcp' ); ?></a>
	</div>
	<?php
}

/**
 * Three-way mode control for a door. Returns safe HTML.
 *
 * @param array $row One door row.
 */
function blindpig_admin_seg( array $row ) {
	$labels = array(
		'open'       => __( 'Open', 'clearcomet-cloak-for-mcp' ),
		'unlisted'   => __( 'Unlisted', 'clearcomet-cloak-for-mcp' ),
		'lights_out' => __( 'Lights out', 'clearcomet-cloak-for-mcp' ),
	);
	/* translators: %s: door name. */
	$out = '<div class="bp-seg" role="group" aria-label="' . esc_attr( sprintf( __( 'Mode for %s', 'clearcomet-cloak-for-mcp' ), $row['name'] ) ) . '">';
	foreach ( $labels as $mode => $label ) {
		$on   = $row['mode'] === $mode;
		$cls  = $on ? 'bp-on' . ( 'lights_out' === $mode ? ' bp-lo' : '' ) : '';
		$out .= '<button type="button" class="' . esc_attr( $cls ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '"' . ( $row['locked'] ? ' disabled' : '' )
			. ' data-act="door_mode" data-prefix="' . esc_attr( $row['prefix'] ) . '" data-mode="' . esc_attr( $mode ) . '">' . esc_html( $label ) . '</button>';
	}
	return $out . '</div>';
}

/**
 * Door status.
 *
 * @param array $row One door row.
 */
function blindpig_admin_door_status( array $row ) {
	if ( ! $row['present'] ) {
		return '<span class="bp-pill bp-gray">' . esc_html__( 'Not on this site', 'clearcomet-cloak-for-mcp' ) . '</span>';
	}
	if ( blindpig_paused() || 'open' === $row['mode'] ) {
		return '<span class="bp-pill bp-amber">' . esc_html__( 'Visible to everyone', 'clearcomet-cloak-for-mcp' ) . '</span>';
	}
	if ( 'unlisted' === $row['mode'] ) {
		return '<span class="bp-pill bp-blue">' . esc_html__( 'Unlisted · still works', 'clearcomet-cloak-for-mcp' ) . '</span>';
	}
	return '<span class="bp-pill bp-green">' . esc_html__( '404 for strangers', 'clearcomet-cloak-for-mcp' ) . '</span>';
}

/**
 * Part a doors.
 *
 * @param array $rows Door rows.
 */
function blindpig_admin_part_a_doors( array $rows ) {
	?>
	<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Doors', 'clearcomet-cloak-for-mcp' ); ?></h2>
		<div class="bp-hdr-r">
			<?php
			/* translators: 1: number of doors, 2: time. */
			echo esc_html( sprintf( _n( 'Found %1$s door · scanned %2$s', 'Found %1$s doors · scanned %2$s', count( $rows ), 'clearcomet-cloak-for-mcp' ), number_format_i18n( count( $rows ) ), blindpig_admin_time( time() ) ) );
			?>
			<button class="button button-small" type="button" data-act="scan"><?php esc_html_e( 'Scan again', 'clearcomet-cloak-for-mcp' ); ?></button></div></div>
	<div class="inside bp-flush"><table class="widefat striped bp-table"><thead><tr>
		<th><?php esc_html_e( 'Friendly name', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Route', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Added by', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Mode', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Status', 'clearcomet-cloak-for-mcp' ); ?></th>
	</tr></thead><tbody>
	<?php foreach ( $rows as $row ) : ?>
		<?php
		$plain = array();
		foreach ( $row['routes'] as $r ) {
			if ( false === strpos( $r, '(' ) && blindpig_norm_route( $r ) !== $row['prefix'] ) {
				$plain[] = $r;
			}
		}
		?>
		<tr>
			<td><b><?php echo esc_html( $row['name'] ); ?></b><br><?php echo blindpig_admin_badge( $row['src'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts. ?>
				<?php if ( 'detected' === $row['src'] ) : ?>
					<span class="bp-pill bp-blue bp-nodot"><?php esc_html_e( 'New: found by scan', 'clearcomet-cloak-for-mcp' ); ?></span>
				<?php elseif ( 'settings' === $row['src'] ) : ?>
					<span class="bp-pill bp-gray bp-nodot"><?php esc_html_e( 'Added here', 'clearcomet-cloak-for-mcp' ); ?></span>
				<?php endif; ?>
			</td>
			<td><code><?php echo esc_html( $row['prefix'] ); ?></code>
				<?php if ( $plain ) : ?>
					<br><span class="bp-muted bp-small"><?php echo esc_html( implode( ', ', array_slice( $plain, 0, 3 ) ) ); ?></span>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( $row['by'] ); ?></td>
			<td><?php echo blindpig_admin_seg( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts. ?>
				<?php if ( $row['changed'] && ! $row['locked'] ) : ?>
					<br><button type="button" class="button-link bp-small" data-act="door_reset" data-prefix="<?php echo esc_attr( $row['prefix'] ); ?>"><?php esc_html_e( 'Back to default mode', 'clearcomet-cloak-for-mcp' ); ?></button>
				<?php elseif ( 'settings' === $row['src'] ) : ?>
					<br><button type="button" class="button-link button-link-delete bp-small" data-act="door_reset" data-prefix="<?php echo esc_attr( $row['prefix'] ); ?>"><?php esc_html_e( 'Remove door', 'clearcomet-cloak-for-mcp' ); ?></button>
				<?php endif; ?>
			</td>
			<td><?php echo blindpig_admin_door_status( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts. ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody></table>
	<div class="bp-addrow"><label class="screen-reader-text" for="bp-newdoor"><?php esc_html_e( 'Route prefix', 'clearcomet-cloak-for-mcp' ); ?></label>
		<input type="text" id="bp-newdoor" maxlength="100" placeholder="<?php esc_attr_e( 'Another route prefix, e.g. /acme/v1/mcp', 'clearcomet-cloak-for-mcp' ); ?>">
		<button class="button" type="button" data-act="door_add"><?php esc_html_e( 'Hide this route too', 'clearcomet-cloak-for-mcp' ); ?></button></div>
	</div></div>
	<div class="bp-grid2">
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'What the modes mean', 'clearcomet-cloak-for-mcp' ); ?></h2></div><div class="inside">
			<p><b><?php esc_html_e( 'Open', 'clearcomet-cloak-for-mcp' ); ?></b>: <?php esc_html_e( 'normal WordPress, listed in /wp-json.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<p><b><?php esc_html_e( 'Unlisted', 'clearcomet-cloak-for-mcp' ); ?></b>: <?php esc_html_e( 'works, but removed from the /wp-json index.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<p><b><?php esc_html_e( 'Lights out', 'clearcomet-cloak-for-mcp' ); ?></b> <?php esc_html_e( '(= “Hidden” on Home): WordPress’s own rest_no_route 404 for everyone except guests, the knock and logged-in admins. Covers ?rest_route=, letter case, slashes, OPTIONS and batch.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<p class="bp-desc"><?php esc_html_e( 'App passwords are still checked after the door. A default door can be changed here; “Back to default mode” undoes it.', 'clearcomet-cloak-for-mcp' ); ?></p>
		</div></div>
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Check from outside', 'clearcomet-cloak-for-mcp' ); ?></h2>
			<button class="button button-small" type="button" data-act="check" data-detail="1"><?php esc_html_e( 'Run check', 'clearcomet-cloak-for-mcp' ); ?></button></div><div class="inside">
			<div class="bp-checkout" data-results="adv"><p class="bp-desc"><?php esc_html_e( 'Runs the real decision rules for a stranger (203.0.113.9) and your key, then makes one real request to a hidden door from this server with no key, cookie or password.', 'clearcomet-cloak-for-mcp' ); ?></p></div>
		</div></div>
	</div>
	<?php
}

/**
 * Part a guests.
 *
 * @param array $rows Door rows.
 */
function blindpig_admin_part_a_guests( array $rows ) {
	unset( $rows );
	$entries = blindpig_guest_entries();
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- shown escaped only.
	$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$cfh    = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? (string) $_SERVER['HTTP_CF_CONNECTING_IP'] : '';
	// phpcs:enable
	$via_cf = blindpig_ip_in_list( $remote, blindpig_cf_ranges() );
	$cfinfo = blindpig_cf_ranges_info();
	$client = blindpig_client_ip();
	$mine   = blindpig_admin_simulate( $client );
	?>
	<div class="bp-grid2">
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Guest list', 'clearcomet-cloak-for-mcp' ); ?></h2></div><div class="inside bp-flush">
			<table class="widefat striped bp-table"><thead><tr><th><?php esc_html_e( 'IP or CIDR', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Label', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'Source', 'clearcomet-cloak-for-mcp' ); ?></th><th><?php esc_html_e( 'On', 'clearcomet-cloak-for-mcp' ); ?></th><th></th></tr></thead><tbody>
			<?php foreach ( $entries as $g ) : ?>
				<tr>
					<td><code><?php echo esc_html( $g['cidr'] ); ?></code></td>
					<td><?php echo esc_html( '' !== $g['label'] ? $g['label'] : '—' ); ?></td>
					<td>
						<?php
						if ( 'settings' !== $g['src'] ) {
							echo blindpig_admin_badge( $g['src'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts.
						} elseif ( '' !== $g['preset'] ) {
							echo blindpig_admin_badge( 'preset' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts.
						} elseif ( ! empty( $g['added'] ) ) {
							/* translators: %s: date added. */
							echo esc_html( sprintf( __( 'Added %s', 'clearcomet-cloak-for-mcp' ), wp_date( 'M j, Y', $g['added'] ) ) );
						} else {
							esc_html_e( 'Added here', 'clearcomet-cloak-for-mcp' );
						}
						?>
					</td>
					<td>
						<?php
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe HTML from escaped parts.
						echo blindpig_admin_toggle(
							$g['on'],
							/* translators: %s: address. */
							sprintf( __( 'Guest %s on', 'clearcomet-cloak-for-mcp' ), $g['cidr'] ),
							array(
								'act'  => 'guest_toggle',
								'cidr' => $g['cidr'],
							),
							$g['locked']
						);
						?>
					</td>
					<td><?php if ( 'settings' === $g['src'] ) : ?>
						<button type="button" class="button-link button-link-delete" data-act="guest_remove" data-confirm="confirmRm" data-cidr="<?php echo esc_attr( $g['cidr'] ); ?>"><?php esc_html_e( 'Remove', 'clearcomet-cloak-for-mcp' ); ?></button>
					<?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>
			<div class="bp-addrow">
				<label class="screen-reader-text" for="bp-gcidr"><?php esc_html_e( 'IP or CIDR', 'clearcomet-cloak-for-mcp' ); ?></label>
				<input type="text" id="bp-gcidr" maxlength="50" placeholder="<?php esc_attr_e( 'IPv4/IPv6 or CIDR', 'clearcomet-cloak-for-mcp' ); ?>">
				<label class="screen-reader-text" for="bp-glabel"><?php esc_html_e( 'Label', 'clearcomet-cloak-for-mcp' ); ?></label>
				<input type="text" id="bp-glabel" maxlength="60" placeholder="<?php esc_attr_e( 'Label', 'clearcomet-cloak-for-mcp' ); ?>">
				<button class="button button-primary" type="button" data-act="guest_add_adv"><?php esc_html_e( 'Add guest', 'clearcomet-cloak-for-mcp' ); ?></button>
			</div>
			<?php
			$preset_row = blindpig_presets()['claude'];
			$have_keys  = array();
			foreach ( $entries as $guest_row ) {
				$have_keys[ blindpig_guest_key( $guest_row['cidr'] ) ] = true;
			}
			$preset_missing = array();
			foreach ( $preset_row['cidrs'] as $preset_cidr ) {
				if ( ! isset( $have_keys[ blindpig_guest_key( $preset_cidr ) ] ) ) {
					$preset_missing[] = $preset_cidr;
				}
			}
			if ( $preset_missing ) :
				?>
				<p class="bp-pad">
					<button class="button" type="button" data-act="preset_add" data-preset="claude"><?php echo esc_html( sprintf( /* translators: %s: preset label, Anthropic outbound. */ __( 'Add %s', 'clearcomet-cloak-for-mcp' ), $preset_row['label'] ) ); ?></button>
					<span class="bp-desc"><?php echo esc_html( implode( ', ', $preset_row['cidrs'] ) ); ?> <?php esc_html_e( 'Off until you add it.', 'clearcomet-cloak-for-mcp' ); ?></span>
				</p>
			<?php endif; ?>
			<p class="bp-desc bp-pad"><?php esc_html_e( 'To let an app in, add the address range it publishes, or give it your secret key. Every entry can be switched off or removed. Entries set in wp-config.php are locked.', 'clearcomet-cloak-for-mcp' ); ?></p>
		</div></div>
		<div class="postbox"><div class="postbox-header"><h2><?php esc_html_e( 'Cloudflare', 'clearcomet-cloak-for-mcp' ); ?></h2>
			<?php if ( $via_cf ) : ?>
				<span class="bp-pill bp-green"><?php esc_html_e( 'Detected', 'clearcomet-cloak-for-mcp' ); ?></span>
			<?php else : ?>
				<span class="bp-pill bp-gray"><?php esc_html_e( 'Not detected on this visit', 'clearcomet-cloak-for-mcp' ); ?></span>
			<?php endif; ?>
		</div><div class="inside">
			<p><?php esc_html_e( 'Cloak trusts CF-Connecting-IP only when REMOTE_ADDR is inside Cloudflare’s published ranges. X-Forwarded-For is never used. This is always on.', 'clearcomet-cloak-for-mcp' ); ?></p>
			<dl class="bp-kv">
				<dt>REMOTE_ADDR</dt><dd><code><?php echo esc_html( '' !== $remote ? $remote : '—' ); ?></code> <?php echo $via_cf ? esc_html__( '(a Cloudflare edge)', 'clearcomet-cloak-for-mcp' ) : esc_html__( '(not Cloudflare)', 'clearcomet-cloak-for-mcp' ); ?></dd>
				<dt>CF-Connecting-IP</dt><dd>
					<?php
					if ( '' === $cfh ) {
						esc_html_e( 'not sent', 'clearcomet-cloak-for-mcp' );
					} else {
						echo '<code>' . esc_html( $cfh ) . '</code> ' . ( $via_cf ? esc_html__( 'trusted', 'clearcomet-cloak-for-mcp' ) : esc_html__( 'ignored (not from Cloudflare)', 'clearcomet-cloak-for-mcp' ) );
					}
					?>
				</dd>
				<dt><?php esc_html_e( 'Your visitor IP', 'clearcomet-cloak-for-mcp' ); ?></dt><dd><code class="bp-bigip"><?php echo esc_html( $client ); ?></code></dd>
				<dt><?php esc_html_e( 'On the guest list?', 'clearcomet-cloak-for-mcp' ); ?></dt><dd><?php echo '' !== $mine ? esc_html__( 'Yes', 'clearcomet-cloak-for-mcp' ) : esc_html__( 'No (a logged-in browser with the REST nonce still gets in)', 'clearcomet-cloak-for-mcp' ); ?></dd>
				<dt><?php esc_html_e( 'Cloudflare list', 'clearcomet-cloak-for-mcp' ); ?></dt><dd>
					<?php
					echo esc_html(
						'cloudflare' === $cfinfo['source']
							/* translators: 1: number of ranges, 2: date fetched. */
							? sprintf( __( '%1$s ranges, updated from Cloudflare on %2$s', 'clearcomet-cloak-for-mcp' ), number_format_i18n( count( $cfinfo['ranges'] ) ), blindpig_admin_time( $cfinfo['fetched'] ) )
							/* translators: %s: number of ranges. */
							: sprintf( __( '%s ranges, the list that came with the plugin (checked 2026-10-06)', 'clearcomet-cloak-for-mcp' ), number_format_i18n( count( $cfinfo['ranges'] ) ) )
					);
					?>
				</dd>
			</dl>
			<p class="bp-mt"><button class="button" type="button" data-act="ranges_refresh"><?php esc_html_e( 'Refresh from Cloudflare', 'clearcomet-cloak-for-mcp' ); ?></button>
				<?php if ( 'cloudflare' === $cfinfo['source'] ) : ?>
					<button class="button-link" type="button" data-act="ranges_reset" data-confirm="confirmRng"><?php esc_html_e( 'Use the bundled list', 'clearcomet-cloak-for-mcp' ); ?></button>
				<?php endif; ?>
			</p>
			<p class="bp-desc bp-mt"><?php esc_html_e( 'Refresh downloads Cloudflare’s official public list (from Cloudflare’s API, no account needed) over a checked HTTPS connection. If anything looks wrong, the current list is kept. Developers can also change the list with the cloak_cf_ranges filter.', 'clearcomet-cloak-for-mcp' ); ?></p>
		</div></div>
	</div>
	<?php
}
