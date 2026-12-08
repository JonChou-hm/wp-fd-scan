<?php
declare(strict_types=1);
namespace Remotera\Agent\Integrity\Support;

/**
 * `get_option`/`update_option` üzerinden depo.
 *
 * **`autoload` her yazımda açıkça verilir.** `update_option($key, $value)` iki argümanla
 * çağrılsa mevcut `autoload` korunur; kayıt ilk kez `add_option(..., 'yes')` ile
 * yaratılmışsa bu **sessiz** bir performans borcu olurdu. Üçüncü argüman bu yüzden
 * atlanmaz.
 */
final class WpOptionsStore implements OptionsStore
{
    public function get($key)
    {
        if (! function_exists('get_option')) {
            return null;
        }

        $value = get_option((string) $key, null);

        return $value === false ? null : $value;
    }

    public function set($key, $value, $autoload = false)
    {
        if (! function_exists('update_option')) {
            return;
        }

        update_option((string) $key, $value, $autoload ? 'yes' : 'no');
    }

    public function delete($key)
    {
        if (! function_exists('delete_option')) {
            return;
        }

        delete_option((string) $key);
    }
}
