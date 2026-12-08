<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; 
} 
class cses_Social_Follow_Widget extends WP_Widget {
    public function __construct() {
        parent::__construct(
            'cses_social_follow_widget', 
            __('CS-Follow us on Social Networks', 'cs-easy-share'), 
            array('description' => __('Widget to follow on social networks', 'cs-easy-share')) 
        );
    }
    
    public function widget($args, $instance) {
         echo wp_kses_post($args['before_widget']);
        if (!empty($instance['title'])) {
       echo  esc_html($args['before_title'] . apply_filters('widget_title', esc_html($instance['title']))) . esc_html($args['before_title']);
        }
        $networks = [
            'x'        => isset($instance['x_username']) ? esc_attr($instance['x_username']) : '',
            'facebook' => isset($instance['facebook_username']) ? esc_attr($instance['facebook_username']) : '',
            'linkedin' => isset($instance['linkedin_username']) ? esc_attr($instance['linkedin_username']) : '',
            'bluesky'   => isset($instance['bluesky_username']) ? esc_attr($instance['bluesky_username']) : '',
            'mastodon'   => isset($instance['mastodon_username']) ? esc_attr($instance['mastodon_username']) : '',
            'reddit'   => isset($instance['reddit_username']) ? esc_attr($instance['reddit_username']) : '',
            'meneame'  => isset($instance['meneame_username']) ? esc_attr($instance['meneame_username']) : '',
            'whatsapp' => isset($instance['whatsapp_username']) ? esc_attr($instance['whatsapp_username']) : ''
        ];
      echo '<div class="cs-social-follow">';
        $use_fontawesome = get_option('cses_enable_fontawesome', 0);
        foreach ($networks as $network => $username) {
            if (!empty($username)) {
                $url = $this->get_social_url($network, $username);  
                $icon = $this->get_social_icon($network, $use_fontawesome);  
                echo '<a href="' . esc_url($url) . '" target="_blank" rel="nofollow noopener" class="cs-button-seguir cs-' . esc_attr($network) . '" title="' . esc_attr(ucfirst($network)) . '"><i class="' . esc_attr($icon) . '"></i></a>';
            }
        }
        echo '</div>';
 echo wp_kses_post($args['after_widget']);
    }
    
