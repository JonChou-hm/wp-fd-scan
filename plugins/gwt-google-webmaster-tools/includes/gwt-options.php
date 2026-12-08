<div class="wrap">
	<h2>Google Webmaster Tools (GWT or Google Search Console)</h2>
	<form method="post" action="options.php">
		<?php wp_nonce_field('gwt-options'); ?>
		<?php settings_fields('gwt_webmaster_tools'); ?>
		<p><b>Instructions to use</b></p>
        <p> Please watch this video to know how to get <b>HTML tag</b>: https://www.youtube.com/watch?time_continue=68&v=RktlwdM3k1s&feature=emb_logo </p>
		<p>Insert your Google Webmaster Tools <b>HTML tag</b> below:</p>

		<textarea name="gwt_setting" id="gwt_setting" rows="2"  cols="80">
			<?php echo get_option('gwt_setting'); ?> 
		</textarea>
         
        <p>If you want to add any code in header section of all pages of your website, such as <b>google analytics</b>, <b>CSS internal style tag</b>, etc.,  then buy <a href="https://sitefreelancing.com/product/google-webmaster-tools-gwt/">Google Webmaster Tools (Advanced)</a> </p>

		<input type="hidden" name="action" value="update"/>
		
		<p class="submit">
			<input type="submit" class="button-primary" value="<?php _e('Save Changes') ?>" />
		</p>
		

	</form>
</div>
