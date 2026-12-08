<?php
declare(strict_types=1);
namespace Remotera\Agent;

/**
 * PSR-4 autoloader — `vendor/` dağıtılmadığı için eklentinin kendi yükleyicisi
 * ([`05`](../../docs/architecture/05-conventions.md) §8.3).
 *
 * **Neden Composer'ın autoloader'ı kullanılmaz:** eklenti WordPress kurulumuna kopyalanır
 * ve orada `vendor/` yoktur; geliştirme bağımlılıklarını (PHPUnit, Brain Monkey) üretime
 * taşımak da yanlış olurdu. Composer yalnız **test** ortamında devrededir.
 *
 * **Neden `spl_autoload_register` ve `class_exists` kontrolü:** aynı sınıf adı iki kez
 * kaydedilirse PHP hata verir; eklenti bir kez yüklenmeli ama yükleyici çağrısı
 * birden fazla yerden gelebilir (test bootstrap'ı + eklenti bootstrap'ı).
 *
 * Sözleşme: `Remotera\Agent\Agent\Support\Environment` → `<baseDir>/Agent/Support/Environment.php`.
 * Eşleşmeyen sınıf adları **sessizce** yok sayılır (başka bir autoloader'ın alanı olabilir).
 */
final class Autoloader
{
    /**
     * @var array<string, string> Önek → taban dizin
     */
    private static $prefixes = array();

    /**
     * Bir PSR-4 öneki kaydeder.
     *
     * @param string $prefix  Sınıf öneki (`Remotera\Agent\`)
     * @param string $baseDir Bu öneke karşılık gelen dizin
     */
    public static function register($prefix, $baseDir)
    {
        $prefix = ltrim($prefix, '\\');
        $baseDir = rtrim($baseDir, '/\\').'/';

        self::$prefixes[$prefix] = $baseDir;

        if (! self::isRegistered()) {
            spl_autoload_register(array(__CLASS__, 'load'));
        }
    }

    /**
     * Sınıfı yükler. Bulunamazsa **hiçbir şey yapmaz** (başka yükleyiciler devrede olabilir).
     *
     * @param string $class Tam nitelikli sınıf adı
     */
    public static function load($class)
    {
        foreach (self::$prefixes as $prefix => $baseDir) {
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                continue;
            }

            $relative = substr($class, strlen($prefix));
            $path = $baseDir.str_replace('\\', '/', $relative).'.php';

            if (is_file($path)) {
                require_once $path;
            }

            return;
        }
    }

    /**
     * Testler için: kayıtlı önekleri döner.
     *
     * @return array<string, string>
     */
    public static function prefixes()
    {
        return self::$prefixes;
    }

    private static function isRegistered()
    {
        foreach (spl_autoload_functions() ?: array() as $callback) {
            if (is_array($callback) && $callback === array(__CLASS__, 'load')) {
                return true;
            }
        }

        return false;
    }
}
