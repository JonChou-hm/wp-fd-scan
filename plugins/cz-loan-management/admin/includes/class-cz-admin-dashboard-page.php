<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}
class CZ_Admin_Dashboard_Class {
	public static function Cz_Admin_Dashboard_function(){

		global $wpdb, $succ, $err;
		$dashpage      = 'cz-loan-management';
		$edituserpagee = 'cz-loan-management-user-edit';
		if(isset($_GET['userid'])){
			$useridNew   = sanitize_text_field( base64_decode( $_GET['userid'] ) );
			$approveUser = 'approved';
			update_usermeta($useridNew , 'czlm_approve_user', $approveUser);
			wp_redirect('?page='.$dashpage);
		}

		$selectedPostloan = 'loans';
		$ispublish        = 'publish';
		$loanKey          = 'loan_status'; 
		$loanStatus       = 'complete';
		$loanApprove      = 'loan_is_approve';
		$isApprove        = 'yes';
		$zero             = '0';
		$role             = 'subscriber';
		$per_page         = 10;
		//$pageIs           = sanitize_text_field( $_GET['paged'] );
		$pageIs 		 = isset($_GET['paged']) ? sanitize_text_field($_GET['paged']) : '';
		if($pageIs == '' && $pageIs == NULL){ $paged = 1; }else{ $paged = $pageIs; }


	   $getUsers       =  get_users( array( 'role__in' =>   $role ,  'number' => $per_page, 'paged' => $paged , 'orderby' => 'ID' , 'order' => 'DESC'   ) );
	   $getUsersAll    =  get_users( array( 'role__in' =>  $role ) );

       $getLoans       = $wpdb->query("SELECT DISTINCT * FROM ".$wpdb->prefix."posts WHERE post_status = '".$ispublish."' AND post_type ='".$selectedPostloan."'" );


		$approveLoans   =  get_posts( array( 'post_type'  => $selectedPostloan, 'meta_query'  => array( 'key' => $loanApprove, 'value' => $isApprove ) ) );
		$dashboard_area = '';

        if(!empty($_GET['msg'])){
			$succ = sanitize_text_field( base64_decode( $_GET['msg'] ) );
		    $dashboard_area .= ' <div class="updated notice">'.$succ.'</div>';
		}
		if(!empty($_GET['msgerr'])){
			$err = sanitize_text_field( base64_decode( $_GET['msgerr'] ) );
		    $dashboard_area .= ' <div class="error">'.$err.'</div>';
		}
		if(!empty($succ)){
		    $edit_loan .= ' <div class="updated notice">'.$succ.'</div>';
		}
		if(!empty($err)){
		    $edit_loan .= ' <div class="error">'.$err.'</div>';
		}
		$dashboard_area .= '	<div class="wrapper">
								    <div class="page-wrap">
								        <div class="main-content">
								          <br/><h4>Loan Management</h4><hr/>
								            <div class="container-fluid">
								                <div class="row clearfix">
								                    <div class="col-lg-4 col-md-6 col-sm-12">
								                        <div class="widget">
								                            <div class="widget-body">
								                                <div class="d-flex justify-content-between align-items-center">
								                                    <div class="state">
								                                        <h6>Signup Users</h6>
								                                        <h2>'.count($getUsersAll).'</h2>
								                                    </div>
								                                    <div class="icon">
								                                        <i class="ik ik-award"></i>
								                                    </div>
								                                </div>
								                                <small class="text-small mt-10 d-block">Users</small>
								                            </div>
								                            <div class="progress progress-sm">
								                                <div class="progress-bar bg-danger" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100"';
								                                 if(count($getUsersAll) < 100){ 
								    $dashboard_area         .= 'style="width:'.count($getUsersAll).'%;"'; 
								                                 }else{ 
								    $dashboard_area         .= 'style="width: 100%;"'; 
								                                 } 
								    $dashboard_area         .= '></div>
								                            </div>
								                        </div>
								                    </div>
								                    <div class="col-lg-4 col-md-6 col-sm-12">
								                        <div class="widget">
								                            <div class="widget-body">
								                                <div class="d-flex justify-content-between align-items-center">
								                                    <div class="state">
								                                        <h6>Loans Requests</h6>
								                                        <h2>'.$getLoans.'</h2>
								                                    </div>
								                                    <div class="icon">
								                                        <i class="ik ik-thumbs-up"></i>
								                                    </div>
								                                </div>
								                                <small class="text-small mt-10 d-block">Total Loan Requests By Users</small>
								                            </div>
								                            <div class="progress progress-sm">
								                                <div class="progress-bar bg-warning" role="progressbar" aria-valuenow="78" aria-valuemin="0" aria-valuemax="100"';
								                             if($getLoans < 100){ 
								    $dashboard_area     .=     'style="width: '.$getLoans.'%;"';
								                             }else{ 
								    $dashboard_area     .=     'tyle="width: 100%;"'; 
								                             } 
								    $dashboard_area     .='    ></div>
								                            </div>
								                        </div>
								                    </div> 
								                    <div class="col-lg-4 col-md-6 col-sm-12">
								                        <div class="widget">
								                            <div class="widget-body">
								                                <div class="d-flex justify-content-between align-items-center">
								                                    <div class="state">
								                                        <h6>Approved Loans</h6>
								                                        <h2>'.count($approveLoans).'</h2>
								                                    </div>
								                                    <div class="icon">
								                                        <i class="ik ik-calendar"></i>
								                                    </div>
								                                </div>
								                                <small class="text-small mt-10 d-block">Total Approved Loans Numbers</small>
								                            </div>
								                            <div class="progress progress-sm">
								                                <div class="progress-bar bg-success" role="progressbar" aria-valuenow="31" aria-valuemin="0" aria-valuemax="100"';
								                                if(count($approveLoans) < 100){ 
								    $dashboard_area         .= 'style="width: '.count($approveLoans).'%;"';
								                                }else{ 
								    $dashboard_area     .=     'style="width: 100%;"'; 
								                                } 
								    $dashboard_area     .=     '></div>
								                            </div>
								                        </div>
								                    </div>
								                </div>
								                
								                <div class="card-body">
								                    <table id="advanced_table" class="table">
								                        <thead>
								                            <tr>
								                                <th>Name</th>
								                                <th>Email</th>
								                                <th>Phone</th>
								                                <th>Approved Loans</th>
								                                <th>Complete Loans</th>
								                                <th>User Status</th>
								                                <th>Edit User</th>
								                            </tr>
								                        </thead>
								                        <tbody id="users-list-in-dash">';?>
								                        <?php if(!empty($getUsers)){ ?>
								                            <?php foreach($getUsers as $oneUser){
								                             $userName           = get_user_meta($oneUser->ID , 'czlm_fullname' , false);
								                             $isUserApproved     = get_user_meta($oneUser->ID , 'czlm_approve_user' , false);
								                             $phnNumber          = get_user_meta($oneUser->ID , 'czlm_phone_number' , false);
								                             $usersApproveLoans  =  get_posts( array(  'post_type'  => 'loans' , 'author__in' => $oneUser->ID , 'meta_query'  => array( 'key' => 'loan_is_approve', 'value' => 'yes' ) ) );
								                             $completeLoans      = $wpdb->get_results($wpdb->prepare(
								                                                    "SELECT DISTINCT * FROM ".$wpdb->prefix."posts,".$wpdb->prefix."postmeta WHERE ".$wpdb->prefix."postmeta.meta_key = '".$loanApprove."' AND ".$wpdb->prefix."postmeta.meta_value = '".$isApprove."' AND ".$wpdb->prefix."posts.post_type = '".$selectedPostloan."' AND ".$wpdb->prefix."posts.post_status = '".$ispublish."' AND ".$wpdb->prefix."posts.ID = ".$wpdb->prefix."postmeta.post_id AND  ".$wpdb->prefix."posts.post_author = ".$oneUser->ID, $selectedPostloan
								                                                    ), ARRAY_A);

								                             $sqlCompleteLons    = $wpdb->get_results($wpdb->prepare(
								                                                    "SELECT DISTINCT * FROM ".$wpdb->prefix."posts,".$wpdb->prefix."postmeta WHERE ".$wpdb->prefix."postmeta.meta_key = '".$loanKey."' AND ".$wpdb->prefix."postmeta.meta_value = '".$loanStatus."' AND ".$wpdb->prefix."posts.post_type = '".$selectedPostloan."' AND ".$wpdb->prefix."posts.post_status = '".$ispublish."' AND ".$wpdb->prefix."posts.ID = ".$wpdb->prefix."postmeta.post_id AND  ".$wpdb->prefix."posts.post_author = ".$oneUser->ID, $selectedPostloan
								                                                    ), ARRAY_A);
								                            
								            $dashboard_area .= '<tr>
									                                    <td>'.ucwords( $userName[0] ).'</td>
									                                    <td>'.strtolower ( $oneUser->user_email ).'</td>
									                                    <td>'.$phnNumber[0].'</td>
									                                <td> ';
									                                if(!empty($usersApproveLoans)){ 
									                                $dashboard_area .= count($usersApproveLoans); 
									                                }else{  
									                                $dashboard_area .= $zero; 
									                                } 
									        $dashboard_area .=      '</td>
									                                 <td>';
									                                if(!empty($sqlCompleteLons)){ 
									                                $dashboard_area .=	count($sqlCompleteLons); 
									                                }else{
									                                $dashboard_area .= $zero;
									                                }
									        $dashboard_area .=      '</td><td>';
									                            if($isUserApproved[0] == 'not_approved' ){
									                            	 $dashboard_area .=  '<a href="?page='.$dashpage.'&userid='.base64_encode( $oneUser->ID ).'">Approve User</a>';
									                            }else{
									                            	 $dashboard_area .= 'Approved';
									                            }

								           $dashboard_area .=  '</td><td><a href="?page='.$edituserpagee.'&thisuser='.base64_encode( $oneUser->ID ).'">Edit</td></tr> ';
								                                } 
								                            } 
								     $dashboard_area .= '</tbody>
								                    </table>';
											$total = ceil( count( $getUsersAll ) / $per_page); 
											// For more than 1 page
											if ( $total > 0 )  {
											// get the current page

													if( get_option('permalink_structure') ) {
													   $format = '&paged=%#%';
													}
												 $dashboard_area .=	paginate_links(array(
																'base'     => get_pagenum_link(1) . '%_%',
																'format'   => $format,
																'current'  => $paged,
																'total'    => $total,
																'mid_size' => 5,
																'type'     => 'nav',
																'end_size' => 1,
																));
											}      
								        $dashboard_area .=  '</div>
								            </div>
								        </div>
								    </div>
					</div>';
    return $dashboard_area;
    }
}