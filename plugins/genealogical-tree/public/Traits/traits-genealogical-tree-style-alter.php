<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://wordpress.org/plugins/genealogical-tree
 * @since      1.0.0
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/admin
 */

namespace Zqe\Traits;

trait Genealogical_Tree_Style_Alter {

	/**
	 * Get display members for shortcode
	 *
	 * @param  mixed $tree tree.
	 * @param  mixed $setting setting.
	 * @param  mixed $gen gen.
	 * @param  array $path  The people already on the current ancestor line (a cycle in the data renders once).
	 * @param  int   $depth Recursion depth, hard-capped at 50.
	 *
	 * @return void
	 *
	 * @since    1.0.0
	 */
	public function tree_style_alter( $tree, $setting, $gen = 0, $path = array(), $depth = 0 ) {

		$tree = absint( $tree );

		if ( ! $tree || $depth > 50 || in_array( $tree, (array) $path, true ) || ! gt_is_visible_member( $tree ) ) {
			return;
		}

		$path   = (array) $path;
		$path[] = $tree;
		$depth++;

		$gen--;

		if ( 0 === $gen ) {
			$gen--;
		}

		if ( (int) abs( $gen ) > 2 ) {
			if ( gt_fs()->is_not_paying() && ! gt_fs()->is_trial() ) {
				return;
			}
		}

		if ( '-1' !== (string) $setting->generation_number_ancestor && 0 !== (int) $setting->generation_number_ancestor ) {
			if ( (int) abs( $gen ) > (int) $setting->generation_number_ancestor ) {
				return;
			}
		}

		// First parent family of this person (rows may be legacy scalars or nested arrays).
		$family_id = 0;

		foreach ( (array) get_post_meta( $tree, 'famc' ) as $fam ) {
			if ( is_array( $fam ) ) {
				$fam = isset( $fam['famc'] ) ? $fam['famc'] : 0;
				if ( is_array( $fam ) ) {
					$fam = isset( $fam['famc'] ) ? $fam['famc'] : 0;
				}
			}
			$fam = is_scalar( $fam ) ? absint( $fam ) : 0;
			if ( $fam && gt_is_visible_post( $fam, 'gt-family' ) ) {
				$family_id = $fam;
				break;
			}
		}

		$father   = $family_id ? absint( get_post_meta( $family_id, 'husb', true ) ) : 0;
		$mother   = $family_id ? absint( get_post_meta( $family_id, 'wife', true ) ) : 0;
		$families = array( 1 );

		if ( $father && gt_is_visible_member( $father ) ) {
			?>
			<li class="parent father">
				<ul class="parents">
				<?php $this->tree_style_alter( $father, $setting, $gen, $path, $depth ); ?>
				</ul>
				<?php $this->ind_style( $father, $setting, $gen, $families, 'alter' ); ?>
			</li>
			<?php
		}
		if ( $mother && gt_is_visible_member( $mother ) ) {
			?>
			<li class="parent mother">
				<ul class="parents">
				<?php $this->tree_style_alter( $mother, $setting, $gen, $path, $depth ); ?>
				</ul>
				<?php $this->ind_style( $mother, $setting, $gen, $families, 'alter' ); ?>
			</li>
			<?php
		}
	}

}
