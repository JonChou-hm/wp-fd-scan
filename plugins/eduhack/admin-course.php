<?php

$course_id = isset($_GET['course'])? (int) @$_GET['course'] : '';

if( $course_id>0 )
	$course = get_post($course_id);

?>

<div class="wrap">
		
	<div id="icon-plugins" class="icon32"><br></div>

	<h2>EduHack - <?php ($course_id>0)?_e('Edit Course', 'eduhack'):_e('Add New Course', 'eduhack'); ?>	</h2>
	
	<form action="" method="post">
		<?php #wp_nonce_field('_eduhack_add_new', 'nonce'); ?>
		<?php wp_nonce_field('_eduhack_course_'.$course_id, 'nonce'); ?>
		<input type="hidden" name="course_id" value="<?php echo $course_id ?>" />
		<div id="poststuff">
			<div id="post-body-content">
				<div id="titlediv">
					<div id="titlewrap">
						<input type="text" name="course_name" size="30" value="<?php echo @$course->post_title ?>" id="title"
							autocomplete="off" placeholder="<?php _e('Enter course name here', 'eduhack') ?>" />
					</div>
				</div>

				<div id="postbox-container-2" class="postbox-container">
					<div id="normal-sortables" class="meta-box-sortables ui-sortable">
						<div id="postexcerpt" class="postbox ">
							<h3 class="hndle">
								<span><?php _e('Description', 'eduhack') ?></span>
							</h3>
							<div class="inside">
								<textarea rows="1" cols="40" name="course_description" id="excerpt"
									placeholder="<?php _e('Write something about this course...', 'eduhack') ?>"><?php echo @$course->post_excerpt ?></textarea>
							</div>
						</div>
					</div>
				</div>
				
			</div>
		</div>
		<p class="submit">
			<input type="submit" name="submit" id="submit" class="button button-primary" value="<?php _e('Save Course', 'eduhack') ?>">
		</p>
	</form>
	
</div>

