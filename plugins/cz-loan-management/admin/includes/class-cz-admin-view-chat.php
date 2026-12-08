<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Chat_Class {
	public static function Cz_Admin_Chat_function(){

		global $wpdb , $err , $succ;
	    $admin_chat = '';
	    $admin_chat .= '<br/><h4>Chat</h4><hr/>
	    				<div class="container-fluid">
						    <div class="row">
								<div class="col-md-4 bg-white my-admin-chat-box-short ">
						            <div class=" row border-bottom padding-sm" style="height: 40px;">
						            	Member`s
						            </div>
						            <ul class="friend-list">
										<img src="'.plugins_url('cz-loan-management') . '/admin/images/loader.gif"/>
						            </ul>
								</div>
						    	<div class="col-md-8 bg-white ">
							            <div class="chat-message" >
							                <ul class="chat userchat-list">
							                 Please select any user for chat.        
							                </ul>
							            </div>
						            <!--<div class="chat-box bg-white">-->
						            	<div class="input-group chatbox-admin">
		                                               <input class="form-control no-shadow no-rounded" id="admintextmsgg" placeholder="Type your message here">
						            		<span class="input-group-btn">
						            		<button class="btn btn-success no-rounded" id="adminMsggSend" type="button">Send</button>
						            		</span>
						            	</div><!-- /input-group -->	
						            <!--</div>-->          
								</div>        
							</div>
						</div>';

        return $admin_chat;
    }
}