<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Basic;

use Dev4Press\v56\Core\Plugins\Information as BaseInformation;
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
final class Information extends BaseInformation {
    public string $code = 'breadcrumbspress';

    public string $version = '5.0';

    public int $build = 5000;

    public string $edition = 'free';

    public string $status = 'stable';

    public string $updated = '2026.11.11';

    public string $released = '2021.04.14';

    public string $php = '8.1';

    public function __construct() {
        parent::__construct();
    }

}
