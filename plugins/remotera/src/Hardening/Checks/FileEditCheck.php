<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening\Checks;

use Remotera\Agent\Hardening\HardeningCheck;
use Remotera\Agent\Hardening\Support\ConstantReader;
use Remotera\Agent\Hardening\Support\WpConstantReader;

/**
 * `file_edit` — `DISALLOW_FILE_EDIT` tanımlı **ve** `true` (A4 spec §5.3).
 *
 * Panelden dosya düzenlemeyi kapatmak, çalınan bir yönetici oturumunun `functions.php`
 * üzerinden **kalıcı** kod çalıştırmasını engeller; bu yüzden yüksek seviyeli bir bulgudur.
 *
 * Sabit **tanımlı değilse** `value = false`tur: bu bir ölçümdür (eksik sertleştirme), "bilinmiyor"
 * değil. Yalnız okuyucunun kendisi ölçemezse `null` döner.
 */
final class FileEditCheck implements HardeningCheck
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
        return 'file_edit';
    }

    public function expected()
    {
        return true;
    }

    public function run()
    {
        return $this->constants->has('DISALLOW_FILE_EDIT')
            && $this->constants->get('DISALLOW_FILE_EDIT') === true;
    }
}
