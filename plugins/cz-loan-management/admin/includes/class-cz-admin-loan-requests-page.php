<?php
/** Loan Lists Class Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_Requests_Class {
	public static function Cz_Admin_Requests_function(){

		global $wpdb;
		
		$requestpage     = 'cz-requests_page_init';
		$editLoanPage    = 'cz-loan-management-loan-edit';
		$viewloanPage    = 'cz-loan-management-loan-view';
		if(isset($_GET['approve_loan'])){
			$loaId       = sanitize_text_field( base64_decode( $_GET['approve_loan'] ) );
			$userId      = sanitize_text_field( base64_decode( $_GET['useris'] ) );
			$status      = 'inprogress';
		
			$approveloan = 'yes';
			$admin       = get_current_user_id();
			update_post_meta($loaId , 'loan_is_approve', $approveloan);
			update_post_meta($loaId , 'loan_status', $status);

			$loan_link = get_permalink($loaId);
			$title     = 'Loan Approved';
			$notificationId = wp_insert_post(array( 
			                            'post_title'  =>  $title, 
			                            'post_type'   =>  'notifications', 
			                            'post_author' =>  $admin, 
			                            'post_content'=>  $title,
			                            'post_status' =>  'publish'
			                         )
			                    );
			if(!empty($notificationId)){
				update_post_meta($notificationId , 'notification_link' , $loan_link);
				update_post_meta($notificationId , 'notification_for' , $userId);
			}

		    wp_redirect('?page='.$requestpage);
		}

		$pageIs = isset($_GET['paged']) ? sanitize_text_field($_GET['paged']) : '';
		if($pageIs == '' && $pageIs == NULL){ $paged = 1; }else{ $paged = $pageIs; }
		$selectedPostloan = 'loans';
		$ispublish        = 'publish';
		$per_page         = 10;
		$getLoans   = get_posts( array( 'post_type'  => $selectedPostloan , 'posts_per_page' => $per_page , 'paged' => $paged, 'post_status' => $ispublish , 'orderby' => 'ID' , 'order' => 'DESC') );
		$getLoansPages = get_posts( array( 'post_type'  => $selectedPostloan , 'post_status' => $ispublish ) );
		$loan_lists   = '';
		if(!empty($_GET['msg'])){
			$succ = sanitize_text_field( base64_decode( $_GET['msg'] ) );
		    $loan_lists .= ' <div class="updated notice">'.$succ.'</div>';
		}
		if(!empty($_GET['msgerr'])){
			$err = sanitize_text_field( base64_decode( $_GET['msgerr'] ) );
		    $loan_lists .= ' <div class="error">'.$err.'</div>';
		}  
		if(!empty($succ)){
		    $edit_loan .= ' <div class="updated notice">'.$succ.'</div>';
		}
		if(!empty($err)){
		    $edit_loan .= ' <div class="error">'.$err.'</div>';
		}
    $loan_lists .=  '<div class="wrapper">
						    <div class="page-wrap">
						        <div class="main-content">
						         <br/><h4>Loan Requests</h4><hr/>
						            <div class="container-fluid">
						                <div class="card-body">
						                <select style="width:100%; max-width:100%;" id="filter_by_loan_status">
                                                    <option value="">Filter By Loan Status</option>
                                                    <option value="pending">Unapprove Loans</option>
                                                    <option value="inprogress">In Progreess</option>
                                                    <option value="complete">Complete Loans</option>
                                                </select>
						                    <table id="advanced_table" class="table wp-list-table">
						                        <thead>
						                            <tr>
						                                <th class="manage-column">Title</th>
						                                <th class="manage-column">User Name</th>
						                                <th class="manage-column">Amount</th>
						                                <th class="manage-column">Payble Amount</th>
						                                <th class="manage-column">EMI (per month)</th>
						                                <th class="manage-column">Currency</th>
						                                <th class="manage-column">Date</th>
						                                <th class="manage-column">Status</th>
						                                <th class="manage-column">Duration</th>
						                                <th class="manage-column">Approve</th>
						                                <th class="manage-column">View</th>
						                                <th class="manage-column">Edit</th>
						                            </tr>
						                        </thead>
						                        <tbody id="loan-list-with-status">';
						                         if(!empty($getLoans)){
						                            foreach($getLoans as $oneLoan){

						                             $authorId = $oneLoan->post_author;
						                             $loanId   = $oneLoan->ID;

						                             $userName           = get_user_meta($authorId , 'czlm_fullname' , false);
						                             $loan_amount        = get_post_meta($loanId , 'loan_amount' , false);
						                             $amount_total       = get_post_meta($loanId , 'loan_amount_total' , false);
						                             $loan_emi_per_month = get_post_meta($loanId , 'loan_emi_per_month' , false);
						                             $loan_date          = get_post_meta($loanId , 'loan_date' , false);
						                             $loan_status        = get_post_meta($loanId , 'loan_status' , false);
						                             $loan_period        = get_post_meta($loanId , 'loan_period' , false);
						                             $loan_is_approve    = get_post_meta($loanId , 'loan_is_approve' , false);
						                             $loan_currency      = get_post_meta($loanId , 'loan_currency' , false);

						            $loan_lists .= '<tr>
							                                <td>'. implode(' ', array_slice(explode(' ', $oneLoan->post_title), 0, 10)) .'</td>
							                                <td>'. ucwords( $userName[0] ) .'</td>
							                                <td>'. $loan_amount[0] .'</td>
							                                <td>'. $amount_total[0] .'</td>
							                                <td>'. $loan_emi_per_month[0] .'</td>
							                                <td>'. $loan_currency[0] .'</td>
							                                <td>'. $loan_date[0] .'</td>
							                                <td>'. ucfirst( $loan_status[0] ) .'</td>
							                                <td>'. $loan_period[0] .' months</td>';
							                                if($loan_is_approve[0] == 'no') {
							        $loan_lists .=        '<td><a href="?page='.$requestpage.'&approve_loan='.base64_encode( $loanId ).'&useris='.base64_encode( $authorId ).'">Approve</a></td>';
							        } else {
							        $loan_lists .=        '<td>Already Approved</td>';
							        }
							        $loan_lists .=        '<td><a href="?page='.$viewloanPage.'&view_loan='.base64_encode( $loanId ).'">View</a></td>';                       
							        $loan_lists .=        '<td><a href="?page='.$editLoanPage.'&edit_loan='.base64_encode( $loanId ).'">Edit</a></td>';
						            $loan_lists .=  '</tr>';
						                                } 
						                            } 
						    $loan_lists .= '   </tbody>
						                    </table><div id="pages">';
                                          
						                    $total = ceil( count( $getLoansPages ) / $per_page); 
											// For more than 1 page
											if ( $total > 0 )  {
											// get the current page

													if( get_option('permalink_structure') ) {
													   $format = '&paged=%#%';
													}
												 $loan_lists .=	paginate_links(array(
																'base'     => get_pagenum_link(1) . '%_%',
																'format'   => $format,
																'current'  => $paged,
																'total'    => $total,
																'mid_size' => 5,
																'type'     => 'nav',
																'end_size' => 1,
																));
											}
								                
						    $loan_lists .='</div></div>
						            </div>
						        </div>
						    </div>
			</div>';
    return $loan_lists;
    }
}