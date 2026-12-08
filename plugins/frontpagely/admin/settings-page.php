<?php
/**
 * Settings screen markup. Rendered by FRONTPAGELY_Settings::render_settings_page(), which
 * supplies: $opt (options blob), $seo_plugin, $site_origin, $fresh_key, $test,
 * $last_seen, $metrics_status.
 *
 * Layout: connection first (one Connect to Frontpagely button, or the business
 * it is connected to with both checks; the two-step by-hand checklist folds
 * under "Connect by hand instead"), then what Frontpagely does on the site, then what it may apply, then
 * the log of changes it made (with Revert).
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var array $opt */
/** @var string|null $seo_plugin */
/** @var string $site_origin */
/** @var string|false $fresh_key */
/** @var array|false $test */
/** @var int $last_seen */
/** @var array|null $metrics_status */

$frontpagely_current = 'settings';
$frontpagely_title   = __( 'Connect & settings', 'frontpagely' );

$frontpagely_features    = isset( $opt['features'] ) ? $opt['features'] : array();
$frontpagely_apply_kinds = isset( $opt['apply_kinds'] ) ? $opt['apply_kinds'] : array();
$frontpagely_entries     = FRONTPAGELY_Remediation::entries( 25 );
$frontpagely_has_key     = '' !== (string) ( $opt['site_key_hash'] ?? '' );
$frontpagely_conn_url    = FRONTPAGELY_Settings::app_url();
$frontpagely_newtab      = '<span class="fp-sr-only"> ' . esc_html__( '(opens in a new tab)', 'frontpagely' ) . '</span>';
$frontpagely_seo_name    = 'yoast' === $seo_plugin ? 'Yoast SEO' : ( 'rankmath' === $seo_plugin ? 'Rank Math' : '' );

// Step 1 — site key (made here, pasted into Frontpagely).
if ( $frontpagely_has_key && $last_seen > 0 ) {
	$frontpagely_s1 = array( 'is-ok', __( 'Connected', 'frontpagely' ), true );
} elseif ( $frontpagely_has_key ) {
	$frontpagely_s1 = array( 'is-warn', __( 'Waiting for Frontpagely', 'frontpagely' ), false );
} else {
	$frontpagely_s1 = array( '', __( 'Not started', 'frontpagely' ), false );
}

// Step 2 — plugin key + entity id (made in Frontpagely, pasted here).
$frontpagely_has_metrics = '' !== (string) ( $opt['metrics_key'] ?? '' ) && '' !== (string) ( $opt['entity_id'] ?? '' );
if ( $frontpagely_has_metrics && is_array( $metrics_status ) && ! empty( $metrics_status['ok'] ) ) {
	$frontpagely_s2 = array( 'is-ok', __( 'Working', 'frontpagely' ), true );
} elseif ( $frontpagely_has_metrics && is_array( $metrics_status ) ) {
	$frontpagely_s2 = array( 'is-bad', __( 'Not working', 'frontpagely' ), false );
} elseif ( $frontpagely_has_metrics ) {
	$frontpagely_s2 = array( 'is-warn', __( 'Saved, not checked yet', 'frontpagely' ), false );
} elseif ( '' !== (string) ( $opt['metrics_key'] ?? '' ) || '' !== (string) ( $opt['entity_id'] ?? '' ) ) {
	$frontpagely_s2 = array( 'is-warn', __( 'Half done', 'frontpagely' ), false );
} else {
	$frontpagely_s2 = array( '', __( 'Not started', 'frontpagely' ), false );
}

// Connected through the one-click flow (business name known, both keys set).
$frontpagely_one_click = '' !== (string) ( $opt['connected_name'] ?? '' ) && $frontpagely_has_key && $frontpagely_has_metrics;

$frontpagely_done = (int) $frontpagely_s1[2] + (int) $frontpagely_s2[2];
if ( 2 === $frontpagely_done ) {
	$frontpagely_overall = array( 'is-ok', __( 'Fully connected', 'frontpagely' ) );
} elseif ( 0 === $frontpagely_done ) {
	$frontpagely_overall = array( '', __( 'Not connected', 'frontpagely' ) );
} else {
	/* translators: %d: steps completed (0-2). */
	$frontpagely_overall = array( $frontpagely_done ? 'is-warn' : '', sprintf( __( '%d of 2 steps done', 'frontpagely' ), $frontpagely_done ) );
}

// Notes on features that defer to an active Yoast SEO / Rank Math.
$frontpagely_note_sitemap = '';
$frontpagely_note_meta    = '';
$frontpagely_note_schema  = '';
$frontpagely_note_fields  = '';
if ( '' !== $frontpagely_seo_name ) {
	/* translators: %s: SEO plugin name. */
	$frontpagely_note_sitemap = sprintf( __( 'Uses the %s sitemap; it does not make a second one.', 'frontpagely' ), $frontpagely_seo_name );
	/* translators: %s: SEO plugin name. */
	$frontpagely_note_meta = sprintf( __( 'Paused while %s is active: it prints these tags instead.', 'frontpagely' ), $frontpagely_seo_name );
	/* translators: %s: SEO plugin name. */
	$frontpagely_note_schema = sprintf( __( 'Skipped on any page where %s already outputs the same schema type.', 'frontpagely' ), $frontpagely_seo_name );
	/* translators: %s: SEO plugin name. */
	$frontpagely_note_fields = sprintf( __( 'Written into the %s fields for the page.', 'frontpagely' ), $frontpagely_seo_name );
}

