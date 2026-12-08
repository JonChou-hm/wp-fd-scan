<?php
declare(strict_types=1);
namespace Remotera\Agent\Commands;

/**
 * Beyaz liste ([`03`](../../../docs/architecture/03-agent-protocol.md) §8.1).
 *
 * Kayıtlı olmayan tip için **çalıştırma yolu yoktur**: `get()` bilinmeyen tip için
 * istisna atar ve `CommandRunner` bunu `not_whitelisted` olarak raporlar. "Genel amaçlı
 * çalıştırıcı" (dinamik sınıf adı, `eval`, `call_user_func` ile gelen tip) **yasaktır**.
 *
 * **Bu sınıf yalnız okuma komutlarını kurar (2026-11-20).** WordPress.org dizinine giden
 * izleme sürümünde yönetim komutları (güncelleme, yedek, geri yükleme, sertleştirme,
 * onarım) **pakette hiç yoktur**; onların kaydı `AdminRegistry` içindedir ve panelden
 * kurulan tam ajanda yaşar. Böylece dizin sürümü fiziksel olarak uzaktan yönetim
 * yeteneği taşımaz — "kapalı özellik" değil, "olmayan kod".
 */
final class Registry
{
    /** @var array<string, CommandInterface> */
    private $commands = array();

    /**
     * @param CommandInterface $command
     * @return void
     */
    public function register(CommandInterface $command)
    {
        $this->commands[$command->type()] = $command;
    }

    /**
     * @param string $type
     * @return bool
     */
    public function has($type)
    {
        return isset($this->commands[(string) $type]);
    }

    /**
     * @param string $type
     * @return CommandInterface
     */
    public function get($type)
    {
        if (! $this->has($type)) {
            /*
             * İstisna **önce kurulur, sonra atılır** (2026-11-20): Plugin Check `throw`
             * parametrelerindeki değişkenleri kaçırılmamış çıktı sayıyor. Bu mesaj basılmaz;
             * `CommandRunner` onu `not_whitelisted` sonucuna çevirir. `esc_html()` mesajı
             * bozardı, önceden kurmak bozmaz.
             */
            $exception = new \InvalidArgumentException('Kayıtlı olmayan komut tipi: '.(string) $type);

            throw $exception;
        }

        return $this->commands[(string) $type];
    }

    /**
     * @return list<string>
     */
    public function types()
    {
        return array_keys($this->commands);
    }

    /**
     * **Okuma** komutlarının tamamı: A1'in üçü + `integrity.scan`.
     *
     * `integrity.scan` yalnız dosya özeti okur ve sonucu panele bildirir; mutasyon yapmaz.
     * Bu yüzden dizin sürümünde kalır ([`05`] §3.4).
     *
     * @param \Remotera\Agent\Collectors\CollectorRegistry $collectors
     * @param \Remotera\Agent\Agent\Heartbeat              $heartbeat
     * @param \Remotera\Agent\Agent\ForcedBlocks           $forced
     * @param array<string, mixed>|null                    $site
     * @return self
     */
    public static function withReadOnlyCommands(
        \Remotera\Agent\Collectors\CollectorRegistry $collectors,
        \Remotera\Agent\Agent\Heartbeat $heartbeat,
        \Remotera\Agent\Agent\ForcedBlocks $forced,
        array $site = null
    ) {
        $registry = self::withA1Commands($collectors, $heartbeat, $forced, $site);

        $registry->register(new IntegrityScanCommand($collectors, $heartbeat, $site));

        return $registry;
    }

    /**
     * A1'in **üç** komutu ([`03`] §8.1) — A2 kaydı bunun üzerine kurulur.
     *
     * @param \Remotera\Agent\Collectors\CollectorRegistry $collectors
     * @param \Remotera\Agent\Agent\Heartbeat              $heartbeat
     * @param \Remotera\Agent\Agent\ForcedBlocks           $forced
     * @return self
     */
    public static function withA1Commands(
        \Remotera\Agent\Collectors\CollectorRegistry $collectors,
        \Remotera\Agent\Agent\Heartbeat $heartbeat,
        \Remotera\Agent\Agent\ForcedBlocks $forced,
        array $site = null
    ) {
        $registry = new self();

        $registry->register(new PingCommand());
        $registry->register(new CollectSnapshotCommand($collectors, $heartbeat, $site));
        $registry->register(new CollectBlocksCommand($collectors, $forced));

        return $registry;
    }
}
