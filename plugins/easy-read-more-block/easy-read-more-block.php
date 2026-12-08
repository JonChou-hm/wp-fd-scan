<?php
/**
 * Plugin Name:       Easy Read More Block
 * Description:       Add a "Read more" link to any published post, page or custom post type, picked from a searchable list.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Vinoj Cardoza
 * Author URI:        https://www.vinojcardoza.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       easy-read-more-block
 *
 * @package EasyReadMoreBlock
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

add_action('init', function () {
    register_block_type(__DIR__ . '/build/easy-read-more-block');
});
