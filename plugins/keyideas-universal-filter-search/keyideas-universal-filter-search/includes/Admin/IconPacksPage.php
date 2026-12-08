<?php
/**
 * Icon pack manager page.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Renders available icon packs.
 */
class IconPacksPage {

	/**
	 * Render the icon pack manager.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'keyideas-universal-filter-search' ) );
		}

		$packs          = \kufs_get_icon_packs();
		$can_manage_custom = false;
		$description       = __( 'Browse the icons available to icon-based product filter controls.', 'keyideas-universal-filter-search' );
$editable_packs = array_filter(
			$packs,
			static function ( $pack ) use ( $can_manage_custom ) {
				return $can_manage_custom && empty( $pack['builtin'] );
			}
		);
		$stats          = self::get_icon_pack_stats( $packs );
?>
		<div class="wrap kufs-admin-page kufs-admin-surface">
			<div class="kufs-page-heading">
				<div>
					<h1><?php esc_html_e( 'Icon Packs', 'keyideas-universal-filter-search' ); ?></h1>
					<p><?php echo esc_html( $description ); ?></p>
				</div>
			</div>

			<?php
?>

			<?php
?>

			<?php
			kufs_render_admin_template(
				'admin-settings/icon-packs/icon-packs',
				array(
					'stats'             => $stats,
					'can_manage_custom' => $can_manage_custom,
					'editable_packs'    => $editable_packs,
					'packs'             => $packs,
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Return icon pack summary counts.
	 *
	 * @param array<string, array<string, mixed>> $packs Icon packs.
	 * @return array<string, int>
	 */
	private static function get_icon_pack_stats( $packs ) {
		$stats = array(
			'packs'    => count( $packs ),
			'custom'   => 0,
			'built_in' => 0,
			'icons'    => 0,
		);

		foreach ( $packs as $pack ) {
			if ( ! empty( $pack['builtin'] ) ) {
				$stats['built_in']++;
			} else {
				$stats['custom']++;
			}

			$stats['icons'] += ! empty( $pack['icons'] ) && is_array( $pack['icons'] ) ? count( $pack['icons'] ) : 0;
		}

		return $stats;
	}
}
