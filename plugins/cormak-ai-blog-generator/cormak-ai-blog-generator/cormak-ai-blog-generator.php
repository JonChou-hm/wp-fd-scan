<?php
/**
 * Plugin Name:       Cormak – AI Blog Generator
 * Plugin URI:        https://cormak.app/integrations
 * Description:       Write SEO blog posts with AI in bulk: topic ideas, full articles with headings, FAQ and cover images, imported as drafts or scheduled posts with categories, tags and SEO meta.
 * Version:           1.0.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Cormak
 * Author URI:        https://cormak.app
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cormak-ai-blog-generator
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

define( 'CORMAK_BLOG_VERSION', '1.0.4' );
define( 'CORMAK_BLOG_FILE', __FILE__ );
define( 'CORMAK_BLOG_DIR', plugin_dir_path( __FILE__ ) );
define( 'CORMAK_BLOG_URL', plugin_dir_url( __FILE__ ) );

require_once CORMAK_BLOG_DIR . 'includes/class-cormak-blog-client.php';
require_once CORMAK_BLOG_DIR . 'includes/class-cormak-blog-settings.php';
require_once CORMAK_BLOG_DIR . 'includes/class-cormak-blog-importer.php';
require_once CORMAK_BLOG_DIR . 'includes/class-cormak-blog-jobs.php';
require_once CORMAK_BLOG_DIR . 'includes/class-cormak-blog-rest.php';
require_once CORMAK_BLOG_DIR . 'includes/class-cormak-blog-frontend.php';
require_once CORMAK_BLOG_DIR . 'includes/class-cormak-blog-admin.php';

Cormak_Blog_Jobs::init();
Cormak_Blog_Rest::init();
Cormak_Blog_Frontend::init();
if ( is_admin() ) {
	Cormak_Blog_Admin::init();
}

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( Cormak_Blog_Jobs::CRON_HOOK );
		delete_transient( 'cormak_blog_account' );
	}
);
