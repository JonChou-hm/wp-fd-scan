<?php
/**
 * ══ E-POSTA (IMAP) GERI YUKLEME — AYRI BIRIM (ARCH-010, denetim 2026-09-02) ═════════
 *
 * NEDEN AYRI DOSYA: `class-rest-bridge.php` PLANLI KUCULTME BORCU altindadir
 * (`scripts/file-size-baseline.json` → `_kucultme_borcu`, ilan tavani 7461 / hedef 6900).
 * Ikiz modulun BORC KAYDI kesim yerini zaten adlandirmisti: *"e-posta (IMAP) geri yukleme
 * dali dosyanin sonunda ~250 satirlik KENDI KENDINE YETEN bir bloktur ve ayrilabilir."*
 * WP kolunda ayni blok 100 satirdi ve ayni sekilde kendi kendine yetiyordu — bu turun
 * (RST-303 · WP-410) duzeltmeleri oraya girerken borc ERTELENMEDI, AYIRARAK odendi.
 * Kardes birimler ayni gerekceyle dogdu: `class-rest-guard.php`, `class-db-extra.php`.
 *
 * NE YAPAR: arsivdeki `eposta/<safeUser>/<klasor...>/<n>.eml` girdilerini musterinin IMAP
 * posta kutularina `imap_append` eder. DAVRANIS AYNEN TASINDI — tek degisiklik gorunurluk
 * (private → public) ve iki yardimcinin `self::` yerine `Yedekalma_Rest_Bridge::` ile
 * cagrilmasidir (IMAP acilisi ZATEN VAR OLAN `_public` sarmalayicisini kullanir).
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Yedekalma_Rest_Mail {

    /**
     * E-POSTA RESTORE (yerel): arşivdeki eposta/<safeUser>/<folder...>/<n>.eml girdilerini
     * müşterinin IMAP posta kutularına imap_append eder. YEREL hesaplar (yedekalma_pro_config
     * email_accounts, AES pass_enc) kullanılır — parola panelden GELMEZ. Message-ID ile dedup
     * (tekrar restore güvenli/idempotent). Posta kutusuna yalnızca EKLENİR, ASLA silinmez.
     * client_agent restore.php ya_restore_email_imap ile aynı mantık.
     */
    // AGT-268: `$mailScope` OPSİYONEL (varsayılan '') — eski çağıranlar ve eski panel
    // kırılmasın; niyet yalnız GELDİĞİNDE zorlanır. Bkz. `mail_hesabi_secildi_mi()`.
    public static function zipten_geri_yukle( $zipPath, $mailMap, $mailAccts, &$res, $mailScope = '' ) {
        if ( ! isset( $res['email'] ) ) { $res['email'] = [ 'appended' => 0, 'skipped_dup' => 0, 'accounts' => 0, 'errors' => [] ]; }
        // ══ WP-703 (denetim 2026-09-03): 0 İLETİ YAZILSA BİLE `ok:true` DÖNÜYORDU ══════
        // Üç sessiz yol vardı: (1) ZipArchive yoksa `return` — kayıt YOK; (2) zip açılamazsa
        // `return` — kayıt YOK; (3) `imap_append` iki denemede de düşerse HİÇBİR sayaç
        // artmıyordu. Ve hiçbir yerde `$res['ok'] = false` yapılmıyordu (`grep "res\['ok'\]"`
        // → 0 eşleşme); `$res` `ok=true` ile başlıyor, `mode='email'` seçildiğinde
        // `ya_apply_zip()` hiçbir şey yapmıyor ve WP-513 kapısı `mode` filtresi yüzünden
        // koşmuyordu. Sonuç: müşteri "posta kutumu geri yükle" der, hesap eşleşmez ya da
        // IMAP reddeder — panel `ok:true` alıp "geri yükleme başarılı" yazar, POSTA KUTUSU
        // BOŞTUR. Mail bileşeni faturalanabilir; felaket kurtarma anında en pahalı yanlış bilgi.
        // Modülde bu ZATEN düzeltilmişti (`client_agent/restore.php::ya_restore_email_imap()`:
        // `$okReal = ($appended > 0);` + skNoAcct/skConn/skAppend/skDup/skRead kırılımı);
        // ikizine taşınmamıştı. 1.63.0'da bu blok parite kapısının GÖRMEDİĞİ dosyaya taşındı.
        if ( ! class_exists( 'ZipArchive' ) ) {
            $res['email']['errors'][] = 'no_ziparchive';
            $res['ok'] = false;
            return;
        }
        ya_set_time_limit( 0 );
        $zip = new ZipArchive();
        if ( $zip->open( $zipPath ) !== true ) {
            $res['email']['errors'][] = 'zip_open_failed';
            $res['ok'] = false;
            return;
        }
        // ── WP-3010 (2026-10-06): POSTASIZ ARŞİV + IMAP'SIZ SUNUCU = SAHTE "BAŞARISIZ" ──────
        // IMAP kontrolü arşivde .eml OLUP OLMADIĞINA bakılmadan ÖNCE yapılıyordu. php-imap kapalı
        // her sunucuda (paylaşımlı hosting'de sık) postası olmayan TAM bir yedeğin geri yüklemesi
        // `ok:false` dönüyor ve wp-admin "Geri yükleme başarısız oldu" diyordu — oysa dosyalar ve
        // veritabanı EKSİKSİZ geri yüklenmişti (ölçüldü, gerçek WP 6.x + PHP 8.3, php-imap yok:
        // 3783/3783 dosya, DB ok, yine de "Restore failed."). Kullanıcıyı ikinci kez geri yüklemeye
        // iten yanlış bilgi. Modül ikizi (`client_agent/restore.php`) bunu zaten doğru yapıyordu
        // ("IMAP hesabı/eklentisi yok — e-posta geri yüklemesi atlandı", ok:true). Kural: arşivde
        // posta YOKSA e-posta bileşeni boştur, IMAP gerekmez. Posta VARSA eski davranış aynen.
        $__postaVar = false;
        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $__ad = (string) $zip->getNameIndex( $i );
            if ( stripos( $__ad, 'eposta/' ) === 0 && strtolower( substr( $__ad, -4 ) ) === '.eml' ) { $__postaVar = true; break; }
        }
        if ( ! $__postaVar ) {
            $zip->close();
            return;
        }
        if ( ! function_exists( 'imap_open' ) ) {
            $zip->close();
            $res['email']['errors'][] = 'no_imap_ext';
            $res['ok'] = false;
            return;
        }
        // Arşivde HİÇ .eml var mıydı? "kaynak boştu" ile "yazamadık" ayrı arızalardır.
        $__emlVardi = 0;
        $__skAppend = 0;
        $__skRead   = 0;
        $__sonImapHata = '';

        // Yerel hesapları sanitize-user anahtarıyla indeksle (backup safeUser ile AYNI sanitizasyon).
        $accts = Yedekalma_Rest_Bridge::ya_email_accounts_raw();
        $auth  = new Yedekalma_Auth();
        $byKey = [];
        foreach ( $accts as $a ) {
            if ( ! is_array( $a ) || empty( $a['user'] ) ) continue;
            $byKey[ preg_replace( '/[^A-Za-z0-9._@-]/', '_', (string) $a['user'] ) ] = $a;
        }
        // 🔴 WP-002 (denetim 2026-09-09): BU DAL `$res['ok']`'a DOKUNMUYORDU.
        // WP-703 üç sessiz yolu kapattı (imap yok · ZipArchive yok · zip açılamadı) ama
        // BEŞİNCİ ve EN OLASI yol açık kaldı: sitede hiç e-posta hesabı tanımlı değilse
        // `$byKey` boş olur ve fonksiyon `errors[]` yazıp SESSİZCE dönerdi. `$res`
        // `['ok' => true, …]` ile başladığı ve `mode='email'`'de başka kapı koşmadığı için
        // panel `ok:true` alıyor, işi %100 "Geri Yükleme Tamamlandı" damgalıyor ve
        // `RestoreService.php:789` `return true` diyordu. POSTA KUTUSU BOŞTU.
        // Bu TAM OLARAK felaket kurtarma senaryosudur: müşteri siteyi temiz bir kuruluma
        // geri yükler, eklentiyi kurar, hesapları HENÜZ girmemiştir.
        // Modül ikizi (`client_agent/restore.php:1728`) bunu zaten fail-closed yapıyordu:
        // `$okReal = ($appended > 0);` — ders ikizine taşınmamıştı.
        if ( empty( $byKey ) ) {
            // Teşhis: arşivde HANGİ hesaplar var? Kullanıcı `mail_map` ile eşleme
            // yapabilsin diye adları zip girdilerinden TÜRETİYORUZ (uydurmuyoruz).
            // Girdi biçimi: `eposta/<safeUser>/<klasor>/<n>.eml`
            $arsivHesaplari = [];
            for ( $i = 0; $i < $zip->numFiles; $i++ ) {
                $ad = $zip->getNameIndex( $i );
                if ( ! is_string( $ad ) ) { continue; }
                if ( preg_match( '#^eposta/([^/]+)/#', $ad, $m ) ) {
                    $arsivHesaplari[ $m[1] ] = true;
                }
            }
            $arsivHesaplari = array_keys( $arsivHesaplari );
            $zip->close();
            $res['email']['errors'][] = 'no_local_accounts';
            $res['ok']    = false;
            $res['error'] = 'email_restore_no_accounts';
            $res['email']['hint'] = sprintf(
                /* translators: %s: mailbox names found in the archive */
                __( 'Arşivdeki hesap(lar): %s | Bu sitede tanımlı IMAP hesabı YOK. Geri yükleme YAPILMADI — önce e-posta hesaplarını tanımlayın ya da eşleme (mail_map) verin.', 'yedekalma' ),
                ( ! empty( $arsivHesaplari ) ? implode( ', ', array_slice( $arsivHesaplari, 0, 10 ) ) : __( '(arşivde e-posta klasörü bulunamadı)', 'yedekalma' ) )
            );
            return;
        }
        $singleAcc = ( count( $byKey ) === 1 ) ? reset( $byKey ) : null;

        $conns   = []; // ackey => ['mbox'=>, 'ref'=>, 'delim'=>] | false
        $seenIds = []; // "ackey|mailbox" => [msgid=>1]
        $kutuDuzeltme = []; // QA-7208 / LOGIC-6103: "ackey|öneksiz ad" => "INBOX<ayıraç>ad"

        for ( $i = 0; $i < $zip->numFiles; $i++ ) {
            $name = (string) $zip->getNameIndex( $i );
            if ( stripos( $name, 'eposta/' ) !== 0 || strtolower( substr( $name, -4 ) ) !== '.eml' ) continue;
            $rel   = substr( $name, strlen( 'eposta/' ) ); // <safeUser>/<folder...>/<n>.eml
            $parts = explode( '/', $rel );
            if ( count( $parts ) < 2 ) continue;
            $safeUser = $parts[0];
            // RST-303: seçim filtresi `$singleAcc` yedeğinden ÖNCE — sonra çalışsaydı seçilmeyen
            // kutunun iletileri yereldeki tek hesaba boşalırdı (parametre imzada duruyor,
            // gövdede HİÇ okunmuyordu; yani seçim sessiz bir noop'tu).
            if ( ! Yedekalma_Rest_Guard::mail_hesabi_secildi_mi( $safeUser, $mailAccts, $mailScope ) ) { continue; }
            // Hesap eşleme: doğrudan safeUser → yerel; yoksa mail_map ile; yoksa tek-hesap fallback.
            $acct = null;
            if ( isset( $byKey[ $safeUser ] ) ) { $acct = $byKey[ $safeUser ]; }
            elseif ( isset( $mailMap[ $safeUser ] ) && isset( $byKey[ preg_replace( '/[^A-Za-z0-9._@-]/', '_', (string) $mailMap[ $safeUser ] ) ] ) ) { $acct = $byKey[ preg_replace( '/[^A-Za-z0-9._@-]/', '_', (string) $mailMap[ $safeUser ] ) ]; }
            elseif ( $singleAcc ) { $acct = $singleAcc; }
            if ( ! $acct ) { continue; }
            $ackey = preg_replace( '/[^A-Za-z0-9._@-]/', '_', (string) $acct['user'] );

            // WP-410: arşiv girdi adının orta segmentleri SÜZGEÇSİZ posta kutusu adına çevriliyordu.
            $folderSegs = Yedekalma_Rest_Guard::imap_kutu_segmentleri( array_slice( $parts, 1, count( $parts ) - 2 ) );

            $__emlVardi++;
            $eml = $zip->getFromIndex( $i );
            if ( $eml === false || $eml === '' ) { $__skRead++; continue; }

            if ( ! array_key_exists( $ackey, $conns ) ) {
                $host = trim( (string) ( isset( $acct['host'] ) ? $acct['host'] : '' ) );
                $user = trim( (string) ( isset( $acct['user'] ) ? $acct['user'] : '' ) );
                if ( $host === '' || $user === '' ) { $conns[ $ackey ] = false; continue; }
                $port = isset( $acct['port'] ) ? (int) $acct['port'] : 993; $ssl = ! empty( $acct['ssl'] );
                if ( $port <= 0 || $port > 65535 ) { $port = $ssl ? 993 : 143; }
                $pass = ! empty( $acct['pass_enc'] ) ? $auth->decrypt( $acct['pass_enc'] ) : '';
                $iflags = ya_imap_flags_host( $ssl, $host );   // SEC-903: TEK KAYNAK · SEC-6102: Gmail'de doğrulama (yedekalma.php)
                $ref = '{' . $host . ':' . $port . $iflags . '/user="' . str_replace( [ '"', '}' ], '', $user ) . '"}';
                $mbox = Yedekalma_Rest_Bridge::ya_imap_open_robust_public( $ref . 'INBOX', $user, $pass, 0, 1 );
                if ( ! $mbox ) {
                    $__cErr = (string) @imap_last_error();
                    @imap_errors(); @imap_alerts(); $conns[ $ackey ] = false;
                    // SEC-6102/AGT-7205: sertifika hatası "bağlanamadı/parola" ile karışmasın.
                    $res['email']['errors'][] = ( ya_imap_sertifika_hatasi_mi( $__cErr ) ? 'imap_cert_failed: ' : 'connect_failed: ' )
                        . $user . '@' . $host . ( $__cErr !== '' ? ' — ' . ya_imap_hata_aciklamasi( $__cErr ) : '' );
                    continue;
                }
                // UI-9125 (denetim 2026-11-19): yedek/test yollarıyla aynı — doğrulamalı bağlantı kuruldu,
                // WP-8402 sertifika uyarısı artık geçersiz (7 gün yersiz "yedeklenmez" uyarısı kalmasın).
                ya_imap_sertifika_hatasi_temizle( $iflags );
                $delim = '.';
                $boxes = @imap_getmailboxes( $mbox, $ref, '*' );
                if ( is_array( $boxes ) && ! empty( $boxes ) && isset( $boxes[0]->delimiter ) && $boxes[0]->delimiter !== '' ) { $delim = $boxes[0]->delimiter; }
                $conns[ $ackey ] = [ 'mbox' => $mbox, 'ref' => $ref, 'delim' => $delim ];
                $res['email']['accounts']++;
            }
            $conn = $conns[ $ackey ];
            if ( ! $conn ) { continue; }

            $mailbox = empty( $folderSegs ) ? 'INBOX' : implode( $conn['delim'], $folderSegs );
            if ( isset( $kutuDuzeltme[ $ackey . '|' . $mailbox ] ) ) { $mailbox = $kutuDuzeltme[ $ackey . '|' . $mailbox ]; }   // QA-7208 / LOGIC-6103
            $target  = $conn['ref'] . $mailbox;

            // Message-ID dedup (hedef kutu başına bir kez topla).
            $sk = $ackey . '|' . $mailbox;
            if ( ! isset( $seenIds[ $sk ] ) ) {
                $seenIds[ $sk ] = [];
                if ( @imap_reopen( $conn['mbox'], $target ) ) {
                    $n = (int) @imap_num_msg( $conn['mbox'] );
                    if ( $n > 0 ) {
                        $ov = @imap_fetch_overview( $conn['mbox'], '1:' . $n );
                        if ( is_array( $ov ) ) { foreach ( $ov as $o ) { if ( ! empty( $o->message_id ) ) { $seenIds[ $sk ][ $o->message_id ] = 1; } } }
                    }
                }
            }
            $mid = '';
            if ( preg_match( '/^Message-ID:\s*(<[^>\r\n]+>)/im', substr( $eml, 0, 8000 ), $mm ) ) { $mid = $mm[1]; }
            if ( $mid !== '' && isset( $seenIds[ $sk ][ $mid ] ) ) { $res['email']['skipped_dup']++; continue; }

            $ok = @imap_append( $conn['mbox'], $target, $eml );
            if ( ! $ok ) {
                // === QA-7208 (denetim 2026-11-14): LOGIC-6103 + RST-7203 İKİZİ =====================
                // cPanel/Dovecot `prefix=INBOX.` ad alanında yeni kutu yalnız `INBOX<ayıraç>` altında
                // açılabilir; öneksiz `Sent`/`Arsiv` için CREATE/APPEND reddedilir ve o klasörler hiç
                // geri yüklenmezdi. AMA önekli deneme YALNIZ hedef kutu YOKSA ve CREATE BAŞARISIZSA
                // yapılır (RST-7203): kutu varken APPEND'in reddi kota/boyut gibi gerçek bir red
                // demektir — o durumda önekle denemek canlı hesapta boş `INBOX.<kutu>` açar ve
                // klasörü ikiye böler.
                $__kutuVar = is_array( @imap_list( $conn['mbox'], $conn['ref'], $mailbox ) );
                if ( ! $__kutuVar ) {
                    $__olustu = (bool) @imap_createmailbox( $conn['mbox'], $target );
                    if ( $__olustu ) {
                        $ok = @imap_append( $conn['mbox'], $target, $eml );
                    } elseif ( strcasecmp( $mailbox, 'INBOX' ) !== 0 && stripos( $mailbox, 'INBOX' . $conn['delim'] ) !== 0 ) {
                        $__alt = 'INBOX' . $conn['delim'] . $mailbox;
                        $__altVar = is_array( @imap_list( $conn['mbox'], $conn['ref'], $__alt ) );
                        if ( $__altVar || @imap_createmailbox( $conn['mbox'], $conn['ref'] . $__alt ) ) {
                            // Önekli kutu ZATEN varsa (önceki bir geri yükleme) Message-ID tekilleştirmesi
                            // onun içeriğine göre yapılır — aynı ileti ikinci kez eklenmesin.
                            $__altSk = $ackey . '|' . $__alt;
                            if ( ! isset( $seenIds[ $__altSk ] ) ) {
                                $seenIds[ $__altSk ] = [];
                                if ( $__altVar && @imap_reopen( $conn['mbox'], $conn['ref'] . $__alt ) ) {
                                    $__n = (int) @imap_num_msg( $conn['mbox'] );
                                    $__ov = $__n > 0 ? @imap_fetch_overview( $conn['mbox'], '1:' . $__n ) : [];
                                    if ( is_array( $__ov ) ) { foreach ( $__ov as $o ) { if ( ! empty( $o->message_id ) ) { $seenIds[ $__altSk ][ $o->message_id ] = 1; } } }
                                }
                            }
                            // Bu bağlantıda aynı kutu adı için hep önekli ad kullanılır.
                            $kutuDuzeltme[ $ackey . '|' . $mailbox ] = $__alt;
                            $sk = $__altSk;
                            if ( $mid !== '' && isset( $seenIds[ $sk ][ $mid ] ) ) { $res['email']['skipped_dup']++; @imap_errors(); continue; }
                            $ok = @imap_append( $conn['mbox'], $conn['ref'] . $__alt, $eml );
                        }
                    }
                }
            }
            if ( $ok ) {
                $res['email']['appended']++;
                if ( $mid !== '' ) { $seenIds[ $sk ][ $mid ] = 1; }
            } else {
                $__skAppend++;
                if ( $__sonImapHata === '' ) { $__sonImapHata = (string) @imap_last_error(); }
            }
            @imap_errors();
        }
        foreach ( $conns as $c ) { if ( is_array( $c ) && isset( $c['mbox'] ) ) { @imap_close( $c['mbox'] ); } }
        $zip->close();

        // WP-703 — DÜRÜSTLÜK: arşivde .eml VARDI ama HİÇBİRİ yazılamadıysa bu BAŞARI DEĞİLDİR.
        // (Arşivde hiç .eml yoksa `$__emlVardi === 0` olur; o meşru durumda `ok` bozulmaz.)
        $res['email']['skipped_append'] = $__skAppend;
        $res['email']['skipped_read']   = $__skRead;
        if ( $__sonImapHata !== '' ) { $res['email']['imap_error'] = $__sonImapHata; }
        if ( $__emlVardi > 0 && (int) $res['email']['appended'] === 0 ) {
            $res['ok'] = false;
            $res['error'] = 'email_restore_empty';
            $res['email']['errors'][] = 'hicbir_ileti_yazilamadi'
                . ( $__sonImapHata !== '' ? ': ' . $__sonImapHata : '' );
        }
    }
}
