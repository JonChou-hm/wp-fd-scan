<?php
/**
 * ══ GERİ YÜKLEME YARDIMCILARI — LOGIC-2240 · LOGIC-2243 · RST-2220 (denetim 2026-10-22) ══
 *
 * NEDEN AYRI DOSYA: `class-rest-bridge.php`, `trait-rest-bridge-restore.php` ve
 * `class-rest-guard.php` dosya boyutu ratchet'inde tavanlarına yapışık (ARCH-010); yeni
 * davranış kardeş yardımcılar (`class-arsiv-yardimci.php`, `class-url-indirici.php`) gibi
 * ayrı birimde yaşar. Köprü bu dosyayı KENDİSİ yükler (`__DIR__`, koşulsuz).
 *
 * İçerik SAF fonksiyonlardır (WordPress'siz koşturulabilir) — tek istisna
 * `site_adresini_yaz()` (`$wpdb`).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Geri_Yukleme_Yardimci {

    /** RST-2220: bu geri yükleme koşusunda hedefte YOK bulunan (= bu koşunun yazdığı) yollar. */
    private static $buKosuYazar = [];

    /**
     * ══ LOGIC-2240: URL DEĞİŞİMİ TEK GEÇİŞ + HOST SINIRI ══════════════════════════════════
     *
     * Eski kod `str_replace( [old_url, old_host], [new_url, new_host], $metin )` idi.
     * `str_replace` dizileri SIRAYLA uygular: ikinci adım birincinin ÜRETTİĞİ metni yeniden
     * tarar. Yeni host eski hostu alt dize olarak içerince (`example.com` → `www.example.com`,
     * `firma.com` → `firma.com.tr`) `siteurl` `https://www.www.example.com` oluyordu → site
     * ve wp-admin düşüyordu. Çıplak host ayrıca SINIRSIZ değişiyordu: `mysite.com`,
     * `info@site.com`, `cdn.site.com`, `site.com.tr` hepsi bozuluyordu.
     *
     * Şimdi:
     *   1. TEK GEÇİŞ (strtr anlamı): tüm anahtarlar tek desende, uzun anahtar önce; yerine
     *      konan metin YENİDEN TARANMAZ.
     *   2. SAĞ SINIR (her anahtar): ardından host karakteri (`[A-Za-z0-9_-]`) ya da
     *      `.<harf/rakam>` gelmez — `https://firma.com.tr` / `firma.com.tr` eşleşmez.
     *   3. SOL SINIR (yalnız ÇIPLAK host, `://` taşımayan anahtar): önünde host karakteri,
     *      `.`, `@` olamaz — `mysite.com`, `cdn.site.com`, `info@site.com` dokunulmaz
     *      (e-posta alanı DNS/MX'tir, site adresi değil). `%2F` (URL kodlu `/`) önünde serbest.
     *   PCRE hatasında (null) metin DEĞİŞMEDEN döner — yanlış değişim geri alınamaz, eksik
     *   değişim `site_adresini_yaz()` ile siteurl/home için yine kapanır.
     *
     * @param string $metin
     * @param array  $search  [ eski_url, (eski_host) ]
     * @param array  $replace [ yeni_url, (yeni_host) ]
     * @return string
     */
    public static function degistir( $metin, $search, $replace ) {
        $metin  = (string) $metin;
        $harita = [];
        $r      = array_values( (array) $replace );
        foreach ( array_values( (array) $search ) as $i => $s ) {
            $s = (string) $s;
            // Hızlı yol: anahtar metinde hiç yoksa desen kurulmaz (her DB satırında koşar).
            if ( $s === '' || ! isset( $r[ $i ] ) || strpos( $metin, $s ) === false ) { continue; }
            $harita[ $s ] = (string) $r[ $i ];
        }
        if ( ! $harita ) { return $metin; }
        uksort( $harita, function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );

        $alt = [];
        foreach ( $harita as $s => $__ ) {
            $sol   =( strpos( $s, '://' ) === false ) ? '(?:(?<=%2F)|(?<=%2f)|(?<![A-Za-z0-9@._-]))' : '';
            $alt[] = $sol . preg_quote( $s, '~' );
        }
        $desen = '~(?:' . implode( '|', $alt ) . ')(?![A-Za-z0-9_-]|\.[A-Za-z0-9])~';
        $sonuc = preg_replace_callback( $desen, function ( $m ) use ( $harita ) {
            return isset( $harita[ $m[0] ] ) ? $harita[ $m[0] ] : $m[0];
        }, $metin );
        return ( $sonuc === null ) ? $metin : $sonuc;
    }

    /**
     * LOGIC-2240 (L10): değişim İDEMPOTENT mi? PK'siz tabloda `ya_search_replace_db` sabit
     * nokta için turu TEKRARLAR; idempotent olmayan eşlemede (`https://a.com` →
     * `https://a.com/alt`) her tur yolu bir kez daha uzatırdı. Yeni değerler eşlemeden
     * DEĞİŞMEDEN geçiyorsa tekrar güvenlidir.
     */
    public static function idempotent_mi( $search, $replace ) {
        foreach ( (array) $replace as $r ) {
            if ( self::degistir( (string) $r, $search, $replace ) !== (string) $r ) { return false; }
        }
        return true;
    }

    /** WP-856 sözleşmesi: `ya_search_replace_db` sonucunu geri yükleme yanıtına çevirir. */
    public static function rapor( $sr, $from, $to ) {
        $out = [ 'from' => $from, 'to' => $to, 'changed' => (int) ( isset( $sr['degisen'] ) ? $sr['degisen'] : 0 ) ];
        // Yakınsamayan tablo = birkaç satır ESKİ URL'i taşıyor olabilir — sessiz geçilmez.
        if ( ! empty( $sr['uyarilar'] ) ) { $out['warnings'] = array_slice( (array) $sr['uyarilar'], 0, 5 ); }
        return $out;
    }

    /**
     * ══ LOGIC-2240 / LOGIC-2243: `siteurl` + `home` AÇIKÇA YENİ ADRESE YAZILIR ═══════════
     *
     * Ara/değiştir'in sonucuna güvenilmez: eski kod onu iki kez uyguluyordu (LOGIC-2240) ve
     * RST-511'in hata çıkışı (büyük tabloda yarıda kalan içe aktarma) onu hiç çalıştırmıyordu
     * (LOGIC-2243) → wp-admin eski/var olmayan hosta yönleniyordu. Geri yüklemenin ÖNCESİNDE
     * okunan `site_url()`/`home_url()` (isteğin şu an ulaştığı adres) doğrudan yazılır.
     *
     * ⚠ `update_option()` KULLANILMAZ: bellekteki `alloptions` geri yükleme ÖNCESİ değeri
     *   tutar; yeni değer onunla aynı olduğu için `update_option` "değişmedi" deyip YAZMAZDI.
     *
     * @return bool İkisi de yazıldı (ya da zaten doğru değerdeydi).
     */
    public static function site_adresini_yaz( $siteurl, $home ) {
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) { return false; }
        $ok = true;
        foreach ( [ 'siteurl' => $siteurl, 'home' => $home ] as $ad => $deger ) {
            $deger = rtrim( (string) $deger, '/' );
            if ( $deger === '' ) { $ok = false; continue; }
            $n = $wpdb->update( $wpdb->options, [ 'option_value' => $deger ], [ 'option_name' => $ad ] );
            if ( false === $n ) {
                $ok = false;
            } elseif ( 0 === (int) $n ) {
                // 0 satır: ya zaten bu değer ya da satır YOK (yarım içe aktarma) → yoksa ekle.
                $var = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", $ad ) );
                if ( 0 === $var && false === $wpdb->insert( $wpdb->options, [ 'option_name' => $ad, 'option_value' => $deger, 'autoload' => 'yes' ] ) ) { $ok = false; }
            }
            if ( function_exists( 'wp_cache_delete' ) ) { wp_cache_delete( $ad, 'options' ); }
        }
        if ( function_exists( 'wp_cache_delete' ) ) { wp_cache_delete( 'alloptions', 'options' ); }
        return $ok;
    }

    /**
     * ══ RST-2220: ARTIMLI ZİNCİRDE "CANLI YAPILANDIRMA" BU KOŞUNUN YAZDIĞI DOSYA DEĞİLDİR ══
     *
     * RST-256 korumayı "hedefte dosya VARSA" koşuluna bağladı ve bu her girdide o anki diske
     * soruluyordu. Boş sunucuya kurtarmada katman 0 `wp-config.php`'yi YAZINCA katman 1..N
     * için dosya "var" görünüyor, daha yeni sürüm "korundu" diye atlanıyordu → site TABAN
     * sürümün (ör. eski DB parolası) yapılandırmasıyla kalkıyordu.
     * Artık bu istek içinde hedefte YOK bulunan yol kümeye girer; sonraki sorular onu canlı
     * SAYMAZ. (Geri yükleme tek istekte koşar: `ep_direct_restore`; küme istekle ölür.)
     *
     * @param string $yol Hedefteki mutlak yol.
     * @return bool true = geri yükleme ÖNCESİNDEN kalan canlı dosya var.
     */
    public static function hedefte_canli_var_mi( $yol ) {
        $yol = (string) $yol;
        if ( isset( self::$buKosuYazar[ $yol ] ) ) { return false; }
        if ( @file_exists( $yol ) ) { return true; }
        self::$buKosuYazar[ $yol ] = 1;
        return false;
    }

    /**
     * ══ WP-3804 (denetim 2026-10-30): ARŞİV BEYANI — eklentinin HER arşivine `.yedekalma-backup.json` ══
     *
     * RST-3350'nin önek kararı (`onek_duzeni` ↔ modül `ya_restore_onek_duzeni`) beyan yoksa sezgiye
     * düşer: site girdilerinin TAMAMI tek bir `dosya/`·`files/`·`dosyalar/` altındaysa o önek soyulur.
     * Eklenti bu dosyayı hiç yazmıyordu; ARTIMLI katman yalnız değişeni taşıdığı için kökünde gerçek
     * `files/` dizini olan sitede yalnız o dizin değiştiyse `files/rapor.pdf` köke `rapor.pdf` açılıyordu.
     *
     * Şema modülünkiyle aynı (`component`·`version`·`created_at`) + AÇIK önek beyanı `onek`.
     * ⚠ `all` için `component` BİLEREK YAZILMAZ: modül şemasında `component=all` aynı zamanda "dosyalar
     *   `dosya/` altında" demektir (iki ikiz de `all` → `dosya/`); eklentinin TAM arşivi ÖNEKSİZDİR —
     *   `all` yazmak kökünde gerçek `dosya/` dizini olan sitede o dizini iki kanalda da köke açardı.
     *   Düzen `onek` ile beyan edilir (okuyucu: `katman_onek`); içerik sezgisi eskisi gibi kalır.
     *
     * @param string $component Eklentinin yedek bileşeni (all|files|db|email).
     * @return string JSON
     */
    public static function arsiv_beyani( $component ) {
        $b = [ 'onek' => '', 'uretici' => 'wordpress', 'version' => defined( 'YEDEKALMA_VERSION' ) ? YEDEKALMA_VERSION : '', 'created_at' => gmdate( 'c' ) ];
        if ( in_array( (string) $component, [ 'files', 'db', 'email' ], true ) ) { $b['component'] = (string) $component; }
        return (string) json_encode( $b, JSON_UNESCAPED_SLASHES );
    }

    /**
     * ══ WP-3903 (denetim 2026-10-31): BOŞ "DOSYA YEDEĞİ" BAŞARILI SAYILMAZ ══
     * 1.68.11 beyanı (`arsiv_beyani`) `finish()`ten önce koşulsuz ekledi: 1.68.10'da hiç girdisi olmayan
     * arşivi "merkezi dizin boş" ile reddeden (kazara ama TEK) koruma kalktı — dosya listesi boş dönen
     * (her dosya okunamaz / kök gezinmesi kesildi) ya da hiçbir dosyası eklenemeyen `files` yedeği yalnız
     * beyanla `success` alıyordu. wp-admin motoru bunu listeden sonra (`$dosyaVar`=liste sayısı) ve
     * sonlandırmadan sonra (`has_files`, beyan sayılmaz) sorar. `all`/`db` için sorulmaz (DB girdisi var;
     * `has_db` kapısı ayrı). Kullanıcı bilerek her şeyi hariç tuttuysa da hata görür — doğru davranış.
     * @return string '' = sorun yok · aksi halde iş hatası metni
     */
    public static function bos_dosya_yedegi_hatasi( $component, $dosyaVar, $okunamaz = 0, $kirik = 0 ) {
        if ( (string) $component !== 'files' || $dosyaVar ) { return ''; }
        return sprintf(
            /* translators: 1: unreadable count, 2: walk interruption count */
            __( 'Yedeklenecek dosya bulunamadı ya da hiçbiri arşive eklenemedi (okunamayan: %1$d, gezinmesi kesilen dizin: %2$d) — boş arşiv "başarılı" sayılmaz, yedek TAMAMLANMADI. Dosya izinlerini ve hariç tutma kurallarını kontrol edin.', 'yedekalma' ),
            (int) $okunamaz, (int) $kirik
        );
    }

    /**
     * WP-3903: listeleme sayaç FARKINI (`tarama_sayaclari_public` önce/sonra) işe yazar — okunamayan + kesilen
     * gezinme iş kaydına girer (`success_with_warnings`); eskiden yalnız REST statiğindeydi ve iş `success`
     * damgalanıyordu. Dönüş: `bos_dosya_yedegi_hatasi` (dosya bileşeni + boş liste → hata metni).
     */
    public static function tarama_ise_yaz( array &$job, array $once, array $sonra, $component, $dosyaSayisi ) {
        $okz = max( 0, (int) $sonra[0] - (int) $once[0] ); $kirik = max( 0, (int) $sonra[1] - (int) $once[1] );
        if ( $okz + $kirik > 0 ) {
            $job['unreadable'] = ( isset( $job['unreadable'] ) ? (int) $job['unreadable'] : 0 ) + $okz + $kirik;
            $yeni = array_slice( (array) $sonra[2], count( (array) $once[2] ) );
            $job['unreadable_list'] = array_slice( array_merge( isset( $job['unreadable_list'] ) ? (array) $job['unreadable_list'] : [], $yeni ), 0, 50 );
        }
        return self::bos_dosya_yedegi_hatasi( $component, $dosyaSayisi, $okz, $kirik );
    }

    /**
     * WP-3804: KATMANIN ÖNEK KARARI. Sıra:
     *   1. açık `onek` beyanı (eklenti arşivi, `arsiv_beyani`) → o;
     *   2. `component` beyanı (modül arşivi) → `onek_duzeni` sonucu (`$arsivOnek`, beyan > sezgi);
     *   3. beyansız ARTIMLI katman (`.yedekalma-incremental.json`) → sezgi KOŞMAZ: aynı zincirin TAM
     *      tabanının kararı, taban yoksa/okunamadıysa ÖNEKSİZ (güvenli taraf: soyma yok). Artımlı katman
     *      yalnız değişeni taşır; kökte başka girdi olmaması "eski düzen" kanıtı DEĞİLDİR;
     *   4. beyansız tam arşiv (eski eklenti / dış arşiv, AGT-702 eski düzen) → sezgi (`$arsivOnek`).
     * Artımlı OLMAYAN katmanın kararı `$zincirOnek`e yazılır (sonraki katmanlar ona uyar).
     *
     * @param ZipArchive  $zip
     * @param string      $arsivOnek  `Yedekalma_Arsiv_Yardimci::onek_duzeni( $zip )` (ikiz parite: gövde modülle aynı kalır)
     * @param string|null $zincirOnek Bu geri yüklemenin tam tabanının kararı (ilk katmanda null).
     * @return string '' | 'dosya/' | 'files/' | 'dosyalar/'
     */
    public static function katman_onek( $zip, $arsivOnek, &$zincirOnek ) {
        $ham     = $zip->getFromName( '.yedekalma-backup.json' );
        $meta    = ( $ham !== false ) ? json_decode( (string) $ham, true ) : null;
        $artimli = ( $zip->locateName( '.yedekalma-incremental.json' ) !== false );
        $gecerli = [ '', 'dosya/', 'files/', 'dosyalar/' ];
        if ( is_array( $meta ) && array_key_exists( 'onek', $meta ) && in_array( $meta['onek'], $gecerli, true ) ) {
            $onek = (string) $meta['onek'];
        } elseif ( is_array( $meta ) && in_array( (string) ( isset( $meta['component'] ) ? $meta['component'] : '' ), [ 'all', 'files', 'db', 'email' ], true ) ) {
            $onek = (string) $arsivOnek;
        } elseif ( $artimli ) {
            $onek = ( is_string( $zincirOnek ) && in_array( $zincirOnek, $gecerli, true ) ) ? $zincirOnek : '';
        } else {
            $onek = (string) $arsivOnek;
        }
        if ( ! $artimli ) { $zincirOnek = $onek; }
        return $onek;
    }

    /**
     * ══ RST-3811 (denetim 2026-10-30): PANELİN BİLET UYARISI GERİ YÜKLEME SONUCUNA ══
     *
     * Panel, artımlı yedeğin silme listesi yedek alınırken REDDEDİLDİYSE (BKP-3351) ya da dizin
     * ölçülemediği için uygulanmayacaksa (BKP-2800) bunu restore-ticket yanıtının `warnings`
     * alanında söyler: temel yedekten sonra silinmiş dosyalar (ör. temizlenmiş bir `shell.php`)
     * geri yüklenen sitede KALABİLİR. Eklenti bu alanı okumuyordu → müşteri yeşil tik görüyordu.
     * Bugün panelin başarı yolunda ürettiği uyarıların HEPSİ silme kararıyla ilgilidir; bu yüzden
     * `deleted_skipped_reason`a eklenir ve `ya_restore_eksikleri()` onu zaten "eksik" satırı yapar
     * (sonuç sarı "tamamlandı ANCAK" olur). Eski panel alanı göndermez → davranış değişmez.
     * Güvenilmez girdi: en çok 3 satır, satır başına 300 karakter, kontrol karakterleri temizlenir.
     *
     * @param mixed $res          `/direct-restore` yanıtı (dizi)
     * @param mixed $bilet_govdesi panelin restore-ticket yanıt gövdesi
     * @return array
     */
    public static function panel_uyarilarini_ekle( $res, $bilet_govdesi ) {
        $res = is_array( $res ) ? $res : [];
        $ham = ( is_array( $bilet_govdesi ) && isset( $bilet_govdesi['warnings'] ) && is_array( $bilet_govdesi['warnings'] ) )
            ? $bilet_govdesi['warnings'] : [];
        $temiz = [];
        foreach ( array_slice( $ham, 0, 3 ) as $u ) {
            if ( ! is_string( $u ) ) { continue; }
            $u = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $u ) );
            if ( '' !== $u ) { $temiz[] = function_exists( 'mb_substr' ) ? mb_substr( $u, 0, 300 ) : substr( $u, 0, 300 ); }
        }
        if ( ! $temiz ) { return $res; }
        $onceki = isset( $res['deleted_skipped_reason'] ) ? trim( (string) $res['deleted_skipped_reason'] ) : '';
        $res['deleted_skipped_reason'] = implode( ' · ', '' !== $onceki ? array_merge( [ $onceki ], $temiz ) : $temiz );
        return $res;
    }
}
