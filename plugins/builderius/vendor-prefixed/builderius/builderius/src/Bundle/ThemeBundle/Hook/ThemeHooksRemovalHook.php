<?php

namespace Builderius\Bundle\ThemeBundle\Hook;

use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class ThemeHooksRemovalHook extends AbstractAction
{
    /**
     * @var BuilderiusRuntimeObjectCache
     */
    private $cache;

    /**
     * One of 'allow', 'landmarks' or 'all'.
     *
     * @var string
     */
    private $foreignChromePolicy = 'allow';

    /**
     * How much of a third party's page furniture the rendered document will carry.
     *
     * 'allow'      — everything, as WordPress intended.
     * 'landmarks'  — everything except structural landmarks. On a page whose structure
     *                Builderius owns, another layer printing its own <header> or <footer>
     *                is duplicating the template; a cookie notice or a chat widget is the
     *                site owner's business and stays.
     * 'all'        — nothing visible at all. Only inside the canvas, where there is no
     *                visitor to consent to anything and everything but the template
     *                misrepresents what is being designed.
     *
     * @param string $policy
     * @return $this
     */
    public function setForeignChromePolicy(string $policy)
    {
        $this->foreignChromePolicy = $policy;

        return $this;
    }

    /**
     * @param BuilderiusRuntimeObjectCache $cache
     * @return $this
     */
    private ?ContainerInterface $container = null;

    private ?array $ownRoots = null;

    public function setContainer(ContainerInterface $container)
    {
        $this->container = $container;
    }

    public function setCache(BuilderiusRuntimeObjectCache $cache)
    {
        $this->cache = $cache;

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        if (isset($_POST['builderius-applicant-data']) && isset($_POST['disable_theme']) && $_POST['disable_theme'] === "false") {
            return;
        }
        global $wp_filter;
        foreach ($wp_filter as $fName => $fHook) {
            $cachedHooks = $this->cache->get(sprintf('theme_%s_filters', $fName));
            if (false !== $cachedHooks) {
                foreach ($cachedHooks as $priority => $callbacks) {
                    foreach ($callbacks as $callback) {
                        remove_action($fName, $callback['function'], $priority);
                    }
                }
            }
        }

        $this->claimDocument();

        if ($this->foreignChromePolicy !== 'allow') {
            $this->suppressForeignChrome();
        }
    }

    /**
     * Keep third-party page furniture out of the canvas without silencing them entirely.
     *
     * `wp_footer` carries two different kinds of thing: the scripts and styles a page needs
     * in order to work, and markup that draws something on it. A module in the canvas may
     * depend on the first — a shortcode whose init script prints there — so removing a
     * plugin's callbacks outright would break templates in the editor that render correctly
     * on the front end.
     *
     * There is no way to know which kind a callback is without running it, so each one is
     * run into a buffer of its own and judged on what it actually produced. Scripts, styles,
     * link and meta tags, noscript, templates and comments go through; anything that would
     * draw does not.
     *
     * @return void
     */
    private function suppressForeignChrome(): void
    {
        global $wp_filter;

        foreach (['wp_body_open', 'wp_footer'] as $hook) {
            if (!isset($wp_filter[$hook])) {
                continue;
            }

            // Snapshot: the loop re-registers callbacks as it goes.
            $callbacks = $wp_filter[$hook]->callbacks;

            foreach ($callbacks as $priority => $registered) {
                $foreign = [];
                foreach ($registered as $id => $callback) {
                    $file = $this->callbackFile($callback);
                    // Core, PHP itself, ours, or something we cannot place: leave it.
                    if ($file !== null && !$this->mayRewriteDocument($file)) {
                        $foreign[$id] = $file;
                    }
                }

                if (!$foreign) {
                    continue;
                }

                // Rebuild the whole priority in place. Re-registering only the foreign ones
                // would move them behind their neighbours, and callbacks sharing a priority
                // are ordered by registration.
                foreach ($registered as $callback) {
                    remove_action($hook, $callback['function'], $priority);
                }

                foreach ($registered as $id => $callback) {
                    $function = $callback['function'];
                    $accepted = (int) ($callback['accepted_args'] ?? 1);

                    if (!isset($foreign[$id])) {
                        add_action($hook, $function, $priority, $accepted);
                        continue;
                    }

                    $file = $foreign[$id];
                    add_action($hook, function (...$args) use ($function, $hook, $file) {
                        $level = ob_get_level();
                        ob_start();
                        $output = '';
                        try {
                            $returned = call_user_func_array($function, $args);
                        } finally {
                            // A callback that leaves its own buffers open — or closes one it
                            // did not open — must not take ours with it. Flushing inward
                            // keeps whatever it wrote, in the order it wrote it.
                            while (ob_get_level() > $level + 1) {
                                ob_end_flush();
                            }
                            if (ob_get_level() === $level + 1) {
                                $output = (string) ob_get_clean();
                            }
                        }

                        if (!$this->isSuppressed($output)) {
                            echo $output;

                            return $returned;
                        }

                        /**
                         * Keep a third party's visible output inside the builder canvas.
                         *
                         * @param bool   $keep
                         * @param string $hook   the hook it was printed on
                         * @param string $file   file the callback is defined in
                         * @param string $output what it printed
                         */
                        if (apply_filters('builderius_keep_foreign_chrome', false, $hook, $file, $output)) {
                            echo $output;
                        }

                        return $returned;
                    }, $priority, $accepted);
                }
            }
        }
    }

    /**
     * Whether this fragment is more than the current policy allows.
     *
     * @param string $output
     * @return bool
     */
    private function isSuppressed(string $output): bool
    {
        if ($this->foreignChromePolicy === 'landmarks') {
            return $this->containsLandmark($output);
        }

        return $this->isVisibleMarkup($output);
    }

    /**
     * Whether a fragment introduces one of the document's structural landmarks.
     *
     * These are the elements that say what a region of the page *is*, and a Builderius
     * template has already said it. Everything a plugin legitimately adds late in a page —
     * a consent notice, a chat launcher, a back-to-top button — is a div, and is untouched.
     *
     * @param string $output
     * @return bool
     */
    private function containsLandmark(string $output): bool
    {
        return (bool) preg_match('#<(?:header|footer|nav|main|aside)\b#i', $output);
    }

    /**
     * Whether a fragment would draw anything.
     *
     * What a page needs in order to work is invisible by nature, so everything invisible is
     * removed and whatever is left is what would have been seen.
     *
     * @param string $output
     * @return bool
     */
    private function isVisibleMarkup(string $output): bool
    {
        if (trim($output) === '') {
            return false;
        }

        $stripped = preg_replace(
            [
                '#<script\b[^>]*>.*?</script>#is',
                '#<style\b[^>]*>.*?</style>#is',
                '#<noscript\b[^>]*>.*?</noscript>#is',
                '#<template\b[^>]*>.*?</template>#is',
                '#<(?:link|meta|base)\b[^>]*>#i',
                '#<!--.*?-->#s',
            ],
            '',
            $output
        );

        return trim((string) $stripped) !== '';
    }

    /**
     * The file a registered callback is defined in, or null when it cannot be placed.
     *
     * @param array $callback
     * @return string|null
     */
    private function callbackFile(array $callback): ?string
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
                    return null;
                }
                $reflection = new \ReflectionFunction($function);
            } elseif (is_object($function) && method_exists($function, '__invoke')) {
                $reflection = new \ReflectionMethod($function, '__invoke');
            } else {
                return null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        $file = $this->canonicalPath($reflection->getFileName());

        return $file === '' ? null : $file;
    }

    /**
     * Builderius is rendering this document, so nothing installed from here on may rewrite it
     * wholesale.
     *
     * The theme is dealt with above by removing its callbacks. A plugin that takes the whole
     * finished page from an output buffer cannot be dealt with that way: PHP exposes a
     * buffer's handler only as a name, never as a callable, so it can be neither inspected
     * nor replaced. Closing the buffer is the only operation available.
     *
     * The moment to do that is the end of `template_redirect`: every such buffer has been
     * opened by then, and none of them has been written to yet, so closing one costs nothing.
     *
     * @return void
     */
    private function claimDocument(): void
    {
        // No re-entry guard: the three registrations of this hook are mutually exclusive by
        // condition, so exactly one of them claims a given request.
        // Buffers already open are none of our business — page caches and gzip open long
        // before `wp`, and they wrap the request rather than rewrite the document.
        $baseline = count(ob_get_status(true));

        add_action('template_redirect', function () use ($baseline): void {
            $this->dismissForeignRewriters($baseline);
        }, PHP_INT_MAX);
    }

    /**
     * Close whole-document rewriters that were installed over this request.
     *
     * Walks down from the top of the stack and stops at the first buffer it must keep, so a
     * buffer is only ever closed while it is the top one. That matters: a handler cannot be
     * reconstructed once its buffer is gone, so anything we are not certain about is left
     * exactly where it is.
     *
     * @param int $baseline number of buffers that were already open when Builderius took over
     * @return void
     */
    private function dismissForeignRewriters(int $baseline): void
    {
        $stack = ob_get_status(true);

        for ($level = count($stack) - 1; $level >= $baseline; $level--) {
            $buffer = $stack[$level];

            // Anything that has already produced output is mid-flight; leave it alone.
            if ((int) ($buffer['buffer_used'] ?? 0) > 0) {
                return;
            }

            if (!($buffer['del'] ?? true)) {
                return;
            }

            $name = (string) ($buffer['name'] ?? '');
            $file = $this->bufferHandlerFile($name);

            if ($this->mayRewriteDocument($file)) {
                return;
            }

            /**
             * Keep a whole-document rewriter that Builderius would otherwise close.
             *
             * @param bool        $keep
             * @param string      $name handler name, as PHP reports it
             * @param string|null $file file the handler is defined in, when resolvable
             */
            if (apply_filters('builderius_keep_output_buffer', false, $name, $file)) {
                return;
            }

            ob_end_clean();

            do_action('builderius_output_buffer_dismissed', $name, $file);
        }
    }

    /**
     * The file a buffer handler is defined in, or null when PHP gives us nothing to go on.
     *
     * `ob_get_status()` reports the handler as a name and nothing else, so a closure is
     * simply `Closure::__invoke` and cannot be traced back to its author.
     *
     * @param string $name
     * @return string|null
     */
    private function bufferHandlerFile(string $name): ?string
    {
        if ($name === '' || $name === 'default output handler') {
            return null;
        }

        try {
            if (strpos($name, '::') === false) {
                if (!function_exists($name)) {
                    return null;
                }
                $file = (new \ReflectionFunction($name))->getFileName();
            } else {
                [$class, $method] = explode('::', $name, 2);
                if ($class === 'Closure' || !class_exists($class) || !method_exists($class, $method)) {
                    return null;
                }
                $file = (new \ReflectionMethod($class, $method))->getFileName();
            }
        } catch (\Throwable $e) {
            return null;
        }

        return is_string($file) && $file !== '' ? $this->canonicalPath($file) : null;
    }

    /**
     * Whether a handler is entitled to rewrite a document Builderius owns.
     *
     * WordPress itself and PHP's own handlers are: `ob_gzhandler` and the buffer configured
     * through `output_buffering` have no file at all, and core's own belong to core.
     * Builderius keeps its own. Everything else is a plugin post-processing a page it did
     * not build.
     *
     * @param string|null $file
     * @return bool
     */
    private function mayRewriteDocument(?string $file): bool
    {
        if ($file === null) {
            return true;
        }

        $abspath = $this->canonicalPath(ABSPATH);
        if (
            strpos($file, $abspath . '/wp-includes/') === 0
            || strpos($file, $abspath . '/wp-admin/') === 0
        ) {
            return true;
        }

        foreach ($this->ownRoots() as $root) {
            if (strpos($file, $root . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where our own code lives: the plugin's folder (its vendor-prefixed holds swoop and the
     * scoped libraries) and each package's real folder — in the monorepo a package is a link
     * into packages/, and Reflection reports the resolved path.
     *
     * @return string[]
     */
    private function ownRoots(): array
    {
        if ($this->ownRoots !== null) {
            return $this->ownRoots;
        }
        $kernel = $this->container ? $this->container->get('kernel') : null;
        $packages = $kernel ? $kernel->getPackages() : [];
        if (empty($packages)) {
            // A plugin that is its own code base: everything is under its folder.
            return $this->ownRoots = [$this->canonicalPath(dirname(__DIR__, 4))];
        }
        $roots = [$this->canonicalPath(WP_PLUGIN_DIR . '/' . dirname($kernel->getPluginBaseName()))];
        foreach ($packages as $package) {
            $roots[] = $this->canonicalPath($package['path']);
        }

        return $this->ownRoots = array_values(array_unique($roots));
    }

    /**
     * A path both sides of a comparison can agree on.
     *
     * Reflection always reports a resolved path, while ABSPATH and the plugin directory are
     * whatever the installation was configured with — which may carry `..` segments or be a
     * symlink, as it is under a mapped development checkout. Comparing the two as given
     * would answer "not ours" for our own handlers.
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

        return rtrim(wp_normalize_path($resolved !== false ? $resolved : $path), '/');
    }
}
