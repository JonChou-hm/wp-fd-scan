<?php
/**
 * Business Card Template
 *
 * @package       Business Card Template
 * @author        Fahim Full Stack Web Developer
 * @license       gplv2
 * @version       1.0.1
 *
 * @wordpress-plugin
 * Plugin Name:   Business Card Template
 * Plugin URI:    https://www.fahimshakir.com/blog/business-card-template
 * Description:   Business Card Template
 * Version:       1.0.1
 * Author:        Fahim Full Stack Web Developer
 * Author URI:    https://fahimshakir.com/
 * Text Domain:   business-card-template
 * License:       GPLv2
 * License URI:   https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 5.6
 * Support Email: info@fahimshakir.com
 *
 * You should have received a copy of the GNU General Public License
 * along with Business Card Template. If not, see <https://www.gnu.org/licenses/gpl-2.0.html/>.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
 
function business_card_template_block_init() {
    wp_register_script(
        'business-card-template-block',
        plugins_url( 'build/index.js', __FILE__ ),
        array( 'wp-blocks', 'wp-editor', 'wp-element', 'wp-components' ),
        filemtime( plugin_dir_path( __FILE__ ) . 'build/index.js' ),true
    );
    register_block_type( 'business-card-template/block', array(
        'editor_script' => 'business-card-template-block',
    ) );
}
add_action( 'init', 'business_card_template_block_init' );

function business_card_template_assets() {
    wp_enqueue_script(
        'business-card-template-block',
        plugins_url( 'build/index.js', __FILE__ ),
        array( 'wp-blocks', 'wp-element', 'wp-editor', 'wp-components' ),
        filemtime( plugin_dir_path( __FILE__ ) . 'build/index.js' ),true
    );
    wp_enqueue_style(
        'business-card-template-style',
        plugins_url( 'style.css', __FILE__ ),
        array(),
        filemtime( plugin_dir_path( __FILE__ ) . 'style.css' )
    );
}
add_action( 'enqueue_block_assets', 'business_card_template_assets' );
