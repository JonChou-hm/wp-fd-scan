<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening\Support;

/**
 * `wp-config.php` sabitlerini okur (A4 spec §5.3).
 *
 * Arayüz olmasının sebebi test edilebilirlik değil **yalnız** odur: sabitleri tanımlamak
 * süreç düzeyinde bir yan etkidir (`define()` geri alınamaz) ve testler birbirini
 * kirletirdi. Okuyucu enjekte edilince her senaryo kendi sahtesiyle ölçülür.
 */
interface ConstantReader
{
    /**
     * @param string $name
     * @return bool
     */
    public function has($name);

    /**
     * @param string $name
     * @return mixed Tanımsızsa `null`.
     */
    public function get($name);
}
