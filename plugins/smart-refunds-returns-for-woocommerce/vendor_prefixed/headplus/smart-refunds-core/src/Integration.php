<?php

namespace SrwVendor\Core;

use SrwVendor\Persistence\Adapter\WordPress\WordpressOptionsContainer;
use SrwVendor\Persistence\PersistentContainer;
use SrwVendor\PluginBuilder\Plugin\Hookable;
use SrwVendor\PluginBuilder\Plugin\HookableParent;
use SrwVendor\View\Renderer\Renderer;
use SrwVendor\View\Renderer\SimplePhpRenderer;
use SrwVendor\View\Resolver\ChainResolver;
use SrwVendor\View\Resolver\DirResolver;
use SrwVendor\Core\Helpers\RefundRequestAvailability;
use SrwVendor\Core\Settings\SettingsForm;
/**
 * Main class for integrate library with plugin.
 *
 * @package Srw\Library\CustomPrice
 */
class Integration implements Hookable
{
    const SETTING_PREFIX = 'wpsp_srw_';
    use HookableParent;
    /**
     * @var Renderer
     */
    protected $renderer;
    /**
     * @return string
     */
    public static function get_library_url(): string
    {
        return trailingslashit(plugin_dir_url(__DIR__));
    }
    /**
     * @return string
     */
    public static function get_library_path(): string
    {
        return trailingslashit(plugin_dir_path(__DIR__));
    }
    /**
     * @return string
     */
    public static function get_template_path(): string
    {
        return self::get_library_path() . 'src/Views/';
    }
    /**
     * Set renderer.
     */
    protected function get_renderer(): Renderer
    {
        $resolver = new ChainResolver();
        // A theme may override any view by dropping a same-named file in
        // wp-content/themes/<theme>/smart-refunds-returns-for-woocommerce/. This
        // folder name is the plugin slug and is used consistently for template
        // overrides everywhere (emails included), so a merchant has one place to
        // look. The bundled plugin templates are the last-resort fallback.
        $resolver->appendResolver(new DirResolver(get_stylesheet_directory() . '/smart-refunds-returns-for-woocommerce/'));
        $resolver->appendResolver(new DirResolver(self::get_template_path()));
        return new SimplePhpRenderer($resolver);
    }
    protected function get_settings(): PersistentContainer
    {
        return new WordpressOptionsContainer(self::SETTING_PREFIX);
    }
    /**
     * Fire hooks.
     */
    public function hooks()
    {
        $renderer = $this->get_renderer();
        $settings = $this->get_settings();
        $this->add_hookable(new Integration\Assets(self::get_library_url()));
        $this->add_hookable(new SettingsForm());
        $ajax = new Integration\Ajax($settings, $renderer);
        $refund_availability = new RefundRequestAvailability($settings);
        $my_account = new Integration\MyAccount($renderer, $settings, $ajax, $refund_availability);
        if ($settings->get_fallback('refund_button', 'no') === 'yes') {
            $this->add_hookable($my_account);
            $this->add_hookable(new Integration\AdminMenu());
            $this->add_hookable(new Integration\OrderMetaBox($renderer, $settings));
            $this->add_hookable(new Integration\OrderNote());
            $this->add_hookable(new Emails\RegisterEmails());
            // Guest returns - the [smart_refund_form] shortcode and the signed
            // token submit/cancel flow - is a FREE feature and the plugin's main
            // differentiator, so PublicRefundTracking is always registered.
            $this->add_hookable(new Integration\PublicRefundTracking($my_account, $refund_availability));
        }
        $this->add_hookable(new Integration\RegisterOrderStatus());
        $this->add_hookable($ajax);
        $this->hooks_on_hookable_objects();
    }
}
