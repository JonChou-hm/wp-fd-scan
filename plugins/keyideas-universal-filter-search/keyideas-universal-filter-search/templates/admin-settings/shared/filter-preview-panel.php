<?php
/**
 * Reusable live "Filter Preview" sidebar shell, shared by Filter Sets edit and Setup Wizard step 4.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type string $wrapper_tag     'aside' or 'div' — outer element tag.
 *     @type string $wrapper_class   Extra modifier class(es) appended after 'kufs-summary-panel kufs-builder-preview-panel'.
 *     @type bool   $show_label_icon Whether to render an icon beside each row label.
 *     @type string $description     Pre-translated description text under the preview.
 *     @type array<int, array<string, mixed>> $rows {
 *         @type string $key           Row key for data-kufs-sidebar-preview-filter.
 *         @type string $label         Filter label.
 *         @type bool   $hidden        Whether to add the is-hidden class to this row.
 *         @type mixed  $preview_terms Raw preview terms (wp_json_encode'd here).
 *         @type string $control_html  Pre-rendered, already-escaped inner control markup.
 *     }
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_wrapper_tag = 'aside' === $args['wrapper_tag'] ? 'aside' : 'div';
?>
<?php if ( 'aside' === $kufs_wrapper_tag ) { echo '<aside'; } else { echo '<div'; } ?> class="kufs-summary-panel kufs-builder-preview-panel<?php echo $args['wrapper_class'] ? ' ' . esc_attr( $args['wrapper_class'] ) : ''; ?>">
	<div class="kufs-builder-preview-panel__head">
		<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Filter Preview', 'keyideas-universal-filter-search' ); ?></h3>
	</div>
	<aside class="kufs-sidebar-preview kufs-sidebar-preview--embedded" aria-label="<?php esc_attr_e( 'Filter sidebar preview', 'keyideas-universal-filter-search' ); ?>">
		<div class="kufs-sidebar-preview__form">
			<?php foreach ( $args['rows'] as $kufs_row ) : ?>
				<div class="kufs-sidebar-preview__filter<?php echo $kufs_row['hidden'] ? ' is-hidden' : ''; ?>" data-kufs-sidebar-preview-filter="<?php echo esc_attr( $kufs_row['key'] ); ?>" data-kufs-preview-terms="<?php echo esc_attr( wp_json_encode( $kufs_row['preview_terms'] ) ); ?>">
					<div class="kufs-sidebar-preview__label">
						<span data-kufs-preview-title><?php echo esc_html( $kufs_row['label'] ); ?></span>
						<?php if ( $args['show_label_icon'] ) : ?>
							<?php if ( ! empty( $kufs_row['label_icon_set'] ) && ! empty( $kufs_row['label_icon_name'] ) ) : ?>
								<span class="kufs-sidebar-preview__label-icon" aria-hidden="true"><?php echo wp_kses_post( \kufs_get_icon_asset_markup( $kufs_row['label_icon_set'], $kufs_row['label_icon_name'] ) ); ?></span>
							<?php else : ?>
								<span class="dashicons dashicons-arrow-up-alt2"></span>
							<?php endif; ?>
						<?php endif; ?>
					</div>
					<div class="kufs-sidebar-preview__body">
						<?php echo wp_kses( $kufs_row['control_html'], kufs_get_allowed_html() ); ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</aside>
	<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
<?php if ( 'aside' === $kufs_wrapper_tag ) { echo '</aside>'; } else { echo '</div>'; } ?>
