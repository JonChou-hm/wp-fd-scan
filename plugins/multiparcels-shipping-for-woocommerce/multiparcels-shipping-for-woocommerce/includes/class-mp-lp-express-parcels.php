<?php
/**
 * LP EXPRESS parcel-locker orders: one NOPARCELS shipment per physical parcel.
 * Loaded only for multi-parcel locker dispatches, to leave existing courier logic alone.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class MP_LP_Express_Parcels
{
    public const META_KEY = '_multiparcels_lp_express_parcels';

    /**
     * @return array{success:bool,message?:string,parts?:array}
     */
    public static function dispatch(int $order_id, array $data, int $count, bool $download_labels): array
    {
        if ($count < 2 || $count > 10) {
            return ['success' => false, 'message' => 'Choose between 2 and 10 LP EXPRESS parcels.'];
        }

        foreach ($data['services'] ?? [] as $service) {
            if (($service['code'] ?? '') === 'cod' && !empty($service['enabled'])) {
                return [
                    'success' => false,
                    'message' => 'Multi-parcel LP EXPRESS locker shipments with cash on delivery are not supported yet. No shipments were created.',
                ];
            }
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return ['success' => false, 'message' => 'WooCommerce order not found.'];
        }

        $lock = 'mp_lp_express_dispatch_' . $order_id;
        $locked_at = (int) get_option($lock, 0);
        if ($locked_at && (time() - $locked_at) > 900) {
            delete_option($lock);
        }
        if (!add_option($lock, time(), '', false)) {
            return ['success' => false, 'message' => 'Shipment creation is already running. Please do not click Confirm again.'];
        }

        try {
            $batch = $order->get_meta(self::META_KEY, true);
            $terminal = (string) ($data['receiver']['location_identifier'] ?? '');
            $sender = (string) ($data['sender']['name'] ?? '');
            $fingerprint = hash('sha256', wp_json_encode([
                $terminal,
                $data['receiver']['country_code'] ?? '',
                $data['receiver']['phone_number'] ?? '',
                $sender,
                $data['sender']['country_code'] ?? '',
                $data['pickup']['type'] ?? '',
                $data['delivery']['type'] ?? '',
                $data['pickup']['package_sizes'][0] ?? '',
            ]));

            if (!is_array($batch) || !$batch) {
                $batch = ['count' => $count, 'fingerprint' => $fingerprint, 'parts' => []];
                $order->update_meta_data(self::META_KEY, $batch);
                $order->save();
            }

            if ((int) ($batch['count'] ?? 0) !== $count || ($batch['fingerprint'] ?? '') !== $fingerprint) {
                return [
                    'success' => false,
                    'message' => 'Some LP EXPRESS parcels already exist. Keep the same parcel count, sender and locker, or reconcile the existing shipments before making changes.',
                ];
            }

            for ($number = 1; $number <= $count; $number++) {
                $part = $batch['parts'][$number] ?? [];

                // Confirmed parcels are never created or confirmed again on a retry.
                if (($part['status'] ?? '') === 'confirmed') {
                    if ($download_labels && empty($part['label'])) {
                        self::download_label($order, $batch, $number);
                    }
                    continue;
                }

                // An in-flight request may have completed at the courier even if
                // WordPress never saw its response: automatic retry could bill twice.
                if ($part) {
                    return [
                        'success' => false,
                        'message' => sprintf(
                            'Parcel %d of %d needs verification in NOPARCELS (status: %s). The plugin will not create a duplicate automatically.',
                            $number,
                            $count,
                            $part['status'] ?? 'unknown'
                        ),
                    ];
                }

                $parcel_data = $data;
                $parcel_data['pickup']['packages'] = 1;
                $parcel_data['pickup']['package_sizes'] = [$data['pickup']['package_sizes'][0]];
                // WooCommerce knows the order's total weight, not individual box weights.
                $parcel_data['pickup']['weight'] = max(0.001, round((float) $data['pickup']['weight'] / $count, 3));
                $parcel_data['identifier'] = $data['identifier'] . '-p' . $number;

                $batch['parts'][$number] = ['status' => 'creating'];
                self::save($order, $batch);

                MultiParcels()->logger->log($parcel_data, MP_Logger::TYPE_SHIPMENT_CREATE, $order_id);
                $response = MultiParcels()->api_client->request('api/translate/mp/shipments', 'POST', $parcel_data);
                MultiParcels()->logger->log($response, MP_Logger::TYPE_SHIPMENT_CREATE, $order_id);
                $created = $response->was_successful() ? $response->get_data() : [];
                $external_id = $created['id'] ?? null;
                if (!$external_id) {
                    $batch['parts'][$number]['status'] = 'create_unknown';
                    self::save($order, $batch);
                    return [
                        'success' => false,
                        'message' => sprintf('Could not verify creation of parcel %d of %d. Check NOPARCELS before retrying to avoid duplicate charges.', $number, $count),
                    ];
                }

                $batch['parts'][$number] = [
                    'status' => 'created',
                    'id' => (string) $external_id,
                ];
                self::save($order, $batch);

                $confirm_url = sprintf('api/translate/mp/shipments/%s/confirm?integration=woocommerce', rawurlencode((string) $external_id));
                MultiParcels()->logger->log($confirm_url, MP_Logger::TYPE_SHIPMENT_CONFIRM, $order_id);
                $confirm = MultiParcels()->api_client->request($confirm_url, 'POST');
                MultiParcels()->logger->log($confirm, MP_Logger::TYPE_SHIPMENT_CONFIRM, $order_id);
                $confirmed = $confirm->was_successful() ? $confirm->get_data() : [];
                $tracking_code = $confirmed['tracking_codes'][0] ?? '';
                if (!$tracking_code) {
                    $batch['parts'][$number]['status'] = 'confirm_unknown';
                    self::save($order, $batch);
                    return [
                        'success' => false,
                        'message' => sprintf('Parcel %d of %d was registered but its confirmation is uncertain. Verify shipment %s in NOPARCELS before retrying.', $number, $count, $external_id),
                    ];
                }

                $batch['parts'][$number] = [
                    'status' => 'confirmed',
                    'id' => (string) $external_id,
                    'tracking' => (string) $tracking_code,
                    'tracking_link' => (string) ($confirmed['tracking_link'] ?? ''),
                ];
                self::save($order, $batch);

                if ($download_labels) {
                    self::download_label($order, $batch, $number);
                }
            }

            $batch = $order->get_meta(self::META_KEY, true);
            $parts = $batch['parts'] ?? [];
            for ($number = 1; $number <= $count; $number++) {
                if (($parts[$number]['status'] ?? '') !== 'confirmed') {
                    return ['success' => false, 'message' => 'Not every LP EXPRESS parcel is confirmed.'];
                }
            }
            if ($download_labels) {
                $missing = [];
                foreach ($parts as $number => $part) {
                    if (empty($part['label'])) {
                        $missing[] = $number;
                    }
                }
                if ($missing) {
                    return [
                        'success' => false,
                        'message' => 'Shipments were created, but labels for parcel(s) ' . implode(', ', $missing) . ' could not be downloaded. Click Confirm again to retry labels without creating shipments.',
                    ];
                }
            }
            return ['success' => true, 'parts' => $parts];
        } catch (\Throwable $e) {
            // An in-flight request is intentionally left marked as uncertain.
            return [
                'success' => false,
                'message' => 'Could not finish creating the parcel batch. Check the saved parcel statuses and NOPARCELS before retrying.',
            ];
        } finally {
            delete_option($lock);
        }
    }

    /** Saves incremental results immediately, including before each external API call. */
    private static function save($order, array $batch): void
    {
        $order->update_meta_data(self::META_KEY, $batch);
        $order->save();
    }

    private static function download_label($order, array &$batch, int $number): void
    {
        $id = $batch['parts'][$number]['id'] ?? null;
        if (!$id) {
            return;
        }
        $order_id = $order->get_id();
        $endpoint = sprintf('api/translate/mp/shipments/%s/labels', rawurlencode((string) $id));
        MultiParcels()->logger->log($endpoint, MP_Logger::TYPE_SHIPMENT_DOWNLOAD_LABEL, $order_id);
        $response = MultiParcels()->api_client->request($endpoint, 'GET');
        MultiParcels()->logger->log($response, MP_Logger::TYPE_SHIPMENT_DOWNLOAD_LABEL, $order_id);
        $label_data = $response->was_successful() ? $response->get_data() : [];
        $contents = base64_decode((string) ($label_data['content'] ?? ''), true);
        if (!is_string($contents) || substr($contents, 0, 4) !== '%PDF') {
            return;
        }
        $directory = MultiParcels()->labels_dir('shipments_labels');
        if (!wp_mkdir_p($directory)) {
            return;
        }
        		$filename = sprintf('label_%d_lp_%d_%s.pdf', $order_id, $number, bin2hex(random_bytes(16)));
        if (file_put_contents($directory . $filename, $contents, LOCK_EX) === false) {
            return;
        }
        $batch['parts'][$number]['label'] = $filename;
        self::save($order, $batch);
    }
}
