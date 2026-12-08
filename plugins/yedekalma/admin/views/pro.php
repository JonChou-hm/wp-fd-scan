<?php
/**
 * Yedekalma Pro — bileşen bazlı yönetim menüsü.
 *
 * Sekmeler: Bağlantı · Dosya Sistemi · Veritabanı · E-posta.
 * Sıfır-veri ilkesi: yedek içeriği müşteri sunucusundan çıkar; yedekalma.com'a uğramaz.
 * Zamanlama + depolama hedefi yedekalma.com panelinde yönetilir (panel-tetikleme modeli —
 * PHP yedekleme modülüyle aynı). Bu menüde YALNIZCA neyin yedekleneceği ayarlanır:
 * bileşen kapsamı (dosya/veritabanı/e-posta), hariç tutulan yollar ve şifreleme (BYOK).
 *
 * Beklenen değişkenler: $pro (config dizisi), $is_connected (bool), $connect_email (string).
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

$comp = isset( $pro['components'] ) && is_array( $pro['components'] ) ? $pro['components'] : [];
?>
<div class="wrap yedekalma-pro-wrap">
    <h1 style="display:flex;align-items:center;gap:10px;">
        <span class="dashicons dashicons-shield-alt" style="color:#2563eb;"></span>
        <?php esc_html_e( 'Yedekalma Pro', 'yedekalma' ); ?>
    </h1>
    <?php
    // ── SAYFA BAŞLIĞI — ÜÇ PARAGRAFTAN TEK SATIRA (1.59.3, 2026-08-22) ──────────────────
    // Burada 4 satırlık bir paragraf, mavi bir bilgi kutusu ve ayrı bir "geri yükleme
    // Yedekler sayfasında" satırı vardı. Operatörün tespiti: "bu kısmı kimse okumaz".
    // Ölçülebilir sebebi de var — 1.59.x'te bağlanma kartına "yedeğin nerede hazırlandığı,
    // nereye gittiği, bağlanmanın ne işe yaradığı" cümlesi eklendi. Yani üstteki paragraf
    // artık AYNI ŞEYİ İKİNCİ KEZ söylüyordu; iki kez söylenen şey bir kez bile okunmuyor.
    //
    // Kalan iki bilgi GERÇEKTEN işe yarıyor ve KORUNDU, ama kutuya değil satıra alındı:
    //   · yerel yedekleme başka yerde (Kontrol Paneli)
    //   · geri yükleme / dışarıdan yükleme başka yerde (Yedekler)
    // Bunlar "yanlış sayfada arama" hatasını önler; anlatım değil YÖN TARİFİDİR.
    ?>
    <p style="color:#64748b;font-size:13px;margin:2px 0 0;display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;">
        <span><?php esc_html_e( 'Sitenizi yedekalma.com bulut hizmetine bağlar.', 'yedekalma' ); ?></span>
        <span>
            <span class="dashicons dashicons-admin-home" style="font-size:15px;width:15px;height:15px;vertical-align:text-bottom;color:#94a3b8;"></span>
            <?php
            printf(
                /* translators: %s: Kontrol Paneli sayfası bağlantısı */
                esc_html__( 'Yerel yedekleme: %s', 'yedekalma' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=yedekalma' ) ) . '">' . esc_html__( 'Kontrol Paneli', 'yedekalma' ) . '</a>'
            );
            ?>
        </span>
        <span>
            <span class="dashicons dashicons-backup" style="font-size:15px;width:15px;height:15px;vertical-align:text-bottom;color:#94a3b8;"></span>
            <?php
            printf(
                /* translators: %s: Yedekler sayfası bağlantısı */
                esc_html__( 'Geri yükleme ve .zip/.sql içe aktarma: %s', 'yedekalma' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=yedekalma-backups' ) ) . '">' . esc_html__( 'Yedekler', 'yedekalma' ) . '</a>'
            );
            ?>
        </span>
    </p>

    <h2 class="nav-tab-wrapper" style="margin-top:18px;">
        <a href="#" class="nav-tab nav-tab-active" data-ya-tab="baglanti"><span class="dashicons dashicons-admin-links" style="font-size:15px;height:15px;width:15px;"></span> <?php esc_html_e( 'Bağlantı', 'yedekalma' ); ?></a>
        <?php
        // Dosya/Veritabanı/E-posta sekmeleri: bağlı DEĞİLKEN görünür ama PASİF (soluk + tıklanamaz);
        // Google ile bağlanınca aktifleşir. JS bu 'ya-tab-disabled' sınıfını yok sayar.
        $ya_dis_cls = $is_connected ? '' : ' ya-tab-disabled';
        $ya_dis_att = $is_connected ? '' : ' style="opacity:.5;cursor:not-allowed;" title="' . esc_attr__( 'Google ile bağlanınca aktifleşir', 'yedekalma' ) . '"';
        ?>
        <a href="#" class="nav-tab<?php echo esc_attr( $ya_dis_cls ); ?>" data-ya-tab="dosya"<?php echo $ya_dis_att; // phpcs:ignore ?>><span class="dashicons dashicons-media-default" style="font-size:15px;height:15px;width:15px;"></span> <?php esc_html_e( 'Dosya Sistemi', 'yedekalma' ); ?></a>
        <a href="#" class="nav-tab<?php echo esc_attr( $ya_dis_cls ); ?>" data-ya-tab="veritabani"<?php echo $ya_dis_att; // phpcs:ignore ?>><span class="dashicons dashicons-database" style="font-size:15px;height:15px;width:15px;"></span> <?php esc_html_e( 'Veritabanı', 'yedekalma' ); ?></a>
        <a href="#" class="nav-tab<?php echo esc_attr( $ya_dis_cls ); ?>" data-ya-tab="eposta"<?php echo $ya_dis_att; // phpcs:ignore ?>><span class="dashicons dashicons-email" style="font-size:15px;height:15px;width:15px;"></span> <?php esc_html_e( 'E-posta', 'yedekalma' ); ?></a>
    </h2>

    <div id="ya-pro-msg" style="margin:12px 0;font-size:13px;"></div>

    <!-- ════════════ SEKME: BAĞLANTI ════════════ -->
    <div class="ya-pro-panel" data-ya-panel="baglanti">
        <?php if ( $is_connected ) : ?>
            <?php
            // Google dönüşünden sonraki YENİLEME (JS ya_connected=1 ekler): bağlantının yeni
            // kurulduğunu bir kez söyle. Önceden bu onay, yenilemeden ÖNCE 1.2 sn boyunca
            // "bağlı değil" ekranının üstünde gösteriliyordu — kullanıcı iki farklı ekran
            // görüp hata sanıyordu. Sadece görüntüleme; nonce gerektirmez.
            if ( isset( $_GET['ya_connected'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                ?>
                <div class="notice notice-success is-dismissible" style="margin:0 0 12px;">
                    <p><?php esc_html_e( 'Bağlantı tamamlandı. Pro özellikleri artık açık.', 'yedekalma' ); ?></p>
                </div>
            <?php endif; ?>
            <div class="notice notice-success inline" style="padding:14px;border-left:4px solid #16a34a;background:#fff;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <p style="margin:0;font-size:14px;flex:1;min-width:220px;display:flex;align-items:center;gap:6px;">
                    <span class="dashicons dashicons-yes-alt" style="color:#16a34a;font-size:18px;width:18px;height:18px;line-height:18px;flex:none;"></span>
                    <span><?php esc_html_e( 'Yedekalma hesabınıza bağlısınız.', 'yedekalma' ); ?>
                    <?php if ( $connect_email ) : ?>
                        <strong><?php echo esc_html( $connect_email ); ?></strong>
                    <?php endif; ?></span>
                </p>
                <button type="button" class="button ya-disconnect-btn" style="display:inline-flex;align-items:center;gap:6px;color:#dc2626;border-color:#fecaca;">
                    <span class="dashicons dashicons-no-alt" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span>
                    <?php esc_html_e( 'Bağlantıyı kes', 'yedekalma' ); ?>
                </button>
            </div>

            <!-- "Yedekleme durumu" + "Son Yedekler" ASYNC yüklenir (render_pro bloklamasın →
                 sayfa ANINDA açılır; bu iki parça AJAX yedekalma_pro_status ile gelir, o sırada
                 SPINNER görünür). Placeholder JS tarafından dönen HTML ile değiştirilir. -->
            <div id="ya-pro-status-async" style="margin-top:14px;">
                <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px;display:flex;align-items:center;gap:10px;color:#64748b;font-size:13px;">
                    <span class="spinner is-active" style="float:none;margin:0;width:20px;height:20px;"></span>
                    <?php esc_html_e( 'Yedekleme durumu ve son yedekler yükleniyor…', 'yedekalma' ); ?>
                </div>
            </div>

            <?php
            // ── YEDEKLEME DURUMU (panelle aynı) ──────────────────────────────────────────
            // NOT: $pro_status artık render_pro'da NULL (async). Aşağıdaki server-side blok yalnız
            // veri DOLU gelirse (geriye-uyum) çizer; normalde AJAX parçası (_pro-status.php) çizer.
            // "Bağlısınız" yeşil kutusu tek başına, ödeme bekleyen/süresi dolmuş domainlerde
            // "yedek alınıyor" yanlış izlenimi veriyordu. Panelle birebir aynı durumu göster:
            // ödeme bekleniyor → yedekleme başlamadı; süresi doldu → durdu; aktif → çalışıyor.
            // KART TEK KAYNAKTA: admin/views/_status-card.php (iki sütun: Yedekleme | Üyelik).
            // Aynı markup iki dosyada kopyalıydı ve sürekli birbirinden ayrı düşüyordu.
            if ( isset( $pro_status ) && is_array( $pro_status ) ) {
                echo '<div style="margin-top:14px;">';
                include YEDEKALMA_PLUGIN_DIR . 'admin/views/_status-card.php';
                echo '</div>';
            }
            ?>

            <?php // SON YEDEK LİSTESİ KALDIRILDI (2026-08-01) — bkz. _pro-status.php'deki not.
            // Liste "Yedekler" sayfasında tam hâliyle var; burada yalnızca oraya götüren buton
            // durur. Blok $pro_recent'ten BAĞIMSIZ gösterilir (liste yok, veri de gerekmiyor). ?>
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px;margin-top:14px;">
                <p style="margin:0;display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-backups' ) ); ?>" class="button" style="display:inline-flex;align-items:center;gap:6px;"><span class="dashicons dashicons-backup" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span> <?php esc_html_e( 'Yedekleri Yönet & Geri Yükle', 'yedekalma' ); ?></a>
                    <a href="<?php echo esc_url( isset( $pro_panel_url ) ? $pro_panel_url : 'https://yedekalma.com' ); ?>" target="_blank" rel="noopener" class="button button-primary" style="display:inline-flex;align-items:center;gap:6px;"><span class="dashicons dashicons-external" style="font-size:16px;width:16px;height:16px;line-height:16px;"></span> <?php esc_html_e( 'Yedekalma panelini aç', 'yedekalma' ); ?></a>
                </p>
            </div>
        <?php else : ?>
            <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:22px;margin-top:6px;">
                <h3 style="margin:0 0 6px;"><?php esc_html_e( 'Pro özelliklerini açmak için Yedekalma\'ya bağlanın', 'yedekalma' ); ?></h3>
                <?php
                // ── ÖZET: DÖRT MADDE ALT ALTA DEĞİL, TEK SATIRDA (1.59.2, 2026-08-22) ──────
                // Madde listesi dikeyde 4 satır + kenar boşluğu yiyordu ve "Google ile bağlan"
                // düğmesini aşağı itiyordu. İçerik değişmedi, YERLEŞİMİ değişti: kısa etiketler
                // yan yana sarmalanır (dar ekranda kendiliğinden alta iner).
                //
                // Ayrıca "NEDEN gerekli" tek cümleyle en üste alındı. Dört yetenek saymak,
                // kullanıcının sorduğu soruyu ("bunu neden yapayım, verim nereye gidiyor")
                // cevaplamıyordu; cevap listenin kendisinde değil, o cümlededir.
                ?>
                <p style="color:#475569;font-size:13px;line-height:1.6;margin:6px 0 10px;max-width:760px;">
                    <?php esc_html_e( 'Yedekleriniz siteniz üzerinde hazırlanır, şifrelenir ve doğrudan sizin depolamanıza gider — bizim sunucumuzda durmaz. Bağlanmak, bu işi sizin yerinize zamanlayıp sonucunu izlemek içindir.', 'yedekalma' ); ?>
                </p>
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin:0 0 14px;">
                    <?php
                    $ya_ozellikler = [
                        __( 'Otomatik zamanlama', 'yedekalma' ),
                        __( 'Kendi depolamanız (Drive · S3 · OneDrive)', 'yedekalma' ),
                        __( 'AES-256 — anahtar sizde', 'yedekalma' ),
                        __( 'İzleme ve uyarı', 'yedekalma' ),
                    ];
                    foreach ( $ya_ozellikler as $ya_oz ) :
                        ?>
                        <span style="background:#f1f5f9;border:1px solid #e2e8f0;border-radius:999px;padding:3px 11px;font-size:12px;color:#334155;white-space:nowrap;"><?php echo esc_html( $ya_oz ); ?></span>
                    <?php endforeach; ?>
                </div>

                <?php
                // ── D1 (2026-08-22): HESAP AÇILMADAN ÖNCE AÇIK RIZA ────────────────────────
                // Bu düğme yalnız "bağlan" demiyor: yedekalma.com'da MÜŞTERİ HESABI AÇIYOR
                // (backend `PluginGoogleConnect` → `INSERT INTO users`). Panelden kayıtta
                // Kullanım Koşulları + KVKK açık rızası ZORUNLUYKEN bu yol onları hiç
                // sormuyordu; ölçüldü (2026-08-22): 6 hesabın 3'ünde rıza kaydı YOKTU.
                //
                // Bağlantı adresleri ve rıza metni SÜRÜMÜ API'den gelir (`legalUrl`),
                // eklentiye GÖMÜLMEZ — koşullar değişince WP.org sürümü gerekmesin diye.
                // Sürüm alınamazsa düğme AÇILMAZ (fail-closed): `version=unknown` ile kayıt
                // yazmak, hukuki ispatı baştan çöpe atmak olurdu.
                ?>
                <div style="display:flex;gap:18px;flex-wrap:wrap;align-items:flex-start;">
                  <div style="flex:1 1 380px;min-width:300px;">
                <div id="ya-consent-box" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px;margin:4px 0 16px;font-size:13px;line-height:1.6;color:#334155;">
                    <label for="ya-consent-terms" style="display:flex;gap:9px;align-items:flex-start;cursor:pointer;margin-bottom:9px;">
                        <input type="checkbox" id="ya-consent-terms" style="margin-top:3px;flex:none;">
                        <span>
                            <?php
                            printf(
                                /* translators: 1: Kullanım Koşulları bağlantısı, 2: Gizlilik Politikası bağlantısı */
                                esc_html__( '%1$s ve %2$s belgelerini okudum, kabul ediyorum.', 'yedekalma' ),
                                '<a id="ya-legal-terms" href="https://yedekalma.com/legal/#terms" target="_blank" rel="noopener noreferrer">'
                                    . esc_html__( 'Kullanım Koşulları', 'yedekalma' ) . '</a>',
                                '<a id="ya-legal-privacy" href="https://yedekalma.com/legal/#privacy" target="_blank" rel="noopener noreferrer">'
                                    . esc_html__( 'Gizlilik Politikası', 'yedekalma' ) . '</a>'
                            );
                            ?>
                        </span>
                    </label>
                    <label for="ya-consent-transfer" style="display:flex;gap:9px;align-items:flex-start;cursor:pointer;">
                        <input type="checkbox" id="ya-consent-transfer" style="margin-top:3px;flex:none;">
                        <span>
                            <?php
                            printf(
                                /* translators: %s: KVKK Aydınlatma Metni bağlantısı */
                                esc_html__( '%s kapsamında, verilerimin yurt dışındaki sunuculara aktarılmasına açık rıza gösteriyorum.', 'yedekalma' ),
                                '<a id="ya-legal-kvkk" href="https://yedekalma.com/legal/#kvkk" target="_blank" rel="noopener noreferrer">'
                                    . esc_html__( 'KVKK Aydınlatma Metni', 'yedekalma' ) . '</a>'
                            );
                            ?>
                        </span>
                    </label>
                    <?php
                    // ── ÜÇÜNCÜ ONAY: ZORUNLU DEĞİL (1.59.0) ────────────────────────────
                    // Diğer ikisinden farkı: müşteri bunu KALDIRABİLİR. Rıza ancak
                    // reddedilebiliyorsa gerçek rızadır; zorunlu bir kutuya "onay" demek
                    // kendimizi kandırmak olur. Varsayılan işaretli gelir (politikamız bu)
                    // ama karar müşterinindir ve seçimi `plugin_connect_flows`ta saklanır.
                    // Sağdaki kutu, neyi onayladığını SAYIYLA gösterir — sayılar API'den.
                    ?>
                    <label for="ya-consent-cleanup" style="display:flex;gap:9px;align-items:flex-start;cursor:pointer;margin-top:11px;padding-top:11px;border-top:1px solid #e2e8f0;">
                        <input type="checkbox" id="ya-consent-cleanup" checked style="margin-top:3px;flex:none;">
                        <span>
                            <strong><?php esc_html_e( 'Otomatik eski yedek temizlemeyi açmak istiyorum.', 'yedekalma' ); ?></strong>
                            <span style="display:block;color:#64748b;font-size:12px;margin-top:2px;">
                                <?php esc_html_e( 'İsteğe bağlıdır — bu kutuyu şimdi kaldırabilir, ya da bağlandıktan sonra yedekalma.com panelinizden dilediğiniz zaman açıp kapatabilir, sayıları değiştirebilirsiniz.', 'yedekalma' ); ?>
                            </span>
                        </span>
                    </label>
                    <p id="ya-consent-error" style="display:none;color:#b91c1c;margin:10px 0 0;"></p>
                </div>
                <button type="button" id="ya-google-connect-btn" disabled style="opacity:.5;cursor:not-allowed;display:flex;width:100%;justify-content:center;align-items:center;gap:10px;background:#fff;border:1px solid #dadce0;border-radius:4px;padding:10px 20px;font-size:14px;font-weight:600;color:#3c4043;font-family:'Roboto',Arial,sans-serif;box-shadow:0 1px 2px rgba(60,64,67,.12);">
                    <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                    <span><?php esc_html_e( 'Google ile bağlan', 'yedekalma' ); ?></span>
                </button>
                <span id="ya-google-connect-msg" style="display:block;text-align:center;font-size:12px;color:#64748b;margin-top:8px;"></span>
                  </div>

                  <?php
                  // ── SAĞ SÜTUN: "neyi onaylıyorum?" ──────────────────────────────────────
                  // Onay kutusunun yanında SAYILAR durur. İçeriği JS, API'den gelen
                  // `retention` bloğuyla doldurur — eklentiye GÖMÜLMEZ. Gömseydik sayıyı
                  // değiştirmek WP.org sürümü gerektirir ve o sürüm yayılana kadar ekran,
                  // GERÇEKTE UYGULANANDAN farklı bir sayı gösterirdi: müşteri olmayan bir
                  // politikayı onaylamış olurdu.
                  // Sayılar gelmeden kutu GÖRÜNMEZ (boş çerçeve göstermek yerine).
                  ?>
                  <div id="ya-retention-box" style="display:none;flex:1 1 280px;min-width:260px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px;font-size:13px;line-height:1.7;color:#334155;">
                      <strong style="display:block;margin-bottom:6px;"><?php esc_html_e( 'Otomatik temizleme neyi kapsar?', 'yedekalma' ); ?></strong>
                      <div style="color:#64748b;margin-bottom:8px;"><?php esc_html_e( 'Her türden yalnızca en yeni yedekler saklanır, eskileri silinir:', 'yedekalma' ); ?></div>
                      <ul style="list-style:none;margin:0;padding:0;">
                          <li><?php esc_html_e( 'Dosya yedeği', 'yedekalma' ); ?>: <strong id="ya-ret-files">—</strong></li>
                          <li><?php esc_html_e( 'Veritabanı yedeği', 'yedekalma' ); ?>: <strong id="ya-ret-sql">—</strong></li>
                          <li><?php esc_html_e( 'E-posta yedeği', 'yedekalma' ); ?>: <strong id="ya-ret-mail">—</strong></li>
                          <li><?php esc_html_e( 'Tam yedek', 'yedekalma' ); ?>: <strong id="ya-ret-full">—</strong></li>
                      </ul>
                      <div style="color:#64748b;margin-top:9px;font-size:12px;">
                          <?php esc_html_e( 'Bu sayılar sabit değildir: bağlandıktan sonra yedekalma.com panelinizden her domain için ayrı ayrı değiştirebilir ya da temizlemeyi tamamen kapatabilirsiniz.', 'yedekalma' ); ?>
                      </div>
                  </div>
                </div>
            </div>

            <?php
            // ── TANITIM: "yedekalma.com nedir, verim nereye gidiyor" — YALNIZ bağlı değilken.
            //
            // ⚠ KONUM (1.59.1, 2026-08-22): kartın ALTINDA. 1.58.1–1.59.0'da bu blok
            // onayların ÜSTÜNE alınmıştı; gerekçem "aydınlatma rızadan önce gelir" idi.
            // Muhakeme YANLIŞTI: KVKK aydınlatması bu tanıtım DEĞİL, onay kutularındaki
            // BAĞLANTILI belgelerdir (Kullanım Koşulları / KVKK metni) — onlar zaten rızadan
            // önce, kutunun içinde ve yeni sekmede duruyor.
            //
            // Bedeli görüldü: 129 satırlık anlatım, "Google ile bağlan" düğmesini ve
            // seçimleri ekranın çok altına itiyordu. Müşterinin ilk görmesi gereken şey
            // EYLEM ve SEÇİMLERDİR; anlatım, isteyene, aşağıda durur.
            include YEDEKALMA_PLUGIN_DIR . 'admin/views/_pro-intro.php';
            ?>

        <?php endif; ?>

        <p style="color:#64748b;font-size:13px;max-width:620px;margin-top:14px;display:flex;align-items:center;gap:6px;">
            <span class="dashicons dashicons-lock" style="color:#2563eb;font-size:18px;width:18px;height:18px;line-height:18px;flex:none;"></span>
            <?php esc_html_e( 'Yedek şifreleme (BYOK) Yedekalma panelinden yönetilir.', 'yedekalma' ); ?>
        </p>
    </div>

    <!-- ════════════ SEKME: DOSYA SİSTEMİ ════════════ -->
    <div class="ya-pro-panel" data-ya-panel="dosya" style="display:none;">
        <p style="color:#475569;font-size:13px;max-width:620px;">
            <span class="dashicons dashicons-media-default" style="color:#2563eb;vertical-align:middle;"></span>
            <?php esc_html_e( 'WordPress dosya sisteminin tamamı (tema, eklenti, yüklemeler) arşivlenir. Yedeğe girmesini istemediğiniz gereksiz klasörleri aşağıdan hariç tutabilirsiniz.', 'yedekalma' ); ?>
        </p>
        <?php // ── ALT SEKMELER ──────────────────────────────────────────────────────────
              // Bu sekme iki ayrı işi yan yana taşıyordu: (1) yedeğe NE GİRECEK kararı
              // (hariç tutma + gezgin), (2) yarıda kalmış yedeklerden kalan ARTIK dosyaların
              // temizliği. İkincisi birincinin ortasında duruyor, uzun sayfada kaybolup
              // "hangi dosyayı hariç tutuyorum, hangisini siliyorum" karışıyordu. Ayırdık. ?>
        <div class="ya-sub-tabs" style="display:flex;gap:6px;margin:10px 0 12px;border-bottom:1px solid #e2e8f0;">
            <button type="button" class="ya-sub-tab active" data-ya-sub="dosyalar" style="background:none;border:none;border-bottom:3px solid #2563eb;color:#2563eb;font-weight:600;font-size:13px;padding:8px 14px;cursor:pointer;">
                <span class="dashicons dashicons-media-default" style="font-size:15px;width:15px;height:15px;vertical-align:middle;"></span>
                <?php esc_html_e( 'Yedeklenecek dosyalar', 'yedekalma' ); ?>
            </button>
            <button type="button" class="ya-sub-tab" data-ya-sub="artiklar" style="background:none;border:none;border-bottom:3px solid transparent;color:#64748b;font-weight:500;font-size:13px;padding:8px 14px;cursor:pointer;">
                <span class="dashicons dashicons-editor-removeformatting" style="font-size:15px;width:15px;height:15px;vertical-align:middle;"></span>
                <?php esc_html_e( 'Artık dosyalar', 'yedekalma' ); ?>
            </button>
        </div>

        <div class="ya-sub-panel" data-ya-sub-panel="dosyalar">
        <table class="form-table" role="presentation">
            <tr class="ya-ex-cols-row">
                <?php // ── İKİ SÜTUN: SOLDA GEZGİN, SAĞDA KALIP KUTUSU ──────────────────────
                // Tek sütunda kutu ve gezgin ALT ALTA duruyordu: kullanıcı gezginde bir
                // klasöre "hariç tut" deyip sonucun kutuya düştüğünü görmek için yukarı
                // kaydırmak zorundaydı — sebep ile sonuç aynı ekranda değildi. Yan yana
                // konunca gezginde tıklanan satır ile kutuya eklenen satır aynı anda görünüyor.
                //
                // form-table'ın `th` sütunu (satır etiketi "Hariç tutulan yollar") KALDIRILDI:
                // iki sütun kurulduktan sonra her sütunun kendi başlığı var ve etiket üçüncü,
                // hiçbir şeyin hizasında olmayan bir başlık gibi duruyordu — üstelik 200px'i
                // boş harcayıp sütunları daraltıyordu. `colspan=2` ile içerik tam genişlik.
                // Etiketin işlevi kaybolmasın diye kutunun başlığı gerçek bir <label for> oldu
                // (eskiden `th` yalnız GÖRSEL etiketti, textarea ile ilişkilendirilmemişti).
                //
                // DOM sırası KUTU → GEZGİN: dar ekranda tek sütuna düştüğünde asıl form alanı
                // önce gelsin. Sütunları yer değiştiren `order` yalnız geniş ekranda devreye girer. ?>
                <td colspan="2">
                    <div class="ya-ex-cols">
                    <div class="ya-ex-col ya-ex-patterns">
                    <label for="pro_exclude" style="display:block;font-size:12px;font-weight:600;color:#334155;"><span class="dashicons dashicons-editor-ul" style="vertical-align:middle;color:#2563eb;"></span> <?php esc_html_e( 'Hariç tutulan kalıplar', 'yedekalma' ); ?></label>
                    <p class="description" style="margin:2px 0 8px;">
                        <?php esc_html_e( 'Buradaki her satır yedekten çıkarılır. Gezginden seçtikleriniz de bu kutuya düşer.', 'yedekalma' ); ?>
                    </p>
                    <?php // rows=3 iken tek tıkla öneri (30+ kalıp) kutuya sığmıyor, kullanıcı ne
                          // eklendiğini göremeden kaydırmak zorunda kalıyordu. ?>
                    <textarea id="pro_exclude" rows="8" class="large-text code" placeholder="wp-content/cache&#10;*.log"><?php echo esc_textarea( isset( $pro['exclude_paths'] ) ? $pro['exclude_paths'] : '' ); ?></textarea>
                    <p class="description"><?php esc_html_e( 'Her satıra bir kalıp: klasör adı (her yerde aranır), yol (wp-content/upgrade) veya joker (*.log). Neyi hariç tutacağınıza siz karar verirsiniz: sağdaki gezginden klasörlere göz atıp seçebilir, kaydetmeden önce “Ne kadar yer kazandırır?” ile etkisini ölçebilirsiniz.', 'yedekalma' ); ?></p>

                    <p style="margin:8px 0 0;">
                        <?php // Konum/boşluk CSS'te (.ya-ex-patterns): iki sütunda düğmeler alt
                              // alta tam genişlik. Inline margin-left stylesheet'i EZDİĞİ için
                              // buradan kaldırıldı — hizalama tek yerden yönetiliyor. ?>
                        <button type="button" class="button" id="ya-pro-impact">
                            <span class="dashicons dashicons-chart-bar" style="vertical-align:middle;color:#2563eb;"></span>
                            <?php esc_html_e( 'Ne kadar yer kazandırır?', 'yedekalma' ); ?>
                        </button>
                    </p>
                    <?php // KARAR ANINDA GERİ BİLDİRİM: kullanıcı kalıpları yazıyor ama sonucu
                          // ancak bir sonraki yedekte (saatler sonra) görebiliyordu. Ölçüm,
                          // yedeği ÜRETEN kodun aynı eşleştirmesiyle yapılır — yaklaşık değil. ?>
                    <p id="ya-pro-impact-res" style="margin:6px 0 0;font-size:12.5px;color:#475569;min-height:18px;"></p>

                    </div><!-- /sağ sütun: kalıp kutusu -->

                    <div class="ya-ex-col ya-ex-browse">
                    <div style="font-size:12px;font-weight:600;color:#334155;"><span class="dashicons dashicons-portfolio" style="vertical-align:middle;color:#2563eb;"></span> <?php esc_html_e( 'Klasörlere göz at', 'yedekalma' ); ?></div>
                    <p class="description" style="margin:2px 0 0;">
                        <?php esc_html_e( 'Klasörler EN BÜYÜKTEN küçüğe sıralanır; yanlarında boyut ve dosya sayısı yazar. ✓ işaretli olanlar yedeğe zaten girmiyor, onlara dokunmanıza gerek yok.', 'yedekalma' ); ?>
                    </p>
                    <div id="ya-pro-browser" style="margin-top:8px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;">
                        <div id="ya-pro-crumbs" style="padding:8px 10px;border-bottom:1px solid #eef2f7;font-size:12px;color:#475569;"></div>
                        <ul id="ya-pro-dirs" style="list-style:none;margin:0;padding:6px;max-height:340px;overflow-y:auto;overflow-x:hidden;resize:vertical;"></ul>
                    </div>
                    </div><!-- /sol sütun: gezgin -->
                    </div><!-- /.ya-ex-cols -->
                </td>
            </tr>
        </table>
        </div><!-- /alt panel: dosyalar -->

        <?php // ── ALT PANEL: ARTIK DOSYALAR ──
              // Yarıda kalmış yedeklerden kalan ara dosyalar ('yedekalma_db_XXXX.sql.gz').
              // Yedeğe NE GİRECEĞİ kararıyla ilgisi yok — ayrı sekmede duruyor. Aynı AJAX
              // ucu Yedekler sayfasındaki kartla ortaktır (tek motor). ?>
        <div class="ya-sub-panel" data-ya-sub-panel="artiklar" style="display:none;">
            <div style="padding:12px 14px;border:1px solid #e2e8f0;border-left:3px solid #0ea5e9;border-radius:8px;background:#f8fafc;max-width:820px;">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <span class="dashicons dashicons-editor-removeformatting" style="color:#0ea5e9;"></span>
                    <strong style="font-size:13px;"><?php esc_html_e( 'Yarım kalmış yedeklerden kalan artık dosyalar', 'yedekalma' ); ?></strong>
                    <button type="button" class="button button-small" id="ya-temp-scan"><?php esc_html_e( 'Kontrol et', 'yedekalma' ); ?></button>
                    <button type="button" class="button button-small" id="ya-temp-clean" style="display:none;background:#0ea5e9;border-color:#0ea5e9;color:#fff;"><?php esc_html_e( 'Temizle', 'yedekalma' ); ?></button>
                    <?php // "Yine de temizle": 6 saatlik yaş şartı bir VARSAYIMDIR — taze dosya,
                          // işin sürdüğünü kanıtlamaz (hosting isteği kesmiş olabilir). Bu düğme
                          // yaş şartını atlar; çalışan yedek varsa sunucu REDDEDER. ?>
                    <button type="button" class="button button-small" id="ya-temp-force" style="display:none;color:#b91c1c;border-color:#fecaca;"><?php esc_html_e( 'Yine de temizle', 'yedekalma' ); ?></button>
                    <span id="ya-temp-res" style="font-size:12px;color:#475569;"></span>
                </div>
                <p class="description" style="margin:6px 0 0;">
                    <?php esc_html_e( 'Listede gördüğünüz "yedekalma_db_…" dosyaları yedeğinizin parçası DEĞİLDİR: yarıda kalan bir yedekten kalan ara dosyalardır ve silinmeleri güvenlidir. Son 6 saat içinde değişenler devam eden bir yedeğe ait olabileceği için varsayılan temizlikte korunur; listede işaretli görünürler ve "Yine de temizle" ile onları da silebilirsiniz (o an çalışan bir yedek varsa işlem reddedilir).', 'yedekalma' ); ?>
                </p>
                <p class="description" style="margin:4px 0 0;">
                    <?php esc_html_e( 'Her satırda dosyanın oluşturulma tarihi ve saati yazar (sitenizin saat dilimine göre) — hangi yedek denemesinden kaldığını böyle eşleştirebilirsiniz.', 'yedekalma' ); ?>
                </p>
                <ul id="ya-temp-list" style="margin:8px 0 0;font-size:12px;color:#64748b;list-style:disc;padding-left:22px;max-height:420px;overflow-y:auto;"></ul>
            </div>
        </div><!-- /alt panel: artiklar -->

        <?php // Sekme içi Kaydet düğmesi GİZLİ: aynı işi sayfanın altındaki yapışkan çubuk
              // yapıyor (aynı .ya-pro-save-btn sınıfı → mevcut JS aynen çalışır). Düğme
              // markup'ta kalıyor ki eski seçicilere/otomasyona bağlı bir şey kırılmasın. ?>
        <p style="display:none;"><button type="button" class="button button-primary ya-pro-save-btn" id="ya-pro-save-2"><?php esc_html_e( 'Kaydet', 'yedekalma' ); ?></button></p>
    </div>

    <!-- ════════════ SEKME: VERİTABANI ════════════ -->
    <div class="ya-pro-panel" data-ya-panel="veritabani" style="display:none;">
        <?php $wpdb_info = isset( $pro['wp_db'] ) && is_array( $pro['wp_db'] ) ? $pro['wp_db'] : []; ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'WordPress veritabanı', 'yedekalma' ); ?></th>
                <td>
                    <div style="display:flex;align-items:center;gap:10px;padding:8px 10px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;max-width:560px;">
                        <span class="dashicons dashicons-database" style="color:#16a34a;"></span>
                        <strong style="flex:1;"><?php echo esc_html( isset( $wpdb_info['name'] ) ? $wpdb_info['name'] : '' ); ?></strong>
                        <span style="font-size:11px;color:#64748b;"><?php echo esc_html( ( isset( $wpdb_info['user'] ) ? $wpdb_info['user'] : '' ) . '@' . ( isset( $wpdb_info['host'] ) ? $wpdb_info['host'] : '' ) ); ?></span>
                        <span class="dashicons dashicons-yes-alt" title="<?php esc_attr_e( 'Otomatik algılandı (wp-config.php)', 'yedekalma' ); ?>" style="color:#16a34a;"></span>
                    </div>
                    <p class="description"><?php esc_html_e( 'Sitenizin ana veritabanı wp-config.php\'den otomatik algılanır ve her zaman TAM yedeklenir. Parola gösterilmez.', 'yedekalma' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Ek veritabanları', 'yedekalma' ); ?></th>
                <td>
                    <ul id="ya-pro-db-list" style="margin:0 0 10px;padding:0;list-style:none;">
                        <?php foreach ( (array) ( isset( $pro['db_accounts_view'] ) ? $pro['db_accounts_view'] : [] ) as $da ) : ?>
                            <li style="display:flex;align-items:center;gap:10px;padding:5px 8px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:4px;margin-bottom:4px;max-width:560px;">
                                <span class="dashicons dashicons-database" style="color:#2563eb;"></span>
                                <strong style="flex:1;"><?php echo esc_html( $da['name'] ); ?></strong>
                                <span style="font-size:11px;color:#64748b;"><?php echo esc_html( $da['user'] . '@' . $da['host'] . ':' . $da['port'] ); ?></span>
                                <button type="button" class="button button-small ya-pro-db-del" data-index="<?php echo esc_attr( $da['index'] ); ?>">✕</button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div style="margin-bottom:10px;">
                        <button type="button" class="button" id="ya-pro-db-discover"><span class="dashicons dashicons-search"></span> <?php esc_html_e( 'Sunucudaki veritabanlarını bul', 'yedekalma' ); ?></button>
                        <input type="search" id="ya-pro-db-search" placeholder="<?php esc_attr_e( 'Ara / filtrele…', 'yedekalma' ); ?>" style="display:none;max-width:220px;margin-left:6px;">
                        <span id="ya-pro-db-discover-msg" style="font-size:12px;margin-left:8px;"></span>
                        <ul id="ya-pro-db-found" style="display:none;margin:8px 0 0;padding:0;list-style:none;max-width:560px;max-height:220px;overflow-y:auto;border:1px solid #e2e8f0;border-radius:6px;"></ul>
                    </div>
                    <div style="max-width:560px;background:#fff;border:1px dashed #cbd5e1;border-radius:6px;padding:12px;">
                        <p style="margin:0 0 8px;font-weight:600;font-size:12px;"><?php esc_html_e( 'Yeni veritabanı ekle', 'yedekalma' ); ?></p>
                        <input type="text" id="ya-dbacc-host" placeholder="<?php esc_attr_e( 'Sunucu (localhost / 127.0.0.1)', 'yedekalma' ); ?>" class="regular-text" style="margin-bottom:5px;"><br>
                        <input type="number" id="ya-dbacc-port" value="3306" style="width:80px;" title="<?php esc_attr_e( 'Port', 'yedekalma' ); ?>"><br>
                        <input type="text" id="ya-dbacc-name" placeholder="<?php esc_attr_e( 'Veritabanı adı', 'yedekalma' ); ?>" class="regular-text" style="margin:5px 0;"><br>
                        <input type="text" id="ya-dbacc-user" placeholder="<?php esc_attr_e( 'Kullanıcı', 'yedekalma' ); ?>" class="regular-text" autocomplete="off" style="margin-bottom:5px;"><br>
                        <input type="password" id="ya-dbacc-pass" placeholder="<?php esc_attr_e( 'Parola', 'yedekalma' ); ?>" class="regular-text" autocomplete="new-password" style="margin-bottom:6px;"><br>
                        <label style="font-size:12px;display:block;margin-bottom:8px;"><input type="checkbox" id="ya-dbacc-usewp"> <?php esc_html_e( 'WordPress veritabanı parolasını kullan (aynı MySQL kullanıcısı — parola girmeye gerek yok)', 'yedekalma' ); ?></label>
                        <button type="button" class="button" id="ya-pro-db-test"><span class="dashicons dashicons-controls-repeat"></span> <?php esc_html_e( 'Bağlantıyı test et', 'yedekalma' ); ?></button>
                        <button type="button" class="button button-primary" id="ya-pro-db-add"><?php esc_html_e( 'Veritabanı ekle', 'yedekalma' ); ?></button>
                        <span id="ya-pro-db-msg" style="font-size:12px;margin-left:8px;"></span>
                    </div>
                    <p class="description"><?php esc_html_e( 'Sitenizde ayrı (ör. uygulama) veritabanları varsa buraya ekleyin. Parola AES-256 ile YALNIZCA bu sitede şifreli saklanır; Yedekalma\'ya gönderilmez. Eklemeden önce "Bağlantıyı test et" ile bilgileri doğrulayın.', 'yedekalma' ); ?></p>
                </td>
            </tr>
        </table>
    </div>

    <!-- ════════════ SEKME: E-POSTA ════════════ -->
    <div class="ya-pro-panel" data-ya-panel="eposta" style="display:none;">
        <table class="form-table" role="presentation">
            <tr id="ya-pro-email-row">
                <th scope="row"><?php esc_html_e( 'E-posta hesapları', 'yedekalma' ); ?></th>
                <td>
                    <ul id="ya-pro-email-list" style="margin:0 0 10px;padding:0;list-style:none;">
                        <?php foreach ( (array) ( isset( $pro['email_accounts_view'] ) ? $pro['email_accounts_view'] : [] ) as $ea ) : ?>
                            <li style="display:flex;align-items:center;gap:10px;padding:5px 8px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:4px;margin-bottom:4px;max-width:560px;">
                                <span class="dashicons dashicons-email" style="color:#2563eb;"></span>
                                <strong style="flex:1;"><?php echo esc_html( $ea['label'] ); ?></strong>
                                <span style="font-size:11px;color:#64748b;"><?php echo esc_html( ':' . $ea['port'] . ( $ea['ssl'] ? ' SSL' : '' ) ); ?></span>
                                <button type="button" class="button button-small ya-pro-email-del" data-index="<?php echo esc_attr( $ea['index'] ); ?>">✕</button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div style="margin-bottom:10px;">
                        <button type="button" class="button" id="ya-pro-email-discover"><span class="dashicons dashicons-search"></span> <?php esc_html_e( 'Sunucudaki e-postaları bul', 'yedekalma' ); ?></button>
                        <input type="search" id="ya-pro-email-search" placeholder="<?php esc_attr_e( 'Ara / filtrele…', 'yedekalma' ); ?>" style="display:none;max-width:220px;margin-left:6px;">
                        <span id="ya-pro-email-discover-msg" style="font-size:12px;margin-left:8px;"></span>
                        <ul id="ya-pro-email-found" style="display:none;margin:8px 0 0;padding:0;list-style:none;max-width:560px;max-height:220px;overflow-y:auto;border:1px solid #e2e8f0;border-radius:6px;"></ul>
                    </div>
                    <div style="max-width:560px;background:#fff;border:1px dashed #cbd5e1;border-radius:6px;padding:12px;">
                        <p style="margin:0 0 8px;font-weight:600;font-size:12px;"><?php esc_html_e( 'Yeni hesap ekle', 'yedekalma' ); ?></p>
                        <input type="text" id="ya-eacc-host" placeholder="<?php esc_attr_e( 'IMAP sunucusu (mail.site.com)', 'yedekalma' ); ?>" class="regular-text" style="margin-bottom:5px;"><br>
                        <input type="number" id="ya-eacc-port" value="993" style="width:80px;">
                        <label style="font-size:12px;margin-left:6px;"><input type="checkbox" id="ya-eacc-ssl" checked> SSL</label><br>
                        <input type="text" id="ya-eacc-user" placeholder="<?php esc_attr_e( 'E-posta adresi / kullanıcı', 'yedekalma' ); ?>" class="regular-text" autocomplete="off" style="margin:5px 0;"><br>
                        <input type="password" id="ya-eacc-pass" placeholder="<?php esc_attr_e( 'Parola', 'yedekalma' ); ?>" class="regular-text" autocomplete="new-password" style="margin-bottom:8px;"><br>
                        <button type="button" class="button" id="ya-pro-email-test"><span class="dashicons dashicons-controls-repeat"></span> <?php esc_html_e( 'Bağlantıyı test et', 'yedekalma' ); ?></button>
                        <button type="button" class="button button-primary" id="ya-pro-email-add"><?php esc_html_e( 'Hesap ekle', 'yedekalma' ); ?></button>
                        <span id="ya-pro-email-msg" style="font-size:12px;margin-left:8px;"></span>
                    </div>
                    <p class="description"><?php esc_html_e( 'Her posta hesabının tüm klasörleri IMAP ile .eml olarak arşivlenir. Parola AES-256 ile YALNIZCA bu sitede şifreli saklanır; Yedekalma\'ya gönderilmez. Eklemeden önce "Bağlantıyı test et" ile bilgileri doğrulayın.', 'yedekalma' ); ?></p>
                </td>
            </tr>
        </table>
    </div>

    <?php // ── KAYDET ÇUBUĞU — YALNIZ BAĞLIYKEN (1.59.2, 2026-08-22) ──
          // Kaydet düğmeleri sekmelerin en altındaydı; uzun sayfada kullanıcı ayarı
          // değiştirip kaydetmeden başka sekmeye geçiyordu. Çubuk sayfaya yapışır ve
          // değişiklik yapıldığında "kaydedilmemiş değişiklik var" diye uyarır.
          //
          // ⚠ AMA BAĞLI DEĞİLKEN KAYDEDİLECEK HİÇBİR ŞEY YOK: o ekranda yalnız onay
          // kutuları ve "Google ile bağlan" var; ayar sekmeleri (dosya/veritabanı/e-posta)
          // hiç çizilmiyor. Çubuk yine de basılıyordu ve "Ayarları Kaydet · Tüm
          // değişiklikler kayıtlı" diyordu — kullanıcıya YAPILACAK BİR İŞ varmış gibi
          // görünüyor, üstelik hangi ayardan söz ettiği belirsiz kalıyordu.
          // Anlamsız bir eylem çağrısı, gerçek olanların da güvenilirliğini düşürür.
          if ( $is_connected ) : ?>
    <div class="ya-pro-savebar" id="ya-pro-savebar">
        <button type="button" class="button button-primary ya-pro-save-btn" id="ya-pro-save-bar">
            <span class="dashicons dashicons-yes" style="vertical-align:middle;"></span>
            <?php esc_html_e( 'Ayarları Kaydet', 'yedekalma' ); ?>
        </button>
        <span class="ya-savebar-state" id="ya-pro-savebar-state"><?php esc_html_e( 'Tüm değişiklikler kayıtlı.', 'yedekalma' ); ?></span>
    </div>
    <?php endif; ?>


</div>
