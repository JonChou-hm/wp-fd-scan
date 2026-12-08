<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Integrity\Runner;
use OwnerTrail\Plugin;

/**
 * OwnerTrail > Code: whether each part of the site's code is genuine, what
 * changed, and the two things an owner can do about it here: check now,
 * and mark a reviewed change as expected.
 */
final class CodePage
{
    const SLUG = 'ownertrail-code';

    /** @var Plugin */
    private $plugin;

    private function __construct(Plugin $plugin)
    {
        $this->plugin = $plugin;
    }

    public static function register(Plugin $plugin): void
    {
        $page = new self($plugin);
        add_action('ownertrail_admin_submenus', static function ($parent) use ($page) {
            add_submenu_page($parent, __('Code', 'ownertrail'), __('Code', 'ownertrail'), Actions::CAPABILITY_READ, self::SLUG, array($page, 'render'));
        });
    }

    /**
     * A change to OwnerTrail's own files is never accepted from this screen:
     * the only fix is reinstalling the genuine release, so tampering with the
     * tool cannot be waved through by whoever tampered with it.
     */
    public static function canMarkExpected(string $key): bool
    {
        return self::validComponent($key) && !in_array($key, array('plugin:ownertrail', 'plugin:ownertrail-pro'), true);
    }

    public static function validComponent(string $key): bool
    {
        return (bool) preg_match('/^(core|uploads|mu-plugins|wp-content|config|zone:[a-z0-9-]{1,40}|plugin:[A-Za-z0-9][A-Za-z0-9._-]{0,119}|theme:[A-Za-z0-9][A-Za-z0-9._-]{0,119})$/', $key);
    }

    /** The part of the site a finding's slug belongs to (the reverse of componentSlug()). */
    public static function componentFor(string $slug): string
    {
        if ($slug === 'wordpress') {
            return 'core';
        }
        if (in_array($slug, array('config', 'uploads', 'wp-content', 'mu-plugins'), true)) {
            return $slug;
        }
        // A plugin named theme-my-login or fonts is a plugin, not a theme or zone.
        $results = get_option(\OwnerTrail\Integrity\Runner::RESULTS_OPTION, array());
        if (is_array($results) && isset($results['plugin:' . $slug])) {
            return 'plugin:' . $slug;
        }
        if (strpos($slug, 'theme-') === 0) {
            return 'theme:' . substr($slug, 6);
        }
        if (in_array($slug, \OwnerTrail\Integrity\Runner::ZONES, true)) {
            return 'zone:' . $slug;
        }

        return 'plugin:' . $slug;
    }

    /** The slug a part's findings are recorded under. */
    public static function componentSlug(string $key): string
    {
        if ($key === 'core') {
            return 'wordpress';
        }
        if (strpos($key, 'plugin:') === 0) {
            return substr($key, 7);
        }
        if (strpos($key, 'theme:') === 0) {
            return 'theme-' . substr($key, 6);
        }
        if (isset(\OwnerTrail\Integrity\Runner::ZONES[$key])) {
            return \OwnerTrail\Integrity\Runner::ZONES[$key];
        }

        return $key;
    }

    /**
     * @param string[] $files
     * @param array<string, string> $states path => changed|added|missing, for add-on actions
     */
    public static function fileList(array $files, string $component = '', array $states = array()): string
    {
        if ($files === array()) {
            return '';
        }
        $items = array();
        foreach ($files as $file) {
            $file = (string) $file;
            /**
             * Extra actions beside one file on the Code screen, such as
             * OwnerTrail Pro's "Show changes". Passed through wp_kses_post().
             *
             * @since 1.2.0
             */
            $extra = $component !== '' ? (string) apply_filters('ownertrail_code_file_actions', '', $component, $file, isset($states[$file]) ? $states[$file] : '') : '';
            $items[] = '<li><code>' . esc_html($file) . '</code>' . ($extra !== '' ? ' ' . wp_kses_post($extra) : '') . '</li>';
        }

        return '<ul class="ownertrail-code-files">' . implode('', $items) . '</ul>';
    }

