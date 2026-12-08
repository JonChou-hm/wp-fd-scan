<?php
/**
 * ══ EK VERITABANI DOKUMU — RST-206 (denetim 2026-09-02) ═════════════════════════════
 *
 * NEDEN AYRI DOSYA: `class-rest-bridge.php` **kucultme plani altindadir** (ARCH-010,
 * hedef 6.900) ve boyut ratchet'i bu ozelligi oraya yazmayi HAKLI OLARAK reddetti.
 * Kardes dosya `class-rest-guard.php`nin bastaki kurali ayni durumda su cevabi vermisti:
 * *"Tavani yukseltmek ya da borcu ertelemek, kapiyi susturmak olurdu; ayirmak ise dogru
 * olandi."* Ayni yol izlendi — borc ERTELENMEDI, AYIRARAK odendi.
 *
 * NE YAPAR: Pro -> Veritabani sekmesinde tanimlanan EK veritabanlarini dokup arsive
 * `veritabani/<ad>.sql.gz` olarak koyar.
 *
 * ── KAPATTIGI ARIZA ─────────────────────────────────────────────────────────────────
 * Eklentinin Pro sayfasi ek veritabani ekleme akisi sunuyordu (kesif, baglanti testi,
 * sifreli parola saklama) ve `ep_config_summary` bunlari panele YEDEKLEME/GERI YUKLEME
 * HEDEFI olarak bildiriyordu. Ama yedekleyici YALNIZCA WordPress'in kendi `$wpdb`
 * baglantisini dokuyordu: musteri ikinci bir DB ekliyor, panel "2 veritabani" yaziyor,
 * ARSIVDE O VERITABANI YOK. Urunun 1 numarali maliyet sinifi — sessizce eksik yedek,
 * ve kayip ancak felaket gununde gorulur. (Onceki denetimde `WP-106` olarak da olculmustu.)
 *
 * ⚠ IKINCI BIR DOKUM UYGULAMASI YAZILMADI. `ya_dump_db_file()` 141 satirlik, uretimde
 *   sinanmis bir mantik tasiyor (escaping, PK sayfalama, batch, VIEW/TRIGGER/ROUTINE/
 *   EVENT, hata bastirma). WordPress'in `wpdb` sinifi keyfi baglantiyi destekledigi icin
 *   o mantik AYNEN yeniden kullaniliyor; buradaki yeni kod yalnizca BAGLANTI kurar.
 *
 * ⚠ FAIL-SOFT: bir ek DB'ye baglanilamazsa TUR DUSMEZ; eksiklik cagirana yazilir ve
 *   panele `db_skipped` olarak BEYAN EDILIR (WP-603'un e-posta icin kurdugu desenin
 *   aynisi). Sessiz kalmak, tam da bu bulgunun kapatmak icin var oldugu davranis olurdu.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Yedekalma_Db_Extra {

    /**
     * WP-707 (denetim 2026-09-03): EK VERİTABANI TAVANI — TEK KAYNAK.
     * `ep_config_summary()` panele `array_slice($db_names, 0, 50)` ile 50 DB bildiriyor,
     * dökümcü ise burada 20'de kesiyordu. 20'den fazla ek DB tanımlı bir kurulumda panel
     * hedef olarak N tane gösterir, arşive 20 girer ve fazlası `db_skipped`e YAZILMAZ
     * (hiç denenmediği için). Rozet artık bu sabitten türetilir.
     */
    const EK_DB_TAVANI = 20;

    /** Dokulecek EK veritabani hesaplari (sitenin kendi DB'si HARIC), makul tavanla. */
    public static function hesaplar() {
        $cfg = get_option( 'yedekalma_pro_config', [] );
        if ( ! is_array( $cfg ) || empty( $cfg['db_accounts'] ) || ! is_array( $cfg['db_accounts'] ) ) { return []; }
        $out = [];
        foreach ( $cfg['db_accounts'] as $a ) {
            if ( ! is_array( $a ) ) continue;
            $ad = trim( (string) ( isset( $a['name'] ) ? $a['name'] : '' ) );
            if ( $ad === '' || self::kendi_db_mi( $ad ) ) continue;   // kendi DB'si zaten dokuluyor (RST-3910: `Shop` ≠ `shop`)
            $out[] = $a;
            if ( count( $out ) >= self::EK_DB_TAVANI ) break;            // makul tavan (WP-707: TEK KAYNAK)
        }
        return $out;
    }

    /** Kac ek DB hesabi var. (Durum dosyasina SAYI yazilir — parola/kimlik ASLA.) */
    public static function hesap_sayisi() { return count( self::hesaplar() ); }

    /**
     * TEK bir ek veritabanini dok; cagiran indeksle ilerler (bkz. `parcali_dokum`).
     * @return array|null `[ 'name' => ..., 'path' => <gecici .sql.gz> ]` — atlandiysa null.
     */
    public static function dump_index( $i, &$atlananlar ) {
        $liste = self::hesaplar();
        if ( ! isset( $liste[ (int) $i ] ) ) { return null; }
        $a    = $liste[ (int) $i ];
        $ad   = trim( (string) ( isset( $a['name'] ) ? $a['name'] : '' ) );
        $host = trim( (string) ( isset( $a['host'] ) ? $a['host'] : '' ) );
        if ( $host === '' ) { $host = defined( 'DB_HOST' ) ? (string) DB_HOST : 'localhost'; }
        $user = (string) ( isset( $a['user'] ) ? $a['user'] : '' );
        $pass = self::parola( $a );

        // ══ WP-411 (denetim 2026-09-02): "FAIL-SOFT" VAADI ARTIK KODUN YAPTIGI SEY ══════
        // `new \wpdb(...)` yapicisi baglantiyi KENDI ICINDE kurar; duserse `wpdb::bail()`
        // cagirir ve `WP_DEBUG && WP_DEBUG_DISPLAY` acikken `bail()` `wp_die()` eder.
        // `wp_die()` bir `Throwable` DEGILDIR — asagidaki `catch` onu YAKALAMAZ, yani tek bir
        // yanlis ek-DB parolasi TUM yedek istegini oldururdu. `suppress_errors( true )` de
        // yapicidan SONRA cagrildigi icin gec kaliyordu.
        // Artik kimlik ONCE ham `mysqli` ile denenir; dogrulanmadan `new \wpdb` HIC KURULMAZ.
        // (Kalan dar risk: mysqli baglanip wpdb'nin baglanamamasi — ayni kimlikle ayni
        // sunucuya, yani pratikte yalniz anlik bir kesintide.)
        $probe = self::mysqli_ac( $host, $user, $pass, $ad );
        if ( ! $probe ) {
            $atlananlar[] = [ 'db' => $ad, 'error' => 'connect_failed' ];
            return null;
        }
        @mysqli_close( $probe );

        try {
            $handle = new \wpdb( $user, $pass, $ad, $host );
            $handle->suppress_errors( true );
            if ( (string) $handle->get_var( 'SELECT 1' ) !== '1' ) {
                throw new \Exception( 'baglanti dogrulanamadi' );
            }
        } catch ( \Throwable $e ) {
            $atlananlar[] = [ 'db' => $ad, 'error' => 'connect_failed' ];
            return null;
        }

        $tmp = Yedekalma_Rest_Bridge::ya_tempfile_public( 'yedekalma_xdb_', '.sql.gz' );
        if ( ! $tmp ) {   // WP-103: korumasız geçici dizinde ham döküm YAZILMAZ (false döner)
            $atlananlar[] = [ 'db' => $ad, 'error' => 'temp_failed' ];
            return null;
        }
        try {
            Yedekalma_Rest_Bridge::ya_dump_db_file_public( $tmp, $handle );
            return [ 'name' => $ad, 'path' => $tmp ];
        } catch ( \Throwable $e ) {
            @unlink( $tmp );
            $atlananlar[] = [ 'db' => $ad, 'error' => 'dump_failed' ];
        }
        return null;
    }

    /**
     * @param array &$atlananlar Baglanilamayan/dokulemeyen DB'ler buraya YAZILIR (beyan kanali).
     * @return array `[ [ 'name' => ..., 'path' => <gecici .sql.gz> ], ... ]`
     */
    public static function dump( &$atlananlar ) {
        $out = [];
        $atlananlar = [];
        $n = self::hesap_sayisi();
        for ( $i = 0; $i < $n; $i++ ) {
            $bir = self::dump_index( $i, $atlananlar );
            if ( is_array( $bir ) ) { $out[] = $bir; }
        }
        return $out;
    }

    /**
     * ══ WP-401 (denetim 2026-09-02): EK DB DOKUMU ARTIK PANELIN KOSTURDUGU DALDA ═══════
     *
     * RST-206 dokumu YALNIZ `ep_direct_backup()`in PARCASIZ kuyruguna koymustu; panel ise
     * `chunk => 1`i KOSULSUZ gonderiyor (`BackupService`, `$mkWpBody`), yani o kuyruk sahada
     * HIC kosmuyor. Sonuc olculdu: ozellik yayina cikmadan once sifir etkiliydi — musteri
     * panelde "2 veritabani" goruyor, arsivde yalniz WordPress'in kendi dokumu bulunuyordu.
     * Bu, urunun 1 numarali maliyet sinifidir (sessizce eksik yedek).
     *
     * Ilerleme SINIF STATIGINDE DEGIL `$st`de tasinir: parcalar AYRI HTTP istekleridir ve
     * statikler o istekle birlikte olur (ayni tuzak WP-402'de olculdu).
     *
     * Her cagri EN AZ bir DB doker, sonra parca butcesine bakar: boylece ilerleme her turda
     * garantilidir (butce ana tablo dokumunde tukenmis olsa bile tur bosa gitmez) ve tek bir
     * istekte on binlerce satirlik ikinci bir DB'yi dokme riski alinmaz.
     *
     * @return bool true = ek DB fazi BITTI (ya da hic ek DB yok) · false = devam edecek
     */
    public static function parcali_dokum( &$st, $butceBaslangic, $butce ) {
        if ( ! empty( $st['xdb_done'] ) ) { return true; }
        if ( ! isset( $st['xdb_n'] ) ) {
            $st['xdb_n']     = self::hesap_sayisi();
            $st['xdb_i']     = 0;
            $st['xdb_files'] = [];
        }
        while ( (int) $st['xdb_i'] < (int) $st['xdb_n'] ) {
            $atl = [];
            $bir = self::dump_index( (int) $st['xdb_i'], $atl );
            if ( is_array( $bir ) ) { $st['xdb_files'][] = $bir; }
            if ( $atl ) { $st['db_skipped'] = array_merge( (array) ( isset( $st['db_skipped'] ) ? $st['db_skipped'] : [] ), $atl ); }
            $st['xdb_i'] = (int) $st['xdb_i'] + 1;
            if ( ( time() - (int) $butceBaslangic ) >= (int) $butce ) { break; }
        }
        if ( (int) $st['xdb_i'] >= (int) $st['xdb_n'] ) { $st['xdb_done'] = 1; return true; }
        return false;
    }

    /**
     * Ham `mysqli` baglantisi (kimlik dogrulama probu + geri yuklemede HEDEF baglanti).
     * `mysqli_report()` bazi kurulumlarda EXCEPTION kipindedir; hata orada `Throwable`
     * olarak dogar — bu yuzden `try/catch` VE `@` birlikte duruyor.
     * @return \mysqli|null
     */
    private static function mysqli_ac( $host, $user, $pass, $ad ) {
        if ( ! class_exists( '\mysqli' ) || ! function_exists( 'mysqli_init' ) ) { return null; }
        $port = 3306; $soket = null;
        if ( strpos( (string) $host, ':' ) !== false ) {
            list( $h, $x ) = explode( ':', (string) $host, 2 );
            $host = $h;
            if ( ctype_digit( (string) $x ) ) { $port = (int) $x; } else { $soket = $x; }
        }
        try {
            $m = @mysqli_init();
            if ( ! $m ) { return null; }
            @mysqli_options( $m, MYSQLI_OPT_CONNECT_TIMEOUT, 10 );
            if ( ! @mysqli_real_connect( $m, $host, $user, $pass, $ad, $port, $soket ) ) { return null; }
        } catch ( \Throwable $e ) {
            return null;
        }
        @mysqli_set_charset( $m, 'utf8mb4' );
        return $m;
    }

    /**
     * RST-3910 kalıntısı (denetim 2026-10-31) — modül LOGIC-2804 `ya_db_anahtar` ikizi: iki DB adı AYNI DB mi?
     * HAM ad birebir; küçük harfe YALNIZ sunucu `lower_case_table_names≠0` bildirdiyse katlanır (ölçülemezse
     * ham — fazla döküm, yanlış atlama değil). Eskiden `DB_NAME` karşılaştırması harfe duyarsızdı:
     * `DB_NAME=shop` iken ek DB `Shop` (ayrı DB) yedekten DÜŞÜYOR, geri yüklemede `Shop` dökümü sitenin
     * `$wpdb` bağlantısıyla `shop`a YAZILIYORDU.
     * @param bool|null $katla null = sunucudan ölç (önbellekli)
     */
    public static function ayni_db_mi( $a, $b, $katla = null ) {
        $a = trim( (string) $a ); $b = trim( (string) $b );
        if ( $a === '' || $b === '' ) { return false; }
        if ( $katla === null ) { $katla = self::harf_duyarsiz_sunucu(); }
        return $katla ? strtolower( $a ) === strtolower( $b ) : $a === $b;
    }

    /** `$ad` sitenin kendi veritabanı (`DB_NAME`) mı? — `ayni_db_mi` kuralıyla. */
    public static function kendi_db_mi( $ad ) {
        return defined( 'DB_NAME' ) && self::ayni_db_mi( $ad, (string) DB_NAME );
    }

    private static $katla = null;
    /** Sunucu tablo/DB adlarını harfe duyarsız mı tutuyor (`lower_case_table_names≠0`)? Ölçülemezse false. */
    public static function harf_duyarsiz_sunucu() {
        if ( self::$katla === null ) {
            self::$katla = false;
            global $wpdb;
            try {
                $v = ( is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) ) ? $wpdb->get_var( 'SELECT @@lower_case_table_names' ) : null;
                self::$katla = ( $v !== null && $v !== '' && is_numeric( $v ) && (int) $v !== 0 );
            } catch ( \Throwable $e ) { self::$katla = false; }
        }
        return self::$katla;
    }

    /**
     * RST-3910 (modul `ya_db_creds_hedef` ikizi, LOGIC-3826): hedef DB'nin ek DB hesabi. Once HAM ad
     * birebir; kucuk harf eslesme yalniz TEK harf varyanti varken — `Shop`(u1) + `shop`(u2) iken ilk
     * eslesen kazanmaz (yanlis varyantin kimligi tahmin edilmez; null = varsayilan kimlik).
     * @return array|null
     */
    public static function hesap_sec( $hesaplar, $ad ) {
        $ad = trim( (string) $ad ); $tam = null; $katli = [];
        foreach ( (array) $hesaplar as $a ) {
            if ( ! is_array( $a ) ) { continue; }
            $n = trim( (string) ( isset( $a['name'] ) ? $a['name'] : '' ) );
            if ( $n === '' ) { continue; }
            if ( $n === $ad ) { $tam = $a; }
            if ( strtolower( $n ) === strtolower( $ad ) ) { $katli[ $n ] = $a; }
        }
        if ( $tam !== null ) { return $tam; }
        return count( $katli ) === 1 ? reset( $katli ) : null;
    }

    /**
     * ══ RST-302 (denetim 2026-09-02): ARSIVDEKI EK DB'LERIN HEDEF BAGLANTISI ═══════════
     *
     * `arsive_ekle()` ek DB'leri `veritabani/<ad>.sql.gz` olarak YAZIYOR ama eklentinin geri
     * yukleme yolu o girdileri OKUMUYORDU: `ya_apply_zip()` yalnizca kokteki
     * `database_backup.sql[.gz]` adlarini taniyor, dosya dongusu ise `veritabani/` onekli her
     * girdiyi kosulsuz atliyordu (AGENT-003). Yani ek DB arsive giriyor, geri yuklemede HIC
     * uygulanmiyor ve uc `ok=true` donuyordu. Modul ikizi (`client_agent/restore.php`) ayni
     * duzeni ayristirip her DB'yi KENDI kimligiyle ice aktariyor; kaynak burada tek yerde.
     *
     * Kimlik sirasi: (1) Pro -> Veritabani'nda tanimli hesap, (2) yoksa sitenin kendi
     * kullanicisi + hedef ad (bir kullanicinin birden cok veritabanina yetkili oldugu yaygin
     * paylasimli hosting duzeni). Sitenin KENDI veritabani icin yeni tanitici acilmaz — zaten
     * acik olan `$wpdb->dbh` dondurulur.
     *
     * @return \mysqli|null null = baglanilamadi (cagiran bunu BEYAN ETMELI, sessiz gecmemeli)
     */
    public static function hedef_baglanti( $ad ) {
        $ad = trim( (string) $ad );
        if ( $ad === '' ) { return null; }
        if ( self::kendi_db_mi( $ad ) ) {   // RST-3910: harf farkında sitenin bağlantısı (BAŞKA DB) yeniden kullanılmaz
            global $wpdb;
            return ( isset( $wpdb->dbh ) && $wpdb->dbh instanceof \mysqli ) ? $wpdb->dbh : null;
        }
        $host = defined( 'DB_HOST' ) ? (string) DB_HOST : 'localhost';
        $user = defined( 'DB_USER' ) ? (string) DB_USER : '';
        $pass = defined( 'DB_PASSWORD' ) ? (string) DB_PASSWORD : '';
        $a = self::hesap_sec( self::hesaplar(), $ad );
        if ( $a !== null ) {
            $h = trim( (string) ( isset( $a['host'] ) ? $a['host'] : '' ) );
            if ( $h !== '' ) { $host = $h; }
            $user = (string) ( isset( $a['user'] ) ? $a['user'] : $user );
            $pass = self::parola( $a );
        }
        return self::mysqli_ac( $host, $user, $pass, $ad );
    }

    /**
     * ══ RST-302 (denetim 2026-09-02): SECIM, ARSIVDEKI HER VERITABANI ICIN AYRI SORULUR ══
     *
     * `db_secildi_mi()` yalnizca `DB_NAME`i olcer — coklu-DB arsivinde bu YANLIS bir sorudur:
     * kullanici "yalniz ek DB'yi geri yukle" dediginde `DB_NAME` listede olmadigi icin HICBIR
     * sey geri yuklenmez ve uc `ok=true` doner; "ikisini de" dediginde ise ek DB sessizce
     * atlanir. Arsivdeki her `veritabani/<ad>` girdisi kendi adiyla sorulmali.
     *
     * Eslesme iki yonlu (kardesiyle AYNI semantik): (a) arsiv adi dogrudan secili,
     * (b) `db_map`teki "arsiv adi -> yeni ad" cevirisinin HEDEFI secili.
     * Liste BOSSA hepsi gecer — ANCAK `db_scope='list'` gelmisse HAYIR (RST-003).
     */
    public static function arsiv_db_secildi_mi( $ad, $dbNames, $dbMap, $dbScope = '', $arsivAdlari = null ) {
        // RST-003: bos liste "hepsi" DEMEK ZORUNDA DEGIL — `db_scope` niyeti tasir.
        if ( ! is_array( $dbNames ) || empty( $dbNames ) ) { return strtolower( trim( (string) $dbScope ) ) !== 'list'; }
        // RST-3910 (denetim 2026-10-31) — modul `ya_db_secildi_mi` ikizi (LOGIC-3826 kardesi): eslesme
        // HAM ad birebir; kucuk harf toleransi yalniz arsivde (`$arsivAdlari`, SUZULMEMIS) adin TEK harf
        // varyanti varken. Eskiden `Shop` secilince `shop` da geri yukleniyor, secilmeyen canli DB eziliyordu.
        $ham = trim( (string) $ad );
        if ( $ham === '' ) return false;
        $tek = ! self::db_ad_coklu_varyant( $arsivAdlari, $ham );
        $secHam = []; $secK = [];
        foreach ( $dbNames as $x ) { $x = trim( (string) $x ); $secHam[ $x ] = true; $secK[ strtolower( $x ) ] = true; }
        if ( isset( $secHam[ $ham ] ) || ( $tek && isset( $secK[ strtolower( $ham ) ] ) ) ) return true;
        foreach ( (array) $dbMap as $eski => $yeni ) {
            $e = trim( (string) $eski ); $y = trim( (string) $yeni );
            if ( ( $e === $ham || ( $tek && strtolower( $e ) === strtolower( $ham ) ) )
                && $y !== '' && ( isset( $secHam[ $y ] ) || isset( $secK[ strtolower( $y ) ] ) ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * RST-302: arsivdeki ad -> YAZILACAK veritabani adi (`db_map` cevirisi; yoksa ayni ad).
     * RST-3910: modul `ya_db_map_hedef` ikizi — once HAM anahtar birebir; yoksa yalniz arsivde adin TEK
     * harf varyanti varken kucuk harf eslesme. Cok varyant + birebir anahtar yok → eslemesiz (kendi adi):
     * `shop` icin verilen eslemeyi `Shop`a uygulamak secilmeyen/baska amacla eslenmis canli DB'yi ezer.
     */
    public static function arsiv_db_hedefi( $ad, $dbMap, $arsivAdlari = null ) {
        $ad = trim( (string) $ad );
        foreach ( (array) $dbMap as $eski => $yeni ) {
            if ( trim( (string) $eski ) === $ad && trim( (string) $yeni ) !== '' ) { return trim( (string) $yeni ); }
        }
        if ( self::db_ad_coklu_varyant( $arsivAdlari, $ad ) ) { return $ad; }
        foreach ( (array) $dbMap as $eski => $yeni ) {
            if ( strtolower( trim( (string) $eski ) ) === strtolower( $ad ) && trim( (string) $yeni ) !== '' ) {
                return trim( (string) $yeni );
            }
        }
        return $ad;
    }

    /** RST-3910: `$adlar`da `$ad`in birden cok HARF varyanti var mi? (modul `ya_db_ad_coklu_varyant` ikizi) */
    public static function db_ad_coklu_varyant( $adlar, $ad ) {
        $k = strtolower( trim( (string) $ad ) ); $v = [];
        foreach ( (array) $adlar as $a ) {
            $a = trim( (string) $a );
            if ( $a !== '' && strtolower( $a ) === $k ) { $v[ $a ] = true; }
        }
        return count( $v ) > 1;
    }

    /**
     * RST-302: arsivdeki `veritabani/<ad>.sql[.gz]` girdilerini SECIM KAPISINDAN gecirerek dondur.
     * Secim listesi ARSIVDEKI (eski) adlari tasir; hedef ad `db_map` ile cevrilir.
     * @return array `[ [ 'entry' => ..., 'kaynak' => <arsivdeki ad>, 'hedef' => <yazilacak DB> ], ... ]`
     */
    public static function arsiv_db_girdileri( $zip, $dbNames, $dbMap, $dbScope = '' ) {
        // RST-3910: harf varyanti karari SUZULMEMIS arsiv adlariyla verilir (modul `$__arsivAdlari`, RST-3904).
        $tum = [];
        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $nm = (string) $zip->getNameIndex( $i );
            if ( preg_match( '#^veritabani/(.+?)\.sql(\.gz)?$#i', $nm, $mm ) ) { $tum[] = [ $nm, $mm[1] ]; }
        }
        $adlar = [];
        foreach ( $tum as $t ) { $adlar[] = $t[1]; }
        $out = [];
        foreach ( $tum as $t ) {
            if ( ! self::arsiv_db_secildi_mi( $t[1], $dbNames, $dbMap, $dbScope, $adlar ) ) { continue; }
            $out[] = [ 'entry' => $t[0], 'kaynak' => $t[1],
                       'hedef' => self::arsiv_db_hedefi( $t[1], $dbMap, $adlar ) ];
        }
        return $out;
    }

    /**
     * ══ RST-002 (denetim 2026-10-12): HEDEF TEKILLIGI — modul `ya_db_cakisma_reddi` ikizi ══
     * Girdiler sirayla `hedef` adina import ediliyordu, cakisma kontrolu YOKTU: iki arsiv DB'si
     * ayni hedefe ya da (kok dokum de uygulanacakken) bir ek DB `DB_NAME`'e eslenirse ayni canli
     * DB'ye ikinci dokum yazilir — sitenin kendi DB'si ezilir. Cagiran (`ya_apply_zip`) bunu DB
     * dalindan ONCE sorar; cakismada HICBIR veritabanina dokunulmaz.
     *
     * @param bool $kokUygulanacak kokteki `database_backup.sql[.gz]` `DB_NAME`'e uygulanacak mi
     * @return string '' = cakisma yok · aksi halde ret gerekcesi
     */
    public static function cakisma_hatasi( $zip, $dbNames, $dbMap, $dbScope, $kokUygulanacak ) {
        $gor = [];
        $girdiler = self::arsiv_db_girdileri( $zip, $dbNames, $dbMap, $dbScope );
        // RST-3910 (modul `ya_db_ad_anahtari` ikizi, LOGIC-3650): ARSIVDE adin birden cok harf varyanti
        // varsa (`Shop` + `shop` iki ayri DB) anahtar HAM ad — kendi adlarina yazilan iki dokum cakisma
        // sayilmaz; tek varyantta eski harfe duyarsiz karar (`a→h` + `b→H` cakisir). Liste suzulmemis arsiv.
        $adlar = [];
        foreach ( self::arsiv_db_girdileri( $zip, [], [], 'all' ) as $g ) { $adlar[] = (string) $g['kaynak']; }
        $an = function ( $h ) use ( $adlar ) {
            $h = trim( (string) $h );
            return self::db_ad_coklu_varyant( $adlar, $h ) ? $h : strtolower( $h );
        };
        if ( $kokUygulanacak && defined( 'DB_NAME' ) ) { $gor[ $an( DB_NAME ) ]['(kök döküm)'] = true; }
        foreach ( $girdiler as $g ) {
            $gor[ $an( $g['hedef'] ) ][ (string) $g['entry'] ] = true;   // girdi adı: `a.sql` + `a.sql.gz` de çakışır
        }
        $cak = [];
        foreach ( $gor as $h => $k ) {
            if ( count( $k ) > 1 ) { $cak[] = $h . ' ← ' . implode( ', ', array_keys( $k ) ); }
        }
        return $cak ? 'Aynı hedef veritabanına birden çok arşiv veritabanı eşlendi (' . implode( '; ', $cak )
            . ') — veritabanlarına HİÇ dokunulmadı.' : '';
    }

    /**
     * Ek DB parolasi. Admin tarafi `Yedekalma_Auth::encrypt()` ile sakliyor
     * (`class-admin.php:578,677`); IMAP dali da cozmek icin AYNI sinifi kullaniyor.
     * Ikinci bir sifreleme yolu ICAT EDILMEDI — tek kaynak korunuyor.
     */
    private static function parola( $a ) {
        if ( ! empty( $a['pass_enc'] ) && class_exists( 'Yedekalma_Auth' ) ) {
            $p = ( new \Yedekalma_Auth() )->decrypt( (string) $a['pass_enc'] );
            if ( $p !== null && $p !== false && $p !== '' ) return (string) $p;
        }
        foreach ( [ 'pass', 'password' ] as $k ) {
            if ( isset( $a[ $k ] ) && $a[ $k ] !== '' ) return (string) $a[ $k ];
        }
        return '';
    }

    /**
     * RST-206: dokulen ek DB'leri arsive `veritabani/<ad>.sql.gz` olarak ekler.
     * Bu duzen modulun urettigi ve HEM panelin HEM eklentinin geri yukleme tarafinin
     * ZATEN TANIDIGI bicimdir; yeni bir sema icat edilmedi.
     * FAIL-SOFT: eklenemeyen DB turu dusurmez, `$atlananlar`a yazilir ve panele beyan edilir.
     * @return int arsive eklenen girdi sayisi
     */
    public static function arsive_ekle( $zip, $extraDbs, &$manifest, &$dokulenler, &$atlananlar ) {
        $n = 0;
        foreach ( (array) $extraDbs as $x ) {
            if ( ! is_array( $x ) || empty( $x['name'] ) || empty( $x['path'] ) ) continue;
            $ad  = preg_replace( '/[^A-Za-z0-9_.-]/', '_', (string) $x['name'] );
            $yol = 'veritabani/' . $ad . '.sql.gz';
            if ( ! $zip->addFile( (string) $x['path'], $yol ) ) {
                $atlananlar[] = [ 'db' => (string) $x['name'], 'error' => 'zip_add_failed' ];
                continue;
            }
            $manifest[]   = [ 'p' => $yol, 's' => (int) @filesize( (string) $x['path'] ) ];
            $dokulenler[] = (string) $x['name'];
            $n++;
        }
        return $n;
    }

    /**
     * RST-302: arsivdeki her `veritabani/<ad>.sql[.gz]` girdisini KENDI hedefine uygular.
     *
     * FAIL-CLOSED: SECILMIS bir veritabani uygulanamadiysa `$res['ok']` FALSE olur. Sessizce
     * gecmek, bu bulgunun kapatmak icin var oldugu davranisin ta kendisi olurdu ("yedekle,
     * geri yukleme, basarili de"). Uygulanan/atlanan her DB `$res['db_extra']`de RAPORLANIR.
     *
     * Ice aktarici IKINCI KEZ YAZILMADI: `ya_import_sqlgz()` (on tarama + DDL fail-soft +
     * `YEDEKALMA_DUMP_COMPLETE` butunluk kapisi) hedef baglantiyla cagriliyor. `gzopen`
     * sikistirilmamis dosyayi da okur, bu yuzden `.sql` ve `.sql.gz` ayni yoldan gecer.
     *
     * ══ RST-1881 (denetim 2026-10-18): EK DB DUSERSE DOSYALARA GECILMEZ ══
     * Eskiden hata yalniz `$res['ok']=false` yaziyordu, istisna atmiyordu: `ya_apply_zip()`
     * ardindan dosya dongusune geciyor, cok katmanli listede sonraki katmanlar da uygulaniyordu
     * — readme'nin "Veritabani geri yuklenemezse site dosyalarina dokunulmaz" vaadi coklu
     * DB'li sitelerde yalandi. Artik ILK dusen ek DB'de durulur (kalan ek DB'ler de
     * uygulanmaz) ve `db_import_failed` atilir: kok dokumle (RST-1621) AYNI tek cikis
     * (`Yedekalma_Arsiv_Yardimci::db_import_hatasi`). Zip'i cagiran kapatir — bu yuzden
     * istisna burada degil, `false` donusuyle cagiranda atilir.
     *
     * ══ WP-2081 (denetim 2026-10-19): DURULDUGUNDA KALANLAR DA RAPORLANIR ══
     * RST-1881'in erken donusu dusenin ARKASINDAKI girdileri `db_extra`ya hic yazmiyordu: cok
     * DB'li sitede onlar eski halinde kaliyor ve bu soylenmiyordu (modul ikizi her DB'yi
     * raporluyor). Artik donmeden once kalan her girdi `ok:false, skipped:true,
     * error:'not_applied_after_failure'` ile eklenir; `db_import_hatasi()` sayisini soyler.
     *
     * @return bool false = secilmis bir ek DB uygulanamadi (cagiran `db_import_failed` atar)
     */
    public static function ek_dbleri_uygula( $zip, $tmpTaban, $dbNames, $dbMap, &$res, $dbScope = '' ) {
        $girdiler = self::arsiv_db_girdileri( $zip, $dbNames, $dbMap, $dbScope );
        if ( empty( $girdiler ) ) { return true; }
        if ( ! isset( $res['db_extra'] ) || ! is_array( $res['db_extra'] ) ) { $res['db_extra'] = []; }
        $n = 0;
        $girdiler = array_values( $girdiler );
        foreach ( $girdiler as $i => $g ) {
            $hedef = (string) $g['hedef'];
            $m = self::hedef_baglanti( $hedef );
            if ( ! $m ) {
                $res['db_extra'][] = [ 'db' => $hedef, 'source_db' => (string) $g['kaynak'],
                                       'ok' => false, 'error' => 'connect_failed' ];
                $res['ok'] = false;
                self::kalanlari_uygulanmadi_yaz( $girdiler, $i, $res );   // WP-2081
                return false;   // RST-1881
            }
            $kendi = self::kendi_db_mi( $hedef );   // hedef_baglanti ile AYNI karar (tanıtıcı kapatma)
            $tmp   = (string) $tmpTaban . '.xdb' . ( ++$n ) . '.gz';
            // WP-509 ile ayni gerekce: dokum `uploads` agacinda KALMASIN (nginx `.htaccess`
            // okumaz) — hem `finally` hem shutdown supurucusu.
            Yedekalma_Rest_Bridge::ya_reap_on_shutdown( $tmp );
            $ak = @$zip->getStream( (string) $g['entry'] );
            $ok = false;
            if ( $ak ) {
                $o = @fopen( $tmp, 'wb' );
                if ( $o ) { $ok = ( stream_copy_to_stream( $ak, $o ) !== false ); @fclose( $o ); }
                @fclose( $ak );
            }
            if ( ! $ok ) {
                @unlink( $tmp );
                if ( ! $kendi ) { @mysqli_close( $m ); }
                $res['db_extra'][] = [ 'db' => $hedef, 'source_db' => (string) $g['kaynak'],
                                       'ok' => false, 'error' => 'extract_failed' ];
                $res['ok'] = false;
                self::kalanlari_uygulanmadi_yaz( $girdiler, $i, $res );   // WP-2081
                return false;   // RST-1881
            }
            try {
                $r = Yedekalma_Rest_Bridge::ya_import_sqlgz( $tmp, $m );
            } finally {
                @unlink( $tmp );
                if ( ! $kendi ) { @mysqli_close( $m ); }   // sitenin KENDI tanitcisi ASLA kapatilmaz
            }
            $r['db']        = $hedef;
            $r['source_db'] = (string) $g['kaynak'];
            $res['db_extra'][] = $r;
            if ( empty( $r['ok'] ) ) {
                $res['ok'] = false;
                self::kalanlari_uygulanmadi_yaz( $girdiler, $i, $res );   // WP-2081
                return false;   // RST-1881
            }
        }
        return true;
    }

    /**
     * WP-2081: `$dusen` sirasindaki girdi dustu — arkasindaki girdiler hic denenmedi. Her biri
     * `db_extra`ya `skipped:true` ile yazilir (veriye dokunulmadi; eski halinde kaldi).
     */
    private static function kalanlari_uygulanmadi_yaz( array $girdiler, $dusen, array &$res ) {
        for ( $j = (int) $dusen + 1, $say = count( $girdiler ); $j < $say; $j++ ) {
            $res['db_extra'][] = [ 'db' => (string) $girdiler[ $j ]['hedef'], 'source_db' => (string) $girdiler[ $j ]['kaynak'],
                                   'ok' => false, 'skipped' => true, 'error' => 'not_applied_after_failure' ];
        }
    }

    /**
     * ══ WP-272 (denetim 2026-09-25): BIR SATIR POSTA KUTUSUNU DUSURUR MU? ═══════════════
     *
     * `mail_errors` bu uründe HESAP duzeyinde bir kanaldi: `envanter()` icindeki
     * `hesaplar EKSI atlananlar` cikarmasi, iceriginde `account` bulunan HER satiri
     * "bu kutu yedeklenmedi" diye okuyor. Ama kanala ILETI ve BILGI duzeyinde satirlar da
     * yaziliyor — olculdu, iki tane:
     *   • `malware_skipped:` (WP-115, `class-rest-bridge.php`) — TEK bir zararli ileti arsive
     *     alinmadi. Bir ileti elenince TUM posta kutusu `source_inventory.mailboxes`ten
     *     dusuyordu. Iki sonucu var: (1) geri yukleme ESLEME ekrani o kutuyu hic gormuyor;
     *     (2) panelin `BackupContentSanityService::epostaKarari()` BEKLENEN kutu sayisini
     *     AYNI alandan turettigi icin tek kutulu bir sitede `$beklenenKutu = 0` oluyor ve
     *     **"arsivde hic e-posta yok" FAIL-CLOSED kapisi hic atesleyemiyor** — yani bir
     *     ILETI elemesi, butun bir KUTUNUN kaybini gorunmez kiliyor.
     *   • `uidvalidity_degisti` (`class-rest-guard.php::mail_uid_penceresi`) — sunucu UID
     *     uzayini sifirladi, klasor BASTAN tarandi. Burada KAYIP YOKTUR, aksine FAZLA
     *     indirilmistir; yine de kutu envanterden dusuyordu.
     *
     * KARAR YONU: bilinmeyen/yeni bir hata oneki DUSURUCU sayilir (bugunku davranis) —
     * cunku bilinmeyen bir hata, gercek bir eksiklige isaret etme olasiligi daha yuksektir
     * ve envanterin FAZLA rapor etmesi sessiz veri kaybi demektir. Dusurmeyenler ACIKCA
     * listelenir.
     *
     * ⚠ KURAL: `mail_errors`e ILETI ya da BILGI duzeyinde yeni bir satir yazan her yer,
     *   satira `'level' => 'message'|'info'` koymali VE (yedek olarak) onekini buraya
     *   eklemelidir. Ikisi ayrisirsa hata SESSIZDIR: kutu envanterden duser, kimse fark
     *   etmez, fail-closed kapisi korlesir.
     *
     * @return bool true = bu satir posta kutusunu envanterden DUSURMEZ
     */
    private static function mail_satiri_kutu_dusurmez( $sk ) {
        if ( ! is_array( $sk ) ) { return false; }
        // 1) YAPISAL sinyal (string onekinden daha guvenilir): tek bir `.eml` yolu var →
        //    kayit ILETI duzeyindedir, kutunun tamami hakkinda hicbir sey soylemez.
        if ( ! empty( $sk['path'] ) ) { return true; }
        $lv = strtolower( (string) ( isset( $sk['level'] ) ? $sk['level'] : '' ) );
        if ( $lv === 'message' || $lv === 'info' ) { return true; }
        // 2) Yedek: onek listesi (eski kayitlar `level` tasimaz).
        $e = strtolower( (string) ( isset( $sk['error'] ) ? $sk['error'] : '' ) );
        foreach ( [ 'malware_skipped', 'uidvalidity_degisti' ] as $onek ) {
            if ( strpos( $e, $onek ) === 0 ) { return true; }
        }
        return false;
    }

    /**
     * RST-205: arsive GERCEKTEN gireni envantere cevirir (geri yukleme eslemesinin girdisi).
     * · veritabanlari -> bu kosuda DOKULENLER, `ep_config_summary`in HEDEF listesi DEGIL
     * · posta kutulari -> tanimli hesaplar EKSI atlananlar (WP-272: YALNIZ hesap/klasor
     *   duzeyindeki atlamalar — ileti duzeyindekiler kutuyu DUSURMEZ)
     * Envanter bir VAAT degil, bir KAYITTIR.
     */
    public static function envanter( $st, $dokulenler, $mailAtlanan, $mailHesaplar ) {
        $dbs = (array) $dokulenler;
        if ( is_array( $st ) && ! empty( $st['dumped_dbs'] ) && is_array( $st['dumped_dbs'] ) ) {
            $dbs = array_merge( $dbs, $st['dumped_dbs'] );
        }
        $dbs = array_values( array_unique( array_filter( $dbs ) ) );

        $atlanan = [];
        foreach ( (array) $mailAtlanan as $sk ) {
            if ( self::mail_satiri_kutu_dusurmez( $sk ) ) { continue; }   // WP-272
            if ( is_array( $sk ) && ! empty( $sk['account'] ) ) {
                $atlanan[ strtolower( (string) $sk['account'] ) ] = true;
                $pp = explode( '@', (string) $sk['account'] );
                $atlanan[ strtolower( $pp[0] ) ] = true;
            }
        }
        $mails = [];
        foreach ( (array) $mailHesaplar as $acc ) {
            if ( ! is_array( $acc ) ) continue;
            $u = '';
            foreach ( [ 'user', 'username', 'email', 'address' ] as $k ) {
                if ( ! empty( $acc[ $k ] ) ) { $u = (string) $acc[ $k ]; break; }
            }
            if ( $u === '' || isset( $atlanan[ strtolower( $u ) ] ) ) continue;
            $mails[] = $u;
        }
        return Yedekalma_Rest_Guard::kaynak_envanteri( $dbs, array_values( array_unique( $mails ) ) );
    }

    /**
     * RST-203: CALISAN EKLENTININ KENDI KLASORU — koke goreli yol.
     *
     * BKP-210 bu korumayi YALNIZ `ya_apply_zip()` icindeki YAZMA dongusune koydu; `$selfRel`
     * o fonksiyonun yerel degiskeniydi. Bir seviye yukaridaki SILME dongusu
     * `wp-content/plugins/yedekalma/...` yollarini hicbir kontrolden gecirmeden siliyordu.
     * Diferansiyel bir geri yuklemede `deleted` listesi eklentinin KENDI dosyalarini
     * icerebilir (eklenti yedekten sonra guncellendiyse bu NORMAL) -> istek kendi
     * calistirdigi eklentiyi silmeye baslar; ayni istekte `require` edilecek siniflar dahil.
     * FIX-915: *"uzerine yazmayi engelleyip SILMEYI engellememek, korumayi etkisiz
     * kilmaktan daha kotudur."* Modul ikizi bunu HER IKI silme dongusunde de uyguluyor.
     */
    public static function self_rel( $root ) {
        if ( ! defined( 'YEDEKALMA_PLUGIN_DIR' ) ) return '';
        $pd = rtrim( str_replace( '\\', '/', YEDEKALMA_PLUGIN_DIR ), '/' );
        if ( $pd === '' ) return '';

        // ══ RST-304 / WP-407 (denetim 2026-09-02): TEK KOKLU KARSILASTIRMA FAIL-OPEN'DI ══
        // `YEDEKALMA_PLUGIN_DIR` PHP'nin `__FILE__`inden gelir, yani sembolik baglari
        // COZULMUSTUR; `$root` ise `realpath(ABSPATH)`tir. `wp-content` (ya da
        // `wp-content/plugins`) bir sembolik bagsa ikisi AYRI uzaya duser, onek tutmaz ve
        // eski kod `''` donup korumayi TAMAMEN KAPATIRDI. Oysa `ya_restore_roots()` (WP-913)
        // tam o dizinlerin cozulmus hallerini yazma hapsine EKLIYOR: yazma o alana IZINLI,
        // ama BKP-210 (kendi dosyalarinin uzerine yazma) ve RST-203 (kendi dosyalarini silme)
        // korumalari sessizce devre disi kaliyordu.
        // Artik hapisle AYNI kok kumesi denenir; hicbiri tutmazsa koruma KAPANMAZ, arsiv
        // duzeninden turetilen yedege dusulur (`client_agent`in `defined()` yedegiyle ayni
        // "atipik yerlesim" mantigi) ve durum sayilir ki gorunmez kalmasin.
        //
        // ══ LOGIC-2242 (denetim 2026-10-22): RST-304 ÖNEKİ ÇÖZÜLMÜŞ KÖKE GÖRE VERİYORDU ══
        // Kök kümesinde eşleşen `realpath(WP_CONTENT_DIR)` ise dönen önek `plugins/yedekalma/`
        // oluyordu; arşiv yolu ise MANTIKSAL `wp-content/plugins/yedekalma/…` → `stripos(...)===0`
        // tutmuyor, geri yükleme eklentinin kendi dosyalarını eski sürümle eziyordu (RST-304
        // düzeltmesi sembolik bağlı/Bedrock yerleşimde ETKİSİZDİ). Artık her kök arşivdeki
        // MANTIKSAL önekiyle eşlenir: ABSPATH → '' · WP_CONTENT_DIR → `wp-content` (çözülmemiş
        // yolu ABSPATH altındaysa oradan türetilir) · WP_PLUGIN_DIR → `<içerik>/plugins`.
        // En özel kök ÖNCE denenir.
        $norm = function ( $p ) { return rtrim( str_replace( '\\', '/', (string) $p ), '/' ); };
        $rpd  = @realpath( $pd );
        if ( $rpd !== false && $rpd !== '' ) { $pd = $norm( $rpd ); }
        $abs  = $norm( defined( 'ABSPATH' ) ? ABSPATH : $root );
        $mantiksal = function ( $dizin, $varsayilan ) use ( $norm, $abs ) {
            $d = $norm( $dizin );
            return ( $abs !== '' && strpos( $d . '/', $abs . '/' ) === 0 ) ? trim( substr( $d, strlen( $abs ) ), '/' ) : $varsayilan;
        };
        $icerik  = defined( 'WP_CONTENT_DIR' ) ? $mantiksal( WP_CONTENT_DIR, 'wp-content' ) : 'wp-content';
        $ciftler = [];   // [ kök, arşivdeki mantıksal önek ]
        if ( defined( 'WP_PLUGIN_DIR' ) )  { $ciftler[] = [ WP_PLUGIN_DIR, $mantiksal( WP_PLUGIN_DIR, $icerik . '/plugins' ) ]; }
        if ( defined( 'WP_CONTENT_DIR' ) ) { $ciftler[] = [ WP_CONTENT_DIR, $icerik ]; }
        $ciftler[] = [ $root, '' ];
        foreach ( $ciftler as $c ) {
            $rr = @realpath( (string) $c[0] );
            $rr = ( $rr !== false && $rr !== '' ) ? $norm( $rr ) : $norm( $c[0] );
            if ( $rr !== '' && strpos( $pd, $rr . '/' ) === 0 ) {
                return ltrim( $c[1] . '/' . trim( substr( $pd, strlen( $rr ) ), '/' ), '/' ) . '/';
            }
        }
        $GLOBALS['ya_self_guard_unavailable'] = 1;   // teshis izi: onek TURETILDI, olculmedi
        $ic = defined( 'WP_CONTENT_DIR' ) ? basename( rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' ) ) : 'wp-content';
        return $ic . '/plugins/' . basename( $pd ) . '/';
    }
}
