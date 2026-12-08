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
	<ul class="nav nav-tabs" id="myTab" role="tablist">
	  <li class="nav-item">
	    <a class="nav-link active" id="home-tab" data-toggle="tab" href="#home" role="tab" aria-controls="home" aria-selected="true">Video List</a>
	  </li>
	  <li class="nav-item">
	    <a class="nav-link" id="profile-tab" data-toggle="tab" href="#profile" role="tab" aria-controls="profile" aria-selected="false">Gallery</a>
	  </li>
	</ul>
	<div class="tab-content" id="myTabContent" style="margin-top: 30px;">
	  <div class="tab-pane fade show active" id="home" role="tabpanel" aria-labelledby="home-tab">
		    <input type="text" class="form-control" id="video_list"  name="video_list" value="[fvadd]">
	  </div>
	  <div class="tab-pane fade" id="profile" role="tabpanel" aria-labelledby="profile-tab">
	  	  <input type="text" class="form-control" id="video_list"  name="video_list" value="[fvadd-gallery]">
	  </div>
	</div>
</div>