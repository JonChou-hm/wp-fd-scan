<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action('admin_menu', 'wpshe_enhance_register_settings_page');
add_action('admin_enqueue_scripts', 'wpshe_enhance_admin_enqueue_styles');

function wpshe_enhance_is_zh() {
    return strpos(get_user_locale(), 'zh_') === 0 || strpos(get_locale(), 'zh_') === 0;
}

function wpshe_enhance_text($zh, $en) {
    return wpshe_enhance_is_zh() ? $zh : $en;
}

function wpshe_enhance_register_settings_page() {
    add_options_page('Wpshe Enhance Settings', wpshe_enhance_text('Wpshe 优化增强', 'Wpshe Enhance'), 'manage_options', 'wpshe_enhance', 'wpshe_enhance_page');
}

function wpshe_enhance_page() {
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(wpshe_enhance_text('Wpshe 优化增强设置', 'Wpshe Enhance Settings')); ?></h1>
        <div class="notice notice-info">
            <p><?php echo esc_html(wpshe_enhance_text('Wpshe Enhance 可以帮助提高网站性能、安全性和内容管理体验。请按需开启功能，修改后建议检查前台和后台关键页面。', 'Wpshe Enhance helps improve WordPress performance, security, and content management. Enable only the features you need and check key front-end and admin pages after saving.')); ?></p>
        </div>
        
        <form method="post" action="options.php">
            <?php
            settings_fields('wpshe_enhance_group');
            do_settings_sections('wpshe_enhance_page');
            submit_button(wpshe_enhance_text('保存设置', 'Save Changes'), 'primary', 'submit', true, array('id' => 'submit-wpshe-enhance'));
            ?>
        </form>
    </div>
    <?php
}

function wpshe_enhance_admin_enqueue_styles($hook_suffix) {
    if ('settings_page_wpshe_enhance' !== $hook_suffix) {
        return;
    }

    wp_enqueue_style('wpshe-enhance-admin', WPSHE_ENHANCE_PLUGIN_URL . '/assets/css/admin.css', array(), '1.0');
}

add_action('admin_init', 'wpshe_enhance_register_settings_fields');

function wpshe_enhance_register_settings_fields() {
    register_setting('wpshe_enhance_group', 'wpshe_enhance_option', 'wpshe_enhance_sanitize_options');
    
    // Performance Optimization Section
    add_settings_section('wpshe_enhance_performance_section', wpshe_enhance_text('性能优化', 'Performance Optimization'), 'wpshe_enhance_performance_section_callback', 'wpshe_enhance_page');
    
    $performance_functions = array(
        'disable_emoji' => wpshe_enhance_text('禁用 Emoji 表情脚本', 'Disable Emoji Scripts'),
        'disable_gutengbao' => wpshe_enhance_text('禁用 Gutenberg 编辑器', 'Disable Gutenberg Editor'),
        'disable_autosave_and_revision' => wpshe_enhance_text('禁用自动保存和修订版本', 'Disable Autosave and Revisions'),
        'disable_autothumbnail' => wpshe_enhance_text('禁用自动生成缩略图', 'Disable Auto Thumbnails'),
        'optimize_database' => wpshe_enhance_text('每周数据库优化', 'Weekly Database Optimization'),
        'optimize_heartbeat' => wpshe_enhance_text('优化 WordPress Heartbeat', 'Optimize WordPress Heartbeat'),
        'enable_gzip' => wpshe_enhance_text('启用 GZIP 压缩', 'Enable GZIP Compression'),
        'enable_lazyload' => wpshe_enhance_text('启用图片原生懒加载', 'Enable Native Image Lazy Loading'),
        'enable_cache_headers' => wpshe_enhance_text('启用浏览器缓存头', 'Enable Browser Caching Headers'),
        'limit_revisions' => wpshe_enhance_text('限制文章修订版本（5个）', 'Limit Post Revisions (5)'),
    );
    
    foreach ($performance_functions as $function => $label) {
        add_settings_field(
            "wpshe_enhance_{$function}_enabled",
            $label,
            'wpshe_enhance_function_enabled_callback',
            'wpshe_enhance_page',
            'wpshe_enhance_performance_section',
            array('function' => $function)
        );
    }
    
    // Security Section
    add_settings_section('wpshe_enhance_security_section', wpshe_enhance_text('安全增强', 'Security Enhancement'), 'wpshe_enhance_security_section_callback', 'wpshe_enhance_page');
    
    $security_functions = array(
        'disable_xmlrpc' => wpshe_enhance_text('禁用 XML-RPC', 'Disable XML-RPC'),
        'hide_wp_version' => wpshe_enhance_text('隐藏 WordPress 版本号', 'Hide WordPress Version'),
        'disable_rest_api' => wpshe_enhance_text('限制 REST API 仅登录用户访问', 'Restrict REST API to Logged-in Users'),
        'cleanup_header' => wpshe_enhance_text('清理 WordPress 头部信息', 'Clean Up WordPress Header'),
        'disable_pingbacks' => wpshe_enhance_text('禁用 Pingback 和 Trackback', 'Disable Pingbacks and Trackbacks'),
    );
    
    foreach ($security_functions as $function => $label) {
        add_settings_field(
            "wpshe_enhance_{$function}_enabled",
            $label,
            'wpshe_enhance_function_enabled_callback',
            'wpshe_enhance_page',
            'wpshe_enhance_security_section',
            array('function' => $function)
        );
    }
    
    // Content Management Section
    add_settings_section('wpshe_enhance_content_section', wpshe_enhance_text('内容管理', 'Content Management'), 'wpshe_enhance_content_section_callback', 'wpshe_enhance_page');
    
    $content_functions = array(
        'disable_category' => wpshe_enhance_text('移除分类链接中的 category 前缀', 'Remove Category Base'),
        'enable_linkManager' => wpshe_enhance_text('启用 WordPress 链接管理器', 'Enable WordPress Link Manager'),
        'enable_upload_rename' => wpshe_enhance_text('上传文件自动重命名', 'Auto Rename Uploads'),
        'enable_webp_upload' => wpshe_enhance_text('允许上传 WebP 图片', 'Enable WebP Uploads'),
        'disable_media_comments' => wpshe_enhance_text('禁用媒体附件评论', 'Disable Comments on Media Attachments'),
        'disable_dashboard_widgets' => wpshe_enhance_text('禁用默认仪表盘小工具', 'Disable Default Dashboard Widgets')
    );
    
    foreach ($content_functions as $function => $label) {
        add_settings_field(
            "wpshe_enhance_{$function}_enabled",
            $label,
            'wpshe_enhance_function_enabled_callback',
            'wpshe_enhance_page',
            'wpshe_enhance_content_section',
            array('function' => $function)
        );
    }
}

