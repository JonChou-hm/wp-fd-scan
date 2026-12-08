<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}
/** Template Name: cz-loan-management-login-customer **/
class Cz_loan_management_shortcode_profile {
	public static function output($pagedata){
	global $wpdb;
	global $err , $succ , $error;
	$user_id = get_current_user_id();
	$user = get_user_by('id' , $user_id);
	$profilepicc = get_user_meta($user_id , 'czlm_profile_picture', false);
	$fullname = get_user_meta($user_id , 'czlm_fullname', false);
	$address = get_user_meta($user_id , 'czlm_address', false);
	$phone = get_user_meta($user_id , 'czlm_phone_number', false);
	$line_id = get_user_meta($user_id , 'czlm_line_id', false);
	$facebook = get_user_meta($user_id , 'czlm_facebook_name', false);
	$idcard_picture = get_user_meta($user_id , 'czlm_id_card_picture', false);
	$getcapabilities = get_user_meta($user_id, 'wp_capabilities', true);
	$userRoles  = array_keys((array)$getcapabilities);

	$checkAdmin = 'administrator';
?>
		<div class="container">
			<div class="row">
	            <div class="col-md-4">
	                <div class="profile-img">
						<?php if(!empty($profilepicc)){ ?>
							<img src="<?php echo esc_url( $profilepicc[0] ); ?>" alt="<?php esc_html_e( $fullname[0] ); ?>" class="img-rounded img-responsive" height="200" width="200" />
						<?php } ?>
					</div>
				</div>
				<div class="col-md-6">
	                <div class="profile-head">
						<?php if(!empty($fullname[0])){ ?>
						<h5><?php esc_html_e( ucfirst( $fullname[0] ) ); ?></h5>
						<?php } ?>
						<ul class="nav nav-tabs" id="myTab" role="tablist">
						    <li class="nav-item">
						        <a class="nav-link active" id="home-tab" data-toggle="tab" href="#main" role="tab" aria-controls="home" aria-selected="true">About</a>
						    </li>
						    <li class="nav-item">
						        <a class="nav-link" id="loans-tab" data-toggle="tab" href="#loans" role="tab" aria-controls="loan" aria-selected="false">Loans</a>
						    </li>
						    <li class="nav-item">
						        <a class="nav-link" id="notifications-tab" data-toggle="tab" href="#notifications" role="tab" aria-controls="notifications" aria-selected="false">Notifications</a>
						    </li>
						    <?php if(in_array($checkAdmin, $userRoles)) { ?>
							<li class="nav-item">
							    <a class="nav-link" id="notifications-tab" data-toggle="tab" href="#chat" role="tab" aria-controls="chat" aria-selected="false">Chat</a>
							</li>
						    <?php } ?>
						</ul>
					</div>
				</div>
			<a href="<?php echo esc_url( wp_logout_url( site_url('/cz-login') ) ); ?>"><img src="<?php echo esc_url( plugins_url('cz-loan-management') ) .'/public/'; ?>/images/sign-out.svg" alt="sign-out-image" class="sign-out-image" title="Sign-Out"></a>
			</div>
			<br />
			<div class="row">
				<?php if(in_array($checkAdmin, $userRoles)) { ?>

				<?php }else{ ?>
				<div class="col-md-4" style="height: 500px">
						<label>Chat with Admin </label>
						<br />
					    <div class="chat_window">
							<ul class="messages"> 
								<!-- This Area for Messages Load With jQuery -->
							</ul>
							<div class="bottom_wrapper clearfix"> 
								<div class="message_input_wrapper"> 
								  <input class="message_input" placeholder="Type your message here...." />
								</div>
								<div class="send_message"> 
									<div class="icon"> 
									</div>
									<div class="text" id="sendmssg">Send</div>
								</div>
							</div>
						</div>
				</div>
					<?php } ?>
				<div class="clearfix"></div>
				<?php if(in_array($checkAdmin, $userRoles)) { ?>
					<div class="col-md-12">
				<?php }else{ ?>
					<div class="col-md-8">
				<?php } ?>
					<br/>
				    <div class="tab-content profile-tab" id="czlmprofile">
				        <div class="tab-pane fade show active" id="main" role="tabpanel" aria-labelledby="main-tab">
			                    <?php if(!empty($fullname[0])){ ?>
			                    <div class="row">
			                        <div class="col-md-6">
			                            <label>Name</label>
			                        </div>
			                        <div class="col-md-6">
			                            <p><?php esc_html_e( ucfirst( $fullname[0] ) ); ?></p>
			                        </div>
			                    </div>
							    <?php } ?>
							    <?php if(!empty($user->user_login)){ ?>
			                    <div class="row">
			                        <div class="col-md-6">
			                            <label>Username/Login Name</label>
			                        </div>
			                        <div class="col-md-6">
			                            <p><?php esc_html_e( $user->user_login ); ?></p>
			                        </div>
			                    </div>
							    <?php } ?>
			                    <?php if(!empty($user->user_email)){ ?>
			                    <div class="row">
			                        <div class="col-md-6">
			                            <label>Email</label>
			                        </div>
			                        <div class="col-md-6">
			                            <p><?php esc_html_e( $user->user_email ); ?></p>
			                        </div>
			                    </div>
					            <?php } ?>
					            <?php if(!empty($phone[0])){ ?>
			                    <div class="row">
			                        <div class="col-md-6">
			                            <label>Phone</label>
			                        </div>
			                        <div class="col-md-6">
			                            <p><?php esc_html_e( $phone[0] ); ?></p>
			                        </div>
			                    </div>
					            <?php } ?>
					            <?php if(!empty($line_id[0])){ ?>
			                    <div class="row">
			                        <div class="col-md-6">
			                            <label>Line Id</label>
			                        </div>
			                        <div class="col-md-6">
			                            <p><?php esc_html_e( $line_id[0] ); ?></p>
			                        </div>
			                    </div>
					            <?php } ?>	
					            <?php if(!empty($address[0])){ ?>
					            <div class="row">
			                        <div class="col-md-6">
			                            <label>Address</label>
			                        </div>
			                        <div class="col-md-6">
			                            <p><?php esc_html_e( $address[0] ); ?></p>
			                        </div>
			                    </div>
					            <?php } ?>
					           <?php if(!empty($facebook[0])){ ?>
						           <div class="row">
				                        <div class="col-md-6">
				                            <label>Facebook Username</label>
				                        </div>
				                        <div class="col-md-6"> 
				                        	<p><?php esc_html_e( $facebook[0] ); ?></p>
				                        </div>
				                   </div>
			                   <?php } ?>
					            <?php if(!empty($idcard_picture[0])){ ?>
					            <div class="row">
					            	<div class="col-md-6">
					            		<label>Id Card</label>
						            </div>
			                       <div class="col-md-6">
					                   <div class="profile-img">
						                    <img src="<?php echo esc_url( $idcard_picture[0] ); ?>" id="popImg" alt="<?php esc_html_e( $fullname[0] ); ?>" class="img-rounded img-responsive" height="200" width="200" />
						                    <div id="myModal" class="modal">
												<span class=" closeImg">&times;</span>
												<img class="modal-content" id="img01">
												<div id="caption"></div>
										    </div>
						                </div>
						            </div>
						        </div>
					           <?php } ?>
				        </div>
				        <div class="tab-pane fade" id="loans" role="tabpanel" aria-labelledby="loan-tab">
				        	<!-- This Area For Loans Load With jQuery -->
				        </div>
				        <div class="tab-pane fade" id="notifications" role="tabpanel" aria-labelledby="notification-tab">
				        	<!-- This Area for Notifications Load With jQuery -->
				        </div>
				        <?php if(in_array($checkAdmin, $userRoles)) { ?>
						        <div class="tab-pane fade" id="chat" role="tabpanel" aria-labelledby="chat-tab">
									<div class="container bootstrap snippet">
									    <div class="row">
											<div class="col-md-4 bg-white ">
									            <div class=" row border-bottom padding-sm" style="height: 40px;">
									            	Member`s
									            </div>
									            <!-- =============================================================== -->
									            <!-- member list -->
									            <ul class="friend-list">
									                <!-- Area Of Users Load by jQuery -->             
									            </ul>
											</div>
									        
									        <!--=========================================================-->
									        <!-- selected chat -->
									    	<div class="col-md-8 bg-white ">
										            <div class="chat-message" >
										                <ul class="chat userchat-list">
										                                   
										                </ul>
										            </div>
									            <div class="chat-box bg-white">
									            	<div class="input-group">
					                                               <input class="form-control no-shadow no-rounded" id="admintextmsgg" placeholder="Type your message here">
									            		<span class="input-group-btn">
									            		<button class="btn btn-success no-rounded" id="adminMsggSend" type="button">Send</button>
									            		</span>
									            	</div><!-- /input-group -->	
									            </div>            
											</div>        
										</div>
									</div>
						        </div>
				        <?php } ?>
				    </div>
				</div>
		    </div>
		</div>
		<?php 
	}
}
