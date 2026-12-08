<?php
declare(strict_types=1);
namespace Remotera\Agent\Commands;

/**
 * Beyaz listedeki bir komut ([`03`](../../../docs/architecture/03-agent-protocol.md) §8.1).
 *
 * **"Genel amaçlı çalıştırıcı" yasaktır** ([`AGENTS.md`]): her komut kendi sınıfıdır,
 * kendi parametre şemasını bildirir ve kendi işini yapar. Kayıtlı olmayan bir tip için
 * **çalıştırma yolu yoktur**.
 *
 * `schema()` makine tarafından okunabilir bir harita döner:
 *   `['block' => ['type' => 'string', 'required' => true], 'force' => ['type' => 'bool', 'required' => false]]`
 *
 * Şema **parametre denetiminin tek kaynağıdır**: komutun içine dağıtılmış `isset`
 * kontrolleri, bir alanın bir yolda denetlenip diğerinde unutulmasına yol açardı.
 */
interface CommandInterface
{
    /**
     * Kanonik komut tipi (`collect.snapshot`).
     *
     * @return string
     */
    public function type();

    /**
     * @return array<string, array{type: string, required: bool, max?: int, values?: list<string>}>
     */
    public function schema();

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $context
     * @return array<string, mixed> `result` alanı
     */
    public function execute(array $params, array $context);
}
