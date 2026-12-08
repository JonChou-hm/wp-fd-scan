<?php
/**
 * Settings view (SPEC §45). Saved through the Settings API (options.php + Settings::sanitize_form).
 *
 * @package WPNewsSync\Receiver
 *
 * @var array<string, mixed> $settings Current settings.
 * @var string               $new_key  Freshly generated key, shown once (empty otherwise).
 * @var bool                 $has_key  Whether a key exists.
 * @var string               $masked   Masked key.
 * @var array<string, string> $urls    Endpoint URLs.
 * @var array<string, bool>  $seo      Detected SEO plugins.
 */

use WPNewsSync\Receiver\Admin;
use WPNewsSync\Receiver\Admin_Actions;
use WPNewsSync\Receiver\Settings;

defined( 'ABSPATH' ) || exit;

$name = Settings::OPTION;

/**
 * Field name for a setting.
 *
 * @param string $key Setting key.
 * @return string
 */
$field = static function ( string $key ) use ( $name ): string {
	return $name . '[' . $key . ']';
};
?>
<h1><?php esc_html_e( 'Kloos Newsroom Sync Receiver: Settings', 'kloos-newsroom-sync-receiver' ); ?></h1>

<h2><?php esc_html_e( 'Connection with the central publisher', 'kloos-newsroom-sync-receiver' ); ?></h2>

<?php if ( '' !== $new_key ) : ?>
	<div class="notice notice-success inline" role="status">
		<p><strong><?php esc_html_e( 'Your new API key. Copy it now: it will not be shown again.', 'kloos-newsroom-sync-receiver' ); ?></strong></p>
		<p><label for="wns-new-key" class="screen-reader-text"><?php esc_html_e( 'New API key', 'kloos-newsroom-sync-receiver' ); ?></label>
		<input type="text" id="wns-new-key" class="large-text code" value="<?php echo esc_attr( $new_key ); ?>" readonly data-wns-select></p>
		<p class="description"><?php esc_html_e( 'Paste it into the Publisher (Sites, edit this site, Receiver key).', 'kloos-newsroom-sync-receiver' ); ?></p>
	</div>
<?php endif; ?>

<table class="form-table" role="presentation"><tbody>
	<tr>
		<th scope="row"><?php esc_html_e( 'API key', 'kloos-newsroom-sync-receiver' ); ?></th>
		<td>
			<?php if ( $has_key ) : ?>
				<p><code><?php echo esc_html( $masked ); ?></code></p>
				<p class="description"><?php esc_html_e( 'The full key is never shown again after it has been generated.', 'kloos-newsroom-sync-receiver' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'No key yet. Generate one and paste it into the Publisher.', 'kloos-newsroom-sync-receiver' ); ?></p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wns-inline-form">
				<input type="hidden" name="action" value="knsrcv_regenerate_key">
				<?php Admin_Actions::nonce_field( 'regenerate_key' ); ?>
				<?php if ( $has_key ) : ?>
					<p class="wns-warning-text"><?php esc_html_e( 'Regenerating the key will invalidate the current connection with the central publisher.', 'kloos-newsroom-sync-receiver' ); ?></p>
					<p><label><input type="checkbox" name="confirm" value="1"> <?php esc_html_e( 'I understand: the Publisher must be updated with the new key.', 'kloos-newsroom-sync-receiver' ); ?></label></p>
				<?php endif; ?>
				<?php submit_button( $has_key ? __( 'Regenerate API key', 'kloos-newsroom-sync-receiver' ) : __( 'Generate API key', 'kloos-newsroom-sync-receiver' ), $has_key ? 'delete' : 'primary', 'submit', false, array( 'id' => 'wns-submit-regenerate' ) ); ?>
			</form>
		</td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Endpoints', 'kloos-newsroom-sync-receiver' ); ?></th>
		<td>
			<p><label for="wns-url-health"><?php esc_html_e( 'Health check', 'kloos-newsroom-sync-receiver' ); ?></label><br>
			<input type="text" id="wns-url-health" class="large-text code" value="<?php echo esc_attr( $urls['health'] ); ?>" readonly data-wns-select></p>
			<p><label for="wns-url-import"><?php esc_html_e( 'Import', 'kloos-newsroom-sync-receiver' ); ?></label><br>
			<input type="text" id="wns-url-import" class="large-text code" value="<?php echo esc_attr( $urls['import'] ); ?>" readonly data-wns-select></p>
			<p class="description"><?php esc_html_e( 'The Publisher only needs this site&#039;s address and the API key.', 'kloos-newsroom-sync-receiver' ); ?></p>
		</td>
	</tr>
