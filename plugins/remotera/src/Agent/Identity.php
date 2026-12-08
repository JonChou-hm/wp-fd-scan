<?php
declare(strict_types=1);
namespace Remotera\Agent\Agent;

use Remotera\Agent\Agent\Support\Environment;

/**
 * Kimlik — ajanın panelde bıraktığı imza ([`03`](../../../docs/architecture/03-agent-protocol.md) §2.1).
 *
 * Panel bu alanları `sites` satırının tazelik ve platform kolonlarına yazar; **eksik alan
 * uydurulmaz**: WordPress okuması başarısızsa değer `null` kalır ve panel onu "bilinmiyor"
 * sayar ([`04`] §7).
 *
 * **Neden ayrı sınıf:** aynı değerler `/connect`, `/heartbeat` ve `/snapshot` zarflarında
 * da geçer; üç yerde `get_bloginfo('version')` çağırmak, birinde `null` kontrolünü
 * unutmaya ve panele **boş string** göndermeye yol açardı.
 */
final class Identity
{
    /**
     * @var Environment
     */
    private $environment;

    public function __construct(Environment $environment)
    {
        $this->environment = $environment;
    }

    /**
     * `03` §2.1'in istediği alanlar — anahtar adları **kanoniktir**, çevrilmez.
     *
     * @return array<string, mixed>
     */
    public function toArray()
    {
        return array(
            'wp_version' => $this->environment->wpVersion(),
            'php_version' => $this->environment->phpVersion(),
            'is_multisite' => $this->environment->isMultisite(),
            'locale' => $this->environment->locale(),
            'timezone' => $this->environment->timezone(),
            'site_url' => $this->environment->siteUrl(),
            'home_url' => $this->environment->homeUrl(),
            'platform' => $this->environment->platform(),
            'agent_version' => defined('REMOTERA_WP_VERSION') ? REMOTERA_WP_VERSION : null,
        );
    }
}