    /** What a part's files were compared with, in words. */
    public static function trustLabel(string $trust): string
    {
        $labels = array(
            'wordpress.org' => __('wordpress.org', 'ownertrail'),
            'wordpress.org theme zip' => __('wordpress.org (the theme\'s zip)', 'ownertrail'),
            'vendor' => __('the vendor\'s zip', 'ownertrail'),
            'no-code' => __('nothing: no code belongs here', 'ownertrail'),
            'dev-build' => __('nothing: a development build of OwnerTrail, which differs from the release by design', 'ownertrail'),
            'first-seen' => __('the first copy OwnerTrail saw (not trusted)', 'ownertrail'),
        );

        return isset($labels[$trust]) ? $labels[$trust] : $labels['first-seen'];
    }

    /** @param array{counts: int[]} $result changed, added, missing, and from 1.3.0 suspicious */
    public static function stateLabel(array $result): string
    {
        // The worst category first: a README note never reads as malware.
        $categories = isset($result['categories']) && is_array($result['categories']) ? $result['categories'] : array();
        $words = array(
            /* translators: %d: number of files */
            'critical' => _n('%d malware', '%d malware', (int) (isset($categories['critical']) ? $categories['critical'] : 0), 'ownertrail'),
            /* translators: %d: number of files */
            'high' => _n('%d suspicious', '%d suspicious', (int) (isset($categories['high']) ? $categories['high'] : 0), 'ownertrail'),
            /* translators: %d: number of files */
            'medium' => _n('%d exposure', '%d exposures', (int) (isset($categories['medium']) ? $categories['medium'] : 0), 'ownertrail'),
        );
        foreach ($words as $severity => $text) {
            if (!empty($categories[$severity])) {
                return sprintf($text, (int) $categories[$severity]);
            }
        }
        if ($categories === array() && !empty($result['counts'][3])) {
            /* translators: %d: files that look like malware */
            return sprintf(_n('%d looks like malware', '%d look like malware', (int) $result['counts'][3], 'ownertrail'), (int) $result['counts'][3]);
        }
        [$changed, $added, $missing] = array_map('intval', array_slice($result['counts'], 0, 3));
        if ($changed > 0) {
            /* translators: %d: files changed */
            return sprintf(_n('%d changed', '%d changed', $changed, 'ownertrail'), $changed);
        }
        if ($added > 0) {
            /* translators: %d: unexpected files */
            return sprintf(_n('%d unexpected file', '%d unexpected files', $added, 'ownertrail'), $added);
        }
        if ($missing > 0) {
            /* translators: %d: missing files */
            return sprintf(_n('%d missing', '%d missing', $missing, 'ownertrail'), $missing);
        }
        $notes = (int) (isset($categories['low']) ? $categories['low'] : 0) + (int) (isset($categories['info']) ? $categories['info'] : 0);
        if ($notes > 0) {
            /* translators: %d: harmless notes */
            return sprintf(_n('Genuine, %d note', 'Genuine, %d notes', $notes, 'ownertrail'), $notes);
        }

        return __('Genuine', 'ownertrail');
    }

    /** Flagged files worth a look: malware, suspicious or exposure. Low and info notes are not. */
    public static function seriousFlags(array $result): bool
    {
        $categories = isset($result['categories']) && is_array($result['categories']) ? $result['categories'] : array();
        if ($categories === array()) {
            return !empty($result['suspicious']);
        }

        return !empty($categories['critical']) || !empty($categories['high']) || !empty($categories['medium']);
    }

    /**
     * Parts the server stopped checking every time it tried. Their rows
     * below still show an earlier check, so the screen must not let them
     * pass for current.
     *
     * @param string[] $names
     */
    public static function stoppedHtml(array $names): string
    {
        if ($names === array()) {
            return '';
        }

        return '<div class="notice notice-warning inline"><p>' . esc_html(sprintf(
            /* translators: %s: comma-separated names of plugins, themes or folders */
            _n(
                'Not checked this time: %s. The server stopped its check before it finished, three times running - usually a short PHP time limit on a large plugin. What is shown for it below is from an earlier check. OwnerTrail tries again at the next full check.',
                'Not checked this time: %s. The server stopped their checks before they finished, three times running - usually a short PHP time limit on a large plugin. What is shown for them below is from an earlier check. OwnerTrail tries again at the next full check.',
                count($names),
                'ownertrail'
            ),
            implode(', ', $names)
        )) . '</p></div>';
    }

