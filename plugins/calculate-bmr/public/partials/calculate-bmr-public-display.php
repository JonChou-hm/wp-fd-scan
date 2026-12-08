<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Provide a public-facing view for the plugin
 *
 * This file is used to markup the public-facing aspects of the plugin.
 *
 * @link       https://wpcodecrafter.com/
 * @since      1.0.0
 *
 * @package    Calculate_Bmr
 * @subpackage Calculate_Bmr/public/partials
 */
?>

<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<div class="bmr-main-bg">
    <div class="bmr-card">
       <div class="bmr-top">
           <h2><a rel="nofollow" href="https://www.calculator.io/bmr-calculator/" target="_blank">Calculate BMR</a></h2>
       </div>
        <div class="bmr-fields ">
            <input type="number" id="bmr-height" placeholder="<?php echo esc_attr__( 'Height in cm', 'calculate-bmr' ); ?>" >
        </div>

        <div class="bmr-fields ">
            <input type="number" id="bmr-weight" placeholder="<?php echo esc_attr__( 'Weight in kg', 'calculate-bmr' ); ?>" >
        </div>

        <div class="bmr-fields ">
            <input type="number" id="bmr-age" placeholder="<?php echo esc_attr__( 'Age', 'calculate-bmr' ); ?>" >
        </div>

        <div class="bmr-fields ">
            <span for="gender" id="bmr-gender"><?php esc_html_e( 'Gender:', 'calculate-bmr' ); ?></span>
            <span><?php esc_html_e( 'Male', 'calculate-bmr' ); ?></span>
            <input type="radio" id="bmr-male" name="gender" value="male" checked>
            <span><?php esc_html_e( 'Female', 'calculate-bmr' ); ?></span>
            <input type="radio" id="bmr-female" name="gender" value="female">
        </div>

        <div class="bmr-fields ">
            <input type="text" id="bmr-value" placeholder="<?php echo esc_attr__( 'Result...', 'calculate-bmr' ); ?>" >
        </div>

        <div class="bmr-fields ">
                <button type="submit" id="" class="btn-submit" onclick="getbmrvalue()"><?php esc_html_e( 'Calculate BMR', 'calculate-bmr' ); ?></button>
        </div>
    </div>
</div>