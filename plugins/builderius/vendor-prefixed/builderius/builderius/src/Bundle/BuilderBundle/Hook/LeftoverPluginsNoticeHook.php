<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Bootstrap\BuilderiusPlugins;
use Builderius\Bundle\BuilderBundle\Helper\LeftoverPlugins;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

/**
 * Tells the admin about the Builderius plugins a site has moved on from (see
 * LeftoverPlugins), once the plugin it runs now has booted. They have already been
 * deactivated — by the guard, or by the tier switch — and are left installed: removing them
 * is the admin's choice, made on the Plugins screen.
 *
 * Lives in the free package because it is the plugin a site lands on that reports them, and
 * that plugin need not ship the package that moved it.
 *
 * The notice is shown once for each set of leftovers on every admin screen, and on the
 * Plugins screen for as long as any remain.
 */
class LeftoverPluginsNoticeHook extends AbstractAction
{
    /** The leftovers the admin has already been told about. */
    const NOTIFIED_OPTION = 'builderius_leftover_plugins_notified';

    private string $pluginFile = 'builderius/builderius.php';

    private array $lines = [];

    public function setPluginFile(string $pluginFile): static
    {
        $this->pluginFile = $pluginFile;

        return $this;
    }

    public function getFunction(...$args)
    {
        if (!current_user_can('delete_plugins')) {
            return;
        }

        $active = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }
        $switch = get_option(BuilderiusPlugins::SWITCH_OPTION);
        $switch = is_array($switch) ? $switch : null;
        $switchedHere = $switch !== null && ($switch['state'] ?? null) === 'switched' && ($switch['to'] ?? null) === $this->pluginFile;

        // The plugin the site switched from is gone: nothing about the switch is left to report.
        if ($switchedHere && BuilderiusPlugins::header((string) ($switch['from'] ?? '')) === null) {
            update_option(BuilderiusPlugins::SWITCH_OPTION, array_merge($switch, ['state' => 'done']));
            $switchedHere = false;
            $switch = null;
        }

        $leftovers = LeftoverPlugins::find(
            $this->pluginFile,
            BuilderiusPlugins::header($this->pluginFile)['replaces'] ?? [],
            $active,
            $switch,
            static fn(string $file): ?string => BuilderiusPlugins::header($file)['edition'] ?? null,
            static fn(string $folder): bool => is_link(WP_PLUGIN_DIR . '/' . $folder)
        );
        if (empty($leftovers)) {
            delete_option(self::NOTIFIED_OPTION);

            return;
        }
        sort($leftovers);

        global $pagenow;
        if (($pagenow ?? null) !== 'plugins.php') {
            if (get_option(self::NOTIFIED_OPTION) === $leftovers) {
                return;
            }
            update_option(self::NOTIFIED_OPTION, $leftovers, false);
        }

        $toName = BuilderiusPlugins::header($this->pluginFile)['name'] ?? 'Builderius';
        $names = [];
        $preSplit = false;
        foreach ($leftovers as $file) {
            $header = BuilderiusPlugins::header($file);
            $names[] = ($header['name'] ?? '') !== '' ? $header['name'] : dirname($file);
            $preSplit = $preSplit || ($header['edition'] ?? null) === '';
        }

        $switchedFrom = $switchedHere ? (string) ($switch['from'] ?? '') : '';
        if ($switchedFrom !== '' && in_array($switchedFrom, $leftovers, true)) {
            $this->lines[] = esc_html(sprintf(
                /* translators: 1: the plugin the site left, 2: the plugin it runs now. */
                __('%1$s is now %2$s. Your licence, templates and settings came with it.', 'builderius'),
                BuilderiusPlugins::header($switchedFrom)['name'] ?? $switchedFrom,
                $toName
            ));
        } elseif ($preSplit) {
            $this->lines[] = esc_html(sprintf(
                /* translators: %s: the plugin the site runs now. */
                __('%s is now a single plugin.', 'builderius'),
                $toName
            ));
        }
        $pluginsScreen = is_multisite() ? network_admin_url('plugins.php') : admin_url('plugins.php');
        $this->lines[] = sprintf(
            /* translators: 1: plugin names, 2: link to the Plugins screen. */
            esc_html(_n(
                '%1$s has been deactivated and is no longer needed. You can delete it on the %2$s.',
                '%1$s have been deactivated and are no longer needed. You can delete them on the %2$s.',
                count($names),
                'builderius'
            )),
            esc_html(implode(' and ', $names)),
            sprintf('<a href="%s">%s</a>', esc_url($pluginsScreen), esc_html__('Plugins screen', 'builderius'))
        );

        add_action('admin_notices', [$this, 'printNotice']);
        add_action('network_admin_notices', [$this, 'printNotice']);
    }

    public function printNotice(): void
    {
        if (!empty($this->lines)) {
            printf('<div class="notice notice-info is-dismissible"><p>%s</p></div>', implode('</p><p>', $this->lines));
        }
    }
}
