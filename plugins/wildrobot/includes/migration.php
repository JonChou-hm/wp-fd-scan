<?php

/**
 * Migration from the legacy `wildrobot-logistra` plugin.
 *
 * When this plugin is active on a site that ALSO has wildrobot-logistra
 * installed and authenticated, we offer a one-click "Import account"
 * flow. The import:
 *
 *   1. Reads the legacy JWT and backend URL from wp_options
 *      (wildrobot_logistra_backend_token / _url).
 *   2. POSTs them to the new backend's /api/billing/claim, which fetches
 *      /auth/me + /billing/subscription on the legacy backend (read-only)
 *      and links the Stripe customer + subscription to a fresh new-plugin
 *      user. See backend/src/routes/billing/claim.ts for the contract.
 *   3. Saves the returned api_key into wildrobot_options.
 *   4. Pre-fills Profrakt credentials from legacy_meta when the legacy
 *      provider was already PROFRAKT (LOGISTRA users need to re-credential
 *      because the new plugin only speaks Profrakt).
 *   5. Deactivates the legacy plugin so dual-running doesn't cause
 *      double-sends. We never DELETE the legacy plugin — customer can
 *      roll back if needed.
 *
 * The notice auto-hides as soon as a new-plugin api_key is configured,
 * so the happy path is "click → done → notice disappears." It is only
 * offered on the dashboard, the Plugins screen, WooCommerce screens and
 * the plugin page. A "Not now" dismiss link hides it everywhere except the
 * plugin page, which keeps offering the import until the plugin is
 * connected.
 *
 * @package Wildrobot
 */

if (!defined("ABSPATH")) {
    exit;
}

class Wildrobot_Migration
{
    /**
     * Slug of the legacy plugin used for deactivation. Folder/main-file
     * pair — matches what's at /wp-content/plugins/wildrobot-logistra/.
     */
    const LEGACY_PLUGIN_FILE = "wildrobot-logistra/logistra-robots.php";

    /** WP option keys the legacy plugin uses (read-only access). */
    const LEGACY_TOKEN_OPTION = "wildrobot_logistra_backend_token";
    const LEGACY_URL_OPTION = "wildrobot_logistra_backend_url";

    /** Our own option flag for "user dismissed the notice". */
    const DISMISSED_OPTION_KEY = "migration_notice_dismissed";

    /* ─── REST routes ────────────────────────────────────────────────── */

