<?php
/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       https://wpbacking.com/
 * @since      1.0.0
 *
 * @package    Floating_Video_Add
 * @subpackage Floating_Video_Add/admin/partials
 */
?>
<div class="wrap addVideo" id="fvadd-integration">
	<?php
		if(isset($errorMessage)){ 
	?>
	<div class="alert alert-warning alert-dismissible fade show" role="alert">
	  <strong> <?php echo $errorMessage; ?>
	  <button type="button" class="close" data-dismiss="alert" aria-label="Close">
	    <span aria-hidden="true">&times;</span>
	  </button>
	</div>
	<?php } ?>

	<?php
		if(isset($succesMesaj)){ 
	?>
	<div class="alert alert-success alert-dismissible fade show" role="alert">
	  <strong> <?php echo $succesMesaj; ?>
	  <button type="button" class="close" data-dismiss="alert" aria-label="Close">
	    <span aria-hidden="true">&times;</span>
	  </button>
	</div>
	<?php } ?>

	
	<ul class="nav nav-tabs" id="myTab" role="tablist">
	  <li class="nav-item">
	    <a class="nav-link active" id="home-tab" data-toggle="tab" href="#home" role="tab" aria-controls="home" aria-selected="true">YouTube</a>
	  </li>
	  <li class="nav-item">
	    <a class="nav-link" id="profile-tab" data-toggle="tab" href="#profile" role="tab" aria-controls="profile" aria-selected="false">Vimeo</a>
	  </li>
	</ul>
	<div class="tab-content" id="myTabContent">
	  <div class="tab-pane fade show active" id="home" role="tabpanel" aria-labelledby="home-tab">
	  	<form class="addVideoform" action="" method="POST">
		  <div class="form-group">
		    <label for="exampleInputEmail1"><?php esc_html_e( __('Youtube video url', 'floating-video-fvadd') ); ?> </label>
		    <input type="text" class="form-control" id="youtube"  name="youtube" placeholder="<?php esc_html_e( 'Enter youtube video url', 'floating-video-fvadd' ); ?>">
		    <small id="emailHelp" class="form-text text-muted"><?php esc_html_e( __('Copy and paste youtube video url here', 'floating-video-fvadd')); ?></small>
		  </div>
		  <button type="submit" class="btn btn-primary"><?php esc_html_e( __('Submit', 'floating-video-fvadd' )); ?></button>
		</form>
	  </div>
	  <div class="tab-pane fade" id="profile" role="tabpanel" aria-labelledby="profile-tab">
	  	<form action="" method="POST" class="addVideoform">
		  <div class="form-group">
		    <label for="exampleInputEmail1"><?php esc_html_e( __('Vimeo video id', 'floating-video-fvadd')); ?> </label>
		    <input type="text" class="form-control" id="vimeo" name="vimeo" placeholder="<?php esc_html_e( __('Enter vimeo video id', 'floating-video-fvadd')); ?>">
		    <small id="emailHelp" class="form-text text-muted"><?php esc_html_e( __('Copy and paste vimeo video id here', 'floating-video-fvadd')); ?></small>
		  </div>
		  <button type="submit" class="btn btn-primary"><?php esc_html_e( __('Submit', 'floating-video-fvadd' )); ?></button>
		</form>
	  </div>
	</div>
</div>