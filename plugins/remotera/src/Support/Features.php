<?php
declare(strict_types=1);
namespace Remotera\Agent\Support;

/**
 * Paket yetenekleri (2026-11-20).
 *
 * İki dağıtım iki farklı **fiziksel** pakettir:
 *
 *   - **Izleme sürümü** (WordPress.org dizini, slug `remotera`): yalnız okuma. Yönetim
 *     komutları, yedek motoru, güncelleme motoru, sertleştirme yazımı ve onarım **pakette
 *     yoktur**. Bu yüzden WordPress.org'un "uzaktan yönetim" şartı doğmaz.
 *   - **Tam ajan** (panelden kurulur, slug `remotera-agent`): hepsi vardır.
 *
 * Sınıf, dosya varlığına bakar; **davranış** yalnız bu sınıf üzerinden dallanır. Bir
 * yeteneğe bağlı kod, yetenek yokken çağrılmaz — "kapalı ama yüklü" bir yol bırakılmaz.
 *
 * `class_exists` çağrıları **kendi autoloader'ımızı** tetikler; sınıf yoksa `false` döner ve
 * hiçbir uyarı üretmez (bkz. `Autoloader::register`).
 */
final class Features
{
    /**
     * Uzaktan yönetim komutları bu pakette var mı?
     *
     * Ölçüt `AdminRegistry`dir: yönetim komutlarının kaydı onunla birlikte paketlenir.
     *
     * @return bool
     */
    public static function hasRemoteAdministration()
    {
        return class_exists('Remotera\\Agent\\Commands\\AdminRegistry');
    }

    /**
     * Yedek/geri yükleme motoru var mı?
     *
     * @return bool
     */
    public static function hasBackups()
    {
        return class_exists('Remotera\\Agent\\Backup\\A5Services');
    }

    /**
     * Güncelleme motoru var mı?
     *
     * @return bool
     */
    public static function hasUpdates()
    {
        return class_exists('Remotera\\Agent\\Update\\UpdatePreflight');
    }

    /**
     * Bütünlük onarımı var mı?
     *
     * @return bool
     */
    public static function hasRepair()
    {
        return class_exists('Remotera\\Agent\\Integrity\\WpRepairer');
    }
}
