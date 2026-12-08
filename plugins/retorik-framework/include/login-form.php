<?php
if (!defined('ABSPATH')) exit;

echo '<h1>' . esc_html__('Connection', 'retorik-framework') . '</h1>';
echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<label for="username" style="padding-right: 10px;">' . esc_html__('Username', 'retorik-framework') . '</label>';
    echo '<input type="text" id="username" name="username" required><br><br>';
    
    echo '<label for="password" style="padding-right: 10px;">' . esc_html__('Password', 'retorik-framework') . '</label>';
    echo '<input type="password" id="password" name="password" required><br><br>';
    
    wp_nonce_field('retorik_login_action', 'retorik_login_nonce');
    echo '<input type="hidden" name="action" value="retorik_login">';
    echo '<input type="submit" name="login_submit" value="' . esc_attr__('Connect', 'retorik-framework') . '">';
echo '</form>';
