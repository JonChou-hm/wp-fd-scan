<?php

namespace SoftminalCache\App\Rewriter;

use SoftminalCache\App\Rewriter\Html\Document;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * One optimisation step over the parsed page. Passes never call each other;
 * the rewriter runs them in phase order on the same Document.
 */
interface Pass
{
    /** Stable name, used when a pass fails and is skipped. */
    public function id(): string;

    /** One of the HtmlRewriter::PHASE_* constants; passes in the same phase run in registration order. */
    public function phase(): int;

    public function process(Document $document, Context $context): void;
}
