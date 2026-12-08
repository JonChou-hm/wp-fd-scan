<?php

$courses = eduhack_get_courses();

?>

<div class="wrap">
		
	<div id="icon-plugins" class="icon32"><br></div>

	<h2>EduHack - <?php _e('Courses', 'eduhack') ?>
		<a href="admin.php?page=eduhack-add-new-course" class="add-new-h2"><?php _e('Add New', 'eduhack') ?></a>
	</h2>
	
	<?php if(isset($_GET['message'])) { ?>
		<div id="setting-error-settings_updated" class="updated settings-error"> 
			<p><strong><?php _e('Select a course below...', 'eduhack') ?></strong></p>
		</div>
	<?php } ?>
	
	<?php if( !$courses ) { ?>
		<p><?php _e('No courses.'); ?></p>
	
	<?php } else { ?>
		
	<table class="wp-list-table widefat fixed pages" cellspacing="0">
	<thead>
	<tr>
		<!--th scope="col" id="cb" class="manage-column column-cb check-column">
			<label class="screen-reader-text" for="cb-select-all-1">Select All</label>
			<input id="cb-select-all-1" type="checkbox">
		</th-->
		<th scope="col" id="title" class="manage-column column-title sortable desc">&nbsp;&nbsp; <?php _e('Title'); ?></th>
		<th scope="col" id="author" class="manage-column column-author"><?php _e('Author'); ?></th>
		<th scope="col" id="date" class="manage-column column-date sortable asc"><?php _e('Date'); ?></th>
		<th scope="col" id="modules" class="manage-column column-date sortable asc"><?php _e('Modules', 'eduhack'); ?></th>
	</tr>
	</thead>

	<tbody id="the-list">
		<?php foreach ( $courses as $course ) { ?>
			<tr id="post-2" class="post-2 type-page status-publish hentry alternate iedit author-self" valign="top">
				<!--th scope="row" class="check-column">
					<label class="screen-reader-text" for="cb-select-2">Select Bio</label>
					<input id="cb-select-2" type="checkbox" name="post[]" value="2">
				</th-->
							
				<td class="post-title page-title column-title">
					<strong><a class="row-title" href="admin.php?page=eduhack-view-course&course=<?php echo $course->ID; ?>">
						<?php echo $course->post_title ?></a></strong>
					<div class="row-actions">
						<span class="edit"><a href="admin.php?page=eduhack-add-new-module&course=<?php echo $course->ID; ?>"><?php _e('Add Module', 'eduhack') ?></a> | </span>
						<span class="inline hide-if-no-js"><a href="?page=eduhack-add-new-course&course=<?php echo $course->ID; ?>" class="editinline" ><?php _e('Edit', 'eduhack') ?></a> | </span>
						<span class="view"><a href="<?php echo get_permalink($course->ID); ?>" target="_blank" rel="permalink"><?php _e('View', 'eduhack') ?></a> | </span>
						<!--span class="export"><a href="admin.php?page=eduhack&export=<?php echo $course->ID; ?>" rel="permalink">
							<?php _e('Export') ?></a> | </span-->
						<span class="trash">
							<a class="submitdelete" href="admin.php?page=eduhack&trash=<?php echo $course->ID; ?>&token=<?php echo wp_create_nonce('eduhack_course_trash_'.$course->ID) ?>"
								onclick="return confirm('<?php _e('Are you sure?', 'eduhack') ?>')">
							<?php _e('Trash') ?></a></span>
					</div>
				</td>
				
				<td class="author column-author">
					<?php echo get_userdata($course->post_author)->display_name ?>
				</td>
					
				<td class="date column-date">
					<abbr title="<?php echo $course->post_date ?>"><?php echo date(get_option('date_format'), strtotime($course->post_date)) ?></abbr>
				</td>
				
				<td class="date column-date">
					<?php echo count_modules($course->ID) ?>
				</td>
			</tr>
			
			<?php } ?>
			
		</tbody>
	</table>
	
	<?php } ?>
	
	
</div>
