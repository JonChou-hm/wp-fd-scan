<?php

namespace Resplease\Core\Rest;

use Plainwork\Http\Router;

class Routes
{
    public function __invoke(Router $r)
    {
        $r->middleware('api/event*', Middleware\CheckApiToken::class, 20);

        $r->get('api/event', [Controller\EventApiController::class, 'get']);
        $r->post('api/event', [Controller\EventApiController::class, 'post']);
        $r->get('api/event/{id}', [Controller\EventApiController::class, 'getById']);
        $r->delete('api/event/{id}', [Controller\EventApiController::class, 'deleteById']);
    }
}
