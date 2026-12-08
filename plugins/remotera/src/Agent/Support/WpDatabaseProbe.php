<?php
declare(strict_types=1);

namespace Remotera\Agent\Agent\Support;

/**
 * `$wpdb` üzerinden **izinli** şema istatistikleri ([`03`] §6.2 `database` bloğu; [`04`] §8).
 *
 * Bu sınıfın tek işi, veritabanı hakkında **sayı** toplamaktır; hiçbir sorgu satır verisi
 * döndürmez. Sorgular `QUERIES` içinde **beyaz listededir** ve test bu listeyi denetler:
 *
 *   - `SELECT *` **yasak** (içerik/kullanıcı verisi çekilmez),
 *   - yalnız `information_schema` / `SHOW TABLE STATUS` / `COUNT(*)` / `SUM(LENGTH(option_value))`
 *     biçimindeki toplama sorguları izinlidir,
 *   - kullanıcı tablosuna (`users`, `usermeta`) **hiç** dokunulmaz.
 *
 * **`$wpdb` enjekte edilir:** testler gerçek bir veritabanı olmadan sorgu setini ve
 * davranışı ölçebilsin diye (ve sahadaki `$wpdb` globaline bağımlılık tek noktada kalsın).
 */
final class WpDatabaseProbe implements DatabaseProbe
{
    /**
     * İzinli sorgu kümesi — blok kataloğunun istediği **yedi** istatistiğin tamamı.
     *
     * Sorgu metinlerindeki `%s`/`%d` **yer tutucudur** ve `sprintf` ile doldurulur (yalnız
     * tablo adı, zaman damgası ve autoload değer listesi; **sabit SQL parçaları** sorgu
     * metnindedir).
     *
     * @var array<string, string>
     */
    private static $queries = array(
        'server' => 'SELECT VERSION() AS version',
        'size' => 'SELECT SUM(data_length + index_length) AS bytes FROM information_schema.TABLES WHERE table_schema = DATABASE()',
        'tables' => 'SELECT COUNT(*) AS total FROM information_schema.TABLES WHERE table_schema = DATABASE()',
        /*
         * **F16 — autoload sözlüğü.** WordPress 6.6+ `on` / `off` / `auto-on` / `auto-off`
         * yazar; `yes` yalnız eski satırlarda kalır. Tek değerli yüklem (`autoload = 'yes'`)
         * canlı sitede **0 satır** döndürüyordu (gerçek: 117 satır / 50.395 bayt).
         *
         * İkinci `%s` **değer listesidir** ve sabit değildir: çekirdek,
         * `wp_autoload_values_to_autoload()` içinde `wp_autoload_values_to_autoload` süzgecini
         * uygular ve siteler bu listeyi **daraltabilir** ("can only be used to remove autoload
         * values"). Sabit liste yazmak, süzgeç uygulayan bir sitede **fazla** saymak demekti.
         * Liste çalışma anında `effectiveAutoloadValues()` ile çözülür; SQL parçası yine
         * buradadır.
         */
        'autoload' => "SELECT SUM(LENGTH(option_value)) AS bytes, COUNT(*) AS total FROM %s WHERE autoload IN (%s)",
        'revisions' => "SELECT COUNT(*) AS total FROM %s WHERE post_type = 'revision'",
        /*
         * `LIKE` desenindeki son `%` **joker**dir, `sprintf` yer tutucusu değil. Sorgu
         * `sprintf`ten geçtiği için literal `%` **`%%`** yazılır; aksi hâlde `sprintf`
         * sondaki `%` + sonraki karakteri biçim belirteci sanar (PHP 8: `ValueError`,
         * PHP 7.4: `Warning` + `false` → sorgu metni kaybolur).
         */
        'expired_transients' => "SELECT COUNT(*) AS total FROM %s WHERE option_name LIKE '\\_transient\\_timeout\\_%%' AND option_value < %d",
        'largest_table' => 'SELECT table_name AS name, (data_length + index_length) AS bytes FROM information_schema.TABLES WHERE table_schema = DATABASE() ORDER BY (data_length + index_length) DESC LIMIT 1',
    );

    /**
     * Çekirdeğin **kendi** autoload sözlüğü — `wp_autoload_values_to_autoload()`
     * (`wp-includes/option.php`, WP 6.6+): `yes`, `on`, `auto-on`, `auto`.
     *
     * `off`/`auto-off` autoload'lu **değildir**; listeye girmez. Sıra çekirdeğinkiyle aynıdır
     * (sorgu metni bu yüzden kararlıdır).
     *
     * @var list<string>
     */
    private static $defaultAutoloadValues = array('yes', 'on', 'auto-on', 'auto');

    /**
     * @var object|null `$wpdb` benzeri nesne
     */
    private $wpdb;

    /**
     * Test/ölçüm dikişi: **etkin** autoload sözlüğü. `null` ise sözlük çalışma anında
     * (`apply_filters`) çözülür; dizi verilirse doğrudan o kullanılır.
     *
     * @var list<string>|null
     */
    private $autoloadValues;

