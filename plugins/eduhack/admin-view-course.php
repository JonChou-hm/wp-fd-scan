<?php

global $eduhack_message;

$course_id = (int)$_GET['course'];

?>

<style>
#eduhack-grid .module { border-radius:6px; padding:8px 12px; margin:6px; width:110px; min-height:34px; text-align:center; }
#eduhack-grid .module a { color:#fff; }

.eduhack-list { min-width:400px; border-collapse:collapse }
.eduhack-list th { color:#fff; background:#555; }
.eduhack-list tr.altrow td { background:#eee; }
.eduhack-list td { padding:6px; }
</style>

<div class="wrap">
		
	<div id="icon-plugins" class="icon32"><br></div>

	<h2>EduHack - <?php _e('View Course', 'eduhack') ?>
		<a href="admin.php?page=eduhack-add-new-module&course=<?php echo $course_id ?>" class="add-new-h2"><?php _e('Add Module', 'eduhack') ?></a>
		<a href="admin.php?page=eduhack-add-level&course=<?php echo $course_id ?>" class="add-new-h2"><?php _e('Add Level', 'eduhack') ?></a>
		
		<?php if( !isset($_GET['showgrid']) ) { ?>
			<a href="admin.php?page=eduhack-view-course&course=<?php echo $course_id ?>&showgrid=1" class="add-new-h2"><?php _e('View Grid', 'eduhack') ?></a>
		<?php } else { ?>
			<a href="admin.php?page=eduhack-view-course&course=<?php echo $course_id ?>" class="add-new-h2"><?php _e('View as List', 'eduhack') ?></a>
		<?php } ?>
	</h2>
	
	<?php if(isset($_GET['message'])) { ?>
		<div class="updated"> 
			<p><strong><?php _e('Settings saved.', 'eduhack') ?></strong></p>
		</div>
	<?php } ?>
	
	<?php if(isset($eduhack_message)) { ?>
		<div class="updated"> 
			<p><?php echo $eduhack_message ?></p>
		</div>
	<?php } ?>
	
	<div>&nbsp;</div>
	
	<?php if( isset($_GET['showgrid']) ) 
		eduhack_showgrid( $course_id );
	else
		eduhack_showlist( $course_id ); ?>
	
</div>

