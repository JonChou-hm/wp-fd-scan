<?php
/** Admin Edit Loan Page **/
if(!defined( 'ABSPATH' ) ) {
	exit;
}

class CZ_Admin_View_Loan_Class {
	public static function Cz_Admin_View_Loan_function($this_id){

		global $wpdb , $err , $succ;

	    $loan              = get_post($this_id);
	    
	    $loan_is_approve       = get_post_meta($this_id , 'loan_is_approve' , false);
	    $loan_status           = get_post_meta($this_id , 'loan_status' , false);
	    
	    $userId            = $loan->post_author;
		$userName          = get_user_meta($userId,   'czlm_fullname' , false);
		$userprofileurl    = get_user_meta($userId ,  'czlm_profile_picture', false);
		$profileImageUrl   = $userprofileurl[0];
		$userCodeget       = get_user_meta($userId ,  'czlm_user_code', false);
		$userCode          = $userCodeget[0];
		$userfb_name       = get_user_meta($userId , 'czlm_facebook_name', false);
 		$fbname            = '"https://facebook.com/'.$userfb_name[0];
		$loan_attachment   = get_post_meta($this_id , 'loan_attachment' , false);
		$loan_amount       = get_post_meta($this_id , 'loan_amount' , false);
		$loan_period       = get_post_meta($this_id , 'loan_period' , false);

		$per_month         = get_post_meta($this_id , 'loan_emi_per_month' , false);
		$amount_total      = get_post_meta($this_id , 'loan_amount_total' , false);
		$loan_percentage   = get_post_meta($this_id , 'loan_percentage' , false);

		$loan_currency     = get_post_meta($this_id , 'loan_currency' , false);
		$loan_detail       = get_post_meta($this_id , 'loan_details' , false);

		$loan_date         = get_post_meta($this_id , 'loan_date' , false);
		$expectloandate    = strtotime($loan_date[0]);
		$loanExpectDate    = date('F j,Y', $expectloandate); 

		$timestampGet      = strtotime($loan->post_date);
		$postCreateDate    = date('F j,Y', $timestampGet); 

		$emidates   = get_post_meta($this_id, 'loan_emi_dates' , false);
		$arrayEmis  = explode(",", $emidates[0]);
		$currentDate= date('Y-m-d');
		//print_r($arrayEmis); die;
       /** Current month Emi **/
		for ($i=1; $i<= date('t'); $i++) {
			$checkDate = date('Y-m-d', strtotime('+'.$i.' days', strtotime($currentDate)));
			if(in_array($checkDate ,  $arrayEmis )){
				$thismonthEmidate = $checkDate;
			}else{
				$thismonthEmidate = 'n/a';
			}
		}
		/** Next month Emi **/
		$nextMonth     = date('m', strtotime('+1 month', strtotime($currentDate) ) );
		$nextmonthsFirstDate = date('Y-'.$nextMonth.'-01');
		$year          = date('Y');
		$nextmonthdays = cal_days_in_month(CAL_GREGORIAN, $nextMonth, $year);
		for ($i=1; $i<= $nextmonthdays; $i++) {
			$checkDatenext = date('Y-m-d', strtotime('+'.$i.' days', strtotime($nextmonthsFirstDate)));
			if(in_array($checkDatenext ,  $arrayEmis )){
			    $nextmonthemi = $checkDatenext;
			} else {
				$thismonthEmidate = 'n/a';
			}
		}

        // get_option( 'blogname' )
		$view_loan   = '';

		$view_loan  .= '<div class="row">
		<div class="col-lg-8 col-md-12 col-sm-12 col-xs-12">
			<div class="single-post">
			    <div class="post-header mb-5 text-center">
			        <h2 class="post-title mt-2">
			           '.$loan->post_title.'
			        </h2>
			        <div class="post-meta">
			            <span class="text-uppercase font-sm letter-spacing-1 mr-3">by <strong>'.ucwords( $userName[0] ).'</strong></span>
			            <span class="text-uppercase font-sm letter-spacing-1"><strong>'.$postCreateDate.'</strong></span>
			        </div>
			       
			    </div>
			    <div class="post-body">
			        <div class="entry-content">
			            '.$loan_detail[0].'
			           
			            <h3 class="mt-5 mb-3">Other Deatils</h3>
			            <ul>
							<li>This month EMI date is:  <strong>'.$thismonthEmidate.'</strong></p>
							<li>Next month EMI date is:  <strong>'.$nextmonthemi.'</strong></p>
			                <li>EMI Per Month <strong>'.$per_month[0].' '.$loan_currency[0].'</strong> ( every month in <strong>'.$loan_period[0].'</strong> months )</li>
			                <li>Loan Percentage: <strong>'.$loan_percentage[0].' %</strong></li>
			                <li>Total Payble Amount : <strong>'.$amount_total[0].' '.$loan_currency[0].'</strong></li>
			                <li>Loan Approved ? (Yes/No) : <strong>'.ucfirst($loan_is_approve[0]).'</strong></li>
			                <li>Loan Status is ? : <strong>'.ucfirst($loan_status[0]).'</strong></li>
			                <li>Loan Amount is <strong>'.$loan_amount[0].' '.$loan_currency[0].'</strong></li>
			                <li>Loan Currency is : <strong>'.$loan_currency[0].'</strong></li>
			                <li>User want loan on  <strong>'.$loanExpectDate.'</strong></li>
			                <li>Loan period is : <strong>'.$loan_period[0].' months</strong></li>
			                <li>Loan Amount : <strong>'.$loan_amount[0].'</strong></li>
			            </ul>
                        <img id="myImg" src="'.$loan_attachment[0].'" width="200" height="200"  alt="laon-attachment" >
						<div id="myModal" class="modal">
							<span class="close closeImg">&times;</span>
							<img class="modal-content" id="img01">
							<div id="caption"></div>
						</div>
			        </div>
			    </div>
			</div>	
			
	    </div>
		<div class="col-lg-4 col-md-6 col-sm-12 col-xs-12">
			<div class="sidebar sidebar-right" style=""position: relative;overflow: hidden;width: 100%;height: 100%;>
				<div class="sidebar-wrap mt-5 mt-lg-0">
					<div class="sidebar-widget about mb-5 text-center p-3" style="text-align: center!important;">
						<div class="about-author">
						    <img src="'.$profileImageUrl.'" alt="" class="img-fluid" style=" border-radius: 100%; width: 180px; height: 180px; border: 5px solid #eee;">
						</div>
					<h4 class="mb-0 mt-4" style="margin-top: 1.5rem!important;"><strong>'.$userName[0].'</strong></h4>';
					if(!empty($userCode)){
		               $view_loan .= '<p>User Code: <strong>'.$userCode.'</strong></p>';
				    }
		$view_loan .= '</div>
					<div class="sidebar-widget follow mb-5 text-center">
						<h4 class="text-center widget-title">Follow User</h4>
						<div class="follow-socials">
						    <a href='.$fbname.'"><i class="fab fa-facebook-f"></i></a>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>';
$view_loan .= '<div class="container-fluid">
  <h2>Amortization Table</h2>
  <table class="table table-striped">
    <thead>
      <tr>
        <th>Payment #</th>
        <th>Payment Date</th>
        <th>Starting Balance</th>
        <th>Payment Amount</th>
        <th>Principal</th>
        <th>Interest</th>
        <th>Ending Balance</th>
      </tr>
    </thead>
    <tbody>';

$principal = $loan_amount[0];
$interestRate = 0.06;
$numYears = 1;
$payment = $loan_amount[0];

$view_loan .= '<script>';
$view_loan .= 'function calculateAmortization(principal, interestRate, numYears, payment) {
                  let balance = principal;
                  let numPayments = numYears * 12;
                  let monthlyRate = interestRate / 12;
                  let amortization = [];

                  for (let i = 1; i <= numPayments; i++) {
                    let interest = balance * monthlyRate;
                    let principal = payment - interest;
                    balance -= principal;
                    amortization.push({
                      paymentNum: i,
                      paymentDate: new Date().toISOString().slice(0, 10),
                      startingBalance: balance + principal,
                      paymentAmount: payment.toFixed(2),
                      principal: principal.toFixed(2),
                      interest: interest.toFixed(2),
                      endingBalance: balance.toFixed(2)
                    });
                  }

                  return amortization;
                }';

$view_loan .= 'let amortizationData = calculateAmortization('.$principal.', '.$interestRate.', '.$numYears.', '.$payment.');';

$view_loan .= 'let tableBody = document.querySelector("tbody");';
$view_loan .= 'for (let row of amortizationData) {
                  let tr = document.createElement("tr");
                  tr.innerHTML = "<td>" + row.paymentNum + "</td>" +
                                  "<td>" + row.paymentDate + "</td>" +
                                  "<td>" + row.startingBalance + "</td>" +
                                  "<td>" + row.paymentAmount + "</td>" +
                                  "<td>" + row.principal + "</td>" +
                                  "<td>" + row.interest + "</td>" +
                                  "<td>" + row.endingBalance + "</td>";
                  tableBody.appendChild(tr);
                }';
$view_loan .= '</script>';

$view_loan .= '</tbody>
  </table>
</div>';

return $view_loan;
    }
}