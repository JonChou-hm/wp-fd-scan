<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Support;

/**
 * `wp_remote_get` ile **kendi sitesine** loopback ([`03`] §6.2 `cron` bloğu).
 *
 * `blocking => false` **kullanılmaz**: amaç isteğin gerçekten yanıtlanıp yanıtlanmadığını
 * ölçmektir; yanıtı beklemeyen bir çağrı her zaman "başarılı" görünür ve sessiz ölü
 * cron'u **gizlerdi**.
 *
 * `sslverify` WordPress'in kendi kararına bırakılır (`wp_remote_get` varsayılanı):
 * sertifika hatası olan bir sitede loopback başarısız olur ve bu **doğru** bilgidir.
 */
final class WpLoopbackProbe implements LoopbackProbe
{
    public function probe($url)
    {
        if (! function_exists('wp_remote_get')) {
            return array('ok' => false, 'status_code' => null, 'ms' => null);
        }

        $startedAt = microtime(true);

        $response = wp_remote_get($url, array(
            'timeout' => Limits::LOOPBACK_TIMEOUT_SECONDS,
            'redirection' => 0,
            'blocking' => true,
            // Yanıt gövdesi **okunmaz**: yalnız durum kodu ve süre ölçülür.
            'headers' => array('Cache-Control' => 'no-cache'),
        ));

        $ms = (int) round((microtime(true) - $startedAt) * 1000);

        if (function_exists('is_wp_error') && is_wp_error($response)) {
            // Ağ hatası: durum kodu yoktur, süre ölçülmüştür (zaman aşımı teşhisi için).
            $errorCode = $response->get_error_code();

            return array(
                'ok' => false,
                'status_code' => null,
                'ms' => $ms,
                'error' => is_string($errorCode) ? $errorCode : 'loopback_failed',
            );
        }

        $status = function_exists('wp_remote_retrieve_response_code')
            ? (int) wp_remote_retrieve_response_code($response)
            : 0;

        return array(
            'ok' => $status >= 200 && $status < 400,
            'status_code' => $status,
            'ms' => $ms,
        );
    }
}
