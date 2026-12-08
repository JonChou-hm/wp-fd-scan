<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use WPBitsBlockStudio\Vendor\Twig\Environment;
use WPBitsBlockStudio\Vendor\Twig\Extension\CoreExtension;
use WPBitsBlockStudio\Vendor\Twig\Extension\SandboxExtension;
use WPBitsBlockStudio\Vendor\Twig\Source;
use WPBitsBlockStudio\Vendor\Twig\Template;

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_cycle($values, $position)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::cycle($values, $position);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_random(Environment $env, $values = null, $max = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::random($env->getCharset(), $values, $max);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_date_format_filter(Environment $env, $date, $format = null, $timezone = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return $env->getExtension(CoreExtension::class)->formatDate($date, $format, $timezone);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_date_modify_filter(Environment $env, $date, $modifier)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return $env->getExtension(CoreExtension::class)->modifyDate($date, $modifier);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_sprintf($format, ...$values)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::sprintf($format, ...$values);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_date_converter(Environment $env, $date = null, $timezone = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return $env->getExtension(CoreExtension::class)->convertDate($date, $timezone);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_replace_filter($str, $from)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::replace($str, $from);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_round($value, $precision = 0, $method = 'common')
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::round($value, $precision, $method);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_number_format_filter(Environment $env, $number, $decimal = null, $decimalPoint = null, $thousandSep = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return $env->getExtension(CoreExtension::class)->formatNumber($number, $decimal, $decimalPoint, $thousandSep);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_urlencode_filter($url)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::urlencode($url);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_merge(...$arrays)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::merge(...$arrays);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_slice(Environment $env, $item, $start, $length = null, $preserveKeys = false)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::slice($env->getCharset(), $item, $start, $length, $preserveKeys);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_first(Environment $env, $item)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::first($env->getCharset(), $item);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_last(Environment $env, $item)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::last($env->getCharset(), $item);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_join_filter($value, $glue = '', $and = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::join($value, $glue, $and);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_split_filter(Environment $env, $value, $delimiter, $limit = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::split($env->getCharset(), $value, $delimiter, $limit);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_get_array_keys_filter($array)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::keys($array);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_reverse_filter(Environment $env, $item, $preserveKeys = false)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::reverse($env->getCharset(), $item, $preserveKeys);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_sort_filter(Environment $env, $array, $arrow = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::sort($env, wpbs_vendortwig_resolve_is_sandboxed($env), $array, $arrow);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_matches(string $regexp, ?string $str)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::matches($regexp, $str);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_trim_filter($string, $characterMask = null, $side = 'both')
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::trim($string, $characterMask, $side);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_nl2br($string)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::nl2br($string);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_spaceless($content)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::spaceless($content);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_convert_encoding($string, $to, $from)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::convertEncoding($string, $to, $from);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_length_filter(Environment $env, $thing)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::length($env->getCharset(), $thing);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_upper_filter(Environment $env, $string)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::upper($env->getCharset(), $string);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_lower_filter(Environment $env, $string)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::lower($env->getCharset(), $string);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_striptags($string, $allowable_tags = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::striptags($string, $allowable_tags);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_title_string_filter(Environment $env, $string)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::titleCase($env->getCharset(), $string);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_capitalize_string_filter(Environment $env, $string)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::capitalize($env->getCharset(), $string);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_test_empty($value)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::testEmpty($value);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_test_iterable($value)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return is_iterable($value);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_include(Environment $env, $context, $template, $variables = [], $withContext = true, $ignoreMissing = false, $sandboxed = false)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::include($env, $context, $template, $variables, $withContext, $ignoreMissing, $sandboxed);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_source(Environment $env, $name, $ignoreMissing = false)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::source($env, $name, $ignoreMissing);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_constant($constant, $object = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::constant($constant, $object);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_constant_is_defined($constant, $object = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::constant($constant, $object, true);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_batch($items, $size, $fill = null, $preserveKeys = true)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::batch($items, $size, $fill, $preserveKeys);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_column(Environment $env, $array, $name, $index = null): array
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::column($env, wpbs_vendortwig_resolve_is_sandboxed($env), $array, $name, $index);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_filter(Environment $env, $array, $arrow)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::filter($env, wpbs_vendortwig_resolve_is_sandboxed($env), $array, $arrow);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_map(Environment $env, $array, $arrow)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::map($env, wpbs_vendortwig_resolve_is_sandboxed($env), $array, $arrow);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_reduce(Environment $env, $array, $arrow, $initial = null)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::reduce($env, wpbs_vendortwig_resolve_is_sandboxed($env), $array, $arrow, $initial);
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_some(Environment $env, $array, $arrow)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::arraySome($env, $array, $arrow, wpbs_vendortwig_resolve_is_sandboxed($env));
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_array_every(Environment $env, $array, $arrow)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    return CoreExtension::arrayEvery($env, $array, $arrow, wpbs_vendortwig_resolve_is_sandboxed($env));
}

/**
 * @internal
 *
 * @deprecated since Twig 3.9
 */
function wpbs_vendortwig_check_arrow_in_sandbox(Environment $env, $arrow, $thing, $type)
{
    wpbs_vendortrigger_deprecation('twig/twig', '3.9', 'Using the internal "%s" function is deprecated.', __FUNCTION__);

    CoreExtension::checkArrow(wpbs_vendortwig_resolve_is_sandboxed($env), $arrow, $thing, $type);
}

/**
 * Recovers the calling Template's Source by walking the PHP backtrace.
 *
 * @internal
 */
function wpbs_vendortwig_resolve_caller_source(): ?Source
{
    foreach (debug_backtrace(\DEBUG_BACKTRACE_PROVIDE_OBJECT | \DEBUG_BACKTRACE_IGNORE_ARGS) as $trace) {
        if (isset($trace['object']) && $trace['object'] instanceof Template) {
            return $trace['object']->getSourceContext();
        }
    }

    return null;
}

/**
 * @internal
 */
function wpbs_vendortwig_resolve_is_sandboxed(Environment $env): bool
{
    if (!$env->hasExtension(SandboxExtension::class)) {
        return false;
    }

    return $env->getExtension(SandboxExtension::class)->isSandboxed(wpbs_vendortwig_resolve_caller_source());
}
