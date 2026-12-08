<?php
/**
 * The Support tab: a name / email / message form that reaches the AddToWallet team.
 *
 * The form posts to this plugin rather than straight to the API. The endpoint
 * (POST /api/admin/contactus) is public and needs no key, but a browser calling it
 * cross-origin depends on CORS the app does not owe us, and a public endpoint reachable
 * from an unauthenticated admin page is a spam relay. Going through WordPress means the
 * request carries a nonce and a manage_options check, and the site's own IP is what the
 * app sees.
 */

if (!defined('ABSPATH')) {
    exit;
}

class ATW_Bookly_Support {

    const ROUTE = '/support';

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function url() {
        return rest_url(ATW_Bookly_Rest::NAMESPACE . self::ROUTE);
    }

    public static function register_routes() {
        register_rest_route(
            ATW_Bookly_Rest::NAMESPACE,
            self::ROUTE,
            [
                'methods'  => WP_REST_Server::CREATABLE,
                'callback' => [__CLASS__, 'handle'],
                // Only someone who can already read the API key on the Settings tab.
                'permission_callback' => function () {
                    return current_user_can('manage_options');
                },
                'args' => [
                    'name'    => ['required' => true, 'type' => 'string'],
                    'email'   => ['required' => true, 'type' => 'string'],
                    'message' => ['required' => true, 'type' => 'string'],
                ],
            ]
        );
    }

    public static function handle(WP_REST_Request $request) {
        // Plain text only: this ends up in the support team's inbox.
        $name    = trim(sanitize_text_field((string) $request->get_param('name')));
        $email   = trim(sanitize_email((string) $request->get_param('email')));
        $message = trim(sanitize_textarea_field((string) $request->get_param('message')));

        if ($name === '' || $message === '') {
            return new WP_Error('atw_support_incomplete', __('Please fill in every field.', 'addtowallet-for-bookly'), ['status' => 400]);
        }
        if (!is_email($email)) {
            return new WP_Error('atw_support_email', __('That email address does not look right.', 'addtowallet-for-bookly'), ['status' => 400]);
        }

        /**
         * The site and plugin version ride along in the message: a merchant writing in
         * rarely thinks to say which site or build they are on, and support cannot ask
         * without a round trip.
         */
        $context = sprintf(
            "\n\n---\nSent from the Bookly WordPress plugin v%s\nSite: %s",
            ATW_BOOKLY_VERSION,
            home_url()
        );

        $response = wp_remote_post(
            ATW_BOOKLY_API_BASE . '/api/admin/contactus',
            [
                'timeout' => 20,
                'headers' => ['Content-Type' => 'application/json'],
                'body'    => wp_json_encode([
                    'formData' => [
                        'name'    => $name,
                        'email'   => $email,
                        'message' => $message . $context,
                    ],
                    'attachments' => [],
                ]),
            ]
        );

        if (is_wp_error($response)) {
            return new WP_Error('atw_support_unreachable', $response->get_error_message(), ['status' => 502]);
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return new WP_Error(
                'atw_support_failed',
                /* translators: %d: HTTP status code returned by AddToWallet */
                sprintf(__('AddToWallet answered %d.', 'addtowallet-for-bookly'), $code),
                ['status' => 502]
            );
        }

        return rest_ensure_response(['sent' => true]);
    }

    /**
     * The "Message us" card on the Help tab. The current user is a reasonable guess at who
     * is writing, so the name and email are prefilled rather than asked for twice.
     */
    public static function render() {
        $user = wp_get_current_user();
        ?>
        <div class="atw-bookly-card">
            <h2><?php esc_html_e('Message us', 'addtowallet-for-bookly'); ?></h2>
            <p class="atw-bookly-muted">
                <?php esc_html_e('Something not working, or a question about your passes? It goes straight to the AddToWallet team, and we reply by email.', 'addtowallet-for-bookly'); ?>
            </p>

            <form id="atw-support-form" class="atw-bookly-support-form">
                <div class="atw-bookly-grid">
                    <p>
                        <label class="atw-bookly-label" for="atw-support-name"><?php esc_html_e('Your name', 'addtowallet-for-bookly'); ?></label>
                        <input type="text" id="atw-support-name" class="atw-bookly-input" required
                               value="<?php echo esc_attr($user ? $user->display_name : ''); ?>" />
                    </p>
                    <p>
                        <label class="atw-bookly-label" for="atw-support-email"><?php esc_html_e('Reply to', 'addtowallet-for-bookly'); ?></label>
                        <input type="email" id="atw-support-email" class="atw-bookly-input" required
                               value="<?php echo esc_attr($user ? $user->user_email : ''); ?>" />
                    </p>
                </div>
                <p>
                    <label class="atw-bookly-label" for="atw-support-message"><?php esc_html_e('Message', 'addtowallet-for-bookly'); ?></label>
                    <textarea id="atw-support-message" class="atw-bookly-input" rows="6" required
                              placeholder="<?php esc_attr_e('What happened, and what did you expect?', 'addtowallet-for-bookly'); ?>"></textarea>
                    <span class="atw-bookly-help"><?php esc_html_e('Your site address and plugin version are included automatically. No customer details are sent.', 'addtowallet-for-bookly'); ?></span>
                </p>
                <p class="atw-bookly-support-send">
                    <button type="submit" class="atw-bookly-btn atw-bookly-btn-primary" id="atw-support-send">
                        <?php esc_html_e('Send message', 'addtowallet-for-bookly'); ?>
                    </button>
                    <span id="atw-support-status" role="status" aria-live="polite"></span>
                </p>
            </form>
        </div>
        <?php
    }
}
