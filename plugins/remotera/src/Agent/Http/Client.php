<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent\Http;

/**
 * İnce HTTP istemcisi: **gönderir, sınıflandırır, log'lar** ([`03`] §9.2; [`05`] §9).
 *
 * **Saat kayması düzeltilmez, log'lanır.** Panel `meta.server_time` gönderir; ajan aradaki
 * farkı kaydeder ama **kendi saatini değiştirmez** ([`05`] §9: "panel kendi saatini otorite
 * kabul eder"). Saati düzeltmek, `collected_at`/`next_attempt_at` hesaplarını sessizce
 * kaydırır ve iki tarafın tazelik kararını çeliştirirdi.
 *
 * `send()` **istisna atmaz**: ağ hatası `status_code = 0` ile temsil edilir ve çağıran
 * yalnız `RetryPolicy`ye bakar. Böylece "hangi hata sınıfı" kararı tek yerde verilir.
 */
final class Client
{
    /** @var TransportInterface */
    private $transport;

    /** @var callable|null */
    private $logger;

    /**
     * @param TransportInterface $transport
     * @param callable|null      $logger `function (string $message, array $context): void`
     */
    public function __construct(TransportInterface $transport, $logger = null)
    {
        $this->transport = $transport;
        $this->logger = $logger;
    }

    /**
     * @param Request $request
     * @return Response
     */
    public function send(Request $request)
    {
        $response = $this->transport->send($request);

        $this->logServerTimeSkew($response);

        return $response;
    }

    /**
     * @param Request $request
     * @return Response
     */
    public function post($path, array $body = array(), array $headers = array())
    {
        return $this->send(new Request('POST', $path, $body, $headers));
    }

    /**
     * Sunucu saati ile yerel saat farkını **log'lar** ([`05`] §9).
     *
     * Fark eşiği yoktur: küçük farklar da kaydedilir, çünkü teşhis "ne kadar kaymış"
     * sorusuna bakarak yapılır. Kayma **düzeltilmez**.
     *
     * @param Response $response
     * @return void
     */
    private function logServerTimeSkew(Response $response)
    {
        if (! is_callable($this->logger)) {
            return;
        }

        $serverTime = $response->serverTime();

        if ($serverTime === null) {
            return;
        }

        $timestamp = strtotime($serverTime);

        if ($timestamp === false) {
            return;
        }

        call_user_func($this->logger, 'Sunucu saati ile yerel saat farki', array(
            'skew_seconds' => $timestamp - time(),
            'server_time' => $serverTime,
            'local_time' => gmdate('Y-m-d\TH:i:s\Z'),
            // Saat **düzeltilmedi**: karar panelin saatine göre verilir.
            'action' => 'logged_only',
        ));
    }
}
