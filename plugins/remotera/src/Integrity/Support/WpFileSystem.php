<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity\Support;

/**
 * Gerçek dosya sistemi erişimi (`md5_file`, `RecursiveDirectoryIterator`).
 *
 * **Bellek sabittir:** dizin ağacı yinelemeli (iterator) gezilir, tüm liste belleğe
 * alınmaz — paylaşımlı hostingde 2.000+ dosyalık çekirdek ağacı için bu şarttır.
 *
 * `md5_file` WordPress'in checksum biçimidir (`md5`), `sha256` **değil**: harita MD5
 * taşır ve farklı algoritma karşılaştırmayı anlamsız kılardı.
 */
final class WpFileSystem implements FileSystem
{
    public function exists($absolutePath)
    {
        return is_file((string) $absolutePath);
    }

    public function md5($absolutePath)
    {
        $path = (string) $absolutePath;

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $hash = @md5_file($path);

        return is_string($hash) ? $hash : null;
    }

    public function size($absolutePath)
    {
        $path = (string) $absolutePath;

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $size = @filesize($path);

        return is_int($size) ? $size : null;
    }

    public function filesUnder($absoluteDirectory)
    {
        return $this->collect((string) $absoluteDirectory, true);
    }

    public function filesIn($absoluteDirectory)
    {
        return $this->collect((string) $absoluteDirectory, false);
    }

    /**
     * @param string $directory
     * @param bool   $recursive
     * @return list<string>
     */
    private function collect($directory, $recursive)
    {
        if (! is_dir($directory) || ! is_readable($directory)) {
            return array();
        }

        if ($recursive && class_exists('RecursiveDirectoryIterator')) {
            $files = array();
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $files[] = $file->getPathname();
                }
            }

            sort($files, SORT_STRING);

            return $files;
        }

        $files = array();
        $handle = @opendir($directory);

        if ($handle === false) {
            return array();
        }

        while (($entry = readdir($handle)) !== false) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = rtrim($directory, '/').'/'.$entry;

            if (! $recursive && is_file($path)) {
                $files[] = $path;
            }
        }

        closedir($handle);
        sort($files, SORT_STRING);

        return $files;
    }
}
