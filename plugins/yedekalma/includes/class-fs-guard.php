<?php
/**
 * ═══════════════════════════════════════════════════════════════════════════════════════
 *  Yedekalma — DOSYA SİSTEMİ KAPISI (WP-001, denetim 2026-09-19)
 * ═══════════════════════════════════════════════════════════════════════════════════════
 *
 * ── NEDEN AYRI BİR BİLEŞEN ───────────────────────────────────────────────────────────
 * Bu koruma ilk yazımda doğrudan `class-rest-bridge.php` içine kondu ve boyut ratchet'i
 * REDDETTİ (`ARCH-010`: o dosyanın küçültme borcu ilan edilmiş, hedef 6900, bütçe 340).
 * Kapının kendi mesajı izlendi — *"Yeni davranışı hedeflenen sınıfa/bileşene yazın"* —
 * ve mantık buraya alındı. Aynı karar 2026-08-31'de `class-rest-guard.php` için de
 * verilmişti; bu, o emsalin ikinci uygulamasıdır.
 *
 * ── WP-001: SEMBOLİK BAĞ NE ELENİYOR NE DE SAYILIYOR (P1, sessiz veri kaybı) ─────────
 * `Yedekalma_Rest_Bridge::ya_leaf_reason()` dosyanın kendi deyimiyle "TEK KARAR NOKTASI"
 * ve dört çağıranı var (kapasite · parçalı · doğrudan yedek · hariç-tutma gezgini).
 * İçinde `is_link()` YOKTU ve `realpath` sonucu KÖK HAPSİNE sokulmuyordu — realpath
 * yalnız yedek klasörünü ve anahtar dizinini elemek için kullanılıyordu.
 *
 * İKİZ BUNU YAPIYOR: `client_agent/run.php` → `ya_walk_backup_root()` kök hapsi + `ya_outside_root`
 * sayacı taşıyor (BKP-112) ve sonucu panele bildiriyor. Eklentide `is_link` ÜÇ yerde
 * geçiyor (`ya_apply_zip()` silme ve yazma dalları, bir de yorum) — ÜÇÜ DE GERİ YÜKLEME (yazma/silme) yönünde;
 * YEDEK ALMA (okuma) yönünde HİÇ yoktu. Yani karar eklentide VARDI, tek yöne uygulanmıştı.
 *
 * İki karşıt arıza, tek eksik kontrol:
 *   (a) DOSYA bağı → kök dışı içerik arşive KÖK-İÇİ bir adla giriyordu. Komşu sitenin
 *       `wp-config.php`'si müşterinin arşivine düşebiliyor ve o arşiv `/dl` ile kimlik
 *       doğrulamasız indirilebiliyor. Geri yüklemede de içerik bağın kök-içi adına
 *       yazılır → kaynak dosya yanlış konuma taşınır.
 *   (b) DİZİN bağı → `FOLLOW_SYMLINKS` bilerek verilmediği için (sonsuz döngü riski)
 *       `hasChildren()` false döner, yaprak süzgecinde `! isFile()` ile atlanır ve
 *       ALT AĞACIN TAMAMI yedeğe hiç girmez. `Yedekalma_Backup_Walker` tam da "sessizce
 *       düşen dizin" için yazılmıştı (WP-701) ama yalnız `getChildren()`ın İSTİSNASINI
 *       sayıyordu; sembolik bağlı dizin istisna ATMAZ, sadece `false` döner. Kayıp
 *       `dir_unreadable` / `zip_add_failed` / `unreadable` sayaçlarının HİÇBİRİNE
 *       yazılmıyordu — `candidates` bile artmıyordu.
 *
 * `wp-content/uploads`ın ayrı diske bağlanması paylaşımlı/managed WordPress'te YAYGINDIR;
 * öyle bir sitede medya kütüphanesinin tamamı hiçbir yedekte olmayabilir ve müşteri bunu
 * ancak felaket gününde öğrenir.
 *
 * ⚠ DAVRANIŞ DEĞİŞMİYOR: bağ hâlâ İZLENMİYOR (döngü riski duruyor). Yalnız SAYILIYOR ve
 *   `diag` ile panele bildiriliyor — "ölçemedim" ile "temiz" artık ayrı.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Yedekalma_Fs_Guard {

	/**
	 * Çözülmüş yol site KÖKÜNÜN dışında mı? (WP-001/a)
	 *
	 * `true` dönerse çağıran dosyayı arşive ALMAMALI ve sayacı artırmalıdır.
	 * Kök çözülemiyorsa `false` döner — yani ÖLÇEMEDİĞİMİZDE dosyayı elemeyiz
	 * (fail-open BİLİNÇLİ: yanlış eleme sessiz veri kaybı olurdu ve bu bulgunun
	 * kendisi tam olarak odur).
	 *
	 * @param string|false $rp  `realpath()` sonucu (çağıran ZATEN hesapladıysa geçirilir)
	 * @param string       $abs Ham mutlak yol (yalnız `$rp` verilmediyse çözülür)
	 */
	public static function kok_disi_mi( $rp, $abs = '' ) {
		$root = @realpath( rtrim( ABSPATH, '/' . chr( 92 ) ) );
		if ( ! $root ) { return false; }          // ölçemedik → eleme YOK
		if ( ! $rp ) { $rp = @realpath( (string) $abs ); }
		if ( ! $rp ) { return false; }
		return ! Yedekalma_Rest_Bridge::ya_under_dir( $rp, $root );
	}

	/**
	 * ABSPATH'e göreli yolun GERÇEK (realpath) karşılığı, yine ABSPATH'e göreli.
	 *
	 * Tarayıcının koruma kararı (`Yedekalma_Admin::ya_protection_reason`) silme/karantina
	 * işleminin kullandığı realpath ile AYNI yola göre verilmeli: ham yolda `./wp-load.php`
	 * veya `wp-includes/../wp-load.php` kök dosyası kontrolünü atlatıyordu. Dosya yoksa ya da
	 * kökün dışına çözülüyorsa ham yol aynen döner.
	 */
	public static function kok_goreli( $rel ) {
		$root = @realpath( ABSPATH );
		$file = @realpath( rtrim( ABSPATH, '/' . chr( 92 ) ) . '/' . $rel );
		if ( ! $root || ! $file ) { return $rel; }
		$root = str_replace( chr( 92 ), '/', rtrim( $root, '/' . chr( 92 ) ) ) . '/';
		$file = str_replace( chr( 92 ), '/', $file );
		return ( strpos( $file, $root ) === 0 ) ? substr( $file, strlen( $root ) ) : $rel;
	}

	/** Kök dışı bağ sayacı — `diag.outside_root` olarak panele gider. */
	public static function kok_disi_say() {
		if ( ! isset( $GLOBALS['ya_outside_root'] ) ) { $GLOBALS['ya_outside_root'] = 0; }
		$GLOBALS['ya_outside_root']++;
	}

	/** Atlanan sembolik bağlı dizin sayacı — `diag.symlink_dir_skipped`. (WP-001/b) */
	public static function bagli_dizin_say() {
		if ( ! isset( $GLOBALS['ya_symlink_dir_skipped'] ) ) { $GLOBALS['ya_symlink_dir_skipped'] = 0; }
		$GLOBALS['ya_symlink_dir_skipped']++;
	}

	/** İki sayacın o anki değeri — `diag` gövdelerine tek yerden konur. */
	public static function diag_alanlari() {
		return [
			// BKP-3351 (denetim 2026-10-28): YETENEK BAYRAĞI — bu eklenti (≥ 1.68.9, BKP-2800) okunamayan
			// dizinin altını silme listesinden kendisi süzüyor (`yok_kaniti`); panel bayrak varken
			// `dir_unreadable > 0` için listenin TAMAMINI düşürmez. Modül ikizi: `ya_diag_fields()`.
			'yok_kaniti'          => 1,
			'outside_root'        => (int) ( isset( $GLOBALS['ya_outside_root'] ) ? $GLOBALS['ya_outside_root'] : 0 ),
			'symlink_dir_skipped' => (int) ( isset( $GLOBALS['ya_symlink_dir_skipped'] ) ? $GLOBALS['ya_symlink_dir_skipped'] : 0 ),
		];
	}

	/*
	 * ── BKP-2800 (denetim 2026-10-27): ARTIMLI "SİLİNDİ" İÇİN YOK KANITI — EACCES ≠ ENOENT ──
	 * Silinmiş tespiti `! @file_exists()` idi; üst dizinde arama (x) izni yoksa `file_exists`
	 * false döner (EACCES) ve dosya "silindi" yazılıyordu → zincirli geri yüklemede taban yazılır,
	 * silme döngüsü onu CANLI SİTEDEN siler. Kural: yol yalnız EN YAKIN VAR OLAN üst dizin
	 * `is_dir && is_readable && is_executable` ise silinmiştir; bu turda okunamayan dizinlerin
	 * (`Yedekalma_Backup_Walker`) altındaki yollar hiç silinmiş sayılmaz; liste tavanı aşılırsa
	 * (`false`) HİÇBİR yol silinmiş sayılmaz. Modül ikizi: `client_agent/ya_tarama.php::ya_yok_kaniti`.
	 */
	private static $okunamayan_dizinler = [];

	/** Gezgin bir dizini okuyamadı — yolu silme süzgecine yazar (tavan 2000; aşılınca `false`). */
	public static function okunamayan_dizin_kaydet( $abs ) {
		$abs = rtrim( (string) preg_replace( '#/+#', '/', str_replace( chr( 92 ), '/', (string) $abs ) ), '/' );
		if ( false === self::$okunamayan_dizinler ) { return; }
		if ( '' === $abs || count( self::$okunamayan_dizinler ) >= 2000 ) { self::$okunamayan_dizinler = false; return; }
		self::$okunamayan_dizinler[] = $abs;
	}

	/** @return string[]|false Parçalı kolda `$st`ye taşınır (statik istek sınırını geçmez). */
	public static function okunamayan_dizinler() {
		return self::$okunamayan_dizinler;
	}

	/** true = yol diskte KANITLI yok (ENOENT); false = var ya da ölçülemedi. */
	public static function yok_kaniti( $yol ) {
		$yol = (string) $yol;
		if ( '' === $yol || @file_exists( $yol ) || @is_link( $yol ) ) { return false; }
		$win = DIRECTORY_SEPARATOR === '\\';
		$d   = $yol;
		while ( true ) {
			$ust = dirname( $d );
			if ( $ust === $d || '' === $ust || '.' === $ust ) { return false; }
			$d = $ust;
			if ( @is_dir( $d ) ) { return @is_readable( $d ) && ( $win || @is_executable( $d ) ); }
			if ( @file_exists( $d ) ) { return false; }   // ata dizin değil → ölçülemedi
		}
	}

	/**
	 * Referans manifestteki yollardan GERÇEKTEN silinenler (tam + parçalı kol AYNI karar).
	 *
	 * @param array               $refFiles  `rel => meta`
	 * @param string              $root      site kökü
	 * @param string[]|false|null $dizinler  okunamayan dizinler; `false` = tavan aşıldı
	 * @return string[]
	 */
	public static function silinenler( $refFiles, $root, $dizinler ) {
		if ( false === $dizinler || ! is_array( $refFiles ) ) { return []; }
		$root = rtrim( str_replace( chr( 92 ), '/', (string) $root ), '/' );
		$out  = [];
		foreach ( $refFiles as $rrel => $_m ) {
			$rrel = ltrim( str_replace( chr( 92 ), '/', (string) $rrel ), '/' );
			if ( '' === $rrel || strpos( $rrel, '..' ) !== false ) { continue; }
			$abs = (string) preg_replace( '#/+#', '/', $root . '/' . $rrel );
			foreach ( (array) $dizinler as $p ) {
				if ( $abs === $p || 0 === strncmp( $abs, $p . '/', strlen( $p ) + 1 ) ) { continue 2; }
			}
			if ( self::yok_kaniti( $abs ) ) { $out[] = $rrel; }
		}
		return $out;
	}

	/*
	 * ── WP-2805 (denetim 2026-10-27): PARÇALI DOSYA LİSTESİ BAYT GÜVENLİ ─────────────────
	 * Liste `wp_json_encode( [ [mutlak, göreli], … ] )` ile yazılıyordu; WP'nin sağlık denetimi
	 * UTF-8 dışı adı (`\xC7al\xFDsma.pdf`) `?` ile değiştiriyor → yol diskte yok, dosya her
	 * parçalı yedekte düşüyordu (parçasız kol alıyor — §2 parite). Çift artık
	 * `{"v":2,"f":base64,"a":base64}`; okuyucu eski `[mutlak, göreli]` biçimini de tanır.
	 * Modül ikizi: `client_agent/ya_tarama.php::ya_liste_satiri` (BKP-2200).
	 */
	public static function liste_kodla( array $files ) {
		$out = [];
		foreach ( $files as $f ) {
			if ( is_array( $f ) && isset( $f[0], $f[1] ) ) {
				$out[] = [ 'v' => 2, 'f' => base64_encode( (string) $f[0] ), 'a' => base64_encode( (string) $f[1] ) ];
			}
		}
		return $out;
	}

	/** Liste girdisini `[mutlak, göreli]` çiftine çözer (yeni + eski biçim); çözülemezse null. */
	public static function liste_cifti( $d ) {
		if ( ! is_array( $d ) ) { return null; }
		if ( isset( $d['v'] ) && 2 === (int) $d['v'] ) {
			$f = isset( $d['f'] ) && is_string( $d['f'] ) ? base64_decode( $d['f'], true ) : false;
			$a = isset( $d['a'] ) && is_string( $d['a'] ) ? base64_decode( $d['a'], true ) : false;
			return ( false === $f || false === $a || '' === $f ) ? null : [ $f, $a ];
		}
		if ( isset( $d[0], $d[1] ) && is_string( $d[0] ) && is_string( $d[1] ) && '' !== $d[0] ) { return [ $d[0], $d[1] ]; }
		return null;
	}
}

