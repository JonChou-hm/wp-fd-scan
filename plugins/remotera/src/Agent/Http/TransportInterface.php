<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Http;

/**
 * Taşıma katmanı ([`03`] §14: "HTTP istemcisi enjekte edilir").
 *
 * Testler gerçek ağ isteği **atmaz**: sahte taşıma, sınıflandırmanın (`429`, `413`, `5xx`,
 * ağ hatası) tamamını ölçmeyi mümkün kılar. Sözleşme `Throwable` atmaz: ağ hatası
 * `Response` içinde `status_code = 0` ile temsil edilir — böylece çağıran her yolda **tek**
 * bir sınıflandırma noktası kullanır.
 */
interface TransportInterface
{
    /**
     * @param Request $request
     * @return Response `status_code = 0` → ağ hatası
     */
    public function send(Request $request);
}
