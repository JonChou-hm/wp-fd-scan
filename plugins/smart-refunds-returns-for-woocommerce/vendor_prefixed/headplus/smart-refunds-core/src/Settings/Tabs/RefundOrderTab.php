<?php

namespace SrwVendor\Core\Settings\Tabs;

use SrwVendor\Core\Helpers\Plugin;
use SrwVendor\View\Renderer\Renderer;
/**
 * Refund order settings tab.
 */
final class RefundOrderTab extends AbstractSettingsTab {
    const SETTING_PREFIX = 'wpsp_srw_';

    public function __construct( Renderer $renderer ) {
        parent::__construct( $renderer );
        add_action( 'woocommerce_admin_field_conditions_setting', [$this, 'refund_conditions_setting'] );
        add_action( 'woocommerce_admin_field_auto_hide_setting', [$this, 'refund_auto_hide_setting'] );
        add_action( 'woocommerce_admin_field_post_select', [$this, 'refund_post_select'] );
        add_action( 'woocommerce_admin_field_pro_locked_preview', [$this, 'pro_locked_preview'] );
    }

    /**
     * @return array
     */
    public function get_fields() : array {
        $docs_link = Plugin::get_url_to_docs();
        $header_desc = sprintf( esc_html__( 'Define the settings for the refund button and the approval process. Read more in the %1$splugin documentation &rarr;%2$s', 'smart-refunds-returns-for-woocommerce' ), '<a href="' . esc_url( $docs_link ) . '" target="_blank" style="color: #D27334;">', '</a>' );
        // A single plain note about the separate Pro plugin. Written as a default
        // the premium build clears, so the Free build contains no licence check.
        $pro_note = '<br>' . sprintf( esc_html__( 'The full return workflow, conditional visibility rules and per-item returns come with %1$sSmart Refunds &amp; Returns Pro%2$s.', 'smart-refunds-returns-for-woocommerce' ), '<a href="' . esc_url( Plugin::get_upgrade_url() ) . '" target="_blank" rel="noopener" style="color:#FF9743;font-weight:600;">', ' &rarr;</a>' );
        $fields = [[
            'title' => esc_html__( 'Order Refund', 'smart-refunds-returns-for-woocommerce' ),
            'type'  => 'title',
            'desc'  => $header_desc . $pro_note,
            'id'    => self::SETTING_PREFIX . 'refund_header',
        ], [
            'title'    => esc_html__( 'Refund order button', 'smart-refunds-returns-for-woocommerce' ),
            'id'       => self::SETTING_PREFIX . 'refund_button',
            'desc'     => esc_html__( 'Enable', 'smart-refunds-returns-for-woocommerce' ),
            'desc_tip' => esc_html__( 'Check this option to enable refund process button.', 'smart-refunds-returns-for-woocommerce' ),
            'default'  => 'no',
            'type'     => 'checkbox',
        ], [
            'title'   => esc_html__( 'Refund form page', 'smart-refunds-returns-for-woocommerce' ),
            'desc'    => esc_html__( 'Select the page that contains the [smart_refund_form] shortcode. Guests (e.g. from the order tracking page) will be linked here to submit their refund request on a clean, standalone page.', 'smart-refunds-returns-for-woocommerce' ),
            'id'      => self::SETTING_PREFIX . 'refund_page_id',
            'type'    => 'post_select',
            'default' => '',
            'css'     => 'min-width: 400px;',
        ]];
        // Free-side preview of the Pro-only settings, shown as clearly-labelled,
        // disabled rows so merchants can see what Pro adds. Inverted premium-only
        // pattern: the preview shows by DEFAULT, and the block that hides it is
        // stripped from the Free build by Freemius - so the Free build carries NO
        // licence check at all (WP.org-compliant). A paying customer gets the real
        // controls from the premium block above and this preview is hidden.
        $srw_show_pro_preview = \true;
        if ( $srw_show_pro_preview ) {
            $fields[] = [
                'id'   => self::SETTING_PREFIX . 'pro_locked_preview',
                'type' => 'pro_locked_preview',
            ];
        }
        $fields[] = [
            'title'   => esc_html__( 'Return Policy', 'smart-refunds-returns-for-woocommerce' ),
            'desc'    => esc_html__( 'Indicate a page with a return policy, a link to it will be included in the emails', 'smart-refunds-returns-for-woocommerce' ),
            'id'      => self::SETTING_PREFIX . 'selected_post_id',
            'type'    => 'post_select',
            'default' => '',
            'css'     => 'min-width: 400px;',
        ];
        $fields[] = [
            'type' => 'sectionend',
            'id'   => 'refund',
        ];
        return $fields;
    }

