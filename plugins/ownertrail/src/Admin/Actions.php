<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Plugin;
use OwnerTrail\Storage\Schema;

final class Actions
{
    const CAPABILITY_READ = 'activate_plugins';
    const CAPABILITY_WRITE = 'manage_options';

    const ACTION_ACKNOWLEDGE = 'ownertrail_acknowledge';
    const ACTION_MUTE = 'ownertrail_mute';
    const ACTION_SCAN_NOW = 'ownertrail_scan_now';
    const ACTION_RESET = 'ownertrail_reset';
    const ACTION_SAVE_SETTINGS = 'ownertrail_save_settings';
    const ACTION_ENABLE_ALERTS = 'ownertrail_enable_alerts';
    const ACTION_DISMISS_FIRST_RUN = 'ownertrail_dismiss_first_run';
    const ACTION_CHECK_CODE_NOW = 'ownertrail_check_code_now';
    const ACTION_MARK_EXPECTED = 'ownertrail_mark_expected';
    const ACTION_LOCK_FULL = 'ownertrail_code_lock_full';
    const ACTION_LOCK_EDITORS = 'ownertrail_code_lock_editors';
    const ACTION_UNLOCK = 'ownertrail_code_unlock';
    const ACTION_RELOCK = 'ownertrail_code_relock';
    const ACTION_ADD_OWNER = 'ownertrail_add_owner';
    const ACTION_REMOVE_OWNER = 'ownertrail_remove_owner';
    const ACTION_TEST_SEARCH_VIEW = 'ownertrail_test_search_view';
    const ACTION_VERIFY_ZIP = 'ownertrail_verify_zip';
    const ACTION_ACK_BULK = 'ownertrail_acknowledge_bulk';

    /** @var Plugin */
    private $plugin;

    private function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public static function register(Plugin $plugin): void
    {
        $actions = new self($plugin);

        add_action('admin_post_' . self::ACTION_ACKNOWLEDGE, array($actions, 'handleAcknowledge'));
        add_action('admin_post_' . self::ACTION_MUTE, array($actions, 'handleMute'));
        add_action('admin_post_' . self::ACTION_SCAN_NOW, array($actions, 'handleScanNow'));
        add_action('admin_post_' . self::ACTION_RESET, array($actions, 'handleReset'));
        add_action('admin_post_' . self::ACTION_SAVE_SETTINGS, array($actions, 'handleSaveSettings'));
        add_action('admin_post_' . self::ACTION_ENABLE_ALERTS, array($actions, 'handleEnableAlerts'));
        add_action('admin_post_' . self::ACTION_DISMISS_FIRST_RUN, array($actions, 'handleDismissFirstRun'));
        add_action('admin_post_' . self::ACTION_CHECK_CODE_NOW, array($actions, 'handleCheckCodeNow'));
        add_action('admin_post_' . self::ACTION_MARK_EXPECTED, array($actions, 'handleMarkExpected'));
        add_action('admin_post_' . self::ACTION_LOCK_FULL, array($actions, 'handleLockFull'));
        add_action('admin_post_' . self::ACTION_LOCK_EDITORS, array($actions, 'handleLockEditors'));
        add_action('admin_post_' . self::ACTION_UNLOCK, array($actions, 'handleUnlock'));
        add_action('admin_post_' . self::ACTION_RELOCK, array($actions, 'handleRelock'));
        add_action('admin_post_' . self::ACTION_ADD_OWNER, array($actions, 'handleAddOwner'));
        add_action('admin_post_' . self::ACTION_REMOVE_OWNER, array($actions, 'handleRemoveOwner'));
        add_action('admin_post_' . self::ACTION_TEST_SEARCH_VIEW, array($actions, 'handleTestSearchView'));
        add_action('admin_post_' . self::ACTION_VERIFY_ZIP, array($actions, 'handleVerifyZip'));
        add_action('admin_post_' . self::ACTION_ACK_BULK, array($actions, 'handleAcknowledgeBulk'));
    }

