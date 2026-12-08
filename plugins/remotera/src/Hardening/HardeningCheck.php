<?php
declare(strict_types=1);
namespace Remotera\Agent\Hardening;

/**
 * Tek bir hardening kontrolü ([`04`] §5; A4 spec §5.3).
 *
 * `run()` **ölçer**; karar (`pass`) toplayıcıda verilir ve `expected` ile karşılaştırılır.
 * Ayrım bilinçlidir: kontrol "durum ne" sorusunu yanıtlar, "bu iyi mi" sorusunu
 * **katalog** söyler. Beklentiyi kontrolün içine gömmek, iki kod tabanı arasındaki
 * karşılaştırmayı (`expected` alanı) imkânsız kılardı.
 *
 * Dönüş `bool|int|string|null`dur: `null` **ölçülemedi** demektir ve toplayıcı onu
 * `missing[]`e yazar — "geçti" **varsayılmaz** ([`03`] §6.1).
 */
interface HardeningCheck
{
    /**
     * Katalog anahtarı — panel `HardeningRuleCatalog` ile **birebir** aynı olmalıdır.
     *
     * @return string
     */
    public function key();

    /**
     * Beklenen değer. `pass`, ölçülen değerin buna **eşit** olmasıdır.
     *
     * @return bool|int|string|null
     */
    public function expected();

    /**
     * @return bool|int|string|null
     */
    public function run();
}
