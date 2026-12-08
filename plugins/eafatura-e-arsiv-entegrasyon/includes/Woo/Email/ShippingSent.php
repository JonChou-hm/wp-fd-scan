<?php

namespace EAEE\Woo\Email;

if (!defined('ABSPATH')) {
    exit;
}

class ShippingSent extends \WC_Email
{
    public function __construct()
    {
        // 1. Ayarlar
        $this->id = 'wc_ea_shipped';
        $this->title = 'Kargoya Verildi';
        $this->description = 'Sipariş "Kargoya Verildi" durumuna geçtiğinde müşteriye gönderilir.';
        $this->customer_email = true;

        // 2. Şablonlar
        $this->template_html = 'emails/customer-shipped-order.php';
        $this->template_plain = 'emails/plain/customer-shipped-order.php';
        $this->placeholders = ['{order_date}' => '', '{order_number}' => ''];

        // 3. Trigger satırı
        add_action('woocommerce_order_status_changed', [$this, 'check_status_change'], 10, 4);


        add_action('woocommerce_order_status_ea-shipped_notification', [$this, 'trigger'], 10, 2);

        parent::__construct();
    }

    /**
     * Sipariş durumu değiştiğinde çalışır.
     */
    public function check_status_change($order_id, $from_status, $to_status, $order)
    {
        if ($to_status === 'wc-ea-shipped') {
            if (!$this->is_enabled()) return;
            $this->trigger($order_id, $order);
        }
    }

    /**
     * Maili hazırlayan ve gönderen fonksiyon
     */
    public function trigger($order_id, $order = false)
    {
        $this->setup_locale();

        if ($order_id && !is_a($order, 'WC_Order')) {
            $order = wc_get_order($order_id);
        }

        if (is_a($order, 'WC_Order')) {
            $this->object = $order;
            $this->recipient = $order->get_billing_email();
            $this->placeholders['{order_date}'] = wc_format_datetime($this->object->get_date_created());
            $this->placeholders['{order_number}'] = $this->object->get_order_number();
        }

        if ($this->is_enabled() && $this->get_recipient()) {
            $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
        }

        $this->restore_locale();
    }

    public function get_content_html()
    {
        return wc_get_template_html($this->template_html, [
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'additional_content' => $this->get_additional_content(),
            'sent_to_admin' => false,
            'plain_text' => false,
            'email' => $this
        ]);
    }

    // Düz Metin Şablonu Render Et
    public function get_content_plain()
    {
        return wc_get_template_html($this->template_plain, [
            'order' => $this->object,
            'email_heading' => $this->get_heading(),
            'additional_content' => $this->get_additional_content(),
            'sent_to_admin' => false,
            'plain_text' => true,
            'email' => $this
        ]);
    }

    // HTML Mail İçine Kargo Bilgisi Ekle
    public function add_tracking_html($order, $sent_to_admin, $plain_text, $email)
    {
        // Sadece bizim mailimizde çalışsın
        if ($email->id !== 'wc_ea_shipped' || $plain_text) return;

        $tracking_code = $order->get_meta('eafatura_shipping_tracking_code');

        // Takip kodu yoksa kutuyu gösterme
        if (empty($tracking_code)) return;

        $tracking_company = $order->get_meta('eafatura_shipping_company');
        $tracking_url     = $order->get_meta('eafatura_shipping_tracking_url');
?>
        <div style="margin: 20px 0; padding: 20px; border: 1px solid #e5e5e5; background-color: #fafafa; border-radius: 4px;">
            <h2 style="color: #333; margin-top: 0; font-size: 18px;">Kargo Takip Bilgileri</h2>
            <ul style="list-style: none; padding: 0; margin: 0; color: #555;">
                <?php if ($tracking_company): ?>
                    <li style="margin-bottom: 8px;"><strong>Kargo Firması:</strong> <?php echo esc_html($tracking_company); ?></li>
                <?php endif; ?>
                <li style="margin-bottom: 15px;"><strong>Takip Kodu:</strong> <span style="background: #eee; padding: 3px 6px; border-radius: 3px; font-family: monospace;"><?php echo esc_html($tracking_code); ?></span></li>
            </ul>
            <?php if ($tracking_url): ?>
                <a href="<?php echo esc_url($tracking_url); ?>" target="_blank" style="display: inline-block; background-color: #0073aa; color: #fff; text-decoration: none; padding: 10px 20px; border-radius: 4px; font-weight: bold;">Kargom Nerede?</a>
            <?php endif; ?>
        </div>
<?php
    }

    // Düz Metin Mail İçine Kargo Bilgisi Ekle
    public function add_tracking_plain($order, $sent_to_admin, $plain_text, $email)
    {
        if ($email->id !== 'wc_ea_shipped' || !$plain_text) return;

        $tracking_code = $order->get_meta('eafatura_shipping_tracking_code');
        if (empty($tracking_code)) return;

        echo "\n------------------------------------------------------------\n";
        echo "KARGO TAKİP BİLGİLERİ\n";
        echo "Takip Kodu: " . $tracking_code . "\n";
        $url = $order->get_meta('eafatura_shipping_tracking_url');
        if ($url) echo "Takip Linki: " . $url . "\n";
        echo "------------------------------------------------------------\n";
    }

    // Varsayılan Konu ve Başlıklar
    public function get_default_subject()
    {
        return '[{site_title}]: Siparişiniz #{order_number} kargoya verildi';
    }
    public function get_default_heading()
    {
        return 'Siparişiniz kargoya verildi';
    }
    public function get_default_additional_content()
    {
        return 'Kargonuzun durumunu yukarıdaki takip bağlantısından kontrol edebilirsiniz.';
    }
}
