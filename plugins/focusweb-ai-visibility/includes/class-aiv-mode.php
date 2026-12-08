<?php
/**
 * Operating mode: "Full optimization" (default) or "Monitor only".
 *
 * Monitor only means the plugin changes nothing on the public site — no
 * llms.txt, no schema output, no robots.txt line, no agent endpoint — and
 * only records which AI systems visit. Everything that alters what the site
 * publishes asks FOCUAIVI_Mode::is_full() first; analytics never do.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Mode {

	const SETTING = 'operating_mode';
	const FULL    = 'full';
	const MONITOR = 'monitor';

	/**
	 * The mode in force. Anything other than a saved 'monitor' is full, so a
	 * missing or corrupt value never silently switches optimization off.
	 *
	 * @return string 'full' | 'monitor'.
	 */
	public static function current() {
		$settings = get_option( FOCUAIVI_Schema::OPTION, array() );
		return ( is_array( $settings ) && isset( $settings[ self::SETTING ] ) && self::MONITOR === $settings[ self::SETTING ] ) ? self::MONITOR : self::FULL;
	}

	public static function is_full() {
		return self::FULL === self::current();
	}

	public static function is_monitor() {
		return self::MONITOR === self::current();
	}

	/**
	 * Validate a submitted value.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null 'full' | 'monitor', or null when it is neither.
	 */
	public static function sanitize( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		return in_array( $value, array( self::FULL, self::MONITOR ), true ) ? $value : null;
	}

	/**
	 * @param string|null $mode Mode, or null for the current one.
	 * @return string Translated name.
	 */
	public static function label( $mode = null ) {
		$mode = null === $mode ? self::current() : $mode;
		return self::MONITOR === $mode ? __( 'Monitor only', 'focusweb-ai-visibility' ) : __( 'Full optimization', 'focusweb-ai-visibility' );
	}

	/**
	 * Colour of a mode (green = optimizing, amber = watching only).
	 *
	 * @param string $mode Mode.
	 * @return string
	 */
	private static function color( $mode ) {
		return self::MONITOR === $mode ? '#b45309' : '#1a7f37';
	}

	public static function settings_url() {
		return admin_url( 'admin.php?page=focusweb-ai-visibility-settings#operating-mode' );
	}

	/**
	 * Called when the saved mode actually changes: drop everything cached
	 * from the old mode so the site and the admin pages reflect the new one.
	 */
	public static function apply_change() {
		FOCUAIVI_Llms_Txt::flush_cache();
		delete_transient( 'focuaivi_llms_status' );
		delete_transient( 'focuaivi_robots_txt_preview' );
	}

	/**
	 * Message for the admin notice shown after the mode was changed.
	 *
	 * @param string $mode The new mode.
	 * @return string
	 */
	public static function changed_message( $mode ) {
		return self::MONITOR === $mode
			? __( 'Mode changed to Monitor only. llms.txt, schema output, the robots.txt Content-Signal line and the agent endpoint are now switched off. AI activity is still recorded.', 'focusweb-ai-visibility' )
			: __( 'Mode changed to Full optimization. llms.txt, schema output, the robots.txt Content-Signal line and the agent endpoint are now active.', 'focusweb-ai-visibility' );
	}

	/**
	 * A small always-visible pill with the current mode, linking to the
	 * setting. Shown next to the title of every AI Visibility admin page.
	 *
	 * @return string HTML (escaped).
	 */
	public static function badge() {
		$mode = self::current();
		return sprintf(
			'<a href="%1$s" style="margin:0 10px;padding:3px 12px;border-radius:12px;background:%2$s;color:#fff;font-size:12px;font-weight:600;text-decoration:none;line-height:2;vertical-align:middle">%3$s: %4$s</a>',
			esc_url( self::settings_url() ),
			esc_attr( self::color( $mode ) ),
			esc_html__( 'Mode', 'focusweb-ai-visibility' ),
			esc_html( self::label( $mode ) )
		);
	}

	/**
	 * Prominent bar shown under the page title while in Monitor only mode,
	 * so nobody wonders why llms.txt and schema are missing.
	 *
	 * @return string HTML (escaped), empty in Full optimization mode.
	 */
	public static function monitor_notice() {
		if ( ! self::is_monitor() ) {
			return '';
		}
		return sprintf(
			'<div style="max-width:760px;margin:12px 0;padding:10px 14px;background:#fff8e5;border:1px solid #dcdcde;border-top:4px solid %1$s;border-radius:4px"><strong>%2$s</strong> %3$s <a href="%4$s">%5$s</a></div>',
			esc_attr( self::color( self::MONITOR ) ),
			esc_html__( 'Monitor only.', 'focusweb-ai-visibility' ),
			esc_html__( 'The plugin is only recording AI activity — nothing is changed on your public site.', 'focusweb-ai-visibility' ),
			esc_url( self::settings_url() ),
			esc_html__( 'Change mode', 'focusweb-ai-visibility' )
		);
	}

	/**
	 * Rows of the "what is active right now" table, in two groups. Monitoring
	 * runs in both modes; optimization (what changes the public site) only in
	 * Full optimization.
	 *
	 * @param bool $full Whether the plugin is in Full optimization mode.
	 * @return array<int,array{0:string,1:array<int,array{0:string,1:bool,2:string}>}> Group title, then rows of label, active, detail.
	 */
	private static function feature_groups( $full ) {
		return array(
			array(
				__( 'Monitoring — always on, in both modes', 'focusweb-ai-visibility' ),
				array(
					array( __( 'Records AI bot visits and their requests for llms.txt', 'focusweb-ai-visibility' ), true, __( 'Every AI bot visit and every request for llms.txt is recorded.', 'focusweb-ai-visibility' ) ),
					array( __( 'AI bot analytics, bot log and dashboard', 'focusweb-ai-visibility' ), true, __( 'Shown on the dashboard and in the Bot Log.', 'focusweb-ai-visibility' ) ),
					array( __( 'Google Analytics AI-referral events (if you turned them on)', 'focusweb-ai-visibility' ), true, __( 'Sent only if you turned them on in the Google Analytics settings below.', 'focusweb-ai-visibility' ) ),
				),
			),
			array(
				__( 'Optimization — changes your public site', 'focusweb-ai-visibility' ),
				array(
					array( __( 'llms.txt file', 'focusweb-ai-visibility' ), $full, $full ? __( 'Served at /llms.txt. Every bot request for it is recorded.', 'focusweb-ai-visibility' ) : __( 'Not published: /llms.txt answers 404, but bot requests for it are still recorded.', 'focusweb-ai-visibility' ) ),
					array( __( 'Schema (JSON-LD) in your pages', 'focusweb-ai-visibility' ), $full, $full ? __( 'Added to your pages.', 'focusweb-ai-visibility' ) : __( 'Nothing is added to your pages.', 'focusweb-ai-visibility' ) ),
					array( __( 'Content-Signal line in robots.txt', 'focusweb-ai-visibility' ), $full, $full ? __( 'The line is added to robots.txt.', 'focusweb-ai-visibility' ) : __( 'robots.txt is left untouched.', 'focusweb-ai-visibility' ) ),
					array( __( 'Agent endpoint and Ability', 'focusweb-ai-visibility' ), $full, $full ? __( 'Answers AI agents. Every question is recorded.', 'focusweb-ai-visibility' ) : __( 'Not available to AI agents.', 'focusweb-ai-visibility' ) ),
				),
			),
		);
	}

	/**
	 * @param bool $active Whether the feature is active in that mode.
	 * @return string HTML (escaped).
	 */
	private static function feature_cell( $active ) {
		return $active
			? '<span style="color:#1a7f37;font-weight:600">&#10003; ' . esc_html__( 'Active', 'focusweb-ai-visibility' ) . '</span>'
			: '<span style="color:#787c82">' . esc_html__( 'Not applied', 'focusweb-ai-visibility' ) . '</span>';
	}

	/**
	 * The "Operating mode" section of the Settings page: two cards, the
	 * current one marked, and a table of what each mode does. Must be printed
	 * outside it, bound to the settings form by its id.
	 *
	 * @param string $form_id The id of the settings <form> these fields belong to.
	 */
	public static function render_settings_section( $form_id ) {
		$current = self::current();
		$cards   = array(
			self::FULL    => array(
				__( 'Full optimization', 'focusweb-ai-visibility' ),
				__( 'Default', 'focusweb-ai-visibility' ),
				__( 'Monitoring plus optimization: the plugin records AI activity and also prepares your site for AI — it serves llms.txt, outputs schema, adds the Content-Signal line to robots.txt and answers AI agents through its endpoint.', 'focusweb-ai-visibility' ),
			),
			self::MONITOR => array(
				__( 'Monitor only', 'focusweb-ai-visibility' ),
				'',
				__( 'Monitoring only: the plugin records which AI systems visit your site and reports it. It changes nothing on your public site: no llms.txt, no schema output, no robots.txt line, no agent endpoint.', 'focusweb-ai-visibility' ),
			),
		);
		?>
		<style>
			.focuaivi-mode-cards { display: flex; flex-wrap: wrap; gap: 12px; max-width: 760px; margin: 8px 0 12px; }
			.focuaivi-mode-card { flex: 1 1 300px; display: block; box-sizing: border-box; background: #fff; border: 2px solid #dcdcde; border-radius: 6px; padding: 12px 14px; cursor: pointer; }
			.focuaivi-mode-card:has(input:checked) { border-color: var(--focuaivi-mode-color); box-shadow: 0 0 0 1px var(--focuaivi-mode-color); }
			.focuaivi-mode-card strong { font-size: 14px; }
			.focuaivi-mode-card p { margin: 6px 0 0 !important; color: #50575e; }
		</style>
		<h2 id="operating-mode"><?php esc_html_e( 'Operating mode', 'focusweb-ai-visibility' ); ?><?php echo wp_kses_post( self::badge() ); ?></h2>
		<div class="focuaivi-mode-cards" role="radiogroup" aria-label="<?php esc_attr_e( 'Operating mode', 'focusweb-ai-visibility' ); ?>">
			<?php foreach ( $cards as $mode => $card ) : ?>
				<label class="focuaivi-mode-card" style="--focuaivi-mode-color:<?php echo esc_attr( self::color( $mode ) ); ?>">
					<input type="radio" name="focuaivi_operating_mode" form="<?php echo esc_attr( $form_id ); ?>" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $current, $mode ); ?> />
					<strong><?php echo esc_html( $card[0] ); ?></strong>
					<?php if ( '' !== $card[1] ) : ?>
						<span style="margin-inline-start:6px;padding:1px 8px;border-radius:10px;background:#f0f0f1;color:#50575e;font-size:11px"><?php echo esc_html( $card[1] ); ?></span>
					<?php endif; ?>
					<?php if ( $mode === $current ) : ?>
						<span style="margin-inline-start:6px;padding:1px 8px;border-radius:10px;background:<?php echo esc_attr( self::color( $mode ) ); ?>;color:#fff;font-size:11px;font-weight:600"><?php esc_html_e( 'Current', 'focusweb-ai-visibility' ); ?></span>
					<?php endif; ?>
					<p><?php echo esc_html( $card[2] ); ?></p>
				</label>
			<?php endforeach; ?>
		</div>
		<h3 style="margin-bottom:6px"><?php echo esc_html( sprintf( /* translators: %s: current operating mode name */ __( 'What is active right now — %s', 'focusweb-ai-visibility' ), self::label( $current ) ) ); ?></h3>
		<table class="widefat striped" style="max-width:760px">
			<thead>
				<tr>
					<th></th>
					<th style="width:120px"><?php esc_html_e( 'Status', 'focusweb-ai-visibility' ); ?></th>
					<th><?php esc_html_e( 'Details', 'focusweb-ai-visibility' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( self::feature_groups( self::FULL === $current ) as $group ) : ?>
					<tr>
						<th colspan="3" style="background:#f6f7f7"><?php echo esc_html( $group[0] ); ?></th>
					</tr>
					<?php foreach ( $group[1] as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row[0] ); ?></td>
							<td><?php echo wp_kses_post( self::feature_cell( $row[1] ) ); ?></td>
							<td><?php echo esc_html( $row[2] ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description" style="max-width:760px">
			<?php esc_html_e( 'The mode applies as soon as you save. Switching back and forth loses nothing: your other settings and your recorded AI activity are kept.', 'focusweb-ai-visibility' ); ?>
		</p>
		<p><button type="submit" name="focuaivi_settings_save" value="1" form="<?php echo esc_attr( $form_id ); ?>" class="button button-primary"><?php esc_html_e( 'Save settings', 'focusweb-ai-visibility' ); ?></button></p>
		<?php
	}
}
