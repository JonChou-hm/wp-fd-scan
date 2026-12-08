<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
namespace AIST\Support;

if (!defined('ABSPATH')) { exit; }

/**
 * Execute one guarded runtime operation and preserve its fallback contract.
 *
 * Expected PHP warnings are prevented by the caller through path, stream,
 * encoding or libxml validation. This boundary catches PHP 8 Throwables only;
 * it deliberately does not install a global or temporary error handler.
 */
final class SafeCall
{
    /**
     * @param callable $callback Operation that may throw.
     * @param mixed    $fallback Value returned when the operation throws.
     * @return mixed
     */
    public static function invoke(callable $callback, $fallback = false)
    {
        try {
            return $callback();
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
