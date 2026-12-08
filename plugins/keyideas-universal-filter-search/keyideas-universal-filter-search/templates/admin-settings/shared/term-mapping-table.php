<?php
/**
 * Term mapping table body, shared by Data Scanner and Setup Wizard step 3.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, string>> $term_rows          Term mapping rows.
 *     @type bool                              $show_suggested_label Render the Suggested label column. Default false.
 *     @type bool                              $show_review_action   Render the Wizard-only "review" action state. Default false.
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_show_suggested_label = ! empty( $args['show_suggested_label'] );
$kufs_show_review_action   = ! empty( $args['show_review_action'] );
?>
<table class="widefat striped kufs-table">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Attribute', 'keyideas-universal-filter-search' ); ?></th>
			<th><?php esc_html_e( 'Recommended term', 'keyideas-universal-filter-search' ); ?></th>
			<th><?php esc_html_e( 'Existing match', 'keyideas-universal-filter-search' ); ?></th>
			<th><?php esc_html_e( 'Match type', 'keyideas-universal-filter-search' ); ?></th>
			<?php if ( $kufs_show_suggested_label ) : ?>
				<th><?php esc_html_e( 'Suggested label', 'keyideas-universal-filter-search' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Action', 'keyideas-universal-filter-search' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $args['term_rows'] as $kufs_row ) : ?>
			<tr>
				<td><?php echo esc_html( $kufs_row['attribute'] ); ?></td>
				<td><?php echo esc_html( $kufs_row['recommended_term'] ); ?></td>
				<td><?php echo esc_html( $kufs_row['existing_match'] ); ?></td>
				<td><?php echo esc_html( $kufs_row['match_type'] ); ?></td>
				<?php if ( $kufs_show_suggested_label ) : ?>
					<td><?php echo esc_html( $kufs_row['suggested_label'] ); ?></td>
				<?php endif; ?>
				<td>
					<?php if ( 'use' === $kufs_row['action_key'] ) : ?>
						<span class="kufs-badge kufs-badge--success"><?php esc_html_e( 'Using Match', 'keyideas-universal-filter-search' ); ?></span>
					<?php elseif ( $kufs_show_review_action && 'review' === $kufs_row['action_key'] ) : ?>
						<label class="kufs-checkbox-action">
							<input type="checkbox" name="create_term_values[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>][]" value="<?php echo esc_attr( $kufs_row['recommended_term'] ); ?>" data-kufs-checkbox-label-toggle />
							<span
								data-kufs-checkbox-checked-text="<?php echo esc_attr__( 'Queued for creation', 'keyideas-universal-filter-search' ); ?>"
								data-kufs-checkbox-unchecked-text="<?php echo esc_attr__( 'Needs review', 'keyideas-universal-filter-search' ); ?>"
							><?php esc_html_e( 'Needs review', 'keyideas-universal-filter-search' ); ?></span>
						</label>
					<?php else : ?>
						<?php $kufs_is_queued = 'create' === $kufs_row['action_key']; ?>
						<label class="kufs-checkbox-action">
							<input type="checkbox" name="create_term_values[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>][]" value="<?php echo esc_attr( $kufs_row['recommended_term'] ); ?>" <?php checked( $kufs_is_queued ); ?> data-kufs-checkbox-label-toggle />
							<span
								data-kufs-checkbox-checked-text="<?php echo esc_attr__( 'Queued for creation', 'keyideas-universal-filter-search' ); ?>"
								data-kufs-checkbox-unchecked-text="<?php echo esc_attr__( 'Create source', 'keyideas-universal-filter-search' ); ?>"
							><?php echo esc_html( $kufs_is_queued ? __( 'Queued for creation', 'keyideas-universal-filter-search' ) : __( 'Create source', 'keyideas-universal-filter-search' ) ); ?></span>
						</label>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
