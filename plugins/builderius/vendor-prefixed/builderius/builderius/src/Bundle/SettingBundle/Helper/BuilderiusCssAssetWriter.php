<?php

namespace Builderius\Bundle\SettingBundle\Helper;

/**
 * Writes the generated CSS files for one generation pass, and sweeps whatever that pass
 * did not write.
 *
 * WHAT THIS REPLACES, and the failure it removes.
 *
 * `CssFilesDeletionOnCommitCreationListener` deleted EVERY file in `assets/dev/css` at the
 * top of each `builderius_commit_created` dispatch, trusting the writers to put them back
 * straight afterwards. That holds only while a writer really does follow, and one case
 * where none does is the ordinary save:
 *
 *     rid=237c  DELETER  commit=1078  (directory empty)
 *     rid=237c  WRITER   wrote global.css + 25 entity stylesheets
 *     rid=237c  DELETER  commit=1079  (deletes all 26)
 *     rid=237c  SHUTDOWN files=0
 *
 * A save creates TWO commits, so the event is dispatched twice in one request. On the
 * second dispatch the deleter runs and the request ends before any writer follows, leaving
 * `assets/dev/css` empty — no `global.css`, no entity stylesheets — and nothing regenerates
 * them until something unrelated creates another commit or a checkout fires the dev events.
 * The builder canvas and preview serve no stylesheet in the meantime, with nothing logged.
 *
 * Measured, not inferred: the sequence above is a trace from this dev site.
 *
 * SO NOTHING IS DELETED UP FRONT. A writer records the files it produces; the sweep at the
 * end of the pass removes only the files in a CLAIMED directory that no writer produced.
 * A directory nobody claimed is never touched, which is what makes the two-dispatch case
 * harmless: the second dispatch claims nothing, so it sweeps nothing.
 *
 * This mirrors {@see \BuilderiusPro\Bundle\SettingBundle\Helper\BuilderiusJsAssetWriter},
 * which exists because the JS side had the same bug for the same reason.
 */
class BuilderiusCssAssetWriter
{
    /**
     * The directories this pass is authoritative for, each mapped to the file names
     * written into it.
     *
     * A directory absent from here is never swept. "No writer ran" must not be read as
     * "every file in there is stale" — that reading is the bug this class removes.
     *
     * @var array<string, array<string, true>>
     */
    private array $written = [];

    /**
     * Declare that this pass decides the whole contents of $dir.
     *
     * `??=` rather than `=`: a writer that already ran in this pass has recorded its file
     * names, and discarding them would hand them to the sweep as stale — the same bug from
     * the other side. The pass ends at sweep(), which is where the record is cleared.
     */
    public function claim(string $dir): void
    {
        $this->written[$dir] ??= [];
    }

    /**
     * Write one stylesheet and record it as belonging to this pass.
     *
     * Writing is always an overwrite in place or a create, never a delete-then-create: a
     * front-end request that arrives mid-pass finds either the old file or the new one.
     */
    public function write(string $dir, string $fileName, string $contents): void
    {
        $this->claim($dir);

        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        file_put_contents($dir . '/' . $fileName, $contents);
        @chmod($dir . '/' . $fileName, 0644);

        $this->written[$dir][$fileName] = true;
    }

    /**
     * Remove the files no writer produced, in every claimed directory.
     *
     * Deliberately event-agnostic, so one listener can close a dev pass and a prod pass
     * alike without knowing which it is.
     */
    public function sweep(): void
    {
        foreach ($this->written as $dir => $keep) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach ((array) glob($dir . '/*') as $file) {
                if (!is_file($file)) {
                    continue;
                }
                if (!isset($keep[basename($file)])) {
                    @unlink($file);
                }
            }
        }

        // The sweep ends the pass. Clearing here rather than in claim() is what lets the
        // writers run in any order within one pass, while a second dispatch in the same
        // request still starts from nothing.
        $this->written = [];
    }
}
