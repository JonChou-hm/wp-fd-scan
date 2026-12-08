<?php
add_shortcode( 'sip_calculator', 'sip_calculator_create' );
function sip_calculator_create() {
	ob_start();
  
	$sip_title = sip_get_setting('sip_title');
	$sip_title_font = sip_get_setting('sip_title_font');
	$sip_title_color = sip_get_setting('sip_title_color');
	$sip_slider_activ_color = sip_get_setting('sip_slider_activ_color');
	$sip_slider_progress_color = sip_get_setting('sip_slider_progress_color');
	$sip_slider_thumb_back_color = sip_get_setting('sip_slider_thumb_back_color');
	$sip_time_back_color = sip_get_setting('sip_time_back_color');
	$sip_time_text_color = sip_get_setting('sip_time_text_color');
	$sip_enable_chart = sip_get_setting('sip_enable_chart');
	$sip_enable_table = sip_get_setting('sip_enable_table');
	$expected_amount_text = sip_get_setting('expected_amount_text');
	$amount_invested_text = sip_get_setting('amount_invested_text');
	$profit_earned_text = sip_get_setting('profit_earned_text');
	$default_invested_amount = sip_get_setting('default_invested_amount');
	$min_invested_amount = sip_get_setting('min_invested_amount');
	$max_invested_amount = sip_get_setting('max_invested_amount');
	$default_investment_period = sip_get_setting('default_investment_period');
	$min_investment_period = sip_get_setting('min_investment_period');
	$max_investment_period = sip_get_setting('max_investment_period');
	$default_expected_annual = sip_get_setting('default_expected_annual');
	$min_expected_annual = sip_get_setting('min_expected_annual');
	$max_expected_annual = sip_get_setting('max_expected_annual');
	$sip_expexted_amt_label_color = sip_get_setting('sip_expexted_amt_label_color');
	$sip_result_head_back_color = sip_get_setting('sip_result_head_back_color');
	$sip_result_head_text_color = sip_get_setting('sip_result_head_text_color');
	$sip_result_body_bg_color = sip_get_setting('sip_result_body_bg_color');
	$sip_result_body_text_color = sip_get_setting('sip_result_body_text_color');
	$sip_result_body_hover_bg_color = sip_get_setting('sip_result_body_hover_bg_color');
	$sip_currency_symbol = sip_get_setting('sip_currency_symbol');
	$sip_amount_label = sip_get_setting('sip_amount_label');
	$future_value_label = sip_get_setting('future_value_label');
	$caption = sip_get_setting('caption');
	$duration_label = sip_get_setting('duration_label');
	$invested_amount_label = sip_get_setting('invested_amount_label');
	$investment_type_label = sip_get_setting('investment_type_label');
	$investment_period_label = sip_get_setting('investment_period_label');
	$expected_annual_return_label = sip_get_setting('expected_annual_return_label');
	$adjust_Inflation_label = sip_get_setting('adjust_Inflation_label');
	$sip_investamount_color = sip_get_setting('sip_investamount_color');
	


	?>
	<style type="text/css">
		h1#primecap {
			font-size: <?php echo esc_attr($sip_title_font); ?>px;
			color: <?php echo esc_attr($sip_title_color); ?>;
		}
	    .sip_label_color{
             color: <?php esc_attr($sip_expexted_amt_label_color);?>
		}
		.chart_box{
			color: <?php esc_attr($sip_investamount_color);?>
		}
		.range_data_box .rangeslider__fill {
			background: <?php echo esc_attr($sip_slider_activ_color); ?>!important;
		}
		.range_data_box .rangeslider {
			background: <?php echo esc_attr($sip_slider_progress_color); ?>!important;
		}
		.range_data_box .rangeslider__handle {
			background: <?php echo esc_attr($sip_slider_thumb_back_color); ?>!important;
		}
		caption#tab_cap {
			background: <?php echo esc_attr($sip_time_back_color); ?>!important;
			color: <?php echo esc_attr($sip_time_text_color); ?>!important;
		}
		table.sip-cal-table.sip-cal-table-hover th, table.sip-cal-table.sip-cal-table-hover td {
			background-color: <?php echo esc_attr($sip_result_head_back_color); ?>!important;
		}
		#projectTable tr td {
			background-color: <?php echo esc_attr($sip_result_body_bg_color); ?>!important;
		}
		.res_table thead.sip-result-head {
			color: <?php echo esc_attr($sip_result_head_text_color); ?>!important;
		}
		tbody#projectTable tr td {
		    color: <?php echo esc_attr($sip_result_body_text_color); ?>!important;
		}
		#projectTable tr:hover td {
			background-color: <?php echo esc_attr($sip_result_body_hover_bg_color); ?>!important;
		}
		
	</style>
	
	<?php if($sip_enable_chart == "1"){ ?>
		<section class="sip-calc-header-section">
	    <div class="caption-cont">
	    	<h1 class="font-weight-bold" id="primecap"><?php echo esc_attr($sip_title); ?></h1>
	  	</div>
	  	<div class="containers-fluids">
	      	<div class="sip_calc_container">
				<div class="sip-calc">
					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="level1-clients">
								<?php echo esc_html($invested_amount_label,'sip-calculator'); ?>
							</label>
							<input type="text" class="sip_text_field" id="invstamount" value="<?php echo esc_attr($default_invested_amount); ?>" min="<?php echo esc_attr($min_invested_amount); ?>" max="<?php echo esc_attr($max_invested_amount); ?>" maxlength="6">
						</div>
						<div class="range">
							<input type="range" id="sip-amount-investment" value="<?php echo esc_attr($default_invested_amount); ?>" min="<?php echo esc_attr($min_invested_amount); ?>" max="<?php echo esc_attr($max_invested_amount); ?>">
						</div>
					</div>

					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="level1-clients">
								<?php echo esc_html($investment_type_label,'sip-calculator'); ?>
							</label>
							<div>
				              	<select id="invst_type">
				                	<option value="week" selected><?php echo esc_html("Weekly","sip-calculator"); ?></option>
				                	<option value="mon"><?php echo esc_html("Monthly","sip-calculator"); ?></option>
				                	<option value="quat"><?php echo esc_html("Quarterly","sip-calculator"); ?></option>
				              	</select>
				          	</div>
						</div>
					</div>

					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="daily-orders">
								<?php echo esc_html($investment_period_label,'sip-calculator'); ?>
							</label>
							<input type="text" class="sip_text_field" id="invstperiod" value="<?php echo esc_attr($default_investment_period); ?>" min="<?php echo esc_attr($min_investment_period); ?>" max="<?php echo esc_attr($max_investment_period); ?>" maxlength="2">
						</div>
						<div class="range">
							<input type="range" id="sip-amount-year-range" value="<?php echo esc_attr($default_investment_period); ?>" min="<?php echo esc_attr($min_investment_period); ?>" max="<?php echo esc_attr($max_investment_period); ?>">
						</div>
					</div>
					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="commission">
								<?php echo esc_html($expected_annual_return_label,'sip-calculator'); ?>
							</label>
							<input type="text" class="sip_text_field" id="expreturn" value="<?php echo esc_attr($default_expected_annual); ?>" min="<?php echo esc_attr($min_expected_annual); ?>" max="<?php echo esc_attr($max_expected_annual); ?>" maxlength="2">
						</div>
						<div class="range">
							<input type="range" id="sip-amount-return-range" value="<?php echo esc_attr($default_expected_annual); ?>" min="<?php echo esc_attr($min_expected_annual); ?>" max="<?php echo esc_attr($max_expected_annual); ?>">
						</div>
					</div>
	            	<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="level1-clients">
								<?php echo esc_html($adjust_Inflation_label,'sip-calculator'); ?> 
							</label>
							<div>
				              	<select id="inflation">
			                  		<option value="no" selected><?php echo esc_html("No Inflation","sip-calculator"); ?></option>
				                    <option value="6"><?php echo esc_html("6%","sip-calculator"); ?></option>
				                    <option value="8"><?php echo esc_html("8%","sip-calculator"); ?></option>
				                    <option value="10"><?php echo esc_html("10%","sip-calculator"); ?></option>
				                    <option value="12"><?php echo esc_html("12%","sip-calculator"); ?></option>
				                </select>
				          	</div>
						</div>
					</div>
				</div>
				
					<div id="result2" class="chart_box">
						<div class="sip_chart">
		                	<canvas id="myChart" width="400" height="400"></canvas>
		                </div>
		            </div>
		        
			</div>
	    </div>
	</section>
	<?php }else { ?>
		<section class="sip-calc-header-section">
	    <div class="caption-cont">
	    	<h1 class="font-weight-bold" id="primecap"><?php echo esc_attr($sip_title); ?></h1>
	  	</div>
	  	<div class="containers-fluids">
	      	<div class="sip_calc_container">
				<div class="sip-calc">
					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="level1-clients">
								<?php echo esc_html($invested_amount_label,'sip-calculator'); ?>
							</label>
							<input type="text" class="sip_text_field" id="invstamount" value="<?php echo esc_attr($default_invested_amount); ?>" min="<?php echo esc_attr($min_invested_amount); ?>" max="<?php echo esc_attr($max_invested_amount); ?>" maxlength="6">
						</div>
						<div class="range">
							<input type="range" id="sip-amount-investment" value="<?php echo esc_attr($default_invested_amount); ?>" min="<?php echo esc_attr($min_invested_amount); ?>" max="<?php echo esc_attr($max_invested_amount); ?>">
						</div>
					</div>

					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="level1-clients">
								<?php echo esc_html($investment_type_label,'sip-calculator'); ?>
							</label>
							<div>
				              	<select id="invst_type">
				                	<option value="week" selected><?php echo esc_html("Weekly","sip-calculator"); ?></option>
				                	<option value="mon"><?php echo esc_html("Monthly","sip-calculator"); ?></option>
				                	<option value="quat"><?php echo esc_html("Quarterly","sip-calculator"); ?></option>
				              	</select>
				          	</div>
						</div>
					</div>

					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="daily-orders">
								<?php echo esc_html($investment_period_label,'sip-calculator'); ?>
							</label>
							<input type="text" class="sip_text_field" id="invstperiod" value="<?php echo esc_attr($default_investment_period); ?>" min="<?php echo esc_attr($min_investment_period); ?>" max="<?php echo esc_attr($max_investment_period); ?>" maxlength="2">
						</div>
						<div class="range">
							<input type="range" id="sip-amount-year-range" value="<?php echo esc_attr($default_investment_period); ?>" min="<?php echo esc_attr($min_investment_period); ?>" max="<?php echo esc_attr($max_investment_period); ?>">
						</div>
					</div>
					<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="commission">
								<?php echo esc_html($expected_annual_return_label,'sip-calculator'); ?>
							</label>
							<input type="text" class="sip_text_field" id="expreturn" value="<?php echo esc_attr($default_expected_annual); ?>" min="<?php echo esc_attr($min_expected_annual); ?>" max="<?php echo esc_attr($max_expected_annual); ?>" maxlength="2">
						</div>
						<div class="range">
							<input type="range" id="sip-amount-return-range" value="<?php echo esc_attr($default_expected_annual); ?>" min="<?php echo esc_attr($min_expected_annual); ?>" max="<?php echo esc_attr($max_expected_annual); ?>">
						</div>
					</div>
	            	<div class="range_data_box">
						<div class="sip-field">
							<label class="sip_label" for="level1-clients">
								<?php echo esc_html($adjust_Inflation_label,'sip-calculator'); ?> 
							</label>
							<div>
				              	<select id="inflation">
			                  		<option value="no" selected><?php echo esc_html("No Inflation","sip-calculator"); ?></option>
				                    <option value="6"><?php echo esc_html("6%","sip-calculator"); ?></option>
				                    <option value="8"><?php echo esc_html("8%","sip-calculator"); ?></option>
				                    <option value="10"><?php echo esc_html("10%","sip-calculator"); ?></option>
				                    <option value="12"><?php echo esc_html("12%","sip-calculator"); ?></option>
									
				                </select>
				          	</div>
						</div>
					</div>
				</div>
			</div>
	    </div>
	</section>
    <?php } ?>
	
    <div class="containers-fluids" id="result_cont">
        <div class="containers">
		
        	<?php if($sip_enable_table == "1"){ ?>
	        <div class="containers_fluid_rows">
	            <div class="sip_calculator_col">
		            <div id="result1" class="summry_box">
	            		<div class="sip_calc_res_box">
			                <label for="first-name" class= "sip_label_color"><?php echo esc_attr($expected_amount_text.': '); ?><em class="sip_cal_alert"><?php echo esc_html("*","sip-calculator"); ?></em></label>
			                <span id="rf1" style="margin-left:5px; color:black; font-size: 22px; font-weight: 500;"><?php echo esc_html("Rs. ","sip-calculator"); ?>&nbsp;</span> 
		                </div>
		                <div class="sip_calc_res_box">			                
			                <label for="first-name" class= "sip_label_color" ><?php echo esc_attr($amount_invested_text.': '); ?><em class="sip_cal_alert"><?php echo esc_html("*","sip-calculator"); ?></em></label>
			                <span id="rf2" style="margin-left:5px; color:black; font-size: 22px; font-weight: 500;"><?php echo esc_html("Rs. ","sip-calculator"); ?>&nbsp;</span>
			            	</div>
		                <div class="sip_calc_res_box">
			                <label for="first-name" class= "sip_label_color" ><?php echo esc_attr($profit_earned_text.': '); ?><em class="sip_cal_alert"><?php echo esc_html("*","sip-calculator"); ?></em></label>
			                <span id="rf3" style="margin-left:5px; color:black; font-size: 22px; font-weight: 500;"><?php echo esc_html("Rs. ","sip-calculator"); ?>&nbsp;</span>
		            	</div>
		            </div>
	            </div>
	            <div class="res_table">
		            <div class="containers" id="result3">
		                <table class="sip-cal-table sip-cal-table-hover">
					      	<caption style="caption-side: top; text-align: center;" id="tab_cap"><?php echo $caption; ?></caption> 
				                <thead class="sip-result-head">
				                    <tr>
				                      <th class="durartion" scope="col"><?php echo esc_html($duration_label,"sip-calculator"); ?></th>
				                      <th class="sip_amount" scope="col"><?php echo $sip_amount_label;?> (<?php echo $sip_currency_symbol;?>)</th>
				                      <th class="future_amount" scope="col"><?php echo $future_value_label;?> (<?php echo $sip_currency_symbol;?>)</th>
				                    </tr>
				                </thead>
		                    <tbody id="projectTable">

		                    </tbody>
		                </table>
		            </div>
	            </div>
	        </div>
	    	<?php }else{ ?>
	    	<div class="containers_fluid_rows">
	            <div class="sip_calculator_col">
		            <div id="result1" class="summry_box">
	            		<div class="sip_calc_res_box">
			                <label for="first-name"><?php echo esc_attr($expected_amount_text.': '); ?><em class="sip_cal_alert"><?php echo esc_html("*","sip-calculator"); ?></em></label>
			                <span id="rf1" style="margin-left:5px; color:black; font-size: 22px; font-weight: 500;"><?php echo esc_html("Rs. ","sip-calculator"); ?>&nbsp;</span>
		                </div>
		                <div class="sip_calc_res_box">			                
			                <label for="first-name"><?php echo esc_attr($amount_invested_text.': '); ?><em class="sip_cal_alert"><?php echo esc_html("*","sip-calculator"); ?></em></label>
			                <span id="rf2" style="margin-left:5px; color:black; font-size: 22px; font-weight: 500;"><?php echo esc_html("Rs. ","sip-calculator"); ?>&nbsp;</span>
			            	</div>
		                <div class="sip_calc_res_box">
			                <label for="first-name"><?php echo esc_attr($profit_earned_text.': '); ?><em class="sip_cal_alert"><?php echo esc_html("*","sip-calculator"); ?></em></label>
			                <span id="rf3" style="margin-left:5px; color:black; font-size: 22px; font-weight: 500;"><?php echo esc_html("Rs. ","sip-calculator"); ?>&nbsp;</span>
		            	</div>
		            </div>
	            </div>
	        </div>
		    <?php } ?>
        </div>
    </div>
	<?php
	$content = ob_get_clean();
	return $content;
}