    /**
     * Name of hook must be unique.
     *
     * @param array $attr
     *
     * @return void
     */
    public function refund_conditions_setting( array $attr ) {
        $this->get_renderer()->output_render( 'conditions', [
            'field'         => $attr,
            'custom_fields' => $this->get_condition_fields(),
        ] );
    }

    /**
     * Name of hook must be unique.
     *
     * @param array $attr
     *
     * @return void
     */
    public function refund_auto_hide_setting( array $attr ) {
        $this->get_renderer()->output_render( 'auto_hide', [
            'field'         => $attr,
            'custom_fields' => $this->get_condition_fields(),
        ] );
    }

    /**
     * Name of hook must be unique.
     *
     * @param array $attr
     *
     * @return void
     */
    public function refund_post_select( array $attr ) {
        $this->get_renderer()->output_render( 'post-select', [
            'field' => $attr,
        ] );
    }

    /**
     * Renders a read-only "what you get with Pro" card in the Free build, in the
     * spot the real Pro settings occupy in the premium build. Purely informational
     * - the rows are disabled and lead only to the upgrade page.
     *
     * @return void
     */
    public function pro_locked_preview() {
        $upgrade_url = Plugin::get_upgrade_url();
        $rows = [[
            'title' => esc_html__( 'Conditional visibility', 'smart-refunds-returns-for-woocommerce' ),
            'desc'  => esc_html__( 'Show the return button only when your rules match - days since the order, product, category, payment method or user role.', 'smart-refunds-returns-for-woocommerce' ),
        ], [
            'title' => esc_html__( 'Per-item & partial returns', 'smart-refunds-returns-for-woocommerce' ),
            'desc'  => esc_html__( 'Let customers pick exactly which items and quantities to send back, instead of the whole order.', 'smart-refunds-returns-for-woocommerce' ),
        ], [
            'title' => esc_html__( 'Refund shipping & extra fees', 'smart-refunds-returns-for-woocommerce' ),
            'desc'  => esc_html__( 'Add the order shipping and any extra fees to the refund table so they can be returned too.', 'smart-refunds-returns-for-woocommerce' ),
        ]];
        ?>
		<tr valign="top">
			<td class="forminp" colspan="2" style="padding-left:0;">
				<div class="srw-pro-card">
					<div class="srw-pro-card__head">
						<span class="srw-pro-badge">&#9733; PRO</span>
						<strong><?php 
        esc_html_e( 'Do more with Smart Refunds &amp; Returns Pro', 'smart-refunds-returns-for-woocommerce' );
        ?></strong>
					</div>
					<ul class="srw-pro-list">
						<?php 
        foreach ( $rows as $row ) {
            ?>
							<li class="srw-pro-row">
								<span class="srw-pro-lock" aria-hidden="true">&#128274;</span>
								<span class="srw-pro-row__text">
									<strong><?php 
            echo esc_html( $row['title'] );
            ?></strong>
									<span><?php 
            echo esc_html( $row['desc'] );
            ?></span>
								</span>
								<span class="srw-pro-toggle" aria-hidden="true"></span>
							</li>
						<?php 
        }
        ?>
					</ul>
					<a class="srw-pro-cta button" href="<?php 
        echo esc_url( $upgrade_url );
        ?>" target="_blank" rel="noopener"><?php 
        esc_html_e( 'Unlock these in Pro', 'smart-refunds-returns-for-woocommerce' );
        ?> &rarr;</a>
				</div>
			</td>
		</tr>
		<?php 
    }

    /**
     * @return string
     */
    public static function get_tab_slug() : string {
        return 'refund';
    }

    /**
     * @return string
     */
    public static function get_tab_name() : string {
        return esc_html__( 'Refund', 'smart-refunds-returns-for-woocommerce' );
    }

}
