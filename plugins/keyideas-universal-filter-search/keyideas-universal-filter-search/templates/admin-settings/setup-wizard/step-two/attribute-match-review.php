<?php
/**
 * Setup Wizard step 2: match recommended attributes review.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, mixed>> $match_rows Attribute match rows.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<?php
?>

<h2 class="kufs-settings-heading"><?php esc_html_e( 'Match recommended attributes', 'keyideas-universal-filter-search' ); ?></h2>
<p class="kufs-settings-description"><?php esc_html_e( 'The plugin automatically checks exact source keys, text/slug similarity, and pattern-style matches before suggesting creation.', 'keyideas-universal-filter-search' ); ?></p>
<input type="hidden" name="match_strategy" value="auto" />

<?php
kufs_render_admin_template(
	'admin-settings/shared/attribute-match-table',
	array(
		'match_rows'               => $args['match_rows'],
		'show_found_source'        => true,
		'show_match_status'        => true,
		'show_source_type_actions' => true,
	)
);
?>

<?php
?>
