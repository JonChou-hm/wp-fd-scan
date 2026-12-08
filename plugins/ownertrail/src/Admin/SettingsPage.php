<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Cron\Scheduler;
use OwnerTrail\Model\Event;
use OwnerTrail\Plugin;

final class SettingsPage
{
    const SLUG = 'ownertrail-settings';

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
            add_submenu_page(
                $parent,
                __('Settings', 'ownertrail'),
                __('Settings', 'ownertrail'),
                Actions::CAPABILITY_WRITE,
                self::SLUG,
                array($page, 'renderGuarded')
            );
        });
    }

    public function renderGuarded(): void
    {
        if (!current_user_can(Actions::CAPABILITY_WRITE)) {
            wp_die(esc_html__('You do not have permission to view this page.', 'ownertrail'), '', array('response' => 403));
        }

        $this->render();
    }

    public function render(): void
    {
        $settings = $this->plugin->settings()->all();
        $lastFullScan = (int) get_option(Scheduler::LAST_FULL_SCAN_OPTION, 0);

        echo '<div class="wrap ownertrail-screen">';
        Menu::renderHeader('ownertrail-settings', __('How often OwnerTrail scans, and who it tells.', 'ownertrail'));
        echo '<hr class="wp-header-end">';

        Notices::render();

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(Actions::ACTION_SAVE_SETTINGS);
        echo '<input type="hidden" name="action" value="' . esc_attr(Actions::ACTION_SAVE_SETTINGS) . '">';

        // Group one: who gets told, and when.
        $this->openSection(
            'email-alerts',
            __('Notifications', 'ownertrail'),
            __('Off until you turn them on. Nothing is emailed anywhere until a valid address is saved.', 'ownertrail')
        );
        echo '<table class="form-table" role="presentation"><tbody>';

        printf(
            '<tr><th scope="row">%s</th><td><label for="ownertrail-email-enabled"><input type="checkbox" id="ownertrail-email-enabled" name="ownertrail[email_enabled]" value="1"%s> %s</label></td></tr>',
            esc_html__('Email alerts', 'ownertrail'),
            checked((bool) $settings['email_enabled'], true, false),
            esc_html__('Email me when something needs attention: serious findings within the hour, and a daily digest', 'ownertrail')
        );

        printf(
            '<tr><th scope="row">%s</th><td><label for="ownertrail-weekly"><input type="checkbox" id="ownertrail-weekly" name="ownertrail[weekly_summary]" value="1"%s> %s</label></td></tr>',
            esc_html__('Weekly summary', 'ownertrail'),
            checked(!empty($settings['weekly_summary']), true, false),
            esc_html__('Email a short all-clear every Monday morning', 'ownertrail')
        );

        printf(
            '<tr><th scope="row"><label for="ownertrail-email">%s</label></th><td><input type="email" id="ownertrail-email" name="ownertrail[email_address]" value="%s" class="regular-text"><p class="description">%s</p></td></tr>',
            esc_html__('Send to', 'ownertrail'),
            esc_attr((string) $settings['email_address']),
            esc_html__('Leave empty to use the site administration address. Email stays off until a valid address is saved.', 'ownertrail')
        );

        echo '<tr><th scope="row"><label for="ownertrail-severity">' . esc_html__('Notify from severity', 'ownertrail') . '</label></th><td><select id="ownertrail-severity" name="ownertrail[notify_severity]">';
        foreach (array(Event::SEVERITY_HIGH, Event::SEVERITY_MEDIUM, Event::SEVERITY_LOW, Event::SEVERITY_INFO) as $severity) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($severity),
                selected($severity, (string) $settings['notify_severity'], false),
                esc_html(Formatter::severityLabel($severity))
            );
        }
        echo '</select></td></tr>';

        echo '</tbody></table>';
        $this->closeSection();

        // Group two: how hard the scanner works, and how long findings last.
        $this->openSection(
            'scanning',
            __('Scanning', 'ownertrail'),
            sprintf(
                /* translators: %s: when the last full scan finished, e.g. "3 hours ago". */
                __('Scans run hourly in the background. Last full scan: %s.', 'ownertrail'),
                Formatter::relativeAge($lastFullScan > 0 ? $lastFullScan : null, time())
            )
        );
        echo '<table class="form-table" role="presentation"><tbody>';

        printf(
            '<tr><th scope="row"><label for="ownertrail-chunk">%s</label></th><td><input type="number" id="ownertrail-chunk" name="ownertrail[chunk_size]" value="%s" min="1" max="50" class="small-text"><p class="description">%s</p></td></tr>',
            esc_html__('Plugins per scan run', 'ownertrail'),
            esc_attr((string) $settings['chunk_size']),
            esc_html__('Lower this on slow hosting. Scans run hourly until every plugin is covered.', 'ownertrail')
        );

        printf(
            '<tr><th scope="row"><label for="ownertrail-retention">%s</label></th><td><input type="number" id="ownertrail-retention" name="ownertrail[retention_days]" value="%s" min="7" max="3650" class="small-text"><p class="description">%s</p></td></tr>',
            esc_html__('Keep events for (days)', 'ownertrail'),
            esc_attr((string) $settings['retention_days']),
            esc_html__('Older findings are deleted. Trust scores are unaffected.', 'ownertrail')
        );

        echo '</tbody></table>';
        $this->closeSection();

        // Group three: which code may change without an alert, for example
        // the theme while a developer works on it.
        $this->openSection(
            'open-areas',
            __('Areas open to change', 'ownertrail'),
            __('A change in an open area is noted quietly and becomes the new normal. A change anywhere else is a serious finding, emailed within the hour when alerts are on. Uploads are never open to code.', 'ownertrail')
        );
        $open = isset($settings['open_areas']) && is_array($settings['open_areas']) ? $settings['open_areas'] : array();
        $areas = array('core' => __('WordPress core', 'ownertrail'), 'themes' => __('Themes', 'ownertrail'), 'plugins' => __('All plugins', 'ownertrail'));
        foreach ($this->plugin->inventory()->collect() as $slug => $data) {
            $areas['plugin:' . $slug] = sprintf(
                /* translators: %s: plugin name */
                __('Plugin: %s', 'ownertrail'),
                (string) ($data['name'] !== '' ? $data['name'] : $slug)
            );
        }
        echo '<fieldset class="ownertrail-open-areas"><legend class="screen-reader-text">' . esc_html__('Areas open to change', 'ownertrail') . '</legend>';
        foreach ($areas as $value => $label) {
            printf(
                '<label><input type="checkbox" name="ownertrail[open_areas][]" value="%s"%s> %s</label>',
                esc_attr($value),
                checked(in_array($value, $open, true), true, false),
                esc_html($label)
            );
        }
        echo '</fieldset>';
        $this->closeSection();

        submit_button();
        echo '</form>';

        $this->renderOwners();

        $this->renderPaidFeatures();
        $this->renderExternalServices();
        $this->renderResetForm();

        echo '</div>';
    }

    /**
     * Opens one settings group as a card with its own heading and a line
     * saying what the group is for. Core's .postbox markup, so the card
     * matches every other panel in wp-admin.
     */
    /** Site owners: who may loosen Code lock. Only owners can change the list; the last one stays. */
    private function renderOwners(): void
    {
        $owners = \OwnerTrail\Security\CodeLock::ownerIds();
        $canEdit = current_user_can(\OwnerTrail\Security\CodeLock::OWNER);
        $this->openSection('owners', __('Site owners', 'ownertrail'), __('Only site owners can loosen Code lock. Other administrators, developers included, cannot.', 'ownertrail'));
        echo '<ul class="ownertrail-owners">';
        foreach ($owners as $id) {
            $user = get_userdata($id);
            if ($user === false) {
                continue;
            }
            echo '<li>' . esc_html($user->display_name) . ' <span class="description">(' . esc_html($user->user_login) . ')</span>';
            if ($canEdit && count($owners) > 1) {
                printf(' <form method="post" action="%s" style="display:inline">', esc_url(admin_url('admin-post.php')));
                printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="user_id" value="%d">', esc_attr(Actions::ACTION_REMOVE_OWNER), (int) $id);
                wp_nonce_field(Actions::ACTION_REMOVE_OWNER);
                printf('<button type="submit" class="button-link button-link-delete">%s</button></form>', esc_html__('Remove', 'ownertrail'));
            }
            echo '</li>';
        }
        echo '</ul>';
        $candidates = array_filter((array) get_users(array('capability' => 'manage_options')), static function ($u) use ($owners) {
            return !in_array((int) $u->ID, $owners, true);
        });
        if ($canEdit && $candidates !== array()) {
            printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
            printf('<input type="hidden" name="action" value="%s">', esc_attr(Actions::ACTION_ADD_OWNER));
            wp_nonce_field(Actions::ACTION_ADD_OWNER);
            echo '<label for="ownertrail-new-owner" class="screen-reader-text">' . esc_html__('Administrator', 'ownertrail') . '</label><select id="ownertrail-new-owner" name="user_id">';
            foreach ($candidates as $u) {
                printf('<option value="%d">%s</option>', (int) $u->ID, esc_html($u->display_name . ' (' . $u->user_login . ')'));
            }
            echo '</select> ';
            submit_button(__('Make owner', 'ownertrail'), 'secondary', 'submit', false);
            echo '</form>';
        }
        $this->closeSection();
    }

    private function openSection(string $id, string $title, string $description = ''): void
    {
        printf(
            '<div class="postbox ownertrail-section" id="ownertrail-section-%s"><h2 class="hndle is-non-sortable"><span>%s</span></h2><div class="inside">',
            esc_attr($id),
            esc_html($title)
        );

        if ($description !== '') {
            printf('<p class="ownertrail-section-note">%s</p>', esc_html($description));
        }
    }

    private function closeSection(): void
    {
        echo '</div></div>';
    }

    /**
     * What OwnerTrail Pro and Agency add, as the settings they would be -
     * disabled, each with its add-on's badge. Outside the settings form, and
     * none of the controls has a name, so nothing here is ever submitted.
     */
    private function renderPaidFeatures(): void
    {
        $locked = Menu::lockedFeatures();
        if ($locked === array()) {
            return;
        }
        $this->openSection('paid', __('OwnerTrail Pro and Agency', 'ownertrail'), __('Separate add-ons, coming soon. Everything above stays free and complete; these settings arrive with the add-on that provides them.', 'ownertrail'));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PaidFeatures::settings() escapes every value it interpolates; pre-escaped by contract.
        echo PaidFeatures::settings($locked);
        $this->closeSection();
    }

    private function renderExternalServices(): void
    {
        $this->openSection('external-services', __('What this plugin sends, and where', 'ownertrail'));
        echo '<p>' . esc_html__('Only the slug of each installed plugin is sent, to two wordpress.org endpoints: the plugin information API and the plugin SVN repository.', 'ownertrail') . '</p>';
        echo '<p>' . esc_html__('Email alerts are off by default. Turning on "Email alerts" above makes this site email plugin findings — including plugin slugs, severities, finding descriptions, and the name of this site — to the address configured here whenever new findings appear. Nothing else leaves this site: there is no telemetry and no analytics.', 'ownertrail') . '</p>';
        $this->closeSection();
    }

    private function renderResetForm(): void
    {
        $this->openSection('reset', __('Reset', 'ownertrail'), __('This cannot be undone. Everything OwnerTrail has learned about your plugins is deleted and rebuilt from the next scan.', 'ownertrail'));
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(Actions::ACTION_RESET);
        echo '<input type="hidden" name="action" value="' . esc_attr(Actions::ACTION_RESET) . '">';
        printf(
            '<p><label for="ownertrail-confirm">%s</label> <input type="text" id="ownertrail-confirm" name="confirm" value="" autocomplete="off" placeholder="RESET"></p>',
            esc_html__('Type RESET to confirm:', 'ownertrail')
        );
        submit_button(__('Delete all OwnerTrail data', 'ownertrail'), 'button-link button-link-delete', 'submit', false);
        echo '</form>';
        $this->closeSection();
    }
}
