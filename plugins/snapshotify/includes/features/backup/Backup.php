<?php

namespace DaftPlug\Snapshotify\Features;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
require_once __DIR__ . '/classes/Storage.php';
require_once __DIR__ . '/classes/Archive.php';
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/Scanner.php';
require_once __DIR__ . '/classes/Backuper.php';
require_once __DIR__ . '/classes/Verifier.php';
require_once __DIR__ . '/classes/Builder.php';
require_once __DIR__ . '/classes/Uploader.php';
class Backup {
    public function __construct() {
        new Backup\Backuper();
    }

}
