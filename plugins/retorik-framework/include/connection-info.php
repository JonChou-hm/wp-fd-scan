<?php
if (!defined('ABSPATH')) exit;

echo '<h1>' . esc_html__('Retorik connection informations', 'retorik-framework') . '</h1>';
echo '<p>' . esc_html__('You are connected as :', 'retorik-framework') . '&nbsp<b>' . esc_html($retorik_username) . '</b></p>';
echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
  wp_nonce_field('retorik_logout_action', 'retorik_logout_nonce');
  echo '<input type="hidden" name="action" value="retorik_logout">';
  echo '<button type="submit" name="logout_submit" value="logout" class="button-secondary">' . esc_html__('Disconnect', 'retorik-framework') . '</button>';
  echo '<a href="' . esc_url(admin_url('admin.php?page=retorik-option')) . '" class="button-primary">' . esc_html__('See options', 'retorik-framework') . '</a>';
echo '</form>';
