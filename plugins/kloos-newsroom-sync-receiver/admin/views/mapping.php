<?php
/**
 * Category mapping view (SPEC §47).
 *
 * @package WPNewsSync\Receiver
 *
 * @var array<string, string> $rows Central categories (slug => name).
 * @var array<string, int>    $map  Current mapping (central slug => local term ID).
 */

use WPNewsSync\Receiver\Admin_Actions;

defined( 'ABSPATH' ) || exit;

/**
 * Prints a select with the local categories (escaped by wp_dropdown_categories()).
 *
 * @param string $name     Field name.
 * @param string $id       Element ID.
 * @param int    $selected Selected term ID.
 * @return void
 */
$dropdown = static function ( string $name, string $id, int $selected ): void {
	wp_dropdown_categories(
		array(
			'name'              => $name,
			'id'                => $id,
			'selected'          => $selected,
			'hide_empty'        => 0,
			'hierarchical'      => 1,
			'show_option_none'  => __( 'Automatic (match by slug or name)', 'kloos-newsroom-sync-receiver' ),
			'option_none_value' => 0,
			'echo'              => 1,
			'orderby'           => 'name',
		)
	);
};
?>
<h1><?php esc_html_e( 'Category mapping', 'kloos-newsroom-sync-receiver' ); ?></h1>
<p><?php esc_html_e( 'An explicit mapping wins over automatic matching. Central categories appear here after the first article of that category has been received.', 'kloos-newsroom-sync-receiver' ); ?></p>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="knsrcv_save_mapping">
	<?php Admin_Actions::nonce_field( 'save_mapping' ); ?>

	<table class="wp-list-table widefat striped">
		<caption class="screen-reader-text"><?php esc_html_e( 'Central categories and the local category each one maps to', 'kloos-newsroom-sync-receiver' ); ?></caption>
		<thead><tr>
			<th scope="col"><?php esc_html_e( 'Central category', 'kloos-newsroom-sync-receiver' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Local category', 'kloos-newsroom-sync-receiver' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $rows ) : ?>
			<tr><td colspan="2"><?php esc_html_e( 'No central categories seen yet. You can add one below.', 'kloos-newsroom-sync-receiver' ); ?></td></tr>
		<?php endif; ?>
		<?php $i = 0; ?>
		<?php foreach ( $rows as $slug => $label ) : ?>
			<?php ++$i; ?>
			<tr>
				<th scope="row">
					<label for="wns-map-<?php echo (int) $i; ?>"><?php echo esc_html( $label ); ?></label>
					<br><code><?php echo esc_html( (string) $slug ); ?></code>
				</th>
				<td><?php $dropdown( 'map[' . $slug . ']', 'wns-map-' . $i, (int) ( $map[ $slug ] ?? 0 ) ); ?></td>
			</tr>
		<?php endforeach; ?>
			<tr>
				<th scope="row"><label for="wns-new-slug"><?php esc_html_e( 'Add a central category by slug', 'kloos-newsroom-sync-receiver' ); ?></label></th>
				<td>
					<input type="text" id="wns-new-slug" name="new_slug" class="regular-text code" placeholder="politica">
					<label for="wns-new-term" class="screen-reader-text"><?php esc_html_e( 'Local category for the new row', 'kloos-newsroom-sync-receiver' ); ?></label>
					<?php $dropdown( 'new_term', 'wns-new-term', 0 ); ?>
				</td>
			</tr>
		</tbody>
	</table>

	<?php submit_button( __( 'Save mapping', 'kloos-newsroom-sync-receiver' ), 'primary', 'submit', true, array( 'id' => 'wns-submit-mapping' ) ); ?>
</form>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wns-inline-form">
	<input type="hidden" name="action" value="knsrcv_auto_match">
	<?php Admin_Actions::nonce_field( 'auto_match' ); ?>
	<?php submit_button( __( 'Auto match categories', 'kloos-newsroom-sync-receiver' ), 'secondary', 'submit', false, array( 'id' => 'wns-submit-auto' ) ); ?>
	<span class="description"><?php esc_html_e( 'Fills the empty rows by slug or name, ignoring case and diacritics. Ambiguous matches are skipped.', 'kloos-newsroom-sync-receiver' ); ?></span>
</form>
