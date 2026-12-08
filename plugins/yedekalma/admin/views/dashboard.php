<?php
/**
 * Ana dashboard — bağlantı kurulmuş ve hesap aktif iken gösterilir.
 *
 * Değişkenler:
 *   $status (array) — verify cevabı (user, subscription, quota, features)
 *   $recent (array) — son 10 yedek listesi
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$user = $status['user'] ?? [];
$quota = $status['quota'] ?? [ 'used_bytes' => 0, 'total_bytes' => 0, 'used_pct' => 0 ];
$sub = $status['subscription'] ?? [ 'active_domains' => 0, 'trial_domains' => 0 ];
$bw  = $status['bandwidth'] ?? null;

// ya_format_bytes() ve ya_type_label() artık bootstrap (yedekalma.php) içinde tekil tanımlıdır.

// Bandwidth ilerleme çubuğu rengi
$ya_bw_pct = $bw ? (float) ( $bw['used_pct'] ?? 0 ) : 0;
$ya_bw_color = ( $ya_bw_pct >= 90 ) ? '#d63638' : ( ( $ya_bw_pct >= 75 ) ? '#dba617' : '#00a32a' );
?>
<div class="wrap yedekalma-wrap">
    <h1 style="display: flex; align-items: center; gap: 8px;">
        <img src="<?php echo esc_url( plugins_url( 'admin/images/logo.svg', YEDEKALMA_PLUGIN_FILE ) ); ?>" alt="Yedekalma" style="width: 32px; height: 32px; vertical-align: middle;" />
        <?php esc_html_e( 'Yedekalma Kontrol Paneli', 'yedekalma' ); ?>
    </h1>



    <?php
    // NOT: Bağlantı/hesap durumu (Bağlı ✓ · canlı durum · "koruma altında" selamlaması) bu
    // kontrol panelinden KALDIRILDI — bu bilgi yalnızca "Yedekalma Pro" sayfasında gösterilir.
    // Yerel modda (hesapsız) kısa bir bilgi satırı kalır.
    if ( ! empty( $status['is_local_only'] ) ) : ?>
    <div class="ya-greeting">
        <?php esc_html_e( 'Yerel yedekleme modu aktif. Yedekleriniz sitenizin kendi sunucusunda saklanmaktadır.', 'yedekalma' ); ?>
    </div>
    <?php endif; ?>


    <?php if ( ! empty( $status['domain_status'] ) && $status['domain_status'] !== 'active' ) : ?>
        <div class="notice notice-warning inline ya-paused-notice" style="margin: 20px 0; padding: 15px; border-left: 4px solid #dba617; background: #fff; box-shadow: 0 1px 1px 0 rgba(0,0,0,.1);">
            <h3 style="margin: 0 0 8px 0; color: #dba617; font-weight: 600; display: flex; align-items: center; gap: 6px;">
                <span class="dashicons dashicons-warning"></span>
                <?php esc_html_e( 'Siteniz Yedekalma Paneli Üzerinden Duraklatıldı', 'yedekalma' ); ?>
            </h3>
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <?php esc_html_e( 'Bu sitenin otomatik yedeklemeleri yedekalma.com üzerinde pasif durumda. Sitenizi tekrar koruma altına almak için aktifleştirebilirsiniz.', 'yedekalma' ); ?>
            </p>
            <p style="margin: 0;">
                <button class="button button-primary ya-reactivate-domain-btn">
                    <span class="dashicons dashicons-controls-play"></span>
                    <?php esc_html_e( 'Yeniden Aktifleştir', 'yedekalma' ); ?>
                </button>
            </p>
        </div>
    <?php endif; ?>

    <?php // "Hesap Durumu" kartı kaldırıldı (2026-07-31): kota modeli emekli olduğundan kart
          // pratikte yalnızca "0 aktif domain" gösteren boş bir sütun bırakıyordu. Hesapsız
          // (yerel) kurulumda hâlâ "Yerel Depolama" kartı var; o durumda 2 sütun kalır,
          // hesaplı kurulumda yedekleme kartı TÜM genişliği kullanır. ?>
    <div class="ya-cards<?php echo empty( $status['is_local_only'] ) ? ' ya-cards--single' : ''; ?>">
        <div class="ya-card">
            <h2><?php esc_html_e( 'Şimdi Yedekle', 'yedekalma' ); ?></h2>
            <p><?php esc_html_e( 'Tek tıkla sitenizi ve veritabanını yedekleyin.', 'yedekalma' ); ?></p>
            <div class="ya-actions">
                <button class="button button-primary button-hero ya-backup-btn" data-type="full">
                    <span class="dashicons dashicons-backup"></span>
                    <?php esc_html_e( 'Tam Yedek', 'yedekalma' ); ?>
                </button>
                <button class="button ya-backup-btn" data-type="files">
                    <?php esc_html_e( 'Sadece Dosya', 'yedekalma' ); ?>
                </button>
                <button class="button ya-backup-btn" data-type="db">
                    <?php esc_html_e( 'Sadece Veritabanı', 'yedekalma' ); ?>
                </button>
            </div>

            <div style="margin-top: 15px; margin-bottom: 15px; background: rgba(37, 99, 235, 0.05); border-left: 3px solid #2563eb; padding: 12px; border-radius: 4px; font-size: 12.5px; color: #1e293b; line-height: 1.5;">
                <span class="dashicons dashicons-shield-alt" style="color: #2563eb; font-size: 18px; width: 18px; height: 18px; margin-right: 4px;"></span>
                <strong><?php esc_html_e( 'Güvenlik Tavsiyesi:', 'yedekalma' ); ?></strong>
                <?php printf(
                    /* translators: %s: scanner page link */
                    esc_html__( 'Yedekleme yapmadan önce sitenizde herhangi bir zararlı yazılım olmadığından emin olmak için %s yapmanız önerilir. Temiz yedekler, geri yükleme sonrasında sitenizin güvenliğini garanti altına alır.', 'yedekalma' ),
                    '<a href="' . esc_url( admin_url( 'admin.php?page=yedekalma-scanner' ) ) . '" style="color: #2563eb; font-weight: 600; text-decoration: underline;">' . esc_html__( 'virüs taraması', 'yedekalma' ) . '</a>'
                ); ?>
            </div>
            <div id="ya-backup-progress" style="display:none;">
                <div class="ya-progress-bar"><div class="ya-progress-fill" style="width: 0%;"></div></div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                    <p class="ya-progress-text" style="margin:6px 0;"><?php esc_html_e( 'Hazırlanıyor…', 'yedekalma' ); ?></p>
                    <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                        <a href="#" id="ya-log-toggle" style="font-size:12px;text-decoration:none;color:#2563eb;white-space:nowrap;">
                            <span class="dashicons dashicons-editor-code" style="font-size:14px;width:14px;height:14px;"></span>
                            <?php esc_html_e( 'Detayları göster', 'yedekalma' ); ?>
                        </a>
                        <button type="button" id="ya-backup-cancel" class="button" style="color:#b91c1c;border-color:#fca5a5;white-space:nowrap;">
                            <span class="dashicons dashicons-no-alt" style="font-size:15px;width:15px;height:15px;"></span>
                            <?php esc_html_e( 'İptal Et', 'yedekalma' ); ?>
                        </button>
                    </div>
                </div>
                <?php // Konsol yüksekliği 160→420px: dilim başına TEK satır yerine eklenen HER
                      // dosya loglanıyor; 160px'te akış okunamayacak kadar dar kalıyordu. ?>
                <pre id="ya-backup-log" style="display:none;margin:6px 0 0;max-height:420px;overflow:auto;background:#0f172a;color:#cbd5e1;font-size:11.5px;line-height:1.55;padding:12px 14px;border-radius:8px;white-space:pre-wrap;word-break:break-all;"></pre>
            </div>
 
            <?php if ( empty( $status['is_local_only'] ) ) : ?>
            <div class="ya-restore-wrap">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-backups' ) ); ?>" class="button" style="border-color:#2563eb;color:#2563eb;">
                    <span class="dashicons dashicons-undo"></span>
                    <span><?php esc_html_e( 'Yedekleri Yönet & Geri Yükle', 'yedekalma' ); ?></span>
                </a>
                <p class="ya-restore-note">
                    <span class="dashicons dashicons-info-outline"></span>
                    <?php esc_html_e( 'Geri yükleme Yedekler sayfasından yapılır: ilgili yedeğin "Geri Yükle" butonunu kullanın.', 'yedekalma' ); ?>
                </p>
            </div>
            <?php else : ?>
            <div class="ya-restore-wrap" style="margin-top: 15px; padding-top: 15px; border-top: 1px solid #f1f5f9;">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-backups' ) ); ?>" class="button" style="border-color: #2563eb; color: #2563eb;">
                    <span class="dashicons dashicons-undo"></span>
                    <span><?php esc_html_e( 'Yedekleri Yönet & Geri Yükle', 'yedekalma' ); ?></span>
                </a>
            </div>
            <?php endif; ?>
        </div>
 
        <?php if ( ! empty( $status['is_local_only'] ) ) : ?>
        <div class="ya-card">
            <h2><?php esc_html_e( 'Yerel Depolama', 'yedekalma' ); ?></h2>
            <p style="font-size: 13px; line-height: 1.4; color: #475569; margin-bottom: 15px;">
                <?php esc_html_e( 'Yedekleriniz WordPress kurulumunuzun altında güvenle saklanır. Herhangi bir kota sınırı yoktur, sunucunuzun disk alanı kadar yedek alabilirsiniz.', 'yedekalma' ); ?>
            </p>
            <div style="background: #f8fafc; padding: 12px; border: 1px dashed #cbd5e1; border-radius: 6px; margin-bottom: 15px;">
                <strong style="display: block; font-size: 12px; color: #334155; margin-bottom: 4px;"><?php esc_html_e( 'Yedek Klasörü:', 'yedekalma' ); ?></strong>
                <code style="font-size: 11px; word-break: break-all; color: #0f172a;">wp-content/uploads/<?php echo esc_html( function_exists( 'yedekalma_local_backup_dirname' ) ? yedekalma_local_backup_dirname() : 'yedekalma-backups' ); ?>/</code>
            </div>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-backups' ) ); ?>" class="button button-primary" style="text-align: center; display: block;">
                    <?php esc_html_e( 'Yedekleri Listele & İndir', 'yedekalma' ); ?>
                </a>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="ya-recent">
        <h2><?php esc_html_e( 'Son Yedekler', 'yedekalma' ); ?></h2>
        <?php if ( empty( $recent ) ) : ?>
            <p class="ya-empty"><?php esc_html_e( 'Henüz yedek alınmamış. Yukarıdaki "Tam Yedek" butonuna basarak başlayın.', 'yedekalma' ); ?></p>
        <?php else : ?>
            <table class="widefat ya-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Tarih', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Tür', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Boyut', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Durum', 'yedekalma' ); ?></th>
                        <th><?php esc_html_e( 'Checksum', 'yedekalma' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $recent as $b ) : ?>
                    <tr>
                        <td><?php
                            // started_at/completed_at, current_time('mysql') ile sitenin YEREL saat
                            // diliminde saklanır. get_date_from_gmt() bunları GMT sanıp offset'i TEKRAR
                            // eklediği için yanlış saat gösteriyordu. mysql2date yerel datetime'ı doğru
                            // biçimde (zaman dilimi kaydırması yapmadan) gösterir.
                            $date_val = $b['completed_at'] ?? $b['started_at'] ?? '';
                            echo esc_html( ! empty( $date_val ) ? mysql2date( 'Y-m-d H:i:s', $date_val ) : '' );
                        ?></td>
                        <td><?php $ty = ya_type_label( $b['target_component'] ?? '' ); ?>
                            <span style="display:inline-block;padding:1px 7px;border-radius:6px;font-weight:600;font-size:11px;color:#fff;background:<?php echo esc_attr( $ty[1] ); ?>"><?php echo esc_html( $ty[0] ); ?></span>
                        </td>
                        <td><?php echo esc_html( isset( $b['file_size'] ) ? ya_format_bytes( $b['file_size'] ) : '-' ); ?></td>
                        <td>
                            <?php // WP-818: ucuncu durum — arsiv gecerli ama eksik olabilir. ?>
                            <?php if ( ($b['status'] ?? '') === 'success_with_warnings' ) : ?>
                                <span class="ya-badge ya-pending" title="<?php echo esc_attr( sprintf(
                                    /* translators: 1: unreadable count, 2: add-failed count */
                                    __( '%1$d dosya okunamadi, %2$d dosya arsive eklenemedi.', 'yedekalma' ),
                                    (int) ( $b['unreadable'] ?? 0 ), (int) ( $b['add_failed'] ?? 0 )
                                ) ); ?>"><?php esc_html_e( 'Uyarılı', 'yedekalma' ); ?></span>
                            <?php elseif ( ($b['status'] ?? '') === 'success' ) : ?>
                                <span class="ya-badge ya-ok"><?php esc_html_e( 'Başarılı', 'yedekalma' ); ?></span>
                            <?php elseif ( ($b['status'] ?? '') === 'failed' ) : ?>
                                <span class="ya-badge ya-err"><?php esc_html_e( 'Başarısız', 'yedekalma' ); ?></span>
                            <?php else : ?>
                                <span class="ya-badge ya-pending"><?php echo esc_html( ucfirst( $b['status'] ?? '?' ) ); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ya-mono"><?php echo esc_html( substr( $b['checksum_sha256'] ?? '', 0, 12 ) ); ?>…</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

</div>
