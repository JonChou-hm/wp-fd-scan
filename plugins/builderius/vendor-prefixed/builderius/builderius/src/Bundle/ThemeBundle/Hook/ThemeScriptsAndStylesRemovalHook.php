<?php

namespace Builderius\Bundle\ThemeBundle\Hook;

use _WP_Dependency;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Bundle\TemplateBundle\Event\AssetRemovalEvent;
use Builderius\Bundle\TemplateBundle\Model\BuilderiusTemplateInterface;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;
use Builderius\Swoop\Bundle\KernelBundle\EventDispatcher\EventDispatcher;

class ThemeScriptsAndStylesRemovalHook extends AbstractAction
{
    private const CONFLICTING_PLUGINS = [
        'oxygen',
        'breakdance',
        'etch',
    ];

    private const CONFLICTING_INLINE_CLASSES = [
        'Etch\Assets\Styles\StyleLoader',
    ];

    private BuilderiusRuntimeObjectCache $cache;

    private EventDispatcher $eventDispatcher;

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    public function setEventDispatcher(EventDispatcher $eventDispatcher): static
    {
        $this->eventDispatcher = $eventDispatcher;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args): void
    {
        if (isset($_POST['builderius-applicant-data']) && isset($_POST['disable_theme']) && $_POST['disable_theme'] === "false") {
            return;
        }

        $template = $this->cache->get('builderius_builder_inner_preview_template');
        if ($template instanceof BuilderiusTemplateInterface && $template->getType() == 'hook') {
            return;
        }

        $themeName = get_option('stylesheet');

        $this->removeEnqueuedAssets($themeName);
        $this->removeConflictingInlineHooks();
        $this->removeCachedThemeHooks();
    }

    private function removeEnqueuedAssets(string $themeName): void
    {
        global $wp_scripts;
        foreach ($wp_scripts->queue as $script) {
            if (isset($wp_scripts->registered[$script]) && $this->shouldRemoveAsset($wp_scripts->registered[$script]->src, $script, $themeName)) {
                $event = new AssetRemovalEvent('script', $script, true);
                $this->eventDispatcher->dispatch($event, 'asset_removal');
                if (true === $event->getResult()) {
                    wp_deregister_script($script);
                }
            }
        }

        global $wp_styles;
        foreach ($wp_styles->queue as $style) {
            if (isset($wp_styles->registered[$style]) && $this->shouldRemoveAsset($wp_styles->registered[$style]->src, $style, $themeName)) {
                $event = new AssetRemovalEvent('style', $style, true);
                $this->eventDispatcher->dispatch($event, 'asset_removal');
                if (true === $event->getResult()) {
                    wp_dequeue_style($style);
                }
            }
        }
    }

    private function shouldRemoveAsset(string $src, string $handle, string $themeName): bool
    {
        // Only this site's own assets. The tests below match on a PATH, and a
        // path means nothing without knowing whose server it is on: an imported
        // page's stylesheet at
        // https://example.com/wp-content/themes/theirs/style.css is not this
        // site's theme, it is content the user asked to bring in. Matching it
        // stripped the whole design out of every imported WordPress page - in the
        // builder and the preview, which is the only place this hook runs.
        if (!$this->isLocalAsset($src)) {
            return false;
        }

        if (str_contains($src, 'wp-content/themes') || str_contains($handle, $themeName)) {
            return true;
        }

        foreach (self::CONFLICTING_PLUGINS as $plugin) {
            if (str_contains($src, 'wp-content/plugins/' . $plugin)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Is this asset served by this site?
     *
     * A relative or root-relative src is, by definition. An absolute one is only
     * if its host matches, compared without the scheme so that a site reached over
     * https does not disown its own http-registered assets.
     */
    private function isLocalAsset(string $src): bool
    {
        $host = wp_parse_url($src, PHP_URL_HOST);
        if (empty($host)) {
            return true;
        }

        $siteHost = wp_parse_url((string) home_url(), PHP_URL_HOST);

        return is_string($siteHost) && strcasecmp((string) $host, $siteHost) === 0;
    }

    private function removeConflictingInlineHooks(): void
    {
        foreach (self::CONFLICTING_INLINE_CLASSES as $className) {
            if (!class_exists($className)) {
                continue;
            }
            $this->removeHookByClassName('wp_head', $className);
            $this->removeHookByClassName('wp_footer', $className);
        }
    }

    private function removeHookByClassName(string $hookName, string $className): void
    {
        global $wp_filter;
        if (!isset($wp_filter[$hookName])) {
            return;
        }

        $toRemove = [];
        foreach ($wp_filter[$hookName]->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                if (
                    is_array($callback['function']) &&
                    isset($callback['function'][0]) &&
                    is_object($callback['function'][0]) &&
                    get_class($callback['function'][0]) === $className
                ) {
                    $toRemove[] = ['function' => $callback['function'], 'priority' => $priority];
                }
            }
        }

        foreach ($toRemove as $item) {
            remove_action($hookName, $item['function'], $item['priority']);
        }
    }

    private function removeCachedThemeHooks(): void
    {
        foreach (['wp_head', 'wp_footer'] as $hookName) {
            $cachedFilters = $this->cache->get(sprintf('theme_%s_filters', $hookName));
            if (!is_array($cachedFilters)) {
                continue;
            }
            foreach ($cachedFilters as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    remove_action($hookName, $callback['function'], $priority);
                }
            }
        }
    }
}