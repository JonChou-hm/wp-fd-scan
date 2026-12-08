<?php

namespace Builderius\Bundle\ThemeBundle\Hook;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class AfterSetupThemeHook extends AbstractFilter
{
    private BuilderiusRuntimeObjectCache $cache;

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args): void
    {
        global $wp_filter;
        foreach ($wp_filter as $fName => $fHook) {
            $this->processHook($fName, sprintf('%s_before', $fName));
        }
        //$this->processHook('wp_head', 'wp_head_before');
        //$this->processHook('wp_footer', 'wp_footer_before');
    }

    private function processHook(string $hookName, string $cacheKey): void
    {
        global $wp_filter;

        // A snapshot of the hook as it stood when the theme began loading, or false when the
        // hook did not exist yet — in which case everything on it now is new. The cache
        // clones on the way in and on the way out, so this is a copy, not the live hook.
        $before = $this->cache->get($cacheKey);
        $after = $wp_filter[$hookName];
        $diff = [];
        foreach ($after->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $name => $callback) {
                if (isset($before->callbacks[$priority][$name])) {
                    continue;
                }

                if (!$this->isThemeOwned($callback)) {
                    continue;
                }

                $diff[$priority][$name] = $callback;
            }
        }
        $this->cache->delete($cacheKey);
        if (!empty($diff)) {
            $this->cache->set(sprintf('theme_%s_filters', $hookName), $diff);
        }
    }

    /**
     * Whether a callback was written by the active theme.
     *
     * Registering during the window says *when* a callback appeared, which is only a proxy
     * for who wrote it — and not always a true one. Anything that happens to initialise while
     * the theme is loading is caught by the same net: WordPress builds its locale switcher in
     * exactly that gap, so `WP_Locale_Switcher::filter_locale` was being taken off `locale`
     * and `determine_locale` on every page Builderius handled, and `switch_to_locale()`
     * quietly stopped working there.
     *
     * Reflection answers the question the window was approximating: the file a callback is
     * defined in, and so who wrote it.
     *
     * A callback we cannot place is left alone. Failing that way round costs a theme hook
     * that keeps running; failing the other way costs somebody else's, which is how the
     * locale bug happened.
     *
     * @param array $callback
     * @return bool
     */
    private function isThemeOwned(array $callback): bool
    {
        $function = $callback['function'] ?? null;

        try {
            if ($function instanceof \Closure) {
                $reflection = new \ReflectionFunction($function);
            } elseif (is_array($function) && isset($function[0], $function[1])) {
                $reflection = new \ReflectionMethod(
                    is_object($function[0]) ? get_class($function[0]) : (string) $function[0],
                    (string) $function[1]
                );
            } elseif (is_string($function) && strpos($function, '::') !== false) {
                $reflection = new \ReflectionMethod($function);
            } elseif (is_string($function)) {
                if (!function_exists($function)) {
                    return false;
                }
                $reflection = new \ReflectionFunction($function);
            } elseif (is_object($function) && method_exists($function, '__invoke')) {
                $reflection = new \ReflectionMethod($function, '__invoke');
            } else {
                return false;
            }
        } catch (\Throwable $e) {
            return false;
        }

        $file = $this->canonicalPath($reflection->getFileName());
        if ($file === '') {
            // No file at all: a function built into PHP, which no theme wrote.
            return false;
        }

        // Parent and child, so a child theme's own functions.php is covered as well.
        foreach ([get_template_directory(), get_stylesheet_directory()] as $directory) {
            $root = $this->canonicalPath($directory);
            if ($root !== '' && strpos($file, $root . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * A path both sides of a comparison can agree on.
     *
     * Reflection always reports a resolved path, while the theme directory is whatever
     * WordPress was configured with — which may carry `..` segments or be a symlink, as it
     * is under a symlinked theme or a mapped development checkout. Comparing the two as
     * given silently answers "not the theme" for every callback the theme registered.
     *
     * @param string|false|null $path
     * @return string
     */
    private function canonicalPath($path): string
    {
        if (!is_string($path) || $path === '') {
            return '';
        }

        $resolved = realpath($path);

        return wp_normalize_path($resolved !== false ? $resolved : $path);
    }
}