<?php
/**
 * Support tab template.
 *
 * @package CreatorAssistantHub
 *
 * @var string $forum_url        WordPress.org support forum URL.
 * @var string $plugin_page_url  WordPress.org plugin page URL.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables injected by the caller.
?>
<div class="creator-assistant-hub-services-tab">

	<h2><?php esc_html_e( 'Support', 'creator-assistant-hub' ); ?></h2>
	<p>
		<?php
		esc_html_e(
			'If you have questions or encounter any issues, the WordPress.org support forum is the best place to get help.',
			'creator-assistant-hub'
		);
		?>
	</p>

	<div class="creator-assistant-hub-cta-group">
		<a href="<?php echo esc_url( $forum_url ); ?>"
			target="_blank"
			rel="noopener noreferrer"
			class="button button-primary">
			<?php esc_html_e( 'Open support forum', 'creator-assistant-hub' ); ?> ↗
		</a>
		<a href="<?php echo esc_url( $plugin_page_url ); ?>"
			target="_blank"
			rel="noopener noreferrer"
			class="button">
			<?php esc_html_e( 'Plugin page on WordPress.org', 'creator-assistant-hub' ); ?> ↗
		</a>
	</div>

</div>
