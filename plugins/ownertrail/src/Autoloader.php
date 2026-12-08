<?php
namespace OwnerTrail;

defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class Autoloader
{
    /**
     * The namespace root, trailing separator included.
     *
     * Both the prefix test and the substr offset below derive from this
     * one constant. They used to be a string literal and a hardcoded 4 --
     * strlen("PTW\\") -- so renaming the namespace parsed cleanly and
     * then failed at runtime with every class reported "not found".
     */
    const PREFIX = __NAMESPACE__ . "\\";

    /** @var string */
    private $baseDir;

    public function __construct(string $baseDir)
    {
        $this->baseDir = rtrim($baseDir, '/\\');
    }

    public function register(): void
    {
        spl_autoload_register(array($this, 'load'));
    }

    public function load(string $class): void
    {
        if (strpos($class, self::PREFIX) !== 0) {
            return;
        }

        $relative = substr($class, strlen(self::PREFIX));
        if (strpos($relative, '..') !== false) {
            return;
        }

        $path = $this->baseDir . '/' . str_replace('\\', '/', $relative) . '.php';

        if (!is_file($path)) {
            return;
        }

        // Belt and braces beyond the '..' rejection above: refuse to
        // require anything whose resolved real path escapes $baseDir.
        // Silent return, never a thrown exception -- an autoloader that
        // throws breaks class_exists() for every caller.
        $realBaseDir = realpath($this->baseDir);
        $realPath = realpath($path);

        if ($realBaseDir === false || $realPath === false) {
            return;
        }

        if (strpos($realPath, $realBaseDir . DIRECTORY_SEPARATOR) !== 0) {
            return;
        }

        require_once $path;
    }
}
