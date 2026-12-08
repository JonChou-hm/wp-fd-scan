<?php
/**
 * @package SendigramMail
 */

declare(strict_types=1);

namespace SendigramMail;

/**
 * Minimal PSR-4 autoloader: the SendigramMail\ namespace maps to the src/ directory.
 */
class Autoloader
{
    /** @var string Namespace prefix with a trailing backslash. */
    private $prefix;

    /** @var string Base class directory with a trailing separator. */
    private $baseDir;

    public function __construct(string $baseDir, string $prefix = 'SendigramMail\\')
    {
        $this->prefix = $prefix;
        $this->baseDir = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR;
    }

    /**
     * Registers the autoloader on the SPL stack.
     */
    public function register(): void
    {
        spl_autoload_register([$this, 'loadClass']);
    }

    /**
     * Loads the class file when it belongs to our namespace.
     */
    public function loadClass(string $class): void
    {
        $len = strlen($this->prefix);
        if (strncmp($this->prefix, $class, $len) !== 0) {
            return;
        }

        $relative = substr($class, $len);
        $file = $this->baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
}
