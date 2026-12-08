<?php
/**
 * Conflict Check for SFR Analytics Plugin
 * 
 * Checks for naming conflicts on activation
 * 
 * @package SFR_Analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check for conflicts
 * 
 * Only flags conflicts from OTHER plugins, not from this plugin itself
 */
function sfran_check_conflicts() {
    $conflicts = [];
    
    // Get this plugin's file path for comparison
    $this_plugin_file = defined('SFRAN_PLUGIN_FILE') ? SFRAN_PLUGIN_FILE : __FILE__;
    $this_plugin_dir = dirname($this_plugin_file);
    
    // If this is first activation (no version option), be more lenient
    $existing_version = get_option('sfran_version');
    $is_first_activation = ($existing_version === false);
    
    // On first activation, only check for classes/functions from other plugins
    // Skip constant/option checks as they might not exist yet
    
    // Check for conflicting function names (only if defined in different file)
    $functions_to_check = [
        'sfran_init',
        'sfran_track_pageview',
        'sfran_get_session_hash',
        'sfran_get_visitor_hash',
        'sfran_flush_buffer',
        'sfran_create_tables',
    ];
    
    foreach ($functions_to_check as $function) {
        if (function_exists($function)) {
            try {
                // Check if function is defined in this plugin
                $reflection = new ReflectionFunction($function);
                $function_file = $reflection->getFileName();
                
                // Only flag if defined in a different plugin directory
                if (strpos($function_file, $this_plugin_dir) === false) {
                    $conflicts['functions'][] = $function;
                }
            } catch (ReflectionException $e) {
                // If reflection fails, skip this check
                continue;
            }
        }
    }
    
    // Check for conflicting class names (only if defined in different file)
    $classes_to_check = [
        'SFRAN_Tracker',
        'SFRAN_REST_API',
        'SFRAN_Admin',
        'SFRAN_Session',
        'SFRAN_Assets',
    ];
    
    foreach ($classes_to_check as $class) {
        if (class_exists($class)) {
            try {
                // Check if class is defined in this plugin
                $reflection = new ReflectionClass($class);
                $class_file = $reflection->getFileName();
                
                // Only flag if defined in a different plugin directory
                if (strpos($class_file, $this_plugin_dir) === false) {
                    $conflicts['classes'][] = $class;
                }
            } catch (ReflectionException $e) {
                // If reflection fails, skip this check
                continue;
            }
        }
    }
    
    // Check for conflicting constants (only if different value or from different plugin)
    // Skip on first activation as constants are just being defined
    if (!$is_first_activation) {
        $constants_to_check = [
            'SFRAN_VERSION',
            'SFRAN_PLUGIN_FILE',
            'SFRAN_PLUGIN_DIR',
            'SFRAN_PLUGIN_URL',
        ];
        
        foreach ($constants_to_check as $constant) {
            if (defined($constant)) {
                // For SFRAN_PLUGIN_FILE, check if it points to a different file
                if ($constant === 'SFRAN_PLUGIN_FILE') {
                    if (constant($constant) !== $this_plugin_file) {
                        $conflicts['constants'][] = $constant;
                    }
                } elseif ($constant === 'SFRAN_VERSION') {
                    // Only flag if version is different (from another plugin)
                    if (constant($constant) !== SFRAN_VERSION) {
                        $conflicts['constants'][] = $constant;
                    }
                } elseif ($constant === 'SFRAN_PLUGIN_DIR') {
                    $constant_value = constant($constant);
                    if (strpos($constant_value, $this_plugin_dir) === false && !empty($constant_value)) {
                        $conflicts['constants'][] = $constant;
                    }
                } elseif ($constant === 'SFRAN_PLUGIN_URL') {
                    // Compare URL to URL — not filesystem path (avoids false positives on re-activation)
                    $constant_value = constant($constant);
                    $expected_url = plugin_dir_url($this_plugin_file);
                    if (!empty($constant_value) && untrailingslashit($constant_value) !== untrailingslashit($expected_url)) {
                        $conflicts['constants'][] = $constant;
                    }
                }
            }
        }
    }

    // Note: We intentionally do not flag existing sfran_* options or database tables
    // when the stored version differs from SFRAN_VERSION. That happens on every normal
    // plugin upgrade/re-activation and is not evidence of a second conflicting plugin.
    // Function/class/constant reflection checks above are sufficient.

    return $conflicts;
}

/**
 * Display conflict errors
 */
function sfran_display_conflict_errors($conflicts) {
    if (empty($conflicts)) {
        return;
    }
    
    $messages = [];
    
    if (!empty($conflicts['functions'])) {
        $messages[] = sprintf(
            /* translators: %s: List of conflicting function names */
            __('Conflicting functions detected: %s', 'sfr-analytics'),
            implode(', ', $conflicts['functions'])
        );
    }
    
    if (!empty($conflicts['classes'])) {
        $messages[] = sprintf(
            /* translators: %s: List of conflicting class names */
            __('Conflicting classes detected: %s', 'sfr-analytics'),
            implode(', ', $conflicts['classes'])
        );
    }
    
    if (!empty($conflicts['constants'])) {
        $messages[] = sprintf(
            /* translators: %s: List of conflicting constant names */
            __('Conflicting constants detected: %s', 'sfr-analytics'),
            implode(', ', $conflicts['constants'])
        );
    }
    
    if (!empty($conflicts['options'])) {
        $messages[] = sprintf(
            /* translators: %s: List of conflicting option names */
            __('Conflicting options detected: %s', 'sfr-analytics'),
            implode(', ', $conflicts['options'])
        );
    }
    
    if (!empty($conflicts['tables'])) {
        $messages[] = sprintf(
            /* translators: %s: List of conflicting database table names */
            __('Conflicting database tables detected: %s', 'sfr-analytics'),
            implode(', ', $conflicts['tables'])
        );
    }
    
    ?>
    <div class="notice notice-error">
        <h3><?php esc_html_e('SFR Analytics: Conflict Detected', 'sfr-analytics'); ?></h3>
        <p><?php esc_html_e('The following conflicts were detected. Please deactivate conflicting plugins:', 'sfr-analytics'); ?></p>
        <ul>
            <?php foreach ($messages as $message): ?>
                <li><?php echo esc_html($message); ?></li>
            <?php endforeach; ?>
        </ul>
        <p>
            <strong><?php esc_html_e('Action Required:', 'sfr-analytics'); ?></strong>
            <?php esc_html_e('Please deactivate the conflicting plugin or contact support.', 'sfr-analytics'); ?>
        </p>
    </div>
    <?php
}
