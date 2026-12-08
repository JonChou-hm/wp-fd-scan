<?php

$course_id = isset($_GET['course'])? (int)$_GET['course'] : 0;
$level = isset($_GET['level'])? (int)$_GET['level'] : 0;

?>

<div class="wrap">
		
	<div id="icon-plugins" class="icon32"><br></div>

	<h2>EduHack - <?php _e('Add Level') ?></h2>
	
	<form action="" method="post">
		<?php wp_nonce_field('_eduhack_add_level', 'nonce'); ?>
		<div id="poststuff">
			<div id="post-body-content">
				<div id="titlediv">
					<div id="titlewrap">
						<?php $courses = eduhack_get_courses(); ?>
						<select name="course_id">
							<option value="">[<?php echo _e('Select a course', 'eduhack'); ?>]</option>
							<?php foreach( $courses as $course ) { ?>
								<option value="<?php echo $course->ID; ?>" <?php if($course->ID==$course_id) echo 'selected'; ?>
									><?php echo $course->post_title; ?></option>
							<?php } ?>
						</select>
					</div>
				</div>

				<div id="titlediv">
					<div id="titlewrap">
						<select name="level">
							<option value="">[<?php echo _e('Level', 'eduhack'); ?>]</option>
							<?php for( $i=1; $i<=20; $i++ ) { ?>
								<option value="<?php echo $i; ?>" <?php if($i==$level) echo 'selected'; ?>
									><?php echo $i; ?></option>
							<?php } ?>
						</select>
					</div>
				</div>

				<div id="titlediv">
					<div id="titlewrap">
						<input type="text" name="name" size="30" id="title" value="<?php echo isset($_GET['level_name'])? $_GET['level_name']: ''; ?>"
							autocomplete="off" placeholder="<?php _e('Enter level name here', 'eduhack') ?>" />
					</div>
				</div>
				
			</div>
		</div>
		<p class="submit">
			<input type="submit" name="submit" id="submit" class="button button-primary" value="<?php _e('Save Level', 'eduhack')?>">
		</p>
	</form>
	
</div>

