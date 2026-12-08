<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Feedback {

    const API_URL = 'https://ezauditions.com/wp-json/ez-auditions/v1/';

    /**
     * Register hooks used by the feedback feature.
     */
    public static function init() {

        add_action(
            'admin_post_ezau_submit_feedback',
            array( __CLASS__, 'submit' )
        );

    }

    /**
     * Submit feedback to the EZ Auditions feedback service.
     */
    public static function submit() {

        if ( ! current_user_can( 'manage_options' ) ) {

            wp_die(
                'You do not have permission to submit feedback.'
            );

        }

        check_admin_referer(
            'ezau_submit_feedback'
        );

        $request_type = isset( $_POST['request_type'] )
            ? sanitize_key(
                wp_unslash( $_POST['request_type'] )
            )
            : 'feature';

        if (
            ! in_array(
                $request_type,
                array(
                    'feature',
                    'bug',
                    'other',
                ),
                true
            )
        ) {

            $request_type = 'feature';

        }

        $request_text = isset( $_POST['request_text'] )
            ? sanitize_textarea_field(
                wp_unslash( $_POST['request_text'] )
            )
            : '';

        $contact_name = isset( $_POST['contact_name'] )
            ? sanitize_text_field(
                wp_unslash( $_POST['contact_name'] )
            )
            : '';

        $contact_email = isset( $_POST['contact_email'] )
            ? sanitize_email(
                wp_unslash( $_POST['contact_email'] )
            )
            : '';

        if ( strlen( $request_text ) < 10 ) {

            self::redirect_with_error(
                'Please provide a little more detail about your request.'
            );

        }

        if ( strlen( $request_text ) > 5000 ) {

            self::redirect_with_error(
                'Your request is too long. Please keep it under 5,000 characters.'
            );

        }

        $site_token = self::get_site_token();

        if ( is_wp_error( $site_token ) ) {

            self::redirect_with_error(
                $site_token->get_error_message()
            );

        }

        $payload = array(
            'site_token'     => $site_token,
            'site_url'       => home_url( '/' ),
            'site_name'      => get_bloginfo( 'name' ),
            'contact_name'   => $contact_name,
            'contact_email'  => $contact_email,
            'request_type'   => $request_type,
            'request_text'   => $request_text,
            'wp_version'     => get_bloginfo( 'version' ),
            'plugin_version' => EZAU_VERSION,
            'php_version'    => PHP_VERSION,
        );

        $response = wp_remote_post(
            self::API_URL . 'feedback',
            array(
                'timeout'     => 15,
                'headers'     => array(
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ),
                'body'        => wp_json_encode( $payload ),
                'data_format' => 'body',
            )
        );

        if ( is_wp_error( $response ) ) {

            self::redirect_with_error(
                'We could not send your feedback right now. Please try again later.'
            );

        }

        $status_code = wp_remote_retrieve_response_code(
            $response
        );

        $body = json_decode(
            wp_remote_retrieve_body( $response ),
            true
        );

        if (
            $status_code < 200 ||
            $status_code >= 300 ||
            empty( $body['success'] )
        ) {

            self::redirect_with_error(
                ! empty( $body['message'] )
                    ? sanitize_text_field( $body['message'] )
                    : 'We could not send your feedback right now. Please try again later.'
            );

        }

        $redirect_url = add_query_arg(
            array(
                'page'   => 'eza-feedback',
                'status' => 'success',
            ),
            admin_url( 'admin.php' )
        );

        wp_safe_redirect(
            $redirect_url
        );

        exit;
    }

    /**
     * Get or create the site's feedback service token.
     *
     * @return string|WP_Error
     */
    private static function get_site_token() {

        $token = get_option(
            'ezau_feedback_site_token',
            ''
        );

        if ( ! empty( $token ) ) {

            return $token;

        }

        $response = wp_remote_post(
            self::API_URL . 'site/register',
            array(
                'timeout'     => 15,
                'headers'     => array(
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ),
                'body'        => wp_json_encode(
                    array(
                        'site_url'  => home_url( '/' ),
                        'site_name' => get_bloginfo( 'name' ),
                    )
                ),
                'data_format' => 'body',
            )
        );

        if ( is_wp_error( $response ) ) {

            return new WP_Error(
                'registration_failed',
                'We could not connect to EZ Auditions to submit your feedback. Please try again later.'
            );

        }

        $status_code = wp_remote_retrieve_response_code(
            $response
        );

        $body = json_decode(
            wp_remote_retrieve_body( $response ),
            true
        );

        if (
            $status_code < 200 ||
            $status_code >= 300 ||
            empty( $body['site_token'] )
        ) {

            return new WP_Error(
                'registration_failed',
                'We could not register this site with EZ Auditions. Please try again later.'
            );

        }

        $token = sanitize_text_field(
            $body['site_token']
        );

        update_option(
            'ezau_feedback_site_token',
            $token,
            false
        );

        return $token;
    }

    /**
     * Redirect back to the feedback page with an error message.
     *
     * @param string $message Error message.
     */
    private static function redirect_with_error( $message ) {

        $redirect_url = add_query_arg(
            array(
                'page'          => 'eza-feedback',
                'feedback_error' => $message,
            ),
            admin_url( 'admin.php' )
        );

        wp_safe_redirect(
            $redirect_url
        );

        exit;
    }

    /**
     * Render the Suggest a Feature admin page.
     */
    public static function render_page() {

        if ( ! current_user_can( 'manage_options' ) ) {

            return;

        }

        $current_user = wp_get_current_user();

        $status = filter_input(
            INPUT_GET,
            'status',
            FILTER_SANITIZE_FULL_SPECIAL_CHARS
        );

        $feedback_error = filter_input(
            INPUT_GET,
            'feedback_error',
            FILTER_SANITIZE_FULL_SPECIAL_CHARS
        );

        $success = 'success' === sanitize_key(
            (string) $status
        );

        $error = ! empty( $feedback_error )
            ? sanitize_text_field(
                (string) $feedback_error
            )
            : '';

        ?>

        <div class="wrap">

            <div class="eza-page-header">

                <div class="eza-page-header__content">

                    <h1>Suggest a Feature</h1>

                    <p>
                        Have an idea that would make EZ Auditions better?
                        We would love to hear it. Feature requests help shape
                        future versions of EZ Auditions.
                    </p>

                </div>

            </div>

            <?php if ( $success ) : ?>

                <div class="notice notice-success is-dismissible">

                    <p>
                        <strong>Thanks for the feedback!</strong>
                        Your request has been submitted to the EZ Auditions team.
                    </p>

                </div>

            <?php endif; ?>

            <?php if ( $error ) : ?>

                <div class="notice notice-error is-dismissible">

                    <p>
                        <?php echo esc_html( $error ); ?>
                    </p>

                </div>

            <?php endif; ?>

            <div class="eza-feedback-card">

                <form
                    method="post"
                    action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                >

                    <?php wp_nonce_field( 'ezau_submit_feedback' ); ?>

                    <input
                        type="hidden"
                        name="action"
                        value="ezau_submit_feedback"
                    />

                    <div class="eza-feedback-field">

                        <label for="eza-request-type">
                            <strong>What kind of feedback is this?</strong>
                        </label>

                        <select
                            id="eza-request-type"
                            name="request_type"
                        >

                            <option value="feature">Feature request</option>
                            <option value="bug">Bug report</option>
                            <option value="other">Other suggestion</option>

                        </select>

                    </div>

                    <div class="eza-feedback-field">

                        <label for="eza-request-text">
                            <strong>Tell us what you would like to see</strong>
                        </label>

                        <textarea
                            id="eza-request-text"
                            name="request_text"
                            rows="8"
                            maxlength="5000"
                            required
                            placeholder="For example: It would be helpful if I could send a text reminder to auditionees two hours before their audition."
                        ></textarea>

                        <p class="description">
                            Please include enough detail for us to understand
                            what you have in mind and why it would be useful.
                        </p>

                    </div>

                    <div class="eza-feedback-contact">

                        <h2>Optional contact information</h2>

                        <p>
                            If you would like us to follow up with you about
                            your request, enter your contact information below.
                        </p>

                        <div class="eza-feedback-contact-grid">

                            <div class="eza-feedback-field">

                                <label for="eza-contact-name">
                                    <strong>Name</strong>
                                </label>

                                <input
                                    type="text"
                                    id="eza-contact-name"
                                    name="contact_name"
                                    value="<?php echo esc_attr( $current_user->display_name ); ?>"
                                    class="regular-text"
                                />

                            </div>

                            <div class="eza-feedback-field">

                                <label for="eza-contact-email">
                                    <strong>Email</strong>
                                </label>

                                <input
                                    type="email"
                                    id="eza-contact-email"
                                    name="contact_email"
                                    value="<?php echo esc_attr( $current_user->user_email ); ?>"
                                    class="regular-text"
                                />

                            </div>

                        </div>

                        <p class="description">
                            Contact information is optional and is provided
                            only so the EZ Auditions team can follow up with you.
                        </p>

                    </div>

                    <div class="eza-form-actions">

                        <?php
                        submit_button(
                            'Submit Feedback',
                            'primary',
                            'submit',
                            false
                        );
                        ?>

                    </div>

                </form>

            </div>

        </div>

        <?php
    }
}
