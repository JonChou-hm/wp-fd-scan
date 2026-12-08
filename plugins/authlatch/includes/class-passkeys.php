<?php
/**
 * Passkey WebAuthn REST endpoints and profile UI.
 */

declare(strict_types=1);

namespace MagicLogin;

if (! defined('ABSPATH')) {
    exit;
}

final class Passkeys
{
    private const CHALLENGE_PREFIX = 'magic_login_passkey_challenge_';
    private const USER_HANDLE_META = '_magic_login_passkey_user_handle';

    public function __construct(private Session_Guard $sessions)
    {
    }

    public function hooks(): void
    {
        add_action('rest_api_init', [$this, 'routes']);
        add_action('show_user_profile', [$this, 'render_profile']);
        add_action('edit_user_profile', [$this, 'render_profile']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_profile_assets']);
    }

    public function routes(): void
    {
        register_rest_route('authlatch/v1', '/passkeys/register/options', [
            'methods' => 'POST',
            'callback' => [$this, 'register_options'],
            'permission_callback' => [$this, 'can_register'],
        ]);

        register_rest_route('authlatch/v1', '/passkeys/register/verify', [
            'methods' => 'POST',
            'callback' => [$this, 'register_verify'],
            'permission_callback' => [$this, 'can_register'],
        ]);

        register_rest_route('authlatch/v1', '/passkeys/login/options', [
            'methods' => 'POST',
            'callback' => [$this, 'login_options'],
            'permission_callback' => [$this, 'can_public_login'],
        ]);

        register_rest_route('authlatch/v1', '/passkeys/login/verify', [
            'methods' => 'POST',
            'callback' => [$this, 'login_verify'],
            'permission_callback' => [$this, 'can_public_login'],
        ]);

        register_rest_route('authlatch/v1', '/passkeys/revoke', [
            'methods' => 'POST',
            'callback' => [$this, 'revoke'],
            'permission_callback' => static fn (): bool => is_user_logged_in(),
        ]);
    }

    public function can_register(): bool
    {
        if (! is_user_logged_in() || ! option_bool('enable_passkeys') || ! passkey_library_available()) {
            return false;
        }

        $user = wp_get_current_user();
        return $user instanceof \WP_User && user_can_use_passkeys($user);
    }

    public function can_public_login(\WP_REST_Request $request): bool|\WP_Error
    {
        if (! option_bool('enable_passkeys') || ! passkey_library_available()) {
            return new \WP_Error('authlatch_passkey_disabled', __('Passkey login is disabled.', 'authlatch'), ['status' => 403]);
        }

        $nonce = sanitize_text_field((string) $request->get_header('X-WP-Nonce'));
        if (! wp_verify_nonce($nonce, 'wp_rest')) {
            return new \WP_Error('authlatch_rest_nonce', __('Invalid request.', 'authlatch'), ['status' => 403]);
        }

        if (! $this->is_same_site_request()) {
            return new \WP_Error('authlatch_rest_origin', __('Invalid request origin.', 'authlatch'), ['status' => 403]);
        }

        return true;
    }

    public function register_options(\WP_REST_Request $request)
    {
        $user = wp_get_current_user();
        if (! $user instanceof \WP_User) {
            return new \WP_Error('magic_login_passkey_auth', __('Authentication required.', 'authlatch'), ['status' => 401]);
        }

        if (! $this->below_passkey_limit((int) $user->ID)) {
            return new \WP_Error('magic_login_passkey_limit', __('Passkey limit reached.', 'authlatch'), ['status' => 403]);
        }

        try {
            $webauthn = $this->webauthn();
            $handle = $this->user_handle((int) $user->ID);
            $options = options();
            $exclude = $this->credential_ids_for_user((int) $user->ID);
            $args = $webauthn->getCreateArgs(
                $handle,
                $user->user_login,
                $user->display_name ?: $user->user_login,
                120,
                (string) $options['passkey_resident_key'],
                (string) $options['passkey_user_verification'],
                null,
                $exclude
            );

            $challenge_id = $this->store_challenge('register', $webauthn->getChallenge()->getBinaryString(), [
                'user_id' => (int) $user->ID,
                'user_handle' => b64url_encode($handle),
            ]);

            return [
                'success' => true,
                'challengeId' => $challenge_id,
                'options' => $args,
            ];
        } catch (\Throwable $e) {
            audit('passkey_register_options_failed', (int) $user->ID, ['error' => $e->getMessage()]);
            return new \WP_Error('magic_login_passkey_options_failed', __('Could not start passkey registration.', 'authlatch'), ['status' => 500]);
        }
    }

    public function register_verify(\WP_REST_Request $request)
    {
        $params = (array) $request->get_json_params();
        $challenge_id = sanitize_key((string) ($params['challengeId'] ?? ''));
        $challenge = $this->load_challenge($challenge_id, 'register');
        $user_id = get_current_user_id();

        if (empty($challenge) || (int) ($challenge['user_id'] ?? 0) !== $user_id) {
            return new \WP_Error('magic_login_passkey_challenge', __('Passkey challenge expired.', 'authlatch'), ['status' => 400]);
        }

        if (! $this->below_passkey_limit($user_id)) {
            return new \WP_Error('magic_login_passkey_limit', __('Passkey limit reached.', 'authlatch'), ['status' => 403]);
        }

        $client_data = base64_decode_strict($params['clientDataJSON'] ?? null);
        $attestation = base64_decode_strict($params['attestationObject'] ?? null);
        if ($client_data === '' || $attestation === '') {
            return new \WP_Error('magic_login_passkey_payload', __('Invalid passkey response.', 'authlatch'), ['status' => 400]);
        }

        try {
            $options = options();
            $webauthn = $this->webauthn();
            $data = $webauthn->processCreate(
                $client_data,
                $attestation,
                base64_decode((string) $challenge['challenge'], true),
                (string) $options['passkey_user_verification'] === 'required',
                true,
                false,
                false
            );

            $credential_id = (string) $data->credentialId;
            $hash = hmac($credential_id);
            if ($this->credential_exists($hash)) {
                return new \WP_Error('magic_login_passkey_duplicate', __('This passkey is already registered.', 'authlatch'), ['status' => 409]);
            }

            $this->insert_passkey($user_id, $hash, $credential_id, $data, $params, (string) $challenge['user_handle']);
            delete_transient(self::CHALLENGE_PREFIX . $challenge_id);
            audit('passkey_registered', $user_id);

            return ['success' => true];
        } catch (\Throwable $e) {
            audit('passkey_register_failed', $user_id, ['error' => $e->getMessage()]);
            return new \WP_Error('magic_login_passkey_register_failed', __('Passkey registration failed.', 'authlatch'), ['status' => 400]);
        }
    }

    public function login_options(\WP_REST_Request $request)
    {
        if (! option_bool('enable_passkeys') || ! passkey_library_available()) {
            return new \WP_Error('magic_login_passkey_disabled', __('Passkey login is disabled.', 'authlatch'), ['status' => 403]);
        }

        if (! rate_limit('passkey-login-options|' . current_ip(), 20, 10 * MINUTE_IN_SECONDS)) {
            return new \WP_Error('magic_login_rate_limited', __('Too many passkey attempts.', 'authlatch'), ['status' => 429]);
        }

        try {
            $options = options();
            $webauthn = $this->webauthn();
            $args = $webauthn->getGetArgs([], 120, true, true, true, true, true, (string) $options['passkey_user_verification']);
            $challenge_id = $this->store_challenge('login', $webauthn->getChallenge()->getBinaryString(), []);

            return [
                'success' => true,
                'challengeId' => $challenge_id,
                'options' => $args,
            ];
        } catch (\Throwable $e) {
            audit('passkey_login_options_failed', 0, ['error' => $e->getMessage()]);
            return new \WP_Error('magic_login_passkey_options_failed', __('Could not start passkey login.', 'authlatch'), ['status' => 500]);
        }
    }

    public function login_verify(\WP_REST_Request $request)
    {
        if (! rate_limit('passkey-login-verify|' . current_ip(), 30, 10 * MINUTE_IN_SECONDS)) {
            return new \WP_Error('magic_login_rate_limited', __('Too many passkey attempts.', 'authlatch'), ['status' => 429]);
        }

        $params = (array) $request->get_json_params();
        $challenge_id = sanitize_key((string) ($params['challengeId'] ?? ''));
        $challenge = $this->load_challenge($challenge_id, 'login');
        if (empty($challenge)) {
            return new \WP_Error('magic_login_passkey_challenge', __('Passkey challenge expired.', 'authlatch'), ['status' => 400]);
        }

        $credential_id = base64_decode_strict($params['id'] ?? null);
        $user_handle = base64_decode_strict($params['userHandle'] ?? null);
        $client_data = base64_decode_strict($params['clientDataJSON'] ?? null);
        $authenticator_data = base64_decode_strict($params['authenticatorData'] ?? null);
        $signature = base64_decode_strict($params['signature'] ?? null);

        if ($credential_id === '' || $user_handle === '' || $client_data === '' || $authenticator_data === '' || $signature === '') {
            return new \WP_Error('magic_login_passkey_payload', __('Invalid passkey response.', 'authlatch'), ['status' => 400]);
        }

        $passkey = $this->passkey_by_credential_hash(hmac($credential_id));
        if (! $passkey) {
            audit('passkey_unknown_credential');
            return new \WP_Error('magic_login_passkey_unknown', __('Passkey not recognized.', 'authlatch'), ['status' => 401]);
        }

        if (! hash_equals(b64url_decode((string) $passkey->user_handle), $user_handle)) {
            audit('passkey_user_handle_mismatch', (int) $passkey->user_id);
            return new \WP_Error('magic_login_passkey_unknown', __('Passkey not recognized.', 'authlatch'), ['status' => 401]);
        }

        $user = get_user_by('id', (int) $passkey->user_id);
        if (! $user instanceof \WP_User || ! user_can_use_passkeys($user)) {
            return new \WP_Error('magic_login_passkey_forbidden', __('Passkey login is not allowed for this account.', 'authlatch'), ['status' => 403]);
        }

        try {
            $options = options();
            $webauthn = $this->webauthn();
            $webauthn->processGet(
                $client_data,
                $authenticator_data,
                $signature,
                (string) $passkey->credential_public_key,
                base64_decode((string) $challenge['challenge'], true),
                (int) $passkey->signature_counter,
                (string) $options['passkey_user_verification'] === 'required',
                true
            );

            $this->mark_passkey_used((int) $passkey->id, $webauthn->getSignatureCounter());
            delete_transient(self::CHALLENGE_PREFIX . $challenge_id);

            $logged_in = $this->sessions->login_user((int) $passkey->user_id, false, []);
            if (is_wp_error($logged_in)) {
                return $logged_in;
            }

            audit('passkey_login_success', (int) $passkey->user_id);
            return [
                'success' => true,
                'redirect' => admin_url(),
            ];
        } catch (\Throwable $e) {
            audit('passkey_login_failed', (int) $passkey->user_id, ['error' => $e->getMessage()]);
            return new \WP_Error('magic_login_passkey_failed', __('Passkey login failed.', 'authlatch'), ['status' => 401]);
        }
    }

    public function revoke(\WP_REST_Request $request)
    {
        $id = absint($request->get_param('id'));
        if ($id <= 0) {
            return new \WP_Error('magic_login_passkey_id', __('Invalid passkey.', 'authlatch'), ['status' => 400]);
        }

        global $wpdb;
        $passkeys_table = table('passkeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom passkeys table lookup.
        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE id = %d AND revoked_at IS NULL LIMIT 1', $passkeys_table, $id)
        );

        if (! $row) {
            return new \WP_Error('magic_login_passkey_missing', __('Passkey not found.', 'authlatch'), ['status' => 404]);
        }

        if ((int) $row->user_id !== get_current_user_id() && ! current_user_can(CAPABILITY)) {
            return new \WP_Error('magic_login_passkey_forbidden', __('You cannot revoke this passkey.', 'authlatch'), ['status' => 403]);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AuthLatch revokes a row in its custom passkeys table.
        $wpdb->update($passkeys_table, ['revoked_at' => db_datetime()], ['id' => $id], ['%s'], ['%d']);
        audit('passkey_revoked', (int) $row->user_id, ['passkey_id' => $id]);

        return ['success' => true];
    }

    public function render_profile(\WP_User $user): void
    {
        if (! option_bool('enable_passkeys')) {
            return;
        }

        $can_manage_self = get_current_user_id() === (int) $user->ID && user_can_use_passkeys($user);
        $rows = $this->passkeys_for_user((int) $user->ID);
        ?>
        <h2><?php esc_html_e('Passkeys', 'authlatch'); ?></h2>
        <table class="form-table authlatch-login-profile-passkeys" role="presentation">
            <tr>
                <th><?php esc_html_e('Registered passkeys', 'authlatch'); ?></th>
                <td>
                    <?php if (! passkey_library_available()) : ?>
                        <p><?php esc_html_e('Passkey library is missing. Run composer install for this plugin.', 'authlatch'); ?></p>
                    <?php elseif (empty($rows)) : ?>
                        <p><?php esc_html_e('No passkeys registered.', 'authlatch'); ?></p>
                    <?php else : ?>
                        <ul class="authlatch-login-passkey-list">
                            <?php foreach ($rows as $row) : ?>
                                <li>
                                    <span><?php echo esc_html($row->name ?: __('Unnamed passkey', 'authlatch')); ?></span>
                                    <small>
                                        <?php
                                        printf(
                                            /* translators: %s: date. */
                                            esc_html__('Created %s', 'authlatch'),
                                            esc_html(get_date_from_gmt((string) $row->created_at))
                                        );
                                        ?>
                                    </small>
                                    <?php if ($can_manage_self) : ?>
                                        <button type="button" class="button-link-delete" data-authlatch-login-revoke-passkey="<?php echo esc_attr((string) $row->id); ?>">
                                            <?php esc_html_e('Revoke', 'authlatch'); ?>
                                        </button>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if ($can_manage_self && $this->below_passkey_limit((int) $user->ID)) : ?>
                        <div class="authlatch-login-passkey-register">
                            <input type="text" id="authlatch-login-passkey-name" maxlength="80" placeholder="<?php esc_attr_e('Device name', 'authlatch'); ?>">
                            <button type="button" class="button button-secondary" data-authlatch-login-register-passkey>
                                <?php esc_html_e('Add passkey', 'authlatch'); ?>
                            </button>
                            <p class="description" data-authlatch-login-passkey-status aria-live="polite"></p>
                        </div>
                    <?php elseif ($can_manage_self) : ?>
                        <p class="description"><?php esc_html_e('Passkey limit reached.', 'authlatch'); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <?php
    }

    public function render_account_manager(\WP_User $user): void
    {
        ?>
        <section class="authlatch-login-card">
            <h2><?php esc_html_e('Passkeys', 'authlatch'); ?></h2>
            <?php if (! option_bool('enable_passkeys')) : ?>
                <p><?php esc_html_e('Passkeys are disabled for this site.', 'authlatch'); ?></p>
            <?php elseif (! passkey_library_available()) : ?>
                <p><?php esc_html_e('Passkey support is not available. Contact the site administrator.', 'authlatch'); ?></p>
            <?php elseif (! user_can_use_passkeys($user)) : ?>
                <p><?php esc_html_e('Your role is not allowed to use passkeys.', 'authlatch'); ?></p>
            <?php else : ?>
                <?php
                $rows = $this->passkeys_for_user((int) $user->ID);
                if (empty($rows)) :
                    ?>
                    <p><?php esc_html_e('No passkeys registered.', 'authlatch'); ?></p>
                <?php else : ?>
                    <ul class="authlatch-login-passkey-list">
                        <?php foreach ($rows as $row) : ?>
                            <li>
                                <span><?php echo esc_html($row->name ?: __('Unnamed passkey', 'authlatch')); ?></span>
                                <small>
                                    <?php
                                    printf(
                                        /* translators: %s: date. */
                                        esc_html__('Created %s', 'authlatch'),
                                        esc_html(get_date_from_gmt((string) $row->created_at))
                                    );
                                    ?>
                                </small>
                                <button type="button" class="button-link-delete" data-authlatch-login-revoke-passkey="<?php echo esc_attr((string) $row->id); ?>">
                                    <?php esc_html_e('Revoke', 'authlatch'); ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($this->below_passkey_limit((int) $user->ID)) : ?>
                    <div class="authlatch-login-passkey-register">
                        <input type="text" id="authlatch-login-passkey-name" maxlength="80" placeholder="<?php esc_attr_e('Device name', 'authlatch'); ?>">
                        <button type="button" class="button button-secondary" data-authlatch-login-register-passkey>
                            <?php esc_html_e('Add passkey', 'authlatch'); ?>
                        </button>
                        <p class="description" data-authlatch-login-passkey-status aria-live="polite"></p>
                    </div>
                <?php else : ?>
                    <p class="description"><?php esc_html_e('Passkey limit reached.', 'authlatch'); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
    }

    public function enqueue_profile_assets(string $hook): void
    {
        if (! in_array($hook, ['profile.php', 'user-edit.php'], true) || ! option_bool('enable_passkeys') || ! passkey_library_available()) {
            return;
        }

        wp_enqueue_style('authlatch-login-admin', MAGIC_LOGIN_URL . 'assets/css/admin.css', [], MAGIC_LOGIN_VERSION);
        wp_enqueue_script('authlatch-login-passkeys', MAGIC_LOGIN_URL . 'assets/js/passkeys.js', [], MAGIC_LOGIN_VERSION, true);
        wp_localize_script(
            'authlatch-login-passkeys',
            'MagicLoginPasskeys',
            [
                'restUrl' => esc_url_raw(rest_url('authlatch/v1/passkeys')),
                'nonce' => wp_create_nonce('wp_rest'),
                'isLogin' => false,
                'i18n' => [
                    'passkeyFailed' => __('Passkey action failed.', 'authlatch'),
                    'passkeyUnsupported' => __('This browser does not support passkeys.', 'authlatch'),
                    'passkeyAdded' => __('Passkey added.', 'authlatch'),
                    'passkeyRevoked' => __('Passkey revoked.', 'authlatch'),
                ],
            ]
        );
    }

    private function webauthn(): \lbuchs\WebAuthn\WebAuthn
    {
        $rp_id = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        if ($rp_id === '') {
            throw new \RuntimeException('Missing RP ID.');
        }

        $name = (string) (options()['brand_name'] ?: get_bloginfo('name') ?: 'WordPress');
        return new \lbuchs\WebAuthn\WebAuthn($name, $rp_id, ['none'], false);
    }

    private function is_same_site_request(): bool
    {
        $origin = get_http_origin();
        if (is_string($origin) && $origin !== '') {
            return $this->url_matches_site($origin);
        }

        $referer = wp_get_raw_referer();
        if (is_string($referer) && $referer !== '') {
            return $this->url_matches_site($referer);
        }

        return true;
    }

    private function url_matches_site(string $url): bool
    {
        $site_host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
        $target_host = strtolower((string) wp_parse_url(esc_url_raw($url), PHP_URL_HOST));

        return $site_host !== '' && $target_host !== '' && hash_equals($site_host, $target_host);
    }

    private function user_handle(int $user_id): string
    {
        $stored = (string) get_user_meta($user_id, self::USER_HANDLE_META, true);
        $binary = $stored !== '' ? b64url_decode($stored) : '';

        if ($binary === '') {
            $binary = random_bytes(32);
            update_user_meta($user_id, self::USER_HANDLE_META, b64url_encode($binary));
        }

        return $binary;
    }

    private function store_challenge(string $type, string $challenge, array $extra): string
    {
        $id = random_hex(16);
        set_transient(
            self::CHALLENGE_PREFIX . $id,
            array_merge(
                [
                    'type' => $type,
                    'challenge' => base64_encode($challenge),
                    'created_at' => now_ts(),
                    'ip_hash' => ip_hash(),
                ],
                $extra
            ),
            5 * MINUTE_IN_SECONDS
        );

        return $id;
    }

    private function load_challenge(string $id, string $type): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $id)) {
            return [];
        }

