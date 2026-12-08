<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening\Checks;

use Remotera\Agent\Hardening\HardeningCheck;
use Remotera\Agent\Hardening\Support\ConstantReader;
use Remotera\Agent\Hardening\Support\WpConstantReader;

/**
 * `wp_debug` — `WP_DEBUG` kapalı **veya** `WP_DEBUG_DISPLAY` kapalı (A4 spec §5.3).
 *
 * Ölçülen şey **sorunun varlığıdır** (`value`), beklenti `false`tur: hata ayıklama
 * **görünürken** (`WP_DEBUG` açık **ve** gösterim açık) canlı site, ziyaretçiye dosya
 * yolu, sorgu ve yapılandırma ayrıntısı sızdırır.
 *
 * `WP_DEBUG` açık ama gösterim kapalıysa sızıntı **yoktur** → kontrol **geçer**: ikisini
 * birden istemek, günlüğe yazan siteleri haksız yere "başarısız" gösterirdi.
 */
final class WpDebugCheck implements HardeningCheck
{
    /** @var ConstantReader */
    private $constants;

    /**
     * @param ConstantReader|null $constants
     */
    public function __construct(ConstantReader $constants = null)
    {
        $this->constants = $constants === null ? new WpConstantReader() : $constants;
    }

    public function key()
    {
        return 'wp_debug';
    }

    public function expected()
    {
        return false;
    }

    public function run()
    {
        $debug = $this->constants->get('WP_DEBUG') === true;
        $display = $this->constants->get('WP_DEBUG_DISPLAY');

        // `WP_DEBUG_DISPLAY` tanımlı değilse WordPress varsayılanı **açık**tır.
        $displayOn = $display === null ? true : $display === true;

        return $debug && $displayOn;
    }
}
