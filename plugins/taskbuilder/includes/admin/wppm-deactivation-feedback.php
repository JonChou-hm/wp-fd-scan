<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit; // Exit if accessed directly
}

if ( ! class_exists( 'WPPM_Deactivation_Feedback' ) ) :

  final class WPPM_Deactivation_Feedback {

    // constructor
    public function __construct() {
      add_action( 'admin_enqueue_scripts', array( $this, 'load_scripts' ) );
      add_action( 'admin_footer', array( $this, 'render_modal' ) );
      add_action( 'wp_ajax_wppm_deactivation_feedback', array( $this, 'submit_feedback' ) );
    }

    /**
     * Remote endpoint that receives the feedback.
     */
    private function get_endpoint() {
      return apply_filters( 'wppm_deactivation_feedback_url', WPPM_STORE_URL . 'wp-json/taskbuilder/v1/deactivation-feedback' );
    }

    private function get_reasons() {
      return apply_filters( 'wppm_deactivation_feedback_reasons', array(
        'temporary'     => __( 'It\'s a temporary deactivation', 'taskbuilder' ),
        'not_working'   => __( 'The plugin isn\'t working', 'taskbuilder' ),
        'missing'       => __( 'It doesn\'t have a feature I need', 'taskbuilder' ),
        'difficult'     => __( 'It\'s difficult to use', 'taskbuilder' ),
        'better_plugin' => __( 'I found a better plugin', 'taskbuilder' ),
        'other'         => __( 'Other', 'taskbuilder' ),
      ) );
    }

    private function is_plugins_screen() {
      $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
      return $screen && $screen->id === 'plugins' && current_user_can( 'activate_plugins' );
    }

    public function load_scripts( $hook ) {
      if ( $hook !== 'plugins.php' || ! current_user_can( 'activate_plugins' ) ) {
        return;
      }
      wp_enqueue_style( 'wppm-deactivation-feedback', WPPM_PLUGIN_URL . 'asset/css/deactivation-feedback.css', array(), WPPM_ASSET_VERSION );
      wp_enqueue_script( 'wppm-deactivation-feedback', WPPM_PLUGIN_URL . 'asset/js/deactivation-feedback.js', array( 'jquery' ), WPPM_ASSET_VERSION, true );
      wp_localize_script(
        'wppm-deactivation-feedback',
        'wppm_deactivation_feedback',
        array(
          'ajax_url' => admin_url( 'admin-ajax.php' ),
          'nonce'    => wp_create_nonce( 'wppm_deactivation_feedback' ),
          'basename' => WPPM_PLUGIN_BASENAME,
          'reason_required' => __( 'Please select a reason.', 'taskbuilder' ),
        )
      );
    }

    public function render_modal() {
      if ( ! $this->is_plugins_screen() ) {
        return;
      }
      ?>
      <div id="wppm-deactivation-feedback" class="wppm-df-overlay" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="wppm-df-title">
        <div class="wppm-df-modal">
          <form id="wppm-df-form">
            <div class="wppm-df-header">
              <h2 id="wppm-df-title"><?php esc_html_e( 'Quick feedback', 'taskbuilder' ); ?></h2>
              <button type="button" class="wppm-df-close" aria-label="<?php esc_attr_e( 'Close', 'taskbuilder' ); ?>">&times;</button>
            </div>
            <div class="wppm-df-body">
              <p><?php esc_html_e( 'If you have a moment, please let us know why you are deactivating Taskbuilder:', 'taskbuilder' ); ?></p>
              <ul class="wppm-df-reasons">
                <?php foreach ( $this->get_reasons() as $key => $label ) : ?>
                  <li>
                    <label>
                      <input type="radio" name="wppm_df_reason" value="<?php echo esc_attr( $key ); ?>">
                      <?php echo esc_html( $label ); ?>
                    </label>
                  </li>
                <?php endforeach; ?>
              </ul>
              <textarea name="wppm_df_details" class="wppm-df-details" rows="3" placeholder="<?php esc_attr_e( 'Tell us more (optional)', 'taskbuilder' ); ?>"></textarea>
              <label class="wppm-df-contact">
                <input type="checkbox" name="wppm_df_contact" value="1">
                <?php esc_html_e( 'You may contact me at my admin email about this feedback.', 'taskbuilder' ); ?>
              </label>
              <p class="wppm-df-error" style="display:none;"></p>
            </div>
            <div class="wppm-df-footer">
              <a href="#" class="wppm-df-skip"><?php esc_html_e( 'Skip & Deactivate', 'taskbuilder' ); ?></a>
              <button type="submit" class="button button-primary wppm-df-submit"><?php esc_html_e( 'Submit & Deactivate', 'taskbuilder' ); ?></button>
            </div>
          </form>
        </div>
      </div>
      <?php
    }

    public function submit_feedback() {
      check_ajax_referer( 'wppm_deactivation_feedback', 'nonce' );
      if ( ! current_user_can( 'activate_plugins' ) ) {
        wp_send_json_error( null, 403 );
      }

      $reasons = $this->get_reasons();
      $reason  = isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '';
      if ( ! isset( $reasons[ $reason ] ) ) {
        wp_send_json_error( null, 400 );
      }
      $details = isset( $_POST['details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['details'] ) ) : '';
      $contact = ! empty( $_POST['contact'] );

      $body = array(
        'plugin'         => 'taskbuilder',
        'plugin_version' => WPPM_VERSION,
        'reason'         => $reason,
        'details'        => substr( $details, 0, 2000 ),
        'wp_version'     => get_bloginfo( 'version' ),
        'php_version'    => PHP_VERSION,
        'locale'         => get_locale(),
        'site_url'       => home_url(),
        'email'          => $contact ? get_option( 'admin_email' ) : '',
      );

      wp_remote_post( $this->get_endpoint(), array(
        'timeout'  => 5,
        'blocking' => false,
        'body'     => $body,
      ) );

      do_action( 'wppm_deactivation_feedback_submitted', $body );

      wp_send_json_success();
    }

  }

endif;

new WPPM_Deactivation_Feedback();
