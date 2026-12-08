<?php
declare(strict_types=1);

namespace SlopeWidgets;

/**
 * PSR-4 compliant autoloader for the Slope Widgets plugin.
 *
 * This autoloader maps the SlopeWidgets namespace to the includes directory
 * and the SlopeWidgets\Validation namespace to the validation directory.
 */
class Autoloader
{
    public static function register()
    {
        spl_autoload_register([self::class, 'autoload']);
    }

    /**
     * @param string $class The fully-qualified class name.
     */
    private static function autoload(string $class)
    {
        // Define namespace prefixes and their corresponding base directories
        $prefixes = [
            'SlopeWidgets\\Validation\\Rules\\' => SLOPE_WIDGETS_PATH . 'validation/rules/',
            'SlopeWidgets\\Validation\\' => SLOPE_WIDGETS_PATH . 'validation/',
            'SlopeWidgets\\Admin\\' => SLOPE_WIDGETS_PATH . 'includes/admin/',
            'SlopeWidgets\\Enums\\' => SLOPE_WIDGETS_PATH . 'includes/enums/',
            'SlopeWidgets\\Helpers\\' => SLOPE_WIDGETS_PATH . 'includes/helpers/',
            'SlopeWidgets\\Settings\\' => SLOPE_WIDGETS_PATH . 'includes/settings/',
            'SlopeWidgets\\' => SLOPE_WIDGETS_PATH . 'includes/',
        ];

        foreach ($prefixes as $prefix => $baseDir) {
            // Check if the class uses the namespace prefix
            $len = strlen($prefix);
            if (strncmp($prefix, $class, $len) !== 0) {
                continue;
            }

            // Get the relative class name
            $relativeClass = substr($class, $len);

            // Replace namespace separators with directory separators and append .php
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

            // If the file exists, require it
            if (file_exists($file)) {
                require_once $file;
                return;
            }
        }
    }
}
