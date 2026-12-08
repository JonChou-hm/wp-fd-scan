<?php
/**
 * Plugin Name: Zangli Calendar
 * Description: A Tibetan calendar plugin. Use shortcode [zangli_calendar] to display.
 * Version: 1.0.0
 * Author: ray zhang
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

/**
 * Register and enqueue the scripts and styles for the calendar.
 * We do this within the shortcode callback to ensure they are only loaded when the calendar is actually used.
 */
function zangli_calendar_shortcode() {
    // 开启输出缓冲
    ob_start();
    
    // Enqueue CSS
    $plugin_version = '1.0.0';
    wp_enqueue_style('zangli-calendar-style', plugin_dir_url(__FILE__) . 'css/style.css', array(), $plugin_version);
    
    // Enqueue main JS (zangli.js)
    wp_enqueue_script('zangli-calendar-main', plugin_dir_url(__FILE__) . 'js/zangli.js', array(), $plugin_version, true);
    
    // Enqueue template handler JS (template-handler.js), which depends on zangli.js
    wp_enqueue_script('zangli-calendar-handler', plugin_dir_url(__FILE__) . 'js/template-handler.js', array('zangli-calendar-main'), $plugin_version, true);
    
    // 加载 HTML 模板
    $template_path = plugin_dir_path(__FILE__) . 'template/calendar-template.html';
    if ( file_exists( $template_path ) ) {
        // 读取模板内容
        $template_content = file_get_contents( $template_path );
        // ✅ 安全检查：允许必要的 HTML 标签和属性
        $allowed_html = zangli_calendar_allowed_html(); // 定义允许的 HTML 标签
        echo wp_kses($template_content, $allowed_html);
        // 输出模板内容（会被缓冲捕获）
        //echo wp_kses_post($template_content);
    } else {
        // 错误提示也需要用 HTML 输出
        echo '<div class="zangli-calendar-error">Zangli Calendar: Error - Template file not found</div>';
    }
    
    // 获取缓冲内容并清空
    $output = ob_get_clean();
    
    // 返回过滤后的安全 HTML
    return $output;
}
add_shortcode('zangli_calendar', 'zangli_calendar_shortcode');

/**
 * 定义允许的 HTML 标签和属性（根据你的模板需求调整）
 */
function zangli_calendar_allowed_html() {
    $allowed_html = array(
        // 容器元素
        'div' => array(
            'class' => array(),
            'id' => array(),
            'style' => array(),
            'data-*' => true,
        ),
        'span' => array(
            'class' => array(),
            'style' => array(),
        ),
        'p' => array(
            'class' => array(),
            'style' => array(),
        ),
        'br' => array(),
        
        // 下拉选择框
        'select' => array(
            'id' => array(),
            'onchange' => array(),  // 允许 onchange 事件
            'class' => array(),
            'name' => array(),
        ),
        'option' => array(
            'value' => array(),
            'selected' => array(),
        ),
        
        // 表格元素（添加老旧属性支持）
        'table' => array(
            'cellspacing' => array(),
            'cellpadding' => array(),
            'bgcolor' => array(),  // 允许背景色属性
            'border' => array(),
            'class' => array(),
            'id' => array(),
            'style' => array(),
        ),
        'tbody' => array(
            'bgcolor' => array(),
            'onclick' => array(),  // 允许 onclick 事件
            'class' => array(),
        ),
        'tr' => array(
            'bgcolor' => array(),
            'style' => array(),
            'class' => array(),
        ),
        'th' => array(
            'class' => array(),
            'style' => array(),
            'colspan' => array(),
            'rowspan' => array(),
            'scope' => array(),
        ),
        'td' => array(
            'class' => array(),
            'style' => array(),
            'colspan' => array(),
            'rowspan' => array(),
            'data-*' => true,
        ),
        
        // 标题元素
        'h1', 'h2', 'h3', 'h4' => array(
            'class' => array(),
            'style' => array(),
        ),
    );
    
    return $allowed_html;
}
