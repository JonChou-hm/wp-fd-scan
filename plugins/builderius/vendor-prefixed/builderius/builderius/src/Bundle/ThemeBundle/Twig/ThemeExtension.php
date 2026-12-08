<?php

namespace Builderius\Bundle\ThemeBundle\Twig;

use Builderius\Bundle\BuilderBundle\Helper\BuilderiusBuilderThemeHelper;
use Builderius\Bundle\BuilderBundle\Helper\BuilderiusCssSpellingHelper;
use Builderius\Twig\Extension\AbstractExtension;
use Builderius\Twig\TwigFunction;

class ThemeExtension extends AbstractExtension
{
    const NAME = 'builderius_theme';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'builderius_wp_function',
                [$this, 'wpFunction']
            ),
            new TwigFunction(
                'builderius_builder_theme',
                [BuilderiusBuilderThemeHelper::class, 'get']
            ),
            new TwigFunction(
                'builderius_css_spelling',
                [BuilderiusCssSpellingHelper::class, 'get']
            )
        ];
    }

    /**
     * @throws \Exception
     */
    public function wpFunction(string $functionName, ?array $arguments = null): mixed
    {
        if (!defined('BUILDERIUS_DEVELOPMENT_MODE') || !BUILDERIUS_DEVELOPMENT_MODE) {
            error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
        }

        if (!function_exists($functionName)) {
            throw new \InvalidArgumentException(sprintf('The function "%s" does not exist.', $functionName));
        }

        return $arguments !== null
            ? @call_user_func_array($functionName, $arguments)
            : @call_user_func($functionName);
    }
}