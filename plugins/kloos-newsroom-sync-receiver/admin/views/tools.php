<?php
/**
 * Tools view.
 *
 * @package WPNewsSync\Receiver
 *
 * @var array<string, mixed>  $health Connection state.
 * @var array<string, mixed>  $seo    SEO detection.
 */

use WPNewsSync\Receiver\Admin;
use WPNewsSync\Receiver\Admin_Actions;

defined( 'ABSPATH' ) || exit;

/**
 * A POST form with one button.
 *
 * @param string $action Action name.
 * @param string $label  Button label.
 * @return void
 */
$button_form = static function ( string $action, string $label ): void {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="knsrcv_<?php echo esc_attr( $action ); ?>">
		<?php Admin_Actions::nonce_field( $action ); ?>
		<?php submit_button( $label, 'secondary', 'submit', false, array( 'id' => 'wns-submit-' . $action ) ); ?>
	</form>
	<?php
};

$yes = __( 'yes', 'kloos-newsroom-sync-receiver' );
$no  = __( 'no', 'kloos-newsroom-sync-receiver' );
?>
<h1><?php esc_html_e( 'Tools', 'kloos-newsroom-sync-receiver' ); ?></h1>

<div class="wns-tools">
	<section class="wns-card" aria-labelledby="wns-tool-status">
		<h2 id="wns-tool-status"><?php esc_html_e( 'Status', 'kloos-newsroom-sync-receiver' ); ?></h2>
		<ul>
			<li><?php echo esc_html( sprintf( /* translators: %s: yes or no. */ __( 'API key generated: %s', 'kloos-newsroom-sync-receiver' ), $health['key'] ? $yes : $no ) ); ?></li>
			<li><?php echo esc_html( sprintf( /* translators: %s: yes or no. */ __( 'Central Site ID set: %s', 'kloos-newsroom-sync-receiver' ), $health['site_id'] ? $yes : $no ) ); ?></li>
			<li><?php echo esc_html( sprintf( /* translators: %s: yes or no. */ __( 'Test mode: %s', 'kloos-newsroom-sync-receiver' ), $health['test_mode'] ? $yes : $no ) ); ?></li>
			<li><?php echo esc_html( sprintf( /* translators: %s: URL or a dash. */ __( 'Central site URL: %s', 'kloos-newsroom-sync-receiver' ), '' !== $health['site_url'] ? $health['site_url'] : '-' ) ); ?></li>
		</ul>
		<p class="description"><?php esc_html_e( 'The Publisher checks this site with "Test connection" on its Sites screen.', 'kloos-newsroom-sync-receiver' ); ?></p>
		<p><a href="<?php echo esc_url( Admin::url( Admin::PAGE_SETTINGS ) ); ?>"><?php esc_html_e( 'Settings', 'kloos-newsroom-sync-receiver' ); ?></a></p>
	</section>

	<section class="wns-card" aria-labelledby="wns-tool-seo">
		<h2 id="wns-tool-seo"><?php esc_html_e( 'SEO plugins', 'kloos-newsroom-sync-receiver' ); ?></h2>
		<ul>
			<li><?php echo esc_html( sprintf( /* translators: %s: active or not active. */ __( 'Rank Math: %s', 'kloos-newsroom-sync-receiver' ), $seo['rank_math'] ? __( 'active', 'kloos-newsroom-sync-receiver' ) : __( 'not active', 'kloos-newsroom-sync-receiver' ) ) ); ?></li>
			<li><?php echo esc_html( sprintf( /* translators: %s: active or not active. */ __( 'Yoast SEO: %s', 'kloos-newsroom-sync-receiver' ), $seo['yoast'] ? __( 'active', 'kloos-newsroom-sync-receiver' ) : __( 'not active', 'kloos-newsroom-sync-receiver' ) ) ); ?></li>
			<li>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: plugin name or "none". */
						__( 'Fields are written to: %s', 'kloos-newsroom-sync-receiver' ),
						null === $seo['selected'] ? __( 'nothing (SEO fields are skipped)', 'kloos-newsroom-sync-receiver' ) : ( 'rank_math' === $seo['selected'] ? 'Rank Math' : 'Yoast SEO' )
					)
				);
				?>
			</li>
		</ul>
	</section>

	<section class="wns-card" aria-labelledby="wns-tool-logs">
		<h2 id="wns-tool-logs"><?php esc_html_e( 'Logs', 'kloos-newsroom-sync-receiver' ); ?></h2>
		<p><?php esc_html_e( 'Deletes log rows older than the retention period from the settings. This also runs once a day.', 'kloos-newsroom-sync-receiver' ); ?></p>
		<?php $button_form( 'purge_logs', __( 'Delete old log rows now', 'kloos-newsroom-sync-receiver' ) ); ?>
	</section>

	<section class="wns-card" aria-labelledby="wns-tool-export">
		<h2 id="wns-tool-export"><?php esc_html_e( 'Export configuration', 'kloos-newsroom-sync-receiver' ); ?></h2>
		<p><?php esc_html_e( 'Downloads the settings and the category mapping as JSON. The API key is never included.', 'kloos-newsroom-sync-receiver' ); ?></p>
		<a class="button" href="<?php echo esc_url( Admin_Actions::url( 'export' ) ); ?>"><?php esc_html_e( 'Download configuration', 'kloos-newsroom-sync-receiver' ); ?></a>
	</section>

	<section class="wns-card" aria-labelledby="wns-tool-env">
		<h2 id="wns-tool-env"><?php esc_html_e( 'Versions', 'kloos-newsroom-sync-receiver' ); ?></h2>
		<ul>
			<li><?php echo esc_html( sprintf( /* translators: %s: version. */ __( 'Receiver: %s', 'kloos-newsroom-sync-receiver' ), KNSRCV_VERSION ) ); ?></li>
			<li><?php echo esc_html( sprintf( /* translators: %s: version. */ __( 'Protocol: %s', 'kloos-newsroom-sync-receiver' ), KNSRCV_PROTOCOL_VERSION ) ); ?></li>
			<li><?php echo esc_html( sprintf( /* translators: 1: PHP version, 2: WordPress version. */ __( 'PHP %1$s, WordPress %2$s', 'kloos-newsroom-sync-receiver' ), PHP_VERSION, get_bloginfo( 'version' ) ) ); ?></li>
		</ul>
	</section>
</div>
