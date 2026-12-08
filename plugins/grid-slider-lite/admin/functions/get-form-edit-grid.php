<?php 
if( !defined( 'ABSPATH') ) { exit(); }

function cyt_get_form_edit_grid( $edit_slider, $grid_itens, $grid ){ 

$grid_layout = $grid_itens [$grid]['property']['grid_layout'];
$grid_type = $grid_itens [$grid]['property']['grid_type'];
$grid_status = $grid_itens [$grid]['property']['grid_status'];

$grid_count = cyt_itens_grid_count($grid_layout); // get number of grids for the grid
// Settings 
$grid_settings = cyt_get_grid_settings($edit_slider);

 for ($x = 1; $x <= $grid_count; $x++) { 		
	?>
	  
	  <div class="p-0<?php echo $x; ?> <?php if($grid_count == $x){ echo 'p-final'; } ?>">
		<?php echo cyt_form_edit_grid_type( $grid_itens, $grid, $grid_type, $grid_settings, $x ); ?>	  
	  </div>
	  
	<?php } ?>


<?php

}