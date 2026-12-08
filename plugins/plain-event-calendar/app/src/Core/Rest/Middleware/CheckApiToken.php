<?php

namespace Resplease\Core\Rest\Middleware;

use Plainwork\Http\Request;
use Plainwork\Http\Response;
use Resplease\Core\Model\Rest\TokenManager;

class CheckApiToken
{
    public $tokenManager = TokenManager::class;

    public function __invoke(Request $request, callable $next)
    {
        if ($request->isGet()) {
            return $next($request);
        }

        $headerName = 'X-WP-PlainEventCalendar-Token';
        $token = $request->getHeader($headerName);

        if (null === $token) {
            $err = ['error' => 'auth token required for this operation'];
            sleep(1);

            return (new Response(401))->withBody($err);
        }

        $checkWithToken = $this->tokenManager->get();
        if ($checkWithToken !== $token) {
            $err = ['error' => 'auth token invalid'];
            sleep(1);

            return (new Response(403))->withBody($err);
        }

        return $next($request);
    }
}
