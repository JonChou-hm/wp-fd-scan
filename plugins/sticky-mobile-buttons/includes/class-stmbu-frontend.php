<?php
/**
 * Frontend functionality for Sticky Mobile Buttons
 */

class STMBU_Frontend {
    
    private $options;
    
    public function __construct() {
        $plugin = StickyMobileButtons::get_instance();
        $this->options = $plugin->get_options();
    }
    
    public function init() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_footer', array($this, 'display_sticky_buttons'));
    }
    
    // Connecting scripts and styles on the frontend
    public function enqueue_scripts() {
        // Local version of Font Awesome
        wp_enqueue_style('font-awesome', plugin_dir_url(__FILE__) . '../assets/fontawesome/css/all.min.css', array(), '6.4.0');
        
        // Connecting our styles
        wp_enqueue_style('sticky-mobile-buttons-style', plugin_dir_url(__FILE__) . '../assets/css/style.css', array(), '3.0.0');
        
        // Adding inline styles based on settings
        $background_color = esc_attr($this->options['background_color']);
        $css = "
            .stmbu-buttons-mobile {
                background: {$background_color} !important;
            }
        ";
        
        // Adding icon size
        $icon_size = isset($this->options['icon_size']) ? absint($this->options['icon_size']) : 20;
        $css .= ".stmbu-button i, .stmbu-button img { width: {$icon_size}px; height: {$icon_size}px; }";
        $css .= ".stmbu-button i { font-size: {$icon_size}px; }";
        
        // Adding colors to icons
        for ($i = 1; $i <= 7; $i++) {
            if (isset($this->options['buttons'][$i]['enabled']) && $this->options['buttons'][$i]['enabled']) {
                $icon_color = esc_attr($this->options['buttons'][$i]['icon_color']);
                $filter_value = esc_attr($this->hex_to_filter($this->options['buttons'][$i]['icon_color']));
                $css .= ".stmbu-button:nth-child({$i}) i { color: {$icon_color} !important; }";
                $css .= ".stmbu-button:nth-child({$i}) img { filter: invert({$filter_value}); }";
            }
        }
        
        wp_add_inline_style('sticky-mobile-buttons-style', $css);
        
        // Connecting the script for animation
        wp_enqueue_script('sticky-mobile-buttons-js', plugin_dir_url(__FILE__) . '../assets/js/script.js', array(), '3.0.0', true);
    }
    
    // Convert HEX color to CSS filter (for SVG coloring)
    private function hex_to_filter($hex_color) {
        $rgb = sscanf($hex_color, "#%02x%02x%02x");
        return "{$rgb[0]}% {$rgb[1]}% {$rgb[2]}%";
    }
    
    // Button output
    public function display_sticky_buttons() {
        $buttons_count = isset($this->options['number_of_buttons']) ? absint($this->options['number_of_buttons']) : 4;
        $show_text = isset($this->options['show_text']) ? (bool) $this->options['show_text'] : true;
        $background_color = isset($this->options['background_color']) ? esc_attr($this->options['background_color']) : '#ffffff';
        $icon_size = isset($this->options['icon_size']) ? absint($this->options['icon_size']) : 20;
        
        // Prepare buttons data for template
        $buttons_data = array(
            'buttons' => array(),
            'show_text' => $show_text,
            'background_color' => $background_color,
            'icon_size' => $icon_size
        );
        
        for ($i = 1; $i <= $buttons_count; $i++) {
            if (!isset($this->options['buttons'][$i]['enabled']) || !$this->options['buttons'][$i]['enabled']) {
                continue;
            }
            
            $buttons_data['buttons'][$i] = $this->options['buttons'][$i];
        }
        
        // Include template
        $template_path = plugin_dir_path(__FILE__) . '../templates/frontend/sticky-buttons.php';
        if (file_exists($template_path)) {
            // Pass variables to template
            $buttons_data = apply_filters('stmbu_buttons_data', $buttons_data);
            
            // Using output buffering instead of extract
            ob_start();
            include $template_path;
            $output = ob_get_clean();
            
            echo wp_kses_post($output);
        } else {
            // Fallback to direct output if template doesn't exist
            $this->display_fallback($buttons_data);
        }
    }

    // Fallback method if template is missing
    private function display_fallback($buttons_data) {
        // Retrieving variables from an array
        $buttons = $buttons_data['buttons'];
        $show_text = $buttons_data['show_text'];
        $background_color = esc_attr($buttons_data['background_color']);
        ?>
        <div class="stmbu-buttons-mobile" style="background: <?php echo esc_attr($background_color); ?>">
            <?php foreach ($buttons as $index => $button) : 
                if (!$button['enabled']) {
                    continue;
                }
                
                // Defining the icon and link depending on the type
                $href = '';
                $target = '';
                $rel = '';
                
                switch ($button['type']) {
                    case 'phone':
                        $href = 'tel:' . esc_attr($button['value']);
                        break;
                    case 'telegram':
                        $href = 'https://t.me/' . esc_attr($button['value']);
                        $target = 'target="_blank"';
                        $rel = 'rel="noopener"';
                        break;
                    case 'whatsapp':
                        $href = 'https://wa.me/' . esc_attr($button['value']);
                        $target = 'target="_blank"';
                        $rel = 'rel="noopener"';
                        break;
                    case 'cart':
                        $href = !empty($button['value']) ? esc_url($button['value']) : 
                               (function_exists('wc_get_cart_url') ? esc_url(wc_get_cart_url()) : esc_url('/cart'));
                        break;
                    case 'custom':
                        $href = esc_url($button['value']);
                        break;
                }
                
                // Defining icon HTML
                $icon_html = '';
                if ($button['icon_type'] === 'fontawesome') {
                    $icon_html = '<i class="' . esc_attr($button['icon']) . '"></i>';
                } else {
                    $icon_url = wp_get_attachment_url($button['custom_icon']);
                    if ($icon_url) {
                        $icon_html = '<img src="' . esc_url($icon_url) . '" alt="' . esc_attr($button['text']) . '">';
                    } else {
                        $icon_html = '<i class="fas fa-question-circle"></i>';
                    }
                }
            ?>
                <a href="<?php echo esc_url($href); ?>" class="stmbu-button" <?php echo esc_attr($target); ?> <?php echo esc_attr($rel); ?>>
                    <?php echo wp_kses_post($icon_html); ?>
                    <?php if ($show_text) : ?>
                        <span><?php echo esc_html($button['text']); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php
    }
}