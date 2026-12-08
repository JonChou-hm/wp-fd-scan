<?php
/**
 * Plugin Name: HTech Website Discovery
 * Plugin URI: https://www.htech-solutions.com/plugins/htech-ai-discovery.html
 * Description: Publish a structured Markdown index of public website content with editorial exclusions, custom descriptions, WooCommerce support, and optional SEO metadata filtering.
 * Version: 1.2.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: HTech Solutions
 * Author URI: https://www.htech-solutions.com/wordpress-plugins.html
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: htech-ai-discovery
 */
if (!defined('ABSPATH')) exit;
function htech_aid_options() {
    return wp_parse_args(get_option('htech_aid_options', array()), array('description'=>'', 'exclude'=>'', 'categories'=>0, 'descriptions'=>1, 'noindex'=>1, 'types'=>array(), 'links'=>'', 'section'=>'Additional resources'));
}
function htech_aid_clean($value) {
    return trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8'))));
}
function htech_aid_label($value) {
    return str_replace(array('\\','[',']'), array('\\\\','\\[','\\]'), htech_aid_clean($value));
}
// Check explicit per-post robots settings from supported SEO plugins.
function htech_aid_noindex($id) {
    if (get_post_meta($id, '_yoast_wpseo_meta-robots-noindex', true) === '1') return true;
    if (in_array('noindex', (array)get_post_meta($id, 'rank_math_robots', true), true)) return true;
    return false;
}
function htech_aid_description($p) {
    $raw = $p->post_excerpt;
    if (trim($raw) === '') {
        // Do not render blocks, shortcodes or dynamic content.
        $raw = preg_replace('/<!--.*?-->/s', ' ', $p->post_content);
    }
    return wp_html_excerpt(htech_aid_clean(strip_shortcodes($raw)), 240, '…');
}
function htech_aid_generate() {
    $o = htech_aid_options();
    $exclude = wp_parse_id_list($o['exclude']);
    $out = '# ' . htech_aid_clean(get_bloginfo('name')) . "\n\n";
    $desc = htech_aid_clean($o['description'] ?: get_bloginfo('description'));
    if ($desc !== '') $out .= '> ' . $desc . "\n\n";
    $types = array('page'=>'Pages','post'=>'Posts');
    foreach (htech_aid_public_types() as $name=>$obj) {
        if (in_array($name, (array)$o['types'], true)) $types[$name] = $obj->labels->name;
    }
    foreach ($types as $type=>$heading) {
        $q = new WP_Query(array('post_type'=>$type,'post_status'=>'publish','has_password'=>false,'posts_per_page'=>100,'paged'=>1,'orderby'=>'ID','order'=>'ASC','post__not_in'=>$exclude,'ignore_sticky_posts'=>true,'update_post_meta_cache'=>true,'update_post_term_cache'=>false));
        $lines = array();
        while (true) {
            foreach ($q->posts as $p) {
                if ($p->post_status !== 'publish' || $p->post_password !== '' || !is_post_publicly_viewable($p)) continue;
                if (get_post_meta($p->ID, '_htech_aid_exclude', true) === '1') continue;
                if ($o['noindex'] && htech_aid_noindex($p->ID)) continue;
                $url = get_permalink($p);
                if (!$url) continue;
                $line = '- [' . htech_aid_label(get_the_title($p)) . '](' . str_replace(array('(',')',' '),array('%28','%29','%20'),esc_url_raw($url)) . ')';
                $excerpt = $o['descriptions'] ? htech_aid_description($p) : '';
                if ($excerpt !== '') $line .= ': ' . $excerpt;
                $lines[] = $line;
            }
            if ($q->get('paged') >= $q->max_num_pages) break;
            $args = $q->query; $args['paged']++; $q = new WP_Query($args);
        }
        if ($lines) $out .= '## ' . htech_aid_clean($heading) . "\n\n" . implode("\n",$lines) . "\n\n";
    }
    if ($o['categories']) {
        $terms = get_categories(array('hide_empty'=>true));
        if (!is_wp_error($terms) && $terms) {
            $out .= "## Categories\n\n";
            foreach ($terms as $term) { $url = get_category_link($term->term_id); if (!is_wp_error($url)) $out .= '- [' . htech_aid_label($term->name) . '](' . esc_url_raw($url) . ")\n"; }
        }
    }
    $links = htech_aid_links($o['links']);
    if ($links !== '') {
        $out .= "\n## " . (htech_aid_clean($o['section']) ?: 'Additional resources') . "\n\n";
        foreach (explode("\n", $links) as $line) {
            list($label, $url) = explode('|', $line, 2);
            $out .= '- [' . htech_aid_label($label) . '](' . str_replace(array('(',')',' '),array('%28','%29','%20'),$url) . ")\n";
        }
    }
    return $out;
}
function htech_aid_public_types() {
    $types = get_post_types(array('public'=>true,'publicly_queryable'=>true), 'objects');
    unset($types['attachment'], $types['post'], $types['page']);
    return $types;
}
function htech_aid_links($value) {
    $lines = array();
    foreach (preg_split('/\r?\n/', (string)$value) as $line) {
        $parts = explode('|', $line, 2);
        if (count($parts) !== 2) continue;
        $label = str_replace('|', '', htech_aid_clean($parts[0]));
        $url = esc_url_raw(trim($parts[1]), array('http','https'));
        if ($label !== '' && preg_match('~^https?://~i', $url) && wp_parse_url($url, PHP_URL_HOST)) $lines[] = $label . '|' . $url;
    }
    return implode("\n", $lines);
}
function htech_aid_route() { add_rewrite_rule('^llms\\.txt$', 'index.php?htech_aid_llms=1', 'top'); }
add_action('init','htech_aid_route');
add_filter('query_vars',function($vars){$vars[]='htech_aid_llms';return $vars;});
add_action('template_redirect',function(){
    if (!get_query_var('htech_aid_llms')) return;
    status_header(200); nocache_headers(); header('Content-Type: text/plain; charset=UTF-8'); header('X-Content-Type-Options: nosniff');
    echo esc_html( htech_aid_generate() ); exit;
},0);
register_activation_hook(__FILE__,function(){htech_aid_route();flush_rewrite_rules(false);});
register_deactivation_hook(__FILE__,function(){delete_option('rewrite_rules');});
add_action('admin_init',function(){
    register_setting('htech_aid_group','htech_aid_options',array('sanitize_callback'=>function($v){
        $v = is_array($v)?$v:array();
        return array('description'=>sanitize_textarea_field($v['description']??''),'exclude'=>implode(',',wp_parse_id_list($v['exclude']??'')), 'descriptions'=>empty($v['descriptions'])?0:1, 'noindex'=>empty($v['noindex'])?0:1,'categories'=>empty($v['categories'])?0:1, 'types'=>array_values(array_intersect(array_keys(htech_aid_public_types()), array_map('sanitize_key', (array)($v['types']??array())))), 'links'=>htech_aid_links($v['links']??''), 'section'=>sanitize_text_field($v['section']??''));
    }));
});
// Per-content checkbox in the native editor, independent of the settings form.
add_action('add_meta_boxes', function() {
    foreach (array_merge(array('post','page'), array_keys(htech_aid_public_types())) as $type) {
        add_meta_box('htech-aid-exclude', 'HTech Website Discovery', function($post) {
            wp_nonce_field('htech_aid_exclude_save', 'htech_aid_exclude_nonce');
            echo '<label><input type="checkbox" name="htech_aid_exclude_post" value="1" ' . checked(get_post_meta($post->ID, '_htech_aid_exclude', true), '1', false) . '> Exclude from llms.txt</label>';
            echo '<p>Does not restrict access or change search engine indexing.</p>';
        }, $type, 'side');
    }
});
add_action('save_post', function($id) {
    if (wp_is_post_autosave($id) || wp_is_post_revision($id) || !current_user_can('edit_post', $id)) return;
    if (!isset($_POST['htech_aid_exclude_nonce']) || !is_string($_POST['htech_aid_exclude_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['htech_aid_exclude_nonce'])), 'htech_aid_exclude_save')) return;
    if (isset($_POST['htech_aid_exclude_post'])) update_post_meta($id, '_htech_aid_exclude', '1');
    else delete_post_meta($id, '_htech_aid_exclude');
});
add_action('admin_menu',function(){add_options_page('HTech Website Discovery','HTech Website Discovery','manage_options','htech-ai-discovery','htech_aid_admin');});
function htech_aid_admin(){
    if (!current_user_can('manage_options')) return;
    $o=htech_aid_options(); $url=home_url('/llms.txt');
    ?>
    <div class="wrap"><h1>HTech Website Discovery</h1>
    <p>Generate a public Markdown index of your website content. Inclusion does not guarantee crawling, indexing or rankings.</p><p><a class="button" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">View live llms.txt</a></p>
    <?php if (!get_option('permalink_structure')): ?><div class="notice notice-warning"><p>Enable pretty permalinks for the /llms.txt endpoint. The query-string endpoint remains available.</p></div><?php endif; ?>
    <?php if (is_file(ABSPATH.'llms.txt')): ?><div class="notice notice-warning"><p>An existing physical llms.txt may override this plugin. It has not been modified.</p></div><?php endif; ?>
    <form method="post" action="options.php"><?php settings_fields('htech_aid_group'); ?>
    <table class="form-table"><tr><th scope="row"><label for="htech-desc">Site description</label></th><td><textarea id="htech-desc" name="htech_aid_options[description]" rows="4" class="large-text"><?php echo esc_textarea($o['description']); ?></textarea><p class="description">Leave blank to use the WordPress tagline.</p></td></tr>
    <tr><th scope="row"><label for="htech-exclude">Excluded content IDs</label></th><td><input id="htech-exclude" name="htech_aid_options[exclude]" class="regular-text" value="<?php echo esc_attr($o['exclude']); ?>"><p class="description">Existing comma-separated exclusions are preserved. You can also exclude individual entries using the HTech Website Discovery checkbox in their editor. This does not restrict access.</p></td></tr>
    <tr><th scope="row">Descriptions</th><td><label><input type="checkbox" name="htech_aid_options[descriptions]" value="1" <?php checked($o['descriptions'],1); ?>> Include excerpts or plain-text content summaries</label><p class="description">Uses stored public content only; no external service or shortcode execution.</p></td></tr>
    <tr><th scope="row">SEO exclusions</th><td><label><input type="checkbox" name="htech_aid_options[noindex]" value="1" <?php checked($o['noindex'],1); ?>> Exclude explicit Yoast SEO and Rank Math noindex posts</label><p class="description">Checks stored per-post settings only, not global, inherited or dynamically filtered robots directives. Category and custom links are independent.</p></td></tr>
    <tr><th scope="row">Categories</th><td><label><input type="checkbox" name="htech_aid_options[categories]" value="1" <?php checked($o['categories'],1); ?>> Include category archive links</label></td></tr>
    <tr><th scope="row">Additional content types</th><td><?php foreach(htech_aid_public_types() as $name=>$obj): ?><label style="display:block"><input type="checkbox" name="htech_aid_options[types][]" value="<?php echo esc_attr($name); ?>" <?php checked(in_array($name,(array)$o['types'],true)); ?>> <?php echo esc_html($obj->labels->name); ?></label><?php endforeach; ?><p class="description">Includes public custom content types, such as WooCommerce products when available. Only published, non-password-protected entries are indexed.</p></td></tr>
    <tr><th scope="row"><label for="htech-section">Custom section title</label></th><td><input id="htech-section" name="htech_aid_options[section]" value="<?php echo esc_attr($o['section']); ?>" class="regular-text"></td></tr>
    <tr><th scope="row"><label for="htech-links">Important links</label></th><td><textarea id="htech-links" name="htech_aid_options[links]" rows="6" class="large-text code"><?php echo esc_textarea($o['links']); ?></textarea><p class="description">One public link per line: Label|https://example.com/page. These links will be published in llms.txt.</p></td></tr>
    </table><?php submit_button(); ?></form>
    <h2>Preview</h2><p><a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">Open llms.txt</a> | <a href="<?php echo esc_url(add_query_arg('htech_aid_llms','1',home_url('/'))); ?>">Query-string endpoint</a> | <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=htech_aid_download'),'htech_aid_download')); ?>">Download llms.txt</a></p>
    <textarea readonly rows="20" class="large-text code" aria-label="Generated llms.txt"><?php echo esc_textarea(htech_aid_generate()); ?></textarea></div>
    <?php
}
add_action('admin_post_htech_aid_download',function(){if(!current_user_can('manage_options')) wp_die('Forbidden', '', array('response'=>403));check_admin_referer('htech_aid_download');nocache_headers();header('Content-Type: text/plain; charset=UTF-8');header('Content-Disposition: attachment; filename="llms.txt"');echo esc_html( htech_aid_generate() );exit;});
