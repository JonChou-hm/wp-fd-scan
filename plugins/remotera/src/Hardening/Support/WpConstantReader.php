<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening\Support;

/**
 * `defined()`/`constant()` üzerinden sabit okuyucu.
 *
 * Sabit **tanımsızsa** `has()` `false`, `get()` `null` döner: "tanımlı değil" bir
 * **ölçüm**dür (güvenlik açığı), "ölçülemedi" değildir.
 */
final class WpConstantReader implements ConstantReader
{
    public function has($name)
    {
        return defined((string) $name);
    }

    public function get($name)
    {
        return defined((string) $name) ? constant((string) $name) : null;
    }
}
