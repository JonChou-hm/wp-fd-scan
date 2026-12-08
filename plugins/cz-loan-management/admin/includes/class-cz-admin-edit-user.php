<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Edit_User_Class {
	public static function Cz_Admin_Edit_User_function($this_id){

		global $wpdb , $err , $succ;
	    require_once plugin_dir_path( Cz_loan_management_plugin_file_path() ).'admin/includes/class-cz-save-edit-user-by-admin.php';

		$user           = get_user_by('id' , $this_id);
		$profilepicc    = get_user_meta($this_id , 'czlm_profile_picture', false);
		$fullname       = get_user_meta($this_id , 'czlm_fullname', false);
		$phone          = get_user_meta($this_id , 'czlm_phone_number', false);
		$line_id        = get_user_meta($this_id , 'czlm_line_id', false);
		$facebook       = get_user_meta($this_id , 'czlm_facebook_name', false);
		$address        = get_user_meta($this_id , 'czlm_address', false);
		$idcard_picture = get_user_meta($this_id , 'czlm_id_card_picture', false);

		$edit_area  = '';
                         if(!empty($succ)){
	    $edit_area .= ' <div class="msg">'.$succ.'</div>';
	                    }
	                    if(!empty($err)){
	    $edit_area .= ' <div class="error">'.$err.'</div>';
		                }   
	    $edit_area .= ' <form action="" method="post" name="cz-admin-edit-user-form" id="czlm_user_edit_form_id" style="margin-block-end: 20px; 
	                    margin-block-start: 20px; }" enctype="multipart/form-data"><div class="container-fluid">
								<div class="row">
									<div class="col-md-4">
						                <div class="profile-head" style="text-align:center; margin-top: 20%;">';
											if(!empty($fullname[0])){
											    $edit_area .= '<h5> Edit '.ucfirst( $fullname[0] ).'`s Profile</h5>';
											}
	    $edit_area .=				    '</div>
			                        </div>
					                <div class="col-md-4">
					                <div class="form-group">
					                    <div class="profile-img">';
											if(!empty($profilepicc)){ 
											    $edit_area .= '<img src="'.$profilepicc[0].'" alt='.strtolower( $fullname[0] ).'" class="img-rounded img-responsive" height="150" width="150" /> <input  type="file" name="czlm_admin_edit_user_picture"/>';
											}
	    $edit_area .=			        '</div></div>
	                                </div>
		                            <div class="col-md-4">
						                <div class="profile-img">';
											if(!empty($idcard_picture)){ 
											    $edit_area .= '<img src="'.$idcard_picture[0].'" alt='.strtolower( $fullname[0] ).'" class="img-rounded img-responsive" height="150" width="150" /> <input type="file" name="czlm_admin_edit_user_id_card"/>';
											}
	    $edit_area .=		  	        '</div>
	                                </div>
	                            </div>';

	   $edit_area .=           '<br /><div class="row">
			                        <div class="col-md-4">
			                            <div class="form-group">
				                            <label style="width:20%">Name:</label>
				                            <input type="text" style="width:100%" class="form-control required" name="czlm_admin_edit_user_name" value="'.ucfirst( $fullname[0] ).'"/>
				                        </div>
	                                </div>
	                                <div class="col-md-4">
	                                    <div class="form-group">
				                            <label style="width:20%">Phone:</label>
				                            <input type="tel" style="width:100%" class="form-control required" name="czlm_admin_edit_user_phone" value="'.$phone[0].'"/>
				                        </div>
	                                </div>
	                                <div class="col-md-4">
	                                    <div class="form-group">
				                            <label style="width:20%">Email:</label>
				                            <input type="emsil" style="width:100%" class="form-control required" name="czlm_admin_edit_user_email" value="'.strtolower( $user->user_email ).'"/>
				                        </div>
	                                </div>
			                    </div>
			                    <br /><div class="row">
			                        <div class="col-md-6">
			                             <div class="form-group">
				                            <label style="width:20%">Line Id:</label>
				                            <input type="text" style="width:100%" name="czlm_admin_edit_user_line_id" class="form-control required" value="'.$line_id[0].'"/>
				                        </div>
	                                </div>
	                                <div class="col-md-6">
	                                    <div class="form-group">
				                            <label style="width:20%">FB Username:</label>
				                            <input type="tel" style="width:100%" name="czlm_admin_edit_user_fb_name" class="form-control required" value="'.$facebook[0].'"/>
				                        </div>
	                                </div>
			                    </div>
			                    <br /><div class="row">
			                        <div class="col-md-12">
			                            <div class="form-group">
				                            Address<textarea name="czlm_admin_edit_user_address" class="form-control required" style="width:100%">'.$address[0].'</textarea>
				                        </div>
	                                </div>
			                    </div>
			                    <br /><div class="row">
			                        <div class="col-md-2">
			                               <input type="hidden" name="czlm_admin_edit_this_user" value="'.base64_encode( $this_id ).'">
			                               <input type="submit" style="width:100%;" name="czlm_admin_edit_submit" class="btn-success" value="Save"/>
			                        </div>
			                    </div>';           
		$edit_area .=	    '</div>
		                </form>';

    return $edit_area;
    }
}