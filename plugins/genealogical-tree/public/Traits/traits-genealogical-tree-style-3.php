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

trait Genealogical_Tree_Style_3
{
    /**
     * It's a recursive function that prints out a tree of categories.
     *
     * @param  array      $chills The childs of the current category.
     * @param  object     $setting The setting array.
     * @param  int|string $gen The generation of the current category.
     * @param  array      $checker This is an array that contains all the categories that have been displayed.
     * @param  string     $collapsible_style This is the CSS that will be applied to the childs ul.
     * @param  int        $depth Recursion depth.
     *
     * @return void
     *
     * @since    1.0.0
     */
    public function tree_style3__childs(
        $chills,
        $setting,
        $gen = 0,
        $checker = array(),
        $collapsible_style = '',
        $depth = 0
    ) {
        ?>
		<ul class="childs" style="<?php 
        echo esc_attr( $collapsible_style );
        ?>">
			<?php 
        foreach ( (array) $chills as $key => $chill ) {
            ?>
				<?php 
            $chill = absint( $chill );
            ?>
				<?php 
            if ( $chill && !in_array( $chill, $checker, true ) ) {
                ?>
					<?php 
                $this->tree_style3__premium_only(
                    $chill,
                    $setting,
                    $gen,
                    $checker,
                    $depth
                );
                ?>
				<?php 
            }
            ?>
			<?php 
        }
        ?>
		</ul>
		<?php 
    }

}