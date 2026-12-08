<?php

/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://wpbacking.com/
 * @since      1.0.0
 *
 * @package    Easy_Floating_Video
 * @subpackage Easy_Floating_Video/admin/partials
 */
?>

<!-- This file should primarily consist of HTML with a little bit of PHP. -->

<div class="wrap" id="fvadd-integration">

	<h1 class="wp-heading-inline"> <?php echo esc_html( __( 'Floating Video', 'floating-video-fvadd' ) ); ?> </h1>
		<?php
			if ( current_user_can('editor') || current_user_can('administrator') ) {
			echo '<a href="?page=fvadd-new" class="page-title-action">'. esc_html(__( 'Add New', 'floating-video-fvadd' )). '</a>';
			}
			?>
	<form id="events-filter" method="get">
		 <input type="hidden" name="page" value="<?php echo sanitize_key($_REQUEST['page']) ?>" />
		<?php
			$fvaddListTable = new fvadd_list_table();
	        $fvaddListTable->prepare_items();
		?>
		<hr class="wp-header-end">

		<?php $fvaddListTable->display(); ?>
	</form>

</div>