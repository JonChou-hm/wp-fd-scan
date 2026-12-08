<?php
if (!defined('ABSPATH')) exit;
class MPSEO_Multisite {
 static function init(){if(is_multisite())add_action('network_admin_menu',[__CLASS__,'menu']);}
 static function menu(){add_menu_page('Multipify SEO Boost Network','Multipify SEO Boost','manage_network_options','mpseo-network',[__CLASS__,'page'],'dashicons-chart-line',58);}
 static function page(){if(!current_user_can('manage_network_options'))return;$sites=get_sites(['number'=>200]);echo ('<div class="wrap"><h1>' . esc_html__('Multipify SEO Boost — Network', 'multipify-seo-boost') . '</h1><p>' . esc_html__('Overview of the sites in the WordPress Multisite network.', 'multipify-seo-boost') . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__('Site', 'multipify-seo-boost') . '</th><th>URL</th><th>Multipify SEO Boost</th></tr></thead><tbody>');foreach($sites as $s){switch_to_blog($s->blog_id);$active=is_plugin_active(plugin_basename(MPSEO_FILE));echo '<tr><td>'.esc_html(get_bloginfo('name')).'</td><td><a href="'.esc_url(home_url('/')).'" target="_blank">'.esc_html(home_url('/')).'</a></td><td>'.($active?esc_html__('✓ Active', 'multipify-seo-boost'):'—').'</td></tr>';restore_current_blog();}echo '</tbody></table></div>';}
}
