<?php
/**
 * Smart Search: Performance tab (suggestion cache, script loading and, when available, the search index).
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<string, mixed>                $settings            Saved Smart Search settings with defaults.
 *     @type array<string, array<string,string>> $performance_options Choices: cacheMinutes, assetLoading.
 *     @type array<string, mixed>                $index               Search index status, or empty.
 *     @type string                              $action_url          admin-post.php URL (used when JavaScript is off).
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_settings = $args['settings'];
$kufs_options  = $args['performance_options'];
?>
<form method="post" action="<?php echo esc_url( $args['action_url'] ); ?>" class="kufs-search-performance" data-kufs-search-performance>
	<?php wp_nonce_field( 'kufs_save_smart_search_settings' ); ?>
	<input type="hidden" name="action" value="kufs_save_smart_search_settings" />

	<?php
?>

	<div class="kufs-summary-panel kufs-filter-set-meta">
		<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Speed', 'keyideas-universal-filter-search' ); ?></h3>
		<div class="kufs-filter-set-grid">
			<label class="kufs-field">
				<span><?php esc_html_e( 'Remember search results for', 'keyideas-universal-filter-search' ); ?></span>
				<select name="cache_minutes">
					<?php foreach ( $kufs_options['cacheMinutes'] as $kufs_value => $kufs_label ) : ?>
						<option value="<?php echo esc_attr( (string) $kufs_value ); ?>" <?php selected( (string) $kufs_settings['cacheMinutes'], (string) $kufs_value ); ?>><?php echo esc_html( $kufs_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="kufs-field">
				<span><?php esc_html_e( 'Load search scripts', 'keyideas-universal-filter-search' ); ?></span>
				<select name="asset_loading">
					<?php foreach ( $kufs_options['assetLoading'] as $kufs_value => $kufs_label ) : ?>
						<option value="<?php echo esc_attr( $kufs_value ); ?>" <?php selected( $kufs_settings['assetLoading'], $kufs_value ); ?>><?php echo esc_html( $kufs_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<p class="description"><?php esc_html_e( 'When many shoppers search the same word, the dropdown answers from memory instead of searching again. Saving a product, rule or setting clears it.', 'keyideas-universal-filter-search' ); ?></p>
		<p class="description"><?php esc_html_e( 'Choose "On every page" only if your search box is added in a way Smart Search cannot detect, such as inside a page builder popup.', 'keyideas-universal-filter-search' ); ?></p>
	</div>

	<div class="kufs-filter-sets-form-actions">
		<button type="submit" class="kufs-btn-primary"><?php esc_html_e( 'Save settings', 'keyideas-universal-filter-search' ); ?></button>
	</div>
</form>
