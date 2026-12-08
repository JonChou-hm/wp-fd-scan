<?php


if (!defined('ABSPATH')) exit;
$shippingSettings = eaee_get_shipping_settings();

$carriers_saved   = \EAEE\Services\ShippingCarriers::available();
$default_provider = \EAEE\Services\ShippingCarriers::defaultCode();
$default_name     = \EAEE\Services\ShippingCarriers::defaultName();
if ($default_provider === null && $default_name === '') {
    $local_default = strtolower(explode('_', (string) get_option('eaee_default_shipping_integration', ''))[0]);
    if (isset($carriers_saved[$local_default])) {
        $default_provider = $local_default;
        $default_name     = $carriers_saved[$local_default]['label'];
    }
}
$shipped_bg   = get_option('eaee_status_shipped_bg', '#7b58da');
$shipped_text = get_option('eaee_status_shipped_text', '#e8e8e8');
$packed_bg    = get_option('eaee_status_packed_bg', '#ffbc3e');
$packed_text  = get_option('eaee_status_packed_text', '#515151');
$yc_normal_saved = !empty($shippingSettings['eaee_yurtici_normal_saved']);
$yc_tahsilatli_saved = !empty($shippingSettings['eaee_yurtici_tahsilatli_saved']);
$aras_normal_saved = !empty($shippingSettings['eaee_aras_normal_saved']);
$aras_tahsilatli_saved = !empty($shippingSettings['eaee_aras_tahsilatli_saved']);
$mng_normal_saved = !empty($shippingSettings['eaee_mng_normal_saved']);
$already_inserted_text = esc_html__('Bu gönderim tipi için bilgileriniz Eafatura sisteminde şifrelenerek kaydedildi. Güvenliğiniz sebebiyle ayrıca gösterilmiyor.', 'eafatura-e-arsiv-entegrasyon');
$shipped_email_message = get_option('eaee_shipped_email_message', 'Siparişiniz kargoya verildi! Detayları aşağıda görüntüleyebilirsiniz.');
$shipped_status_enabled = (int) get_option('eaee_enable_shipped_status', 0);
$shipped_email_enabled = (int) get_option('eaee_enable_shipped_email', 0);
?>
<div class="wrap eaee-premium-ui">
    <div class="eaee-header">
        <div class="header-content">
            <h1><?php esc_html_e('Kargo Ayarları', 'eafatura-e-arsiv-entegrasyon'); ?></h1>
            <p><?php esc_html_e('Kargo entegrasyonu için API bilgilerinizi Eafatura sistemine güvenli bir şekilde kaydedin.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
        </div>
    </div>
    <div id="eaee-shipping-settings-app" class="eaee-shipping-layout">
        <div class="eaee-shipping-nav">
            <button type="button" class="eaee-nav-item is-active" data-target="yurtici">
                <span class="dashicons dashicons-arrow-right-alt"></span>
                <span>Yurtiçi Kargo</span>
            </button>
            <button type="button" class="eaee-nav-item" data-target="mng">
                <span class="dashicons dashicons-arrow-right-alt"></span>
                <span>DHL eCommerce (MNG)</span>
            </button>
            <button type="button" class="eaee-nav-item" data-target="aras">
                <span class="dashicons dashicons-arrow-right-alt"></span>
                <span>Aras Kargo</span>
            </button>
            <button type="button" class="eaee-nav-item" data-target="tracking">
                <span class="dashicons dashicons-location-alt"></span>
                <span>Kargo Genel Ayarlar</span>
            </button>
        </div>
        <div class="eaee-shipping-content">
            <div class="eaee-card" id="eaee-default-shipping-card">
                <div class="eaee-card-header">
                    <h2><?php esc_html_e('Varsayılan Kargo Entegrasyonu', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
                </div>
                <form id="eaee-default-shipping-form">
                    <div class="eaee-card-body">
                        <div class="eaee-form-row">
                            <label class="eaee-form-label">
                                <h3><?php esc_html_e('Varsayılan Profil', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                <p><?php esc_html_e('Siparişler sayfasındaki "Barkod Oluştur" butonunun ve toplu barkod işleminin kullanacağı varsayılan kargo firmasını seçin. Birden çok firma kayıtlıysa sipariş satırındaki butonlar firmayı ayrıca gösterir. Kapıda ödemeli siparişlerde "Tahsilatlı" tür, siparişin ödeme yöntemine göre otomatik seçilir.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                            </label>
                            <div class="eaee-form-field">
                                <select name="default_shipping_integration" id="eaee_default_shipping_integration" class="eaee-select">
                                    <option value=""><?php esc_html_e('Seçim Yapılmadı', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                                    <?php foreach ($carriers_saved as $carrier_code => $carrier) : ?>
                                        <option value="<?php echo esc_attr($carrier_code); ?>" <?php selected($default_provider, $carrier_code); ?>>
                                            <?php echo esc_html($carrier['label']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <?php $default_info_warn = ($default_provider === null && $default_name !== ''); ?>
                        <div class="eaee-default-info<?php echo $default_info_warn ? ' is-warning' : ''; ?>" id="eaee-default-shipping-info">
                            <?php if ($default_provider !== null) : ?>
                                <?php echo wp_kses(sprintf(__('Hesabınızdaki geçerli varsayılan: <strong>%s</strong>', 'eafatura-e-arsiv-entegrasyon'), esc_html($default_name)), ['strong' => []]); ?>
                            <?php elseif ($default_info_warn) : ?>
                                <?php echo wp_kses(sprintf(__('Hesabınızda varsayılan olarak <strong>%s</strong> görünüyor ama bu firmanın kargo bilgileri kayıtlı değil. Bilgilerini aşağıdan kaydedin ya da başka bir firma seçip kaydedin.', 'eafatura-e-arsiv-entegrasyon'), esc_html($default_name)), ['strong' => []]); ?>
                            <?php else : ?>
                                <?php esc_html_e('Henüz varsayılan bir kargo firması seçilmedi.', 'eafatura-e-arsiv-entegrasyon'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="eaee-card-footer">
                        <button type="button" class="button button-primary eaee-btn" id="eaee-save-default-shipping">
                            <span class="dashicons dashicons-saved"></span>
                            <span class="button-text"><?php esc_html_e('Varsayılanı Kaydet', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                        </button>
                    </div>
                </form>
            </div>
            <div id="eaee-yurtici-options" class="eaee-conditional-group">
                <form class="eaee-shipping-form" data-integration-type="yurtici_normal">
                    <div class="eaee-card">
                        <div class="eaee-card-header">
                            <h2>Yurtiçi Kargo Gönderici Ödemeli</h2>
                        </div>
                        <div class="eaee-card-body">
                            <?php if ($yc_normal_saved) : ?>
                                <div class="eaee-form-row-saved">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <span><?php echo esc_html($already_inserted_text); ?></span>
                                    <button type="button" class="button-link is-danger eaee-clear-settings-btn">Değiştir / Temizle</button>
                                </div>
                            <?php else : ?>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Gönderici Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="sender_name" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Webservis Kullanıcı Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="ws_user" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Webservis Şifresi</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="password" name="ws_pass" class="eaee-input" required></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$yc_normal_saved): ?>
                            <div class="eaee-card-footer">
                                <button type="button" class="button button-primary eaee-save-shipping-settings">Ayarları Kaydet</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
                <form class="eaee-shipping-form" data-integration-type="yurtici_tahsilatli">
                    <div class="eaee-card">
                        <div class="eaee-card-header">
                            <h2>Yurtiçi Kargo Gönderici Ödemeli (Tahsilatlı)</h2>
                        </div>
                        <div class="eaee-card-body">
                            <?php if ($yc_tahsilatli_saved) : ?>
                                <div class="eaee-form-row-saved">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <span><?php echo esc_html($already_inserted_text); ?></span>
                                    <button type="button" class="button-link is-danger eaee-clear-settings-btn">Değiştir / Temizle</button>
                                </div>
                            <?php else : ?>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Gönderici Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="sender_name" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Webservis Kullanıcı Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="ws_user" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Webservis Şifresi</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="password" name="ws_pass" class="eaee-input" required></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$yc_tahsilatli_saved): ?>
                            <div class="eaee-card-footer">
                                <button type="button" class="button button-primary eaee-save-shipping-settings">Ayarları Kaydet</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            <div id="eaee-mng-options" class="eaee-conditional-group is-hidden">
                <form class="eaee-shipping-form" data-integration-type="mng_normal">
                    <div class="eaee-card">
                        <div class="eaee-card-header">
                            <h2>DHL eCommerce (MNG Kargo) Ayarları</h2>
                        </div>
                        <div class="eaee-card-body">
                            <?php if ($mng_normal_saved) : ?>
                                <div class="eaee-form-row-saved">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <span><?php echo esc_html($already_inserted_text); ?></span>
                                    <button type="button" class="button-link is-danger eaee-clear-settings-btn">Değiştir / Temizle</button>
                                </div>
                            <?php else : ?>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Gönderici Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="sender_name" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Müşteri Numarası</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="customer_no" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>API Şifresi</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="password" name="api_pass" class="eaee-input" required></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$mng_normal_saved): ?>
                            <div class="eaee-card-footer">
                                <button type="button" class="button button-primary eaee-save-shipping-settings">Ayarları Kaydet</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            <div id="eaee-aras-options" class="eaee-conditional-group">
                <form class="eaee-shipping-form" data-integration-type="aras_normal">
                    <div class="eaee-card">
                        <div class="eaee-card-header">
                            <h2>Aras Kargo Gönderici Ödemeli</h2>
                        </div>
                        <div class="eaee-card-body">
                            <?php if ($aras_normal_saved) : ?>
                                <div class="eaee-form-row-saved">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <span><?php echo esc_html($already_inserted_text); ?></span>
                                    <button type="button" class="button-link is-danger eaee-clear-settings-btn">Değiştir / Temizle</button>
                                </div>
                            <?php else : ?>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Gönderici Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="sender_name" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>SetOrder Kullanıcı Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="so_user" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>SetOrder Şifresi</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="password" name="so_pass" class="eaee-input" required></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$aras_normal_saved): ?>
                            <div class="eaee-card-footer">
                                <button type="button" class="button button-primary eaee-save-shipping-settings">Ayarları Kaydet</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
                <form class="eaee-shipping-form" data-integration-type="aras_tahsilatli">
                    <div class="eaee-card">
                        <div class="eaee-card-header">
                            <h2>Aras Kargo Gönderici Ödemeli (Tahsilatlı)</h2>
                        </div>
                        <div class="eaee-card-body">
                            <?php if ($aras_tahsilatli_saved) : ?>
                                <div class="eaee-form-row-saved">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <span><?php echo esc_html($already_inserted_text); ?></span>
                                    <button type="button" class="button-link is-danger eaee-clear-settings-btn">Değiştir / Temizle</button>
                                </div>
                            <?php else : ?>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>Gönderici Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="sender_name" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>SetOrder Kullanıcı Adı</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="text" name="so_user" class="eaee-input" required></div>
                                </div>
                                <div class="eaee-form-row">
                                    <label class="eaee-form-label">
                                        <h3>SetOrder Şifresi</h3>
                                    </label>
                                    <div class="eaee-form-field"><input type="password" name="so_pass" class="eaee-input" required></div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$aras_tahsilatli_saved): ?>
                            <div class="eaee-card-footer">
                                <button type="button" class="button button-primary eaee-save-shipping-settings">Ayarları Kaydet</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            <div id="eaee-tracking-options" class="eaee-conditional-group is-hidden">
                <div class="eaee-card">
                    <div class="eaee-card-header">
                        <h2>Kargo Takip Ekranınızı Oluşturun</h2>
                    </div>
                    <div class="eaee-card-body">
                        <p>
                            Websitenizin herhangi bir bölümünde dahili bir gönderi sorgulama ekranı oluşturabilirsiniz.
                        </p>
                        <p>
                            Aşağıdaki shortcode'u herhangi bir sayfaya ekleyin.
                        </p>
                        <pre class="eaee-code-block"><code>[eafatura_shipping_tracking]</code></pre>
                        <p class="description">
                            Gutenberg, Elementor, Klasik Düzenleyici vb. gibi editörlerlerinizle yeni bir sayfa olarak veya varolan sayfanızda uygun bir bölüme shortcode'u kopyalayarak müşterilerinizin E-Posta adresi ve Sipariş Numarasi ile gönderilerini sorgulamalarını sağlayabilirsiniz.
                        </p>
                    </div>
                </div>
                <div class="eaee-card">
                    <div class="eaee-card-header">
                        <h2><?php esc_html_e('Özel Kargo Özellikleri', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
                    </div>
                    <div class="eaee-card-body">
                        <form id="eaee-special-features-form">
                            <div class="eaee-form-row">
                                <label class="eaee-form-label">
                                    <h3><?php esc_html_e('Sipariş Verisine Ağırlık Verilerini Yansıt', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p><?php esc_html_e('Bazı satış türlerinde kargo desi hesabı için kullanılabilir.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </label>
                                <div class="eaee-form-field">
                                    <input type="checkbox" name="eaee_reflect_weight_data" id="eaee_reflect_weight_data" <?php checked(get_option('eaee_reflect_weight_data', 'no'), 'yes'); ?>>
                                    <label for="eaee_reflect_weight_data"><?php esc_html_e('Etkinleştir', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                </div>
                            </div>
                            <div class="eaee-form-row">
                                <label class="eaee-form-label">
                                    <h3><?php esc_html_e('Kargoya Verildi & Paketlendi Sipariş Durumu', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p><?php esc_html_e('Sipariş detaylarında dropdown ve toplu işlemlere "Kargoya Verildi" ve "Paketlendi" durumunu ekler.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </label>
                                <div class="eaee-form-field">
                                    <input type="checkbox" name="eaee_enable_shipped_status" id="eaee_enable_shipped_status" <?php checked(get_option('eaee_enable_shipped_status', 0), 1); ?>>
                                    <label for="eaee_enable_shipped_status"><?php esc_html_e('Etkinleştir', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                </div>
                            </div>
                            <div class="eaee-form-row">
                                <label class="eaee-form-label">
                                    <h3><?php esc_html_e('Kargoya Verildi Rozet Renkleri', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p><?php esc_html_e('Kargoya Verildi sipariş durumu rozeti için arka plan ve yazı rengini belirleyin.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </label>
                                <div class="eaee-form-field eaee-color-row">
                                    <label>
                                        <?php esc_html_e('Arka Plan', 'eafatura-e-arsiv-entegrasyon'); ?><br>
                                        <input type="text" class="eaee-color-field" name="eaee_status_shipped_bg"
                                            value="<?php echo esc_attr($shipped_bg); ?>">
                                    </label>
                                    <label style="margin-left:12px;">
                                        <?php esc_html_e('Yazı Rengi', 'eafatura-e-arsiv-entegrasyon'); ?><br>
                                        <input type="text" class="eaee-color-field" name="eaee_status_shipped_text"
                                            value="<?php echo esc_attr($shipped_text); ?>">
                                    </label>
                                </div>
                            </div>

                            <div class="eaee-form-row">
                                <label class="eaee-form-label">
                                    <h3><?php esc_html_e('Paketlendi Rozet Renkleri', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p><?php esc_html_e('Paketlendi sipariş durumu rozeti için arka plan ve yazı rengini belirleyin.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </label>
                                <div class="eaee-form-field eaee-color-row">
                                    <label>
                                        <?php esc_html_e('Arka Plan', 'eafatura-e-arsiv-entegrasyon'); ?><br>
                                        <input type="text" class="eaee-color-field" name="eaee_status_packed_bg"
                                            value="<?php echo esc_attr($packed_bg); ?>">
                                    </label>
                                    <label style="margin-left:12px;">
                                        <?php esc_html_e('Yazı Rengi', 'eafatura-e-arsiv-entegrasyon'); ?><br>
                                        <input type="text" class="eaee-color-field" name="eaee_status_packed_text"
                                            value="<?php echo esc_attr($packed_text); ?>">
                                    </label>
                                </div>
                            </div>
                            <div class="eaee-form-row">
                                <label class="eaee-form-label">
                                    <h3><?php esc_html_e('Barkod Oluşturulan Siparişler Otomatik Paketlensin', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p><?php esc_html_e('Bir siparişinize kargo barkodu oluşturduğunuzda siparişin durumu otomatik olarak Paketlendi\'ye geçer.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </label>
                                <div class="eaee-form-field">
                                    <input type="checkbox" name="eaee_auto_packed_active" id="eaee_auto_packed_active"
                                        <?php checked(get_option('eaee_auto_packed_active', 0), 1); ?>>
                                    <label for="eaee_auto_packed_active"><?php esc_html_e('Etkinleştir', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                </div>
                            </div>
                            <div class="eaee-form-row">
                                <label class="eaee-form-label">
                                    <h3><?php esc_html_e('Kargoya Verildi E-Postası', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p><?php esc_html_e('Sipariş "Kargoya Verildi" durumuna geçtiğinde müşteriye otomatik e-posta gönderir.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </label>
                                <div class="eaee-form-field">
                                    <input
                                        type="checkbox"
                                        name="eaee_enable_shipped_email"
                                        id="eaee_enable_shipped_email"
                                        <?php checked($shipped_email_enabled, 1); ?>
                                        <?php disabled(!$shipped_status_enabled); ?>>
                                    <label for="eaee_enable_shipped_email"><?php esc_html_e('Etkinleştir', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                </div>
                            </div>
                            <div class="eaee-form-row">
                                <label class="eaee-form-label">
                                    <h3><?php esc_html_e('Kargoya Verildi E-Posta Mesajı', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                    <p><?php esc_html_e('E-posta içeriğindeki mesajı özelleştirin. Örnek: Siparişiniz yola çıktı! Detaylar aşağıda.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                </label>
                                <div class="eaee-form-field">
                                    <textarea
                                        name="eaee_shipped_email_message"
                                        id="eaee_shipped_email_message"
                                        class="eaee-input"
                                        rows="3"
                                        <?php disabled(!$shipped_status_enabled); ?>><?php echo esc_textarea($shipped_email_message); ?></textarea>
                                </div>
                            </div>
                        </form>
                    </div>
                    <div class="eaee-card-footer">
                        <button type="button" class="button button-primary eaee-btn" id="eaee-save-special-features">
                            <span class="dashicons dashicons-saved"></span>
                            <span class="button-text"><?php esc_html_e('Özellikleri Kaydet', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>