<?php
/**
 * Yedek listesi sayfası.
 *
 * Değişkenler: $backups
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ya_format_bytes() ve ya_type_label() artık bootstrap (yedekalma.php) içinde tekil tanımlıdır.
if ( ! isset( $scan_roots ) || ! is_array( $scan_roots ) ) { $scan_roots = []; }
?>
<div class="wrap yedekalma-wrap">
    <h1><?php esc_html_e( 'Tüm Yedekler', 'yedekalma' ); ?></h1>

    <!-- Sekme Menüsü (Tab Menu) -->
    <div class="ya-card ya-tabs-container" style="margin-bottom: 20px; background: #fff; border: 1px solid #c3c4c7; border-radius: 10px; padding: 0; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
        <!-- Sekme Başlıkları -->
        <div style="display: flex; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
            <button type="button" class="ya-tab-trigger active" data-target="#ya-tab-upload" style="flex: 1; padding: 14px 20px; background: none; border: none; border-bottom: 3px solid #2563eb; color: #2563eb; font-weight: 600; font-size: 14px; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s; outline: none; box-shadow: none;">
                <span class="dashicons dashicons-desktop" style="font-size: 18px; width: 18px; height: 18px; margin: 0; line-height: 1;"></span>
                <?php esc_html_e( 'Bilgisayardan Yedek Yükle', 'yedekalma' ); ?>
            </button>
            <button type="button" class="ya-tab-trigger" data-target="#ya-tab-ftp" style="flex: 1; padding: 14px 20px; background: none; border: none; border-bottom: 3px solid transparent; color: #64748b; font-weight: 500; font-size: 14px; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s; outline: none; box-shadow: none;">
                <span class="dashicons dashicons-admin-links" style="font-size: 18px; width: 18px; height: 18px; margin: 0; line-height: 1;"></span>
                <?php esc_html_e( 'Sunucudaki Dosyadan Yükle (FTP / Bağlantı)', 'yedekalma' ); ?>
            </button>
        </div>

        <div style="padding: 24px;">
            <!-- Sekme 1: Bilgisayardan Yükle -->
            <div id="ya-tab-upload" class="ya-tab-content" style="display: block;">
                <form id="ya-upload-backup-form" enctype="multipart/form-data">
                    <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
                        <!-- Özel Tasarımlı Dosya Seçme Butonu (Label) -->
                        <div style="position: relative; display: inline-block;">
                            <label for="ya-backup-file-input" class="button button-large" style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 16px; height: auto; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; color: #334155; font-weight: 600; transition: all 0.2s;">
                                <span class="dashicons dashicons-open-folder" style="font-size: 16px; width: 16px; height: 16px; color: #64748b; margin: 0; line-height: 1;"></span>
                                <span><?php esc_html_e( 'Dosya Seç', 'yedekalma' ); ?></span>
                            </label>
                            <input type="file" name="backup_file" id="ya-backup-file-input" accept=".zip,.sql,.gz" style="display: none;" />
                        </div>
                        
                        <!-- Seçilen Dosya Adı Göstergesi -->
                        <span id="ya-selected-filename" style="font-size: 13px; color: #64748b; font-style: italic; max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?php esc_html_e( 'Dosya seçilmedi', 'yedekalma' ); ?></span>

                        <!-- Yüklemeyi Başlat Butonu -->
                        <button type="submit" id="ya-upload-backup-btn" class="button button-large button-primary" style="background: #2563eb; border-color: #2563eb; color: #fff; padding: 8px 18px; height: auto; display: inline-flex; align-items: center; gap: 6px; font-weight: 600; border-radius: 6px;">
                            <span class="dashicons dashicons-cloud-upload" style="font-size: 18px; width: 18px; height: 18px; color: #fff; margin: 0; line-height: 1;"></span>
                            <span><?php esc_html_e( 'Yüklemeyi Başlat', 'yedekalma' ); ?></span>
                        </button>
                    </div>
                    
                    <!-- Maksimum dosya boyutu bilgisi -->
                    <div style="margin-top: 8px; font-size: 11px; color: #94a3b8; padding-left: 2px;">
                        <?php printf( esc_html__( 'Maksimum yükleme limiti: %s (.zip, .sql, .gz uzantıları desteklenir)', 'yedekalma' ), esc_html( ya_format_bytes( wp_max_upload_size() ) ) ); ?>
                    </div>

                    <!-- Limit Artırma Kılavuzu -->
                    <div style="margin-top: 15px; border-top: 1px dashed #e2e8f0; padding-top: 15px;">
                        <a href="#" id="ya-toggle-upload-help" style="font-size: 12px; color: #2563eb; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; font-weight: 600;">
                            <span class="dashicons dashicons-editor-help" style="font-size: 16px; width: 16px; height: 16px; margin: 0; line-height: 1;"></span>
                            <span><?php esc_html_e( 'Yükleme limitini nasıl artırabilirim?', 'yedekalma' ); ?></span>
                        </a>
                        
                        <div id="ya-upload-help-content" style="display: none; margin-top: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; font-size: 12.5px; color: #334155; line-height: 1.6;">
                            <p style="margin-top: 0; font-weight: 600; color: #0f172a; margin-bottom: 8px;">
                                <?php esc_html_e( 'Yükleme limiti sunucunuz (PHP) tarafından belirlenir. Eklentimiz bu limiti 512 MB\'a yükseltmeye çalışır. Eğer limitiniz hala düşük görünüyorsa, aşağıdaki yöntemlerle kendiniz artırabilirsiniz:', 'yedekalma' ); ?>
                            </p>
                            
                            <ol style="margin: 0; padding-left: 20px; list-style-type: decimal;">
                                <li style="margin-bottom: 12px;">
                                    <strong>Yöntem 1: `.user.ini` veya `php.ini` Dosyası (Tavsiye Edilen)</strong>
                                    <br>Sitenizin kök dizinindeki (public_html) `.user.ini` veya `php.ini` dosyasına aşağıdaki satırları ekleyin:
                                    <pre style="background: #f1f5f9; padding: 8px 12px; border-radius: 4px; font-family: monospace; font-size: 11px; margin: 5px 0; color: #0f172a; overflow-x: auto;">
upload_max_filesize = 512M
post_max_size = 512M
memory_limit = 512M
max_execution_time = 300</pre>
                                </li>
                                <li style="margin-bottom: 12px;">
                                    <strong>Yöntem 2: `.htaccess` Dosyası (Apache Sunucular İçin)</strong>
                                    <br>Sitenizin kök dizinindeki `.htaccess` dosyasının en altına aşağıdaki kodları ekleyin:
                                    <pre style="background: #f1f5f9; padding: 8px 12px; border-radius: 4px; font-family: monospace; font-size: 11px; margin: 5px 0; color: #0f172a; overflow-x: auto;">
php_value upload_max_filesize 512M
php_value post_max_size 512M
php_value memory_limit 512M
php_value max_execution_time 300</pre>
                                </li>
                                <li style="margin-bottom: 0;">
                                    <strong>Yöntem 3: `wp-config.php` Dosyası</strong>
                                    <br>`wp-config.php` dosyasının en üst kısmına, `/* That's all, stop editing! */` satırından önce ekleyin:
                                    <pre style="background: #f1f5f9; padding: 8px 12px; border-radius: 4px; font-family: monospace; font-size: 11px; margin: 5px 0; color: #0f172a; overflow-x: auto;">
@ini_set( 'upload_max_size' , '512M' );
@ini_set( 'post_max_size', '512M' );
@ini_set( 'memory_limit', '512M' );</pre>
                                </li>
                            </ol>
                            <p style="margin: 12px 0 0 0; font-size: 11.5px; color: #64748b; font-style: italic;">
                                <?php esc_html_e( 'Not: Bu yöntemlerin çalışması hosting firmanızın izinlerine bağlıdır. Değişiklikler etki etmiyorsa hosting sağlayıcınızla görüşerek limitinizi artırabilirsiniz.', 'yedekalma' ); ?>
                            </p>
                        </div>
                    </div>
                    
                    <div id="ya-upload-progress-container" style="display: none; margin-top: 20px; padding: 15px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
                        <div style="display: flex; justify-content: space-between; font-size: 12.5px; font-weight: 600; color: #1e293b; margin-bottom: 8px;">
                            <span id="ya-upload-filename" style="word-break: break-all;"></span>
                            <span id="ya-upload-pct">0%</span>
                        </div>
                        <div class="ya-progress-bar" style="margin: 0 0 8px 0; background: #e2e8f0; height: 8px; border-radius: 4px; overflow: hidden;">
                            <div class="ya-progress-fill" id="ya-upload-progress-fill" style="width: 0%; height: 100%; background: linear-gradient(90deg, #2563eb, #4f46e5); transition: width 0.1s linear;"></div>
                        </div>
                        <p class="ya-progress-text" style="font-size: 11.5px; color: #64748b; margin: 0; text-align: center;"><?php esc_html_e( 'Dosya sunucuya aktarılıyor, lütfen sayfayı kapatmayın...', 'yedekalma' ); ?></p>
                    </div>
                </form>
            </div>

            <!-- Sekme 2: Sunucudaki Dosyadan Yükle (FTP / Bağlantı) -->
            <div id="ya-tab-ftp" class="ya-tab-content" style="display: none;">
                <p style="margin: 0 0 16px 0; font-size: 12.5px; color: #64748b; line-height: 1.6; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
                    <?php esc_html_e( 'Büyük yedekleri tarayıcıdan yüklemek yerine dosyayı FTP ile sunucuya atıp buraya bağlantısını veya yolunu girin. Sistem dosyanın gerçekten orada ve sağlam olduğunu doğrular, sonra listeye ekler.', 'yedekalma' ); ?>
                </p>
                <form id="ya-ftp-import-form">
                    <div style="display: flex; align-items: stretch; gap: 10px; flex-wrap: wrap;">
                        <input type="text" id="ya-ftp-import-path" name="path" spellcheck="false"
                            placeholder="<?php echo esc_attr( trailingslashit( site_url() ) . 'yedek.zip' ); ?>"
                            style="flex: 1; min-width: 280px; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; font-family: monospace; color: #334155;" />
                        <button type="submit" id="ya-ftp-import-btn" class="button button-large button-primary" style="background: #2563eb; border-color: #2563eb; color: #fff; padding: 8px 18px; height: auto; display: inline-flex; align-items: center; gap: 6px; font-weight: 600; border-radius: 6px; white-space: nowrap;">
                            <span class="dashicons dashicons-search" style="font-size: 17px; width: 17px; height: 17px; color: #fff; margin: 0; line-height: 1;"></span>
                            <span><?php esc_html_e( 'Kontrol Et ve Yükle', 'yedekalma' ); ?></span>
                        </button>
                    </div>
                    <div style="margin-top: 8px; font-size: 11px; color: #94a3b8; padding-left: 2px;">
                        <?php esc_html_e( 'Örnek: https://siteniz.com/yedek.zip veya /home/kullanici/public_html/yedek.zip (yalnızca .zip, .sql, .gz — sadece bu sunucudaki dosyalar).', 'yedekalma' ); ?>
                    </div>
                    <div id="ya-ftp-import-result" style="display: none; margin-top: 16px; padding: 12px 15px; border-radius: 8px; font-size: 12.5px; line-height: 1.5;"></div>
                </form>
            </div>
        </div>
    </div>

    <!-- Sekme Geçiş Stilleri ve JavaScript -->
    <style>
        .ya-tab-trigger:hover {
            color: #2563eb !important;
            background: #f1f5f9 !important;
        }
        .ya-tab-trigger.active {
            background: #fff !important;
        }
    </style>
    <script>
        jQuery(document).ready(function($) {
            $('.ya-tab-trigger').on('click', function(e) {
                e.preventDefault();
                var target = $(this).data('target');
                
                // Aktif butonu değiştir
                $('.ya-tab-trigger').removeClass('active').css({
                    'border-bottom-color': 'transparent',
                    'color': '#64748b',
                    'font-weight': '500'
                });
                $(this).addClass('active').css({
                    'border-bottom-color': '#2563eb',
                    'color': '#2563eb',
                    'font-weight': '600'
                });
                
                // İçerikleri gizle/göster
                $('.ya-tab-content').hide();
                $(target).show();
            });
        });
    </script>

    <?php // TARANAN KLASÖRLER: liste yalnızca kayıtlardan değil, DİSKTEN de doldurulur.
          // Beklenen yedek görünmüyorsa kullanıcı hangi yollara bakıldığını görüp anlayabilsin. ?>
    <?php if ( ! empty( $scan_roots ) ) : ?>
        <div style="margin:14px 0 0;font-size:12px;color:#64748b;">
            <a href="#" id="ya-scan-roots-toggle" style="text-decoration:none;font-weight:600;color:#2563eb;">
                <span class="dashicons dashicons-search" style="font-size:15px;width:15px;height:15px;"></span>
                <?php printf( esc_html__( 'Yedekler için taranan klasörler (%d)', 'yedekalma' ), count( $scan_roots ) ); ?>
            </a>
            <div id="ya-scan-roots-list" style="display:none;margin-top:8px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">
                <p style="margin:0 0 8px;font-size:11.5px;color:#64748b;line-height:1.5;">
                    <?php esc_html_e( 'Bu klasörlerdeki .zip arşivleri veritabanında kaydı olmasa bile listelenir. "Panel" işaretli olanlar yedekalma.com üzerinden PHP modülüyle, "WP eklentisi" işaretli olanlar bu eklentiyle alınmıştır.', 'yedekalma' ); ?>
                </p>
                <ul style="margin:0;padding:0;list-style:none;">
                    <?php foreach ( $scan_roots as $sr ) : ?>
                        <li class="ya-mono" style="font-size:11px;color:#334155;padding:3px 0;word-break:break-all;">
                            <span style="display:inline-block;min-width:96px;font-weight:700;color:<?php echo 'panel' === $sr['source'] ? '#0f766e' : '#4338ca'; ?>;">
                                <?php echo 'panel' === $sr['source'] ? esc_html__( '🌐 Panel', 'yedekalma' ) : esc_html__( '⬛ WP eklentisi', 'yedekalma' ); ?>
                            </span>
                            <?php echo esc_html( $sr['path'] ); ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <script>
            jQuery(function($){
                $('#ya-scan-roots-toggle').on('click', function(e){ e.preventDefault(); $('#ya-scan-roots-list').slideToggle(120); });
            });
        </script>
    <?php endif; ?>

    <?php // ── GEÇİCİ ÇALIŞMA DOSYALARI ──
          // Kullanıcı dosya yöneticisinde "yedekalma_db_XXXX.sql.gz" gibi onlarca dosya görüp
          // "bunlar lazım mı?" diye soruyordu. Cevabı tahmine bırakmıyoruz: bunlar yarıda
          // kalmış yedeklerden kalan ARTIKLARDIR, yedeğin parçası değildir. Kaç adet/kaç MB
          // olduğunu gösterip tek düğmeyle temizletiyoruz (6 saatten taze olanlara — yani
          // devam ediyor olabilecek bir işe ait olanlara — DOKUNULMAZ). ?>
    <div class="ya-card" style="margin:14px 0;padding:12px 14px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <span class="dashicons dashicons-editor-removeformatting" style="color:#0ea5e9;"></span>
            <strong style="font-size:13px;"><?php esc_html_e( 'Geçici çalışma dosyaları', 'yedekalma' ); ?></strong>
            <button type="button" class="button button-small" id="ya-temp-scan"><?php esc_html_e( 'Kontrol et', 'yedekalma' ); ?></button>
            <button type="button" class="button button-small" id="ya-temp-clean" style="display:none;background:#0ea5e9;border-color:#0ea5e9;color:#fff;"><?php esc_html_e( 'Temizle', 'yedekalma' ); ?></button>
            <?php // "Yine de temizle": 6 saatlik yaş şartı bir VARSAYIMDIR — taze dosya, işin
                  // sürdüğünü kanıtlamaz (hosting isteği kesmiş olabilir). Bu düğme yaş şartını
                  // atlar; çalışan bir yedek varsa sunucu REDDEDER (ya_backup_in_progress). ?>
            <button type="button" class="button button-small" id="ya-temp-force" style="display:none;color:#b91c1c;border-color:#fecaca;"><?php esc_html_e( 'Yine de temizle', 'yedekalma' ); ?></button>
            <span id="ya-temp-res" style="font-size:12px;color:#475569;"></span>
        </div>
        <p class="description" style="margin:6px 0 0;">
            <?php esc_html_e( 'Yedek alınırken kullanılan ara dosyalar (veritabanı dökümü, dosya listesi). İş yarıda kalırsa geride kalabilirler; yedeğinizin parçası değildirler ve silinmeleri güvenlidir. Son 6 saat içinde değişenler devam eden bir yedeğe ait olabileceği için varsayılan temizlikte korunur; listede işaretli görünürler ve "Yine de temizle" ile onları da silebilirsiniz (o an çalışan bir yedek varsa işlem reddedilir).', 'yedekalma' ); ?>
        </p>
        <ul id="ya-temp-list" style="margin:8px 0 0;font-size:12px;color:#64748b;list-style:disc;padding-left:22px;"></ul>
    </div>

    <?php if ( empty( $backups ) ) : ?>
        <p class="ya-empty"><?php esc_html_e( 'Henüz yedek alınmamış (taranan klasörlerde de arşiv bulunamadı).', 'yedekalma' ); ?></p>
    <?php else : ?>
        <div class="ya-bulk-actions" style="margin: 15px 0; display: none;">
            <button type="button" class="button ya-delete-selected-btn" style="background: #dc2626; border-color: #dc2626; color: #fff;">
                <span class="dashicons dashicons-trash"></span>
                <?php esc_html_e( 'Seçilen Yedekleri Sil', 'yedekalma' ); ?>
            </button>
            <span class="ya-bulk-selection-count" style="font-weight: 600; color: #475569; font-size: 13px;"></span>
            <?php // İKİ AYRI ŞEY: bu sunucudaki DOSYA ile yedekalma.com panelindeki KAYIT.
                  // Buradan silmek dosyayı siler; paneldeki kayıt ayrıca kaldırılır. Panel,
                  // hedefteki dosyaları kendisi SİLMEZ (yedeğin yanlışlıkla yok edilmemesi
                  // için bilinçli kural) — sırayı burada söylemezsek kullanıcı panelde duran
                  // kaydı "silinmedi mi?" diye yorumluyor. ?>
            <p style="margin:8px 0 0;font-size:12px;color:#475569;line-height:1.5;max-width:760px;">
                <span class="dashicons dashicons-info-outline" style="color:#2563eb;vertical-align:middle;"></span>
                <?php esc_html_e( 'Buradaki silme, yedeğin BU SUNUCUDAKİ dosyasını kaldırır. yedekalma.com panelindeki kayıt ayrıdır: panel, yedekleme hedefinizdeki dosyaları kendisi silmez — dosya gerçekten silindikten sonra kaydı oradan kaldırabilirsiniz.', 'yedekalma' ); ?>
            </p>
        </div>
        <table class="widefat striped ya-table">
            <thead>
                <tr>
                    <td class="manage-column column-cb check-column" style="width: 2.2em; padding: 8px 10px;"><input type="checkbox" id="ya-select-all" /></td>
                    <th>ID</th>
                    <?php // Domain sütunu kaldırıldı: bu sayfa zaten TEK sitenin panelinde. ?>
                    <th><?php esc_html_e( 'Tür', 'yedekalma' ); ?></th>
                    <?php // HEDEF: yedek nereye yazıldı (Google Drive / S3 / bu sitenin diski). ?>
                    <th><?php esc_html_e( 'Hedef', 'yedekalma' ); ?></th>
                    <th><?php esc_html_e( 'Kaynak', 'yedekalma' ); ?></th>
                    <th><?php esc_html_e( 'Kayıt', 'yedekalma' ); ?></th>
                    <?php // Başlangıç+Bitiş yerine TEK "Oluşturulma" (tarih + saat:dakika). ?>
                    <th><?php esc_html_e( 'Oluşturulma', 'yedekalma' ); ?></th>
                    <th><?php esc_html_e( 'Boyut', 'yedekalma' ); ?></th>
                    <th><?php esc_html_e( 'Durum', 'yedekalma' ); ?></th>
                    <th><?php esc_html_e( 'Checksum (kısaltılmış)', 'yedekalma' ); ?></th>
                    <th><?php esc_html_e( 'İşlem', 'yedekalma' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $backups as $b ) : ?>
                <tr>
                    <th class="check-column" style="padding: 8px 10px;"><input type="checkbox" class="ya-select-backup" value="<?php echo (int) ( $b['id'] ?? 0 ); ?>" data-provider="<?php echo esc_attr( $b['storage_provider'] ?? 'local' ); ?>" /></th>
                    <td>#<?php echo (int) ( $b['id'] ?? 0 ); ?></td>
                    <td><?php $ty = ya_type_label( $b['target_component'] ?? '' ); ?>
                        <span style="display:inline-block;padding:2px 8px;border-radius:6px;font-weight:600;font-size:12px;color:#fff;background:<?php echo esc_attr( $ty[1] ); ?>"><?php echo esc_html( $ty[0] ); ?></span>
                    </td>
                    <?php
                    // HEDEF: yedeğin fiilen yazıldığı yer. Bulut satırlarında etiketi panel
                    // üretir; yerel/diskte bulunan satırlarda "Bu sitede" + klasör adı.
                    $ya_tg = ya_storage_target( $b );
                    ?>
                    <td style="white-space:nowrap;">
                        <span style="display:inline-block;padding:2px 8px;border-radius:6px;font-weight:600;font-size:11.5px;color:#fff;background:<?php echo esc_attr( $ya_tg[2] ); ?>;"><?php echo esc_html( $ya_tg[0] ); ?></span>
                        <?php if ( '' !== $ya_tg[1] ) : ?>
                            <span class="ya-mono" style="display:block;font-size:10.5px;color:#64748b;margin-top:3px;max-width:190px;overflow:hidden;text-overflow:ellipsis;" title="<?php echo esc_attr( $ya_tg[1] ); ?>"><?php echo esc_html( $ya_tg[1] ); ?></span>
                        <?php endif; ?>
                    </td>
                    <?php
                    // KAYNAK: yedek yedekalma.com panelinden mi (PHP modülü) yoksa bu WP
                    // eklentisinden mi alındı? Eski kayıtlarda ya_source yok → bulut sağlayıcılı
                    // satırlar panel, yerel satırlar eklenti sayılır (geriye uyum).
                    $ya_src = isset( $b['ya_source'] ) ? (string) $b['ya_source'] : '';
                    if ( '' === $ya_src ) {
                        $ya_src = ( ( $b['storage_provider'] ?? 'local' ) === 'local' ) ? 'plugin' : 'panel';
                    }
                    $ya_reg = isset( $b['ya_registered'] ) ? (int) $b['ya_registered'] : ( empty( $b['recovered'] ) ? 1 : 0 );
                    // Rozet ipucu: kaynak açıklaması + (varsa) dosyanın tam yolu. Yol satırda
                    // yer kaplamasın ama gerektiğinde tek hamlede görülebilsin.
                    $ya_src_tip = ( 'panel' === $ya_src )
                        ? __( 'yedekalma.com paneli / PHP modülü tarafından alındı', 'yedekalma' )
                        : __( 'Bu WordPress eklentisi tarafından alındı', 'yedekalma' );
                    if ( ! empty( $b['abs_path'] ) ) { $ya_src_tip .= "\n" . $b['abs_path']; }
                    ?>
                    <td>
                        <?php if ( 'panel' === $ya_src ) : ?>
                            <span title="<?php echo esc_attr( $ya_src_tip ); ?>" style="display:inline-block;padding:2px 8px;border-radius:6px;font-weight:600;font-size:11.5px;color:#fff;background:#0f766e;cursor:help;">🌐 <?php esc_html_e( 'Panel', 'yedekalma' ); ?></span>
                        <?php else : ?>
                            <span title="<?php echo esc_attr( $ya_src_tip ); ?>" style="display:inline-block;padding:2px 8px;border-radius:6px;font-weight:600;font-size:11.5px;color:#fff;background:#4338ca;cursor:help;">⬛ <?php esc_html_e( 'WP eklentisi', 'yedekalma' ); ?></span>
                        <?php endif; ?>
                        <?php // Tam dosya yolu artık satırda YAZILMAZ (tabloyu şişiriyordu);
                              // gerekirse rozetin üzerine gelince ipucu olarak görünür. ?>
                    </td>
                    <td>
                        <?php if ( $ya_reg ) : ?>
                            <span title="<?php esc_attr_e( 'Kayıt veritabanında mevcut', 'yedekalma' ); ?>" style="display:inline-block;padding:2px 8px;border-radius:6px;font-weight:600;font-size:11.5px;color:#065f46;background:#d1fae5;">✔ <?php esc_html_e( 'Kayıtlı', 'yedekalma' ); ?></span>
                        <?php else : ?>
                            <span title="<?php esc_attr_e( 'Veritabanında kaydı yoktu; dosya diskte tarama ile bulundu ve listeye eklendi', 'yedekalma' ); ?>" style="display:inline-block;padding:2px 8px;border-radius:6px;font-weight:600;font-size:11.5px;color:#92400e;background:#fef3c7;">⚑ <?php esc_html_e( 'Diskte bulundu', 'yedekalma' ); ?></span>
                        <?php endif; ?>
                        <?php
                        // ── ÖNCEKİ DÖNEM ROZETİ (1.59.6, 2026-08-22) ──────────────────────
                        // Bu arşiv, site BAŞKA bir Yedekalma hesabına bağlıyken alınmış.
                        // İçinde önceki sahibin veritabanı vardır. Sessizce "sizin yedeğiniz"
                        // gibi listelemek yanlış olurdu; gizlemek ise daha da yanlış — dosya
                        // sunucuda durmaya devam eder ve gizlersek silme imkânı da kalmaz.
                        // Damga yoksa bu blok HİÇ çalışmaz (bkz. ya_onceki_donem_mi).
                        if ( $this->ya_onceki_donem_mi( $b ) ) : ?>
                            <span title="<?php esc_attr_e( 'Bu arşiv, site başka bir Yedekalma hesabına bağlıyken alınmış. Önceki sahibin verisini içerebilir — kişisel veri barındırıyorsa silmeniz önerilir.', 'yedekalma' ); ?>" style="display:inline-block;margin-top:3px;padding:2px 8px;border-radius:6px;font-weight:600;font-size:11.5px;color:#7c2d12;background:#ffedd5;cursor:help;">🕘 <?php esc_html_e( 'Önceki dönem', 'yedekalma' ); ?></span>
                        <?php endif; ?>
                    </td>
                    <?php
                    // OLUŞTURULMA: iki ayrı sütun (Başlangıç/Bitiş) yerine tek tarih.
                    // Bitiş varsa o, yoksa başlangıç kullanılır; saniye gösterilmez.
                    // started_at/completed_at YEREL saatte (current_time) saklanır → mysql2date;
                    // get_date_from_gmt offset'i tekrar ekleyip yanlış saat gösteriyordu.
                    $ya_when = ( ! empty( $b['completed_at'] ) && '-' !== $b['completed_at'] )
                        ? $b['completed_at']
                        : ( $b['started_at'] ?? '' );
                    ?>
                    <td style="white-space:nowrap;"><?php echo esc_html( $ya_when ? mysql2date( 'd.m.Y H:i', $ya_when ) : '—' ); ?></td>
                    <td><?php echo esc_html( isset( $b['file_size'] ) ? ya_format_bytes( $b['file_size'] ) : '-' ); ?></td>
                    <td>
                        <?php /* WP-818: `success_with_warnings` UCUNCU bir durumdur — arsiv
                                 uretildi ve geri yuklenebilir, ama icinde OKUNAMAYAN ya da
                                 EKLENEMEYEN dosyalar var. `success` demek "her sey yedeklendi"
                                 anlamina gelirdi (yanlis); `failed` demek elde olan kurtarmayi
                                 da atmak olurdu (yanlis). Ayri rozet + sebep balonu. */ ?>
                        <?php if ( ($b['status'] ?? '') === 'success_with_warnings' ) : ?>
                            <?php
                            $ya_uyari = sprintf(
                                /* translators: 1: unreadable count, 2: add-failed count */
                                __( '%1$d dosya okunamadi, %2$d dosya arsive eklenemedi. Arsiv gecerli ve geri yuklenebilir, ancak EKSIK olabilir.', 'yedekalma' ),
                                (int) ( $b['unreadable'] ?? 0 ), (int) ( $b['add_failed'] ?? 0 )
                            );
                            ?>
                            <span class="ya-badge ya-pending" title="<?php echo esc_attr( $ya_uyari ); ?>">
                                <?php esc_html_e( 'Uyarılı', 'yedekalma' ); ?>
                            </span>
                        <?php elseif ( ($b['status'] ?? '') === 'success' ) : ?>
                            <span class="ya-badge ya-ok"><?php esc_html_e( 'Başarılı', 'yedekalma' ); ?></span>
                        <?php elseif ( ($b['status'] ?? '') === 'failed' ) : ?>
                            <span class="ya-badge ya-err"><?php esc_html_e( 'Başarısız', 'yedekalma' ); ?></span>
                        <?php else : ?>
                            <span class="ya-badge ya-pending"><?php echo esc_html( ucfirst( $b['status'] ?? '?' ) ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="ya-mono"><?php echo esc_html( substr( $b['checksum_sha256'] ?? '', 0, 16 ) ); ?>…</td>
                    <?php // İŞLEM: metinli butonlar sütunu şişiriyordu → yalnızca ikon; üzerine
                          // gelince ne yaptığı yazar (title + görsel ipucu balonu). ?>
                    <td style="white-space:nowrap;">
                        <?php /* WP-818: `success_with_warnings` de ISLEM YAPILABILIR. Dugmeyi
                                 gizlemek, uretilmis ve gecerli bir arsivi kullanilamaz hale
                                 getirirdi — uyari vermek baska, kurtarmayi engellemek baska. */ ?>
                        <?php if ( in_array( ($b['status'] ?? ''), [ 'success', 'success_with_warnings' ], true ) ) : ?>
                            <?php /* WP-504: sağlama (SHA-256) kaydı olmayan yedek — modalde AÇIK ONAY istenir.
                                     Diskten kurtarılan yerel arşivlerde sağlama bilinmez (class-admin.php:2005);
                                     panelden gelen kayıtlarda dolu gelir (0/95 boş, ölçüm 2026-08-20). */
                                  $ya_unverified = ( '' === trim( (string) ( $b['checksum_sha256'] ?? '' ) ) ) ? '1' : '0'; ?>
                            <button type="button" class="ya-icon-btn ya-restore-btn" data-id="<?php echo (int) ( $b['id'] ?? 0 ); ?>" data-provider="<?php echo esc_attr( $b['storage_provider'] ?? 'local' ); ?>" data-component="<?php echo esc_attr( $b['target_component'] ?? 'all' ); ?>" data-unverified="<?php echo esc_attr( $ya_unverified ); ?>" data-ya-tip="<?php esc_attr_e( 'Geri Yükle', 'yedekalma' ); ?>" aria-label="<?php esc_attr_e( 'Geri Yükle', 'yedekalma' ); ?>">
                                <span class="dashicons dashicons-undo"></span>
                            </button>
                            <?php if ( ($b['storage_provider'] ?? 'local') === 'local' ) : ?>
                                <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=yedekalma&action=download_local_backup&id=' . (int)($b['id'] ?? 0) ), 'yedekalma_download' ) ); ?>" class="ya-icon-btn ya-icon-btn--dl" data-ya-tip="<?php esc_attr_e( 'İndir', 'yedekalma' ); ?>" aria-label="<?php esc_attr_e( 'İndir', 'yedekalma' ); ?>">
                                    <span class="dashicons dashicons-download"></span>
                                </a>
                            <?php endif; ?>
                        <?php else : ?>
                            <button type="button" class="ya-icon-btn" disabled data-ya-tip="<?php esc_attr_e( 'Bu yedek başarısız — geri yüklenemez', 'yedekalma' ); ?>" aria-label="<?php esc_attr_e( 'Geri Yükle', 'yedekalma' ); ?>">
                                <span class="dashicons dashicons-undo"></span>
                            </button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
 
    <?php // NOT: yedekalma.com bağlantısı YALNIZCA 'Yedekalma Pro' sekmesindedir — buradaki
          // panel linki kaldırıldı (tüm yedekalma.com iletişimi Pro'da toplanır). ?>

    <!-- Geri Yükleme (Restore) Seçenekleri Modalı -->
    <div class="ya-modal-overlay" id="ya-restore-modal" aria-hidden="true">
        <div class="ya-modal" role="dialog" aria-modal="true" aria-labelledby="ya-restore-modal-title">
            <button type="button" class="ya-modal-close" aria-label="<?php esc_attr_e( 'Kapat', 'yedekalma' ); ?>">&times;</button>
            
            <div id="ya-restore-modal-header" style="text-align: center; margin-bottom: 20px;">
                <span class="dashicons dashicons-undo ya-modal-icon" id="ya-restore-modal-main-icon" style="font-size: 36px; width: 36px; height: 36px; color: #2563eb; float: none; margin: 0 auto 10px; display: block;"></span>
                <h2 id="ya-restore-modal-title" style="margin: 0; font-size: 18px; font-weight: 600; text-align: center; float: none;"><?php esc_html_e( 'Yedeği Geri Yükle', 'yedekalma' ); ?></h2>
            </div>
            
            <input type="hidden" id="ya-restore-backup-id" value="" />
            
            <!-- Adım 1: Yapılandırma ve Seçenekler -->
            <div id="ya-restore-step-config">
                <p style="text-align: left; margin-bottom: 12px; font-weight: 500; font-size: 13.5px; color: #334155;">
                    <?php esc_html_e( 'Lütfen geri yüklemek istediğiniz bölümleri seçin:', 'yedekalma' ); ?>
                </p>
                
                <div style="text-align: left; margin: 0 auto 16px; max-width: 320px;">
                    <label class="ya-mode-row" data-mode="all" style="display: block; margin-bottom: 8px; font-size: 13.5px; color: #1d2327; font-weight: 500; cursor: pointer;">
                        <input type="radio" name="ya-restore-mode" value="all" checked style="margin-right: 6px; vertical-align: middle; margin-top: -3px;" />
                        <?php esc_html_e( 'Tüm İçerik (Dosyalar + Veritabanı)', 'yedekalma' ); ?>
                    </label>
                    <label class="ya-mode-row" data-mode="files" style="display: block; margin-bottom: 8px; font-size: 13.5px; color: #1d2327; font-weight: 500; cursor: pointer;">
                        <input type="radio" name="ya-restore-mode" value="files" style="margin-right: 6px; vertical-align: middle; margin-top: -3px;" />
                        <?php esc_html_e( 'Sadece Dosyalar', 'yedekalma' ); ?>
                    </label>
                    <label class="ya-mode-row" data-mode="db" style="display: block; margin-bottom: 8px; font-size: 13.5px; color: #1d2327; font-weight: 500; cursor: pointer;">
                        <input type="radio" name="ya-restore-mode" value="db" style="margin-right: 6px; vertical-align: middle; margin-top: -3px;" />
                        <?php esc_html_e( 'Sadece Veritabanı', 'yedekalma' ); ?>
                    </label>
                </div>

                <?php /* WP-501 (denetim 2026-08-19) — AÇIK ONAY: yapılandırma dosyaları.
                        1.57.6'dan beri `wp-config.php`, `.htaccess` ve `.user.ini` geri yüklemede
                        KOŞULSUZ korunuyordu; bu doğru varsayılandır (yedekten bu yana DB kimliği ya da
                        sunucu değiştiyse geri yükleme siteyi ONARMAK yerine DÜŞÜRÜR). Eksik olan
                        SEÇENEKTİ: taşıma sonrası gerçekten eski `.htaccess`'ini geri isteyen
                        kullanıcının hiçbir yolu yoktu. Kutu VARSAYILAN KAPALI açılır ve her modal
                        açılışında sıfırlanır (yedekalma-admin.js). */ ?>
                <div id="ya-restore-config-row" style="text-align: left; margin: 0 auto 16px; max-width: 400px; padding: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px;">
                    <label style="display: block; font-size: 13px; color: #1d2327; font-weight: 500; cursor: pointer;">
                        <input type="checkbox" id="ya-restore-config" value="1" style="margin-right: 6px; vertical-align: middle; margin-top: -3px;" />
                        <?php esc_html_e( 'Sunucu yapılandırma dosyalarını da geri yükle (wp-config.php, .htaccess, .user.ini)', 'yedekalma' ); ?>
                    </label>
                    <p style="margin: 6px 0 0 22px; font-size: 11.5px; line-height: 1.5; color: #64748b;">
                        <?php esc_html_e( 'Varsayılan olarak bu üç dosya KORUNUR — üzerlerine yazılmaz. Yedek alındığından bu yana veritabanı bilgileriniz, hosting sunucunuz ya da alan adınız değiştiyse bu kutuyu İŞARETLEMEYİN: eski ayarlar geri gelir ve siteniz "veritabanı bağlantısı kurulamadı" hatası verebilir. Yalnızca aynı sunucuda, aynı alan adında çalışıyorsanız ve o dosyaların eski hâlini bilerek istiyorsanız işaretleyin. Ayrıca: panel bağlantınız ve yedek şifreleme parolanız wp-config.php içindeki AUTH_KEY ile şifreli saklanır — geri yüklenen dosya farklı bir AUTH_KEY taşıyorsa ikisi de okunamaz hâle gelir (işlem sonunda uyarılırsınız).', 'yedekalma' ); ?>
                    </p>
                </div>

                <?php /* WP-504 (denetim 2026-08-19, kapanış 2026-08-20) — AÇIK ONAY: sağlamasız yedek.
                        Sağlama (SHA-256) kaydı olmayan bir arşif artık VARSAYILAN OLARAK reddedilir
                        (class-rest-bridge.php: 'checksum_missing') — çünkü baytların kaynakla birebir
                        aynı olduğu kanıtlanamaz ve geri yükleme sitenin üzerine yazar. Koşulsuz ret
                        yerine onay seçildi: diskten KURTARILAN yerel arşivlerde sağlama bilinmez
                        (class-admin.php:2005) ve koşulsuz ret, kaydı kaybolmuş bir siteyi kurtarma
                        yolunu kapatırdı. Satır YALNIZCA sağlamasız yedeklerde görünür; kutu her
                        modal açılışında sıfırlanır (yedekalma-admin.js). */ ?>
                <div id="ya-restore-unverified-row" style="display: none; text-align: left; margin: 0 auto 16px; max-width: 400px; padding: 10px; background: #fffbeb; border: 1px solid #fcd34d; border-radius: 6px;">
                    <label style="display: block; font-size: 13px; color: #92400e; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" id="ya-restore-unverified" value="1" style="margin-right: 6px; vertical-align: middle; margin-top: -3px;" />
                        <?php esc_html_e( 'Sağlama kaydı olmayan bu yedeği yine de geri yükle', 'yedekalma' ); ?>
                    </label>
                    <p style="margin: 6px 0 0 22px; font-size: 11.5px; line-height: 1.5; color: #92400e;">
                        <?php esc_html_e( 'Bu yedek için SHA-256 sağlama kaydı yok (tipik olarak diskte bulunup kurtarılmış bir arşiv). Arşivin yarım indirilmediğini ya da sonradan değiştirilmediğini KANITLAYAMIYORUZ; yalnızca yapısal denetim yapılır (zip tutarlılığı, CRC örneklemesi, veritabanı dökümünün tamamlanma damgası). Geri yükleme mevcut dosya ve tablolarınızın üzerine yazar ve geri alınamaz. Elinizde sağlamalı başka bir yedek varsa ÖNCE onu deneyin.', 'yedekalma' ); ?>
                    </p>
                </div>

                <div class="notice notice-warning inline" style="text-align: left; margin: 0 0 18px; border-left-color: #f59e0b; background: #fffcf5; padding: 10px; border-radius: 4px; border-left-width: 4px; box-shadow: 0 1px 1px rgba(0,0,0,.05);">
                    <p style="margin: 0 0 6px 0; font-size: 12px; line-height: 1.5; color: #b45309;">
                        <strong><?php esc_html_e( 'DİKKAT:', 'yedekalma' ); ?></strong>
                        <?php esc_html_e( 'Geri yükleme işlemi mevcut dosyalarınızın ve veritabanı tablolarınızın üzerine yazacaktır. Bu işlem geri alınamaz.', 'yedekalma' ); ?>
                    </p>
                    <p style="margin: 0; font-size: 11.5px; line-height: 1.5; color: #78350f;">
                        <strong><?php esc_html_e( 'Alan Adı Değişikliği:', 'yedekalma' ); ?></strong>
                        <?php esc_html_e( 'Eğer yedeği farklı bir alan adına (domain) geri yüklüyorsanız, veritabanındaki eski site adresleri otomatik olarak bu yeni alan adı ile güncellenecektir.', 'yedekalma' ); ?>
                    </p>
                    <p style="margin: 6px 0 0 0; font-size: 11.5px; line-height: 1.5; color: #78350f; border-top: 1px dashed #fcd34d; padding-top: 6px; margin-top: 6px;">
                        <strong><?php esc_html_e( 'GÜVENLİK UYARISI:', 'yedekalma' ); ?></strong>
                        <?php printf(
                            /* translators: %s: scanner page link */
                            esc_html__( 'Geri yükleme (restore) işlemi yapmadan önce sitenizin güncel durumunda herhangi bir zararlı kod/virüs barındırmadığından emin olmak için %s yapmanız yararınıza olacaktır.', 'yedekalma' ),
                            '<a href="' . esc_url( admin_url( 'admin.php?page=yedekalma-scanner' ) ) . '" target="_blank" style="color: #b45309; font-weight: 600; text-decoration: underline;">' . esc_html__( 'virüs taraması', 'yedekalma' ) . '</a>'
                        ); ?>
                    </p>
                </div>

                <p class="ya-modal-actions" style="margin-top: 15px;">
                    <button type="button" id="ya-restore-confirm-btn" class="button button-primary" style="background: #2563eb; border-color: #2563eb; color: #fff;">
                        <?php esc_html_e( 'Geri Yüklemeyi Başlat', 'yedekalma' ); ?>
                    </button>
                    <button type="button" class="button ya-modal-cancel"><?php esc_html_e( 'İptal', 'yedekalma' ); ?></button>
                </p>
            </div>

            <!-- Adım 2: Geri Yükleme İlerlemesi -->
            <div id="ya-restore-step-progress" style="display: none; text-align: center; padding: 10px 0;">
                <div id="ya-restore-progress-container" style="text-align: left; margin-bottom: 18px; padding: 16px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
                    <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; color: #1e293b; margin-bottom: 8px;">
                        <span id="ya-restore-progress-status"><?php esc_html_e( 'Başlatılıyor...', 'yedekalma' ); ?></span>
                        <span id="ya-restore-progress-pct">0%</span>
                    </div>
                    <div style="background: #e2e8f0; height: 8px; border-radius: 4px; overflow: hidden; margin-bottom: 8px;">
                        <div id="ya-restore-progress-bar" style="background: #2563eb; width: 0%; height: 100%; transition: width 0.3s ease;"></div>
                    </div>
                    <p style="font-size: 11px; color: #64748b; margin: 0; line-height: 1.4; text-align: center;">
                        <?php esc_html_e( 'Lütfen bu pencereyi kapatmayın ve işlemi yarıda kesmeyin.', 'yedekalma' ); ?>
                    </p>
                </div>
            </div>

            <!-- Adım 3: Sonuç (Başarı veya Hata) -->
            <div id="ya-restore-step-result" style="display: none; text-align: center; padding: 15px 0 5px;">
                <div id="ya-restore-result-icon-box" style="margin-bottom: 16px; display: inline-flex; align-items: center; justify-content: center; width: 56px; height: 56px; border-radius: 50%;">
                    <!-- SVG tick or cross filled dynamically -->
                </div>
                <h3 id="ya-restore-result-title" style="font-size: 18px; margin: 0 0 10px 0; font-weight: 700; color: #0f172a;"></h3>
                <p id="ya-restore-result-text" style="font-size: 13.5px; color: #475569; line-height: 1.5; margin: 0 0 20px 0; padding: 0 10px;"></p>
                
                <p class="ya-modal-actions" style="margin: 0; justify-content: center;">
                    <button type="button" id="ya-restore-finish-btn" class="button button-primary" style="background: #2563eb; border-color: #2563eb; color: #fff; min-width: 120px; padding: 4px 20px; font-size: 13px;">
                        <?php esc_html_e( 'Tamam', 'yedekalma' ); ?>
                    </button>
                </p>
            </div>

        </div>
    </div>
</div>
