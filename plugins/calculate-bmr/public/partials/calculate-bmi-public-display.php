<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- This file should primarily consist of HTML with a little bit of PHP. -->

<div class="bmi-main-bg">
    <div class="bmi-card">            
        <div class="bmi-circle flex">
            <p class="bmi-title"><a rel="nofollow" href="https://www.calculator.io/bmi-calculator/" target="_blank">Calculate BMI</a></p>
            <h1 class="bmi-value"> <?php esc_html_e( 'BMI', 'calculate-bmr' ); ?>  </h1>
            <h3 class="bmi-data"> <?php esc_html_e( 'Normal', 'calculate-bmr' ); ?> </h3>
        </div>
        
        <div class="bmi-input-body">
            <div class="bmi-fields ">
                <input type="number" id="bmi-weight" />
                <span> <?php esc_html_e( 'Kg', 'calculate-bmr' ); ?></span>
            </div>

            <div class="bmi-fields ">
                <input type="number" id="bmi-height" >
                <span> <?php esc_html_e( 'Cm', 'calculate-bmr' ); ?> </span>
            </div>
        </div>                        
        <button class="calc-value" onclick="getbmivalue()"><?php esc_html_e( 'Calculate', 'calculate-bmr' ); ?></button>
    </div>
</div>