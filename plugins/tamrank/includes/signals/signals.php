<?php
/**
 * Tam Rank™ — Kansen & Signalen bootstrap.
 *
 * One require, one init, one switch. The section is a self-contained module:
 * turn tam_rank_signals_enabled() off and the dashboard renders exactly what it
 * rendered before it existed — no table read, no stylesheet, no markup. That is
 * deliberate. This ships on a branch that may or may not make its release
 * train, and leaving it out has to be a merge that does not happen rather than
 * an operation.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-tamrank-signal-store.php';
require_once __DIR__ . '/class-tamrank-signal-card.php';
require_once __DIR__ . '/class-tamrank-signal-registry.php';
require_once __DIR__ . '/class-tamrank-signal-detector-404.php';
require_once __DIR__ . '/class-tamrank-signals-section.php';

/**
 * Is the Kansen & Signalen section switched on?
 *
 * The constant is the build-time kill switch (define it false in wp-config to
 * take the whole section out); the filter is the runtime one.
 *
 * @since 1.3.10
 * @return bool
 */
function tam_rank_signals_enabled()
{
    if (defined('TAM_RANK_SIGNALS_DISABLED') && TAM_RANK_SIGNALS_DISABLED) {
        return false;
    }

    /**
     * Switch the Kansen & Signalen section off entirely.
     *
     * @since 1.3.10
     * @param bool $enabled Whether the section runs.
     */
    return (bool) apply_filters('tamrank_signals_enabled', true);
}

/**
 * Wire the module. Called once from the plugin bootstrap.
 *
 * @since 1.3.10
 * @return void
 */
function tam_rank_signals_init()
{
    if (!tam_rank_signals_enabled()) {
        return;
    }

    TamRank_Signal_Store::maybe_install();
    TamRank_Signal_Registry::init();
    TamRank_Signals_Section::init();
}
