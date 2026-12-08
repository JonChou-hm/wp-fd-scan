<?php

namespace Builderius\Bundle\SettingBundle\EventListener;

use Builderius\Bundle\SettingBundle\Helper\BuilderiusCssAssetWriter;

/**
 * Closes a CSS generation pass by deleting the files it did not write.
 *
 * Tagged at a priority far below every CSS writer on each generation event, because the
 * dispatcher calls the HIGHEST priority first: a sweep that ran before a writer would
 * delete that writer's output. CssAssetsSweepPriorityTest asserts the ordering, so a writer
 * added later with a priority of its own cannot quietly get it wrong.
 *
 * -999 and not -1000: the JS sweep holds -1000 and
 * ProdJsAssetsSurviveComponentWritesTest requires it to be strictly last on these events.
 * The two sweeps touch different files, so their order relative to each other is free.
 *
 * @see BuilderiusCssAssetWriter for the delete-first behaviour this replaces, and the
 *      two-dispatch save that left `assets/dev/css` empty.
 */
class CssAssetsSweepListener
{
    public function __construct(private BuilderiusCssAssetWriter $writer)
    {
    }

    public function sweep(): void
    {
        $this->writer->sweep();
    }
}
