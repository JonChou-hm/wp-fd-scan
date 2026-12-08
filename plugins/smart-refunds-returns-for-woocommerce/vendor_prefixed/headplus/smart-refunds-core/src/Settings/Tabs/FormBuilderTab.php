<?php

namespace SrwVendor\Core\Settings\Tabs;

use SrwVendor\Core\Helpers\Plugin;
use SrwVendor\View\Renderer\Renderer;
/**
 * Form builder tab.
 */
final class FormBuilderTab extends AbstractSettingsTab {
    const SETTING_PREFIX = 'wpsp_srw_';

    public function __construct( Renderer $renderer ) {
        parent::__construct( $renderer );
        add_action( 'woocommerce_admin_field_form_builder_settings', [$this, 'form_builder_settings'] );
    }

    /**
     * @return string[][]
     */
    public function get_fields() : array {
        $docs_link = Plugin::get_url_to_docs();
        $desc = sprintf( esc_html__( 'Customize the refund form. Read more in the %1$splugin documentation &rarr;%2$s', 'smart-refunds-returns-for-woocommerce' ), '<a href="' . esc_url( $docs_link ) . '?utm_source=wp-admin-plugins&utm_medium=link&utm_campaign=smart-refunds-docs&utm_content=form-settings" target="_blank" style="color: #D27334;">', '</a>' );
        // Points at what the separate Pro plugin adds; it is a plain note, not a
        // gate. Written as a default that the premium build clears, so the Free
        // build carries no licence check at all - the block below is stripped
        // there and the note simply always shows.
        $pro_note = '<br>' . sprintf( esc_html__( 'Multi-select, file upload and HTML fields come with %1$sSmart Refunds &amp; Returns Pro%2$s.', 'smart-refunds-returns-for-woocommerce' ), '<a href="' . esc_url( Plugin::get_upgrade_url() ) . '" target="_blank" rel="noopener" style="color:#FF9743;font-weight:600;">', ' &rarr;</a>' );
        $desc .= $pro_note;
        return [[
            'title' => esc_html__( 'Refund Form', 'smart-refunds-returns-for-woocommerce' ),
            'type'  => 'title',
            'desc'  => $desc,
            'id'    => self::SETTING_PREFIX . 'refund_form_header',
        ], [
            'id'   => self::SETTING_PREFIX . 'form_builder',
            'type' => 'form_builder_settings',
        ]];
    }

    /**
     * @param $attr
     *
     * @return void
     */
    public function form_builder_settings( $attr ) {
        $this->get_renderer()->output_render( 'form-builder', [
            'field'         => $attr,
            'custom_fields' => $this->get_condition_fields(),
        ] );
    }

    /**
     * @return string
     */
    public static function get_tab_slug() : string {
        return 'form';
    }

    /**
     * @return string
     */
    public static function get_tab_name() : string {
        return esc_html__( 'Form', 'smart-refunds-returns-for-woocommerce' );
    }

}