    /**
     * @param object|null        $wpdb
     * @param list<string>|null  $autoloadValues
     */
    public function __construct($wpdb = null, $autoloadValues = null)
    {
        if ($wpdb === null && isset($GLOBALS['wpdb'])) {
            $wpdb = $GLOBALS['wpdb'];
        }

        $this->wpdb = $wpdb;
        $this->autoloadValues = is_array($autoloadValues) ? array_values($autoloadValues) : null;
    }

    /**
     * Beyaz liste — test bu listeyi denetler.
     *
     * @return array<string, string>
     */
    public static function queries()
    {
        return self::$queries;
    }

    /**
     * Çekirdeğin varsayılan autoload sözlüğü (süzgeç uygulanmamış hâli).
     *
     * @return list<string>
     */
    public static function defaultAutoloadValues()
    {
        return self::$defaultAutoloadValues;
    }

    /**
     * @return string|null
     */
    public function server()
    {
        $version = $this->scalar('version', self::$queries['server']);

        return $version === null ? null : 'MySQL '.$version;
    }

    /**
     * @return string|null
     */
    public function version()
    {
        return $this->scalar('version', self::$queries['server']);
    }

    /**
     * @return int|null
     */
    public function sizeBytes()
    {
        return $this->intOrNull($this->scalar('bytes', self::$queries['size']));
    }

    /**
     * @return int|null
     */
    public function tableCount()
    {
        return $this->intOrNull($this->scalar('total', self::$queries['tables']));
    }

    /**
     * Autoload'lu seçeneklerin toplam baytı (`SUM(LENGTH(option_value))`).
     *
     * Etkin sözlük **boşsa** sorgu hiç gönderilmez ve `null` döner: "0 bayt" demek, süzgeçle
     * autoload kapatılmış bir sitede **uydurma** bir ölçüm olurdu.
     *
     * @return int|null
     */
    public function autoloadBytes()
    {
        $query = $this->autoloadQuery();

        if ($query === null) {
            return null;
        }

        return $this->intOrNull($this->scalar('bytes', $query));
    }

    /**
     * Autoload'lu seçeneklerin **sayısı**.
     *
     * **F16 (b) — ölçülen hata.** Bu metot satır anahtarı olarak `autoload_total` arıyordu;
     * SQL alias'ı `total`dır (`bytes` değil). `firstScalar()` eşleşme bulamayınca **ilk**
     * skalere düşüyordu, yani sayaç yerine **bayt** dönüyordu (`{"bytes":"48850","total":"100"}`
     * → `'48850'`). Artık alias **açıkça** verilir ve bulunamazsa `null` döner.
     *
     * @return int|null
     */
    public function autoloadCount()
    {
        $query = $this->autoloadQuery();

        if ($query === null) {
            return null;
        }

        return $this->intOrNull($this->scalar('total', $query));
    }

    /**
     * @return int|null
     */
    public function revisionsCount()
    {
        return $this->intOrNull($this->scalar('total', sprintf(self::$queries['revisions'], $this->table('posts'))));
    }

    /**
     * @return int|null
     */
    public function expiredTransientsCount()
    {
        return $this->intOrNull($this->scalar('total', sprintf(self::$queries['expired_transients'], $this->table('options'), time())));
    }

    /**
     * @return array{name: string, bytes: int}|null
     */
    public function largestTable()
    {
        $row = $this->row('largest_table', self::$queries['largest_table']);

        if (! is_array($row) || ! isset($row['name'])) {
            return null;
        }

        return array(
            'name' => (string) $row['name'],
            'bytes' => (int) (isset($row['bytes']) ? $row['bytes'] : 0),
        );
    }

    /**
     * Autoload sorgusunu biçimlendirir: tablo adı **ve etkin autoload sözlüğü**.
     *
     * **F17 — süzgeç uygulanır, çekirdek fonksiyonuna bağlanılmaz.** Çekirdek,
     * `wp_autoload_values_to_autoload()` içinde `wp_autoload_values_to_autoload` süzgecini
     * uygular; o fonksiyon yalnız `wp-includes/option.php` yüklüyken tanımlıdır ve ajan onu
     * **çağırmaz** — çağırsaydı sınıf, `$wpdb` dışında bir WordPress sembolüne bağlanır ve
     * test sırasında "tanımlı ama fırlatan" bir taklit (Brain Monkey) bıraktığı için hata
     * **test sırasına** bağlı olurdu. Süzgeç **kendimiz** uygularız; adı ve varsayılan
     * listesi çekirdeğinkiyle birebir aynıdır.
     *
     * Etkin sözlük boşsa/bozuksa `null` döner: ölçüm yapılmaz ("eksik veri sağlıklı sayılmaz").
     *
     * @return string|null
     */
    private function autoloadQuery()
    {
        $values = $this->effectiveAutoloadValues();

        if ($values === null) {
            return null;
        }

        return sprintf(self::$queries['autoload'], $this->table('options'), $this->sqlValueList($values));
    }