    /**
     * R9: each start-up file present, and what was found in it, by kind and
     * line. Never its content.
     *
     * @param mixed $stored BootstrapGuard::RESULTS_OPTION
     */
    public static function bootstrapHtml($stored): string
    {
        if (!is_array($stored) || !isset($stored['files']) || !is_array($stored['files'])) {
            return '';
        }
        $rows = array();
        foreach ($stored['files'] as $name => $result) {
            if (!is_array($result) || empty($result['present'])) {
                continue;
            }
            $signals = isset($result['signals']) && is_array($result['signals']) ? $result['signals'] : array();
            $found = array();
            foreach ($signals as $signal => $lines) {
                $numbers = is_array($lines) ? array_map('intval', $lines) : array();
                /* translators: %s: line numbers, e.g. "2, 3" */
                $found[] = '<li>' . esc_html(\OwnerTrail\Integrity\BootstrapGuard::label((string) $signal)) . ($numbers !== array() ? ' <span class="description">' . esc_html(sprintf(_n('(line %s)', '(lines %s)', count($numbers), 'ownertrail'), implode(', ', $numbers))) . '</span>' : '') . '</li>';
            }
            $severity = isset($result['severity']) ? (string) $result['severity'] : '';
            $rows[] = sprintf(
                '<tr><td><code>%1$s</code></td><td><span class="ownertrail-chip ownertrail-chip-%2$s">%3$s</span></td><td>%4$s</td></tr>',
                esc_html((string) $name),
                $found === array() ? 'ok' : (in_array($severity, array('critical', 'high'), true) ? 'risk' : 'watch'),
                esc_html($found === array() ? __('Clean', 'ownertrail') : Formatter::severityLabel($severity)),
                $found === array() ? '' : '<ul class="ownertrail-code-files">' . implode('', $found) . '</ul>'
            );
        }
        if ($rows === array()) {
            return '';
        }

        return '<div class="postbox ownertrail-section ownertrail-bootstrap"><h2 class="hndle is-non-sortable"><span>' . esc_html__('Start-up files', 'ownertrail') . '</span></h2><div class="inside">'
            . '<p>' . esc_html__('These run before WordPress does, so a loader hidden in one survives every plugin update. OwnerTrail reads them for the shapes a loader takes; it never shows or emails what is in them.', 'ownertrail') . '</p>'
            . '<table class="widefat striped ownertrail-events-table"><tbody>' . implode('', $rows) . '</tbody></table>'
            . (isset($stored['checked']) ? '<p class="description">' . esc_html(sprintf(
                /* translators: %s: how long ago */
                __('Read %s.', 'ownertrail'),
                Formatter::relativeAge((int) $stored['checked'], time())
            )) . '</p>' : '')
            . '</div></div>';
    }

    /**
     * R11: each page as a visitor got it and as Googlebot got it, side by
     * side: status, size and title. Never the page itself.
     *
     * @param mixed $stored SearchViewCheck::RESULT_OPTION
     */
    public static function searchViewHtml($stored, bool $canWrite): string
    {
        return SearchViewPanel::html($stored, $canWrite);
    }

