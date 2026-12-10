<?php
/*
 * Plugin Name: GDPR CCPA Compliance & Cookie Consent Banner
 * Plugin URI: https://ninjateam.org/wordpress-gdpr-compliance/
 * Description: Become compliant with GDPR, CCPA, DPA, Google Ads consent mode, and other privacy regulations.
 * Version: 2.7.6
 * Author: NinjaTeam
 * Author URI: https://ninjateam.org
 * Requires PHP: 8.1
 */
define('NJT_GDPR_FILE', __FILE__);
define('NJT_GDPR_DIR', realpath(plugin_dir_path(NJT_GDPR_FILE)));
define('NJT_GDPR_URL', plugins_url('', NJT_GDPR_FILE));
define('NJT_GDPR_I18N', 'njt_gdpr');
define('NJT_GDPR_VERSION', '2.7.6');


if ( file_exists(dirname(__FILE__) . '/vendor/autoload.php') ) {
    require_once dirname(__FILE__) . '/vendor/autoload.php';
}

require_once NJT_GDPR_DIR . '/src/Cross.php';

require_once NJT_GDPR_DIR . '/src/functions.php';

require_once NJT_GDPR_DIR . '/src/init.php';
NjtGdpr::instance();

require_once NJT_GDPR_DIR . '/src/Policy.php';
$policy = new NjtGdprPolicy;
$policy->init();

require_once NJT_GDPR_DIR . '/src/Term.php';
$term = new NjtGdprTerm();
$term->init();

require_once NJT_GDPR_DIR . '/src/ForgetMe.php';
$forget_me = new NjtGdprForgetMe();
$forget_me->init();

require_once NJT_GDPR_DIR . '/src/DataAccess.php';
$data_access = new NjtGdprDataAccess();
$data_access->init();

require_once NJT_GDPR_DIR . '/src/DataBreach.php';
$data_breach = new NjtGdprDataBreach();
$data_breach->init();

require_once NJT_GDPR_DIR . '/src/DataRectification.php';
$data_rectification = new NjtGdprDataRectification();
$data_rectification->init();

require_once NJT_GDPR_DIR . '/src/Integrations.php';
$integrations = new NjtGdprIntegrations();
$integrations->init();

require_once NJT_GDPR_DIR . '/src/EuTraffic.php';
$eu_traffic = new NjtGdprEuTraffic();
$eu_traffic->init();

require_once NJT_GDPR_DIR . '/src/PrivacySettingsPage.php';
$privacy_settings_page = new NjtGdprPrivacySettingsPage();
$privacy_settings_page->init();

require_once NJT_GDPR_DIR . '/src/Unsubscribe.php';
$unsubscribe = new NjtGdprUnsubscribe();
$unsubscribe->init();
