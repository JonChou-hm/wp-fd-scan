<?php

if (!defined('ABSPATH')) {
    exit;
}

class Learnworlds_SSO_Widget extends WP_Widget {

    const WIDGET_NAME = 'learnworlds_sso_widget';

    // adds a widget that contains the shordcode from this plugin
    public function __construct() {
        parent::__construct(self::WIDGET_NAME, 'Learnworlds SSO');
        add_action('widgets_init', function () {
            register_widget('Learnworlds_SSO_Widget');
        });
    }

    public function form($instance) {
        $redirect_url = isset($instance['redirectUrl']) ? $instance['redirectUrl'] : '';
        $link_text = isset($instance['linkText']) ? $instance['linkText'] : '';
        $logged_in_link_text = isset($instance['loggedInLinkText']) ? $instance['loggedInLinkText'] : '';

        ?>
        <p>
            <label>Redirect URL</label>
            <input class="widefat" name="<?php echo esc_attr($this->get_field_name('redirectUrl')); ?>" type="text" value="<?php echo esc_attr($redirect_url); ?>">
        </p>
        <p>
            <label>Text when logged out</label>
            <input class="widefat" name="<?php echo esc_attr($this->get_field_name('linkText')); ?>" type="text" value="<?php echo esc_attr($link_text); ?>">
        </p>
        <p>
            <label>Text when logged in</label>
            <input class="widefat" name="<?php echo esc_attr($this->get_field_name('loggedInLinkText')); ?>" type="text" value="<?php echo esc_attr($logged_in_link_text); ?>">
        </p>
        <?php
    }

    public function update($new_instance, $old_instance) {
        $instance = $old_instance;
        $instance['redirectUrl'] = isset($new_instance['redirectUrl']) ? $new_instance['redirectUrl'] : '';
        $instance['linkText'] = isset($new_instance['linkText']) ? wp_strip_all_tags($new_instance['linkText']) : '';
        $instance['loggedInLinkText'] = isset($new_instance['loggedInLinkText']) ? wp_strip_all_tags($new_instance['loggedInLinkText']) : '';

        return $instance;
    }

    public function widget($args, $instance) {
        $redirect_url = isset($instance['redirectUrl']) ? $instance['redirectUrl'] : '';
        $link_text = isset($instance['linkText']) ? $instance['linkText'] : '';
        $logged_in_link_text = isset($instance['loggedInLinkText']) ? $instance['loggedInLinkText'] : '';

        $sso_link = Learnworlds_SSO_Shortcode::render_sso_link(array(
            'url' => $redirect_url,
            'text' => $link_text,
            'logged-in-text' => $logged_in_link_text,
        ));

        // before_widget/after_widget is theme-supplied markup, printed as-is like WordPress core widgets do
        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $sso_link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_sso_link() escapes its output
        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

}
