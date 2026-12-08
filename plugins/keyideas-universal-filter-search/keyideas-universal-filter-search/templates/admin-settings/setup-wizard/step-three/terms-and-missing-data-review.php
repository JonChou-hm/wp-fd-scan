<?php
/**
 * Setup Wizard step 3: terms and missing data review.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, mixed>>  $term_mapping_rows         Term mapping rows.
 *     @type array<string, array<int, string>> $term_suggestions          Suggested starter terms keyed by filter label.
 *     @type bool                              $create_missing_attributes Whether the "create missing attributes" toggle is checked.
 *     @type bool                              $create_missing_terms      Whether the "create missing terms" toggle is checked.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<?php
?>

<h2 class="kufs-settings-heading"><?php esc_html_e( 'Review terms and missing data', 'keyideas-universal-filter-search' ); ?></h2>
<p class="kufs-settings-description"><?php esc_html_e( 'Choose whether setup should create missing WooCommerce attributes and starter terms. Nothing is created unless enabled here.', 'keyideas-universal-filter-search' ); ?></p>

<?php
kufs_render_admin_template(
	'admin-settings/shared/term-mapping-table',
	array(
		'term_rows'            => $args['term_mapping_rows'],
		'show_suggested_label' => true,
		'show_review_action'   => true,
	)
);
?>

<div class="kufs-split">
	<div class="kufs-summary-panel">
		<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Creation options', 'keyideas-universal-filter-search' ); ?></h3>
		<label class="kufs-toggle-row">
			<input type="checkbox" name="create_missing_attributes" value="1" <?php checked( true, $args['create_missing_attributes'] ); ?> />
			<span><?php esc_html_e( 'Create missing WooCommerce attributes for selected filters', 'keyideas-universal-filter-search' ); ?></span>
		</label>
		<label class="kufs-toggle-row">
			<input type="checkbox" name="create_missing_terms" value="1" <?php checked( true, $args['create_missing_terms'] ); ?> />
			<span><?php esc_html_e( 'Create starter terms inside matched or newly created attributes', 'keyideas-universal-filter-search' ); ?></span>
		</label>
	</div>
	<div class="kufs-summary-panel">
		<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Suggested starter terms', 'keyideas-universal-filter-search' ); ?></h3>
		<?php foreach ( $args['term_suggestions'] as $kufs_filter_label => $kufs_terms ) : ?>
			<p><strong><?php echo esc_html( $kufs_filter_label ); ?>:</strong> <?php echo esc_html( implode( ', ', array_slice( $kufs_terms, 0, 6 ) ) ); ?></p>
		<?php endforeach; ?>
	</div>
</div>

<?php
?>