    /** Who can change this site: administrators, their last login, application passwords. */
    private function renderAccess(): void
    {
        $admins = (array) get_users(array('role' => 'administrator'));
        echo '<div class="postbox ownertrail-section"><h2 class="hndle is-non-sortable"><span>' . esc_html__('Who can change this site', 'ownertrail') . '</span></h2><div class="inside"><ul class="ownertrail-access">';
        foreach ($admins as $u) {
            $last = (int) get_user_meta($u->ID, \OwnerTrail\Security\AccessWatch::LAST_LOGIN, true);
            $passwords = class_exists('WP_Application_Passwords') ? count(\WP_Application_Passwords::get_user_application_passwords($u->ID)) : 0;
            printf(
                '<li><strong>%s</strong> <span class="description">(%s)</span> · %s%s%s</li>',
                esc_html($u->display_name),
                esc_html($u->user_login),
                esc_html(sprintf(
                    /* translators: %s: how long ago */
                    __('last login %s', 'ownertrail'),
                    $last > 0 ? Formatter::relativeAge($last, time()) : __('not seen since OwnerTrail was installed', 'ownertrail')
                )),
                user_can($u, \OwnerTrail\Security\CodeLock::OWNER) ? ' · ' . esc_html__('site owner', 'ownertrail') : '',
                /* translators: %d: number of application passwords */
                $passwords > 0 ? ' · ' . esc_html(sprintf(_n('%d application password', '%d application passwords', $passwords, 'ownertrail'), $passwords)) : ''
            );
        }
        echo '</ul>';
        if (ProMoments::accessWarranted($this->plugin->events()->forSlugSince(\OwnerTrail\Security\AccessWatch::SLUG, time() - (30 * DAY_IN_SECONDS)))) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ProMoments::note() escapes everything it prints.
            echo ProMoments::note('developer', ProMoments::developerText());
        }
        echo '<p class="description">' . esc_html__('A new administrator, a role raised to administrator, a changed admin email or a new application password is a serious finding, emailed within the hour when alerts are on.', 'ownertrail') . '</p></div></div>';
    }

    /** Plugins that can change code despite Code lock, with why. Advice, not a verdict. */
    private function renderLockGaps(): void
    {
        $all = get_option(\OwnerTrail\Integrity\Runner::LOCK_GAPS_OPTION, array());
        $flagged = array_filter(is_array($all) ? $all : array(), static function ($row) {
            return is_array($row) && !empty($row['reasons']);
        });
        if ($flagged === array()) {
            return;
        }
        $full = $this->plugin->settings()->get('code_lock', \OwnerTrail\Security\CodeLock::EDITORS) === \OwnerTrail\Security\CodeLock::FULL;
        $words = array(
            \OwnerTrail\Integrity\LockGaps::INSTALLS => $full
                ? __('can install code through WordPress\'s installer (refused while Code lock is on)', 'ownertrail')
                : __('can install code through WordPress\'s installer', 'ownertrail'),
            \OwnerTrail\Integrity\LockGaps::RUNS_STORED => __('can run code stored in the database, which a file check cannot see', 'ownertrail'),
            \OwnerTrail\Integrity\LockGaps::WRITES_CODE => __('can write into plugin or theme folders itself', 'ownertrail'),
        );
        echo '<div class="postbox ownertrail-section"><h2 class="hndle is-non-sortable"><span>' . esc_html__('Plugins that can change code despite Code lock', 'ownertrail') . '</span></h2><div class="inside"><ul class="ownertrail-lock-gaps">';
        foreach ($flagged as $slug => $row) {
            $why = array();
            foreach ((array) $row['reasons'] as $reason) {
                $why[] = $reason === \OwnerTrail\Integrity\LockGaps::KNOWN
                    ? \OwnerTrail\Integrity\LockGaps::knownKind((string) $slug)
                    : (isset($words[$reason]) ? $words[$reason] : '');
            }
            printf('<li><strong>%s</strong>: %s</li>', esc_html((string) $row['name']), esc_html(implode('; ', array_filter($why))));
        }
        echo '</ul><p class="description">' . esc_html__('Not a verdict: many of these are useful tools. Deactivate the ones you do not need; any change they make is still caught by the code check. OwnerTrail Pro can refuse to activate them while code changes are allowed only over FTP.', 'ownertrail') . '</p></div></div>';
    }

    /** Code lock's state and the buttons this user may press. */
    private function renderLock(bool $canWrite): void
    {
        $settings = $this->plugin->settings();
        $full = $settings->get('code_lock', \OwnerTrail\Security\CodeLock::EDITORS) === \OwnerTrail\Security\CodeLock::FULL;
        $until = (int) $settings->get('unlock_until', 0);
        $unlocked = $until > time();
        $owner = current_user_can(\OwnerTrail\Security\CodeLock::OWNER);

        if ($unlocked) {
            /* translators: %s: time the lock returns */
            $state = sprintf(__('Code lock is lifted until %s, then it relocks by itself.', 'ownertrail'), wp_date((string) get_option('time_format', 'H:i'), $until));
        } elseif ($full) {
            $state = __('Code lock is on: code can only be changed over FTP. No editors, uploads, installs or deletes from the admin; updates still run.', 'ownertrail');
        } elseif (defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS) {
            $state = __('Your site configuration (DISALLOW_FILE_MODS) already stops code changes from the admin: no editors, uploads, installs or updates from the dashboard.', 'ownertrail');
        } else {
            $state = __('The code editors are locked. Plugins and themes can still be uploaded and installed from the admin.', 'ownertrail');
        }
        echo '<div class="postbox ownertrail-section ownertrail-code-lock"><div class="inside"><p><strong>' . esc_html($state) . '</strong></p><p class="ownertrail-code-lock-actions">';
        $button = function (string $action, string $label, string $class) {
            printf('<form method="post" action="%s" style="display:inline">', esc_url(admin_url('admin-post.php')));
            printf('<input type="hidden" name="action" value="%s">', esc_attr($action));
            wp_nonce_field($action);
            printf('<button type="submit" class="button %s">%s</button> ', esc_attr($class), esc_html($label));
            echo '</form>';
        };
        if ($canWrite && !$full && !(defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS)) {
            $button(Actions::ACTION_LOCK_FULL, __('Only allow code changes over FTP', 'ownertrail'), 'button-primary');
        }
        if ($canWrite && $unlocked) {
            $button(Actions::ACTION_RELOCK, __('Relock now', 'ownertrail'), '');
        }
        if ($owner && !$unlocked) {
            $button(Actions::ACTION_UNLOCK, __('Unlock for 1 hour', 'ownertrail'), '');
        }
        if ($owner && $full) {
            $button(Actions::ACTION_LOCK_EDITORS, __('Lock only the editors', 'ownertrail'), 'button-link');
        }
        if (!$owner) {
            echo '<span class="description">' . esc_html__('Only a site owner can loosen Code lock.', 'ownertrail') . '</span>';
        }
        echo '</p>';
        if ($unlocked) {
            // The moment an owner opens the site up is usually for a developer.
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ProMoments::note() escapes everything it prints.
            echo ProMoments::note('developer', ProMoments::developerText());
        }
        echo '</div></div>';
    }

    public function render(): void
    {
        if (!current_user_can(Actions::CAPABILITY_READ)) {
            wp_die(esc_html__('You do not have permission to view this page.', 'ownertrail'), '', array('response' => 403));
        }
        // A plugin removed since the last check leaves the table now, not at the next daily check.
        $this->plugin->reconciler()->reconcileOnce();
        $results = get_option(Runner::RESULTS_OPTION, array());
        $results = is_array($results) ? $results : array();
        $last = (int) get_option(Runner::LAST_OPTION, 0);
        $canWrite = current_user_can(Actions::CAPABILITY_WRITE);

        ob_start();
        if ($canWrite) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- formAttributes() returns esc_url()/esc_attr() output only.
            printf('<form method="post" action="%s" class="ownertrail-title-action" data-ownertrail-busy="%s"%s>', esc_url(admin_url('admin-post.php')), esc_attr__('Checking code…', 'ownertrail'), CodeProgress::formAttributes());
            wp_nonce_field(Actions::ACTION_CHECK_CODE_NOW);
            printf('<input type="hidden" name="action" value="%s">', esc_attr(Actions::ACTION_CHECK_CODE_NOW));
            submit_button(__('Check code now', 'ownertrail'), 'primary', 'submit', false);
            echo '</form>';
        }
        $action = (string) ob_get_clean();

        echo '<div class="wrap ownertrail-screen">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts and core's submit_button().
        Menu::renderHeader(self::SLUG, __('Whether the code on this site is genuine.', 'ownertrail'), $action);
        echo '<hr class="wp-header-end">';
        Notices::render();
        $this->renderLock($canWrite);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- OrphanFolders::html() escapes everything it prints.
        echo OrphanFolders::html(OrphanFolders::stored());
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bootstrapHtml() escapes everything it prints.
        echo self::bootstrapHtml(get_option(\OwnerTrail\Integrity\BootstrapGuard::RESULTS_OPTION, array()));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- searchViewHtml() escapes everything it prints.
        echo self::searchViewHtml(get_option(\OwnerTrail\Integrity\SearchViewCheck::RESULT_OPTION, array()), $canWrite);
        $this->renderLockGaps();
        $this->renderAccess();

        // A check still running in the background: say so, and let the page
        // refresh itself when it ends, instead of showing stale results.
        $pending = count((array) get_option(Runner::QUEUE_OPTION, array()));
        if ($pending > 0) {
            // "Checking in the background" has to be true: a queue left with
            // no run coming to finish it gets one.
            Runner::resumeIfStalled();
            printf('<div class="notice notice-info inline" data-ownertrail-code-pending="%d"><p>%s</p></div>', (int) $pending, esc_html(sprintf(
                /* translators: %d: parts left to check */
                _n('Checking in the background: %d part left. This page refreshes when it is done.', 'Checking in the background: %d parts left. This page refreshes when it is done.', $pending, 'ownertrail'),
                $pending
            )));
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stoppedHtml() escapes everything it prints.
        echo self::stoppedHtml($this->plugin->integrity()->stoppedParts());
        foreach ($results as $r) {
            $last = max($last, isset($r['checked']) ? (int) $r['checked'] : 0);
        }
        if (isset($results['plugin:ownertrail']['trust']) && $results['plugin:ownertrail']['trust'] === 'dev-build') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('OwnerTrail is a development build: its files differ from the release, so they are not checked. Install the release from wordpress.org on a live site.', 'ownertrail') . '</p></div>';
        }
        $bad = 0;
        foreach ($results as $r) {
            $bad += (int) ($r['counts'][0] > 0 || $r['counts'][1] > 0 || $r['counts'][2] > 0 || self::seriousFlags($r));
        }
        printf(
            '<p class="ownertrail-code-summary">%s</p>',
            esc_html($results === array()
                ? __('The code has not been checked yet. Press Check code now, or wait for the daily check.', 'ownertrail')
                : sprintf(
                    /* translators: 1: parts checked, 2: parts with changes, 3: how long ago */
                    __('%1$d parts checked, %2$d with changes. Last full check %3$s.', 'ownertrail'),
                    count($results),
                    $bad,
                    Formatter::relativeAge($last > 0 ? $last : null, time())
                ))
        );
        foreach ($results as $r) {
            if (!empty($r['official']) && $r['counts'][0] > 0) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ProMoments::note() escapes everything it prints.
                echo ProMoments::note('restore', __('OwnerTrail Pro shows the exact lines that changed in these files, and puts the genuine copy from wordpress.org back in one click.', 'ownertrail'));
                break;
            }
        }
        if (ProMoments::serviceWarranted($results)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ProMoments::serviceNote() escapes everything it prints.
            echo ProMoments::serviceNote();
        }

        echo '<table class="widefat striped ownertrail-events-table ownertrail-code-table"><thead><tr>';
        foreach (array(__('Part of the site', 'ownertrail'), __('Compared with', 'ownertrail'), __('State', 'ownertrail'), __('Files', 'ownertrail'), '') as $heading) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($results as $key => $r) {
            $suspicious = isset($r['suspicious']) && is_array($r['suspicious']) ? $r['suspicious'] : array();
            $problem = $r['counts'][0] > 0 || $r['counts'][1] > 0 || $r['counts'][2] > 0 || self::seriousFlags($r);
            $trust = isset($r['trust']) ? (string) $r['trust'] : (!empty($r['official']) ? 'wordpress.org' : 'first-seen');
            echo '<tr>';
            printf('<td data-label="%s"><strong>%s</strong></td>', esc_attr__('Part of the site', 'ownertrail'), esc_html((string) $r['name']));
            printf('<td data-label="%s">%s</td>', esc_attr__('Compared with', 'ownertrail'), esc_html(self::trustLabel($trust)));
            printf('<td data-label="%s"><span class="ownertrail-chip ownertrail-chip-%s">%s</span></td>', esc_attr__('State', 'ownertrail'), $problem ? 'risk' : 'ok', esc_html(self::stateLabel($r)));
            echo '<td data-label="' . esc_attr__('Files', 'ownertrail') . '">';
            $list = self::fileList(
                array_merge($r['changed'], $r['added'], $r['missing']),
                (string) $key,
                array_fill_keys($r['changed'], 'changed') + array_fill_keys($r['added'], 'added') + array_fill_keys($r['missing'], 'missing')
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fileList() escapes every path.
            echo $list;
            if ($suspicious !== array()) {
                $items = array();
                foreach ($suspicious as $path => $codes) {
                    $items[] = '<li><code>' . esc_html((string) $path) . '</code> <span class="description">' . esc_html(implode('; ', array_map(array(\OwnerTrail\Integrity\Inspector::class, 'label'), array_map('strval', (array) $codes)))) . '</span></li>';
                }
                $categories = isset($r['categories']) && is_array($r['categories']) ? $r['categories'] : array();
                $heading = !empty($categories['critical']) || $categories === array()
                    ? __('Looks like malware:', 'ownertrail')
                    : (self::seriousFlags($r) ? __('Files to look at:', 'ownertrail') : __('Notes (not a problem):', 'ownertrail'));
                echo '<p><strong>' . esc_html($heading) . '</strong></p><ul class="ownertrail-code-files">' . implode('', $items) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above.
            }
            if (!empty($r['backdated']) && is_array($r['backdated'])) {
                echo '<p class="description">' . esc_html(sprintf(
                    /* translators: %d: number of files */
                    _n('%d file carries a back-dated time.', '%d files carry back-dated times.', count($r['backdated']), 'ownertrail'),
                    count($r['backdated'])
                )) . '</p>';
            }
            if ($trust === 'first-seen') {
                echo '<p class="description">' . esc_html__('Not verified: this matches only the copy OwnerTrail first saw, which proves nothing if the site was already infected.', 'ownertrail') . '</p>';
            }
            if (!empty($r['truncated'])) {
                echo '<p class="description">' . esc_html__('Only the first 20,000 files were checked.', 'ownertrail') . '</p>';
            }
            echo '</td><td>';
            if ($canWrite && $trust === 'first-seen' && (strpos((string) $key, 'plugin:') === 0 || strpos((string) $key, 'theme:') === 0)) {
                // A premium plugin or theme: the vendor's own zip makes it verifiable file by file.
                printf('<form method="post" action="%s" enctype="multipart/form-data" class="ownertrail-vendor-zip">', esc_url(admin_url('admin-post.php')));
                wp_nonce_field(Actions::ACTION_VERIFY_ZIP);
                printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="component" value="%s">', esc_attr(Actions::ACTION_VERIFY_ZIP), esc_attr((string) $key));
                printf('<label>%s <input type="file" name="vendor_zip" accept=".zip,application/zip"></label> ', esc_html__('Vendor\'s zip of this version:', 'ownertrail'));
                submit_button(__('Verify', 'ownertrail'), 'secondary small', 'submit', false);
                echo '</form>';
            }
            if ($problem && $canWrite && self::canMarkExpected((string) $key)) {
                printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
                wp_nonce_field(Actions::ACTION_MARK_EXPECTED);
                printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="component" value="%s">', esc_attr(Actions::ACTION_MARK_EXPECTED), esc_attr((string) $key));
                submit_button(__('This was us (mark as expected)', 'ownertrail'), 'secondary small', 'submit', false);
                echo '</form>';
            }
            /**
             * Extra actions for one part of the site on the Code screen, such
             * as OwnerTrail Pro's "Quarantine unexpected files". Passed through
             * wp_kses_post(), so links only.
             *
             * @since 1.3.0
             *
             * @param string $html
             * @param string $component the part, e.g. "core", "plugin:akismet", "uploads"
             * @param array  $result    name, official, changed, added, missing, counts, truncated, checked
             */
            $extra = $problem ? (string) apply_filters('ownertrail_code_part_actions', '', (string) $key, $r) : '';
            if ($extra !== '') {
                echo '<p class="ownertrail-code-part-actions">' . wp_kses_post($extra) . '</p>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p class="description ownertrail-code-limit">' . esc_html__('Changes made through WordPress are checked straight away. Changes made over FTP or SSH are found at the next daily check.', 'ownertrail') . '</p>';
        echo '</div>';
    }
}