    /**
     * Etkin autoload sözlüğü: enjekte edilen liste ya da süzgeçten geçmiş çekirdek listesi.
     *
     * @return list<string>|null `null` = ölçülemez (boş ya da güvenli olmayan değer)
     */
    private function effectiveAutoloadValues()
    {
        $values = $this->autoloadValues === null
            ? $this->filteredAutoloadValues()
            : $this->autoloadValues;

        return $this->sanitizeAutoloadValues($values);
    }

    /**
     * `wp_autoload_values_to_autoload` süzgecini **kendimiz** uygular (F17).
     *
     * `apply_filters` yüklü değilse (saf birim testi, WordPress dışı bağlam) varsayılan liste
     * döner. Süzgeç dizi dışında bir şey döndürürse yine varsayılanlar kullanılır.
     *
     * @return array<mixed>
     */
    private function filteredAutoloadValues()
    {
        $values = self::$defaultAutoloadValues;

        if (! function_exists('apply_filters')) {
            return $values;
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Çekirdeğin kendi süzgeci okunuyor, tanımlanmıyor.
        $filtered = apply_filters('wp_autoload_values_to_autoload', $values);

        return is_array($filtered) ? array_values($filtered) : $values;
    }

    /**
     * Sözlüğü SQL'e güvenle gömülebilir hâle getirir.
     *
     * Çekirdek belgesi süzgecin listeyi yalnız **daraltabileceğini** söyler; yine de değerler
     * dışarıdan gelir. Güvenli olmayan (tırnak/boşluk/kaçış taşıyan) ya da boş bir liste
     * görülürse `null` döner: sorgu **hiç** gönderilmez, alanlar `missing[]`e yazılır.
     * Sessizce varsayılana dönmek, süzgeci yok sayıp **yanlış** saymak olurdu.
     *
     * @param mixed $values
     * @return list<string>|null
     */
    private function sanitizeAutoloadValues($values)
    {
        if (! is_array($values) || $values === array()) {
            return null;
        }

        $clean = array();

        foreach ($values as $value) {
            if (! is_string($value) || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
                return null;
            }

            if (! in_array($value, $clean, true)) {
                $clean[] = $value;
            }
        }

        return $clean === array() ? null : $clean;
    }

    /**
     * SQL `IN (...)` listesi — değerler `sanitizeAutoloadValues()`ten geçtiği için yalnız
     * harf/rakam/`_`/`-` taşır; tırnak kaçışı gerekmez.
     *
     * @param list<string> $values
     * @return string
     */
    private function sqlValueList(array $values)
    {
        return "'".implode("', '", $values)."'";
    }

    /**
     * `$wpdb->prefix` ile tablo adı (`%s` yer tutucusu **sorgu** içinde kalır, değer değil).
     *
     * @param string $suffix
     * @return string
     */
    private function table($suffix)
    {
        $prefix = is_object($this->wpdb) && isset($this->wpdb->prefix) ? (string) $this->wpdb->prefix : 'wp_';

        return $prefix.$suffix;
    }

    /**
     * Tek değer dönen sorgu. `$wpdb->get_var` **kullanılmaz**: o metot satır verisi de
     * döndürebilir; burada amaç sorgu setini daraltmaktır.
     *
     * @param string $column Sorgunun **alias**ı (`AS total`, `AS bytes`); tahmin edilmez.
     * @param string $query
     * @return string|null
     */
    private function scalar($column, $query)
    {
        if (! is_object($this->wpdb) || ! method_exists($this->wpdb, 'get_row')) {
            return null;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Sorgu bu sınıfın içinde sabit SQL parçalarından kurulur; çağıranlar yalnız sayısal LIMIT ve sabit tablo adları geçirir.
        $row = $this->wpdb->get_row($query, defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');

        return $this->columnValue($row, $column);
    }

    /**
     * @param string $key
     * @param string $query
     * @return array<string, mixed>|null
     */
    private function row($key, $query)
    {
        if (! is_object($this->wpdb) || ! method_exists($this->wpdb, 'get_row')) {
            return null;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Sorgu bu sınıfın içinde sabit SQL parçalarından kurulur; çağıranlar yalnız sayısal LIMIT ve sabit tablo adları geçirir.
        $row = $this->wpdb->get_row($query, defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');

        return is_array($row) ? $row : null;
    }

    /**
     * Sorgu sonucundan **istenen alias**ın değerini alır.
     *
     * **F16 (b) — "ilk skalere düşme" kaldırıldı.** Önceki sürüm, alias bulunamayınca
     * satırdaki **ilk** skalere dönüyordu; `autoloadCount()` `autoload_total` aradığı için
     * sayaç yerine **bayt** dönüyordu ve blok yine `ok` diyordu. Artık alias yoksa `null`
     * döner: alan `missing[]`e yazılır, yani eksik veri **sağlıklı sayılmaz**.
     *
     * @param mixed  $row
     * @param string $column
     * @return string|null
     */
    private function columnValue($row, $column)
    {
        if (is_scalar($row)) {
            return (string) $row;
        }

        if (! is_array($row)) {
            return null;
        }

        if (isset($row[$column]) && is_scalar($row[$column])) {
            return (string) $row[$column];
        }

        return null;
    }

    /**
     * @param string|null $value
     * @return int|null
     */
    private function intOrNull($value)
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
