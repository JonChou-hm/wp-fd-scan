<?php
/**
 * Icon Packs page body: asset library stats and the available icon packs.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<string, int>                   $stats             Pack/icon counts (packs, custom, built_in, icons).
 *     @type bool                                  $can_manage_custom Whether custom icon pack management is available.
 *     @type array<string, array<string, mixed>>   $editable_packs    Custom, non-builtin packs keyed by slug.
 *     @type array<string, array<string, mixed>>   $packs             All icon packs keyed by slug.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="kufs-icon-assets-library kufs-overview-card">
	<div class="kufs-overview-card__header">
		<div>
			<h2 class="kufs-card-title"><?php esc_html_e( 'Icon asset library', 'keyideas-universal-filter-search' ); ?></h2>
			<p class="kufs-card-description"><?php esc_html_e( 'Organize reusable SVG and WebP icons for filter controls.', 'keyideas-universal-filter-search' ); ?></p>
		</div>
	</div>

	<div class="kufs-metric-grid kufs-metric-grid--4">
		<div class="kufs-metric">
			<span class="dashicons dashicons-screenoptions"></span>
			<strong><?php echo esc_html( (string) $args['stats']['packs'] ); ?></strong>
			<small><?php esc_html_e( 'Total packs', 'keyideas-universal-filter-search' ); ?></small>
		</div>
		<div class="kufs-metric">
			<span class="dashicons dashicons-admin-customizer"></span>
			<strong><?php echo esc_html( (string) $args['stats']['custom'] ); ?></strong>
			<small><?php esc_html_e( 'Custom packs', 'keyideas-universal-filter-search' ); ?></small>
		</div>
		<div class="kufs-metric">
			<span class="dashicons dashicons-lock"></span>
			<strong><?php echo esc_html( (string) $args['stats']['built_in'] ); ?></strong>
			<small><?php esc_html_e( 'Built-in packs', 'keyideas-universal-filter-search' ); ?></small>
		</div>
		<div class="kufs-metric">
			<span class="dashicons dashicons-format-image"></span>
			<strong><?php echo esc_html( (string) $args['stats']['icons'] ); ?></strong>
			<small><?php esc_html_e( 'Available icons', 'keyideas-universal-filter-search' ); ?></small>
		</div>
	</div>
</div>

<?php
/**
 * Fires before the "Available icon packs" accordion.
 *
 * Extensions can render additional icon pack tools here.
 *
 * @param array<string, array<string, mixed>> $editable_packs Custom, non-builtin packs keyed by slug.
 */
do_action( 'kufs_icon_packs_page_before_available_packs', $args['editable_packs'] );
?>

<div class="kufs-available-icon-packs">
	<?php
	ob_start();
	?>
	<?php if ( empty( $args['packs'] ) ) : ?>
		<p><?php esc_html_e( 'No icon packs were found.', 'keyideas-universal-filter-search' ); ?></p>
	<?php else : ?>
		<div class="kufs-icon-pack-grid">
			<?php foreach ( $args['packs'] as $kufs_pack_key => $kufs_pack ) : ?>
				<?php $kufs_pack_editable = $args['can_manage_custom'] && empty( $kufs_pack['builtin'] ); ?>
				<section class="kufs-icon-pack-card">
					<div class="kufs-icon-pack-card__head">
						<h4><?php echo esc_html( $kufs_pack['label'] ); ?></h4>
						<div class="kufs-icon-pack-card__meta">
							<span class="kufs-badge kufs-icon-pack-badge"><?php echo esc_html( $kufs_pack_key ); ?></span>
							<span class="kufs-badge kufs-icon-pack-badge">
								<?php
								printf(
									/* translators: %d: Icon count. */
									esc_html( _n( '%d icon', '%d icons', count( $kufs_pack['icons'] ), 'keyideas-universal-filter-search' ) ),
									absint( count( $kufs_pack['icons'] ) )
								);
								?>
							</span>
							<span class="kufs-badge kufs-icon-pack-badge">
								<?php echo ! empty( $kufs_pack['builtin'] ) ? esc_html__( 'Built-in', 'keyideas-universal-filter-search' ) : esc_html__( 'Custom', 'keyideas-universal-filter-search' ); ?>
							</span>
						</div>
					</div>
					<div class="kufs-icon-pack-icons">
						<?php if ( empty( $kufs_pack['icons'] ) ) : ?>
							<p class="description"><?php esc_html_e( 'No icons in this pack yet.', 'keyideas-universal-filter-search' ); ?></p>
						<?php endif; ?>
						<?php foreach ( $kufs_pack['icons'] as $kufs_icon ) : ?>
							<?php $kufs_modal_id = 'kufs-icon-modal-' . $kufs_pack_key . '-' . $kufs_icon['key']; ?>
							<div class="kufs-icon-pack-icon<?php echo $kufs_pack_editable ? ' kufs-icon-pack-icon--editable' : ''; ?>">
								<span class="kufs-icon-pack-icon__preview"><?php echo wp_kses_post( \kufs_get_icon_asset_markup( $kufs_pack_key, $kufs_icon['key'] ) ); ?></span>
								<small><?php echo esc_html( $kufs_icon['label'] ); ?></small>
								<?php
								/**
								 * Fires for each icon in an editable pack's grid.
								 *
								 * Extensions can render actions for editable icons here.
								 *
								 * @param string               $kufs_pack_key Icon pack key.
								 * @param array<string, mixed> $kufs_icon Icon row (key, label, ...).
								 * @param bool                 $kufs_pack_editable Whether this pack is editable.
								 * @param string               $kufs_modal_id Unique modal element ID.
								 */
								do_action( 'kufs_icon_pack_icon_actions', $kufs_pack_key, $kufs_icon, $kufs_pack_editable, $kufs_modal_id );
								?>
							</div>
						<?php endforeach; ?>
					</div>
					<?php
					/**
					 * Fires after each pack card's icon grid.
					 *
					 * Extensions can render additional pack actions here.
					 *
					 * @param string               $kufs_pack_key Icon pack key.
					 * @param array<string, mixed> $kufs_pack Pack row (label, storage, ...).
					 * @param bool                 $kufs_pack_editable Whether this pack is editable.
					 */
					do_action( 'kufs_icon_pack_card_footer', $kufs_pack_key, $kufs_pack, $kufs_pack_editable );
					?>
				</section>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php
	$kufs_available_packs_content = ob_get_clean();
	$kufs_available_packs_text    = __( 'Icons bundled with the plugin. Choose them for filter options in the filter set editor.', 'keyideas-universal-filter-search' );
kufs_render_admin_template(
		'admin-settings/shared/accordion',
		array(
			'id'           => 'kufs-accordion-available-packs',
			'title'        => __( 'Available icon packs', 'keyideas-universal-filter-search' ),
			'description'  => $kufs_available_packs_text,
			'badge'        => '',
			'default_open' => true,
			'content'      => $kufs_available_packs_content,
		)
	);
	?>
</div>