    /**
     * Verify a premium plugin or theme against the vendor's own zip. The zip
     * is read and fingerprinted where PHP put the upload, never unpacked or
     * run, and deleted straight after. A zip of something else is refused.
     */
    public function handleVerifyZip(): void
    {
        $this->requireCapability();
        $this->requireOwner();
        check_admin_referer(self::ACTION_VERIFY_ZIP);
        $key = isset($_POST['component']) && is_string($_POST['component']) ? sanitize_text_field(wp_unslash($_POST['component'])) : '';
        $components = $this->plugin->integrity()->components();
        if (!CodePage::validComponent($key) || !isset($components[$key]) || (strpos($key, 'plugin:') !== 0 && strpos($key, 'theme:') !== 0)) {
            $this->redirect(CodePage::SLUG, 'invalid');
        }
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a temporary upload path from PHP itself, checked with is_uploaded_file() and only read.
        $tmp = isset($_FILES['vendor_zip']['tmp_name']) && is_string($_FILES['vendor_zip']['tmp_name']) ? $_FILES['vendor_zip']['tmp_name'] : '';
        $name = isset($_FILES['vendor_zip']['name']) && is_string($_FILES['vendor_zip']['name']) ? sanitize_file_name(wp_unslash($_FILES['vendor_zip']['name'])) : '';
        // phpcs:enable
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $this->redirect(CodePage::SLUG, 'zip-invalid');
        }
        try {
            $manifest = \OwnerTrail\Integrity\ZipManifest::fromZip($tmp);
        } finally {
            // Read in place and never kept, whatever happened while reading it.
            wp_delete_file($tmp);
        }
        if (!is_array($manifest)) {
            $this->redirect(CodePage::SLUG, 'zip-invalid');
        }
        $c = $components[$key];
        $present = array();
        foreach (array_keys($manifest['files']) as $path) {
            if (\OwnerTrail\Integrity\PathGuard::resolve($c['root'], (string) $path) !== null) {
                $present[] = (string) $path;
            }
        }
        if (\OwnerTrail\Integrity\ZipManifest::overlap($manifest, $present) < 0.8) {
            $this->redirect(CodePage::SLUG, 'zip-mismatch');
        }
        (new \OwnerTrail\Integrity\ManifestStore())->put($key, (string) $c['version'], \OwnerTrail\Integrity\ManifestStore::SOURCE_VENDOR, $manifest, array('file' => $name, 'user' => get_current_user_id(), 'time' => time()));
        // Compare now, against the zip: anything outside it is unexpected,
        // whatever the first copy said.
        $this->plugin->integrity()->checkComponent($key);
        $this->redirect(CodePage::SLUG, 'zip-verified');
    }

    /** R11's Test now: ask this site for its pages as a browser and as Googlebot, now. */
    public function handleTestSearchView(): void
    {
        $this->authorise(self::ACTION_TEST_SEARCH_VIEW);
        $result = $this->plugin->canary()->run(time());
        $this->redirect(CodePage::SLUG, $result['verdict'] === 'unavailable' ? 'search-view-unavailable' : 'search-view-tested');
    }

    /** Tightening is open to any administrator: only code changes over FTP. */
    public function handleLockFull(): void
    {
        $this->authorise(self::ACTION_LOCK_FULL);
        $this->plugin->settings()->set('code_lock', \OwnerTrail\Security\CodeLock::FULL);
        $this->plugin->settings()->set('unlock_until', 0);
        $this->redirect(CodePage::SLUG, 'locked');
    }

    public function handleRelock(): void
    {
        $this->authorise(self::ACTION_RELOCK);
        $this->plugin->settings()->set('unlock_until', 0);
        $this->redirect(CodePage::SLUG, 'locked');
    }

    /** Loosening is for site owners only. */
    public function handleLockEditors(): void
    {
        $this->authoriseOwner(self::ACTION_LOCK_EDITORS);
        $this->plugin->settings()->set('code_lock', \OwnerTrail\Security\CodeLock::EDITORS);
        $this->redirect(CodePage::SLUG, 'saved');
    }

    public function handleUnlock(): void
    {
        $this->authoriseOwner(self::ACTION_UNLOCK);
        $this->plugin->settings()->set('unlock_until', time() + HOUR_IN_SECONDS);
        $this->plugin->settings()->set('unlock_by', get_current_user_id());
        $this->redirect(CodePage::SLUG, 'unlocked');
    }

    /** Make another administrator a site owner. */
    public function handleAddOwner(): void
    {
        $this->requireOwner();
        check_admin_referer(self::ACTION_ADD_OWNER);
        $user = get_userdata(isset($_POST['user_id']) ? absint($_POST['user_id']) : 0);
        if ($user === false || !user_can($user, 'manage_options')) {
            $this->redirect('ownertrail-settings', 'invalid');
        }
        $user->add_cap(\OwnerTrail\Security\CodeLock::OWNER);
        $this->redirect('ownertrail-settings', 'saved');
    }

    /** Remove a site owner; the last one always stays. */
    public function handleRemoveOwner(): void
    {
        $this->requireOwner();
        check_admin_referer(self::ACTION_REMOVE_OWNER);
        $id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
        if (!\OwnerTrail\Security\CodeLock::canRemoveOwner($id, \OwnerTrail\Security\CodeLock::ownerIds())) {
            $this->redirect('ownertrail-settings', 'invalid');
        }
        (new \WP_User($id))->remove_cap(\OwnerTrail\Security\CodeLock::OWNER);
        $this->redirect('ownertrail-settings', 'saved');
    }

    /** Owner capability first, then nonce. */
    private function authoriseOwner(string $action): void
    {
        $this->requireOwner();
        check_admin_referer($action);
    }

    /** The owner half of authoriseOwner(), for handlers that check the nonce themselves. */
    private function requireOwner(): void
    {
        if (!\OwnerTrail\Security\CodeLock::isOwner()) {
            wp_die(
                esc_html__('Only a site owner can do that: it would weaken what OwnerTrail watches.', 'ownertrail'),
                esc_html__('Permission denied', 'ownertrail'),
                array('response' => 403)
            );
        }
    }

    /** Check code now: one time-boxed pass; the rest continue in the background. */
    public function handleCheckCodeNow(): void
    {
        $this->authorise(self::ACTION_CHECK_CODE_NOW);
        $this->plugin->integrity()->checkNow();
        $this->redirect(CodePage::SLUG, 'code-checked');
    }

    /**
     * The owner reviewed a change and it is fine (a plugin that rewrites its
     * own files, an agreed edit): its current state becomes the baseline, and
     * its open code findings are acknowledged.
     */
    public function handleMarkExpected(): void
    {
        $this->requireCapability();
        $this->requireOwner();
        check_admin_referer(self::ACTION_MARK_EXPECTED);
        $key = isset($_POST['component']) && is_string($_POST['component']) ? sanitize_text_field(wp_unslash($_POST['component'])) : '';
        if (!CodePage::canMarkExpected($key)) {
            $this->redirect(CodePage::SLUG, 'invalid');
        }
        $files = new \OwnerTrail\Storage\FileRepository();
        foreach ($files->forComponent($key) as $path => $row) {
            if (in_array($row['state'], array('changed', 'added', 'missing'), true)) {
                $row['state'] = 'expected';
                $files->put($key, (string) $path, $row);
            }
        }
        $slug = CodePage::componentSlug($key);
        foreach ($this->plugin->events()->forSlugSince($slug, 0) as $event) {
            // A change with the shape of malware is never waved away with the baseline.
            if (in_array($event->ruleId, array('R6', 'R7'), true) && $event->acknowledgedAt === null && $event->id !== null && $event->severity !== \OwnerTrail\Model\Event::SEVERITY_CRITICAL) {
                $this->plugin->events()->acknowledge((int) $event->id, get_current_user_id(), time());
            }
        }
        $results = get_option(\OwnerTrail\Integrity\Runner::RESULTS_OPTION, array());
        if (is_array($results) && isset($results[$key])) {
            $results[$key]['changed'] = $results[$key]['added'] = $results[$key]['missing'] = array();
            $results[$key]['counts'] = array(0, 0, 0);
            update_option(\OwnerTrail\Integrity\Runner::RESULTS_OPTION, $results, false);
        }
        if (strpos($key, 'plugin:') === 0) {
            $this->plugin->rescan($slug);
        }
        $this->redirect(CodePage::SLUG, 'expected');
    }

    /** The first-run panel's one-click opt-in to email alerts. */
    public function handleEnableAlerts(): void
    {
        $this->authorise(self::ACTION_ENABLE_ALERTS);
        $settings = $this->plugin->settings();
        // Same rule as the Settings screen: alerts need somewhere to go.
        if ((string) $settings->get('email_address', '') !== '' || (string) get_option('admin_email') !== '') {
            $settings->set('email_enabled', true);
        }
        $this->redirect('ownertrail', 'saved');
    }

    public function handleDismissFirstRun(): void
    {
        $this->authorise(self::ACTION_DISMISS_FIRST_RUN);
        update_user_meta(get_current_user_id(), FirstRunPanel::DONE_META, 1);
        $this->redirect('ownertrail', '');
    }

    /**
     * Acknowledge several findings at once: the ticked ones, one row's own
     * button (single), everything open (all), or everything already removed
     * or put back (restored), with an optional note kept with who and when.
     * Reads only the posted fields, never the button's name or the referrer,
     * so a plain POST with a valid nonce works the same; it answers JSON
     * when asked for JSON.
     */
    public function handleAcknowledgeBulk(): void
    {
        $this->requireCapability();
        $this->requireOwner();
        check_admin_referer(self::ACTION_ACK_BULK);
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RequestGuard::id() and enumValue() accept only allow-listed values; the note goes through sanitize_text_field().
        $note = isset($_POST['ack_note']) && is_string($_POST['ack_note']) ? sanitize_text_field(wp_unslash($_POST['ack_note'])) : '';
        $single = RequestGuard::id(isset($_POST['single']) ? wp_unslash($_POST['single']) : null);
        $confirm = RequestGuard::id(isset($_POST['confirm']) ? wp_unslash($_POST['confirm']) : null);
        $scope = RequestGuard::enumValue(isset($_POST['scope']) ? wp_unslash($_POST['scope']) : null, array('selected', 'all', 'restored'), 'selected');
        $picked = array();
        if ($single === null && $scope === 'selected' && isset($_POST['events']) && is_array($_POST['events'])) {
            foreach (wp_unslash($_POST['events']) as $raw) {
                $id = RequestGuard::id($raw);
                if ($id !== null) {
                    $picked[$id] = true;
                }
            }
        }
        // phpcs:enable
        $events = $this->plugin->events();
        if ($confirm !== null) {
            $ok = $this->confirmOwnChange($confirm, $note);
            $this->respond($ok ? 1 : 0, $ok ? 'confirmed' : 'invalid');
        }
        $ids = array();
        if ($single !== null) {
            $ids = array($single);
        } elseif ($scope === 'selected') {
            $ids = array_keys($picked);
        } else {
            foreach ($events->unacknowledged(\OwnerTrail\Model\Event::SEVERITY_INFO, 2000) as $event) {
                // "All" never includes malware: that is only closed one by one, once cleaned.
                if ($event->id !== null && ($scope === 'all' ? $event->severity !== \OwnerTrail\Model\Event::SEVERITY_CRITICAL : isset($event->detail['restored_at']))) {
                    $ids[] = (int) $event->id;
                }
            }
        }
        $done = 0;
        foreach ($ids as $id) {
            $done += (int) $events->acknowledge((int) $id, get_current_user_id(), time(), $note);
        }
        $this->respond($done, $ids === array() ? 'invalid' : 'acknowledged');
    }

    /**
     * "Yes, that was us": the owner says a change was theirs. Its files are
     * marked as expected (reported again only if they change once more)
     * and the finding is closed in their name. Never for malware.
     */
    private function confirmOwnChange(int $id, string $note): bool
    {
        $event = null;
        foreach ($this->plugin->events()->unacknowledged(\OwnerTrail\Model\Event::SEVERITY_INFO, 2000) as $open) {
            if ($open->id === $id) {
                $event = $open;
                break;
            }
        }
        if ($event === null || !Guidance::for($event)['confirm']) {
            return false;
        }
        if (in_array($event->ruleId, array('R6', 'R7', 'R10', 'R13'), true)) {
            $component = CodePage::componentFor($event->slug);
            $files = isset($event->detail['files']) && is_array($event->detail['files']) ? array_map('strval', $event->detail['files']) : array();
            $repository = $this->plugin->files();
            foreach ($files as $path) {
                $row = $repository->get($component, $path);
                if ($row !== null) {
                    $row['state'] = 'expected';
                    $repository->put($component, $path, $row);
                }
            }
        }

        return $this->plugin->events()->acknowledge($id, get_current_user_id(), time(), trim(__('Confirmed: that was us.', 'ownertrail') . ' ' . $note));
    }

    /** JSON for a script that asked for it; a redirect for a form. */
    private function respond(int $count, string $notice): void
    {
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
        if (strpos($accept, 'application/json') !== false) {
            wp_send_json_success(array('acknowledged' => $count));
        }
        $this->back(array('ownertrail-events'), $notice, array('count' => $count));
    }

    public function handleAcknowledge(): void
    {
        $this->requireCapability();
        $this->requireOwner();
        check_admin_referer(self::ACTION_ACKNOWLEDGE);

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RequestGuard::id() accepts only a positive integer and rejects anything else outright.
        $id = RequestGuard::id(isset($_POST['event']) ? wp_unslash($_POST['event']) : null);
        if ($id !== null) {
            // Return value deliberately ignored: acknowledge() now reports
            // false for an event that was already acknowledged (first
            // acknowledgement wins), and a double-click or a second admin
            // landing on the same row a moment later should not surface as
            // an error -- it is a no-op, not a failure worth a notice.
            $note = isset($_POST['ack_note']) && is_string($_POST['ack_note']) ? sanitize_text_field(wp_unslash($_POST['ack_note'])) : '';
            $this->plugin->events()->acknowledge($id, get_current_user_id(), time(), $note);
        }

        $this->respond($id === null ? 0 : 1, $id === null ? 'invalid' : 'acknowledged');
    }

    public function handleMute(): void
    {
        $this->requireCapability();
        // A muted plugin raises no email at all, malware included.
        $this->requireOwner();
        check_admin_referer(self::ACTION_MUTE);

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RequestGuard validates both: the wordpress.org slug pattern, and a 0/1 flag.
        $slug = RequestGuard::slug(isset($_POST['slug']) ? wp_unslash($_POST['slug']) : null);
        $muted = RequestGuard::flag(isset($_POST['muted']) ? wp_unslash($_POST['muted']) : null);
        // phpcs:enable

        if ($slug !== null) {
            $this->plugin->state()->setMuted($slug, $muted);
        }

        $this->back(array('ownertrail-detail', 'ownertrail'), $slug === null ? 'invalid' : ($muted ? 'muted' : 'unmuted'));
    }

    public function handleScanNow(): void
    {
        $this->authorise(self::ACTION_SCAN_NOW);

        // One batch (chunk_size, default 10) is read while the visitor waits;
        // the rest follow in the background straight away. A cron tick that
        // already holds the lock makes this pass read nothing. Report what
        // actually happened rather than an unconditional "Scan finished."
        $result = $this->plugin->scheduler()->scanNow();
        $this->redirect('ownertrail', 'scanned', $result);
    }

    public function handleReset(): void
    {
        $this->requireCapability();
        $this->requireOwner();
        check_admin_referer(self::ACTION_RESET);

        // Destructive and irreversible: requires an explicit typed
        // confirmation in addition to the capability and nonce checks.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared against the literal RESET and nothing else.
        if (RequestGuard::enumValue(isset($_POST['confirm']) ? wp_unslash($_POST['confirm']) : null, array('RESET'), '') !== 'RESET') {
            $this->redirect('ownertrail-settings', 'reset-unconfirmed');

            // redirect() always calls exit; this return is unreachable in
            // production and exists so this branch cannot be mistaken for
            // falling through into Schema::drop() below — one edit away from
            // catastrophic otherwise.
            return;
        }

        Schema::drop();
        Schema::install();
        delete_option(\OwnerTrail\Cron\Scheduler::QUEUE_OPTION);
        // The code check starts over too: without its per-folder history the
        // next pass is a first look, not "every .htaccess just changed".
        foreach (array(\OwnerTrail\Integrity\Runner::ZONE_RUNS_OPTION, \OwnerTrail\Integrity\Runner::RESULTS_OPTION, \OwnerTrail\Integrity\Runner::QUEUE_OPTION) as $option) {
            delete_option($option);
        }
        $this->plugin->scheduler()->enqueueAll();

        $this->redirect('ownertrail-settings', 'reset');
    }

    public function handleSaveSettings(): void
    {
        $this->requireCapability();
        $this->requireOwner();
        check_admin_referer(self::ACTION_SAVE_SETTINGS);

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised key by key on the next line, by SettingsSanitizer::sanitize().
        $raw = isset($_POST['ownertrail']) && is_array($_POST['ownertrail']) ? wp_unslash($_POST['ownertrail']) : array();
        $clean = SettingsSanitizer::sanitize($raw);

        // SettingsSanitizer::sanitize() never returns a last_digest_at key,
        // so this loop cannot touch that rate-limit bookkeeping -- there is
        // no separate value to remember and restore, and no way for a
        // settings save to reset it.
        $settings = $this->plugin->settings();
        foreach ($clean as $key => $value) {
            $settings->set($key, $value);
        }

        $this->redirect('ownertrail-settings', 'saved');
    }

    /** Capability first, then nonce. Both, every time. */
    private function authorise(string $action): void
    {
        $this->requireCapability();
        check_admin_referer($action);
    }

    /**
     * The capability half of authorise(). Handlers that read the request call
     * this and then check_admin_referer() themselves, in that order, so the
     * nonce check sits in the same function as the read.
     */
    private function requireCapability(): void
    {
        if (!current_user_can(self::CAPABILITY_WRITE)) {
            wp_die(
                esc_html__('You do not have permission to do that.', 'ownertrail'),
                esc_html__('Permission denied', 'ownertrail'),
                array('response' => 403)
            );
        }
    }

    /**
     * Back to the OwnerTrail screen the form was sent from, filters and all
     * (open=1&severity=high from an alert email survives an acknowledge);
     * the first page listed when the referer is not one of them.
     *
     * @param string[] $pages
     */
    private function back(array $pages, string $notice, array $extra = array()): void
    {
        $referer = wp_get_referer();
        if (is_string($referer) && $referer !== '') {
            $query = array();
            parse_str((string) wp_parse_url($referer, PHP_URL_QUERY), $query);
            if (isset($query['page']) && in_array($query['page'], $pages, true)) {
                wp_safe_redirect(add_query_arg(
                    array_merge($extra, array('ownertrail_notice' => $notice)),
                    remove_query_arg(array('ownertrail_notice', 'count', 'queued', 'scanned'), $referer)
                ));
                exit;
            }
        }
        $this->redirect($pages[0] === 'ownertrail-detail' ? 'ownertrail' : $pages[0], $notice, $extra);
    }

    private function redirect(string $page, string $notice, array $extra = array()): void
    {
        wp_safe_redirect(add_query_arg(
            array_merge($extra, array('page' => $page, 'ownertrail_notice' => $notice)),
            admin_url('admin.php')
        ));
        exit;
    }
}
