<?php
/** Single post page for frontend **/
get_header(); /** Add front header in page **/

global $wpdb , $err , $succ ,$post;
$backPage   =  esc_url( site_url('/cz-profile/') );

$is_approve = get_post_meta($post->ID, 'loan_is_approve', false);
$attachment = get_post_meta($post->ID, 'loan_attachment', false);
$emi        = get_post_meta($post->ID, 'loan_emi_per_month', false);
$pybltotal  = get_post_meta($post->ID, 'loan_amount_total', false);
$loanamount = get_post_meta($post->ID, 'loan_amount', false);
$percentage = get_post_meta($post->ID, 'loan_percentage', false);
$currency   = get_post_meta($post->ID, 'loan_currency', false);
$period     = get_post_meta($post->ID, 'loan_period', false);
$userName   = get_user_meta($post->post_author, 'czlm_fullname', false);

$emidates   = get_post_meta($post->ID, 'loan_emi_dates' , false);
$arrayEmis  = explode(",", $emidates[0]);
$currentDate= date('Y-m-d');

for ($i=1; $i<= date('t'); $i++) {
	$checkDate = date('Y-m-d', strtotime('+'.$i.' days', strtotime($currentDate)));
	if(in_array($checkDate ,  $arrayEmis )){
	  $thismonthEmidate = $checkDate;
	}else{
		$thismonthEmidate = 'n/a';
	}
}
$nextMonth     = date('m', strtotime('+1 month', strtotime($currentDate) ) );
$nextmonthsFirstDate = date('Y-'.$nextMonth.'-01');
$year          = date('Y');
$nextmonthdays = cal_days_in_month(CAL_GREGORIAN, $nextMonth, $year);
for ($i=1; $i<= $nextmonthdays; $i++) {
	$checkDatenext = date('Y-m-d', strtotime('+'.$i.' days', strtotime($nextmonthsFirstDate)));
	if(in_array($checkDatenext ,  $arrayEmis )){
	  $nextmonthemi = $checkDatenext;
	}
}

?>
	<div class="container my-sigle-container">
	  <div class="title h1 text-center"><?php esc_html_e( ucfirst($post->post_title) ); ?></div>
	  <!-- Card Start -->
	  <div class="card" style="background-color: transparent; border: none;">
	    <div class="row ">

		      <div class="col-md-8">
		        <div class="card-block">
		          <h4 class="card-title">Loan is approved (Yes/No).&nbsp;<?php esc_html_e( ucfirst( $is_approve[0] ) ); ?></h4>
		           <p class="card-text">This month EMI date is:   <strong><?php esc_html_e( $thismonthEmidate ); ?></strong></p>
		           <p class="card-text">Next month EMI date is:   <strong><?php esc_html_e( $nextmonthemi ); ?></strong></p>
		          <p class="card-text">Loan apply by  <strong><?php esc_html_e( ucwords( $userName[0] ) ); ?> .</strong></p>
		       <p class="card-text">Total loan amount is <strong><?php esc_html_e( $loanamount[0] ); ?>&nbsp;<?php esc_html_e( $currency[0] ); ?> .</strong></p>
		         <p class="card-text">Loan`s per month EMI is  <strong><?php esc_html_e( $emi[0] ); ?>&nbsp;<?php esc_html_e( $currency[0] ); ?> .</strong></p>
		          <p class="card-text">Percentage on loan is <strong><?php esc_html_e( $percentage[0] ); ?>% .</strong></p>
		          <p class="card-text">Loan Period is <strong><?php esc_html_e( $period [0] ); ?> months .</strong></p>
		          <p class="card-text">Total Payble Loan Amount is  <strong><?php esc_html_e( $pybltotal[0] ); ?>&nbsp;<?php esc_html_e( $currency[0] ); ?></strong> .</p>
		          <p class="card-text">Detail:<?php esc_html_e( ucfirst($post->post_content) ); ?></p>
		          <a href="<?php echo esc_url( $backPage ) ; ?>" class="mt-auto btn btn-primary  ">Back</a>
		        </div>
		      </div>

		      <div class="col-md-4" style="margin-top:  10px;">
		        <div id="CarouselTest" class="carousel slide" data-ride="carousel">
		          <div class="carousel-inner">
		            <div class="carousel-item active">
		              <img class="d-block my-pop-image" id="popImg" src="<?php echo esc_url( $attachment[0] ) ; ?>" alt="<?php esc_html_e( ucfirst($post->post_title) ); ?>">
			            <div id="myModal" class="modal">
							<span class=" closeImg">&times;</span>
							<img class="modal-content" id="img01">
							<div id="caption"></div>
					    </div>
		            </div>
		          </div>

		        </div>
		      </div>
	      <!-- End of carousel -->
	    </div>
	  </div>
	  <!-- End of card -->

	</div>
<?php get_footer();  /** Add front footer in page **/ ?>