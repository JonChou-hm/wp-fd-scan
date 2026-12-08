<?php
/**
 * "Hesap yok" ekranı — token girilmemiş durumda gösterilir.
 * Üyelik kontrolünün ilk safhasıdır: yedek alabilmek için Yedekalma'ya kayıt zorunlu.
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<?php /* Harici font yüklemesi KALDIRILDI (gizlilik/WP.org). Sistem font yığını kullanılır. */ ?>


<div class="wrap yedekalma-wrap">
    <div class="ya-onboarding-container">
        <div class="ya-logo-container" style="margin-bottom: 24px;">
            <img src="<?php echo esc_url( plugins_url( 'admin/images/logo.svg', YEDEKALMA_PLUGIN_FILE ) ); ?>" alt="Yedekalma" style="width: 72px; height: 72px; display: inline-block; vertical-align: middle;" />
        </div>
        <div class="ya-badge-top">
            <span class="dashicons dashicons-shield-alt"></span>
            <?php esc_html_e( 'Local-First & Güçlü Şifreleme', 'yedekalma' ); ?>
        </div>
        
        <h1><?php esc_html_e( 'Sitenizi Tek Tıkla Güvende Tutun', 'yedekalma' ); ?></h1>
        <p class="ya-subtitle">
            <?php esc_html_e( 'Karmaşık yapılandırmalara son verin. Hesap oluşturmadan veya kredi kartı girmeden sitenizin yedeğini yerel sunucunuzda hemen ve ücretsiz olarak alın.', 'yedekalma' ); ?>
        </p>

        <!-- Main Priority CTA: Local First Backup -->
        <div class="ya-main-cta-box">
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=yedekalma&action=enable_local_mode' ), 'yedekalma_local_mode' ) ); ?>" class="ya-primary-local-btn">
                <span class="ya-btn-title">
                    <span class="dashicons dashicons-admin-media" style="font-size: 22px; width: 22px; height: 22px; line-height: 1;"></span>
                    <?php esc_html_e( 'Hesap Açmadan Hemen Başla', 'yedekalma' ); ?>
                </span>
                <span class="ya-btn-sub"><?php esc_html_e( 'Ücretsiz Yerel Yedekleme Modu', 'yedekalma' ); ?></span>
            </a>
            <div class="ya-cta-hint">
                <span class="dashicons dashicons-yes"></span>
                <?php esc_html_e( 'Yedekleriniz sunucunuzda saklanır, verileriniz tamamen sizin kontrolünüzdedir.', 'yedekalma' ); ?>
            </div>
        </div>

        <!-- Benefits Highlights Grid -->
        <div class="ya-highlights-grid">
            <div class="ya-highlight-item">
                <div class="ya-icon-wrapper">
                    <span class="dashicons dashicons-lock"></span>
                </div>
                <div>
                    <h3><?php esc_html_e( 'Tam Gizlilik ve Güvenlik', 'yedekalma' ); ?></h3>
                    <p><?php esc_html_e( 'Yedekleriniz sunucunuzda kalır. Herhangi bir üçüncü şahsa ya da harici bulut sunucusuna gönderilmez.', 'yedekalma' ); ?></p>
                </div>
            </div>
            <div class="ya-highlight-item">
                <div class="ya-icon-wrapper">
                    <span class="dashicons dashicons-update"></span>
                </div>
                <div>
                    <h3><?php esc_html_e( 'Tek Tıkla Kolay Geri Yükleme', 'yedekalma' ); ?></h3>
                    <p><?php esc_html_e( 'Sitenizde çıkabilecek beklenmedik bir hatada tek tıkla eski haline saniyeler içinde geri dönün.', 'yedekalma' ); ?></p>
                </div>
            </div>
            <div class="ya-highlight-item">
                <div class="ya-icon-wrapper">
                    <span class="dashicons dashicons-database"></span>
                </div>
                <div>
                    <h3><?php esc_html_e( 'Hızlı Sıkıştırma Motoru', 'yedekalma' ); ?></h3>
                    <p><?php esc_html_e( 'Gelişmiş motorumuz sayesinde veritabanı ve dosyaları sunucu performansını düşürmeden paketler.', 'yedekalma' ); ?></p>
                </div>
            </div>
            <div class="ya-highlight-item">
                <div class="ya-icon-wrapper">
                    <span class="dashicons dashicons-cloud"></span>
                </div>
                <div>
                    <h3><?php esc_html_e( 'Bulut Entegrasyonu (Opsiyonel)', 'yedekalma' ); ?></h3>
                    <p><?php esc_html_e( 'İleride isterseniz otomatik yedekleme veya Google Drive/S3 bulut yedeklerini tek tıkla aktifleştirin.', 'yedekalma' ); ?></p>
                </div>
            </div>
        </div>

        <!-- Secondary Options: Cloud Connection (Pushed to the background) -->
        <div class="ya-secondary-area">
            <h4><?php esc_html_e( 'Gelişmiş Bulut Özellikleri mi İstiyorsunuz?', 'yedekalma' ); ?></h4>
            <p>
                <?php esc_html_e( 'Yedeklerinizi Google Drive, Dropbox veya Amazon S3 gibi harici alanlarda otomatik zamanlamak ve sitelerinizi tek panelden yönetmek için Yedekalma hesabınızı bağlayın. Bağlanma işlemi "Yedekalma Pro" sekmesinden yapılır.', 'yedekalma' ); ?>
            </p>
            <div class="ya-secondary-buttons">
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-pro' ) ); ?>" class="ya-sec-btn ya-sec-btn-outline">
                    <?php esc_html_e( 'Yedekalma Pro — Bağlan', 'yedekalma' ); ?>
                </a>
            </div>
        </div>

        <div class="ya-trust-footer">
            <span><?php echo esc_html__( 'Resmi Yedekalma Eklentisidir.', 'yedekalma' ); ?></span>
            <a href="https://yedekalma.com" target="_blank" rel="noopener"><?php esc_html_e( 'Web Sitesi', 'yedekalma' ); ?></a>
            <a href="https://yedekalma.com/legal#kvkk" target="_blank" rel="noopener"><?php esc_html_e( 'KVKK Aydınlatma Metni', 'yedekalma' ); ?></a>
        </div>
    </div>
</div>

