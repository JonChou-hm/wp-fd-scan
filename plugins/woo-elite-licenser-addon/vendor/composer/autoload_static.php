<?php



namespace Composer\Autoload;

class ComposerStaticInitbce89875de2de6483073acdc477ef8f1
{
    public static $files = array (
        '0fe737b8e05e8c8b317a2ded67b058fb' => __DIR__ . '/..' . '/appsbd-wp/appsbd-lite/appsbd_lite/v4/core/class-kernel-lite.php',
        '465aec3d76ceaaf2dc6f90c7794948d9' => __DIR__ . '/..' . '/appsbd-wp/appsbd-lite/appsbd_lite/v4/helper/base-helper.php',
        'd5863c35f0b88bacc427b0fa4c22a93b' => __DIR__ . '/../..' . '/elite_woo_addon/core/class-elite-woo-addon.php',
        'f0bbf12c44ff89294b1e2b0ef6bf7f63' => __DIR__ . '/../..' . '/elite_woo_addon/helper/plugin-helper.php',
    );

    public static $prefixLengthsPsr4 = array (
        'E' => 
        array (
            'Elite_Woocom_Lite\\' => 18,
        ),
        'A' => 
        array (
            'Appsbd_Lite\\' => 12,
        ),
    );

    public static $prefixDirsPsr4 = array (
        'Elite_Woocom_Lite\\' => 
        array (
            0 => __DIR__ . '/../..' . '/elite_woo_addon',
        ),
        'Appsbd_Lite\\' => 
        array (
            0 => __DIR__ . '/..' . '/appsbd-wp/appsbd-lite/appsbd_lite',
        ),
    );

    public static $classMap = array (
        'Composer\\InstalledVersions' => __DIR__ . '/..' . '/composer/InstalledVersions.php',
    );

    public static function getInitializer(ClassLoader $loader)
    {
        return \Closure::bind(function () use ($loader) {
            $loader->prefixLengthsPsr4 = ComposerStaticInitbce89875de2de6483073acdc477ef8f1::$prefixLengthsPsr4;
            $loader->prefixDirsPsr4 = ComposerStaticInitbce89875de2de6483073acdc477ef8f1::$prefixDirsPsr4;
            $loader->classMap = ComposerStaticInitbce89875de2de6483073acdc477ef8f1::$classMap;

        }, null, ClassLoader::class);
    }
}