$frontpagely_kind_names = array(
	'meta'      => __( 'Title and description', 'frontpagely' ),
	'canonical' => __( 'Canonical URL', 'frontpagely' ),
	'schema'    => __( 'Schema', 'frontpagely' ),
	'redirect'  => __( 'Redirect', 'frontpagely' ),
	'alt'       => __( 'Image alt text', 'frontpagely' ),
	'llms'      => __( 'llms.txt', 'frontpagely' ),
	'sitemap'   => __( 'Sitemap', 'frontpagely' ),
	'robots'    => __( 'robots.txt', 'frontpagely' ),
);

/**
 * One labelled switch row. The whole text is the label, so a click or tap on
 * the sentence toggles it, and screen readers announce it as a switch.
 *
 * @param string $name    Input name.
 * @param bool   $checked Current value.
 * @param string $title   Short name.
 * @param string $desc    One plain sentence on what it changes on the site.
 * @param string $note    Optional caveat (e.g. defers to Yoast).
 * @param string $extra   Extra row class.
 */
$frontpagely_switch = static function ( $name, $checked, $title, $desc, $note = '', $extra = '' ) {
	$id = 'frontpagely_' . $name;
	?>
	<div class="fp-switch-row <?php echo esc_attr( $extra ); ?>">
		<label class="fp-switch-text" for="<?php echo esc_attr( $id ); ?>">
			<b><?php echo esc_html( $title ); ?></b>
			<span id="<?php echo esc_attr( $id . '_desc' ); ?>"><?php echo esc_html( $desc ); ?></span>
			<?php if ( '' !== $note ) : ?>
				<em><?php echo esc_html( $note ); ?></em>
			<?php endif; ?>
		</label>
		<input type="checkbox" class="fp-switch" role="switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" aria-describedby="<?php echo esc_attr( $id . '_desc' ); ?>" <?php checked( $checked ); ?> />
	</div>
	<?php
};
?>
<div class="wrap fp-admin">
	<?php require FRONTPAGELY_PLUGIN_DIR . 'admin/header.php'; ?>

	<!-- ============================================================ Connect -->
	<section class="fp-card" id="fp-connect" aria-labelledby="fp-connect-title">
		<div class="fp-card-head">
			<div>
				<h2 id="fp-connect-title"><?php esc_html_e( 'Connect this site to Frontpagely', 'frontpagely' ); ?></h2>
				<p class="fp-card-sub"><?php esc_html_e( 'One click: approve this site in Frontpagely and come back connected. Frontpagely can then publish and apply the fixes you allow, and this dashboard shows your SeenRate.', 'frontpagely' ); ?></p>
			</div>
			<span class="fp-pill <?php echo esc_attr( $frontpagely_overall[0] ); ?>"><?php echo esc_html( $frontpagely_overall[1] ); ?></span>
		</div>

		<?php if ( $frontpagely_one_click ) : ?>
			<div class="fp-connected" role="status">
				<p class="fp-connected-name">
					<?php
					/* translators: %s: business name in Frontpagely. */
					printf( esc_html__( 'Connected to %s', 'frontpagely' ), '<strong>' . esc_html( (string) $opt['connected_name'] ) . '</strong>' );
					?>
				</p>
				<ul class="fp-checks">
					<li class="<?php echo esc_attr( $frontpagely_s1[0] ); ?>"><span class="fp-pill <?php echo esc_attr( $frontpagely_s1[0] ); ?>"><?php echo esc_html( $frontpagely_s1[1] ); ?></span> <?php esc_html_e( 'Frontpagely can publish and apply fixes here', 'frontpagely' ); ?></li>
					<li class="<?php echo esc_attr( $frontpagely_s2[0] ); ?>"><span class="fp-pill <?php echo esc_attr( $frontpagely_s2[0] ); ?>"><?php echo esc_html( $frontpagely_s2[1] ); ?></span> <?php esc_html_e( 'This dashboard can read your SeenRate', 'frontpagely' ); ?></li>
				</ul>
			</div>
		<?php endif; ?>

		<div class="fp-actions fp-connect-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'frontpagely_start_connect' ); ?>
				<input type="hidden" name="action" value="frontpagely_start_connect" />
				<button type="submit" class="button <?php echo $frontpagely_one_click ? '' : 'button-primary button-hero'; ?>">
					<?php echo $frontpagely_one_click ? esc_html__( 'Reconnect', 'frontpagely' ) : esc_html__( 'Connect to Frontpagely', 'frontpagely' ); ?>
				</button>
			</form>
			<?php if ( $frontpagely_has_key || $frontpagely_has_metrics ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-fp-confirm="<?php esc_attr_e( 'Disconnect this site from Frontpagely? It can no longer publish articles or apply fixes here, and the SeenRate panel stops reading. Your posts, settings and the change log stay. You can connect again any time.', 'frontpagely' ); ?>">
					<?php wp_nonce_field( 'frontpagely_disconnect' ); ?>
					<input type="hidden" name="action" value="frontpagely_disconnect" />
					<button type="submit" class="button fp-button-danger"><?php esc_html_e( 'Disconnect', 'frontpagely' ); ?></button>
				</form>
			<?php endif; ?>
			<span class="fp-help">
				<?php
				if ( $frontpagely_one_click ) {
					esc_html_e( 'Reconnect to pick another business or replace both keys. Disconnect removes both keys here and tells Frontpagely to stop publishing to this site.', 'frontpagely' );
				} elseif ( $frontpagely_has_key || $frontpagely_has_metrics ) {
					esc_html_e( 'Connect to finish the link in one click, or Disconnect to clear the keys saved here.', 'frontpagely' );
				} else {
					esc_html_e( 'Opens Frontpagely. Sign in, pick your business and press Approve; you come back here connected. No keys to copy.', 'frontpagely' );
				}
				?>
			</span>
		</div>

		<details class="fp-more fp-manual"<?php echo ( ! $frontpagely_one_click && ( $frontpagely_has_key || '' !== (string) ( $opt['metrics_key'] ?? '' ) ) ) ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Connect by hand instead', 'frontpagely' ); ?></summary>
		<ol class="fp-steps">
			<!-- Step 1: site key -->
			<li class="fp-step <?php echo $frontpagely_s1[2] ? 'is-done' : ''; ?>" aria-labelledby="fp-s1-title">
				<span class="fp-step-num" aria-hidden="true"><?php echo $frontpagely_s1[2] ? '&#10003;' : '1'; ?></span>
				<div>
					<div class="fp-step-head">
						<h3 class="fp-step-title" id="fp-s1-title"><?php esc_html_e( 'Site key', 'frontpagely' ); ?></h3>
						<span class="fp-pill <?php echo esc_attr( $frontpagely_s1[0] ); ?>">
							<span class="fp-sr-only"><?php esc_html_e( 'Status:', 'frontpagely' ); ?></span>
							<?php echo esc_html( $frontpagely_s1[1] ); ?>
						</span>
					</div>
					<p class="fp-flow"><?php esc_html_e( 'Made', 'frontpagely' ); ?> <b><?php esc_html_e( 'here', 'frontpagely' ); ?></b> <span aria-hidden="true">&rarr;</span> <?php esc_html_e( 'pasted into', 'frontpagely' ); ?> <b><?php esc_html_e( 'Frontpagely > Connections', 'frontpagely' ); ?></b> <?php esc_html_e( '(WordPress site > Connect by hand instead)', 'frontpagely' ); ?></p>

					<div class="fp-row">
						<span class="fp-row-label"><?php esc_html_e( 'Site URL', 'frontpagely' ); ?></span>
						<code class="fp-code" id="fp-site-url"><?php echo esc_html( $site_origin ); ?></code>
						<button type="button" class="button button-small" data-fp-copy="fp-site-url" aria-label="<?php esc_attr_e( 'Copy site URL', 'frontpagely' ); ?>"><?php esc_html_e( 'Copy', 'frontpagely' ); ?></button>
					</div>

					<?php if ( false !== $fresh_key ) : ?>
						<div class="fp-secret" role="status">
							<p><strong><?php esc_html_e( 'Your new site key. Copy it now.', 'frontpagely' ); ?></strong></p>
							<code class="fp-code" id="fp-fresh-key"><?php echo esc_html( $fresh_key ); ?></code>
							<div class="fp-row">
								<button type="button" class="button button-primary" data-fp-copy="fp-fresh-key"><?php esc_html_e( 'Copy site key', 'frontpagely' ); ?></button>
								<a class="button fp-ext" href="<?php echo esc_url( $frontpagely_conn_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Paste it in Frontpagely > Connections', 'frontpagely' ); ?><?php echo $frontpagely_newtab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a>
							</div>
							<p class="fp-help"><?php esc_html_e( 'It is shown only on this page view. Once you reload or leave, it cannot be shown again: this site keeps only a fingerprint of it. If you lose it, make a new key (the old one then stops working).', 'frontpagely' ); ?></p>
						</div>
					<?php elseif ( $frontpagely_has_key ) : ?>
						<div class="fp-row">
							<span class="fp-row-label"><?php esc_html_e( 'Site key', 'frontpagely' ); ?></span>
							<code class="fp-code">&bull;&bull;&bull;&bull;&bull;&bull;<?php echo esc_html( (string) ( $opt['site_key_last4'] ?? '' ) ); ?></code>
							<span class="fp-help">
								<?php
								$frontpagely_set_at = (int) ( $opt['site_key_set_at'] ?? 0 );
								if ( $frontpagely_set_at ) {
									printf(
										/* translators: %s: "2 days ago". */
										esc_html__( 'made %s', 'frontpagely' ),
										esc_html( FRONTPAGELY_Settings::ago( $frontpagely_set_at ) )
									);
								}
								?>
							</span>
						</div>
					<?php endif; ?>

					<p class="fp-help">
						<?php
						if ( $frontpagely_has_key && $last_seen > 0 ) {
							printf(
								/* translators: %s: "5 mins ago". */
								esc_html__( 'Frontpagely last used this key %s. It can publish and apply approved fixes here.', 'frontpagely' ),
								esc_html( FRONTPAGELY_Settings::ago( $last_seen ) )
							);
						} elseif ( $frontpagely_has_key ) {
							esc_html_e( 'Frontpagely has not used this key yet. In Frontpagely, open Connections, then WordPress site > Connect by hand instead, paste the site URL and the key, and connect. This turns green within a minute.', 'frontpagely' );
						} else {
							esc_html_e( 'Make a site key, then paste it with the site URL into Frontpagely > Connections.', 'frontpagely' );
						}
						?>
					</p>

					<div class="fp-actions">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo $frontpagely_has_key ? ' data-fp-confirm="' . esc_attr__( 'Make a new site key? The current key stops working right away, so you will need to paste the new one into Frontpagely.', 'frontpagely' ) . '"' : ''; ?>>
							<?php wp_nonce_field( 'frontpagely_generate_key' ); ?>
							<input type="hidden" name="action" value="frontpagely_generate_key" />
							<button type="submit" class="button <?php echo $frontpagely_has_key ? '' : 'button-primary'; ?>">
								<?php echo $frontpagely_has_key ? esc_html__( 'Make a new site key', 'frontpagely' ) : esc_html__( 'Make a site key', 'frontpagely' ); ?>
							</button>
						</form>
						<?php if ( false === $fresh_key ) : ?>
							<a class="button fp-ext" href="<?php echo esc_url( $frontpagely_conn_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Frontpagely > Connections', 'frontpagely' ); ?><?php echo $frontpagely_newtab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a>
						<?php endif; ?>
					</div>
				</div>
			</li>

			<!-- Step 2: plugin key + entity id -->
			<li class="fp-step <?php echo $frontpagely_s2[2] ? 'is-done' : ''; ?>" aria-labelledby="fp-s2-title">
				<span class="fp-step-num" aria-hidden="true"><?php echo $frontpagely_s2[2] ? '&#10003;' : '2'; ?></span>
				<div>
					<div class="fp-step-head">
						<h3 class="fp-step-title" id="fp-s2-title"><?php esc_html_e( 'Plugin key and tracked entity id', 'frontpagely' ); ?></h3>
						<span class="fp-pill <?php echo esc_attr( $frontpagely_s2[0] ); ?>">
							<span class="fp-sr-only"><?php esc_html_e( 'Status:', 'frontpagely' ); ?></span>
							<?php echo esc_html( $frontpagely_s2[1] ); ?>
						</span>
					</div>
					<p class="fp-flow"><?php esc_html_e( 'Made in', 'frontpagely' ); ?> <b><?php esc_html_e( 'Frontpagely > Connections', 'frontpagely' ); ?></b> <?php esc_html_e( '(WordPress plugin key card)', 'frontpagely' ); ?> <span aria-hidden="true">&rarr;</span> <?php esc_html_e( 'pasted', 'frontpagely' ); ?> <b><?php esc_html_e( 'here', 'frontpagely' ); ?></b></p>

					<?php if ( is_array( $metrics_status ) ) : ?>
						<p class="fp-help">
							<?php
							if ( ! empty( $metrics_status['ok'] ) ) {
								printf(
									/* translators: %s: "5 mins ago". */
									esc_html__( 'Last read your SeenRate %s.', 'frontpagely' ),
									esc_html( FRONTPAGELY_Settings::ago( (int) $metrics_status['at'] ) )
								);
							} else {
								echo esc_html( (string) $metrics_status['detail'] );
							}
							?>
						</p>
					<?php endif; ?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'frontpagely_save_settings' ); ?>
						<input type="hidden" name="action" value="frontpagely_save_settings" />
						<input type="hidden" name="frontpagely_section" value="connection" />

						<div class="fp-field">
							<label for="frontpagely_entity_id"><?php esc_html_e( 'Tracked entity id', 'frontpagely' ); ?></label>
							<input type="text" id="frontpagely_entity_id" name="entity_id" class="regular-text code" autocomplete="off" spellcheck="false" value="<?php echo esc_attr( (string) ( $opt['entity_id'] ?? '' ) ); ?>" aria-describedby="frontpagely_entity_id_help" />
							<span class="fp-help" id="frontpagely_entity_id_help"><?php esc_html_e( 'Shown next to "Tracked entity id" on the WordPress plugin key card, with a Copy button.', 'frontpagely' ); ?></span>
						</div>

						<div class="fp-field">
							<label for="frontpagely_metrics_key"><?php esc_html_e( 'Plugin key', 'frontpagely' ); ?></label>
							<input type="text" id="frontpagely_metrics_key" name="metrics_key" class="regular-text code" autocomplete="off" spellcheck="false" placeholder="frontpagely_live_pk_…"
								value="<?php echo esc_attr( '' !== (string) ( $opt['metrics_key'] ?? '' ) ? FRONTPAGELY_Settings::mask_key( $opt['metrics_key'] ) : '' ); ?>" aria-describedby="frontpagely_metrics_key_help" />
							<span class="fp-help" id="frontpagely_metrics_key_help"><?php esc_html_e( 'Looks like frontpagely_live_pk_…. It can only read this business’s scores. A saved key shows as dots; leave them to keep it, or paste a new key to replace it.', 'frontpagely' ); ?></span>
						</div>

						<details class="fp-more">
							<summary><?php esc_html_e( 'Advanced: Frontpagely addresses', 'frontpagely' ); ?></summary>
							<div class="fp-field">
								<label for="frontpagely_metrics_api_base"><?php esc_html_e( 'API address', 'frontpagely' ); ?></label>
								<input type="url" id="frontpagely_metrics_api_base" name="metrics_api_base" class="regular-text code" value="<?php echo esc_attr( (string) ( $opt['metrics_api_base'] ?? '' ) ); ?>" />
							</div>
							<div class="fp-field">
								<label for="frontpagely_app_base"><?php esc_html_e( 'App address (for links)', 'frontpagely' ); ?></label>
								<input type="url" id="frontpagely_app_base" name="app_base" class="regular-text code" value="<?php echo esc_attr( (string) ( $opt['app_base'] ?? '' ) ); ?>" />
							</div>
							<p class="fp-help"><?php esc_html_e( 'Leave these as they are unless Frontpagely support asks you to change them.', 'frontpagely' ); ?></p>
						</details>

						<div class="fp-actions">
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Save and check', 'frontpagely' ); ?></button>
							<a class="button fp-ext" href="<?php echo esc_url( $frontpagely_conn_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get them in Frontpagely > Connections', 'frontpagely' ); ?><?php echo $frontpagely_newtab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a>
						</div>
					</form>
				</div>
			</li>
		</ol>
		</details>

		<div class="fp-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'frontpagely_test_connection' ); ?>
				<input type="hidden" name="action" value="frontpagely_test_connection" />
				<button type="submit" class="button"><?php esc_html_e( 'Test connection', 'frontpagely' ); ?></button>
			</form>
			<span class="fp-help"><?php esc_html_e( 'Checks both directions and explains anything that is off.', 'frontpagely' ); ?></span>
		</div>

		<?php if ( is_array( $test ) ) : ?>
			<?php
			$frontpagely_a_ok = ! empty( $test['adapter']['ok'] );
			$frontpagely_m    = isset( $test['metrics'] ) && is_array( $test['metrics'] ) ? $test['metrics'] : array();
			$frontpagely_m_ok = ! empty( $frontpagely_m['ok'] );
			$frontpagely_m_cf = ! empty( $frontpagely_m['configured'] );
			?>
			<ul class="fp-results" role="status" aria-label="<?php esc_attr_e( 'Connection test results', 'frontpagely' ); ?>">
				<li class="<?php echo $frontpagely_a_ok ? 'is-ok' : 'is-bad'; ?>">
					<span class="fp-ico" aria-hidden="true"><?php echo $frontpagely_a_ok ? '&#10003;' : '!'; ?></span>
					<div>
						<strong><?php echo $frontpagely_a_ok ? esc_html__( 'Frontpagely can reach this site', 'frontpagely' ) : esc_html__( 'Frontpagely may not be able to reach this site', 'frontpagely' ); ?></strong>
						<?php echo esc_html( (string) ( $test['adapter']['detail'] ?? '' ) ); ?>
						<?php if ( $frontpagely_a_ok && $frontpagely_has_key && 0 === $last_seen ) : ?>
							<?php esc_html_e( 'Frontpagely has not called it with your site key yet, so finish step 1 in Frontpagely.', 'frontpagely' ); ?>
						<?php endif; ?>
					</div>
				</li>
				<li class="<?php echo $frontpagely_m_ok ? 'is-ok' : ( $frontpagely_m_cf ? 'is-bad' : 'is-warn' ); ?>">
					<span class="fp-ico" aria-hidden="true"><?php echo $frontpagely_m_ok ? '&#10003;' : '!'; ?></span>
					<div>
						<strong><?php echo $frontpagely_m_ok ? esc_html__( 'SeenRate is coming through', 'frontpagely' ) : esc_html__( 'SeenRate is not coming through yet', 'frontpagely' ); ?></strong>
						<?php echo esc_html( (string) ( $frontpagely_m['detail'] ?? '' ) ); ?>
					</div>
				</li>
			</ul>
		<?php endif; ?>
	</section>

	<!-- ======================================================= Features form -->
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="fp-features">
		<?php wp_nonce_field( 'frontpagely_save_settings' ); ?>
		<input type="hidden" name="action" value="frontpagely_save_settings" />
		<input type="hidden" name="frontpagely_section" value="site" />

		<section class="fp-card" aria-labelledby="fp-features-title">
			<div class="fp-card-head">
				<div>
					<h2 id="fp-features-title"><?php esc_html_e( 'What Frontpagely does on this site', 'frontpagely' ); ?></h2>
					<p class="fp-card-sub"><?php esc_html_e( 'Everything starts off. Turn on only what you want; switching something off stops it right away.', 'frontpagely' ); ?></p>
				</div>
				<?php if ( '' !== $frontpagely_seo_name ) : ?>
					<span class="fp-pill is-plain">
						<?php
						/* translators: %s: SEO plugin name. */
						printf( esc_html__( '%s detected', 'frontpagely' ), esc_html( $frontpagely_seo_name ) );
						?>
					</span>
				<?php endif; ?>
			</div>

			<fieldset class="fp-group">
				<legend><?php esc_html_e( 'AI files', 'frontpagely' ); ?></legend>
				<?php
				$frontpagely_switch( 'feature_llms_txt', ! empty( $frontpagely_features['llms_txt'] ), __( 'Serve llms.txt', 'frontpagely' ), __( 'Publishes a short guide to your site at /llms.txt that AI assistants read to understand what you offer.', 'frontpagely' ) );
				$frontpagely_switch( 'feature_llms_full', ! empty( $frontpagely_features['llms_full'] ), __( 'Also serve llms-full.txt', 'frontpagely' ), __( 'Adds /llms-full.txt with the full text of your key pages. Works only while llms.txt is on.', 'frontpagely' ) );
				?>
			</fieldset>

			<fieldset class="fp-group">
				<legend><?php esc_html_e( 'Sitemap', 'frontpagely' ); ?></legend>
				<?php
				$frontpagely_switch(
					'feature_sitemap',
					! empty( $frontpagely_features['sitemap'] ),
					__( 'Sitemap and IndexNow', 'frontpagely' ),
					__( 'Makes /sitemap.xml point to your real sitemap and tells Bing and other IndexNow engines when Frontpagely publishes or changes a page.', 'frontpagely' ),
					$frontpagely_note_sitemap
				);
				?>
				<div class="fp-switch-row">
					<div class="fp-field" style="margin:0">
						<label for="frontpagely_indexnow_key"><?php esc_html_e( 'IndexNow key (optional)', 'frontpagely' ); ?></label>
						<input type="text" id="frontpagely_indexnow_key" name="indexnow_key" class="regular-text code" autocomplete="off" spellcheck="false" value="<?php echo esc_attr( (string) ( $opt['indexnow_key'] ?? '' ) ); ?>" aria-describedby="frontpagely_indexnow_help" />
						<span class="fp-help" id="frontpagely_indexnow_help"><?php esc_html_e( 'Any 8–128 letters and numbers. This site then serves it at /<key>.txt to prove ownership.', 'frontpagely' ); ?></span>
					</div>
				</div>
			</fieldset>

			<fieldset class="fp-group">
				<legend><?php esc_html_e( 'Redirects', 'frontpagely' ); ?></legend>
				<?php
				$frontpagely_switch( 'feature_redirects', ! empty( $frontpagely_features['redirects'] ), __( 'Managed redirects', 'frontpagely' ), __( 'Sends visitors from old or broken addresses to the right page using redirects you approve in Frontpagely.', 'frontpagely' ) );
				?>
			</fieldset>

			<fieldset class="fp-group">
				<legend><?php esc_html_e( 'Meta and schema', 'frontpagely' ); ?></legend>
				<?php if ( '' !== $frontpagely_seo_name ) : ?>
					<p class="fp-group-note">
						<?php
						/* translators: %s: SEO plugin name. */
						printf( esc_html__( '%1$s is active, so it stays in charge of titles, descriptions and schema. Frontpagely writes its fixes into the %1$s fields and never prints a second set of tags.', 'frontpagely' ), esc_html( $frontpagely_seo_name ) );
						?>
					</p>
				<?php endif; ?>
				<?php
				$frontpagely_switch(
					'feature_meta',
					! empty( $frontpagely_features['meta'] ),
					__( 'Page titles, descriptions and social previews', 'frontpagely' ),
					__( 'Adds the title, meta description, canonical link and OpenGraph tags to pages Frontpagely publishes.', 'frontpagely' ),
					$frontpagely_note_meta
				);
				$frontpagely_switch(
					'feature_schema',
					! empty( $frontpagely_features['schema'] ),
					__( 'Schema (structured data)', 'frontpagely' ),
					__( 'Adds JSON-LD that tells search and AI engines what a page is about, such as your business, products or FAQs.', 'frontpagely' ),
					$frontpagely_note_schema
				);
				?>
			</fieldset>
		</section>

		<section class="fp-card" aria-labelledby="fp-apply-title">
			<div class="fp-card-head">
				<div>
					<h2 id="fp-apply-title"><?php esc_html_e( 'Frontpagely may apply', 'frontpagely' ); ?></h2>
					<p class="fp-card-sub"><?php esc_html_e( 'A fix is applied only when it is approved in Frontpagely and allowed here. Every change is logged below and can be reverted, even after you switch these off.', 'frontpagely' ); ?></p>
				</div>
			</div>
			<fieldset class="fp-group fp-kinds" id="fp-kinds">
				<legend class="fp-sr-only"><?php esc_html_e( 'Fix permissions', 'frontpagely' ); ?></legend>
				<?php
				$frontpagely_switch( 'apply_enabled', ! empty( $opt['apply_enabled'] ), __( 'Allow approved fixes', 'frontpagely' ), __( 'The master switch for SEO fixes. While it is off, Frontpagely makes no fixes or redirect changes on this site, whatever is allowed below. Articles you publish from Frontpagely are not affected.', 'frontpagely' ), '', 'is-master' );
				?>
				<p class="fp-off-note"><?php esc_html_e( 'Off: the choices below are kept for when you turn it on.', 'frontpagely' ); ?></p>
				<?php
				$frontpagely_kinds = array(
					'meta'      => array( __( 'Titles, descriptions and social previews', 'frontpagely' ), __( 'Rewrites a page’s title, meta description and OpenGraph text.', 'frontpagely' ) ),
					'canonical' => array( __( 'Canonical URLs', 'frontpagely' ), __( 'Sets which address search engines treat as the main copy of a page.', 'frontpagely' ) ),
					'schema'    => array( __( 'Schema', 'frontpagely' ), __( 'Adds or updates structured data on a page or for the whole site.', 'frontpagely' ) ),
					'redirect'  => array( __( 'Redirects', 'frontpagely' ), __( 'Adds a redirect from a broken or old address to a working page.', 'frontpagely' ) ),
					'alt'       => array( __( 'Image alt text', 'frontpagely' ), __( 'Fills in missing image descriptions for screen readers and search.', 'frontpagely' ) ),
					'llms'      => array( __( 'llms.txt entries', 'frontpagely' ), __( 'Adds your key pages to the llms.txt guide.', 'frontpagely' ) ),
					'sitemap'   => array( __( 'Sitemap and IndexNow', 'frontpagely' ), __( 'Adds missing pages to the sitemap and pings IndexNow.', 'frontpagely' ) ),
					'robots'    => array( __( 'robots.txt', 'frontpagely' ), __( 'Only adds a sitemap line or unblocks a path. It never blocks anything.', 'frontpagely' ) ),
				);
				foreach ( $frontpagely_kinds as $frontpagely_kind => $frontpagely_k ) {
					$frontpagely_note = in_array( $frontpagely_kind, array( 'meta', 'canonical' ), true ) ? $frontpagely_note_fields : '';
					$frontpagely_switch( 'apply_kind_' . $frontpagely_kind, ! empty( $frontpagely_apply_kinds[ $frontpagely_kind ] ), $frontpagely_k[0], $frontpagely_k[1], $frontpagely_note );
				}
				?>
			</fieldset>
		</section>

		<section class="fp-card" aria-labelledby="fp-publish-title">
			<h2 id="fp-publish-title"><?php esc_html_e( 'Publishing', 'frontpagely' ); ?></h2>
			<p class="fp-card-sub" style="margin-bottom:16px"><?php esc_html_e( 'Where articles from Frontpagely land unless an article says otherwise.', 'frontpagely' ); ?></p>
			<div class="fp-field">
				<label for="frontpagely_default_post_type"><?php esc_html_e( 'Post type', 'frontpagely' ); ?></label>
				<select id="frontpagely_default_post_type" name="default_post_type">
					<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $frontpagely_pt ) : ?>
						<option value="<?php echo esc_attr( $frontpagely_pt->name ); ?>" <?php selected( (string) ( $opt['default_post_type'] ?? 'post' ), $frontpagely_pt->name ); ?>>
							<?php echo esc_html( $frontpagely_pt->labels->singular_name ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="fp-field">
				<label for="frontpagely_default_category"><?php esc_html_e( 'Category', 'frontpagely' ); ?></label>
				<?php
				wp_dropdown_categories(
					array(
						'show_option_none'  => __( '— none —', 'frontpagely' ),
						'option_none_value' => 0,
						'name'              => 'default_category',
						'id'                => 'frontpagely_default_category',
						'selected'          => (int) ( $opt['default_category'] ?? 0 ),
						'hide_empty'        => false,
					)
				);
				?>
			</div>
			<div class="fp-field">
				<label for="frontpagely_default_author"><?php esc_html_e( 'Default author', 'frontpagely' ); ?></label>
				<?php
				wp_dropdown_users(
					array(
						'show_option_none'  => __( '— the admin who connected the site —', 'frontpagely' ),
						'option_none_value' => 0,
						'name'              => 'default_author',
						'id'                => 'frontpagely_default_author',
						'selected'          => (int) ( $opt['default_author'] ?? 0 ),
						'capability'        => array( 'publish_posts' ),
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'Byline for new articles from Frontpagely. Only users who can publish posts are listed.', 'frontpagely' ); ?></p>
			</div>
			<details class="fp-more">
				<summary><?php esc_html_e( 'When the plugin is deleted', 'frontpagely' ); ?></summary>
				<div class="fp-group" style="margin:0">
					<?php $frontpagely_switch( 'uninstall_purge', ! empty( $opt['uninstall_purge'] ), __( 'Remove Frontpagely data on delete', 'frontpagely' ), __( 'Also deletes Frontpagely’s tables, settings and page data when you delete the plugin. Your posts and pages are never deleted.', 'frontpagely' ) ); ?>
				</div>
			</details>
		</section>

		<div class="fp-savebar">
			<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Save changes', 'frontpagely' ); ?></button>
		</div>
	</form>

	<!-- ============================================================ Apply log -->
	<section class="fp-card" id="fp-changes" aria-labelledby="fp-changes-title">
		<div class="fp-card-head">
			<div>
				<h2 id="fp-changes-title"><?php esc_html_e( 'Changes Frontpagely made', 'frontpagely' ); ?></h2>
				<p class="fp-card-sub"><?php esc_html_e( 'Revert puts back exactly what was there before the change.', 'frontpagely' ); ?></p>
			</div>
		</div>
		<?php if ( empty( $frontpagely_entries ) ) : ?>
			<p class="fp-help"><?php esc_html_e( 'No changes yet. When Frontpagely applies an approved fix, it shows up here.', 'frontpagely' ); ?></p>
		<?php else : ?>
			<table class="fp-log">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Change', 'frontpagely' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Where', 'frontpagely' ); ?></th>
						<th scope="col"><?php esc_html_e( 'When', 'frontpagely' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'frontpagely' ); ?></th>
						<th scope="col"><span class="fp-sr-only"><?php esc_html_e( 'Action', 'frontpagely' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $frontpagely_entries as $frontpagely_row ) : ?>
						<?php
						$frontpagely_kind_label = $frontpagely_kind_names[ (string) $frontpagely_row['kind'] ] ?? (string) $frontpagely_row['kind'];
						$frontpagely_where      = $frontpagely_row['target_url'] ? (string) $frontpagely_row['target_url'] : ( $frontpagely_row['post_id'] ? get_the_title( (int) $frontpagely_row['post_id'] ) : __( 'Whole site', 'frontpagely' ) );
						$frontpagely_result     = (string) $frontpagely_row['result'];
						$frontpagely_states     = array(
							'applied'  => array( 'is-ok', __( 'Applied', 'frontpagely' ) ),
							'noop'     => array( 'is-plain', __( 'Already in place', 'frontpagely' ) ),
							'reverted' => array( 'is-plain', __( 'Reverted', 'frontpagely' ) ),
							'revert'   => array( 'is-plain', __( 'Revert record', 'frontpagely' ) ),
						);
						$frontpagely_state = $frontpagely_states[ $frontpagely_result ] ?? array( 'is-warn', $frontpagely_result );
						?>
						<tr>
							<td><strong><?php echo esc_html( $frontpagely_kind_label ); ?></strong></td>
							<td class="fp-target"><?php echo esc_html( $frontpagely_where ); ?></td>
							<td><time datetime="<?php echo esc_attr( gmdate( 'c', (int) $frontpagely_row['created_at'] ) ); ?>" title="<?php echo esc_attr( wp_date( 'Y-m-d H:i', (int) $frontpagely_row['created_at'] ) ); ?>"><?php echo esc_html( FRONTPAGELY_Settings::ago( (int) $frontpagely_row['created_at'] ) ); ?></time></td>
							<td><span class="fp-pill <?php echo esc_attr( $frontpagely_state[0] ); ?>"><?php echo esc_html( $frontpagely_state[1] ); ?></span></td>
							<td class="fp-col-action">
								<?php if ( in_array( $frontpagely_result, array( 'applied', 'noop' ), true ) && ! empty( $frontpagely_row['revert_token'] ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-fp-confirm="<?php esc_attr_e( 'Put back exactly what was there before this change?', 'frontpagely' ); ?>">
										<?php wp_nonce_field( 'frontpagely_revert_apply' ); ?>
										<input type="hidden" name="action" value="frontpagely_revert_apply" />
										<input type="hidden" name="revert_token" value="<?php echo esc_attr( (string) $frontpagely_row['revert_token'] ); ?>" />
										<button type="submit" class="button button-small">
											<?php esc_html_e( 'Revert', 'frontpagely' ); ?><span class="fp-sr-only">: <?php echo esc_html( $frontpagely_kind_label . ', ' . $frontpagely_where ); ?></span>
										</button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<details class="fp-more">
			<summary><?php esc_html_e( 'Technical activity log', 'frontpagely' ); ?></summary>
			<?php $frontpagely_log = FRONTPAGELY_Logger::entries( 50 ); ?>
			<?php if ( empty( $frontpagely_log ) ) : ?>
				<p class="fp-help"><?php esc_html_e( 'No activity yet.', 'frontpagely' ); ?></p>
			<?php else : ?>
				<table class="fp-log">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'When', 'frontpagely' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Event', 'frontpagely' ); ?></th>
							<th scope="col"><?php esc_html_e( 'By', 'frontpagely' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Object', 'frontpagely' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $frontpagely_log as $frontpagely_row ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $frontpagely_row['ts'] ) ); ?></td>
								<td><code><?php echo esc_html( (string) $frontpagely_row['action'] ); ?></code></td>
								<td><?php echo esc_html( (string) $frontpagely_row['actor'] ); ?></td>
								<td class="fp-target"><?php echo esc_html( trim( (string) $frontpagely_row['object_type'] . ' ' . (string) $frontpagely_row['object_id'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</details>
	</section>
</div>
