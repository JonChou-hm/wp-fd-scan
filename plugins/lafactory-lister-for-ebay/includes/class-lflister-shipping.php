<?php
/**
 * Shipping services management and XML builder.
 */

defined('ABSPATH') || exit;

class LFLISTER_Shipping
{
    /**
     * Get cached shipping services for a site.
     */
    public static function get_services(int $site_id, string $type = 'Flat', bool $international = false): array
    {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_shipping_services WHERE site_id = %d AND FIND_IN_SET(%s, shipping_type) > 0 AND international = %s ORDER BY description ASC",
            $site_id, $type, $international ? 'Y' : 'N'
        ), ARRAY_A) ?: [];
    }

    /**
     * Date of the last shipping services sync for this site (epoch), 0 when
     * never synchronised.
     */
    public static function services_synced_at(int $site_id): int
    {
        return (int)get_option('lflister_shipping_synced_' . $site_id, 0);
    }

    /**
     * Sync shipping services from eBay API.
     *
     * @param int  $site_id
     * @param int  $max_age_seconds 0 = force. Otherwise, skips the eBay call
     *                              when the last sync of this site is more
     *                              recent than this delay AND the local cache
     *                              is not empty.
     */
    public static function sync(int $site_id, int $max_age_seconds = 0, ?string &$error = null): int
    {
        $error = null;

        if ($max_age_seconds > 0) {
            global $wpdb;
            $last = self::services_synced_at($site_id);
            $have = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_shipping_services WHERE site_id = %d",
                $site_id
            ));
            if ($last > 0 && $have > 0 && (time() - $last) < $max_age_seconds) {
                lflister_log(sprintf(
                    '[LaFactory Lister WC][shipping] sync site=%d skipped : %d service(s) cached %ds ago (max_age=%ds)',
                    $site_id, $have, time() - $last, $max_age_seconds
                ));
                return $have;
            }
        }

        // A GeteBayDetails refused by eBay is caught and its reason returned:
        // the Tools button that runs this sync shows that reason instead of a
        // green "Synced 0 shipping services" or a mute HTTP 500.
        try {
            $client = \LFLister\Api\ApiClient::fromSettings($site_id, null, \LFLISTER_OAuth::resolve_account_id_for_catalog(0, 'GeteBayDetails'));

            $result = $client->request('GeteBayDetails', [
                'DetailName' => 'ShippingServiceDetails',
            ]);
        } catch (\Throwable $e) {
            lflister_log('[LaFactory Lister WC] GeteBayDetails failed: ' . $e->getMessage());
            $error = $e->getMessage();
            return 0;
        }

        // Same rule as the categories: an eBay marketplace never has zero
        // shipping services. An empty array is a refusal in disguise.
        if (empty($result['ShippingServiceDetails'])) {
            $error = sprintf(
                /* translators: %d: eBay site ID */
                __('eBay accepted GeteBayDetails for site %d but listed no shipping service at all. A marketplace always has some, so nothing was imported.', 'lafactory-lister-for-ebay'), (int)$site_id);
            lflister_log('[LaFactory Lister WC] ' . $error);
            return 0;
        }

        global $wpdb;
        $table = LFLISTER_DB::table('shipping_services');
        $wpdb->delete($table, ['site_id' => $site_id], ['%d']);

        $count = 0;
        $services = $result['ShippingServiceDetails'];
        if (!isset($services[0])) $services = [$services];

        foreach ($services as $svc) {
            if (empty($svc['ShippingService'])) continue;

            $wpdb->replace($table, [
                'site_id'       => $site_id,
                'service_id'    => $svc['ShippingService'],
                'description'   => $svc['Description'] ?? $svc['ShippingService'],
                // ServiceType lists the cost types the service accepts (Flat,
                // Calculated), repeated once per type. ShippingServiceID is a
                // numeric identifier, not a type.
                'shipping_type' => mb_substr(implode(',', array_map('strval', (array)($svc['ServiceType'] ?? 'Flat'))), 0, 32, 'UTF-8'),
                'international' => !empty($svc['InternationalService']) && $svc['InternationalService'] === 'true' ? 'Y' : 'N',
                'carrier'       => $svc['ShippingCarrier'] ?? '',
                'time_min'      => (int)($svc['ShippingTimeMin'] ?? 0),
                'time_max'      => (int)($svc['ShippingTimeMax'] ?? 0),
            ]);
            $count++;
        }

        // Dates the last shipping services sync of the site, so a caller can
        // skip a needless download (see services_synced_at()).
        update_option('lflister_shipping_synced_' . $site_id, time(), false);
        return $count;
    }

    /**
     * Counterpart of `LFLISTER_Categories::sync_result()`, for the callers
     * that cannot pass a parameter by reference (`match`).
     *
     * @return array{ok:bool,synced:int,site_id:int,error:string}
     */
    public static function sync_result(int $site_id): array
    {
        $error  = null;
        $synced = self::sync($site_id, 0, $error);
        return [
            'ok'      => $error === null && $synced > 0,
            'synced'  => $synced,
            'site_id' => $site_id,
            'error'   => (string) $error,
        ];
    }

    /**
     * Build shipping XML for a listing.
     */
    public static function build_xml(array $product, array $template, string $currency): string
    {
        // Business policies mode. eBay profile IDs are numbers: only their
        // digits reach the XML.
        if (($template['use_business_policies'] ?? 'N') === 'Y') {
            $xml = '';
            $profile = static function ($id): string {
                return (string)preg_replace('/\D+/', '', (string)$id);
            };
            $shipping_profile = $profile($template['shipping_profile_id'] ?? '');
            if ($shipping_profile !== '') {
                $xml .= "<SellerProfiles>\n";
                $xml .= "    <SellerShippingProfile>\n";
                $xml .= "        <ShippingProfileID>{$shipping_profile}</ShippingProfileID>\n";
                $xml .= "    </SellerShippingProfile>\n";
                $return_profile = $profile($template['return_profile_id'] ?? '');
                if ($return_profile !== '') {
                    $xml .= "    <SellerReturnProfile>\n";
                    $xml .= "        <ReturnProfileID>{$return_profile}</ReturnProfileID>\n";
                    $xml .= "    </SellerReturnProfile>\n";
                }
                $payment_profile = $profile($template['payment_profile_id'] ?? '');
                if ($payment_profile !== '') {
                    $xml .= "    <SellerPaymentProfile>\n";
                    $xml .= "        <PaymentProfileID>{$payment_profile}</PaymentProfileID>\n";
                    $xml .= "    </SellerPaymentProfile>\n";
                }
                $xml .= "</SellerProfiles>";
            }
            return $xml;
        }

        // Manual shipping configuration
        $xml = "<ShippingDetails>\n";
        $xml .= "    <ShippingType>Flat</ShippingType>\n";

        // The service is the template's own choice (Shipping card). Only eBay
        // US keeps USPSMedia as a fallback, so the listings it already
        // published are revised unchanged; a new publication without a
        // service is refused before eBay (LFLISTER_Export::preflight_errors).
        $shippings = array_values(array_filter(array_map('trim', explode(',', (string)($template['shippings'] ?? ''))), 'strlen'));
        $fallback_service = self::fallback_service($template);

        // Domestic shipping
        if (($template['free_shipping'] ?? 'N') === 'Y') {
            $free_service = $shippings[0] ?? $fallback_service;
            if ($free_service !== '') {
                $xml .= "    <ShippingServiceOptions>\n";
                $xml .= "        <ShippingServicePriority>1</ShippingServicePriority>\n";
                $xml .= "        <ShippingService>" . htmlspecialchars($free_service, ENT_XML1) . "</ShippingService>\n";
                $xml .= "        <FreeShipping>true</FreeShipping>\n";
                $xml .= "        <ShippingServiceCost currencyID=\"{$currency}\">0.00</ShippingServiceCost>\n";
                $xml .= "    </ShippingServiceOptions>\n";
            }
        } else {
            $priority = 1;
            foreach ($shippings as $service) {
                $cost = number_format((float)($template['shipping_cost'] ?? 0), 2, '.', '');
                $additional = number_format((float)($template['shipping_cost_additional'] ?? 0), 2, '.', '');
                $xml .= "    <ShippingServiceOptions>\n";
                $xml .= "        <ShippingServicePriority>{$priority}</ShippingServicePriority>\n";
                $xml .= "        <ShippingService>" . htmlspecialchars($service, ENT_XML1) . "</ShippingService>\n";
                $xml .= "        <ShippingServiceCost currencyID=\"{$currency}\">{$cost}</ShippingServiceCost>\n";
                $xml .= "        <ShippingServiceAdditionalCost currencyID=\"{$currency}\">{$additional}</ShippingServiceAdditionalCost>\n";
                $xml .= "    </ShippingServiceOptions>\n";
                $priority++;
            }

            if ($priority === 1 && $fallback_service !== '') {
                // No domestic service chosen: the eBay US fallback only.
                $xml .= "    <ShippingServiceOptions>\n";
                $xml .= "        <ShippingServicePriority>1</ShippingServicePriority>\n";
                $xml .= "        <ShippingService>" . htmlspecialchars($fallback_service, ENT_XML1) . "</ShippingService>\n";
                $xml .= "        <ShippingServiceCost currencyID=\"{$currency}\">" . number_format((float)($template['shipping_cost'] ?? 0), 2, '.', '') . "</ShippingServiceCost>\n";
                $xml .= "    </ShippingServiceOptions>\n";
            }
        }

        // International shipping
        $int_shippings = !empty($template['international_shippings']) ? explode(',', $template['international_shippings']) : [];
        $priority = 1;
        foreach ($int_shippings as $service) {
            $service = trim($service);
            if (empty($service)) continue;
            $cost = number_format((float)($template['international_shipping_cost'] ?? 0), 2, '.', '');
            $additional = number_format((float)($template['international_shipping_cost_additional'] ?? 0), 2, '.', '');
            $xml .= "    <InternationalShippingServiceOption>\n";
            $xml .= "        <ShippingServicePriority>{$priority}</ShippingServicePriority>\n";
            $xml .= "        <ShippingService>" . htmlspecialchars($service, ENT_XML1) . "</ShippingService>\n";
            $xml .= "        <ShippingServiceCost currencyID=\"{$currency}\">{$cost}</ShippingServiceCost>\n";
            $xml .= "        <ShippingServiceAdditionalCost currencyID=\"{$currency}\">{$additional}</ShippingServiceAdditionalCost>\n";
            $xml .= "        <ShipToLocation>Worldwide</ShipToLocation>\n";
            $xml .= "    </InternationalShippingServiceOption>\n";
            $priority++;
        }

        $xml .= "</ShippingDetails>\n";

        // Return policy
        $xml .= "<ReturnPolicy>\n";
        if (!empty($template['return_policy']) && $template['return_policy'] !== 'ReturnsNotAccepted') {
            $xml .= "    <ReturnsAcceptedOption>ReturnsAccepted</ReturnsAcceptedOption>\n";
            // contact_time holds the return window duration (Days_14, Days_30, etc.)
            // return_policy holds the accept/reject decision - do NOT use it for ReturnsWithinOption
            $xml .= "    <ReturnsWithinOption>" . htmlspecialchars($template['contact_time'] ?? 'Days_30', ENT_XML1) . "</ReturnsWithinOption>\n";
            if (!empty($template['refund_method'])) {
                $xml .= "    <RefundOption>" . htmlspecialchars($template['refund_method'], ENT_XML1) . "</RefundOption>\n";
            }
            if (!empty($template['cost_paid_by'])) {
                $xml .= "    <ShippingCostPaidByOption>" . htmlspecialchars($template['cost_paid_by'], ENT_XML1) . "</ShippingCostPaidByOption>\n";
            }
        } else {
            $xml .= "    <ReturnsAcceptedOption>ReturnsNotAccepted</ReturnsAcceptedOption>\n";
        }
        $xml .= "</ReturnPolicy>";

        return $xml;
    }

    /**
     * The service sent when the template names none: USPSMedia on eBay US
     * only, where it exists and where the listings published before the
     * service could be chosen carry it. Every other marketplace has none.
     */
    public static function fallback_service(array $template): string
    {
        return (int)($template['site_id'] ?? 0) === 0 ? 'USPSMedia' : '';
    }

    /**
     * Get ship-to locations.
     */
    public static function get_ship_to_locations(): array
    {
        return [
            'Worldwide'     => 'Worldwide',
            'Americas'      => 'Americas',
            'Europe'        => 'Europe',
            'Asia'          => 'Asia',
            'AU'            => 'Australia',
            'CA'            => 'Canada',
            'GB'            => 'United Kingdom',
            'US'            => 'United States',
            'DE'            => 'Germany',
            'FR'            => 'France',
            'IT'            => 'Italy',
            'ES'            => 'Spain',
            'JP'            => 'Japan',
        ];
    }
}
