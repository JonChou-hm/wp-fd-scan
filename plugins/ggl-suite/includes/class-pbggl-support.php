<?php
namespace PBGGL;

use PluginBros\Support_SDK\Client;
use PluginBros\Support_SDK\Store;

defined('ABSPATH') || exit;

final class Support {
    const API_BASE = 'https://www.pluginbros.com/wp-json/pluginbros-support/v1';
    const API_HOST = 'www.pluginbros.com';

    /** @var Settings */
    private $settings;

    /** @var Store */
    private $store;

    /** @var Client */
    private $client;

    /** @var string */
    private $edition;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
        $this->edition = $this->detect_edition();
        $this->store = new Store('pbggl_support_auth');
        $this->client = new Client(
            self::API_BASE,
            self::API_HOST,
            'ggl-suite',
            $this->edition,
            PBGGL_VERSION,
            $this->store
        );
    }

    public function register_hooks(): void {
        add_filter('pbggl_admin_tabs', [$this, 'add_support_tab'], 30);
        add_action('pbggl_render_admin_tab', [$this, 'render_tab'], 10, 2);
        add_action('admin_post_pbggl_support_request_otp', [$this, 'handle_request_otp']);
        add_action('admin_post_pbggl_support_reset_otp', [$this, 'handle_reset_otp']);
        add_action('admin_post_pbggl_support_verify_otp', [$this, 'handle_verify_otp']);
        add_action('admin_post_pbggl_support_license', [$this, 'handle_license']);
        add_action('admin_post_pbggl_support_revoke', [$this, 'handle_revoke']);
        add_action('admin_post_pbggl_support_create_ticket', [$this, 'handle_create_ticket']);
        add_action('admin_post_pbggl_support_reply', [$this, 'handle_reply']);
        add_filter('wp_privacy_personal_data_exporters', [$this, 'register_privacy_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'register_privacy_eraser']);
    }

    public function add_support_tab(array $tabs): array {
        $tabs['support'] = __('Get Support', 'ggl-suite');
        return $tabs;
    }

    public function render_tab(string $active_tab): void {
        if ($active_tab !== 'support' || !current_user_can('manage_options')) {
            return;
        }

        $this->render_flash();
        $config = $this->client->config();
        if (is_wp_error($config)) {
            $this->render_notice('warning', $config->get_error_message());
            $config = [];
        } elseif (empty($config['enabled'])) {
            $this->render_notice('warning', __('PluginBros support is temporarily unavailable while the service is being configured.', 'ggl-suite'));
        }

        $credentials = $this->store->credentials();
        if (is_wp_error($credentials)) {
            $this->render_notice('error', $credentials->get_error_message());
            $this->render_local_disconnect();
            return;
        }

        $authenticated = !empty($credentials['refresh_token']) && (int)($credentials['refresh_expires_at'] ?? 0) > time();
        echo '<div class="pbggl-support">';
        echo '<div class="pbggl-support__intro">';
        echo '<h2>' . esc_html__('PluginBros Support', 'ggl-suite') . '</h2>';
        echo '<p>' . esc_html__('Verify your email to create and follow support tickets directly from WordPress. No SupportCandy or WordPress credentials are stored in GGL Suite.', 'ggl-suite') . '</p>';
        $this->render_policy_links($config);
        echo '</div>';
        $this->render_health_suggestions();

        if (!$authenticated) {
            $this->render_authentication($config);
            echo '</div>';
            return;
        }

        $identity = $this->client->me();
        if (is_wp_error($identity)) {
            $this->render_notice('error', $identity->get_error_message());
            $identity = [
                'email' => sanitize_email($credentials['email'] ?? ''),
                'name' => sanitize_text_field($credentials['name'] ?? ''),
            ];
        }
        $this->render_identity($identity);

        $ticket_id = isset($_GET['ticket']) ? sanitize_text_field(wp_unslash($_GET['ticket'])) : '';
        if ($ticket_id !== '') {
            $this->render_conversation($ticket_id, $config);
        } else {
            $this->render_new_ticket($config);
            $this->render_ticket_list();
        }
        echo '</div>';
    }

    public function handle_request_otp(): void {
        $this->guard('pbggl_support_request_otp');
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        if (!is_email($email)) {
            $this->fail(__('Enter a valid support email address.', 'ggl-suite'));
        }
        $result = $this->client->request_otp($email, $name);
        if (is_wp_error($result)) {
            $this->fail($this->error_message($result));
        }
        $saved = $this->store->save_pending_identity($email, $name, absint($result['expires_in_seconds'] ?? 900));
        if (is_wp_error($saved)) {
            $this->fail($saved->get_error_message());
        }
        $this->succeed(__('A six-digit verification code was sent to your email address.', 'ggl-suite'));
    }

    public function handle_verify_otp(): void {
        $this->guard('pbggl_support_verify_otp');
        $pending = $this->store->pending_identity();
        if (is_wp_error($pending) || empty($pending['email'])) {
            $this->fail(__('Request a new verification code before continuing.', 'ggl-suite'));
        }
        $code = preg_replace('/\D+/', '', (string)wp_unslash($_POST['code'] ?? ''));
        if (strlen($code) !== 6) {
            $this->fail(__('Enter the six-digit verification code.', 'ggl-suite'));
        }
        $result = $this->client->verify_otp((string)$pending['email'], $code, (string)($pending['name'] ?? ''));
        if (is_wp_error($result)) {
            $this->fail($this->error_message($result));
        }
        $this->succeed(__('Your support email is verified.', 'ggl-suite'));
    }

    public function handle_reset_otp(): void {
        $this->guard('pbggl_support_reset_otp');
        $this->store->clear_pending_identity();
        $this->redirect();
    }

    public function handle_license(): void {
        $this->guard('pbggl_support_license');
        $license_key = trim((string)wp_unslash($_POST['license_key'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        if ($license_key === '') {
            $this->fail(__('Enter your license key.', 'ggl-suite'));
        }
        $result = $this->client->authenticate_license($license_key, $email, $name);
        $license_key = '';
        unset($_POST['license_key']);
        if (is_wp_error($result)) {
            $this->fail($this->error_message($result));
        }
        $this->succeed(__('Your licensed support identity is connected.', 'ggl-suite'));
    }

    public function handle_revoke(): void {
        $this->guard('pbggl_support_revoke');
        $result = $this->client->revoke();
        $this->store->clear_credentials();
        delete_user_meta(get_current_user_id(), 'pbggl_support_pending_request_id');
        if (is_wp_error($result)) {
            $this->flash('warning', __('Local support credentials were removed. The remote session could not be revoked and will expire automatically.', 'ggl-suite'));
            $this->redirect();
        }
        $this->succeed(__('The support account was disconnected from this installation.', 'ggl-suite'));
    }

    public function handle_create_ticket(): void {
        $this->guard('pbggl_support_create_ticket');
        $subject = sanitize_text_field(wp_unslash($_POST['subject'] ?? ''));
        $description = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));
        if (strlen($subject) < 5 || strlen($subject) > 200) {
            $this->fail(__('The ticket subject must contain between 5 and 200 characters.', 'ggl-suite'));
        }
        if (strlen($description) < 20 || strlen($description) > 30000) {
            $this->fail(__('The ticket description must contain between 20 and 30,000 characters.', 'ggl-suite'));
        }

        $request_id = sanitize_text_field(wp_unslash($_POST['client_request_id'] ?? ''));
        $expected_request_id = $this->pending_request_id();
        if ($request_id === '' || !hash_equals($expected_request_id, $request_id)) {
            $this->fail(__('The ticket form expired. Review the form and submit it again.', 'ggl-suite'));
        }

        $include_diagnostics = !empty($_POST['include_diagnostics']);
        $diagnostics = Support_Diagnostics::build($this->settings, $this->edition);
        $diagnostics_hash = sanitize_text_field(wp_unslash($_POST['diagnostics_hash'] ?? ''));
        if ($include_diagnostics && !Support_Diagnostics::matches_hash($diagnostics, $diagnostics_hash)) {
            $this->fail(__('The diagnostic report changed. Review it again before consenting to send it.', 'ggl-suite'));
        }

        $attachments = $this->upload_attachments();
        if (is_wp_error($attachments)) {
            $this->fail($this->error_message($attachments));
        }
        $result = $this->client->create_ticket(
            $request_id,
            $subject,
            $description,
            $attachments,
            $include_diagnostics,
            $diagnostics
        );
        if (is_wp_error($result)) {
            $this->fail($this->error_message($result));
        }
        delete_user_meta(get_current_user_id(), 'pbggl_support_pending_request_id');
        $ticket_id = sanitize_text_field($result['id'] ?? '');
        $this->flash('success', __('Your support ticket was created.', 'ggl-suite'));
        $this->redirect($ticket_id);
    }

    public function handle_reply(): void {
        $this->guard('pbggl_support_reply');
        $ticket_id = sanitize_text_field(wp_unslash($_POST['ticket_id'] ?? ''));
        $body = sanitize_textarea_field(wp_unslash($_POST['body'] ?? ''));
        if (strlen($body) < 2 || strlen($body) > 30000) {
            $this->fail(__('The reply must contain between 2 and 30,000 characters.', 'ggl-suite'), $ticket_id);
        }
        $attachments = $this->upload_attachments();
        if (is_wp_error($attachments)) {
            $this->fail($this->error_message($attachments), $ticket_id);
        }
        $result = $this->client->add_reply($ticket_id, $body, $attachments);
        if (is_wp_error($result)) {
            $this->fail($this->error_message($result), $ticket_id);
        }
        $this->flash('success', __('Your reply was added.', 'ggl-suite'));
        $this->redirect($ticket_id);
    }

    public function register_privacy_exporter(array $exporters): array {
        $exporters['pbggl-support-identity'] = [
            'exporter_friendly_name' => __('GGL Suite support identity', 'ggl-suite'),
            'callback' => [$this, 'export_support_identity'],
        ];
        return $exporters;
    }

    public function register_privacy_eraser(array $erasers): array {
        $erasers['pbggl-support-identity'] = [
            'eraser_friendly_name' => __('GGL Suite support identity', 'ggl-suite'),
            'callback' => [$this, 'erase_support_identity'],
        ];
        return $erasers;
    }

    public function export_support_identity(string $email_address, int $page = 1): array {
        $credentials = $this->store->credentials();
        $pending = $this->store->pending_identity();
        $identity = is_array($credentials) && !empty($credentials['email']) ? $credentials : (is_array($pending) ? $pending : []);
        $data = [];
        if (!empty($identity['email']) && strtolower((string)$identity['email']) === strtolower($email_address)) {
            $data[] = [
                'group_id' => 'pbggl-support-identity',
                'group_label' => __('GGL Suite support identity', 'ggl-suite'),
                'item_id' => 'pbggl-support-identity',
                'data' => [
                    ['name' => __('Verified email', 'ggl-suite'), 'value' => sanitize_email($identity['email'])],
                    ['name' => __('Name', 'ggl-suite'), 'value' => sanitize_text_field($identity['name'] ?? '')],
                    ['name' => __('Installation ID', 'ggl-suite'), 'value' => $this->store->installation_id()],
                ],
            ];
        }
        return ['data' => $data, 'done' => true];
    }

    public function erase_support_identity(string $email_address, int $page = 1): array {
        $credentials = $this->store->credentials();
        $pending = $this->store->pending_identity();
        $emails = [];
        if (is_array($credentials) && !empty($credentials['email'])) {
            $emails[] = strtolower((string)$credentials['email']);
        }
        if (is_array($pending) && !empty($pending['email'])) {
            $emails[] = strtolower((string)$pending['email']);
        }
        $matches = in_array(strtolower($email_address), $emails, true);
        $messages = [];
        if ($matches) {
            $revoked = $this->client->revoke();
            if (is_wp_error($revoked)) {
                $messages[] = __('Local support credentials were erased, but the remote session could not be revoked and will expire automatically.', 'ggl-suite');
            }
            $this->store->erase();
            delete_user_meta(get_current_user_id(), 'pbggl_support_pending_request_id');
        }
        return [
            'items_removed' => $matches,
            'items_retained' => false,
            'messages' => $messages,
            'done' => true,
        ];
    }

    private function render_authentication(array $config): void {
        $pending = $this->store->pending_identity();
        if (is_wp_error($pending)) {
            $this->render_notice('error', $pending->get_error_message());
            $pending = [];
        }

        echo '<div class="pbggl-support__section">';
        if (!empty($pending['email'])) {
            echo '<h3>' . esc_html__('Enter verification code', 'ggl-suite') . '</h3>';
            echo '<p>' . sprintf(
                esc_html__('Enter the code sent to %s.', 'ggl-suite'),
                '<strong>' . esc_html($pending['email']) . '</strong>'
            ) . '</p>';
            $this->open_action_form('pbggl_support_verify_otp', 'pbggl_support_verify_otp');
            echo '<label for="pbggl-support-code">' . esc_html__('Verification code', 'ggl-suite') . '</label>';
            echo '<input id="pbggl-support-code" class="regular-text" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required />';
            submit_button(__('Verify email', 'ggl-suite'), 'primary', 'submit', false);
            echo '</form>';
            $this->open_action_form('pbggl_support_reset_otp', 'pbggl_support_reset_otp');
            echo '<button type="submit" class="button-link">' . esc_html__('Use a different email address', 'ggl-suite') . '</button></form>';
        } else {
            echo '<h3>' . esc_html__('Verify by email', 'ggl-suite') . '</h3>';
            echo '<p>' . esc_html__('We will send a short-lived verification code. The email address becomes the owner of tickets created from this installation.', 'ggl-suite') . '</p>';
            $this->open_action_form('pbggl_support_request_otp', 'pbggl_support_request_otp');
            echo '<p><label for="pbggl-support-name">' . esc_html__('Name', 'ggl-suite') . '</label><br />';
            echo '<input id="pbggl-support-name" class="regular-text" type="text" name="name" maxlength="100" autocomplete="name" /></p>';
            echo '<p><label for="pbggl-support-email">' . esc_html__('Email address', 'ggl-suite') . '</label><br />';
            echo '<input id="pbggl-support-email" class="regular-text" type="email" name="email" maxlength="190" autocomplete="email" required /></p>';
            submit_button(__('Send verification code', 'ggl-suite'), 'primary', 'submit', false);
            echo '</form>';
        }
        echo '</div>';

        $auth_methods = !empty($config['auth_methods']) && is_array($config['auth_methods']) ? $config['auth_methods'] : [];
        if (in_array('license_hook', $auth_methods, true)) {
            echo '<div class="pbggl-support__section">';
            echo '<h3>' . esc_html__('Already have a paid GGL Suite license?', 'ggl-suite') . '</h3>';
            echo '<p>' . esc_html__('Use it to identify the appropriate support entitlement. The key is sent once to the PluginBros bridge for validation and is never stored locally or included in diagnostics.', 'ggl-suite') . '</p>';
            $this->open_action_form('pbggl_support_license', 'pbggl_support_license');
            echo '<p><label for="pbggl-support-license">' . esc_html__('License key', 'ggl-suite') . '</label><br />';
            echo '<input id="pbggl-support-license" class="regular-text" type="password" name="license_key" autocomplete="off" required /></p>';
            echo '<p><label for="pbggl-support-license-email">' . esc_html__('Account email (optional)', 'ggl-suite') . '</label><br />';
            echo '<input id="pbggl-support-license-email" class="regular-text" type="email" name="email" maxlength="190" autocomplete="email" /></p>';
            echo '<input type="hidden" name="name" value="" />';
            submit_button(__('Connect license', 'ggl-suite'), 'secondary', 'submit', false);
            echo '</form></div>';
        }
    }

    private function render_identity(array $identity): void {
        echo '<div class="pbggl-support__identity">';
        echo '<div><strong>' . esc_html__('Connected support account', 'ggl-suite') . '</strong><br />';
        if (!empty($identity['name'])) {
            echo esc_html($identity['name']) . ' &middot; ';
        }
        echo esc_html($identity['email'] ?? '') . '</div>';
        $this->open_action_form('pbggl_support_revoke', 'pbggl_support_revoke');
        echo '<button type="submit" class="button button-secondary">' . esc_html__('Disconnect', 'ggl-suite') . '</button></form>';
        echo '</div>';
    }

    private function render_health_suggestions(): void {
        if (!class_exists('\\PBGGL\\Plugin')) {
            return;
        }
        $result = Plugin::instance()->health->get_result();
        $checks = isset($result['checks']) && is_array($result['checks']) ? $result['checks'] : [];
        $issues = array_values(array_filter($checks, static function ($check): bool {
            return is_array($check) && in_array((string)($check['status'] ?? ''), [Health_Checker::ERROR, Health_Checker::WARNING], true);
        }));
        if (empty($issues)) {
            return;
        }
        echo '<div class="pbggl-support__section"><h3>' . esc_html__('Suggested help from Tracking Health', 'ggl-suite') . '</h3>';
        echo '<p>' . esc_html__('These suggestions may solve the issue faster, but they never prevent you from creating a ticket.', 'ggl-suite') . '</p><ul>';
        foreach (array_slice($issues, 0, 5) as $check) {
            echo '<li><strong>' . esc_html((string)($check['label'] ?? __('Tracking issue', 'ggl-suite'))) . ':</strong> ';
            echo esc_html((string)($check['remediation'] ?? ''));
            if (!empty($check['docs_url'])) {
                echo ' <a href="' . esc_url((string)$check['docs_url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Read documentation', 'ggl-suite') . '</a>';
            }
            echo '</li>';
        }
        echo '</ul></div>';
    }

    private function render_new_ticket(array $config): void {
        $diagnostics = Support_Diagnostics::build($this->settings, $this->edition);
        $accept = $this->attachment_accept($config);
        echo '<div class="pbggl-support__section">';
        echo '<h3>' . esc_html__('Create a support ticket', 'ggl-suite') . '</h3>';
        $this->open_action_form('pbggl_support_create_ticket', 'pbggl_support_create_ticket', true);
        echo '<input type="hidden" name="client_request_id" value="' . esc_attr($this->pending_request_id()) . '" />';
        echo '<input type="hidden" name="diagnostics_hash" value="' . esc_attr(Support_Diagnostics::hash($diagnostics)) . '" />';
        echo '<p><label for="pbggl-support-subject">' . esc_html__('Subject', 'ggl-suite') . '</label><br />';
        echo '<input id="pbggl-support-subject" class="large-text" type="text" name="subject" minlength="5" maxlength="200" required /></p>';
        echo '<p><label for="pbggl-support-description">' . esc_html__('Description', 'ggl-suite') . '</label><br />';
        echo '<textarea id="pbggl-support-description" class="large-text" name="description" rows="8" minlength="20" maxlength="30000" required></textarea></p>';
        $this->render_attachment_field($accept);
        echo '<details class="pbggl-support__diagnostics"><summary>' . esc_html__('Review optional diagnostic report', 'ggl-suite') . '</summary>';
        echo '<p>' . esc_html__('This report contains environment versions, active plugin names, and non-secret GGL Suite configuration states. It excludes tokens, license keys, passwords, ticket content, orders, customers, cookies, and database credentials.', 'ggl-suite') . '</p>';
        echo '<textarea class="large-text code" rows="14" readonly>' . esc_textarea($diagnostics) . '</textarea>';
        echo '<label><input type="checkbox" name="include_diagnostics" value="1" /> ' . esc_html__('I reviewed this report and consent to sending it with this ticket.', 'ggl-suite') . '</label>';
        echo '</details>';
        submit_button(__('Create ticket', 'ggl-suite'), 'primary', 'submit', false);
        echo '</form></div>';
    }

    private function render_ticket_list(): void {
        echo '<div class="pbggl-support__section"><h3>' . esc_html__('My tickets', 'ggl-suite') . '</h3>';
        $tickets = $this->client->list_tickets(1, 20);
        if (is_wp_error($tickets)) {
            $this->render_notice('error', $tickets->get_error_message());
            echo '</div>';
            return;
        }
        $items = !empty($tickets['items']) && is_array($tickets['items']) ? $tickets['items'] : [];
        if (!$items) {
            echo '<p>' . esc_html__('No tickets have been created from this support identity yet.', 'ggl-suite') . '</p></div>';
            return;
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Subject', 'ggl-suite') . '</th><th>' . esc_html__('Status', 'ggl-suite') . '</th><th>' . esc_html__('Updated', 'ggl-suite') . '</th></tr></thead><tbody>';
        foreach ($items as $ticket) {
            $id = sanitize_text_field($ticket['id'] ?? '');
            $url = add_query_arg(['page' => 'pbggl', 'tab' => 'support', 'ticket' => $id], admin_url('admin.php'));
            echo '<tr><td><a href="' . esc_url($url) . '"><strong>' . esc_html($ticket['subject'] ?? __('Untitled ticket', 'ggl-suite')) . '</strong></a></td>';
            echo '<td>' . esc_html($ticket['status'] ?? __('Unknown', 'ggl-suite')) . '</td>';
            echo '<td>' . esc_html($ticket['updated_at'] ?? '') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private function render_conversation(string $ticket_id, array $config): void {
        $back_url = add_query_arg(['page' => 'pbggl', 'tab' => 'support'], admin_url('admin.php'));
        echo '<p><a href="' . esc_url($back_url) . '">&larr; ' . esc_html__('Back to tickets', 'ggl-suite') . '</a></p>';
        $ticket = $this->client->get_ticket($ticket_id);
        $threads = $this->client->get_threads($ticket_id, 1, 100);
        if (is_wp_error($ticket)) {
            $this->render_notice('error', $ticket->get_error_message());
            return;
        }
        echo '<div class="pbggl-support__section"><h3>' . esc_html($ticket['subject'] ?? __('Support ticket', 'ggl-suite')) . '</h3>';
        echo '<p><strong>' . esc_html__('Status:', 'ggl-suite') . '</strong> ' . esc_html($ticket['status'] ?? __('Unknown', 'ggl-suite')) . '</p>';
        if (is_wp_error($threads)) {
            $this->render_notice('error', $threads->get_error_message());
        } else {
            $items = !empty($threads['items']) && is_array($threads['items']) ? $threads['items'] : [];
            foreach ($items as $thread) {
                echo '<article class="pbggl-support__message">';
                echo '<header><strong>' . esc_html($thread['author'] ?? __('Support conversation', 'ggl-suite')) . '</strong>';
                if (!empty($thread['created_at'])) {
                    echo '<span>' . esc_html($thread['created_at']) . '</span>';
                }
                echo '</header><div>' . wp_kses((string)($thread['body_html'] ?? ''), $this->allowed_message_html()) . '</div></article>';
            }
            if (!$items) {
                echo '<p>' . esc_html__('No public conversation messages are available yet.', 'ggl-suite') . '</p>';
            }
        }
        echo '</div>';

        echo '<div class="pbggl-support__section"><h3>' . esc_html__('Add reply', 'ggl-suite') . '</h3>';
        $this->open_action_form('pbggl_support_reply', 'pbggl_support_reply', true);
        echo '<input type="hidden" name="ticket_id" value="' . esc_attr($ticket_id) . '" />';
        echo '<p><label for="pbggl-support-reply">' . esc_html__('Reply', 'ggl-suite') . '</label><br />';
        echo '<textarea id="pbggl-support-reply" class="large-text" name="body" rows="7" minlength="2" maxlength="30000" required></textarea></p>';
        $this->render_attachment_field($this->attachment_accept($config));
        submit_button(__('Send reply', 'ggl-suite'), 'primary', 'submit', false);
        echo '</form></div>';
    }

    private function render_attachment_field(string $accept): void {
        echo '<p><label for="pbggl-support-attachments">' . esc_html__('Attachments', 'ggl-suite') . '</label><br />';
        echo '<input id="pbggl-support-attachments" type="file" name="attachments[]" multiple accept="' . esc_attr($accept) . '" /></p>';
        echo '<p class="description">' . esc_html__('Up to five screenshots or diagnostic files. Attachments are uploaded only when you submit this form.', 'ggl-suite') . '</p>';
    }

    /**
     * @return array|\WP_Error
     */
    private function upload_attachments() {
        if (empty($_FILES['attachments']) || empty($_FILES['attachments']['name'])) {
            return [];
        }
        $input = $_FILES['attachments'];
        $names = is_array($input['name']) ? $input['name'] : [$input['name']];
        if (count(array_filter($names)) > 5) {
            return new \WP_Error('pluginbros_support_too_many_attachments', __('A maximum of five attachments may be submitted at once.', 'ggl-suite'));
        }

        $ids = [];
        foreach ($names as $index => $name) {
            $error = is_array($input['error']) ? (int)$input['error'][$index] : (int)$input['error'];
            if ($error === UPLOAD_ERR_NO_FILE || $name === '') {
                continue;
            }
            $extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($extension, $this->safe_attachment_extensions(), true)) {
                return new \WP_Error('pluginbros_support_attachment_type', __('This attachment type is not permitted. Use an image, PDF, text, log, JSON, or CSV file.', 'ggl-suite'));
            }
            $file = [
                'name' => $name,
                'type' => is_array($input['type']) ? $input['type'][$index] : $input['type'],
                'tmp_name' => is_array($input['tmp_name']) ? $input['tmp_name'][$index] : $input['tmp_name'],
                'error' => $error,
                'size' => is_array($input['size']) ? $input['size'][$index] : $input['size'],
            ];
            $uploaded = $this->client->upload_attachment($file);
            if (is_wp_error($uploaded)) {
                return $uploaded;
            }
            if (empty($uploaded['id'])) {
                return new \WP_Error('pluginbros_support_attachment_response_invalid', __('The support service returned an invalid attachment reference.', 'ggl-suite'));
            }
            $ids[] = sanitize_text_field($uploaded['id']);
        }
        return $ids;
    }

    private function pending_request_id(): string {
        $user_id = get_current_user_id();
        $request_id = (string)get_user_meta($user_id, 'pbggl_support_pending_request_id', true);
        if (!preg_match('/^[a-f0-9\-]{36}$/i', $request_id)) {
            $request_id = wp_generate_uuid4();
            update_user_meta($user_id, 'pbggl_support_pending_request_id', $request_id);
        }
        return $request_id;
    }

    private function detect_edition(): string {
        return class_exists('\PBGGL\Entitlements') ? Entitlements::plan() : 'free';
    }

    private function attachment_accept(array $config): string {
        $extensions = !empty($config['attachment_extensions']) && is_array($config['attachment_extensions'])
            ? $config['attachment_extensions']
            : $this->safe_attachment_extensions();
        $extensions = array_filter(array_map('sanitize_key', $extensions));
        $extensions = array_values(array_intersect($extensions, $this->safe_attachment_extensions()));
        return implode(',', array_map(static function (string $extension): string {
            return '.' . $extension;
        }, $extensions));
    }

    private function render_policy_links(array $config): void {
        $privacy_url = $this->safe_policy_url((string)($config['privacy_url'] ?? ''), 'https://www.pluginbros.com/privacypolicy/');
        $terms_url = $this->safe_policy_url((string)($config['terms_url'] ?? ''), 'https://www.pluginbros.com/termsandconditions/');
        echo '<p class="description"><a href="' . esc_url($privacy_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Privacy Policy', 'ggl-suite') . '</a> &middot; ';
        echo '<a href="' . esc_url($terms_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Terms and Conditions', 'ggl-suite') . '</a></p>';
    }

    private function render_local_disconnect(): void {
        $this->open_action_form('pbggl_support_revoke', 'pbggl_support_revoke');
        echo '<button type="submit" class="button button-secondary">' . esc_html__('Clear local support credentials', 'ggl-suite') . '</button></form>';
    }

    private function open_action_form(string $action, string $nonce_action, bool $multipart = false): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"' . ($multipart ? ' enctype="multipart/form-data"' : '') . '>';
        echo '<input type="hidden" name="action" value="' . esc_attr($action) . '" />';
        wp_nonce_field($nonce_action, 'pbggl_support_nonce');
    }

    private function guard(string $action): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'ggl-suite'));
        }
        check_admin_referer($action, 'pbggl_support_nonce');
    }

    private function flash(string $type, string $message): void {
        set_transient('pbggl_support_flash_' . get_current_user_id(), [
            'type' => in_array($type, ['success', 'warning', 'error'], true) ? $type : 'error',
            'message' => sanitize_text_field($message),
        ], MINUTE_IN_SECONDS);
    }

    private function render_flash(): void {
        $key = 'pbggl_support_flash_' . get_current_user_id();
        $flash = get_transient($key);
        delete_transient($key);
        if (is_array($flash) && !empty($flash['message'])) {
            $this->render_notice((string)($flash['type'] ?? 'error'), (string)$flash['message']);
        }
    }

    private function render_notice(string $type, string $message): void {
        $class = $type === 'success' ? 'notice-success' : ($type === 'warning' ? 'notice-warning' : 'notice-error');
        echo '<div class="notice ' . esc_attr($class) . ' inline"><p>' . esc_html($message) . '</p></div>';
    }

    private function succeed(string $message): void {
        $this->flash('success', $message);
        $this->redirect();
    }

    private function fail(string $message, string $ticket_id = ''): void {
        $this->flash('error', $message);
        $this->redirect($ticket_id);
    }

    private function redirect(string $ticket_id = ''): void {
        $args = ['page' => 'pbggl', 'tab' => 'support'];
        if ($ticket_id !== '') {
            $args['ticket'] = $ticket_id;
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    private function error_message(\WP_Error $error): string {
        $message = $error->get_error_message();
        $data = $error->get_error_data();
        $retry_after = is_array($data) ? absint($data['retry_after'] ?? 0) : 0;
        if ($retry_after > 0) {
            $message .= ' ' . sprintf(__('Try again in approximately %d seconds.', 'ggl-suite'), $retry_after);
        }
        return $message;
    }

    private function allowed_message_html(): array {
        return [
            'p' => [],
            'br' => [],
            'strong' => [],
            'b' => [],
            'em' => [],
            'i' => [],
            'ul' => [],
            'ol' => [],
            'li' => [],
            'code' => [],
            'pre' => [],
            'blockquote' => [],
        ];
    }

    private function safe_attachment_extensions(): array {
        return ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'txt', 'log', 'json', 'csv'];
    }

    private function safe_policy_url(string $candidate, string $fallback): string {
        $parts = wp_parse_url($candidate);
        if (
            is_array($parts) &&
            strtolower((string)($parts['scheme'] ?? '')) === 'https' &&
            strtolower((string)($parts['host'] ?? '')) === self::API_HOST &&
            empty($parts['user']) &&
            empty($parts['pass'])
        ) {
            return $candidate;
        }
        return $fallback;
    }
}
