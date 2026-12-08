<?php

/**
 * Extra product fields used on Fakturownia invoices.
 *
 * @package Nestero\Fakturownia\Integrations\WooCommerce
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Integrations\WooCommerce;

use WC_Product;
use WC_Product_Variation;

/**
 * Registers PKWiU, GTU and quantity unit fields on the product edit screen.
 */
final class ProductMetaFields
{
    /**
     * Meta keys handled by this class.
     */
    public const PKWIU_KEY         = '_nestero_fakt_pkwiu';
    public const GTU_CODE_KEY      = '_nestero_fakt_gtu_code';
    public const QUANTITY_UNIT_KEY = '_nestero_fakt_quantity_unit';

    /**
     * Register product meta hooks.
     */
    public function register(): void
    {
        add_action( 'woocommerce_product_options_general_product_data', array( $this, 'renderFields' ) );
        add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'renderVariationFields' ), 10, 3 );
        add_action( 'woocommerce_save_product_variation', array( $this, 'saveVariationFields' ), 10, 2 );
        add_action( 'woocommerce_admin_process_product_object', array( $this, 'saveFields' ) );
    }

    /**
     * Render fields on the product edit screen.
     */
    public function renderFields(): void
    {
        global $product_object;

        if ( ! $product_object instanceof WC_Product ) {
            return;
        }

        echo '<div class="options_group">';
        echo '<h3>' . esc_html__( 'Fakturownia data', 'nestero-integration-for-fakturownia' ) . '</h3>';

        woocommerce_wp_text_input(
            array(
                'id'          => self::PKWIU_KEY,
                'label'       => __( 'PKWiU', 'nestero-integration-for-fakturownia' ),
                'description' => __( 'The Polish Classification of Goods and Services symbol. It goes into the extra column on the invoice. When a product has a PKWiU symbol it takes the place of the product code — Fakturownia has only one column for both.', 'nestero-integration-for-fakturownia' ),
                'value'       => $product_object->get_meta( self::PKWIU_KEY, true ),
                'desc_tip'    => true,
            )
        );

        woocommerce_wp_text_input(
            array(
                'id'          => self::GTU_CODE_KEY,
                'label'       => __( 'GTU code', 'nestero-integration-for-fakturownia' ),
                'description' => __( 'Goods and services group code used in JPK reporting.', 'nestero-integration-for-fakturownia' ),
                'value'       => $product_object->get_meta( self::GTU_CODE_KEY, true ),
                'desc_tip'    => true,
            )
        );

        woocommerce_wp_text_input(
            array(
                'id'          => self::QUANTITY_UNIT_KEY,
                'label'       => __( 'Unit of measure', 'nestero-integration-for-fakturownia' ),
                'description' => __( 'Defaults to "pcs".', 'nestero-integration-for-fakturownia' ),
                'value'       => $product_object->get_meta( self::QUANTITY_UNIT_KEY, true ),
                'placeholder' => 'szt',
                'desc_tip'    => true,
            )
        );

        echo '</div>';
    }

    /**
     * Render fields for each product variation.
     *
     * @param int                   $loop      Loop index.
     * @param array<string, mixed>  $variation_data Variation data.
     * @param WC_Product_Variation  $variation Variation product.
     */
    public function renderVariationFields( int $loop, array $variation_data, WC_Product_Variation $variation ): void
    {
        echo '<div class="form-row form-row-full">';
        echo '<h4>' . esc_html__( 'Fakturownia data', 'nestero-integration-for-fakturownia' ) . '</h4>';

        woocommerce_wp_text_input(
            array(
                'id'            => self::PKWIU_KEY . '_' . $loop,
                'name'          => self::PKWIU_KEY . '[' . $loop . ']',
                'label'         => __( 'PKWiU', 'nestero-integration-for-fakturownia' ),
                'value'         => $variation->get_meta( self::PKWIU_KEY, true ),
                'wrapper_class' => 'form-field',
            )
        );

        woocommerce_wp_text_input(
            array(
                'id'            => self::GTU_CODE_KEY . '_' . $loop,
                'name'          => self::GTU_CODE_KEY . '[' . $loop . ']',
                'label'         => __( 'GTU code', 'nestero-integration-for-fakturownia' ),
                'value'         => $variation->get_meta( self::GTU_CODE_KEY, true ),
                'wrapper_class' => 'form-field',
            )
        );

        woocommerce_wp_text_input(
            array(
                'id'            => self::QUANTITY_UNIT_KEY . '_' . $loop,
                'name'          => self::QUANTITY_UNIT_KEY . '[' . $loop . ']',
                'label'         => __( 'Unit of measure', 'nestero-integration-for-fakturownia' ),
                'value'         => $variation->get_meta( self::QUANTITY_UNIT_KEY, true ),
                'placeholder'   => 'szt',
                'wrapper_class' => 'form-field',
            )
        );

        echo '</div>';
    }

    /**
     * Save fields for a simple or variable product.
     *
     * @param WC_Product $product Product being saved.
     */
    public function saveFields( WC_Product $product ): void
    {
        $nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';

        if ( $nonce === '' || ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
            return;
        }

        $pkwiu         = sanitize_text_field( wp_unslash( $_POST[ self::PKWIU_KEY ] ?? '' ) );
        $gtu_code      = sanitize_text_field( wp_unslash( $_POST[ self::GTU_CODE_KEY ] ?? '' ) );
        $quantity_unit = sanitize_text_field( wp_unslash( $_POST[ self::QUANTITY_UNIT_KEY ] ?? '' ) );

        $product->update_meta_data( self::PKWIU_KEY, $pkwiu );
        $product->update_meta_data( self::GTU_CODE_KEY, $gtu_code );
        $product->update_meta_data( self::QUANTITY_UNIT_KEY, $quantity_unit );
    }

    /**
     * Save fields for a single variation.
     *
     * @param int $variation_id Variation ID.
     * @param int $loop         Loop index.
     */
    public function saveVariationFields( int $variation_id, int $loop ): void
    {
        $nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';

        if ( $nonce === '' || ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_post', $variation_id ) ) {
            return;
        }

        $variation = wc_get_product( $variation_id );

        if ( ! $variation instanceof WC_Product ) {
            return;
        }

        $pkwiu         = isset( $_POST[ self::PKWIU_KEY ][ $loop ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::PKWIU_KEY ][ $loop ] ) ) : '';
        $gtu_code      = isset( $_POST[ self::GTU_CODE_KEY ][ $loop ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::GTU_CODE_KEY ][ $loop ] ) ) : '';
        $quantity_unit = isset( $_POST[ self::QUANTITY_UNIT_KEY ][ $loop ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::QUANTITY_UNIT_KEY ][ $loop ] ) ) : '';

        $variation->update_meta_data( self::PKWIU_KEY, $pkwiu );
        $variation->update_meta_data( self::GTU_CODE_KEY, $gtu_code );
        $variation->update_meta_data( self::QUANTITY_UNIT_KEY, $quantity_unit );
        $variation->save();
    }
}
