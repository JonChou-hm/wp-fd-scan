<?php
/**
 * Plugin Name:       Owldraft Newsletter
 * Plugin URI:        https://owldraft.com/plugins/owldraft-newsletter/
 * Description:       Publish a post and it goes out as a beautiful email, through your own Resend account. Your list stays in your own WordPress.
 * Version:           0.9.2
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Owldraft
 * Author URI:        https://owldraft.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       owldraft-newsletter
 */

defined( 'ABSPATH' ) || exit;

define( 'OWLDRAFT_NEWSLETTER_VERSION', '0.9.2' );
define( 'OWLDRAFT_NEWSLETTER_FILE', __FILE__ );
define( 'OWLDRAFT_NEWSLETTER_DIR', plugin_dir_path( __FILE__ ) );
define( 'OWLDRAFT_NEWSLETTER_URL', plugin_dir_url( __FILE__ ) );

require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-resend.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-addresses.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-setup.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-sync.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-admin.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-subscribers.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-subscribers-admin.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-import.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-import-admin.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-login.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-subscribe.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-email-design.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-email.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-design-admin.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-editor.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-send.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-webhook.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-stats.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-stats-admin.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter-watch.php';
require_once OWLDRAFT_NEWSLETTER_DIR . 'inc/class-owldraft-newsletter.php';

Owldraft_Newsletter::instance();
