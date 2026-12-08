<?php
global $sip_default_settings;
$sip_default_settings = [
    'sip_title' => 'SIP CALCULATOR',
    'sip_title_font' => '60',
    'sip_expexted_amt_label_color' => '#000000',
    'sip_title_color' => '#000000',
    'sip_slider_activ_color' => '#75a2d7',
    'sip_slider_progress_color' => '#e6e6e6',
    'sip_slider_thumb_back_color' => '#fdf8f8',
    'sip_investamount_color' => '#c8daee',
    'sip_profitamount_color' => '#2d629a',
    'sip_time_back_color' => '#e7f4fd',
    'sip_time_text_color' => '#000000',
    'sip_enable_chart' => '1',
    'sip_enable_table' => '1',
    'expected_amount_text' => 'Expected Amount',
    'amount_invested_text' => 'Amount Invested',
    'profit_earned_text' => 'Profit Earned',
    'default_invested_amount' => '10000',
    'min_invested_amount' => '100',
    'max_invested_amount' => '100000',
    'default_investment_period' => '10',
    'min_investment_period' => '1',
    'max_investment_period' => '30',
    'default_expected_annual' => '12',
    'min_expected_annual' => '1',
    'max_expected_annual' => '30',
    'sip_result_head_back_color' => '#e8e8e8',
    'sip_result_head_text_color' => '#000000',
    'sip_result_body_bg_color' => '#f5f5f5',
    'sip_result_body_text_color' => '#000000',
    'sip_result_body_hover_bg_color' => '#dbdbdb',
    'sip_chart_type'=> 'doughnut_chart',
    'sip_currency_symbol'=> '$',
    'sip_amount_label' => 'SIP Amount',
    'future_value_label' => 'Future Value',
    'caption' => 'Projected SIP returns for various time durations.[ @rate ]',
    'duration_label'=> 'Duration',
    'invested_amount_label' => 'Investment Amount($): *',
    'investment_type_label' => 'Investment Type: *',
    'investment_period_label' => 'Investment Period (Years) : *',
    'expected_annual_return_label' => 'Expected Annual Returns (%) *',
    'adjust_Inflation_label' => 'Adjust for Inflation ?',
    
		                  
  
];
function sip_get_setting($key) {
    global $sip_default_settings;
    return get_option($key, $sip_default_settings[$key]);
}