<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening;

use Remotera\Agent\Hardening\Checks\FileEditCheck;
use Remotera\Agent\Hardening\Checks\WpDebugCheck;
use Remotera\Agent\Hardening\Checks\XmlrpcCheck;

/**
 * Kod tanımlı hardening **kontrol kayıt defteri** (A4 spec §5.3; [`04`] §5).
 *
 * ## Sıra **sabittir** ve sözleşmedir
 *
 * `KEYS` kanonik sıradır (panel `HardeningRuleCatalog` sırasıyla aynı) ve toplayıcı
 * kontrolleri **bu sırayla** yürütür. Sıra `payload_hash`e girer ([`03`] §7.4 kural 10):
 * aynı ölçümler farklı sırayla üretilirse panel "blok değişti" sanır ve gereksiz
 * işlem yapar — ya da daha kötüsü, değişimi **kaçırır**.
 *
 * ## Anahtar kümesi panel ile **birebir** olmalıdır
 *
 * `tests/Contract/HardeningKeyParityTest.php` (panel) ile `HardeningCollectorTest`
 * (ajan) iki tarafı karşılaştırır. Bir tarafa kural eklemek, diğerini **kırmızı** yapar:
 * aksi hâlde panel, ajanın hiç üretmediği bir kuralı bekler (ya da tersi) ve kullanıcı
 * sessizce eksik bir sertleştirme raporu görür.
 */
final class CheckRegistry
{
    /**
     * Kanonik anahtar sırası — panel `HardeningRuleCatalog::keys()` ile **aynı** olmalıdır.
     *
     * @var list<string>
     */
    const KEYS = array('file_edit', 'wp_debug', 'xmlrpc');

    /** @var array<string, HardeningCheck> */
    private $checks = array();

    /**
     * @param list<HardeningCheck>|null $checks Verilmezse kanonik üçlü kurulur.
     */
    public function __construct(array $checks = null)
    {
        $checks = $checks === null
            ? array(new FileEditCheck(), new WpDebugCheck(), new XmlrpcCheck())
            : $checks;

        foreach ($checks as $check) {
            $this->checks[$check->key()] = $check;
        }
    }

    /**
     * Kayıtlı anahtarlar — **kayıt sırasıyla** (katalog sırası).
     *
     * @return list<string>
     */
    public function keys()
    {
        return array_keys($this->checks);
    }

    /**
     * @param string $key
     * @return bool
     */
    public function has($key)
    {
        return isset($this->checks[(string) $key]);
    }

    /**
     * @param string $key
     * @return HardeningCheck|null
     */
    public function check($key)
    {
        return isset($this->checks[(string) $key]) ? $this->checks[(string) $key] : null;
    }

    /**
     * Kontrolü çalıştırır. **İstisna yakalanmaz**: hata izolasyonu toplayıcının işidir
     * (hangi kontrolün düştüğünü bilen yer orasıdır) ve burada yutmak, "ölçülemedi"
     * bilgisini "sessizce başarısız"a çevirirdi.
     *
     * @param string $key
     * @return bool|int|string|null
     */
    public function run($key)
    {
        $check = $this->check($key);

        if ($check === null) {
            return null;
        }

        return $check->run();
    }

    /**
     * @param string $key
     * @return bool|int|string|null
     */
    public function expected($key)
    {
        $check = $this->check($key);

        return $check === null ? null : $check->expected();
    }
}