        $data = get_transient(self::CHALLENGE_PREFIX . $id);
        if (! is_array($data) || ($data['type'] ?? '') !== $type || empty($data['challenge'])) {
            return [];
        }

        if (! empty($data['ip_hash']) && ! hash_equals((string) $data['ip_hash'], ip_hash())) {
            return [];
        }

        return $data;
    }

    private function credential_ids_for_user(int $user_id): array
    {
        return array_map(
            static fn ($row): string => b64url_decode((string) $row->credential_id),
            $this->passkeys_for_user($user_id)
        );
    }

    private function passkeys_for_user(int $user_id): array
    {
        global $wpdb;
        $passkeys_table = table('passkeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom passkeys table lookup.
        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE user_id = %d AND revoked_at IS NULL ORDER BY created_at DESC',
                $passkeys_table,
                $user_id
            )
        ) ?: [];
    }

    private function passkey_by_credential_hash(string $hash)
    {
        global $wpdb;
        $passkeys_table = table('passkeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom passkeys table lookup.
        return $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE credential_id_hash = %s AND revoked_at IS NULL LIMIT 1',
                $passkeys_table,
                $hash
            )
        );
    }

    private function credential_exists(string $hash): bool
    {
        global $wpdb;
        $passkeys_table = table('passkeys');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom passkeys table lookup.
        return (bool) $wpdb->get_var(
            $wpdb->prepare('SELECT id FROM %i WHERE credential_id_hash = %s LIMIT 1', $passkeys_table, $hash)
        );
    }

    private function below_passkey_limit(int $user_id): bool
    {
        global $wpdb;
        $passkeys_table = table('passkeys');
        $max = (int) options()['max_passkeys_per_user'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom passkeys table lookup.
        $count = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d AND revoked_at IS NULL', $passkeys_table, $user_id)
        );

        return $count < $max;
    }

    private function insert_passkey(int $user_id, string $hash, string $credential_id, object $data, array $params, string $user_handle): void
    {
        global $wpdb;

        $passkeys_table = db_table('passkeys');
        $name = sanitize_text_field((string) ($params['name'] ?? ''));
        $transports = isset($params['transports']) && is_array($params['transports']) ? array_map('sanitize_key', $params['transports']) : [];
        $aaguid = is_string($data->AAGUID ?? null) ? bin2hex((string) $data->AAGUID) : '';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- AuthLatch stores passkeys in a custom table.
        $wpdb->insert(
            $passkeys_table,
            [
                'user_id' => $user_id,
                'credential_id_hash' => $hash,
                'credential_id' => b64url_encode($credential_id),
                'credential_public_key' => (string) $data->credentialPublicKey,
                'user_handle' => $user_handle,
                'name' => $name ?: __('Passkey', 'authlatch'),
                'transports' => wp_json_encode($transports),
                'attestation_format' => sanitize_key((string) ($data->attestationFormat ?? '')),
                'aaguid' => $aaguid,
                'signature_counter' => max(0, (int) ($data->signatureCounter ?? 0)),
                'is_backup_eligible' => empty($data->isBackupEligible) ? 0 : 1,
                'is_backed_up' => empty($data->isBackedUp) ? 0 : 1,
                'created_at' => db_datetime(),
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s']
        );
    }

    private function mark_passkey_used(int $id, ?int $counter): void
    {
        global $wpdb;

        $passkeys_table = db_table('passkeys');
        $data = ['last_used_at' => db_datetime()];
        $formats = ['%s'];

        if ($counter !== null) {
            $data['signature_counter'] = max(0, $counter);
            $formats[] = '%d';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AuthLatch updates passkey usage in its custom table.
        $wpdb->update($passkeys_table, $data, ['id' => $id], $formats, ['%d']);
    }
}
