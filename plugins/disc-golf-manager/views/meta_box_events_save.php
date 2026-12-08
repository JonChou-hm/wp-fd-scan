<?php
// Modified from: https://gist.github.com/NiloySarker/2d1954eef3b0003d718d
?>
<div class="submitbox" id="submitpost">
	 <div id="major-publishing-actions" style="background: transparent; border: 0;">
		<?php do_action( 'post_submitbox_start' ); ?>
		 <div id="publishing-action">
			 <span class="spinner"></span>
			<input name="post_status" type="hidden" id="post_status" value="publish" />
			<input name="original_publish" type="hidden" id="original_publish" value="Update" />
			<input name="save" type="submit" class="button button-primary button-large" id="publish" accesskey="p" value="Save" />
			<?php if($initial_save): ?>
			<input type="hidden" name="initial_save" value="yes" />
			<?php endif; ?>

			<?php foreach($redirect_info as  $key => $val): ?>
			<input type="hidden" name="redirect_<?php echo $key; ?>" value="<?php echo $val; ?>" />
			<?php endforeach; ?>
		 </div>
		 <div class="clear"></div>
	 </div>
 </div>
