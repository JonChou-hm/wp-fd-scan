<?php
/**
 * Plugin Name: EZ Auditions
 * Plugin URI: https://ezauditions.com
 * Description: Manage audition events, rooms, time slots, and reservations.
 * Version: 1.0.4
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Kelly Turner
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ez-auditions
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'EZAU_VERSION', '1.0.4' );
define( 'EZAU_DB_VERSION', '1.0.10' );
define( 'EZAU_PLUGIN_FILE', __FILE__ );
define( 'EZAU_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EZAU_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once EZAU_PLUGIN_DIR . 'admin/class-admin.php';
require_once EZAU_PLUGIN_DIR . 'admin/class-settings.php';


require_once EZAU_PLUGIN_DIR . 'includes/class-installer.php';

require_once EZAU_PLUGIN_DIR . 'includes/frontend/class-shortcodes.php';

require_once EZAU_PLUGIN_DIR . 'includes/support/class-form-helpers.php';
require_once EZAU_PLUGIN_DIR . 'includes/support/class-date-time.php';

require_once EZAU_PLUGIN_DIR . 'includes/validation/class-event-validator.php';
require_once EZAU_PLUGIN_DIR . 'includes/validation/class-room-validator.php';
require_once EZAU_PLUGIN_DIR . 'includes/validation/class-slot-validator.php';
require_once EZAU_PLUGIN_DIR . 'includes/validation/class-generate-slots-validator.php';
require_once EZAU_PLUGIN_DIR . 'includes/validation/class-reservation-validator.php';
require_once EZAU_PLUGIN_DIR . 'includes/validation/class-validation-report.php';
require_once EZAU_PLUGIN_DIR . 'includes/validation/class-validation-list.php';
require_once EZAU_PLUGIN_DIR . 'includes/validation/class-reservation-page-validator.php';

require_once EZAU_PLUGIN_DIR . 'includes/services/class-export.php';
require_once EZAU_PLUGIN_DIR . 'includes/services/class-email-template.php';
require_once EZAU_PLUGIN_DIR . 'includes/services/class-mailer.php';
require_once EZAU_PLUGIN_DIR . 'includes/services/class-activity.php';
require_once EZAU_PLUGIN_DIR . 'includes/services/class-review-prompt.php';
require_once EZAU_PLUGIN_DIR . 'includes/services/class-feedback.php';

// UI Framework.
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-ui.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-page-header.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-action-bar.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-notices.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-schedule-summary.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-summary-card.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-metric-card.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-reservation-page-status.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-event-settings-modal.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-cancel-reservation-modal.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-confirm-reservation-modal.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-card.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-activity-icon.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-modal.php';
require_once EZAU_PLUGIN_DIR . 'includes/ui/class-confirmation-modal.php';

register_activation_hook(
    __FILE__,
    array(
        'EZAU_Installer',
        'activate',
    )
);

add_action(
    'plugins_loaded',
    function () {

        EZAU_Installer::maybe_upgrade();

        new EZAU_Admin();

        new EZAU_Review_Prompt();

        EZAU_Feedback::init();

        new EZAU_Shortcodes();

    }
);

add_action(
    'admin_init',
    array(
        'EZAU_Reservation',
        'cleanup_expired',
    )
);