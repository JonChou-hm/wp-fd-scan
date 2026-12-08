<?php
defined( 'ABSPATH' ) || exit;
$source = get_option( 'pum-source', 'uptimerobot' );
?>
<div class="wrap pum-admin">
	<h1><?php esc_html_e( 'Uptime Status Settings', 'powies-uptime-robot' ); ?></h1>
	<div class="pum-layout">
		<form class="pum-panel" action="options.php" method="post">
			<?php settings_fields( 'pum-settings' ); ?>
			<fieldset>
				<legend><?php esc_html_e( 'Status Source', 'powies-uptime-robot' ); ?></legend>
				<p><?php esc_html_e( 'Choose the provider used by the shortcode and status widget.', 'powies-uptime-robot' ); ?></p>
				<input type="radio" id="pum-robot" name="pum-source" value="uptimerobot" <?php checked( $source !== 'kuma' ); ?>>
				<label class="pum-choice" for="pum-robot">UptimeRobot</label>
				<input type="radio" id="pum-kuma" name="pum-source" value="kuma" <?php checked( $source, 'kuma' ); ?>>
				<label class="pum-choice" for="pum-kuma">Uptime Kuma</label>
				<div class="pum-field pum-robot-field">
					<label for="pum-key"><?php esc_html_e( 'API Key', 'powies-uptime-robot' ); ?></label>
					<input id="pum-key" type="password" name="pum-apikey" autocomplete="new-password" value="<?php echo esc_attr( get_option( 'pum-apikey' ) ); ?>">
				</div>
				<div class="pum-field pum-kuma-field">
					<label for="pum-url"><?php esc_html_e( 'Public status page URL', 'powies-uptime-robot' ); ?></label>
					<input id="pum-url" name="pum-kuma-url" type="text" inputmode="url" placeholder="https://kuma.example/status/slug" value="<?php echo esc_attr( get_option( 'pum-kuma-url' ) ); ?>">
				</div>
			</fieldset>
			<div class="pum-field pum-filter">
				<label for="pum-hidden"><?php esc_html_e( 'Hide Monitors', 'powies-uptime-robot' ); ?></label>
				<input id="pum-hidden" name="pum-hidemonitors" aria-describedby="pum-filter-tip" type="text" value="<?php echo esc_attr( get_option( 'pum-hidemonitors' ) ); ?>">
				<p id="pum-filter-tip"><?php esc_html_e( 'Comma-separated monitor names to hide.', 'powies-uptime-robot' ); ?></p>
			</div>
			<footer><?php submit_button( null, 'primary', 'submit', false ); ?></footer>
		</form>
		<aside class="pum-panel">
			<h2><?php esc_html_e( 'Shortcodes', 'powies-uptime-robot' ); ?></h2>
			<dl>
<?php foreach ( array(
	'[pum]' => __( 'displays the selected source.', 'powies-uptime-robot' ),
	'[pum source="kuma"]' => __( 'displays Uptime Kuma.', 'powies-uptime-robot' ),
	'[pum monitor="Name"]' => __( 'displays only the matching monitor.', 'powies-uptime-robot' ),
) as $example => $description ) : ?>
				<dt><code><?php echo esc_html( $example ); ?></code></dt>
				<dd><?php echo esc_html( $description ); ?></dd>
<?php endforeach; ?>
			</dl>
		</aside>
	</div>
</div>
