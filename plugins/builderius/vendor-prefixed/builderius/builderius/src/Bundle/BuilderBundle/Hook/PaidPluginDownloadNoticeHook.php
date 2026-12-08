<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

/**
 * Tells an admin whose site has just arrived here from the pre-split pair that the plugin
 * their licence pays for has to be downloaded once, by hand.
 *
 * THE ONE MOMENT THIS EXISTS FOR. A site running the old `builderius` + `builderius-pro`
 * pair updates the free half from wordpress.org, like any other plugin. That update brings
 * the single plugin - and the old paid half goes on running beside it, which it can,
 * because a pre-split paid plugin ships no kernel of its own and takes the one the free
 * plugin provides. Nothing breaks and nothing is switched off; the site simply has no idea
 * that the plugin its licence now covers exists.
 *
 * It cannot be an update: the plugin they need has a different folder, and WordPress only
 * ever updates a plugin in place. So the admin fetches it once, and from then on it updates
 * itself like anything else.
 *
 * This is the only channel that reaches those sites. A notice shipped in the paid plugin
 * would only appear once they had already installed it, which is too late to be the
 * instruction.
 *
 * Nothing here names a tier. The plugin that was superseded is read from the app's own
 * `Replaces` header and reported by its own `Plugin Name`, which is how this package stays
 * ignorant of what sits above it.
 */
class PaidPluginDownloadNoticeHook extends AbstractAction
{
    /** Per user: one admin dismissing it should not decide for their colleagues. */
    const DISMISSED_META = 'builderius_paid_plugin_notice_dismissed';

    const DISMISS_ARG = 'builderius-paid-plugin-notice-dismiss';

    const ACCOUNT_URL = 'https://my.builderius.io/';

    private string $pluginFile = 'builderius/builderius.php';

    /** @var string the superseded plugin's name, once one is found */
    private string $supersededName = '';

    public function setPluginFile(string $pluginFile): static
    {
        $this->pluginFile = $pluginFile;

        return $this;
    }

    public function getFunction(...$args)
    {
        if (!current_user_can('install_plugins')) {
            return;
        }

        $this->consumeDismissal();

        if (get_user_meta(get_current_user_id(), self::DISMISSED_META, true)) {
            return;
        }

        $superseded = $this->preSplitPaidPlugin();
        if ($superseded === null) {
            return;
        }

        $this->supersededName = $superseded;

        add_action('admin_notices', [$this, 'printNotice']);
        add_action('network_admin_notices', [$this, 'printNotice']);
    }

    /**
     * The pre-split paid Builderius plugin running beside this one, if there is one.
     *
     * Recognised by its own headers, so nothing here names a tier: a paid plugin from
     * before the split declares **BuilderiusMinVersion** - the free plugin it needs - and
     * carries no `Edition`, which only the single plugins have. Together those two say
     * "a Builderius plugin of the previous generation" without this package knowing what
     * sits above it.
     *
     * ACTIVE, not merely installed. The two run side by side quite happily, so an
     * installed-but-inactive copy is one the admin has already set aside and does not need
     * telling about. Once they install the plugin their licence covers, it outranks this
     * one, the guard switches this off, and the notice goes with it.
     *
     * @return string|null its display name
     */
    private function preSplitPaidPlugin(): ?string
    {
        $active = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }

        foreach ($active as $plugin) {
            if ($plugin === $this->pluginFile || !is_file(WP_PLUGIN_DIR . '/' . $plugin)) {
                continue;
            }

            $header = get_file_data(WP_PLUGIN_DIR . '/' . $plugin, [
                'name' => 'Plugin Name',
                'edition' => 'Edition',
                'needsFree' => 'BuilderiusMinVersion',
            ]);

            if ($header['needsFree'] === '' || $header['edition'] !== '') {
                continue;
            }

            return $header['name'] !== '' ? $header['name'] : dirname($plugin);
        }

        return null;
    }

    /** A nonced link rather than JavaScript: the notice must survive with scripts blocked. */
    private function consumeDismissal(): void
    {
        if (empty($_GET[self::DISMISS_ARG])) {
            return;
        }
        if (!wp_verify_nonce((string) $_GET[self::DISMISS_ARG], self::DISMISS_ARG)) {
            return;
        }

        update_user_meta(get_current_user_id(), self::DISMISSED_META, '1');
    }

    public function printNotice(): void
    {
        $dismissUrl = wp_nonce_url(
            add_query_arg(self::DISMISS_ARG, '1', (string) ($_SERVER['REQUEST_URI'] ?? admin_url())),
            self::DISMISS_ARG,
            self::DISMISS_ARG
        );

        /*
         * The cross in the corner is WordPress's own `.notice-dismiss`, which core styles
         * and positions for us - but as a LINK, not the button `is-dismissible` adds. That
         * button is JavaScript, and it only hides the notice for the rest of the page: the
         * next screen would show it again. This one carries the nonce, so the dismissal is
         * recorded, and it works with scripts blocked. `is-dismissible` is therefore
         * deliberately NOT set - with it, core would add its own button beside this one and
         * the notice would wear two crosses. The padding and positioning it would have
         * brought are declared here instead; `text-decoration` because core styles
         * `.notice-dismiss` for a button, so the admin's own link underline would otherwise
         * run under the glyph.
         */
        printf(
            '<div class="notice notice-warning" style="position:relative;padding-right:38px;">'
            . '<p><strong>%s</strong></p>'
            . '<p>%s</p>'
            . '<ol style="margin:0 0 1em 2em;list-style:decimal;"><li>%s</li><li>%s</li></ol>'
            . '<p>%s</p>'
            . '<p><a class="button button-primary" href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>'
            . '<a class="notice-dismiss" style="text-decoration:none;box-shadow:none;" href="%s">'
            . '<span class="screen-reader-text">%s</span></a>'
            . '</div>',
            esc_html__('Every Builderius tier is now installed as a single plugin', 'builderius'),
            esc_html(sprintf(
                /* translators: %s: the name of the paid plugin the site is still running. */
                __(
                    'You no longer need Builderius and %s installed together. Your site keeps working, but for this one-time switch you have to install the new plugin yourself. After that, it will update automatically.',
                    'builderius'
                ),
                $this->supersededName
            )),
            esc_html__('Download your plugin below.', 'builderius'),
            wp_kses(
                __(
                    'Go to <strong>Plugins → Add New → Upload Plugin</strong>, upload it and click <strong>Activate</strong>.',
                    'builderius'
                ),
                ['strong' => []]
            ),
            esc_html__(
                'The old plugins will turn off automatically, and your licence key, templates and settings stay as they are. Once you have checked that everything works, you can delete the old plugins.',
                'builderius'
            ),
            esc_url(self::ACCOUNT_URL),
            esc_html__('Download your plugin', 'builderius'),
            esc_url($dismissUrl),
            esc_html__('Dismiss this notice', 'builderius')
        );
    }
}
