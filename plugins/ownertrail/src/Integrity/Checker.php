<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Checks one component's files: WordPress core, one plugin or one theme.
 *
 * With an official list (wordpress.org's fingerprints) a file that differs
 * is changed, an official file that is gone is missing, and an executable
 * file that the release does not contain is added. Without one (premium and
 * custom plugins, themes) the first sight of a version is recorded as a
 * baseline and later passes compare with it. Files are only hashed, never
 * included or executed. An open area takes every difference as its new
 * baseline instead of reporting it.
 */
final class Checker
{
    const EXECUTABLE = array('php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'js');
    const MAX_FILES = 20000;

    /** @var FileRepositoryInterface */
    private $files;

    public function __construct(FileRepositoryInterface $files)
    {
        $this->files = $files;
    }

    /** Server configuration a change could use to redirect or run code. */
    const SENSITIVE = array('.htaccess', '.user.ini');

    public static function executable(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXECUTABLE, true);
    }

    /**
     * Only code is compared. wordpress.org rewrites readmes, and a changed
     * image, stylesheet or translation cannot run or redirect anything.
     */
    public static function code(string $path): bool
    {
        return self::executable($path) || in_array(strtolower(basename($path)), self::SENSITIVE, true);
    }

    /** A file whose modified time is this much older than its change time was back-dated. */
    const BACKDATE_GAP = 2592000; // 30 days

    /**
     * @param array|null $official path => array{md5: string, sha256?: string}
     *                             (wordpress.org's checksums, or a manifest from a vendor or theme zip)
     * @param array $options dirs: the only top-level folders to walk. addedAtRoot: whether a
     *   file at the root can be unexpected. rootAllow: root names that never are. allFiles:
     *   every file counts, whatever its extension (WordPress core). sniff: read files nothing
     *   vouches for, for the shapes malware takes. installedAt: when WordPress was installed,
     *   for back-dated files. rehash: read every file again. quick: Pro's 15-minute pass.
     *   files: a single-file plugin's own file names.
     *   deadline + clock: stop by this time (the clock's seconds) and return a 'resume' state
     *   instead of a finished result. resume: that state, to go on from where the last slice
     *   stopped. Without a deadline the check runs to its end, as it always did.
     *
     * @return array{changed: string[], added: string[], missing: string[], baselined: int, baselined_files: string[], hashes: array<string, string>, truncated: bool, suspicious: array<string, array<string, int[]>>, backdated: array<string, string[]>, first_seen: array<string, int>, resume?: array}
     */
    public function check(string $component, string $root, ?array $official, string $version, bool $open, int $now, array $options = array()): array
    {
        $result = array('changed' => array(), 'added' => array(), 'missing' => array(), 'baselined' => 0, 'baselined_files' => array(), 'hashes' => array(), 'truncated' => false, 'suspicious' => array(), 'backdated' => array(), 'first_seen' => array(), 'devfiles' => array(), 'shield' => array(), 'reversioned' => array(), 'version_from' => '', 'verified_before' => false);
        // A large plugin is checked in slices, files in name order, each
        // slice going on after the last name the one before finished. A name
        // is a safer place to resume than a count: a file added or removed
        // between slices cannot shift the rest and make one be skipped.
        $resume = isset($options['resume']) && is_array($options['resume']) ? $options['resume'] : null;
        $deadline = isset($options['deadline'], $options['clock']) && is_callable($options['clock']) ? (float) $options['deadline'] : null;
        $clock = $deadline !== null ? $options['clock'] : null;
        if ($resume !== null && isset($resume['result']) && is_array($resume['result'])) {
            $result = $resume['result'] + $result;
        }
        // Sizes and times decide what is read again, so they must be fresh: a
        // file restored or rewritten earlier in this request would otherwise
        // show PHP's cached size and be skipped.
        clearstatcache();
        if (isset($options['files']) && is_array($options['files'])) {
            // A single-file plugin shares its folder with other plugins: check only its own file.
            $disk = array();
            foreach ($options['files'] as $name) {
                $absolute = PathGuard::resolve($root, (string) $name);
                if ($absolute !== null) {
                    $disk[(string) $name] = $absolute;
                }
            }
        } else {
            $odd = array();
            $truncated = false;
            $disk = $this->walk($root, isset($options['dirs']) ? $options['dirs'] : null, $truncated, $odd);
            $result['truncated'] = $result['truncated'] || $truncated;
            // Code with a name no release ever has (a backslash on Linux):
            // the web server still runs it, so it is unexpected, not skipped.
            // Once, in the first slice.
            foreach ($resume === null ? $odd : array() as $relative => $absolute) {
                $result['added'][] = $relative;
                $hash = hash_file('sha256', $absolute);
                $result['hashes'][$relative] = $hash === false ? '' : $hash;
            }
        }
        $addedAtRoot = isset($options['addedAtRoot']) ? (bool) $options['addedAtRoot'] : true;
        $rootAllow = array_map('strtolower', isset($options['rootAllow']) ? (array) $options['rootAllow'] : array());
        $rootPattern = isset($options['rootAllowPattern']) ? (string) $options['rootAllowPattern'] : '';
        $allFiles = !empty($options['allFiles']);
        $sniff = !empty($options['sniff']);
        $installedAt = isset($options['installedAt']) ? (int) $options['installedAt'] : 0;
        $rehash = !empty($options['rehash']);
        $quick = !empty($options['quick']);
        $stored = $this->files->forComponent($component);
        $firstSight = true;
        $otherVersion = '';
        if ($resume !== null) {
            // What the rows said before the first slice wrote any: read now,
            // the rows that slice wrote would make a first sight look like a
            // second one, and every file not yet reached look unexpected.
            $firstSight = !empty($resume['firstSight']);
            $otherVersion = isset($resume['otherVersion']) ? (string) $resume['otherVersion'] : '';
            $rehash = !empty($resume['rehash']);
        } else {
            foreach ($stored as $row) {
                if ($row['version'] === $version) {
                    $firstSight = false;
                } elseif ($otherVersion === '' && (string) $row['version'] !== '') {
                    $otherVersion = (string) $row['version'];
                }
                // Compared with wordpress.org before: a change found without the
                // list this time (no outbound access) is still a change to an
                // official file.
                $result['verified_before'] = $result['verified_before'] || (isset($row['source']) && $row['source'] === 'official');
            }
        }
        // Rows from another version and none from this one: the version
        // changed without WordPress's updater (which forgets the old rows
        // first). A Version line can be edited to make every change look
        // like a fresh copy, so files that differ from the old copy are named.
        $reversioned = $firstSight && $otherVersion !== '';
        $result['version_from'] = $reversioned ? $otherVersion : '';

        $stats = array();
        $stat = static function (string $path) use ($disk, &$stats): array {
            if (!isset($stats[$path])) {
                $stats[$path] = isset($disk[$path])
                    ? array('size' => (int) filesize($disk[$path]), 'mtime' => (int) filemtime($disk[$path]), 'ctime' => (int) filectime($disk[$path]))
                    : array('size' => 0, 'mtime' => 0, 'ctime' => 0);
            }

            return $stats[$path];
        };
        $firstSeen = static function (string $path) use ($stored, $now): int {
            return isset($stored[$path]['first_seen']) && (int) $stored[$path]['first_seen'] > 0 ? (int) $stored[$path]['first_seen'] : $now;
        };

        // Rows are written at the end of a slice, in batches, and a row that
        // would be written exactly as it is stored is not written at all.
        // Every file used to be written back on every check, one database
        // commit each: on a slow disk that alone took a large plugin minutes.
        // A row is skipped only once its last reading is later than both of
        // the file's times, so the re-read rule below still holds for it.
        $writes = array();
        $write = static function (string $path, array $row) use ($stored, &$writes): void {
            $old = isset($stored[$path]) ? $stored[$path] : null;
            if ($old !== null && (int) $old['checked'] > (int) $row['mtime'] && (int) $old['checked'] > (int) $row['ctime']) {
                $same = true;
                foreach (array('hash', 'source', 'state', 'version', 'size', 'mtime', 'ctime', 'first_seen', 'flags') as $field) {
                    if ((string) (isset($old[$field]) ? $old[$field] : '') !== (string) (isset($row[$field]) ? $row[$field] : '')) {
                        $same = false;
                        break;
                    }
                }
                if ($same) {
                    unset($writes[$path]);

                    return;
                }
            }
            $writes[$path] = $row;
        };
        $flush = function () use ($component, &$writes): void {
            if ($writes === array()) {
                return;
            }
            // putMany() is not part of FileRepositoryInterface, so a store
            // written for an older OwnerTrail still works, one row at a time.
            if (method_exists($this->files, 'putMany')) {
                $this->files->putMany($component, $writes);
            } else {
                foreach ($writes as $path => $row) {
                    $this->files->put($component, (string) $path, $row);
                }
            }
            $writes = array();
        };

        $put = function (string $path, string $hash, string $source, string $state, string $flags = '') use ($version, $now, $stat, $firstSeen, $write, &$result): void {
            $result['first_seen'][$path] = $firstSeen($path);
            $write($path, array(
                'hash' => $hash, 'source' => $source, 'state' => $state, 'version' => $version, 'checked' => $now,
                'first_seen' => $result['first_seen'][$path], 'flags' => $flags,
            ) + $stat($path));
        };

        // A file is read again only when its size, modified time or change
        // time moved. PHP can set a modified time but never a change time,
        // so back-dating a file cannot hide an edit. Rows stored before
        // change times were recorded are read again, except in Pro's
        // 15-minute quick pass, which keeps its older rule.
        $unchanged = static function (string $path) use ($stored, $stat, $rehash, $quick): bool {
            $row = isset($stored[$path]) ? $stored[$path] : null;
            if ($rehash || $row === null || !isset($row['size'], $row['mtime'])) {
                return false;
            }
            $now = $stat($path);
            if ((int) $row['size'] !== $now['size'] || (int) $row['mtime'] !== $now['mtime']) {
                return false;
            }
            // Times have one-second steps: a file written in the same second
            // as the last reading may have changed after it, so read it again.
            if (isset($row['checked']) && ((int) $row['checked'] <= $now['mtime'] || (int) $row['checked'] <= $now['ctime'])) {
                return false;
            }

            return isset($row['ctime']) && (int) $row['ctime'] > 0 ? (int) $row['ctime'] === $now['ctime'] : $quick;
        };
        $hashOf = static function (string $path, string $absolute, string $algo) use ($stored, $unchanged): string {
            $row = isset($stored[$path]) ? $stored[$path] : null;
            if ($row !== null && $unchanged($path) && strlen((string) $row['hash']) === ($algo === 'md5' ? 32 : 64)) {
                return (string) $row['hash'];
            }

            $hash = hash_file($algo, $absolute);

            return $hash === false ? '' : $hash; // '' = unreadable now: the file is left as it was
        };

        // What the content check found in a file nothing vouches for. Kept
        // with the row (mode first, so a file whose standing changes is read
        // again), so an unchanged file is never read twice.
        $siblings = null;
        $inspect = function (string $path, string $mode) use ($sniff, $disk, $stored, $unchanged, &$siblings, &$result): string {
            if (!$sniff || !isset($disk[$path])) {
                return '';
            }
            $row = isset($stored[$path]) ? $stored[$path] : null;
            $prefix = ($mode === Inspector::STRICT ? 'S' : 'L') . Inspector::RULES_VERSION . ':';
            if ($row !== null && isset($row['flags']) && strpos((string) $row['flags'], $prefix) === 0 && $unchanged($path)) {
                $signals = array_fill_keys(array_filter(explode(',', substr((string) $row['flags'], strlen($prefix)))), array());
            } else {
                if ($siblings === null) {
                    $siblings = array();
                    foreach (array_keys($disk) as $each) {
                        $siblings[dirname((string) $each)][] = basename((string) $each);
                    }
                }
                $signals = Inspector::file($path, $disk[$path], $mode) + Inspector::names($path);
                if (Inspector::lookalike($path, isset($siblings[dirname($path)]) ? $siblings[dirname($path)] : array())) {
                    $signals['lookalike_name'] = array();
                }
                $signals = Inspector::counted($signals, $mode);
            }
            $flags = $prefix . implode(',', array_keys($signals));
            // Low on its own (a .github folder in a Composer package) is
            // housekeeping, not "looks like malware": one note per package.
            if ($signals !== array() && Inspector::severity($signals, Inspector::STRICT) === 'low') {
                $result['devfiles'][] = $path;
                $signals = array();
            }
            // Say which file a shielding .htaccess protects, and where it is.
            if (isset($signals['htaccess_shield'])) {
                $rule = Inspector::htaccessShield((string) file_get_contents($disk[$path], false, null, 0, 65536));
                if ($rule !== null) {
                    $result['shield'][$path] = array('name' => $rule['name'], 'found' => Inspector::shieldTargets($disk[$path], $rule['name']));
                }
            }
            if ($signals !== array()) {
                $result['suspicious'][$path] = $signals;
            }

            return $flags;
        };

        // Planted files often carry a modified time years old, to blend in.
        // Only a file that is new or changed is judged: a genuine install
        // can carry old times too.
        $backdated = function (string $path, bool $unexpected) use ($stat, $installedAt, &$result): void {
            $times = $stat($path);
            $why = array();
            if ($times['ctime'] - $times['mtime'] > self::BACKDATE_GAP) {
                $why[] = 'mtime_before_ctime';
            }
            if ($unexpected && $installedAt > 0 && $times['mtime'] > 0 && $times['mtime'] < $installedAt - 86400) {
                $why[] = 'before_install';
            }
            if ($why !== array()) {
                $result['backdated'][$path] = $why;
            }
        };

        $dirs = isset($options['dirs']) ? $options['dirs'] : null;
        // One file the official list names.
        $compareOfficial = function (string $path, array $sums) use ($allFiles, $dirs, $disk, $open, $put, $hashOf, $stored, $inspect, $backdated, &$result): void {
            $top = strpos($path, '/') !== false ? strstr($path, '/', true) : null;
            if ((!$allFiles && !self::code($path)) || ($dirs !== null && $top !== null && !in_array($top, $dirs, true))) {
                return; // not compared here, or outside the folders this component checks
            }
            if (!isset($disk[$path])) {
                if ($result['truncated']) {
                    return; // not walked, not missing
                }
                if (!$open) {
                    $result['missing'][] = $path;
                }
                $put($path, '', 'official', $open ? 'expected' : 'missing');

                return;
            }
            $algo = isset($sums['sha256']) ? 'sha256' : 'md5';
            $hash = $hashOf($path, $disk[$path], $algo);
            if ($hash === '') {
                return;
            }
            $row = isset($stored[$path]) ? $stored[$path] : null;
            if (hash_equals((string) $sums[$algo], $hash)) {
                $put($path, $hash, 'official', 'ok');
            } elseif ($row !== null && $row['state'] === 'expected' && $row['hash'] === $hash) {
                $put($path, $hash, 'official', 'expected', $inspect($path, Inspector::LOOSE));
            } elseif ($open) {
                // An open area takes the change as its baseline, but what the
                // file contains is still read: edits never look like a loader.
                $result['baselined']++;
                $result['baselined_files'][] = $path;
                $result['hashes'][$path] = $hash;
                $put($path, $hash, 'official', 'expected', $inspect($path, Inspector::STRICT));
            } else {
                $result['changed'][] = $path;
                $result['hashes'][$path] = $hash;
                $backdated($path, false);
                $put($path, $hash, 'official', 'changed', $inspect($path, Inspector::STRICT));
            }
        };

        // One file on disk the official list does not name (or every file,
        // with no list).
        $compareOther = function (string $path, string $absolute) use ($official, $addedAtRoot, $rootAllow, $rootPattern, $sniff, $allFiles, $inspect, $firstSeen, $write, $version, $now, $stat, $stored, $hashOf, $firstSight, $reversioned, $put, $open, $backdated, &$result): void {
            if ($official !== null && isset($official[$path])) {
                return;
            }
            if (strpos($path, '/') === false && (!$addedAtRoot || in_array(strtolower($path), $rootAllow, true) || ($rootPattern !== '' && preg_match($rootPattern, $path)))) {
                // Allowed here, never unexpected, but still read: WordPress runs
                // .maintenance on every request, and a mu-plugin named like a
                // host's can hold anything. wp-config.php is R9's to read.
                if ($sniff && (self::executable($path) || $path === '.maintenance') && strpos(strtolower($path), 'wp-config') !== 0) {
                    $flags = $inspect($path, Inspector::LOOSE);
                    if (isset($result['suspicious'][$path])) {
                        $result['first_seen'][$path] = $firstSeen($path);
                    }
                    $write($path, array('hash' => '', 'source' => 'seen', 'state' => 'ok', 'version' => $version, 'checked' => $now, 'first_seen' => $firstSeen($path), 'flags' => $flags) + $stat($path));
                }

                return;
            }
            if (!$allFiles && !self::code($path)) {
                // Not code by its name, so never "unexpected". A font or image
                // nothing vouches for is still read: the October 2026 loader
                // hid PHP in .ttf, .gif and .png files.
                if ($sniff) {
                    $flags = $inspect($path, $official !== null ? Inspector::STRICT : Inspector::LOOSE);
                    if (isset($result['suspicious'][$path])) {
                        $result['first_seen'][$path] = $firstSeen($path);
                    }
                    $write($path, array('hash' => '', 'source' => 'seen', 'state' => 'ok', 'version' => $version, 'checked' => $now, 'first_seen' => $firstSeen($path), 'flags' => $flags) + $stat($path));
                }

                return;
            }
            $row = isset($stored[$path]) ? $stored[$path] : null;
            // With no official list this time (wordpress.org did not answer),
            // a file last compared with it keeps its md5: compared like for
            // like, an unchanged file is not "changed".
            $hash = $hashOf($path, $absolute, $official === null && $row !== null && strlen((string) $row['hash']) === 32 ? 'md5' : 'sha256');
            if ($hash === '') {
                return;
            }
            $known = $row !== null && ($row['version'] === $version || $official !== null);
            // Against a verified list, a file outside it stays good only when
            // the owner said so; a first copy's "ok" no longer counts.
            $vouched = $known && $row['hash'] === $hash
                && ($row['state'] === 'expected' || ($row['state'] === 'ok' && ($official === null || $row['source'] === 'official')));

            if ($official === null && $firstSight) {
                if ($reversioned && ($row === null || (strlen((string) $row['hash']) === 64 && $row['hash'] !== $hash))) {
                    $result['reversioned'][] = $path;
                    $result['hashes'][$path] = $hash;
                }
                // The first copy is recorded, never trusted: it is read as well.
                $put($path, $hash, 'baseline', 'ok', $inspect($path, $reversioned ? Inspector::STRICT : Inspector::LOOSE));
            } elseif ($vouched) {
                $put($path, $hash, 'baseline', $row['state'], $inspect($path, Inspector::LOOSE));
            } elseif ($open) {
                $result['baselined']++;
                $result['baselined_files'][] = $path;
                $result['hashes'][$path] = $hash;
                $put($path, $hash, 'baseline', 'expected', $inspect($path, Inspector::STRICT));
            } elseif ($known && $official === null && $row['state'] !== 'added') {
                $result['changed'][] = $path;
                $result['hashes'][$path] = $hash;
                $backdated($path, false);
                $put($path, $hash, 'baseline', 'changed', $inspect($path, Inspector::STRICT));
            } else {
                $result['added'][] = $path;
                $result['hashes'][$path] = $hash;
                $backdated($path, true);
                $put($path, $hash, 'baseline', 'added', $inspect($path, Inspector::STRICT));
            }
        };

        // The official list first, then the rest, each in name order. A
        // slice resumes after the last name the one before finished, and
        // reads at least one file, so the check always moves on.
        $phase = $resume !== null && isset($resume['phase']) ? (int) $resume['phase'] : 1;
        $after = $resume !== null && isset($resume['after']) ? (string) $resume['after'] : '';
        $mark = array($phase, $after);
        $doneHere = 0;
        $stopped = false;
        $due = static function () use ($deadline, $clock, &$doneHere): bool {
            return $deadline !== null && $doneHere > 0 && (float) $clock() > $deadline;
        };
        if ($phase === 1) {
            $paths = $official !== null ? array_map('strval', array_keys($official)) : array();
            sort($paths, SORT_STRING);
            foreach ($paths as $path) {
                if ($after !== '' && strcmp($path, $after) <= 0) {
                    continue;
                }
                if ($due()) {
                    $stopped = true;
                    break;
                }
                $compareOfficial($path, (array) $official[$path]);
                $mark = array(1, $path);
                $doneHere++;
            }
            if (!$stopped) {
                $mark = array(2, '');
                $after = '';
            }
        }
        if (!$stopped) {
            $paths = array_map('strval', array_keys($disk));
            sort($paths, SORT_STRING);
            foreach ($paths as $path) {
                if ($after !== '' && strcmp($path, $after) <= 0) {
                    continue;
                }
                if ($due()) {
                    $stopped = true;
                    break;
                }
                $compareOther($path, $disk[$path]);
                $mark = array(2, $path);
                $doneHere++;
            }
        }
        if ($stopped) {
            $flush();
            // Carried to the next slice: what was found so far, and how the
            // rows stood before the first slice. First-seen times only for
            // files a finding names - the rest are not needed and would
            // make a large plugin's state large.
            $named = array_merge($result['changed'], $result['added'], $result['missing'], $result['baselined_files'], $result['reversioned'], array_keys($result['suspicious']), array_keys($result['backdated']));
            $result['first_seen'] = array_intersect_key($result['first_seen'], array_flip(array_map('strval', $named)));
            $result['resume'] = array('phase' => $mark[0], 'after' => $mark[1], 'firstSight' => $firstSight, 'otherVersion' => $otherVersion, 'rehash' => $rehash, 'result' => $result);

            return $result;
        }

        // Written before anything below deletes rows, as each row used to be
        // written the moment its file was compared.
        $flush();
        foreach ($stored as $path => $row) {
            if (!isset($disk[$path]) && ($row['state'] === 'added' || $row['source'] === 'seen') && empty($result['truncated'])) {
                // An unexpected file that has gone is the fix, not a missing
                // file: it was never part of the release or the first copy.
                $this->files->delete($component, (string) $path);
                unset($stored[$path]);
            }
        }

        if ($official === null && !$firstSight && !$result['truncated']) {
            foreach ($stored as $path => $row) {
                if ($row['version'] === $version && $row['source'] === 'baseline' && !isset($disk[$path]) && $row['state'] !== 'missing') {
                    if (!$open) {
                        $result['missing'][] = $path;
                    }
                    $put($path, '', 'baseline', $open ? 'expected' : 'missing');
                }
            }
        }

        $flush();

        sort($result['reversioned']);
        sort($result['changed']);
        sort($result['added']);
        sort($result['missing']);
        sort($result['baselined_files']);
        ksort($result['suspicious']);
        sort($result['devfiles']);
        ksort($result['backdated']);

        return $result;
    }

    /** Windows paths use backslashes; on Linux a backslash is part of a file name. */
    public static function slashes(string $path): string
    {
        return DIRECTORY_SEPARATOR === chr(92) ? str_replace(chr(92), '/', $path) : $path;
    }

    /**
     * @param array<string, string> $odd code files whose names PathGuard refuses (relative => absolute)
     *
     * @return array<string, string> relative path => absolute path, symlinks skipped
     */
    private function walk(string $root, ?array $dirs, bool &$truncated, array &$odd = array()): array
    {
        $base = realpath($root);
        if ($base === false) {
            return array();
        }
        $base = self::slashes($base);
        $filter = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $file) use ($base, $dirs, &$truncated): bool {
                if ($file->isLink()) {
                    return false;
                }
                // A folder that cannot be read: the check is not complete.
                if ($file->isDir() && !$file->isReadable()) {
                    $truncated = true;

                    return false;
                }
                if ($dirs !== null && $file->isDir()) {
                    $relative = ltrim(substr(self::slashes($file->getPathname()), strlen($base)), '/');

                    return strpos($relative, '/') !== false || in_array($relative, $dirs, true);
                }

                return true;
            }
        );
        $out = array();
        try {
            foreach (new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::LEAVES_ONLY, \RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                if (count($out) >= self::MAX_FILES) {
                    $truncated = true;
                    break;
                }
                $relative = ltrim(substr(self::slashes($file->getPathname()), strlen($base)), '/');
                if (PathGuard::relative($relative)) {
                    $out[$relative] = $file->getPathname();
                } elseif (self::executable($relative)) {
                    $odd[$relative] = $file->getPathname();
                }
            }
        } catch (\UnexpectedValueException $e) {
            $truncated = true;
        }
        ksort($out);

        return $out;
    }
}
