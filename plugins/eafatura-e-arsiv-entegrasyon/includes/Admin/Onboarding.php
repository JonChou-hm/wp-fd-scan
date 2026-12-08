<?php

namespace EAEE\Admin;

if (!defined('ABSPATH')) exit;

class Onboarding
{
    public static function render()
    {
        $has_license = get_option('eaee_license_id');
        $admin_email = get_option('admin_email');
        $statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : [];
        $taxes_enabled = function_exists('wc_tax_enabled') && wc_tax_enabled();


        // Eafatura eklentisinin özel durumlarını da listeye ekle (henüz tanımlı değilse)
        $eaee_custom_statuses = [
            'ea-packed'  => __('İşlemdeki Siparişler (Eafatura)', 'eafatura-e-arsiv-entegrasyon'),
            'ea-shipped' => __('Kargoya Verilen (Eafatura)', 'eafatura-e-arsiv-entegrasyon'),
        ];

        foreach ($eaee_custom_statuses as $s_key => $s_label) {
            if (!isset($statuses[$s_key])) {
                $statuses[$s_key] = $s_label;
            }
        }
?>
        <div class="eaee-onb-wrap">
            <div class="eaee-onb-card">
                <div class="eaee-onb-main">
                    <div class="eaee-onb-aside">
                        <img class="eaee-onb-logo" src="<?php echo esc_url(EAEE_URL . 'assets/admin/images/ea1x_logo.png'); ?>" alt="Eafatura" />
                        <h1 class="eaee-onb-title"><?php esc_html_e('Eafatura\'ya Hoş Geldiniz', 'eafatura-e-arsiv-entegrasyon'); ?></h1>
                        <p class="eaee-onb-sub"><?php esc_html_e('WooCommerce mağazanız için e-Arşiv Fatura ve Kargo Barkodu entegrasyonunu birkaç adımda tamamlayın.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                        <div class="eaee-onb-features">
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('Otomatik Fatura Oluşturma', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('Seçerek Fatura & Barkod Oluşturma', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('Listeden Fatura & Barkod Oluşturma', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('Kargo Barkodu Entegrasyonu', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('Trendyol E-Faturam Entegrasyonu', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('GİB E-Arşiv Portal Entegrasyonu', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('Trendyol Yorum Entegrasyonu', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                            <div class="eaee-feature-item"><span class="dashicons dashicons-yes-alt"></span><span><?php esc_html_e('Kolay Kurulum ve Yönetim', 'eafatura-e-arsiv-entegrasyon'); ?></span></div>
                        </div>
                        <div class="eaee-onb-foot">
                            <span class="eaee-hint"><?php echo esc_html(get_site_url()); ?></span>
                        </div>
                    </div>

                    <div class="eaee-onb-content">
                        <?php if ($has_license) : ?>
                            <div class="eaee-onb-step is-active">
                                <div class="eaee-inline is-success">
                                    <span class="dashicons dashicons-shield-alt"></span>
                                    <div>
                                        <strong><?php esc_html_e('Kurulum Tamamlanmış', 'eafatura-e-arsiv-entegrasyon'); ?></strong>
                                        <div class="eaee-inline-text"><?php esc_html_e('Lisansınız zaten kayıtlı. Eklentiyi kullanmaya başlayabilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?></div>
                                    </div>
                                </div>
                                <div class="eaee-actions" style="margin-top: 20px;">
                                    <a class="button button-primary eaee-btn" href="<?php echo esc_url(admin_url('admin.php?page=eafatura')); ?>">
                                        <span class="dashicons dashicons-admin-settings"></span>
                                        <?php esc_html_e('Ayarlar Sayfasına Git', 'eafatura-e-arsiv-entegrasyon'); ?>
                                    </a>
                                </div>
                            </div>
                        <?php else : ?>
                            <?php
                            // "Lisansı Kaldır" Eafatura'daki kaydı silemediyse bir kez gösterilir (Menu::handleLicenseRemoval).
                            $removal_notice = get_option('eaee_removal_notice', false);
                            if ($removal_notice !== false) :
                                delete_option('eaee_removal_notice');
                            ?>
                                <div class="eaee-msg is-warning">
                                    <strong><?php esc_html_e('Eafatura.com\'daki bağlantı kaydınız silinemedi.', 'eafatura-e-arsiv-entegrasyon'); ?></strong><br>
                                    <?php esc_html_e('Sitenizdeki Eafatura anahtarları ve otomatik fatura webhook\'ları silindi; bu siteden fatura tetiklenmez. Aynı lisansla "Zaten Üyeyim" diyerek bağlantıyı yenileyebilir ya da kaydı Eafatura.com panelinden (WooCommerce → Kolay Kurulum → Bağlantıyı kaldır) kaldırabilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?>
                                    <?php if (is_string($removal_notice) && $removal_notice !== '') : ?>
                                        <br><small><?php echo esc_html($removal_notice); ?></small>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <div class="eaee-msg is-warning">
                                <strong>Önemli Bilgilendirme,</strong><br>
                                WooCommerce, açık kaynak yapısı sayesinde ihtiyaçlara göre özelleştirilebilen esnek bir platformdur.<br>
                                Bu esneklik nedeniyle, bazı tema ve eklentiler WooCommerce’in standart sipariş ve sepet yapısını teknik olarak değiştirebilir.<br>

                                Eafatura.com, <strong>WooCommerce’in standart çalışma mantığına uygun olarak geliştirilmiştir</strong> ve çoğu mağazada sorunsuz şekilde çalışır.<br>
                                Ancak özel geliştirmeler içeren bazı kurulumlarda, nadir durumlarda hesaplama farklılıkları oluşabilir.<br>

                                Bu nedenle, başarıyla oluşturulan faturalarınızda indirim, matrah, KDV ve genel toplam alanlarını kontrol etmenizi öneririz.<br>
                                Bu kontrol, tamamen ek güvenlik ve doğrulama amacıyla önerilmektedir.
                            </div>
                            <div class="eaee-steps-wrap">
                                <div id="step-1" class="eaee-onb-step is-active">
                                    <h2 class="eaee-step-title"><?php esc_html_e('Adım 1/2: Başlayalım', 'eafatura-e-arsiv-entegrasyon'); ?></h2>
                                    <p class="eaee-step-desc"><?php esc_html_e('Mevcut bir lisansınız ve WooCommerce entegrasyonunuz var mı? Yoksa hızlıca ücretsiz bir Eafatura hesabı açabilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?></p>
                                    <div class="eaee-onb-options">
                                        <button type="button" class="eaee-choice" data-step="existing">
                                            <span class="eaee-choice-icon"><span class="dashicons dashicons-admin-network"></span></span>
                                            <div>
                                                <div class="eaee-choice-title"><?php esc_html_e('Zaten Üyeyim', 'eafatura-e-arsiv-entegrasyon'); ?></div>
                                                <div class="eaee-choice-desc"><?php esc_html_e('Lisans (API) anahtarımı gireceğim.', 'eafatura-e-arsiv-entegrasyon'); ?></div>
                                            </div>
                                        </button>
                                        <button type="button" class="eaee-choice" data-step="new">
                                            <span class="eaee-choice-icon"><span class="dashicons dashicons-star-filled"></span></span>
                                            <div>
                                                <div class="eaee-choice-title"><?php esc_html_e('Yeni Hesap Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?></div>
                                                <div class="eaee-choice-desc"><?php esc_html_e('Ücretsiz ve hızlı bir şekilde hesap oluşturun.', 'eafatura-e-arsiv-entegrasyon'); ?></div>
                                            </div>
                                        </button>
                                    </div>
                                </div>

                                <div id="step-existing" class="eaee-onb-step">
                                    <form class="eaee-onb-form">
                                        <div class="eaee-section-head">
                                            <button type="button" class="eaee-back">
                                                <span class="dashicons dashicons-arrow-left-alt2"></span> <?php esc_html_e('Geri', 'eafatura-e-arsiv-entegrasyon'); ?>
                                            </button>
                                            <h3><?php esc_html_e('Lisans ID/Anahtarınızı Girin', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                        </div>
                                        <div class="eaee-field">
                                            <label class="eaee-label" for="license_key"><?php esc_html_e('Lisans ID / API Anahtarınız', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                            <input id="license_key" class="eaee-input" type="text" name="license" placeholder="<?php esc_attr_e('1309 ile başlayan Lisans ID\'nizi giriniz...', 'eafatura-e-arsiv-entegrasyon'); ?>" required />
                                        </div>
                                        <div class="eaee-actions">
                                            <button type="button" class="button button-primary eaee-btn eaee-onb-submit" data-action="eaee_onb_existing">
                                                <span class="eaee-spin"></span>
                                                <?php esc_html_e('Lisansı Doğrula ve Devam Et', 'eafatura-e-arsiv-entegrasyon'); ?>
                                            </button>
                                        </div>
                                        <div class="eaee-msg" aria-live="polite"></div>
                                    </form>
                                </div>

                                <div id="step-new" class="eaee-onb-step">
                                    <form class="eaee-onb-form">
                                        <div class="eaee-section-head">
                                            <button type="button" class="eaee-back">
                                                <span class="dashicons dashicons-arrow-left-alt2"></span> <?php esc_html_e('Geri', 'eafatura-e-arsiv-entegrasyon'); ?>
                                            </button>
                                            <h3><?php esc_html_e('Yeni Hesap Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                        </div>
                                        <div class="eaee-grid">
                                            <div class="eaee-field">
                                                <label class="eaee-label" for="new_first_name"><?php esc_html_e('Adınız', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <input id="new_first_name" autocomplete="off" class="eaee-input" type="text" name="first_name" required />
                                            </div>
                                            <div class="eaee-field">
                                                <label class="eaee-label" for="new_last_name"><?php esc_html_e('Soyadınız', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <input id="new_last_name" autocomplete="off" class="eaee-input" type="text" name="last_name" required />
                                            </div>

                                            <div class="eaee-field">
                                                <label class="eaee-label" for="new_password"><?php esc_html_e('Şifreniz', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <div class="eaee-pw-field">
                                                    <input id="new_password" autocomplete="off" class="eaee-input" type="password" name="password" required />
                                                    <button type="button" class="eaee-pw-toggle" title="<?php esc_attr_e('Şifreyi göster/gizle', 'eafatura-e-arsiv-entegrasyon'); ?>">
                                                        <span class="dashicons dashicons-visibility"></span>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="eaee-field">
                                                <label class="eaee-label" for="new_email"><?php esc_html_e('E-Posta', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <input id="new_email" autocomplete="off" class="eaee-input" type="email" name="email" required value="<?php echo esc_attr($admin_email); ?>" />
                                            </div>
                                            <div class="eaee-field">
                                                <label class="eaee-label" for="new_phone"><?php esc_html_e('Telefon', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <input id="new_phone" autocomplete="off" class="eaee-input" type="tel" name="phone" placeholder="(5xx) xxx xxxx" required />
                                            </div>
                                            <div class="eaee-field">
                                                <label class="eaee-label"><?php esc_html_e('E-Fatura Mükellefi misiniz?', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                <div class="eaee-seg">
                                                    <label class="eaee-chip">
                                                        <input type="radio" name="efatura" value="evet" required />
                                                        <span><?php esc_html_e('Evet', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                                                    </label>
                                                    <label class="eaee-chip">
                                                        <input type="radio" name="efatura" value="hayir" required />
                                                        <span><?php esc_html_e('Hayır', 'eafatura-e-arsiv-entegrasyon'); ?></span>
                                                    </label>
                                                </div>
                                            </div>
                                            <div style="padding-top: 20px;">GİB E-Arşiv İnteraktif Portal kullanıcısı iseniz HAYIR seçeneğini, mali mührünüz veya e-imzanız ile Trendyol E-Faturam'a başvurup üye olmuşsanız EVET seçeneğini işaretlemelisiniz.</div>

                                            <?php if (!$taxes_enabled): ?>
                                                <div class="eaee-field is-fullwidth">
                                                    <label class="eaee-label">Ürünlerinizin KDV Oranını Seçiniz (Sitenizde KDV hesaplamaları <u>aktif olmadığından</u> bu alan zorunludur.)</label>

                                                    <select class="eaee-select" name="tax_rate" required>
                                                        <option value="">Seçiniz</option>
                                                        <option value="0">KDV %0</option>
                                                        <option value="1">KDV %1</option>
                                                        <option value="10">KDV %10</option>
                                                        <option value="20">KDV %20</option>
                                                    </select>
                                                </div>
                                            <?php endif; ?>

                                            <div id="eaee-efatura-fields" class="eaee-conditional-fields is-hidden">
                                                <div class="eaee-grid">
                                                    <div class="eaee-field">
                                                        <label class="eaee-label" for="efatura_email"><?php esc_html_e('Trendyol E-Faturam Kayıtlı E-Postanız', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                        <input id="efatura_email" class="eaee-input" type="email" name="efatura_email" />
                                                    </div>
                                                    <div class="eaee-field">
                                                        <label class="eaee-label" for="efatura_password"><?php esc_html_e('Trendyol E-Faturam Şifreniz', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                        <input id="efatura_password" class="eaee-input" type="password" name="efatura_password" />
                                                    </div>
                                                </div>
                                                <div style="padding-top: 10px;">trendyolefaturam.com adresinden Portal'a bağlandığınız E-Posta ve şifrenizi giriniz. Tüm önemli bilgileriniz geri dönüştürülemez şekilde şifrelenecektir.</div>
                                            </div>

                                            <div id="eaee-gib-fields" class="eaee-conditional-fields is-hidden">
                                                <div class="eaee-grid">
                                                    <div class="eaee-field">
                                                        <label class="eaee-label" for="gib_user"><?php esc_html_e('GİB Kullanıcı Kodunuz', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                        <input id="gib_user" class="eaee-input" type="number" name="gib_user" />
                                                    </div>
                                                    <div class="eaee-field">
                                                        <label class="eaee-label" for="gib_password"><?php esc_html_e('GİB Kullanıcı Şifreniz', 'eafatura-e-arsiv-entegrasyon'); ?></label>
                                                        <input id="gib_password" class="eaee-input" type="password" name="gib_password" />
                                                    </div>
                                                </div>
                                                <div style="padding-top: 10px;">GİB E-Arşiv Portal'a giriş yaparken kullandığınız Kullanıcı Kodu ve şifrenizi giriniz. TC Kimlik veya Vergi No alanı değildir. Tüm önemli bilgileriniz geri dönüştürülemez şekilde şifrelenecektir.</div>
                                            </div>


                                            <hr class="eaee-onb-separator">
                                        </div>

                                        <?php if (! empty($statuses)) : ?>
                                            <?php
                                            // Varsayılanlar (ilk kurulum için makul seçimler)
                                            $default_new        = ['wc-processing'];
                                            $default_inprogress = ['ea-packed'];
                                            $default_shipped    = ['ea-shipped'];
                                            $default_delivered  = ['wc-completed'];
                                            ?>
                                            <div class="eaee-section-head" style="margin-top:20px;">
                                                <h3><?php esc_html_e('Sipariş Durumu Eşleştirme', 'eafatura-e-arsiv-entegrasyon'); ?></h3>
                                                <p class="eaee-step-desc">
                                                    <?php esc_html_e('Aşağıdaki listede mağazanızdaki her sipariş durumunun Eafatura tarafında hangi gruba (Yeni, İşlemde, Kargoda, Teslim) karşılık geldiğini işaretleyin. İsterseniz her grup için birden fazla sipariş durumu seçebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'); ?>
                                                </p>
                                            </div>



                                            <div class="eaee-status-groups">
                                                <div class="eaee-status-group">
                                                    <h4><?php esc_html_e('Yeni Siparişler', 'eafatura-e-arsiv-entegrasyon'); ?></h4>
                                                    <p class="description">
                                                        <?php esc_html_e('Yeni düşen / ödemesi alınmış sipariş durumlarını seçin. (Örn: processing)', 'eafatura-e-arsiv-entegrasyon'); ?>
                                                    </p>
                                                    <div class="eaee-status-list">
                                                        <?php foreach ($statuses as $key => $label) : ?>
                                                            <label class="eaee-status-item">
                                                                <span class="eaee-status-label">
                                                                    <?php echo esc_html($label); ?>
                                                                    <code><?php echo esc_html($key); ?></code>
                                                                </span>
                                                                <span class="eaee-status-checkbox">
                                                                    <input type="checkbox"
                                                                        name="eaee_status_new[]"
                                                                        value="<?php echo esc_attr($key); ?>"
                                                                        <?php checked(in_array($key, $default_new, true), true); ?>
                                                                        required />
                                                                </span>
                                                            </label>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>

                                                <div class="eaee-status-group">
                                                    <h4><?php esc_html_e('İşlemdeki Siparişler', 'eafatura-e-arsiv-entegrasyon'); ?></h4>
                                                    <p class="description">
                                                        <?php esc_html_e('Hazırlanıyor, paketleniyor gibi işlemde olan sipariş durumlarını seçin.', 'eafatura-e-arsiv-entegrasyon'); ?>
                                                    </p>
                                                    <div class="eaee-status-list">
                                                        <?php foreach ($statuses as $key => $label) : ?>
                                                            <label class="eaee-status-item">
                                                                <span class="eaee-status-label">
                                                                    <?php echo esc_html($label); ?>
                                                                    <code><?php echo esc_html($key); ?></code>
                                                                </span>
                                                                <span class="eaee-status-checkbox">
                                                                    <input type="checkbox"
                                                                        name="eaee_status_inprogress[]"
                                                                        value="<?php echo esc_attr($key); ?>"
                                                                        <?php checked(in_array($key, $default_inprogress, true), true); ?>
                                                                        required />
                                                                </span>
                                                            </label>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>

                                                <div class="eaee-status-group">
                                                    <h4><?php esc_html_e('Kargodaki Siparişler', 'eafatura-e-arsiv-entegrasyon'); ?></h4>
                                                    <p class="description">
                                                        <?php esc_html_e('Kargoya verilmiş / yolda olan sipariş durumlarını seçin.', 'eafatura-e-arsiv-entegrasyon'); ?>
                                                    </p>
                                                    <div class="eaee-status-list">
                                                        <?php foreach ($statuses as $key => $label) : ?>
                                                            <label class="eaee-status-item">
                                                                <span class="eaee-status-label">
                                                                    <?php echo esc_html($label); ?>
                                                                    <code><?php echo esc_html($key); ?></code>
                                                                </span>
                                                                <span class="eaee-status-checkbox">
                                                                    <input type="checkbox"
                                                                        name="eaee_status_shipped[]"
                                                                        value="<?php echo esc_attr($key); ?>"
                                                                        <?php checked(in_array($key, $default_shipped, true), true); ?>
                                                                        required />
                                                                </span>
                                                            </label>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>

                                                <div class="eaee-status-group">
                                                    <h4><?php esc_html_e('Teslim Edilen Siparişler', 'eafatura-e-arsiv-entegrasyon'); ?></h4>
                                                    <p class="description">
                                                        <?php esc_html_e('Müşteriye teslim edilmiş sipariş durumlarını seçin. (Örn: completed)', 'eafatura-e-arsiv-entegrasyon'); ?>
                                                    </p>
                                                    <div class="eaee-status-list">
                                                        <?php foreach ($statuses as $key => $label) : ?>
                                                            <label class="eaee-status-item">
                                                                <span class="eaee-status-label">
                                                                    <?php echo esc_html($label); ?>
                                                                    <code><?php echo esc_html($key); ?></code>
                                                                </span>
                                                                <span class="eaee-status-checkbox">
                                                                    <input type="checkbox"
                                                                        name="eaee_status_delivered[]"
                                                                        value="<?php echo esc_attr($key); ?>"
                                                                        <?php checked(in_array($key, $default_delivered, true), true); ?>
                                                                        required />
                                                                </span>
                                                            </label>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <div class="eaee-terms">
                                            <label class="eaee-terms-label">
                                                <input type="checkbox" id="eaee_terms" name="terms" value="1" disabled required>
                                                <span>
                                                    <a
                                                        href="https://www.eafatura.com/sozlesme/kullanim-sozlesmesi"
                                                        target="_blank"
                                                        id="eaee_terms_link">
                                                        Hizmet Kullanım Sözleşmesini
                                                    </a>
                                                    okudum ve onaylıyorum. <span id='terms_desc'>(Butonun aktifleşmesi için sözleşme okunup onaylanmalıdır.)</span>
                                                </span>
                                            </label>
                                        </div>
                                        <div class="eaee-actions">
                                            <button type="button" class="button button-primary eaee-btn eaee-onb-submit" id="eaee_register_btn" data-action="eaee_onb_register" disabled>
                                                <span class="eaee-spin"></span>
                                                <?php esc_html_e('Ücretsiz Hesap Oluştur', 'eafatura-e-arsiv-entegrasyon'); ?>
                                            </button>
                                        </div>
                                        <div class="eaee-msg" aria-live="polite"></div>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
<?php
    }
}
