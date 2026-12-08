<?php

defined('ABSPATH') || exit;

// Plain loader: the core ships inside each plugin, where there is no Composer. A plugin may leave
// out a class it does not use (WooCommerce ships without CurlTransport).
foreach (['ApiException', 'HttpTransport', 'CurlTransport', 'RequestSigner', 'ApiClient', 'RateTable', 'WebhookVerifier', 'InvoiceOutcome', 'OrderDecision', 'WebhookEvent'] as $oneGoghPayClass) {
    $oneGoghPayFile = __DIR__ . '/' . $oneGoghPayClass . '.php';
    if (is_file($oneGoghPayFile) && !class_exists('OneGoghPay\\Core\\' . $oneGoghPayClass, false) && !interface_exists('OneGoghPay\\Core\\' . $oneGoghPayClass, false)) {
        require_once $oneGoghPayFile;
    }
}
unset($oneGoghPayClass, $oneGoghPayFile);
