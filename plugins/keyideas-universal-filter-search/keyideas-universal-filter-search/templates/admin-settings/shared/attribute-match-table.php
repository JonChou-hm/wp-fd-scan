<?php
/**
 * Attribute match table body, shared by Data Scanner and Setup Wizard step 2.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, string>> $match_rows               Attribute match rows.
 *     @type bool                               $show_found_source       Render the Found source column. Default false.
 *     @type bool                               $show_match_status       Render the Match status badge column. Default false.
 *     @type bool                               $show_source_type_actions Render the 3-way Action branch (Wizard). Default false.
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_show_found_source        = ! empty( $args['show_found_source'] );
$kufs_show_match_status        = ! empty( $args['show_match_status'] );
$kufs_show_source_type_actions = ! empty( $args['show_source_type_actions'] );
$kufs_can_create_sources = true;
?>
<table class="widefat striped kufs-table">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Filter', 'keyideas-universal-filter-search' ); ?></th>
			<th><?php esc_html_e( 'Source', 'keyideas-universal-filter-search' ); ?></th>
			<?php if ( $kufs_show_found_source ) : ?>
				<th><?php esc_html_e( 'Found source', 'keyideas-universal-filter-search' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Match type', 'keyideas-universal-filter-search' ); ?></th>
			<?php if ( $kufs_show_match_status ) : ?>
				<th><?php esc_html_e( 'Match', 'keyideas-universal-filter-search' ); ?></th>
			<?php endif; ?>
			<th><?php esc_html_e( 'Action', 'keyideas-universal-filter-search' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $args['match_rows'] as $kufs_row ) : ?>
			<tr>
				<td><?php echo esc_html( $kufs_row['label'] ); ?></td>
				<td><code><?php echo esc_html( $kufs_row['source_key'] ); ?></code></td>
				<?php if ( $kufs_show_found_source ) : ?>
					<td><?php echo $kufs_row['found_key'] ? '<code>' . esc_html( $kufs_row['found_key'] ) . '</code>' : '&mdash;'; ?></td>
				<?php endif; ?>
				<td><?php echo esc_html( $kufs_row['match_type'] ); ?></td>
				<?php if ( $kufs_show_match_status ) : ?>
					<td><span class="kufs-badge kufs-badge--<?php echo esc_attr( 'ready' === $kufs_row['tone'] ? 'success' : 'error' ); ?>"><?php echo esc_html( $kufs_row['match'] ); ?></span></td>
				<?php endif; ?>
				<td>
					<?php if ( ! $kufs_can_create_sources && 'ready' !== $kufs_row['tone'] ) : ?>
						<span class="kufs-badge kufs-badge--neutral"><?php esc_html_e( 'Source creation unavailable', 'keyideas-universal-filter-search' ); ?></span>
					<?php elseif ( $kufs_show_source_type_actions ) : ?>
						<?php if ( 'ready' === $kufs_row['tone'] ) : ?>
							<input type="hidden" name="source_overrides[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>]" value="<?php echo esc_attr( $kufs_row['found_key'] ); ?>" />
							<span class="kufs-badge kufs-badge--success"><?php esc_html_e( 'Using match', 'keyideas-universal-filter-search' ); ?></span>
						<?php elseif ( 'attribute' === $kufs_row['source_type'] ) : ?>
							<label class="kufs-checkbox-action" data-kufs-create-attribute-row data-kufs-filter-key="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>">
								<input type="checkbox" name="create_attribute_filters[]" value="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" checked data-kufs-create-attribute-input />
								<span data-kufs-create-attribute-label><?php esc_html_e( 'Queued for creation', 'keyideas-universal-filter-search' ); ?></span>
							</label>
						<?php else : ?>
							<input type="hidden" name="suggestion_filters[]" value="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" data-kufs-suggestion-input disabled />
							<button type="button" class="kufs-pill-outline" data-kufs-save-suggestion><?php esc_html_e( 'Save suggestion', 'keyideas-universal-filter-search' ); ?></button>
						<?php endif; ?>
					<?php else : ?>
						<?php if ( 'ready' === $kufs_row['tone'] ) : ?>
							<span class="kufs-badge kufs-badge--success"><?php esc_html_e( 'Using Match', 'keyideas-universal-filter-search' ); ?></span>
						<?php else : ?>
							<label class="kufs-checkbox-action">
								<input type="checkbox" name="create_attribute_filters[]" value="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" checked data-kufs-checkbox-label-toggle />
								<span
									data-kufs-checkbox-checked-text="<?php echo esc_attr__( 'Queued for creation', 'keyideas-universal-filter-search' ); ?>"
									data-kufs-checkbox-unchecked-text="<?php echo esc_attr__( 'Create source', 'keyideas-universal-filter-search' ); ?>"
								><?php esc_html_e( 'Queued for creation', 'keyideas-universal-filter-search' ); ?></span>
							</label>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
