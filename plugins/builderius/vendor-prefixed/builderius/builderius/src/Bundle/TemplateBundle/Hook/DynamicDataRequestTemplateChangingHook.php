<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Bundle\TemplateBundle\Provider\Content\Template\BuilderiusTemplateContentProviderInterface;
use Builderius\Bundle\TemplateBundle\Provider\DataVar\DataVarValueGeneratorInterface;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class DynamicDataRequestTemplateChangingHook extends AbstractFilter
{
    /**
     * @var BuilderiusTemplateContentProviderInterface
     */
    private $datavarsContentProvider;

    /**
     * @var DataVarValueGeneratorInterface
     */
    private $dataVarValueGenerator;

    /**
     * @param BuilderiusTemplateContentProviderInterface $datavarsContentProvider
     * @return $this
     */
    public function setDatavarsContentProvider(BuilderiusTemplateContentProviderInterface $datavarsContentProvider)
    {
        $this->datavarsContentProvider = $datavarsContentProvider;
        return $this;
    }

    /**
     * @param DataVarValueGeneratorInterface $dataVarValueGenerator
     * @return $this
     */
    public function setDataVarValueGenerator(DataVarValueGeneratorInterface $dataVarValueGenerator)
    {
        $this->dataVarValueGenerator = $dataVarValueGenerator;

        return $this;
    }

    /**
     * Header the builder sends instead of the legacy query flag.
     *
     * The flag used to live in the query string as ?builderius_data_request=true,
     * but web application firewalls (Hostinger's edge among them) reject any
     * request carrying it — GET and POST alike, empty body included — so the
     * request never reached WordPress and the builder saw a bare 403. A header
     * keeps the flag out of the URL, which those rules inspect.
     */
    const REQUEST_HEADER = 'HTTP_X_BUILDERIUS_DATA_REQUEST';

    /**
     * Whether this request is asking for dynamic data. The query flag is still
     * honoured so builder bundles older than the header survive an update in
     * either order.
     */
    private function isDataRequest(): bool
    {
        return isset($_GET['builderius_data_request']) || !empty($_SERVER[self::REQUEST_HEADER]);
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        if ($this->isDataRequest() && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['CONTENT_TYPE']) && $_SERVER['CONTENT_TYPE'] === 'application/json') {
            $user = apply_filters('builderius_get_current_user', wp_get_current_user());
            $post = json_decode(file_get_contents('php://input'), true);
            if(user_can($user, 'builderius-development') && isset($post['dataVars'])) {
                header('Content-Type: application/json');

                // Everything from here on is driven by a request body. The
                // dataVars setting validates what it is given and throws when it
                // does not pass - two variables sharing a name is enough - and an
                // uncaught throw here is a WordPress critical-error page with no
                // usable body, where the builder was expecting JSON. Say what
                // went wrong instead.
                try {
                    $config = $this->datavarsContentProvider->getContent(
                        'html',
                        [
                            'template' => [
                                'technology' => 'html',
                                'settings' => [
                                    ['name' => 'dataVars', 'value' => $post['dataVars']]
                                ]
                            ]
                        ]
                    );
                    $tmpConf = [];
                    foreach ($config as $configItem) {
                        $tmpConf[$configItem['name']] = $configItem;
                    }
                    $data = [];
                    foreach ($tmpConf as $item) {
                        $data = $this->dataVarValueGenerator->generateValue($item['name'], $tmpConf, $data);
                    }
                    echo json_encode($data);
                } catch (\Throwable $e) {
                    error_log(sprintf(
                        '[Builderius] dynamic data request failed: %s in %s:%d',
                        $e->getMessage(),
                        $e->getFile(),
                        $e->getLine()
                    ));
                    // The body is the reliable signal: this runs inside
                    // template_include, and the status set here does not always
                    // survive to the client on every stack.
                    if (!headers_sent()) {
                        http_response_code(500);
                    }
                    echo json_encode(['error' => $e->getMessage()]);
                }
                die();
            }
        }

        return $args[0];
    }
}