    public function register_routes()
    {
        register_rest_route("wildrobot/v1", "/migration/import", [
            "methods" => "POST",
            "callback" => [$this, "rest_import"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);

        register_rest_route("wildrobot/v1", "/migration/dismiss", [
            "methods" => "POST",
            "callback" => [$this, "rest_dismiss"],
            "permission_callback" => [$this, "check_admin_permission"],
        ]);
    }

    public function check_admin_permission()
    {
        return current_user_can("manage_woocommerce");
    }

    /* ─── REST handlers ──────────────────────────────────────────────── */

    public function rest_import($request)
    {
        $logger = wc_get_logger();

        $legacy_token = trim((string) get_option(self::LEGACY_TOKEN_OPTION, ""));
        $legacy_url = trim((string) get_option(self::LEGACY_URL_OPTION, ""));

        if ($legacy_token === "" || $legacy_url === "") {
            return new WP_REST_Response(
                ["error" => "no_legacy_token", "message" => __("No legacy WildRobot login found on this site.", "wildrobot")],
                400,
            );
        }

        // Forward to the new backend's claim endpoint — server-side, so
        // the legacy JWT never reaches the browser.
        $response = wp_remote_post(
            trailingslashit(wildrobot_get_backend_url()) . "api/billing/claim",
            [
                "headers" => [
                    "Content-Type" => "application/json",
                    "Accept" => "application/json",
                ],
                "body" => wp_json_encode([
                    "legacy_token" => $legacy_token,
                    "legacy_backend_url" => $legacy_url,
                    "site_url" => home_url(),
                ]),
                "timeout" => 30,
            ],
        );

        if (is_wp_error($response)) {
            $logger->error("Migration claim transport error", [
                "source" => "wildrobot-api",
                "error" => $response->get_error_message(),
            ]);
            return new WP_REST_Response(
                ["error" => "backend_unreachable", "message" => __("Could not reach the WildRobot backend. Try again in a moment.", "wildrobot")],
                502,
            );
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($code === 401 && ($data["error"] ?? "") === "legacy_token_expired") {
            return new WP_REST_Response(
                [
                    "error" => "legacy_token_expired",
                    "message" => __("Your WildRobot login has expired. Open the WildRobot Logistra plugin, log in again, then come back here.", "wildrobot"),
                ],
                401,
            );
        }

        if ($code !== 200 || empty($data["api_key"])) {
            $logger->error("Migration claim non-200", [
                "source" => "wildrobot-api",
                "code" => $code,
                "body" => $body,
            ]);
            return new WP_REST_Response(
                [
                    "error" => $data["error"] ?? "claim_failed",
                    "message" => __("Could not import your account. Please contact support.", "wildrobot"),
                ],
                $code >= 400 ? $code : 502,
            );
        }

        // ── Success path ────────────────────────────────────────────────

        $updates = ["api_key" => $data["api_key"]];

        // Pre-fill Profrakt creds when the legacy plugin was already on
        // PROFRAKT. LOGISTRA users get a different alert below — they
        // need to re-credential because the new plugin only speaks
        // Profrakt.
        $legacy_meta = $data["legacy_meta"] ?? [];
        $provider = $legacy_meta["cargonizer_provider"] ?? null;

        if ($provider === "PROFRAKT") {
            if (!empty($legacy_meta["cargonizer_apikey"])) {
                $updates["profrakt_api_key"] = $legacy_meta["cargonizer_apikey"];
            }
            if (!empty($legacy_meta["cargonizer_sender_id"])) {
                // Legacy stores it as int; new plugin stores as string for
                // consistency with REST payloads.
                $updates["profrakt_managership_id"] = (string) $legacy_meta["cargonizer_sender_id"];
            }
        }

        wildrobot_update_options($updates);

        // Best-effort: deactivate the legacy plugin so we don't
        // dual-handle the same shipping methods.
        $deactivated = $this->deactivate_legacy_plugin();

        $logger->info("Migration claim succeeded", [
            "source" => "wildrobot-api",
            "provider" => $provider,
            "deactivated_legacy" => $deactivated,
            "had_subscription" => !empty($data["subscription"]),
        ]);

        return new WP_REST_Response([
            "success" => true,
            "subscription" => $data["subscription"] ?? null,
            "provider" => $provider,
            "deactivated_legacy" => $deactivated,
            "needs_profrakt_setup" => $provider !== "PROFRAKT",
            "redirect_url" => admin_url("admin.php?page=wildrobot#billing"),
        ], 200);
    }

    public function rest_dismiss($request)
    {
        wildrobot_update_option(self::DISMISSED_OPTION_KEY, true);
        return new WP_REST_Response(["success" => true], 200);
    }

    /* ─── Admin notice ───────────────────────────────────────────────── */

    /**
     * True on the plugin's own settings page (WooCommerce > WildRobot).
     */
    private function is_plugin_page(): bool
    {
        if (!function_exists("get_current_screen")) {
            return false;
        }
        $screen = get_current_screen();
        return $screen && strpos((string) $screen->id, "wildrobot") !== false;
    }

    /**
     * Screens where the offer is shown before it is dismissed: the
     * dashboard, the Plugins screen (where the merchant lands right after
     * activating), WooCommerce screens and the plugin page. Never on
     * unrelated admin pages such as Posts or Users.
     */
    private function is_offer_screen(): bool
    {
        if (!function_exists("get_current_screen")) {
            return false;
        }
        $screen = get_current_screen();
        if (!$screen) {
            return false;
        }
        return $screen->id === "plugins" ||
            Wildrobot_Backend_Status::is_merchant_screen();
    }

    /**
     * Whether the legacy plugin left a login we can import and the new
     * plugin is not connected yet.
     */
    private function has_legacy_login(): bool
    {
        if (wildrobot_has_api_key()) {
            // New plugin already configured — nothing to migrate.
            return false;
        }
        $token = trim((string) get_option(self::LEGACY_TOKEN_OPTION, ""));
        $url = trim((string) get_option(self::LEGACY_URL_OPTION, ""));
        return $token !== "" && $url !== "";
    }

    /**
     * Decide whether to show the migration notice to the current admin.
     *
     * "Not now" hides the notice from every screen except the plugin's own
     * page, so the merchant always has a way back to the import while the
     * plugin is not connected.
     */
    private function should_show_notice(): bool
    {
        if (!current_user_can("manage_woocommerce")) {
            return false;
        }
        if (!$this->has_legacy_login()) {
            return false;
        }
        if ($this->is_plugin_page()) {
            return true;
        }
        if (wildrobot_get_option(self::DISMISSED_OPTION_KEY, false)) {
            return false;
        }
        return $this->is_offer_screen();
    }

    /** Hooked on `admin_notices`. */
    public function render_notice()
    {
        if (!$this->should_show_notice()) {
            return;
        }

        $rest_base = esc_url_raw(rest_url("wildrobot/v1"));
        $nonce = wp_create_nonce("wp_rest");
        $admin_page_url = admin_url("admin.php?page=wildrobot");
        $on_plugin_page = $this->is_plugin_page();
        $dismissed = (bool) wildrobot_get_option(self::DISMISSED_OPTION_KEY, false);
        // Once dismissed, the notice only lives on the plugin page and
        // there is nothing left to dismiss.
        $show_dismiss = !($on_plugin_page && $dismissed);

        // Strings up here so they translate cleanly.
        $title = __("Import your existing WildRobot account", "wildrobot");
        $body_text = __(
            "We found a WildRobot login from the Logistra plugin on this site. Import it to keep your subscription, the days left of your free trial and your saved settings. You will not be charged again and your shipping continues without interruption.",
            "wildrobot",
        );
        $btn_label = __("Import account", "wildrobot");
        $dismiss_label = __("Not now", "wildrobot");
        $dismiss_hint = sprintf(
            /* translators: %s: link to the WildRobot settings page */
            __("\"Not now\" hides this message. You can still import your account from the %s until WildRobot is connected.", "wildrobot"),
            '<a href="' . esc_url($admin_page_url) . '">' . esc_html__("WildRobot page", "wildrobot") . "</a>",
        );
        // Raw (unescaped) translations for the inline script, embedded via
        // wp_json_encode — JSON encoding handles all the escaping the
        // browser cares about. Don't pre-html-escape: textContent would
        // display the entities literally.
        $js_strings = [
            "importing" => __("Importing…", "wildrobot"),
            "imported" => __("Account imported. Opening your billing details…", "wildrobot"),
            "importedNeedsCarrier" => __("Account imported. Add your Profrakt API key on the Shipping Carriers tab to start shipping.", "wildrobot"),
            "failed" => __("Could not import your account. Please contact support.", "wildrobot"),
            "network" => __("Could not reach your site. Check your connection and try again.", "wildrobot"),
        ];

        // Inline script: small enough that wp_enqueue_script feels like
        // overkill. Reads two endpoints + the nonce from data attributes.
        ?>
        <div
            class="notice notice-info wildrobot-migration-notice"
            data-rest-base="<?php echo esc_attr($rest_base); ?>"
            data-nonce="<?php echo esc_attr($nonce); ?>"
            data-admin-page="<?php echo esc_attr($admin_page_url); ?>"
            style="padding-bottom: 12px;"
        >
            <h3 style="margin-bottom: 4px;"><?php echo esc_html($title); ?></h3>
            <p style="margin-top: 0;"><?php echo esc_html($body_text); ?></p>
            <p>
                <button type="button" class="button button-primary wildrobot-migration-import">
                    <?php echo esc_html($btn_label); ?>
                </button>
                <?php if ($show_dismiss): ?>
                    <button type="button" class="button-link wildrobot-migration-dismiss" style="margin-left: 12px;">
                        <?php echo esc_html($dismiss_label); ?>
                    </button>
                <?php endif; ?>
                <span class="wildrobot-migration-status" style="margin-left: 12px;" role="status"></span>
            </p>
            <?php if ($show_dismiss && !$on_plugin_page): ?>
                <p class="description"><?php echo wp_kses($dismiss_hint, ["a" => ["href" => []]]); ?></p>
            <?php endif; ?>
        </div>
        <script>
        (function () {
            var notice = document.querySelector('.wildrobot-migration-notice');
            if (!notice) return;
            var importBtn = notice.querySelector('.wildrobot-migration-import');
            var dismissBtn = notice.querySelector('.wildrobot-migration-dismiss');
            var statusEl = notice.querySelector('.wildrobot-migration-status');
            var restBase = notice.dataset.restBase;
            var nonce = notice.dataset.nonce;
            var adminPage = notice.dataset.adminPage;
            var strings = <?php echo wp_json_encode($js_strings); ?>;

            function setBusy(busy) {
                importBtn.disabled = busy;
                if (dismissBtn) dismissBtn.disabled = busy;
                statusEl.textContent = busy ? strings.importing : '';
            }

            importBtn.addEventListener('click', function () {
                setBusy(true);
                fetch(restBase + '/migration/import', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': nonce
                    }
                })
                    .then(function (res) {
                        return res.json().then(function (body) {
                            return { ok: res.ok, status: res.status, body: body };
                        });
                    })
                    .then(function (out) {
                        if (out.ok && out.body.success) {
                            statusEl.style.color = '#1a7f37';
                            statusEl.textContent = '✓ ' + (out.body.needs_profrakt_setup
                                ? strings.importedNeedsCarrier
                                : strings.imported);
                            // Land them on the Billing tab — they'll see
                            // their subscription state immediately.
                            window.setTimeout(function () {
                                window.location.assign(out.body.redirect_url || adminPage);
                            }, out.body.needs_profrakt_setup ? 2500 : 700);
                        } else {
                            setBusy(false);
                            statusEl.style.color = '#b32d2e';
                            statusEl.textContent = (out.body && out.body.message) || strings.failed;
                        }
                    })
                    .catch(function () {
                        setBusy(false);
                        statusEl.style.color = '#b32d2e';
                        statusEl.textContent = strings.network;
                    });
            });

            if (!dismissBtn) return;
            dismissBtn.addEventListener('click', function () {
                setBusy(true);
                fetch(restBase + '/migration/dismiss', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': nonce
                    }
                }).finally(function () {
                    notice.style.display = 'none';
                });
            });
        })();
        </script>
        <?php
    }

    /* ─── Helpers ────────────────────────────────────────────────────── */

    /**
     * Deactivate the legacy plugin if it's currently active. Best-effort:
     * returns true if we deactivated, false otherwise (already inactive,
     * not installed, or function unavailable).
     */
    private function deactivate_legacy_plugin(): bool
    {
        if (!function_exists("deactivate_plugins")) {
            require_once ABSPATH . "wp-admin/includes/plugin.php";
        }
        if (!function_exists("is_plugin_active")) {
            return false;
        }
        if (!is_plugin_active(self::LEGACY_PLUGIN_FILE)) {
            return false;
        }
        deactivate_plugins(self::LEGACY_PLUGIN_FILE, true /* silent */);
        return true;
    }
}
