<?php
if( ! defined( 'ABSPATH' ) ) {
	exit;
}
/** CZ Loan Management Admin Functions - Register **/
add_action( 'wp_ajax_cz_plugin_for_user_message_to_admin_action', 'Cz_plugin_for_user_message_to_admin_action' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_user_message_to_admin_action', 'Cz_plugin_for_user_message_to_admin_action' );
function Cz_plugin_for_user_message_to_admin_action(){
    
    global $wpdb;
	$userId     = get_current_user_id();
	$msgTaxt    = sanitize_text_field( $_POST['mssg_text'] );

	$siteMail   = get_option( 'admin_email' );
	$siteUser   = get_user_by('email' , $siteMail);
    $siteUserId = $siteUser->ID ;

    $msgPost    = 'czlm_messages';
    $publish    = 'publish';
    $msgData    = array( 'post_title' => $msgTaxt, 
    	                 'post_type'=> $msgPost, 
    	                 'post_author' => $userId, 
    	                 'post_content'=> $msgTaxt,
    	                 'post_status'=> $publish,
			           );
    $msgId = wp_insert_post($msgData);
    if(!empty($msgId)){
       $messageFor = $siteUserId;
       update_post_meta($msgId , 'message_for' , $messageFor);
    }
    
    $newMsg = get_post($msgId);
    $divReturn = '<li class="message right appeared">
							<div class="text_wrapper"> 
								<div class="text">'.$newMsg->post_content.'</div>
							</div>
				 </li>';
    echo $divReturn;
    die();
}
add_action( 'wp_ajax_cz_plugin_for_all_messagses_load_action', 'Cz_plugin_for_all_messagses_load_action' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_all_messagses_load_action', 'Cz_plugin_for_all_messagses_load_action' );
function Cz_plugin_for_all_messagses_load_action(){

	global $wpdb;
	$userId     = get_current_user_id();
    $msgPost    = 'czlm_messages';
    $publish    = 'publish';
    $metaKey    = 'message_for';

   $result_messages = $wpdb->get_results($wpdb->prepare(
	"SELECT DISTINCT * FROM ".$wpdb->prefix."posts,".$wpdb->prefix."postmeta WHERE ".$wpdb->prefix."posts.post_type = '".$msgPost."' AND ".$wpdb->prefix."posts.ID = ".$wpdb->prefix."postmeta.post_id AND ".$wpdb->prefix."posts.post_author = '".$userId."' AND ".$wpdb->prefix."posts.post_status = '".$publish."' AND ".$wpdb->prefix."postmeta.meta_key = '".$metaKey."' ORDER BY ".$wpdb->prefix."posts.post_date ", $msgPost
	), ARRAY_A);
   $divReturn = '';
   if(!empty($result_messages)){
   	foreach ($result_messages as $onemessage) {
   		 if($onemessage['meta_value'] != $userId){
   		 	$side = 'right';
   		 }else{
   		 	$side = 'left';
   		 }
   		  $divReturn .= '<li class="message '.$side.' appeared">
							<div class="text_wrapper"> 
								<div class="text">'.$onemessage['post_content'].'</div>
							</div>
				 </li>';
   	}
   }else{
   	$divReturn .= 'None of records found .';
   }
   echo $divReturn;
   die();
}
add_action( 'wp_ajax_cz_plugin_for_all_notification_seconds_load_action', 'Cz_plugin_for_all_notification_seconds_load_action' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_all_notification_seconds_load_action', 'Cz_plugin_for_all_notification_seconds_load_action' );
function Cz_plugin_for_all_notification_seconds_load_action(){

    global $wpdb;
    $userId     = get_current_user_id();
	$selectedPostnoti = 'notifications';
	$poststatus = 'publish';
	$notification_for = 'notification_for';

	$notificationsfUsers = $wpdb->get_results($wpdb->prepare( "SELECT DISTINCT * FROM ".$wpdb->prefix."posts,".$wpdb->prefix."postmeta WHERE ".$wpdb->prefix."postmeta.meta_key = '".$notification_for."' AND ".$wpdb->prefix."postmeta.meta_value = '".$userId."' AND ".$wpdb->prefix."posts.post_type = '".$selectedPostnoti."' AND ".$wpdb->prefix."posts.post_status = '".$poststatus."' AND ".$wpdb->prefix."posts.ID = ".$wpdb->prefix."postmeta.post_id ORDER BY ".$wpdb->prefix."posts.post_date DESC LIMIT 10", $selectedPostnoti ), ARRAY_A);
    
    $returnNotifys = '';
	if ( $notificationsfUsers ) {
	    foreach ( $notificationsfUsers as $onenotification ) {

			    $loanLink = get_post_meta($onenotification['ID'],'notification_link' , false);
			    if(!empty($loanLink[0]))
			     	{
			     		$returnNotifys .= '<a href="'.$loanLink[0].'">';
                    }
			    $returnNotifys .= '<div>'.$onenotification['post_title'].'</div>';
			     if(!empty($loanLink[0]))
			     	{
			     		$returnNotifys .= '</a>';
                    }
	    }
	 }else{
	 	$returnNotifys .= '<p>n/a</p>';
	 }
	echo $returnNotifys;
	die();
}
/** Load Loans After Some Seconds  **/
add_action( 'wp_ajax_cz_plugin_for_all_loans_seconds_load_action', 'Cz_plugin_for_all_loans_seconds_load_action' );
   add_action( 'wp_ajax_nopriv_cz_plugin_for_all_loans_seconds_load_action', 'Cz_plugin_for_all_loans_seconds_load_action' );
function Cz_plugin_for_all_loans_seconds_load_action(){
    
    global $wpdb;
    $userId     = get_current_user_id();
	$selectedPost = 'loans';
	$poststatus = 'publish';

	$lonsofUsers = $wpdb->get_results($wpdb->prepare("SELECT DISTINCT * FROM ".$wpdb->prefix."posts WHERE ".$wpdb->prefix."posts.post_author = '".$userId."' AND ".$wpdb->prefix."posts.post_type = '".$selectedPost."' AND ".$wpdb->prefix."posts.post_status = '".$poststatus."' ORDER BY ".$wpdb->prefix."posts.post_date DESC LIMIT 10", $selectedPost
	), ARRAY_A);

    $returnloans = '';
	if ( $lonsofUsers ) {
	    foreach ( $lonsofUsers as $oneloan ) {

	     $returnloans .='<a href="'.$oneloan["guid"].'"><div>'.$oneloan["post_title"].'</div></a>';
        }
	}else{
	 	$returnloans .='n/a';
	}
   echo $returnloans;
   die();
}
add_action( 'wp_ajax_cz_plugin_for_all_users_load_action', 'Cz_plugin_for_all_users_load_action' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_all_users_load_action', 'Cz_plugin_for_all_users_load_action' );
function Cz_plugin_for_all_users_load_action(){

	global $wpdb;
	$roleIs = 'subscriber';
	$getUsers = get_users( array ( 'role__in' =>   $roleIs, 'orderby' => 'ID' , 'order' => 'DESC') );
	// Array of WP_User objects.
	$returnUsers = '';
	if(!empty($getUsers)){
		foreach ( $getUsers as $user ) {
                $nameArray = get_user_meta($user->ID ,'czlm_fullname', false );
			if(!empty($nameArray[0])){
                $name = ucwords( $nameArray[0] );
			}else{
               $name = ucwords( $user->display_name );
			}
		   $returnUsers .= '<li class="active bounceInDown msguserid" data-userid="'.base64_encode($user->ID).'">
					            <a href="javascript:void(0)"  class="clearfix ">
									<div class="friend-name">	
										<strong>'.$name.'</strong>
									</div>
						            <div class="last-message text-muted">Check Message</div>
					            </a>
			                </li>';
	    }
	}else{
	 	$returnloans    .='n/a';
	}
   echo $returnUsers;
   die();
}
add_action( 'wp_ajax_cz_plugin_for_user_chat', 'Cz_plugin_for_user_chat' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_user_chat', 'Cz_plugin_for_user_chat' );
function Cz_plugin_for_user_chat(){

	global $wpdb;
	$userId     = get_current_user_id();
    $msgPost    = 'czlm_messages';
    $publish    = 'publish';
    $metaKey    = 'message_for';

	$thisUserid = sanitize_text_field( base64_decode( $_POST['thisUserChat'] ) );
    $result_allmessages = $wpdb->get_results($wpdb->prepare(
	"SELECT DISTINCT * FROM ".$wpdb->prefix."posts,".$wpdb->prefix."postmeta WHERE ".$wpdb->prefix."posts.post_type = '".$msgPost."' AND ".$wpdb->prefix."posts.ID = ".$wpdb->prefix."postmeta.post_id AND ".$wpdb->prefix."posts.post_author = '".$thisUserid."' AND ".$wpdb->prefix."posts.post_status = '".$publish."' AND ".$wpdb->prefix."postmeta.meta_key = '".$metaKey."' ORDER BY ".$wpdb->prefix."posts.post_date ", $msgPost
	), ARRAY_A);
	$divReturn = '';
	$divReturn .= '<input type="hidden" id="user_idinput" value="'.$thisUserid.'">';

    if(!empty($result_allmessages)){
   	foreach ($result_allmessages as $onemessage) {
   		 if($onemessage['meta_value'] != $thisUserid){

   		 	$side = 'left';
   		 }else{
   		 	$side = 'right';
   		 }
   		  $divReturn .= '<li class="'.$side.' clearfix">
	                    	<div class="chat-body clearfix">
	                    		<p>'.$onemessage['post_content'].'</p>
	                    	</div>
	                    </li>';
   	}
    }else{
    	$divReturn .= 'None of records found .';
    }
    echo $divReturn;
	die();
}
add_action( 'wp_ajax_cz_plugin_for_admin_sent_message_to_user', 'Cz_plugin_for_admin_sent_message_to_user' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_admin_sent_message_to_user', 'Cz_plugin_for_admin_sent_message_to_user' );
function Cz_plugin_for_admin_sent_message_to_user(){

	global $wpdb;
	$userId     = get_current_user_id();
	$mssg_text    = sanitize_text_field( $_POST['mssg_text'] );
	$userid_Is    = sanitize_text_field( $_POST['userid_is'] );

    $msgPost    = 'czlm_messages';
    $publish    = 'publish';
    $msgData_is = array( 'post_title'  => $mssg_text, 
    	                 'post_type'   => $msgPost, 
    	                 'post_author' => $userid_Is, 
    	                 'post_content'=> $mssg_text,
    	                 'post_status' => $publish,
			           );
    $msgId_is = wp_insert_post($msgData_is);
    if(!empty($msgId_is)){
       $messageFor = $userid_Is;
       update_post_meta($msgId_is , 'message_for' , $messageFor);
    }
    
    $newMsg_is = get_post($msgId_is);
    $divReturn = '<li class="right clearfix">
	                    	<div class="chat-body clearfix">
	                    		<p>'.$newMsg_is->post_content.'</p>
	                    	</div>
	              </li>';
    echo $divReturn;
    die();
}