</tbody></table>

<form method="post" action="options.php">
	<?php settings_fields( Admin::SETTINGS_GROUP ); ?>

	<table class="form-table" role="presentation"><tbody>
		<tr>
			<th scope="row"><label for="wns-site-id"><?php esc_html_e( 'Central Site ID', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td>
				<input type="text" id="wns-site-id" name="<?php echo esc_attr( $field( 'central_site_id' ) ); ?>" value="<?php echo esc_attr( (string) $settings['central_site_id'] ); ?>" class="regular-text code" aria-describedby="wns-site-id-help">
				<p class="description" id="wns-site-id-help"><?php esc_html_e( 'Must equal "This site\'s ID" in the Publisher settings. Requests from any other source are refused.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="wns-site-url"><?php esc_html_e( 'Central site URL', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td>
				<input type="url" id="wns-site-url" name="<?php echo esc_attr( $field( 'central_site_url' ) ); ?>" value="<?php echo esc_attr( (string) $settings['central_site_url'] ); ?>" class="regular-text code" placeholder="https://central.example.ro" aria-describedby="wns-site-url-help">
				<p class="description" id="wns-site-url-help"><?php esc_html_e( 'Featured images are downloaded only from this site (SSRF protection). Use HTTPS.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</td>
		</tr>
	</tbody></table>

	<h2><?php esc_html_e( 'Importing articles', 'kloos-newsroom-sync-receiver' ); ?></h2>
	<table class="form-table" role="presentation"><tbody>
		<tr>
			<th scope="row"><?php esc_html_e( 'Import status', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td><fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Import status', 'kloos-newsroom-sync-receiver' ); ?></legend>
				<?php
				foreach ( array(
					'publish' => __( 'Publish', 'kloos-newsroom-sync-receiver' ),
					'draft'   => __( 'Draft', 'kloos-newsroom-sync-receiver' ),
					'pending' => __( 'Pending review', 'kloos-newsroom-sync-receiver' ),
				) as $value => $label ) :
					?>
					<label><input type="radio" name="<?php echo esc_attr( $field( 'import_status' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['import_status'], $value ); ?>> <?php echo esc_html( $label ); ?></label><br>
				<?php endforeach; ?>
			</fieldset></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Test mode', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'test_mode' ) ); ?>" value="1" <?php checked( ! empty( $settings['test_mode'] ) ); ?>> <?php esc_html_e( 'Create every new article as a draft', 'kloos-newsroom-sync-receiver' ); ?></label>
				<p class="description"><?php esc_html_e( 'Requests are still authenticated and validated. Useful for the first installation.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="wns-author"><?php esc_html_e( 'Default imported author', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td>
				<?php
				wp_dropdown_users(
					array(
						'name'              => $name . '[default_author]',
						'id'                => 'wns-author',
						'selected'          => (int) $settings['default_author'],
						'show_option_none'  => __( '— Select a user —', 'kloos-newsroom-sync-receiver' ),
						'option_none_value' => 0,
						'capability'        => array( 'edit_posts' ),
					)
				);
				?>
				<p class="description"><?php esc_html_e( 'Imported articles belong to this local user. The central author is never copied. If none is selected, an administrator is used.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'When the central article changes', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td><fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Update policy', 'kloos-newsroom-sync-receiver' ); ?></legend>
				<label><input type="radio" name="<?php echo esc_attr( $field( 'update_policy' ) ); ?>" value="all" <?php checked( $settings['update_policy'], 'all' ); ?>> <?php esc_html_e( 'Update all imported fields', 'kloos-newsroom-sync-receiver' ); ?></label><br>
				<label><input type="radio" name="<?php echo esc_attr( $field( 'update_policy' ) ); ?>" value="central_controlled" <?php checked( $settings['update_policy'], 'central_controlled' ); ?>> <?php esc_html_e( 'Keep title, content and excerpt that were edited here', 'kloos-newsroom-sync-receiver' ); ?></label>
				<p class="description"><?php esc_html_e( 'Local author, comments and local custom fields are never touched.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</fieldset></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Options', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td><fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Import options', 'kloos-newsroom-sync-receiver' ); ?></legend>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'use_central_date' ) ); ?>" value="1" <?php checked( ! empty( $settings['use_central_date'] ) ); ?>> <?php esc_html_e( 'Use the central publication date (otherwise the import date)', 'kloos-newsroom-sync-receiver' ); ?></label><br>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'keep_central_slug' ) ); ?>" value="1" <?php checked( ! empty( $settings['keep_central_slug'] ) ); ?>> <?php esc_html_e( 'Apply the central slug on updates too', 'kloos-newsroom-sync-receiver' ); ?></label><br>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'lock_imported_posts' ) ); ?>" value="1" <?php checked( ! empty( $settings['lock_imported_posts'] ) ); ?>> <?php esc_html_e( 'Warn editors that imported articles are managed by the central site', 'kloos-newsroom-sync-receiver' ); ?></label><br>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'delete_on_central_delete' ) ); ?>" value="1" <?php checked( ! empty( $settings['delete_on_central_delete'] ) ); ?>> <?php esc_html_e( 'Move the local article to the trash when the central article is deleted', 'kloos-newsroom-sync-receiver' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off by default: deleting an article centrally leaves local copies untouched. The Publisher must also be set to announce deletions.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</fieldset></td>
		</tr>
	</tbody></table>

	<h2><?php esc_html_e( 'Categories', 'kloos-newsroom-sync-receiver' ); ?></h2>
	<table class="form-table" role="presentation"><tbody>
		<tr>
			<th scope="row"><label for="wns-fallback"><?php esc_html_e( 'Fallback category order', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td>
				<textarea id="wns-fallback" name="<?php echo esc_attr( $field( 'fallback_categories' ) ); ?>" rows="5" class="small-text code" aria-describedby="wns-fallback-help"><?php echo esc_textarea( implode( "\n", array_map( 'strval', (array) $settings['fallback_categories'] ) ) ); ?></textarea>
				<p class="description" id="wns-fallback-help"><?php esc_html_e( 'Category slugs, one per line. When the article&#039;s category has no match here, the first existing one in this list is used.', 'kloos-newsroom-sync-receiver' ); ?></p>
				<br>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'create_fallback_category' ) ); ?>" value="1" <?php checked( ! empty( $settings['create_fallback_category'] ) ); ?>> <?php esc_html_e( 'Create the first fallback category if none of them exists', 'kloos-newsroom-sync-receiver' ); ?></label><br>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'allow_category_creation' ) ); ?>" value="1" <?php checked( ! empty( $settings['allow_category_creation'] ) ); ?>> <?php esc_html_e( 'Allow automatic category creation', 'kloos-newsroom-sync-receiver' ); ?></label>
			</td>
		</tr>
	</tbody></table>

	<h2><?php esc_html_e( 'SEO', 'kloos-newsroom-sync-receiver' ); ?></h2>
	<table class="form-table" role="presentation"><tbody>
		<tr>
			<th scope="row"><label for="wns-seo"><?php esc_html_e( 'SEO plugin to write to', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td>
				<select id="wns-seo" name="<?php echo esc_attr( $field( 'seo_provider' ) ); ?>" aria-describedby="wns-seo-help">
					<?php
					foreach ( array(
						'auto'      => __( 'Automatic (by priority)', 'kloos-newsroom-sync-receiver' ),
						'rank_math' => 'Rank Math',
						'yoast'     => 'Yoast SEO',
						'none'      => __( 'None (skip SEO fields)', 'kloos-newsroom-sync-receiver' ),
					) as $value => $label ) :
						?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['seo_provider'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description" id="wns-seo-help">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: Rank Math state, 2: Yoast state. */
							__( 'Detected: Rank Math %1$s, Yoast SEO %2$s. Only one is ever written to.', 'kloos-newsroom-sync-receiver' ),
							$seo['rank_math'] ? __( 'active', 'kloos-newsroom-sync-receiver' ) : __( 'not active', 'kloos-newsroom-sync-receiver' ),
							$seo['yoast'] ? __( 'active', 'kloos-newsroom-sync-receiver' ) : __( 'not active', 'kloos-newsroom-sync-receiver' )
						)
					);
					?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Priority when both are active', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td><fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Priority when both SEO plugins are active', 'kloos-newsroom-sync-receiver' ); ?></legend>
				<?php $first = (string) ( $settings['seo_priority'][0] ?? 'rank_math' ); ?>
				<label><input type="radio" name="<?php echo esc_attr( $field( 'seo_priority' ) ); ?>" value="rank_math,yoast" <?php checked( 'rank_math', $first ); ?>> <?php esc_html_e( 'Rank Math first', 'kloos-newsroom-sync-receiver' ); ?></label><br>
				<label><input type="radio" name="<?php echo esc_attr( $field( 'seo_priority' ) ); ?>" value="yoast,rank_math" <?php checked( 'yoast', $first ); ?>> <?php esc_html_e( 'Yoast SEO first', 'kloos-newsroom-sync-receiver' ); ?></label>
			</fieldset></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Empty values and canonical URL', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td><fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'SEO details', 'kloos-newsroom-sync-receiver' ); ?></legend>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'clear_empty_seo' ) ); ?>" value="1" <?php checked( ! empty( $settings['clear_empty_seo'] ) ); ?>> <?php esc_html_e( 'Clear local SEO fields when the central fields are empty', 'kloos-newsroom-sync-receiver' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off by default: an empty central value never erases what is stored here.', 'kloos-newsroom-sync-receiver' ); ?></p>
				<br>
				<?php
				foreach ( array(
					'local'   => __( 'Local URL (plugin default)', 'kloos-newsroom-sync-receiver' ),
					'central' => __( 'Central URL', 'kloos-newsroom-sync-receiver' ),
					'none'    => __( 'Do not modify', 'kloos-newsroom-sync-receiver' ),
				) as $value => $label ) :
					?>
					<label><input type="radio" name="<?php echo esc_attr( $field( 'canonical_behavior' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['canonical_behavior'], $value ); ?>> <?php echo esc_html( $label ); ?></label><br>
				<?php endforeach; ?>
			</fieldset></td>
		</tr>
	</tbody></table>

	<h2><?php esc_html_e( 'Security and limits', 'kloos-newsroom-sync-receiver' ); ?></h2>
	<table class="form-table" role="presentation"><tbody>
		<tr>
			<th scope="row"><label for="wns-age"><?php esc_html_e( 'Maximum request age (seconds)', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td><input type="number" id="wns-age" name="<?php echo esc_attr( $field( 'max_request_age' ) ); ?>" min="30" max="3600" class="small-text" value="<?php echo esc_attr( (string) $settings['max_request_age'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Replay protection', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $field( 'replay_protection' ) ); ?>" value="1" <?php checked( ! empty( $settings['replay_protection'] ) ); ?>> <?php esc_html_e( 'Reject a request ID that was already processed', 'kloos-newsroom-sync-receiver' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="wns-rate"><?php esc_html_e( 'Requests per minute', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td>
				<input type="number" id="wns-rate" name="<?php echo esc_attr( $field( 'rate_limit_per_minute' ) ); ?>" min="0" class="small-text" value="<?php echo esc_attr( (string) $settings['rate_limit_per_minute'] ); ?>" aria-describedby="wns-rate-help">
				<p class="description" id="wns-rate-help"><?php esc_html_e( 'Per source site. 0 turns the limit off.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="wns-image"><?php esc_html_e( 'Maximum image size (MB)', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td><input type="number" id="wns-image" name="<?php echo esc_attr( $field( 'max_image_size_mb' ) ); ?>" min="1" max="100" class="small-text" value="<?php echo esc_attr( (string) $settings['max_image_size_mb'] ); ?>"></td>
		</tr>
	</tbody></table>

	<h2><?php esc_html_e( 'Logs and data', 'kloos-newsroom-sync-receiver' ); ?></h2>
	<table class="form-table" role="presentation"><tbody>
		<tr>
			<th scope="row"><label for="wns-retention"><?php esc_html_e( 'Log retention', 'kloos-newsroom-sync-receiver' ); ?></label></th>
			<td>
				<select id="wns-retention" name="<?php echo esc_attr( $field( 'log_retention_days' ) ); ?>">
					<?php
					foreach ( array(
						7  => __( '7 days', 'kloos-newsroom-sync-receiver' ),
						30 => __( '30 days', 'kloos-newsroom-sync-receiver' ),
						90 => __( '90 days', 'kloos-newsroom-sync-receiver' ),
						0  => __( 'Unlimited', 'kloos-newsroom-sync-receiver' ),
					) as $days => $label ) :
						?>
						<option value="<?php echo esc_attr( (string) $days ); ?>" <?php selected( (int) $settings['log_retention_days'], $days ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Uninstall', 'kloos-newsroom-sync-receiver' ); ?></th>
			<td>
				<label><input type="checkbox" name="<?php echo esc_attr( $field( 'delete_data_on_uninstall' ) ); ?>" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Delete plugin data when the plugin is deleted', 'kloos-newsroom-sync-receiver' ); ?></label>
				<p class="description"><?php esc_html_e( 'Removes the key, settings, mapping and logs. Imported articles, images and categories are never deleted.', 'kloos-newsroom-sync-receiver' ); ?></p>
			</td>
		</tr>
	</tbody></table>

	<?php submit_button(); ?>
</form>