    public function form($instance) {
        
        $title = isset($instance['title']) ? $instance['title'] : '';
        $x_username = isset($instance['x_username']) ? $instance['x_username'] : '';
        $facebook_username = isset($instance['facebook_username']) ? $instance['facebook_username'] : '';
        $linkedin_username = isset($instance['linkedin_username']) ? $instance['linkedin_username'] : '';
        $bluesky_username = isset($instance['bluesky_username']) ? $instance['bluesky_username'] : '';
        $mastodon_username = isset($instance['mastodon_username']) ? $instance['mastodon_username'] : '';
        $reddit_username = isset($instance['reddit_username']) ? $instance['reddit_username'] : '';
        $meneame_username = isset($instance['meneame_username']) ? $instance['meneame_username'] : '';
        $whatsapp_username = isset($instance['whatsapp_username']) ? $instance['whatsapp_username'] : '';
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
    <?php esc_html_e( 'Title:', 'cs-easy-share' ); ?>
</label>
            <input class="widefat" 
       id="<?php echo esc_attr( $this->get_field_id('title') ); ?>" 
       name="<?php echo esc_attr( $this->get_field_name('title') ); ?>" 
       type="text" 
       value="<?php echo esc_attr( $title ); ?>" />
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id('x_username') ); ?>">
    <?php esc_html_e('X username (without spaces or symbols):', 'cs-easy-share'); ?>
</label>
         <input class="widefat" 
       id="<?php echo esc_attr( $this->get_field_id('x_username') ); ?>" 
       name="<?php echo esc_attr( $this->get_field_name('x_username') ); ?>" 
       type="text" 
       value="<?php echo esc_attr( $x_username ); ?>" />
        </p>
       <p>
    <label for="<?php echo esc_attr( $this->get_field_id('facebook_username') ); ?>">
        <?php esc_html_e('Facebook username or page (without spaces or symbols):', 'cs-easy-share'); ?>
    </label>
    <input class="widefat" 
           id="<?php echo esc_attr( $this->get_field_id('facebook_username') ); ?>" 
           name="<?php echo esc_attr( $this->get_field_name('facebook_username') ); ?>" 
           type="text" 
           value="<?php echo esc_attr( $facebook_username ); ?>" />
</p>
<p>
    <label for="<?php echo esc_attr( $this->get_field_id('linkedin_username') ); ?>">
        <?php esc_html_e('LinkedIn username (no spaces or symbols):', 'cs-easy-share'); ?>
    </label>
    <input class="widefat" 
           id="<?php echo esc_attr( $this->get_field_id('linkedin_username') ); ?>" 
           name="<?php echo esc_attr( $this->get_field_name('linkedin_username') ); ?>" 
           type="text" 
           value="<?php echo esc_attr( $linkedin_username ); ?>" />
</p>
<p>
    <label for="<?php echo esc_attr( $this->get_field_id('bluesky_username') ); ?>">
        <?php esc_html_e('Bluesky username or page (without spaces or symbols):', 'cs-easy-share'); ?>
    </label>
    <input class="widefat" 
           id="<?php echo esc_attr( $this->get_field_id('bluesky_username') ); ?>" 
           name="<?php echo esc_attr( $this->get_field_name('bluesky_username') ); ?>" 
           type="text" 
           value="<?php echo esc_attr( $bluesky_username ); ?>" />
</p>
<p>
    <label for="<?php echo esc_attr( $this->get_field_id('mastodon_username') ); ?>">
        <?php esc_html_e('Mastodon username or page (without spaces or symbols):', 'cs-easy-share'); ?>
    </label>
    <input class="widefat" 
           id="<?php echo esc_attr( $this->get_field_id('mastodon_username') ); ?>" 
           name="<?php echo esc_attr( $this->get_field_name('mastodon_username') ); ?>" 
           type="text" 
           value="<?php echo esc_attr( $mastodon_username ); ?>" />
</p>
<p>
    <label for="<?php echo esc_attr( $this->get_field_id('reddit_username') ); ?>">
        <?php esc_html_e('Reddit username (no spaces or symbols):', 'cs-easy-share'); ?>
    </label>
    <input class="widefat" 
           id="<?php echo esc_attr( $this->get_field_id('reddit_username') ); ?>" 
           name="<?php echo esc_attr( $this->get_field_name('reddit_username') ); ?>" 
           type="text" 
           value="<?php echo esc_attr( $reddit_username ); ?>" />
</p>
<p>
    <label for="<?php echo esc_attr( $this->get_field_id('meneame_username') ); ?>">
        <?php esc_html_e('Meneame username (no spaces or symbols):', 'cs-easy-share'); ?>
    </label>
    <input class="widefat" 
           id="<?php echo esc_attr( $this->get_field_id('meneame_username') ); ?>" 
           name="<?php echo esc_attr( $this->get_field_name('meneame_username') ); ?>" 
           type="text" 
           value="<?php echo esc_attr( $meneame_username ); ?>" />
</p>
<p>
    <label for="<?php echo esc_attr( $this->get_field_id('whatsapp_username') ); ?>">
        <?php esc_html_e('WhatsApp phone number (without spaces or symbols):', 'cs-easy-share'); ?>
    </label>
    <input class="widefat" 
           id="<?php echo esc_attr( $this->get_field_id('whatsapp_username') ); ?>" 
           name="<?php echo esc_attr( $this->get_field_name('whatsapp_username') ); ?>" 
           type="text" 
           value="<?php echo esc_attr( $whatsapp_username ); ?>" />
</p>
        <?php
    }
    public function update($new_instance, $old_instance) {
        $instance = $old_instance;
        $instance['title'] = sanitize_text_field($new_instance['title']);
        $instance['x_username'] = sanitize_text_field($new_instance['x_username']);
        $instance['facebook_username'] = sanitize_text_field($new_instance['facebook_username']);
        $instance['linkedin_username'] = sanitize_text_field($new_instance['linkedin_username']);
        $instance['bluesky_username'] = sanitize_text_field($new_instance['bluesky_username']);
        $instance['mastodon_username'] = sanitize_text_field($new_instance['mastodon_username']);
        $instance['reddit_username'] = sanitize_text_field($new_instance['reddit_username']);
        $instance['meneame_username'] = sanitize_text_field($new_instance['meneame_username']);
        $instance['whatsapp_username'] = sanitize_text_field($new_instance['whatsapp_username']);
        return $instance;
    }
    private function get_social_url($network, $username) {
        $base_urls = [
            'x'        => 'https://x.com/',   
            'facebook' => 'https://facebook.com/',  
            'linkedin' => 'https://linkedin.com/in/', 
            'bluesky' => 'https://bsky.app/profile/',  
            'mastodon' => 'https://mastodon.social/@',  
            'reddit'   => 'https://www.reddit.com/user/', 
            'meneame'  => 'https://www.meneame.net/user/', 
            'whatsapp' => 'https://wa.me/'           
        ];
        if (isset($base_urls[$network])) {
            return $base_urls[$network] . $username;
        }
        return '#';  
    }
    
    private function get_social_icon($network, $use_fontawesome) {
        $icons = [
            'x'        => $use_fontawesome ? 'fa-brands fa-x-twitter' : 'dashicons dashicons-twitter',
            'facebook' => $use_fontawesome ? 'fa-brands fa-facebook' : 'dashicons dashicons-facebook',
            'linkedin' => $use_fontawesome ? 'fa-brands fa-linkedin' : 'dashicons dashicons-linkedin',
            'bluesky' => $use_fontawesome ? 'fa-brands fa-bluesky' : 'dashicons dashicons-bluesky',
            'mastodon' => $use_fontawesome ? 'fa-brands fa-mastodon' : 'dashicons dashicons-mastodon',
            'reddit'   => $use_fontawesome ? 'fa-brands fa-reddit' : 'dashicons dashicons-reddit',
            'meneame'  => $use_fontawesome ? 'fa-brands fa-meneam' : 'dashicons dashicons-meneam', 
            'whatsapp' => $use_fontawesome ? 'fa-brands fa-whatsapp' : 'dashicons dashicons-whatsapp'
        ];
        return isset($icons[$network]) ? $icons[$network] : ($use_fontawesome ? 'fa-question' : 'dashicons-question');
    }
}

function cses_register_social_follow_widget() {
    register_widget('CSES_Social_Follow_Widget');
}
add_action('widgets_init', 'cses_register_social_follow_widget');
?>