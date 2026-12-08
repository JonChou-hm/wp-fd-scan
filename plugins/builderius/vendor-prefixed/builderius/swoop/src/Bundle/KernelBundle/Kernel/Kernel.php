<?php

namespace Builderius\Swoop\Bundle\KernelBundle\Kernel;

use Builderius\Swoop\Bundle\KernelBundle\Bundle\BundleInterface;
use Builderius\Swoop\Bundle\KernelBundle\Provider\PluginsVersionsProvider;
use Builderius\Symfony\Bridge\ProxyManager\LazyProxy\PhpDumper\ProxyDumper;
use Builderius\Symfony\Component\Config\ConfigCache;
use Builderius\Symfony\Component\DependencyInjection\Compiler\MergeExtensionConfigurationPass;
use Builderius\Symfony\Component\DependencyInjection\ContainerBuilder;
use Builderius\Symfony\Component\DependencyInjection\ContainerInterface;
use Builderius\Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Builderius\Symfony\Component\DependencyInjection\Dumper\XmlDumper;
use Builderius\Symfony\Component\Filesystem\Filesystem;
use Builderius\Symfony\Component\Yaml\Yaml;
class Kernel
{
    /**
     * @var bool
     */
    protected $debug;
    /**
     * @var array
     */
    private static $freshCache = [];
    /**
     * @var string
     */
    protected $pluginBaseName;
    /**
     * @var string
     */
    protected $pluginName;
    /**
     * @var array
     */
    protected $rootDirs = [];
    /**
     * @var ContainerInterface
     */
    protected $container;
    /**
     * @var BundleInterface[]
     */
    protected $bundles = [];
    /**
     * Plugin files that own bundles: every owner for a plugin that is its own code base,
     * and in package mode only the extension plugins that joined through the root-dir
     * hook (e.g. `my-addon/my-addon.php`). The packages are in `$packages`.
     *
     * @var array
     */
    protected $plugins = [];
    /**
     * Prefix of the `<prefix>_add_root_dir` filter extension plugins hook to add their
     * bundles. The plugin's own name, or in package mode the first package's, so one name
     * serves every plugin assembled from the same packages.
     *
     * @var string
     */
    protected $rootDirHookPrefix;
    /**
     * @var bool
     */
    protected $booted = \false;
    /**
     * The packages this plugin is assembled from, keyed by package name:
     * `['path' => ..., 'url' => ..., 'version' => ...]`. Empty for a plugin that is its
     * own single code base.
     *
     * @var array
     */
    protected $packages = [];
    /**
     * Without `$packages`, the plugin is one code base: its file is whoever constructed
     * the kernel, its bundles live in its own `src/`, and every bundle belongs to it.
     *
     * With `$packages`, the plugin is assembled from packages and bundles belong to the
     * package that holds them, not to the plugin. That distinction is persisted: a
     * bundle's owner names its `<owner>_loaded_migrations_version` option and its key in
     * every saved config's `version` map, so a package must keep its name whichever
     * plugin it ships in. Swoop's own bundles go with the first package, as they went
     * with the single plugin before.
     *
     * @param bool $debug
     * @param string|null $pluginFile absolute path of the plugin's main file
     * @param array $packages
     */
    public function __construct($debug = \false, ?string $pluginFile = null, array $packages = [])
    {
        $this->debug = $debug;
        $pluginRootFile = $pluginFile ?? debug_backtrace(2, 3)[0]['file'];
        $this->pluginBaseName = plugin_basename($pluginRootFile);
        $this->pluginName = explode('/', $this->pluginBaseName)[0];
        $this->packages = $packages;
        $this->rootDirHookPrefix = empty($packages) ? $this->pluginName : (string) array_key_first($packages);
        $r = new \ReflectionObject($this);
        $swoopRoot = realpath(dirname($r->getFileName(), 3) . '/../..');
        if (empty($packages)) {
            $this->rootDirs[$this->pluginBaseName][] = realpath(sprintf('%s/src', dirname($pluginRootFile)));
            $this->rootDirs[$this->pluginBaseName][] = $swoopRoot;
            return;
        }
        foreach ($packages as $name => $package) {
            $this->rootDirs[$name][] = realpath(sprintf('%s/src', $package['path']));
        }
        $this->rootDirs[array_key_first($packages)][] = $swoopRoot;
    }
    /**
     * @return string
     */
    public function getPluginName()
    {
        return $this->pluginName;
    }
    /**
     * The plugin's main file relative to the plugins directory, e.g. `my-plugin/my-plugin.php`.
     *
     * @return string
     */
    public function getPluginBaseName()
    {
        return $this->pluginBaseName;
    }
    /**
     * @return array
     */
    public function getPackages()
    {
        return $this->packages;
    }
    /**
     * Versions the kernel already knows, so nothing has to read them from a plugin
     * header: one per package, plus the plugin file itself. Empty without packages.
     *
     * @return array
     */
    protected function getKnownVersions()
    {
        if (empty($this->packages)) {
            return [];
        }
        $versions = [];
        foreach ($this->packages as $name => $package) {
            $versions[$name] = $package['version'];
        }
        $versions[$this->pluginBaseName] = reset($this->packages)['version'];
        return $versions;
    }
    /**
     * @return array
     */
    public function getRootDirs()
    {
        return apply_filters(sprintf('%s_add_root_dir', $this->rootDirHookPrefix), $this->rootDirs);
    }
    public function registerBundles()
    {
        foreach ($this->collectBundles() as $class => $params) {
            // A package's bundles belong to the package, listed in kernel.packages.
            if (!isset($this->packages[$params['plugin']]) && !in_array($params['plugin'], $this->plugins)) {
                $this->plugins[] = $params['plugin'];
            }
            /** @var BundleInterface $bundle */
            $bundle = new $class($params['plugin']);
            $this->bundles[$bundle->getName()] = $bundle;
        }
    }
    /**
     * @return array
     */
    public function collectBundles()
    {
        $files = $this->findBundles($this->getRootDirs());
        $bundles = [];
        foreach ($files as $plugin => $pluginFiles) {
            foreach ($pluginFiles as $file) {
                $import = Yaml::parse(file_get_contents($file), Yaml::PARSE_CONSTANT);
                if (!empty($import)) {
                    if (!empty($import['bundles'])) {
                        $bundles = array_merge($bundles, $this->getBundlesMapping($import['bundles'], $plugin));
                    }
                }
            }
        }
        uasort($bundles, [$this, 'compareBundles']);
        return $bundles;
    }
    /**
     * @param array $a
     * @param array $b
     *
     * @return int
     */
    public function compareBundles($a, $b)
    {
        $p1 = (int) $a['priority'];
        $p2 = (int) $b['priority'];
        if ($p1 === $p2) {
            // bundles with the same priority are sorted alphabetically
            return strcasecmp((string) $a['name'], (string) $b['name']);
        }
        // sort be priority
        return $p1 < $p2 ? -1 : 1;
    }
    /**
     * Finds all .../Resource/config/bundles.yml in given root folders
     *
     * @param array $roots
     *
     * @return array
     */
    protected function findBundles($roots = [])
    {
        $paths = [];
        foreach ($roots as $plugin => $pluginRoots) {
            foreach ($pluginRoots as $root) {
                if (!is_dir($root)) {
                    continue;
                }
                $root = realpath($root);
                $dir = new \RecursiveDirectoryIterator($root, \FilesystemIterator::FOLLOW_SYMLINKS | \FilesystemIterator::SKIP_DOTS);
                $filter = new \RecursiveCallbackFilterIterator($dir, function (\SplFileInfo $current) use (&$paths, $plugin) {
                    if (!$current->getRealPath()) {
                        return \false;
                    }
                    $fileName = strtolower($current->getFilename());
                    if ($fileName === 'tests' || $current->isFile()) {
                        return \false;
                    }
                    if (!is_dir($current->getPathname() . '/Resources')) {
                        return \true;
                    } else {
                        $file = $current->getPathname() . '/Resources/config/bundles.yml';
                        if (is_file($file)) {
                            $paths[$plugin][] = $file;
                        }
                        return \false;
                    }
                });
                $iterator = new \RecursiveIteratorIterator($filter);
                $iterator->rewind();
            }
        }
        return $paths;
    }
    /**
     * @param array $bundles
     * @param string $plugin
     *
     * @return array
     */
    protected function getBundlesMapping(array $bundles, $plugin)
    {
        $result = [];
        foreach ($bundles as $bundle) {
            $priority = 0;
            if (is_array($bundle)) {
                $class = $bundle['name'];
                $priority = isset($bundle['priority']) ? (int) $bundle['priority'] : 0;
            } else {
                $class = $bundle;
            }
            $result[$class] = ['name' => $class, 'priority' => $priority, 'plugin' => $plugin];
        }
        return $result;
    }
    /**
     * @return array
     */
    public function getBundles()
    {
        return $this->bundles;
    }
    /**
     * @inheritDoc
     */
    public function getBundle($name)
    {
        if (!isset($this->bundles[$name])) {
            throw new \InvalidArgumentException(sprintf('Bundle "%s" does not exist or it is not enabled.
                     Maybe you forgot to add it in the registerBundles() method of your %s.php file?', $name, get_class($this)));
        }
        return $this->bundles[$name];
    }
    /**
     * Gets a new ContainerBuilder instance used to build the service container.
     *
     * @return ContainerBuilder
     */
    protected function getContainerBuilder()
    {
        return new ContainerBuilder();
    }
    /**
     * @return ContainerBuilder
     */
    protected function buildContainer()
    {
        $container = $this->getContainerBuilder();
        $extensions = [];
        foreach ($this->bundles as $bundle) {
            if ($extension = $bundle->getContainerExtension()) {
                $container->registerExtension($extension);
                $extension->load([], $container);
                //$extensions[] = $extension->getAlias();
            }
        }
        foreach ($this->bundles as $bundle) {
            $bundle->build($container);
        }
        // ensure these extensions are implicitly loaded
        $container->getCompilerPassConfig()->setMergePass(new MergeExtensionConfigurationPass($extensions));
        return $container;
    }
    /**
     * Gets the container's base class.
     *
     * All names except Container must be fully qualified.
     *
     * @return string
     */
    protected function getContainerBaseClass()
    {
        return 'Container';
    }
    /**
     * Initializes the service container.
     *
     * The cached version of the service container is used when fresh, otherwise the
     * container is built.
     */
    protected function initializeContainer()
    {
        $cacheValidForPluginsVersions = \false;
        $prefix = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', explode('\\', get_class($this)))[0]);
        $fs = new Filesystem();
        $knownVersions = $this->getKnownVersions();
        $plugins = $this->plugins;
        if (!empty($knownVersions)) {
            // The plugin file is not a bundle owner, but its activation and
            // deactivation are what must clear the cache below.
            $plugins[] = $this->pluginBaseName;
        }
        $currentPluginsVersions = (new PluginsVersionsProvider($plugins, $knownVersions))->getPluginsVersions();
        $cacheDir = sprintf('%s/%s/cache', wp_upload_dir()['basedir'], $prefix);
        $class = 'SwoopCachedContainer';
        $cache = new ConfigCache($cacheDir . '/' . $class . '.php', $this->debug);
        $cachePath = $cache->getPath();
        foreach ($currentPluginsVersions as $plugin => $version) {
            if (strpos($plugin, '/') !== \false) {
                register_activation_hook(sprintf('%s/%s', wp_normalize_path(WP_PLUGIN_DIR), $plugin), function () use ($cacheDir, $fs) {
                    try {
                        if (is_dir($cacheDir)) {
                            $fs->remove($cacheDir);
                        }
                        wp_clean_plugins_cache();
                    } catch (\Throwable $e) {
                    }
                });
                register_deactivation_hook(sprintf('%s/%s', wp_normalize_path(WP_PLUGIN_DIR), $plugin), function () use ($cacheDir, $fs) {
                    try {
                        if (is_dir($cacheDir)) {
                            $fs->remove($cacheDir);
                        }
                    } catch (\Throwable $e) {
                    }
                });
            }
        }
        $cachedPluginsVersions = json_decode(get_option($prefix . 'cached-plugin-versions'), \true);
        if ($currentPluginsVersions === $cachedPluginsVersions) {
            $cacheValidForPluginsVersions = \true;
        } else {
            try {
                if (is_dir($cacheDir)) {
                    $fs->remove($cacheDir);
                }
            } catch (\Throwable $e) {
            }
        }
        // Silence E_WARNING to ignore "include" failures - don't use "@" to prevent silencing fatal errors
        $errorLevel = error_reporting(\E_ALL ^ \E_WARNING);
        try {
            if (file_exists($cachePath) && is_object($this->container = include $cachePath) && (!$this->debug || (self::$freshCache[$cachePath] ?? $cache->isFresh())) && $cacheValidForPluginsVersions === \true) {
                self::$freshCache[$cachePath] = \true;
                $this->container->set('kernel', $this);
                // SYMFONY SELF-HEALING: Validate container consistency to detect namespace mismatches
                if (!$this->validateContainerConsistency($cacheDir, $fs)) {
                    // Container namespace mismatch detected - force regeneration
                    $this->container = null;
                    \error_reporting($errorLevel);
                    // Continue to regeneration logic below
                } else {
                    \error_reporting($errorLevel);
                    return;
                }
            }
        } catch (\Throwable $e) {
        }
        $oldContainer = is_object($this->container) ? new \ReflectionClass($this->container) : $this->container = null;
        try {
            is_dir($cacheDir) ?: mkdir($cacheDir, 0777, \true);
            if ($lock = fopen($cachePath . '.lock', 'w')) {
                flock($lock, \LOCK_EX | \LOCK_NB, $wouldBlock);
                if (!flock($lock, $wouldBlock ? \LOCK_SH : \LOCK_EX)) {
                    fclose($lock);
                    $lock = null;
                } elseif (!file_exists($cachePath) || !is_object($this->container = include $cachePath)) {
                    $this->container = null;
                } elseif (!$oldContainer || get_class($this->container) !== $oldContainer->name) {
                    flock($lock, \LOCK_UN);
                    fclose($lock);
                    $this->container->set('kernel', $this);
                    return;
                }
            }
        } catch (\Throwable $e) {
        } finally {
            error_reporting($errorLevel);
        }
        if ($collectDeprecations = $this->debug && !defined('PHPUNIT_COMPOSER_INSTALL')) {
            $collectedLogs = [];
            $previousHandler = set_error_handler(function ($type, $message, $file, $line) use (&$collectedLogs, &$previousHandler) {
                if (\E_USER_DEPRECATED !== $type && \E_DEPRECATED !== $type) {
                    return $previousHandler ? $previousHandler($type, $message, $file, $line) : \false;
                }
                if (isset($collectedLogs[$message])) {
                    ++$collectedLogs[$message]['count'];
                    return null;
                }
                $backtrace = debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, 5);
                // Clean the trace by removing first frames added by the error handler itself.
                for ($i = 0; isset($backtrace[$i]); ++$i) {
                    if (isset($backtrace[$i]['file'], $backtrace[$i]['line']) && $backtrace[$i]['line'] === $line && $backtrace[$i]['file'] === $file) {
                        $backtrace = array_slice($backtrace, 1 + $i);
                        break;
                    }
                }
                $collectedLogs[$message] = ['type' => $type, 'message' => $message, 'file' => $file, 'line' => $line, 'trace' => [$backtrace[0]], 'count' => 1];
                return null;
            });
        }
        try {
            $container = null;
            $container = $this->buildContainer();
            $container->set('kernel', $this);
            $container->setParameter('kernel.packages', array_keys($this->packages));
            $container->setParameter('kernel.plugins', $this->plugins);
            $container->setParameter('kernel.plugin_file', $this->pluginBaseName);
            $container->setParameter('kernel.known_versions', $this->getKnownVersions());
            $container->compile();
        } finally {
            if ($collectDeprecations) {
                restore_error_handler();
                file_put_contents($cacheDir . '/' . $class . 'Deprecations.log', serialize(array_values($collectedLogs)));
                file_put_contents($cacheDir . '/' . $class . 'Compiler.log', null !== $container ? implode("\n", $container->getCompiler()->getLog()) : '');
            }
        }
        $this->dumpContainer($cache, $container, $class, $this->getContainerBaseClass());
        if ($lock) {
            flock($lock, \LOCK_UN);
            fclose($lock);
        }
        $this->container = require $cachePath;
        $this->container->set('kernel', $this);
        update_option($prefix . 'cached-plugin-versions', json_encode($currentPluginsVersions));
        if ($oldContainer && get_class($this->container) !== $oldContainer->name) {
            // Because concurrent requests might still be using them,
            // old container files are not removed immediately,
            // but on a next dump of the container.
            static $legacyContainers = [];
            $oldContainerDir = dirname($oldContainer->getFileName());
            $legacyContainers[$oldContainerDir . '.legacy'] = \true;
            foreach (glob(dirname($oldContainerDir) . \DIRECTORY_SEPARATOR . '*.legacy', \GLOB_NOSORT) as $legacyContainer) {
                if (!isset($legacyContainers[$legacyContainer]) && @unlink($legacyContainer)) {
                    (new Filesystem())->remove(substr($legacyContainer, 0, -7));
                }
            }
            touch($oldContainerDir . '.legacy');
        }
    }
    /**
     * Validates container consistency to detect namespace mismatches.
     * This implements Symfony's self-healing container pattern.
     */
    protected function validateContainerConsistency(string $cacheDir, Filesystem $fs): bool
    {
        if (!$this->container) {
            return \false;
        }
        try {
            // Test container integrity by attempting to load a known service
            // Use event_dispatcher as it's consistently available in Symfony containers
            $this->container->get('event_dispatcher');
            return \true;
        } catch (\Throwable $e) {
            $errorMessage = $e->getMessage();
            // Detect namespace mismatch errors
            if (\strpos($errorMessage, 'Failed opening required') !== \false || \strpos($errorMessage, 'include_path') !== \false || \strpos($errorMessage, 'Container') !== \false) {
                // Log the namespace mismatch for debugging
                \error_log(\sprintf('Builderius Container Namespace Mismatch Detected: %s. Triggering container regeneration.', $errorMessage));
                // Force container regeneration by removing cache directory
                try {
                    if (\is_dir($cacheDir)) {
                        $fs->remove($cacheDir);
                    }
                } catch (\Throwable $cleanupException) {
                    // If cleanup fails, log but continue - the regeneration will still work
                    \error_log('Builderius Container Cache Cleanup Warning: ' . $cleanupException->getMessage());
                }
                return \false;
            }
            // Re-throw other types of exceptions as they indicate different issues
            throw $e;
        }
    }
    /**
     * @inheritDoc
     */
    protected function dumpContainer(ConfigCache $cache, ContainerBuilder $container, $class, $baseClass)
    {
        // cache the container
        $dumper = new PhpDumper($container);
        if (class_exists('Builderius\ProxyManager\Configuration') && class_exists('Builderius\Symfony\Bridge\ProxyManager\LazyProxy\PhpDumper\ProxyDumper')) {
            $dumper->setProxyDumper(new ProxyDumper());
        }
        $content = $dumper->dump(['class' => $class, 'base_class' => $baseClass, 'file' => $cache->getPath(), 'as_files' => \true, 'debug' => $this->debug, 'build_time' => $container->hasParameter('kernel.container_build_time') ? $container->getParameter('kernel.container_build_time') : time()]);
        $rootCode = array_pop($content);
        $dir = dirname($cache->getPath()) . '/';
        $fs = new Filesystem();
        foreach ($content as $file => $code) {
            $fs->dumpFile($dir . $file, $code);
            @chmod($dir . $file, 0666 & ~umask());
        }
        $legacyFile = dirname($dir . $file) . '.legacy';
        if (file_exists($legacyFile)) {
            @unlink($legacyFile);
        }
        $cache->write($rootCode, $container->getResources());
        if ($this->debug === \true) {
            $prefix = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', explode('\\', get_class($this)))[0]);
            $cacheDir = sprintf('%s/%s/cache/', wp_upload_dir()['basedir'], $prefix);
            $class = 'SwoopCachedContainer';
            $xmlCache = new ConfigCache($cacheDir . '/' . $class . '.xml', \false);
            $xmlCache->write((new XmlDumper($container))->dump(), $container->getResources());
        }
    }
    /**
     * @return ContainerInterface
     */
    public function getContainer()
    {
        return $this->container;
    }
    /**
     * Boots the current kernel.
     */
    public function boot()
    {
        if (\true === $this->booted) {
            return;
        }
        // register bundles
        $this->registerBundles();
        // init container
        $this->initializeContainer();
        foreach ($this->getBundles() as $bundle) {
            $bundle->setContainer($this->container);
            $bundle->boot();
        }
        $this->booted = \true;
    }
}
