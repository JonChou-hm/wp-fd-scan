<?php
/**
 * Template for the shortcodes help popup on the admin panel
 *
 * @see https://posts-table.com/codex/
 * @version 1.0.8
 */
if (!defined('ABSPATH'))
    die('No direct access allowed');

$tableon_shortcodes = [
    'tableon' => 'https://posts-table.com/shortcode/tableon/',
    'tableon_button' => 'https://posts-table.com/shortcode/tableon_button/',
    'tableon_single' => 'https://posts-table.com/shortcode/tableon_single/',
    'tableon_single_btn' => 'https://posts-table.com/shortcode/tableon_single_btn/',
    'tableon_gallery' => 'https://posts-table.com/shortcode/tableon_gallery/',
    'tableon_drop_down' => 'https://posts-table.com/shortcode/tableon_drop_down/',
    'tableon_popup_iframe_button' => 'https://posts-table.com/shortcode/tableon_popup_iframe_button/',
];
?>

<ul>
    <?php foreach ($tableon_shortcodes as $tableon_shortcode => $tableon_link): ?>
        <li><a href="<?php echo esc_url($tableon_link) ?>" target="_blank">[<?php echo esc_html($tableon_shortcode) ?>]</a></li>
    <?php endforeach; ?>
</ul>

<p><a href="<?php echo esc_url('https://posts-table.com/codex/') ?>" target="_blank" class="tableon-btn"><?php esc_html_e('All shortcodes and hooks', 'posts-table-filterable') ?></a></p>
