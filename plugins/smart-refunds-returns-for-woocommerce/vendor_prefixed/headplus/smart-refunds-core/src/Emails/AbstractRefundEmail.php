<?php

namespace SrwVendor\Core\Emails;

use Exception;
use WC_Email;
use WC_Order;
use SrwVendor\Core\FormRenderer\FieldRenderer;
use SrwVendor\Core\FormRenderer\FormValuesRenderer;
use SrwVendor\Core\Helpers\EmailHelper;
use SrwVendor\Core\Helpers\MyAccount;
use SrwVendor\Core\Integration;
use SrwVendor\Persistence\Adapter\WordPress\WordpressOptionsContainer;
use SrwVendor\Persistence\PersistentContainer;
use SrwVendor\View\Renderer\Renderer;
use SrwVendor\View\Renderer\SimplePhpRenderer;
use SrwVendor\View\Resolver\ChainResolver;
use SrwVendor\View\Resolver\DirResolver;
abstract class AbstractRefundEmail extends WC_Email
{
    const ID = 'unknown';
    public function __construct()
    {
        $this->id = static::ID;
        $this->customer_email = \true;
        $this->template_base = Integration::get_template_path();
        $this->template_html = 'emails/srw-refund.php';
        $this->template_plain = 'emails/plain/srw-refund.php';
        parent::__construct();
        $this->placeholders = ['{shop_title}' => '', '{shop_address}' => '', '{shop_url}' => '', '{shop_email}' => '', '{refund_url}' => '', '{refund_note}' => '', '{refund_order_table}' => '', '{refund_form_answers}' => '', '{customer_name}' => '', '{order_id}' => '', '{order_date}' => '', '{order_number}' => '', '{order_payment_method}' => '', '{admin_order_url}' => '', '{admin_refunds_url}' => '', '{refund_info_page}' => '', '{refund_request_date}' => '', '{return_instructions}' => ''];
        $this->append_wp_editor_to_fields();
    }
    /**
     * Set renderer.
     */
    protected function get_renderer(): Renderer
    {
        $resolver = new ChainResolver();
        $resolver->appendResolver(new DirResolver(get_stylesheet_directory() . '/smart-refunds-returns-for-woocommerce/'));
        $resolver->appendResolver(new DirResolver(Integration::get_library_path() . 'src/Views'));
        return new SimplePhpRenderer($resolver);
    }
    protected function get_settings(): PersistentContainer
    {
        return new WordpressOptionsContainer(Integration::SETTING_PREFIX);
    }
    /**
     * @param mixed $order_id Order ID is passed as string.
     *
     * @return string
     */
    public function get_refund_table($order_id): string
    {
        $order = wc_get_order($order_id);
        if ($order) {
            return $this->get_renderer()->render('myaccount/refund-table', ['show_shipping' => $this->get_settings()->get_fallback('refund_enable_shipment', 'no'), 'order' => $order, 'fields' => new FieldRenderer()]);
        }
        return '';
    }
    /**
     *
     * @param \WC_ORDER|int $order
     * @return void
     * @throws Exception
     */
    public function trigger($order)
    {
        $order = \is_object($order) ? $order : \wc_get_order($order);
        $this->setup_locale();
        $this->object = $order;
        if ($this->is_customer_email()) {
            $this->recipient = $this->object->get_billing_email();
        }
        $this->placeholders['{shop_title}'] = $this->get_blogname();
        $this->placeholders['{shop_address}'] = $this->get_store_address();
        $this->placeholders['{return_instructions}'] = $this->get_return_instructions();
        $this->placeholders['{shop_url}'] = wp_parse_url(home_url(), \PHP_URL_HOST);
        $this->placeholders['{shop_email}'] = get_option('admin_email');
        $this->placeholders['{refund_url}'] = MyAccount::get_refund_url($this->object);
        $this->placeholders['{refund_note}'] = $this->object->get_meta('wpsp_srw_request_note');
        $this->placeholders['{refund_order_table}'] = $this->get_refund_table($order->get_id());
        $this->placeholders['{refund_form_answers}'] = (new FormValuesRenderer())->output($order);
        $this->placeholders['{customer_name}'] = $this->object->get_formatted_billing_full_name();
        $this->placeholders['{order_id}'] = $this->object->get_id();
        $this->placeholders['{order_date}'] = wc_format_datetime($this->object->get_date_created());
        $this->placeholders['{refund_request_date}'] = $this->get_refund_request_date();
        $this->placeholders['{order_number}'] = $this->object->get_order_number();
        $this->placeholders['{order_payment_method}'] = $this->object->get_payment_method_title();
        // TODO: handle links with HPOS. For now WC does the redirect.
        $this->placeholders['{admin_order_url}'] = admin_url('post.php?post=' . $order->get_id() . '&action=edit');
        // TODO: handle links with HPOS. For now WC does the redirect.
        $this->placeholders['{admin_refunds_url}'] = admin_url('edit.php?post_status=wc-refund-request&post_type=shop_order');
        $this->placeholders['{refund_info_page}'] = $this->get_refund_info_page_content();
        if ($this->is_enabled() && $this->get_recipient()) {
            $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
        }
        $this->restore_locale();
    }
    public function get_content_html(): string
    {
        return wc_get_template_html($this->template_html, ['order' => $this->object, 'email_heading' => $this->get_heading(), 'additional_content' => $this->get_additional_content(), 'sent_to_admin' => \false, 'plain_text' => \false, 'email' => $this], '', $this->template_base);
    }
    /**
     * The shop's own postal address, taken from the WooCommerce store settings.
     *
     * Used by the "awaiting return" e-mail so the customer knows where to send
     * the goods. (This used to return the site host, which was useless in a
     * "send the parcel to ..." sentence.)
     */
    private function get_store_address(): string
    {
        if (!function_exists('WC') || !WC()->countries) {
            return '';
        }
        $countries = WC()->countries;
        $country_code = $countries->get_base_country();
        $country_name = $countries->countries[$country_code] ?? $country_code;
        $parts = [$countries->get_base_address(), $countries->get_base_address_2(), trim($countries->get_base_postcode() . ' ' . $countries->get_base_city()), $country_name];
        return implode(', ', array_filter(array_map('trim', $parts)));
    }
    /**
     * Return instructions configured by the shop, shown when the request moves to
     * the "awaiting return" status.
     */
    private function get_return_instructions(): string
    {
        $instructions = (string) get_option('wpsp_srw_return_instructions', '');
        return '' === trim($instructions) ? '' : wpautop(wp_kses($instructions, EmailHelper::allowed_tags()));
    }
    private function get_refund_info_page_content(): string
    {
        $info_page_id = get_option('wpsp_srw_selected_post_id');
        $info_page_link = '';
        if (!empty($info_page_id)) {
            $url = get_permalink($info_page_id);
            $title = get_the_title($info_page_id);
            if ($url && $title) {
                $info_page_link = sprintf('<a href="%s">%s</a>', esc_url($url), esc_html($title));
                $info_page_link = __('If you want to learn more about the returns process, please refer to ', 'smart-refunds-returns-for-woocommerce') . $info_page_link;
            }
        }
        return $info_page_link;
    }
    /**
     * Date and time the request was submitted, in the store's timezone.
     *
     * Required by Directive (EU) 2023/2673 Art. 11a(4): the acknowledgement of
     * receipt must state the date and time of submission. Building the
     * WC_DateTime from the raw epoch and then applying the store timezone is
     * deliberate - `(new WC_DateTime())->setTimestamp()` leaves the object in
     * UTC and would render a time that is hours off.
     */
    private function get_refund_request_date(): string
    {
        return MyAccount::get_request_date($this->object);
    }
    public function get_content_plain(): string
    {
        return wc_get_template_html($this->template_plain, ['order' => $this->object, 'email_heading' => $this->get_heading(), 'additional_content' => $this->get_additional_content(), 'sent_to_admin' => \true, 'plain_text' => \true, 'email' => $this], '', $this->template_base);
    }
    private function append_wp_editor_to_fields()
    {
        $this->form_fields['additional_content']['type'] = 'wysiwyg';
        // Translators: %s placeholders.
        $this->form_fields['additional_content']['description'] = sprintf(esc_html__('Available placeholders: %s', 'smart-refunds-returns-for-woocommerce'), implode(', ', array_keys($this->placeholders)));
        $this->form_fields['additional_content']['desc_tip'] = \false;
    }
    public function generate_wysiwyg_html($key, $data)
    {
        $field_key = $this->get_field_key($key);
        $defaults = ['title' => '', 'disabled' => \false, 'class' => '', 'css' => '', 'placeholder' => '', 'type' => 'text', 'desc_tip' => \false, 'description' => '', 'custom_attributes' => []];
        $data = wp_parse_args($data, $defaults);
        //phpcs:disable
        ob_start();
        ?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php 
        echo esc_attr($field_key);
        ?>"><?php 
        echo wp_kses_post($data['title']);
        echo $this->get_tooltip_html($data);
        // WPCS: XSS ok. 
        ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<legend class="screen-reader-text"><span><?php 
        echo wp_kses_post($data['title']);
        ?></span></legend>
					<?php 
        $args = ['tinymce' => ['toolbar1' => 'bold,italic,underline,separator,alignleft,aligncenter,alignright,separator,link,unlink,undo,redo', 'toolbar2' => '', 'toolbar3' => '']];
        wp_editor(wp_kses($this->get_option($key), EmailHelper::allowed_tags()), $field_key, $args);
        ?>
					<script>
					/*
					 * Typing in the visual editor happens inside the TinyMCE iframe, so the
					 * textarea underneath never fires a change event and WooCommerce keeps
					 * the "Save changes" button disabled - the merchant has to touch some
					 * other field before the edit can be saved. Push the content down to
					 * the textarea and let WooCommerce know it is dirty.
					 */
					jQuery( function ( $ ) {
						var fieldKey = <?php
        echo wp_json_encode($field_key);
        ?>;
						$( document ).on( 'tinymce-editor-init', function ( event, editor ) {
							if ( editor.id !== fieldKey ) {
								return;
							}
							editor.on( 'change keyup SetContent ExecCommand', function () {
								editor.save();
								$( '#' + fieldKey ).trigger( 'change' );
							} );
						} );
					} );
					</script>
					<?php
        echo $this->get_description_html($data);
        // WPCS: XSS ok. 
        ?>
				</fieldset>
			</td>
		</tr>
		<?php 
        //phpcs:enable
        return ob_get_clean();
    }
}