/*
 * ── ARCH-010 (2026-09-19): GEZGIN BURAYA TASINDI ────────────────────────────────
 * Sinif `class-rest-bridge.php` icindeydi; o dosyanin KUCULTME BORCU var (hedef
 * 6900) ve WP-001 duzeltmesi tavani butcenin ustune cikardi. Boyut ratchet'inin
 * ogudu izlendi: 'Yeni davranisi hedeflenen bilesene yazin'. Gezgin bir DOSYA
 * SISTEMI sorumlulugudur; dogru yeri zaten burasidir. Davranis DEGISMEDI.
 */
/**
 * WP-701 (denetim 2026-09-03) — OKUNAMAYAN DİZİNİ SAYAN YİNELEYİCİ.
 *
 * `RecursiveIteratorIterator::CATCH_GET_CHILD` açılamayan bir dizinin `getChildren()`
 * istisnasını YUTAR ve o alt ağacın TAMAMI listeden düşer — hiçbir sayaç artmadan.
 * Ölçüldü (yapay ağaç): bayrakla çağırana sızan istisna 0, bayraksız 1.
 *
 * `client_agent/run.php`'deki `Ya_Backup_Walker`ın birebir ikizidir: istisnayı SAYAR,
 * sonra YENİDEN FIRLATIR — böylece `CATCH_GET_CHILD` onu yakalar, o dizin atlanır ve
 * tarama SÜRER (davranış değişmez, yalnız artık görünür olur).
 */
