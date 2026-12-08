<?php

namespace Plainwork\Rest;

use Plainwork\Core\App;
use Plainwork\Ui\Ui;

class Boot
{
    public function __construct(App $app)
    {
        $app->onConstruct(Ui::class, function ($ui) {
            $ui->renderer(namespace\Ui\Component\OpenApiInfoComponent::class, namespace\Ui\Renderer\OpenApiInfoRenderer::class);
        });
    }
}