function wpshe_enhance_performance_section_callback() {
    echo '<p>' . esc_html(wpshe_enhance_text('开启或关闭以下功能来优化 WordPress 性能。建议谨慎启用数据库优化和图片懒加载，修改后请检查前台显示。', 'Enable or disable the following features to optimize WordPress performance. Use database optimization and lazy loading carefully, then check the front end after saving.')) . '</p>';
}

function wpshe_enhance_security_section_callback() {
    echo '<p>' . esc_html(wpshe_enhance_text('这些选项用于增强站点安全性，可能会影响第三方接口或远程发布工具。', 'These options improve site security and may affect third-party APIs or remote publishing tools.')) . '</p>';
}

function wpshe_enhance_content_section_callback() {
    echo '<p>' . esc_html(wpshe_enhance_text('这些选项用于调整内容、媒体和后台管理体验。', 'These options adjust content, media, and admin management behavior.')) . '</p>';
}

function wpshe_enhance_function_enabled_callback($args) {
    $function = $args['function'];
    $value = get_option('wpshe_enhance_option', array());
    $value = is_array($value) ? $value : array();
    echo '<input type="checkbox" name="wpshe_enhance_option[]" value="' . esc_attr($function) . '" ' . checked(in_array($function, $value, true), true, false) . '>';
}

function wpshe_enhance_state($function_name){
    $enabled_functions = get_option('wpshe_enhance_option', array());
    $enabled_functions = is_array($enabled_functions) ? $enabled_functions : array();

    return in_array($function_name, $enabled_functions, true);
}

function wpshe_enhance_allowed_options() {
    return array(
        'disable_emoji',
        'disable_gutengbao',
        'disable_autosave_and_revision',
        'disable_autothumbnail',
        'optimize_database',
        'optimize_heartbeat',
        'enable_gzip',
        'enable_lazyload',
        'enable_cache_headers',
        'limit_revisions',
        'disable_xmlrpc',
        'hide_wp_version',
        'disable_rest_api',
        'cleanup_header',
        'disable_pingbacks',
        'disable_category',
        'enable_linkManager',
        'enable_upload_rename',
        'enable_webp_upload',
        'disable_media_comments',
        'disable_dashboard_widgets',
    );
}

function wpshe_enhance_sanitize_options($options) {
    if (!is_array($options)) {
        return array();
    }

    $allowed = wpshe_enhance_allowed_options();
    $options = array_map('sanitize_key', $options);

    return array_values(array_intersect($options, $allowed));
}