class Yedekalma_Backup_Walker extends RecursiveIteratorIterator {
    #[\ReturnTypeWillChange]
    public function callGetChildren() {
        try {
            return parent::callGetChildren();
        } catch ( \Throwable $e ) {
            $__d = '';
            try { $__d = (string) $this->current(); } catch ( \Throwable $e2 ) { $__d = ''; }
            Yedekalma_Rest_Bridge::ya_dizin_okunamadi( $__d );
            Yedekalma_Fs_Guard::okunamayan_dizin_kaydet( $__d );   // BKP-2800: artımlı silme süzgeci
            throw $e;   // CATCH_GET_CHILD yakalar → o dizin atlanır, tarama SÜRER
        }
    }

    /** WP-001/b: sembolik bagli dizin SESSIZCE dusuyordu — gerekce `class-fs-guard.php`. */
    #[\ReturnTypeWillChange]
    public function hasChildren( $allowLinks = false ) {
        $var = parent::hasChildren( $allowLinks );
        if ( ! $var ) {
            try {
                $c = $this->current();
                if ( $c && $c->isDir() && $c->isLink() && class_exists( 'Yedekalma_Fs_Guard' ) ) {
                    Yedekalma_Fs_Guard::bagli_dizin_say();
                }
            } catch ( \Throwable $e ) { /* sayaç best-effort — tarama asla durmaz */ }
        }
        return $var;
    }
}
