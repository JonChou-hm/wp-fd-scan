<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FPFHACD_Support {

    const CONTACT_URL = 'https://mediuminteractive.com/contact/';

    /**
     * Reusable support / brand box shown at the bottom of every plugin screen.
     */
    public static function render_box() {
        ?>
        <div class="cps-support-box">
            <div class="cps-support-text">
                <strong>Need help or have a feature request?</strong>
                <span>This plugin is built and maintained by Medium Interactive.</span>
            </div>
            <a href="<?php echo esc_url( self::CONTACT_URL ); ?>" target="_blank" class="button button-primary">Contact Support</a>
        </div>
        <?php
    }
}