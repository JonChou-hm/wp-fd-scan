<?php

/**
 * Initial admin setup
 *
 * Setup of the plugin.
 *
 * @link       https://atl-software.net/
 * @since      1.0.2
 *
 * @package    Aec
 * @subpackage Aec/admin/partials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<div class="wrap aec-admin-wrap">
	<?php Aec_Admin_Settings::render_settings_page_header( 'AEC' ) ?>

    <div class="aec-admin-container aec-admin-container--setup">

        <form name="OptionsForm" method="post" action="options.php" onsubmit="return saveWpOptions();" class="aec-admin-setup-form">
			<?php settings_fields( 'aec-options' ); ?>

            <img src="<?php echo esc_url( AEC_URL . '/admin/img/logo-aec-kiosque.svg' ) ?>" alt="aec kiosque" class="aec-admin-setup-form__brand"/>

            <div class="aec-admin-setup-form_heading">
				<?php echo esc_html( AEC()->t( 'Welcome' ) ) ?>
            </div>
            <p class="aec-admin-setup-form__subheading">
				<?php echo esc_html( AEC()->t( 'To start using AEC please provide your AEC Secret Key.' ) ) ?>
            </p>

            <div class="aec-admin-form-group">
                <label for="aec_extranet_api_token" class="aec-admin-form-label">
					<?php echo esc_html( AEC()->t( 'AEC Secret key' ) ) ?>
                </label>
                <input
                        id="aec_extranet_api_token"
                        type="text"
                        name="aec_extranet_api_token"
                        value="<?php echo esc_attr( get_option( 'aec_extranet_api_token' ) ) ?>"
                        class="aec-admin-form-input"
                />
            </div>

            <input
                    type="submit"
                    name="submit"
                    id="submit"
                    class="aec-admin-button aec-admin-button--primary aec-admin-button--form"
                    value="<?php echo esc_attr( AEC()->t( 'Activate' ) ) ?>"
            />

            <div class="aec-admin-form__footer">
                <a href="#">
					<?php echo esc_html( AEC()->t( 'Request help' ) ) ?>
                </a>
                <span>AEC V. <?php echo esc_html( AEC_VERSION ) ?></span>
            </div>
        </form>

    </div>
</div>

<script>
    function saveWpOptions() {
        if (!document.forms["OptionsForm"]["aec_extranet_api_token"].value) {
            window.alert("Please enter your AEC Secret Key");
            name.focus();
            return false;
        }

        return true;
    }
</script>
