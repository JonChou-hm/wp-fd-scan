<?php
if (!defined('ABSPATH')) exit;

$__hook_id = $plugin_slug . '_page_' . $submenu_key;

if (empty($GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id])) {
    $GLOBALS[$plugin_slug . '_hook_registered'][$__hook_id] = true;

    add_action($__hook_id, function() use ($plugin_slug) {

        $readme_file = WP_PLUGIN_DIR . '/' . $plugin_slug . '/readme.txt';
        ?>
        <div class="wrap smartparallax-readme">
            <h1>📘 <?php echo esc_html__('SmartParallax – Plugin Documentation', 'smartparallax'); ?></h1>
            <hr style="margin:10px 0 25px;">
        <?php

        if (!file_exists($readme_file)) {
            echo '<p><strong>' . esc_html__('Error:', 'smartparallax') . '</strong> ' . esc_html__('The readme.txt file could not be found.', 'smartparallax') . '</p>';
            echo '</div>';
            return;
        }

        $raw = file_get_contents($readme_file);

        // Escape dangerous content
        $raw = esc_html($raw);

        // Entferne Kopfzeilen (Metadaten)
        $meta_fields = [
            'Contributors:', 'Plugin URI:', 'Author URI:', 'Tags:',
            'Requires at least:', 'Tested up to:', 'Stable tag:',
            'License:', 'License URI:'
        ];
        foreach ($meta_fields as $field) {
            $raw = preg_replace('/^' . preg_quote($field, '/') . '.*(\n|$)/mi', '', $raw);
        }

        // Überschriften
        $raw = preg_replace('/^===\s*(.*?)\s*===/m', '<h1>$1</h1>', $raw);
        $raw = preg_replace('/^==\s*(.*?)\s*==/m', '<h2>$1</h2>', $raw);
        $raw = preg_replace('/^=\s*(.*?)\s*=/m', '<h3>$1</h3>', $raw);

        // Fett / Kursiv
        $raw = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $raw);
        $raw = preg_replace('/\*(.*?)\*/', '<em>$1</em>', $raw);

        // Codeblöcke
        $raw = preg_replace_callback('/```(.*?)```/s', function($m) {
            $code = trim(preg_replace('/^(html|php|js|css)\n/i', '', $m[1]));
            return '<pre><code>' . $code . '</code></pre>';
        }, $raw);

        // Inline-Code
        $raw = preg_replace('/`([^`]+)`/', '<code>$1</code>', $raw);

        // Tabellen
        $raw = preg_replace_callback('/\|(.+)\|/m', function($m) {
            $cells = array_map('trim', explode('|', trim($m[1])));
            if (preg_match('/^-+$/', $cells[0])) return '';
            static $in_table = false;
            $html = '';
            if (!$in_table) {
                $html .= '<table class="widefat striped"><tbody>';
                $in_table = true;
            }
            $html .= '<tr><td>' . implode('</td><td>', $cells) . '</td></tr>';
            if (substr(trim($m[0]), -1) !== '|') {
                $html .= '</tbody></table>';
                $in_table = false;
            }
            return $html;
        }, $raw);

        // Listenpunkte
        $raw = preg_replace('/^[\*\-]\s*(.*)$/m', '<li>$1</li>', $raw);
        $raw = preg_replace('/(<li>.*<\/li>)/s', '<ul>$1</ul>', $raw);

        // Absätze
        $raw = preg_replace("/\r\n|\r/", "\n", $raw);
        $raw = preg_replace("/\n{2,}/", "</p><p>", $raw);
        $raw = '<p>' . $raw . '</p>';

        echo '<div class="smartparallax-readme-body">';
        echo wp_kses_post($raw);
        echo '</div>';
        ?>
        </div>
        <?php

        // ---------------------------------------------------------
        // WP-KONFORMES INLINE-CSS → wp_add_inline_style()
        // ---------------------------------------------------------

        $handle = $plugin_slug . '-readme-inline-style';
        wp_register_style($handle, false, [], false);

        wp_add_inline_style(
            $handle,
            "
            .smartparallax-readme h1 {font-size:1.8em;margin-top:1.5em;color:#1d2327;}
            .smartparallax-readme h2 {font-size:1.4em;margin-top:1.2em;color:#2c3338;}
            .smartparallax-readme h3 {font-size:1.2em;margin-top:1em;color:#3c434a;}
            .smartparallax-readme p {line-height:1.6;margin:0.7em 0;}
            .smartparallax-readme ul {list-style:disc;margin-left:20px;}
            .smartparallax-readme table {margin:1em 0;border-collapse:collapse;width:100%;font-size:13px;}
            .smartparallax-readme td {border:1px solid #ccc;padding:6px 10px;}
            .smartparallax-readme pre {background:#f6f7f7;padding:10px;border-radius:6px;overflow:auto;margin:12px 0;}
            .smartparallax-readme code {background:#f0f0f0;padding:2px 4px;border-radius:4px;}
            .smartparallax-readme hr {border:none;border-top:1px solid #dcdcde;margin:1.5em 0;}
            "
        );

        wp_enqueue_style($handle);

    });
}