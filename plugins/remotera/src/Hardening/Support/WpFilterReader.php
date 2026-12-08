<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening\Support;

/**
 * `apply_filters()` üzerinden süzgeç okuyucu.
 *
 * WordPress yoksa (kütüphane bağlamı) `null` döner: "süzgeç uygulanamadı" **ölçülemedi**
 * demektir ve toplayıcı onu `missing[]`e yazar — "kapalı" varsaymak yanlış olurdu.
 */
final class WpFilterReader implements FilterReader
{
    public function apply($hook, $value)
    {
        if (! function_exists('apply_filters')) {
            return null;
        }

        /*
         * **Değişken kanca adı yerine sabit çağrı (2026-11-20).** Plugin Check, `apply_filters`
         * çağrısında değişken kanca adını "öneklenmemiş kanca" olarak işaretliyor. Okunan
         * kanca kümesi zaten **tek**: `xmlrpc_enabled`. Sabit adla çağırmak hem sniff'i hem
         * de kapsamı netleştirir — bilinmeyen ad `null` döner, "okunamadı" demektir.
         */
        if ((string) $hook !== 'xmlrpc_enabled') {
            return null;
        }

        return apply_filters('xmlrpc_enabled', $value);
    }
}
