<?php

namespace Resplease\Core\Web\Middleware;

use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\Database\Migrator;

class CheckInstall
{
    public $migrator = Migrator::class;

    public function __invoke(Request $request, callable $next)
    {
        $isInstalled = $this->migrator->isInstalled();
        $checkImport = $isInstalled ? false : true;

        $this->migrator->up();

        if ($checkImport) {
            // if (!$this->importVersion3->errors()) {
                // $this->importVersion3->run();
            // }
        }

        return $next($request);
    }
}
