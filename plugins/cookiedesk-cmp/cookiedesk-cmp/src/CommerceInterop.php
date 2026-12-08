<?php

declare(strict_types=1);
namespace CookieDesk\WordPress;

/** Conservative WooCommerce compatibility inventory. Never modifies Woo checkout/payment APIs. */
final class CommerceInterop
{
    private const ESSENTIAL_HANDLES = [
        'wc-cart','wc-checkout','wc-cart-fragments','wc-add-to-cart','wc-add-to-cart-variation',
        'wc-single-product','wc-country-select','wc-address-i18n','wc-credit-card-form',
        'wc-blocks-checkout','wc-blocks-cart','wc-blocks-data-store','wc-settings','wc-store-api',
        'wc-stripe','wc-stripe-blocks','wc-paypal','woocommerce-payments','wcpay-checkout',
        'wc-ppcp-checkout','wc-ppcp-blocks','wc-square','wc-square-payments',
        'woocommerce','selectWoo',
    ];
    public static function installed(): bool
    {
        return defined('WC_PLUGIN_FILE') || class_exists('WooCommerce',false);
    }
    public static function protectedHandle(string $handle): bool
    {
        return in_array($handle,self::ESSENTIAL_HANDLES,true)
            || preg_match('/\A(?:wc-(?:ppcp|stripe|wcpay|payment|checkout|cart)-|woocommerce-(?:gateway|payment|checkout)-)[A-Za-z0-9_-]+\z/D',$handle)===1;
    }
    public static function attributionHandle(string $handle): bool
    {
        return in_array($handle,['sourcebuster-js','wc-order-attribution'],true);
    }
    /** @return array<string,mixed> */
    public static function diagnostic(): array
    {
        $installed=self::installed();
        $companion=ConsentInterop::apiPresent();
        return ['installed'=>$installed,'checkout_gate'=>'always_necessary',
            'attribution_category'=>'marketing','attribution_pair'=>'sourcebuster-js + wc-order-attribution',
            'companion_api_detected'=>$companion,
            'attribution_status'=>!$installed?'not_applicable':(!$companion?'opt_in_adapter_only_native_consent_api_missing':'requires_real_checkout_test'),
            'cart_checkout_login_store_api_payment_callbacks_modified'=>false,
            'checkout_accepted_without_marketing_verified'=>false,
            'order_attribution_with_marketing_verified'=>false,
            'hpos_support_verified'=>false,
            'cron_reliability_claimed'=>false];
    }
}
