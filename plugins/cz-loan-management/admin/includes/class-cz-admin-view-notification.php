<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_View_Notification_Class {
	public static function Cz_Admin_View_Notification_function($this_id){

		global $wpdb , $err , $succ;

	    $notification        = get_post($this_id);
	    $notification_title  = ucfirst( $notification->post_title );
		$notify_create_user  = get_user_meta($notification->post_author ,'czlm_fullname', false);
		$view_notification   = '';
		$notificationsPage   = '?page=cz-loan-management-admin-notifications';

	 	$view_notification  .= '<div class="row">
	 	<div class="col-lg-12 col-md-12 col-sm-12 col-xs-12">
			<div class="single-post">
			    <div class="post-body">
			        <div class="entry-content">
			            <h3 class="mt-5 mb-3">Full Deatils</h3>
			            <ul>
			                <li>Notification: '.$notification_title.'</li>
			                <li>By: '. ucwords( $notify_create_user[0] ).'</li>
			                <li>On: '. get_the_time('Y-m-d', $notification->ID) .'</li>
			            </ul>
			        </div>
			        <div class="row">
				                     <div class="col-md-2">
				                        <a href="'.$notificationsPage.'">
				                            <button type="button" id="download-csv-file-of-loans" class="btn-success" style="background-color:#484343">Go Back</button>
				                            </a>
				                    </div>
				                </div>
			    </div>
			</div>';

        return $view_notification;
    }
}