<?php
namespace OwnerTrail\Integrity;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

/**
 * Reads one file the way a person cleaning up a compromised site would: does it
 * look like what its name says, and does its code do what malware does?
 *
 * A checksum can only say a file is not the genuine one. On a site that was
 * already infected when OwnerTrail first looked, or in a theme or premium
 * plugin that wordpress.org has no fingerprints for, there is no genuine
 * copy to compare with, so this looks at the file itself: a "font" that is
 * really compressed PHP, an image with PHP after it, a folder named like the
 * droppers seen in the wild, code that decodes text and runs it.
 *
 * Two strictness levels. STRICT is for places code never belongs and files
 * outside a verified list: any single sign counts. LOOSE is for ordinary
 * plugin and theme code that is only compared with a first copy: one call to
 * a decoder is everyday code there (image data, licence keys), so only
 * combinations and things no honest plugin does count.
 *
 * Files are read, never run or included. file() reads at most $maxBytes,
 * and for images and fonts only a window at each end.
 */
final class Inspector
{
    const STRICT = 'strict';
    const LOOSE = 'loose';

    /** Bumped whenever the rules change, so every stored verdict is read again once. */
    const RULES_VERSION = '7';
    const CODE_TYPES = array('php', 'phtml', 'phar', 'php5', 'php7', 'php8', 'inc');

    /*
     * The function names this class looks for are kept as CRC32 checksums of
     * their lowercase spelling (hash('crc32b', $name)), never as the names.
     * Security scanners on web hosts match words, and a plain list of the
     * functions malware calls reads to them like malware, so OwnerTrail's own
     * files carry none of those words. is() compares a name found in the
     * scanned code with a list; each list says in plain words what it holds.
     * None of the checksums is shared by another PHP function.
     */

    /** The text decoders: base-64, the three gzip readers, rot-13 and uudecode. */
    const DECODERS = array('9ff5d542', '975750e3', '93455105', '63f2a35b', '4b30fd26', '3d23ec4c');
    /** The two functions that run PHP text as code (the language construct for it is matched as a token). */
    const EXECUTORS = array('b1ef4fab', '54e8bb09');
    /** Calls that run code or operating-system commands: the two above and the six command runners. */
    const RUNNERS = array('b1ef4fab', '54e8bb09', 'c94d118b', 'bb6f4ec5', '920cfbfd', '4888df4c', 'bac44b6a', '343604cc');
    /** Reads from another server: the cURL runner, file and stream readers, raw sockets and WordPress's own fetch. */
    const REMOTE_READS = array('43fef1db', '2693a743', '85d2d31c', 'c9f5eed8', '73e721ef', '2000fa00');
    /** The cURL call that performs a request. */
    const RAW_FETCH = array('43fef1db');
    /** The stream a web request's raw body is read from. */
    const REQUEST_BODY = array('623e10a7');
    /** JavaScript's ways to run text: its run-text function, the Function constructor and the two timers. */
    const JS_RUNNERS = array('4522bb5a', 'caae163d', 'dc37a780', 'ea22e851');
    /** Extensions that are never code: loading one as PHP is the trick. */
    const ASSET_TYPES = array('css', 'js', 'ico', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'txt', 'json', 'log', 'woff', 'woff2', 'ttf', 'tmp', 'dat', 'bin', 'zip', 'md', 'markdown', 'rst', 'xml', 'html', 'htm', 'yml', 'yaml');
    /** Documentation a "<?php" outside a code example is worth a note in. */
    const DOC_TYPES = array('md', 'markdown', 'rst', 'txt', 'html', 'htm');
    /** Folders demo-import data ships in. */
    const DEMO_FOLDERS = array('sample-data', 'demo-data', 'demo-content', 'dummy-data', 'demo-import', 'demos');
    /** Binary files: PHP inside one is never a mention, always a payload. */
    const MEDIA_TYPES = array('ttf', 'otf', 'woff', 'woff2', 'eot', 'gif', 'png', 'jpg', 'jpeg', 'webp', 'ico', 'bmp', 'dat', 'bin');
    /** Assets a gzip stream at the very start has no business in. */
    /**
     * Documentation and data: a "<?php" in a README, a demo export or a
     * translation is a code sample, not a payload, and none of them is ever
     * run. Found on a real site: Composer READMEs and a theme's demo XML.
     */
    const TEXT_TYPES = array('md', 'markdown', 'txt', 'rst', 'json', 'xml', 'yml', 'yaml', 'html', 'htm', 'po', 'pot', 'csv', 'log', 'dist', 'lock', 'neon', 'sql', 'svg', 'map');
    const GZIP_TYPES = array('js', 'css', 'ttf', 'otf', 'woff', 'woff2', 'eot', 'gif', 'png', 'jpg', 'jpeg', 'webp', 'ico', 'svg');
    /**
     * Functions that call whatever they are handed, which a planted script
     * hands a request field. Checksum => position of the callable argument:
     * first for the two call-user-function helpers, array mapping, output
     * buffering, the shutdown, tick, error, exception and autoload handlers
     * and the two forward-static-call helpers; second for array filter, walk
     * (both kinds) and reduce, the three user sorts and iterator apply.
     */
    const CALLBACKS = array('1395db89' => 0, '785005cc' => 0, 'f07be4ba' => 0, 'cc4e769c' => 0, '7d35d1d1' => 0, 'd4432802' => 0, 'e33d7a91' => 0, 'e7897126' => 0, '41c1f61c' => 0, '153c20c1' => 0, '23fd7e78' => 0,
        '7f4c2023' => 1, 'faf59c8d' => 1, 'bd8671c2' => 1, '3304ed36' => 1, '8770b59c' => 1, '3e1f4e12' => 1, '74af56b3' => 1, 'f841a034' => 1);
    /**
     * Names a planted script hides by spelling them backwards or in escapes:
     * the run-text construct, the runners, the first three decoders and
     * rot-13, the call-user-function helper, the file writer and the upload mover.
     */
    const HIDDEN_NAMES = array('4522bb5a', 'b1ef4fab', 'c94d118b', 'bb6f4ec5', '920cfbfd', '4888df4c', 'bac44b6a', '343604cc', '54e8bb09', '9ff5d542', '975750e3', '93455105', '4b30fd26', '1395db89', 'f0e567fb', 'f1b4430c');
    /** A request check WordPress code makes before acting on one. */
    const CHECKS = array('current_user_can', 'wp_verify_nonce', 'check_admin_referer', 'check_ajax_referer', 'wp_handle_upload', 'media_handle_upload', 'wp_check_password', 'wp_authenticate', 'wp_signon', 'is_user_logged_in');
    /** Crawler names in a user-agent check. Plain "google" is not one: Google Drive code says it too. */
    const SEARCH_BOTS = '/googlebot|bingbot|msnbot|slurp|baiduspider|yandexbot|duckduckbot|adsbot-google|mediapartners-google|google-inspectiontool/i';
    /** Search engines in a referrer check. */
    const SEARCH_REFERRERS = '/google\.|bing\.|yahoo\.|yandex\.|baidu\.|duckduckgo\./i';
    /** What a remote file-manager script needs; any one alone is ordinary. */
    const FILE_MANAGER_FUNCTIONS = array('move_uploaded_file', 'unlink', 'rename', 'chmod', 'rmdir', 'mkdir', 'scandir', 'file_put_contents', 'fopen', 'fwrite', 'opendir');
    const INPUTS = array('$_GET', '$_POST', '$_REQUEST', '$_COOKIE', '$_FILES');
    /** Calls that only exist inside WordPress: a file making one belongs to a plugin, not a standalone shell. */
    const WP_CALL = '/^(add_action|add_filter|do_action|apply_filters|get_option|update_option|current_user_can|is_admin|esc_[a-z_]+|wp_[a-z0-9_]+|register_[a-z_]+|__|_e|_x|_n)$/';

    /** A word and six hex characters: the dropper folders seen in October 2026 (staticf706ef, core34aa8e, ext17395f). */
    const DROPPER = '/^(static|files|res|app|core|tmp|pub|ext|cache|data|lib)[0-9a-f]{6}$/i';
    const CACHE_LOOKALIKES = array('uploads/wpo/', 'uploads/revision/cache/', 'languages/plugins/data/', 'languages/plugins/cache/', 'languages/themes/data/', 'upgrade/temp/data/', 'upgrade/temp/sessions/');
    const DEV_FOLDERS = array('.git', '.svn', '.github');
    /**
     * Additions that turn a genuine name into a convincing fake beside it
     * (dashicons-vendor.ttf, icon_twisted-lib.gif). "-small" is left out on
     * purpose: tinymce-small.ttf sits beside tinymce.ttf in WordPress itself,
     * and themes ship logo-small.png beside logo.png.
     */
    const LOOKALIKE_SUFFIXES = array('-lib', '-core', '-vendor', '-assets');
    const LOOKALIKE_PREFIXES = array('vendor-');

    /** Bytes read at each end of an image or font. */
    const WINDOW = 65536;
    /** A code file larger than two of these is read as its first and last one. */
    const CHUNK = 262144;
    /** A line longer than this in PHP is packed code. */
    const LONG_LINE = 2000;

    /**
     * Malware: shapes no genuine file takes. Only these and HIGH drive the
     * "may be compromised" banner, the admin notice and the alert email.
     */
    const CRITICAL = array('gzip_in_asset', 'php_in_media', 'polyglot', 'image_header_php', 'runs_decoded', 'runs_input', 'file_manager_calls', 'htaccess_shield', 'fake_translation',
        // Malware families seen on WordPress sites (1.3.1).
        'dynamic_call_input', 'callback_input', 'preg_code', 'hidden_function_name', 'uploader', 'admin_creator', 'unchecked_login', 'bot_cloaking', 'search_redirect', 'runs_remote',
        'js_runs_decoded', 'js_miner', 'xor_strings', 'string_call', 'ini_prepend');
    /** Suspicious: worth a look, rarely innocent. */
    const HIGH = array('ownertrail_hook', 'disguised', 'nonascii_var', 'wrapper', 'include_asset', 'dropper_folder', 'htaccess_enables_php', 'gitignore_payload',
        'include_input', 'reversed_name', 'extract_input', 'js_skimmer', 'js_injector', 'js_charcode_chain');
    /** High only where code never belongs (STRICT). */
    const HIGH_STRICT = array('decoder', 'runs_code', 'packed', 'write_input', 'mailer_input', 'chr_chain', 'wrapper_literal', 'include_template');
    /** Exposure: not malware, but it should not be on a live site. */
    const MEDIUM = array('php_in_asset', 'md5_dat', 'hidden_folder', 'elfinder_tmb', 'cache_lookalike', 'lookalike_name', 'backup_source');
    const MEDIUM_STRICT = array('anon_class', 'goto', 'long_line', 'remote_fetch_raw', 'runner_preamble');
    const LOW = array('dev_folder');
    /** Notes: documentation and demo data. Never an alert. */
    const INFO = array('docs_php', 'demo_data');
    /** PHP signals that count in LOOSE on their own. */
    const LOOSE_PHP = array('ownertrail_hook', 'runs_decoded', 'runs_input', 'file_manager_calls', 'disguised', 'nonascii_var', 'wrapper', 'include_asset');

    /**
     * Reads the file (memory-light: head, tail, at most $maxBytes) and
     * returns content and name signals.
     *
     * @return array<string, int[]> signal => line numbers ([] when lines mean nothing)
     */
    public static function file(string $relative, string $absolute, string $mode, int $maxBytes = 1048576): array
    {
        if (!is_file($absolute) || is_link($absolute) || !is_readable($absolute)) {
            return self::names($relative);
        }
        $size = (int) filesize($absolute);
        $extension = self::extension($relative);
        if ((in_array($extension, self::CODE_TYPES, true) || $extension === 'js') && $size > 2 * self::CHUNK && $maxBytes >= self::CHUNK) {
            // A large code file: its start and its end, each read on its own
            // so memory stays bounded. A payload appended to a big file sits
            // at the end; only strong signals are taken from that end.
            $head = file_get_contents($absolute, false, null, 0, self::CHUNK);
            $tail = file_get_contents($absolute, false, null, $size - self::CHUNK, self::CHUNK);
            if ($head === false || $tail === false) {
                return self::names($relative);
            }
            $signals = self::content($relative, $head, $mode);
            // Start the tail at a line start, so a cut string does not turn code into text.
            $cut = strpos($tail, "\n");
            $tail = $cut === false ? $tail : substr($tail, $cut + 1);
            $more = self::content($relative, ($extension === 'js' ? '' : "<?php\n") . $tail, $mode);
            unset($head, $tail);
            foreach (array_intersect_key($more, array_flip(array_merge(self::CRITICAL, self::HIGH))) as $signal => $lines) {
                if (!isset($signals[$signal])) {
                    $signals[$signal] = array();
                }
            }

            return $signals;
        }
        if (in_array($extension, self::MEDIA_TYPES, true) && $size > 2 * self::WINDOW) {
            // An image or font can be megabytes; a payload sits at the start
            // (a fake header) or the end (appended), so read only those.
            $head = file_get_contents($absolute, false, null, 0, self::WINDOW);
            $tail = file_get_contents($absolute, false, null, $size - self::WINDOW, self::WINDOW);
            $bytes = $head === false || $tail === false ? false : $head . "\n" . $tail;
        } else {
            $bytes = $size > 0 ? file_get_contents($absolute, false, null, 0, min($size, $maxBytes)) : '';
        }
        if ($bytes === false) {
            return self::names($relative);
        }
        $signals = self::content($relative, $bytes, $mode);
        if (basename($relative) === '.gitignore' && $size > 1024 && !isset($signals['gitignore_payload'])) {
            $signals['gitignore_payload'] = array();
        }

        return $signals;
    }

    /**
     * Same as file() for given bytes.
     *
     * @return array<string, int[]>
     */
    public static function content(string $relative, string $bytes, string $mode): array
    {
        $signals = self::names($relative);
        $name = strtolower(basename($relative));
        $extension = self::extension($relative);

        if ($name === '.htaccess') {
            $shield = self::htaccessShield($bytes);
            if ($shield !== null) {
                $signals['htaccess_shield'] = array($shield['line']);

                return $signals;
            }
            $line = self::htaccessEnablesPhp($bytes);
            if ($line !== null) {
                $signals['htaccess_enables_php'] = array($line);
            }

            return $signals;
        }
        if ($name === '.gitignore') {
            // A real .gitignore is a few lines of patterns; the droppers carried a large one.
            if (strlen($bytes) > 1024 || stripos($bytes, '<?php') !== false) {
                $signals['gitignore_payload'] = array();
            }

            return $signals;
        }
        if ($name === '.user.ini') {
            // The root one is R9's; one in a subfolder (a plugin, a theme,
            // uploads) that loads PHP before every request is a planted loader.
            if (preg_match('/^\s*(auto_prepend_file|auto_append_file)\s*=/im', $bytes)) {
                $signals['ini_prepend'] = array();
            }

            return $signals;
        }

        if (in_array($extension, self::CODE_TYPES, true) || $name === '.maintenance') {
            if (self::mediaMagic($bytes)) {
                $signals['image_header_php'] = array();
            }
            $tokens = self::tokens($bytes);

            return $signals + self::phpSignals($bytes, $tokens) + self::phpCombinations($bytes, $tokens);
        }

        if ($extension === 'js') {
            $signals += self::jsSignals($bytes);
        }
        $media = self::mediaMagic($bytes);
        if (substr($bytes, 0, 2) === "\x1f\x8b" && in_array($extension, self::GZIP_TYPES, true)) {
            $signals['gzip_in_asset'] = array();
        }
        // A backup copy (functions.php.bak, about.php.bak-old) is never run,
        // but the server sends it as plain text: anyone can read the source.
        if (self::backupCopy($relative) && !in_array($extension, self::MEDIA_TYPES, true)) {
            if (stripos($bytes, '<?php') !== false) {
                $signals['backup_source'] = array();
                // Some servers run x.php.bak as PHP: a remote control script named
                // like a backup still runs. Only strong signals count here.
                $tokens = self::tokens($bytes);
                $signals += array_intersect_key(self::phpSignals($bytes, $tokens) + self::phpCombinations($bytes, $tokens), array_flip(self::CRITICAL));
            }

            return $signals;
        }
        if (in_array($extension, self::TEXT_TYPES, true)) {
            if (stripos($bytes, '<?php') === false && !self::shortOpen($bytes)) {
                return $signals;
            }
            // Demo import data (a theme's sample-data folder, a WXR export)
            // carries PHP inside its serialised content: it is never run.
            if (self::demoData($relative, $bytes)) {
                $signals['demo_data'] = array();
            } elseif (in_array($extension, self::DOC_TYPES, true) && self::phpOutsideExamples($bytes, $extension)) {
                $signals['docs_php'] = array();
            }

            return $signals;
        }
        $at = stripos($bytes, '<?php');
        if ($at === false) {
            // A '<?=' short-echo tag runs PHP just as '<?php' does; malware in
            // an image or font uses it to look less like code.
            $short = self::shortOpen($bytes);
            if ($short === -1) {
                return $signals;
            }
            $at = $short;
        }
        if ($media) {
            $signals['polyglot'] = array();
        }
        if (in_array($extension, self::MEDIA_TYPES, true) || $media || isset($signals['gzip_in_asset']) || self::looksLikeCode(substr($bytes, $at + 5, 200), substr($bytes, $at + 5, 1))) {
            $signals['php_in_media'] = array(substr_count($bytes, "\n", 0, $at) + 1);
            // Read the PHP it carries the same way as a .php file.
            $tokens = self::tokens($bytes);
            $signals += self::phpSignals($bytes, $tokens) + self::phpCombinations($bytes, $tokens);
        } else {
            // "<?php" right before a quote, slash or bracket is a mention: a
            // code editor's syntax mode, a snippet in a help string.
            $signals['php_in_asset'] = array(substr_count($bytes, "\n", 0, $at) + 1);
        }

        return $signals;
    }

    /**
     * Whether what follows "<?php" in a non-PHP file is code rather than a
     * mention of the tag. A mention is followed straight away by a quote,
     * a slash, a backslash or a bracket (a JavaScript string or regex); real
     * PHP has a $variable or a function call within its first 200 bytes.
     */
    private static function looksLikeCode(string $after, string $first): bool
    {
        if ($first === '' || in_array($first, array('"', "'", '/', chr(92), ')', ']', '|', '`', '<'), true)) {
            return false;
        }

        return (bool) preg_match('/\$[A-Za-z_\x80-\xff]|\b[A-Za-z_][A-Za-z0-9_]*\s*\(/', $after);
    }

    /** An image or font header at the very start. */
    /**
     * The byte offset of a '<?=' short-echo open tag that is not inside
     * '<?php', or -1. Short tags run PHP, and malware in a media file uses
     * them to look less like code than a '<?php' would.
     */
    private static function shortOpen(string $bytes): int
    {
        $at = strpos($bytes, '<?=');

        return $at === false ? -1 : $at;
    }

    private static function mediaMagic(string $bytes): bool
    {
        $head = substr($bytes, 0, 12);
        if ($head === '') {
            return false;
        }
        foreach (array('GIF87a', 'GIF89a', "\x89PNG", "\xff\xd8\xff", 'wOFF', 'wOF2', "\x00\x01\x00\x00", 'OTTO', "\x00\x00\x01\x00") as $magic) {
            if (strncmp($head, $magic, strlen($magic)) === 0) {
                return true;
            }
        }

        return strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'WEBP';
    }

    private static function extension(string $relative): string
    {
        return strtolower((string) pathinfo($relative, PATHINFO_EXTENSION));
    }

    /**
     * Path-only signals for a file or folder (relative, "/"-separated;
     * a folder path ends with "/"). Callers give the path with the folder it
     * sits in ("uploads/wpo/x.php", not "wpo/x.php") so the cache lookalikes
     * can be recognised.
     *
     * @return array<string, int[]>
     */
    public static function names(string $relative): array
    {
        $signals = array();
        $relative = str_replace(chr(92), '/', $relative);
        $isFolder = substr($relative, -1) === '/';
        $parts = array_values(array_filter(explode('/', $relative), 'strlen'));
        $file = $isFolder ? '' : (string) array_pop($parts);

        foreach ($parts as $folder) {
            if ($folder === '.' || $folder === '..') {
                continue;
            }
            $lower = strtolower($folder);
            if (preg_match(self::DROPPER, $folder)) {
                $signals['dropper_folder'] = array();
            }
            if ($lower === '.tmb') {
                $signals['elfinder_tmb'] = array();
            } elseif (in_array($lower, self::DEV_FOLDERS, true)) {
                $signals['dev_folder'] = array();
            } elseif ($folder !== '' && $folder[0] === '.' && $lower !== '.well-known') {
                $signals['hidden_folder'] = array();
            }
        }
        if ($file !== '' && preg_match('/^[0-9a-f]{32}\.dat$/i', $file)) {
            $signals['md5_dat'] = array();
        }
        $path = '/' . strtolower(implode('/', $parts)) . '/';
        foreach (self::CACHE_LOOKALIKES as $pattern) {
            if (strpos($path, '/' . $pattern) !== false) {
                $signals['cache_lookalike'] = array();
                break;
            }
        }

        return $signals;
    }

    /**
     * A name built from a genuine sibling plus an addition, e.g.
     * icon_twisted-lib.gif beside icon_twisted.gif.
     *
     * @param string[] $siblings file names in the same folder
     */
    public static function lookalike(string $relative, array $siblings): bool
    {
        $name = basename(str_replace(chr(92), '/', $relative));
        $present = array_flip(array_map('strtolower', array_map('strval', $siblings)));
        $candidates = array();
        foreach (self::LOOKALIKE_SUFFIXES as $suffix) {
            if (preg_match('/^(.+)' . preg_quote($suffix, '/') . '((?:\.min)?\.[A-Za-z0-9]+)$/i', $name, $m)) {
                $candidates[] = $m[1] . $m[2];
            }
        }
        foreach (self::LOOKALIKE_PREFIXES as $prefix) {
            if (stripos($name, $prefix) === 0 && strlen($name) > strlen($prefix)) {
                $candidates[] = substr($name, strlen($prefix));
            }
        }
        foreach ($candidates as $candidate) {
            if (strcasecmp($candidate, $name) !== 0 && isset($present[strtolower($candidate)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Single signs of a loader in PHP, by line. Shared with R9, whose
     * start-up files are all places where any one of these is serious.
     *
     * @return array<string, int[]>
     */
    /**
     * Tokens for PHP source, or null when the tokenizer is missing or the
     * file would not fit in memory (dense code takes about 200 bytes of
     * memory per byte of source): the plain-text checks are used instead.
     */
    public static function tokens(string $content): ?array
    {
        if (!function_exists('token_get_all')) {
            return null;
        }
        $limit = (string) ini_get('memory_limit');
        $bytes = function_exists('wp_convert_hr_to_bytes') ? (int) wp_convert_hr_to_bytes($limit) : (int) $limit * (stripos($limit, 'g') !== false ? 1073741824 : (stripos($limit, 'm') !== false ? 1048576 : (stripos($limit, 'k') !== false ? 1024 : 1)));
        if ($bytes > 0 && memory_get_usage() + strlen($content) * 220 > $bytes * 0.8) {
            return null;
        }

        return token_get_all($content);
    }

    public static function phpSignals(string $content, ?array $tokens = null): array
    {
        $signals = array();
        $add = static function (string $signal, int $line) use (&$signals): void {
            if (!isset($signals[$signal])) {
                $signals[$signal] = array();
            }
            if (count($signals[$signal]) < 5 && !in_array($line, $signals[$signal], true)) {
                $signals[$signal][] = $line;
            }
        };

        foreach (explode("\n", $content) as $i => $line) {
            if (strlen($line) > self::LONG_LINE) {
                $add('long_line', $i + 1);
            }
        }

        if ($tokens === null && func_num_args() < 2) {
            $tokens = self::tokens($content);
        }
        if ($tokens === null) {
            // No tokenizer, or no memory for it: a plain search, which can also match comments.
            foreach (explode("\n", $content) as $i => $line) {
                if (preg_match_all('/\b([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $line, $calls) && self::anyListed($calls[1], self::DECODERS)) {
                    $add('decoder', $i + 1);
                }
                if (preg_match('#compress\.zlib://|phar://|data://#i', $line)) {
                    $add('wrapper', $i + 1);
                }
            }

            return $signals;
        }

        $count = count($tokens);

        $lastLine = 1;
        foreach ($tokens as $i => $token) {
            if (!is_array($token)) {
                // A superglobal named by string literals joined inside ${...}: built to dodge scanners.
                if ($token === '$' && self::builtSuperglobal($tokens, $i)) {
                    $add('disguised', $lastLine);
                }
                continue;
            }
            [$id, $text, $line] = $token;
            $lastLine = (int) $line;
            $lower = strtolower($text);

            if ($id === T_EVAL) {
                $add('runs_code', $line);
                if ($text !== $lower) {
                    $add('disguised', $line);
                }
            } elseif (in_array($id, array(T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE), true)) {
                if ($text !== $lower) {
                    $add('disguised', $line);
                }
                // What is included: the string literals up to the end of the statement.
                for ($j = $i + 1; $j < $count && $tokens[$j] !== ';'; $j++) {
                    if (is_array($tokens[$j]) && $tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
                        $literal = strtolower(trim($tokens[$j][1], "'\""));
                        if (preg_match('#^[a-z][a-z0-9.+-]*://#', $literal)) {
                            $add('wrapper', $line);
                        }
                        $extension = pathinfo((string) preg_replace('#[?\#].*$#', '', $literal), PATHINFO_EXTENSION);
                        // An image, font, blob or document included as PHP never is
                        // genuine. A stylesheet or JSON included as a template is
                        // common in libraries (Freemius, Kirki): it counts only
                        // where code never belongs (start-up files, uploads).
                        if (in_array($extension, self::MEDIA_TYPES, true) || in_array($extension, array('ico', 'tmp', 'zip', 'log', 'txt', 'md', 'markdown', 'rst'), true)) {
                            $add('include_asset', $line);
                        } elseif (in_array($extension, self::ASSET_TYPES, true)) {
                            $add('include_template', $line);
                        }
                    }
                }
            } elseif (self::isName($id)) {
                $name = self::calledFunction($tokens, $i);
                if ($name === null) {
                    continue;
                }
                $lower = strtolower($name);
                if (self::listed($lower, self::DECODERS)) {
                    $add('decoder', $line);
                } elseif (self::listed($lower, self::EXECUTORS)) {
                    $add('runs_code', $line);
                } else {
                    continue;
                }
                if ($name !== $lower) {
                    $add('disguised', $line);
                }
            } elseif ($id === T_GOTO) {
                $add('goto', $line);
            } elseif ($id === T_CLASS) {
                $before = self::previous($tokens, $i);
                if ($before !== null && is_array($tokens[$before]) && $tokens[$before][0] === T_NEW) {
                    $add('anon_class', $line);
                }
            } elseif ($id === T_VARIABLE && preg_match('/[\x80-\xff]/', $text)) {
                $add('nonascii_var', $line);
            } elseif ($id === T_CONSTANT_ENCAPSED_STRING) {
                // A string that IS a wrapper path ("compress.zlib://..."), not
                // one that mentions it, such as a scanner's own pattern.
                // PHP's own request streams are left out: webhooks read their body through one.
                if (preg_match('#^["\'](compress\.zlib|compress\.bzip2|zlib|phar|expect)://#i', $text)) {
                    // Libraries (Guzzle, backup plugins) name these streams too:
                    // only an include through one is a loader in every place.
                    $add('wrapper_literal', $line);
                }
                if (preg_match_all('/\\\\x[0-9a-f]{2}/i', $text) >= 20 || preg_match('#[A-Za-z0-9+/]{400,}={0,2}#', $text)) {
                    $add('packed', $line);
                }
            }
        }
        self::obfuscatedCalls($tokens, $count, $add);

        return $signals;
    }

    /**
     * Two shapes no ordinary code uses, both ways to name a function without
     * writing it: a string built from a bitwise XOR of two string literals
     * ("..." ^ "..."), and a parenthesised string or string-concat invoked
     * on the spot, two joined strings called at once. Both are how a planted script hides the
     * name of what it runs from a plain-text search.
     *
     * @param array|null                   $tokens token_get_all output
     * @param callable(string, int): void  $add
     */
    private static function obfuscatedCalls(?array $tokens, int $count, callable $add): void
    {
        if ($tokens === null) {
            return;
        }
        $next = static function (int $i) use ($tokens, $count): int {
            for ($j = $i + 1; $j < $count; $j++) {
                if (!(is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE)) {
                    return $j;
                }
            }

            return -1;
        };
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            // "A" ^ "B": a XOR of two string literals.
            if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                $op = $next($i);
                if ($op !== -1 && $tokens[$op] === '^') {
                    $rhs = $next($op);
                    if ($rhs !== -1 && is_array($tokens[$rhs]) && $tokens[$rhs][0] === T_CONSTANT_ENCAPSED_STRING) {
                        $add('xor_strings', (int) $t[2]);
                    }
                }
            }
            // ( <strings and dots/XOR only> ) ( : a literal expression called at once.
            if ($t === '(') {
                $depth = 1;
                $onlyLiterals = true;
                $seenString = false;
                $line = 0;
                for ($j = $i + 1; $j < $count && $depth > 0; $j++) {
                    $u = $tokens[$j];
                    if ($u === '(') {
                        $depth++;
                        $onlyLiterals = false;
                    } elseif ($u === ')') {
                        $depth--;
                        if ($depth === 0) {
                            $after = $next($j);
                            if ($seenString && $onlyLiterals && $after !== -1 && $tokens[$after] === '(') {
                                $add('string_call', $line);
                            }
                            break;
                        }
                    } elseif (is_array($u)) {
                        if ($u[0] === T_CONSTANT_ENCAPSED_STRING) {
                            $seenString = true;
                            $line = $line ?: (int) $u[2];
                        } elseif ($u[0] !== T_WHITESPACE) {
                            $onlyLiterals = false;
                        }
                    } elseif ($u !== '.' && $u !== '^') {
                        $onlyLiterals = false;
                    }
                }
            }
        }
    }

    /**
     * What malware does with those pieces: run decoded text, run what a
     * request sent, act as a file manager outside WordPress, or fetch from a
     * server without WordPress's HTTP API. Follows one step of assignment
     * ($a = decoded text, then a later statement runs $a), which is
     * how most shells split the call to dodge single-line patterns.
     *
     * @return array<string, int[]>
     */
    private static function phpCombinations(string $content, ?array $tokens = null): array
    {
        if ($tokens === null && func_num_args() < 2) {
            $tokens = self::tokens($content);
        }
        if ($tokens === null) {
            return array();
        }
        $signals = array();
        $add = static function (string $signal, int $line) use (&$signals): void {
            if (!isset($signals[$signal])) {
                $signals[$signal] = array();
            }
            if (count($signals[$signal]) < 5 && !in_array($line, $signals[$signal], true)) {
                $signals[$signal][] = $line;
            }
        };

        $decodedVars = array();
        $inputVars = array();
        $urlVars = array();
        $shell = array();
        $shellLine = 0;
        $readsInput = false;
        $guarded = false;
        $wordpress = false;
        $wpRemote = false;
        $fetches = array();
        // Families (1.3.1): what a file does as a whole.
        $fetchedVars = array();
        $checks = false;
        $adminLiteral = false;
        $userAgent = false;
        $referer = false;
        $botLiteral = false;
        $redirects = array();
        $remoteAny = array();
        $createsUser = 0;
        $uploads = 0;
        $preamble = array();
        $logins = array();
        $searchReferrer = false;
        // Variables given a request field directly (assigned straight from one), never
        // through a closure or a second step: what a planted script calls.
        $directVars = array();
        // Variables holding the name of a function that runs commands or
        // decodes (a name pieced together from strings), called later through the variable.
        $runnerVars = array();
        $decoderVars = array();

        foreach (self::statements($tokens) as $statement) {
            $runs = false;
            $runsCode = false;
            $runLine = 0;
            $decodes = false;
            $input = false;
            $url = false;
            $fetchLine = 0;
            $variables = array();
            $line = 0;
            $direct = false;
            $closure = false;
            $varCall = false;
            $callback = false;
            $callbackInput = false;
            $includes = false;
            $writes = false;
            $mails = false;
            $extracts = false;
            $login = false;
            $chr = 0;
            $remote = false;
            $location = false;
            $n = count($statement);
            for ($k = 0; $k < $n; $k++) {
                $token = $statement[$k];
                if ($token === '`') {
                    $runs = true;
                    $runLine = $runLine ?: $line;
                    continue;
                }
                // A superglobal named by joined string literals: a request field with its name built at run time.
                if ($token === '$' && self::builtSuperglobal($statement, $k)) {
                    $input = $direct = true;
                    continue;
                }
                if (!is_array($token)) {
                    continue;
                }
                $line = $line ?: (int) $token[2];
                $id = $token[0];
                $text = $token[1];
                if ($id === T_EVAL) {
                    $runs = $runsCode = true;
                    $runLine = $runLine ?: (int) $token[2];
                } elseif ($id === T_VARIABLE) {
                    $variables[$text] = true;
                    if (in_array($text, self::INPUTS, true) || ($text === '$_SERVER' && self::serverHeader($statement, $k))
                        || ($text === '$GLOBALS' && in_array(strtoupper(self::indexLiteral($statement, $k)), array('_GET', '_POST', '_REQUEST', '_COOKIE', '_FILES'), true))) {
                        $input = true;
                        $direct = true;
                    }
                    if ((isset($runnerVars[$text]) || isset($decoderVars[$text])) && self::calledVariable($statement, $k)) {
                        if (isset($runnerVars[$text])) {
                            $runs = true;
                            $runsCode = $runsCode || self::listed($runnerVars[$text], self::EXECUTORS);
                            $runLine = $runLine ?: (int) $token[2];
                        } else {
                            $decodes = true;
                        }
                    }
                    // The function called is itself a request field, or text
                    // that came from one or was decoded, called directly or through a variable.
                    if ((in_array($text, self::INPUTS, true) || isset($directVars[$text]) || isset($decodedVars[$text])) && self::calledVariable($statement, $k)) {
                        $varCall = true;
                        $runLine = $runLine ?: (int) $token[2];
                    }
                } elseif ($id === T_FUNCTION || (defined('T_FN') && $id === constant('T_FN'))) {
                    $closure = true;
                } elseif (in_array($id, array(T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE), true)) {
                    $includes = true;
                    $runLine = $runLine ?: (int) $token[2];
                } elseif (in_array($id, array(T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE), true)) {
                    $literal = strtolower(ltrim($text, "'\""));
                    if (strpos($literal, 'http://') === 0 || strpos($literal, 'https://') === 0) {
                        $url = true;
                    }
                    $bare = trim($literal, "'\"");
                    $adminLiteral = $adminLiteral || $bare === 'administrator';
                    $userAgent = $userAgent || $bare === 'http_user_agent';
                    $referer = $referer || $bare === 'http_referer';
                    $searchReferrer = $searchReferrer || (strlen($bare) < 200 && (bool) preg_match(self::SEARCH_REFERRERS, $bare));
                    $botLiteral = $botLiteral || (strlen($bare) < 200 && (bool) preg_match(self::SEARCH_BOTS, $bare));
                    $location = $location || strpos($bare, 'location:') === 0;
                    $input = $input || self::listed($bare, self::REQUEST_BODY);
                    if ($id === T_CONSTANT_ENCAPSED_STRING && strlen($text) > 2) {
                        $hidden = self::hiddenName($text);
                        if ($hidden !== '') {
                            $add($hidden, (int) $token[2]);
                        }
                    }
                    if (in_array(trim($literal, "'\""), array('abspath', 'wpinc'), true)) {
                        $guarded = $guarded || self::insideDefined($statement, $k);
                    }
                } elseif (self::isName($id)) {
                    $name = self::calledFunction($statement, $k);
                    if ($name === null) {
                        continue;
                    }
                    $lower = strtolower(ltrim($name, chr(92)));
                    $position = self::callback($lower);
                    if ($position !== null && self::argumentIsInput($statement, $k, $position, $directVars)) {
                        $callbackInput = true; // the callable itself comes from the request
                    }
                    if (in_array($lower, array('add_filter', 'add_action', 'remove_filter', 'remove_action', 'remove_all_filters', 'remove_all_actions'), true)) {
                        // Another file hooking OwnerTrail's own filters (open every
                        // area, skip a plugin) can switch the checks off quietly.
                        $hookName = self::argumentToken($statement, $k, 0);
                        if (is_array($hookName) && $hookName[0] === T_CONSTANT_ENCAPSED_STRING && stripos(trim($hookName[1], "'\""), 'ownertrail') === 0) {
                            $add('ownertrail_hook', (int) $token[2]);
                        }
                    }
                    if ($position !== null) {
                        // A runner passed by name to a callback function, as a string or a variable.
                        $callable = self::argumentToken($statement, $k, $position);
                        $called = '';
                        if (is_array($callable) && $callable[0] === T_CONSTANT_ENCAPSED_STRING) {
                            $called = strtolower(trim($callable[1], "'\""));
                        } elseif (is_array($callable) && $callable[0] === T_VARIABLE && isset($runnerVars[$callable[1]])) {
                            $called = $runnerVars[$callable[1]];
                        }
                        if (self::listed($called, self::RUNNERS)) {
                            $runs = true;
                            $runsCode = $runsCode || self::listed($called, self::EXECUTORS);
                            $runLine = $runLine ?: (int) $token[2];
                        }
                    }
                    // Request headers read another way: getenv('HTTP_X'), getallheaders().
                    if (in_array($lower, array('getallheaders', 'apache_request_headers'), true)) {
                        $input = $direct = true;
                    } elseif ($lower === 'getenv') {
                        $argument = self::argumentToken($statement, $k, 0);
                        if (is_array($argument) && $argument[0] === T_CONSTANT_ENCAPSED_STRING && stripos(trim($argument[1], "'\""), 'http_') === 0) {
                            $input = $direct = true;
                        }
                    }
                    if (in_array($lower, self::CHECKS, true)) {
                        $checks = true;
                    }
                    if ($lower === 'chr') {
                        $chr++;
                    } elseif ($lower === 'preg_replace' && self::evalModifier($statement, $k)) {
                        $add('preg_code', (int) $token[2]);
                    } elseif (in_array($lower, array('file_put_contents', 'fwrite', 'fputs'), true)) {
                        $writes = true;
                    } elseif ($lower === 'mail') {
                        $mails = true;
                    } elseif ($lower === 'extract' || ($lower === 'parse_str' && self::argumentToken($statement, $k, 1) === null)) {
                        // parse_str($q, $into) fills an array (Plugin Check fills $_GET
                        // with it); only the one-argument form makes variables.
                        $extracts = true;
                    } elseif (in_array($lower, array('wp_set_auth_cookie', 'wp_set_current_user'), true)) {
                        $login = true;
                    } elseif (in_array($lower, array('wp_create_user', 'wp_insert_user'), true)) {
                        $createsUser = $createsUser ?: (int) $token[2];
                    } elseif ($lower === 'move_uploaded_file') {
                        $uploads = $uploads ?: (int) $token[2];
                    } elseif (in_array($lower, array('wp_redirect', 'wp_safe_redirect'), true)) {
                        $location = true;
                    } elseif (in_array($lower, array('error_reporting', 'set_time_limit', 'ignore_user_abort', 'ini_set'), true)) {
                        $preamble[$lower] = (int) $token[2];
                    }
                    if (self::listed($lower, self::REMOTE_READS)) {
                        $remote = true;
                        $remoteAny[] = (int) $token[2];
                    }
                    if (self::listed($lower, self::DECODERS)) {
                        $decodes = true;
                    } elseif (self::listed($lower, self::RUNNERS)) {
                        $runs = true;
                        $runsCode = $runsCode || self::listed($lower, self::EXECUTORS);
                        $runLine = $runLine ?: (int) $token[2];
                    } elseif (in_array($lower, self::FILE_MANAGER_FUNCTIONS, true)) {
                        $shell[$lower] = true;
                        $shellLine = $shellLine ?: (int) $token[2];
                    }
                    if (self::listed($lower, self::RAW_FETCH) || $lower === 'file_get_contents' || $lower === 'fopen') {
                        $fetchLine = $fetchLine ?: (int) $token[2];
                        if (self::listed($lower, self::RAW_FETCH)) {
                            $fetches[] = (int) $token[2];
                        }
                    }
                    if (strpos($lower, 'wp_remote_') === 0 || strpos($lower, 'wp_safe_remote_') === 0) {
                        $wpRemote = true;
                    }
                    if (preg_match(self::WP_CALL, $lower)) {
                        $wordpress = true;
                    }
                }
            }

            // One step of data flow: what a variable was given earlier.
            $fetched = false;
            foreach (array_keys($variables) as $variable) {
                $decodes = $decodes || isset($decodedVars[$variable]);
                $input = $input || isset($inputVars[$variable]);
                $url = $url || isset($urlVars[$variable]);
                $fetched = $fetched || isset($fetchedVars[$variable]);
            }
            $readsInput = $readsInput || $input;
            $target = self::assignedVariable($statement);
            if ($target !== null && $closure) {
                $target = null; // a closure is code written in the file, not data from a request
            }
            if ($target !== null && $direct) {
                $directVars[$target] = true;
            }
            if ($target !== null) {
                $pieces = self::assignedLiteral($statement);
                if ($pieces !== null) {
                    $value = strtolower(implode('', $pieces));
                    if (self::listed($value, self::RUNNERS)) {
                        $runnerVars[$target] = $value;
                        if (count($pieces) > 1) {
                            $add('hidden_function_name', max(1, $line)); // a name split into pieces
                        }
                    } elseif (self::listed($value, self::DECODERS)) {
                        $decoderVars[$target] = true;
                    }
                }
            }
            if ($target !== null) {
                if ($decodes) {
                    $decodedVars[$target] = true;
                }
                if ($input) {
                    $inputVars[$target] = true;
                }
                if ($url) {
                    $urlVars[$target] = true;
                }
                if ($remote) {
                    $fetchedVars[$target] = true;
                }
            }

            // Statement-level families.
            if ($varCall) {
                $add('dynamic_call_input', $runLine ?: max(1, $line));
            }
            if ($callbackInput) {
                $add('callback_input', max(1, $line));
            }
            if ($includes && $input) {
                $add('include_input', max(1, $line));
            }
            if (($runsCode || $includes || $varCall) && ($fetched || $remote)) {
                $add('runs_remote', max(1, $line)); // run what was just fetched from another server
            }
            if ($writes && $input) {
                $add('write_input', max(1, $line));
            }
            if ($mails && $input) {
                $add('mailer_input', max(1, $line));
            }
            if ($extracts && $input) {
                $add('extract_input', max(1, $line));
            }
            if ($login && $input) {
                $logins[] = max(1, $line); // judged at the end: a login plugin checks something first
            }
            if ($chr >= 8) {
                $add('chr_chain', max(1, $line));
            }
            if ($location) {
                $redirects[] = max(1, $line);
            }

            $runLine = $runLine ?: max(1, $line);
            if ($runsCode && $decodes) {
                $add('runs_decoded', $runLine);
            }
            if ($runs && $input) {
                $add('runs_input', $runLine);
            }
            // A literal address alone is an ordinary feed; one built from a variable is a C2 pattern.
            unset($variables[(string) $target]);
            if ($fetchLine > 0 && $url && count($variables) > 0) {
                $fetches[] = $fetchLine;
            }
        }

        if ($readsInput && count($shell) >= 4 && !$guarded && !$wordpress) {
            $add('file_manager_calls', $shellLine);
        }
        // File-level families: what the October 2026 loader did, and the
        // planted code most often found in themes' functions.php.
        if ($uploads > 0 && $readsInput && !$checks) {
            $add('uploader', $uploads);
        }
        if ($logins !== array() && !$checks) {
            $add('unchecked_login', min($logins));
        }
        if ($createsUser > 0 && $adminLiteral && !$checks) {
            $add('admin_creator', $createsUser);
        }
        if ($userAgent && $botLiteral && ($remoteAny !== array() || $redirects !== array())) {
            $add('bot_cloaking', $remoteAny !== array() ? min($remoteAny) : min($redirects));
        }
        if ($referer && $searchReferrer && $redirects !== array()) {
            $add('search_redirect', min($redirects));
        }
        if (count($preamble) >= 3 && isset($preamble['set_time_limit'])) {
            $add('runner_preamble', min($preamble));
        }
        if ($fetches !== array() && !$wpRemote) {
            foreach (array_unique($fetches) as $fetch) {
                $add('remote_fetch_raw', $fetch);
            }
        }

        return $signals;
    }

    /**
     * JavaScript malware: decoded text run as code, directly, through Function or a timer;
     * long character-code chains; a script tag built from decoded text;
     * a card skimmer sending checkout fields away; a crypto miner.
     *
     * @return array<string, int[]>
     */
    public static function jsSignals(string $bytes): array
    {
        $signals = array();
        $line = static function (string $bytes, int $offset): array {
            return array(substr_count($bytes, "\n", 0, $offset) + 1);
        };
        if (preg_match_all('/\b([A-Za-z]+)\s*\(\s*(?:atob|unescape|decodeURIComponent|String\.fromCharCode|window\.atob)\s*\(/', $bytes, $runs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($runs as $run) {
                if (self::listed($run[1][0], self::JS_RUNNERS)) {
                    $signals['js_runs_decoded'] = $line($bytes, (int) $run[0][1]);
                    break;
                }
            }
        }
        if (preg_match('/String\.fromCharCode\s*\(\s*(\d+\s*,\s*){40,}/', $bytes, $m, PREG_OFFSET_CAPTURE)) {
            $signals['js_charcode_chain'] = $line($bytes, (int) $m[0][1]);
        }
        if (preg_match('/coinhive|coin-hive|cryptonight|coinimp|crypto-loot|webminepool|minero\.cc|deepminer/i', $bytes, $m, PREG_OFFSET_CAPTURE)) {
            $signals['js_miner'] = $line($bytes, (int) $m[0][1]);
        }
        if (preg_match('/createElement\s*\(\s*[\'"]script[\'"]\s*\)/', $bytes) && preg_match('/\.src\s*=\s*(atob|unescape|String\.fromCharCode|decodeURIComponent)\s*\(/', $bytes, $m, PREG_OFFSET_CAPTURE)) {
            $signals['js_injector'] = $line($bytes, (int) $m[0][1]);
        }
        // A skimmer reads a card field, encodes it and sends it, all in a few
        // lines; a big bundle merely containing those words somewhere is not one.
        if (preg_match_all('/cc_number|cardnumber|card[_-]number|cc_cid|cvv2?\b/i', $bytes, $cards, PREG_OFFSET_CAPTURE)) {
            foreach ($cards[0] as $card) {
                $window = substr($bytes, max(0, (int) $card[1] - 400), 800);
                if (preg_match('/\b(atob|btoa)\s*\(/', $window) && preg_match('/new\s+Image\s*\(\s*\)\s*\.src|sendBeacon\s*\(|new\s+WebSocket\s*\(/', $window)) {
                    $signals['js_skimmer'] = $line($bytes, (int) $card[1]);
                    break;
                }
            }
        }

        return $signals;
    }

    /** A string literal that spells a dangerous function name backwards, or hides it in escapes. */
    private static function hiddenName(string $text): string
    {
        $quote = $text[0] ?? '';
        $inner = strtolower(substr($text, 1, -1));
        if (self::listed(strrev($inner), self::HIDDEN_NAMES) && !self::listed($inner, self::HIDDEN_NAMES) && strlen($inner) > 3) {
            return 'reversed_name';
        }
        if ($quote === '"' && preg_match('/\\\\(x[0-9a-f]{2}|[0-7]{3})/i', $inner)) {
            $decoded = strtolower(stripcslashes($inner));
            if (self::listed($decoded, self::HIDDEN_NAMES) || (preg_match_all('/([a-z_][a-z0-9_]*)\(/', $decoded, $calls) && self::anyListed($calls[1], self::HIDDEN_NAMES))) {
                return 'hidden_function_name';
            }
        }

        return '';
    }

    /** Whether the variable at $k is called as a function, itself or one of its keys. */
    private static function calledVariable(array $statement, int $k): bool
    {
        $n = count($statement);
        $prev = $k - 1;
        while ($prev >= 0 && is_array($statement[$prev]) && $statement[$prev][0] === T_WHITESPACE) {
            $prev--;
        }
        if ($prev >= 0 && is_array($statement[$prev]) && in_array($statement[$prev][0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW), true)) {
            return false;
        }
        $j = $k + 1;
        while ($j < $n) {
            $t = $statement[$j];
            if (is_array($t) && $t[0] === T_WHITESPACE) {
                $j++;
                continue;
            }
            if ($t === '[') {
                $depth = 0;
                for (; $j < $n; $j++) {
                    $depth += $statement[$j] === '[' ? 1 : ($statement[$j] === ']' ? -1 : 0);
                    if ($depth === 0) {
                        break;
                    }
                }
                $j++;
                continue;
            }

            return $t === '(';
        }

        return false;
    }

    /** The first token of argument $position (0 = first) of the call at $k, or null. */
    private static function argumentToken(array $statement, int $k, int $position)
    {
        $n = count($statement);
        for ($j = $k + 1; $j < $n && $statement[$j] !== '('; $j++) {
        }
        $depth = 0;
        $argument = 0;
        for ($j++; $j < $n; $j++) {
            $t = $statement[$j];
            if ($t === '(' || $t === '[') {
                $depth++;
            } elseif ($t === ')' || $t === ']') {
                if ($depth === 0) {
                    return null;
                }
                $depth--;
            } elseif ($t === ',' && $depth === 0) {
                $argument++;
                if ($argument > $position) {
                    return null;
                }
            } elseif ($argument === $position && $depth === 0 && !(is_array($t) && $t[0] === T_WHITESPACE)) {
                return $t;
            }
        }

        return null;
    }

    /** The string literal in $var['...'] right after the variable at $k, or ''. */
    private static function indexLiteral(array $statement, int $k): string
    {
        $next = array();
        for ($j = $k + 1, $n = count($statement); $j < $n && count($next) < 2; $j++) {
            if (!(is_array($statement[$j]) && $statement[$j][0] === T_WHITESPACE)) {
                $next[] = $statement[$j];
            }
        }

        return count($next) === 2 && $next[0] === '[' && is_array($next[1]) && $next[1][0] === T_CONSTANT_ENCAPSED_STRING ? trim($next[1][1], "'\"") : '';
    }

    /** String literals inside ${...} that combine into the name of a request superglobal. */
    private static function builtSuperglobal(array $statement, int $k): bool
    {
        $n = count($statement);
        $j = $k + 1;
        while ($j < $n && is_array($statement[$j]) && $statement[$j][0] === T_WHITESPACE) {
            $j++;
        }
        if ($j >= $n || $statement[$j] !== '{') {
            return false;
        }
        $name = '';
        for ($j++; $j < $n && $statement[$j] !== '}'; $j++) {
            if (is_array($statement[$j]) && $statement[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
                $name .= trim($statement[$j][1], "'\"");
            }
        }

        return in_array(strtoupper($name), array('_GET', '_POST', '_REQUEST', '_COOKIE', '_FILES', '_SERVER'), true);
    }

    /**
     * The pieces of a plain string assignment (literals joined with dots), or null
     * when the right-hand side is anything but literals joined with dots.
     *
     * @return string[]|null
     */
    private static function assignedLiteral(array $statement): ?array
    {
        $pieces = null;
        foreach ($statement as $t) {
            if ($pieces === null) {
                if ($t === '=') {
                    $pieces = array();
                }
                continue;
            }
            if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                $pieces[] = trim($t[1], "'\"");
            } elseif ($t !== '.' && $t !== ';' && !(is_array($t) && $t[0] === T_WHITESPACE)) {
                return null;
            }
        }

        return $pieces === null || $pieces === array() ? null : $pieces;
    }

    /** Whether the callable argument at $position (0 = first) is a request field, or a variable given one directly. */
    private static function argumentIsInput(array $statement, int $k, int $position, array $directVars): bool
    {
        $n = count($statement);
        for ($j = $k + 1; $j < $n && $statement[$j] !== '('; $j++) {
        }
        $depth = 0;
        $argument = 0;
        for ($j++; $j < $n; $j++) {
            $t = $statement[$j];
            if ($t === '(' || $t === '[') {
                $depth++;
            } elseif ($t === ')' || $t === ']') {
                if ($depth === 0) {
                    return false;
                }
                $depth--;
            } elseif ($t === ',' && $depth === 0) {
                $argument++;
                if ($argument > $position) {
                    return false;
                }
            } elseif ($argument === $position && $depth === 0 && is_array($t) && $t[0] !== T_WHITESPACE) {
                return $t[0] === T_VARIABLE && (in_array($t[1], self::INPUTS, true) || isset($directVars[$t[1]]));
            }
        }

        return false;
    }

    /** preg_replace with the /e modifier: the pattern runs its replacement as PHP. */
    private static function evalModifier(array $statement, int $k): bool
    {
        for ($j = $k + 1, $n = count($statement); $j < $n; $j++) {
            if (is_array($statement[$j]) && $statement[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
                $pattern = substr($statement[$j][1], 1, -1);
                if ($pattern === '') {
                    return false;
                }
                $delimiter = $pattern[0];
                $end = strrpos($pattern, $delimiter === '(' ? ')' : ($delimiter === '{' ? '}' : $delimiter));

                return $end !== false && $end > 0 && strpos(substr($pattern, $end + 1), 'e') !== false;
            }
            if ($statement[$j] === ',' || $statement[$j] === ')') {
                return false;
            }
        }

        return false;
    }

    /**
     * Splits tokens into statements at ;, { and }, so "in the same
     * statement" means what a reader would expect.
     *
     * @return array<int, array> lists of tokens
     */
    private static function statements(array $tokens): array
    {
        $out = array();
        $current = array();
        foreach ($tokens as $token) {
            if ($token === ';' || $token === '{' || $token === '}' || (is_array($token) && in_array($token[0], array(T_OPEN_TAG, T_CLOSE_TAG), true))) {
                if ($current !== array()) {
                    $out[] = $current;
                }
                $current = array();
                continue;
            }
            if (is_array($token) && in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML), true)) {
                continue;
            }
            $current[] = $token;
        }
        if ($current !== array()) {
            $out[] = $current;
        }

        return $out;
    }

    /** "$x = ..." at the start of a statement: the variable assigned, or null. */
    private static function assignedVariable(array $statement): ?string
    {
        if (isset($statement[0], $statement[1]) && is_array($statement[0]) && $statement[0][0] === T_VARIABLE && $statement[1] === '=') {
            return (string) $statement[0][1];
        }
        if (isset($statement[0], $statement[1]) && is_array($statement[0]) && $statement[0][0] === T_VARIABLE && is_array($statement[1]) && in_array($statement[1][0], array(T_CONCAT_EQUAL), true)) {
            return (string) $statement[0][1];
        }

        return null;
    }

    /** A request header read from the server array, which the client chooses. */
    private static function serverHeader(array $statement, int $k): bool
    {
        if (!isset($statement[$k + 1], $statement[$k + 2]) || $statement[$k + 1] !== '[' || !is_array($statement[$k + 2])) {
            return false;
        }

        return stripos(trim((string) $statement[$k + 2][1], "'\""), 'HTTP_') === 0;
    }

    /** Whether the literal at $k is the argument of defined(). */
    private static function insideDefined(array $statement, int $k): bool
    {
        for ($j = $k - 1; $j >= 0 && $j >= $k - 3; $j--) {
            if (is_array($statement[$j]) && strtolower((string) $statement[$j][1]) === 'defined') {
                return true;
            }
        }

        return false;
    }

    private static function isName(int $id): bool
    {
        return $id === T_STRING
            || (defined('T_NAME_FULLY_QUALIFIED') && $id === constant('T_NAME_FULLY_QUALIFIED'));
    }

    /**
     * The name of the built-in function called at $i, or null when the token
     * is not a call (a constant), or is a method, a static call or a
     * declaration. PHP 8 reads \name( as one token; the leading slash
     * changes nothing.
     */
    private static function calledFunction(array $tokens, int $i): ?string
    {
        $after = self::next($tokens, $i);
        if ($after === null || $tokens[$after] !== '(') {
            return null;
        }
        $before = self::previous($tokens, $i);
        if ($before !== null && is_array($tokens[$before]) && in_array($tokens[$before][0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW), true)) {
            return null;
        }
        if ($before !== null && defined('T_NULLSAFE_OBJECT_OPERATOR') && is_array($tokens[$before]) && $tokens[$before][0] === constant('T_NULLSAFE_OBJECT_OPERATOR')) {
            return null;
        }

        return ltrim((string) $tokens[$i][1], chr(92));
    }

    private static function next(array $tokens, int $from): ?int
    {
        $count = count($tokens);
        for ($j = $from + 1; $j < $count; $j++) {
            if (!is_array($tokens[$j]) || !in_array($tokens[$j][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                return $j;
            }
        }

        return null;
    }

    private static function previous(array $tokens, int $from): ?int
    {
        for ($j = $from - 1; $j >= 0; $j--) {
            if (!is_array($tokens[$j]) || !in_array($tokens[$j][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) {
                return $j;
            }
        }

        return null;
    }

    /**
     * Line of the first directive that switches PHP on, or null.
     *
     * Plugins ship .htaccess files that deny access to a folder; those are
     * fine. One that sets a PHP handler, forces a type to PHP, turns the
     * engine on, or allows PHP files inside a FilesMatch block is what the
     * droppers planted: it makes PHP run in a folder where the parent turned
     * it off. A MultiPHP line ("AddHandler application/x-httpd-ea-php74
     * .php") is counted too: in a subfolder it switches PHP back on just the
     * same. The root .htaccess, where that line is normal, is R9's to read,
     * not this.
     */
    public static function htaccessEnablesPhp(string $content): ?int
    {
        $lines = preg_split('/\r\n|\r|\n/', $content);
        $phpBlock = false;
        foreach (is_array($lines) ? $lines : array() as $i => $raw) {
            $line = trim($raw);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^<(FilesMatch|Files)\s+(.+)>$/i', $line, $m)) {
                $phpBlock = (bool) preg_match('/ph(p|t|ar)|\.inc/i', $m[2]);
                continue;
            }
            if (preg_match('#^</(FilesMatch|Files)>#i', $line)) {
                $phpBlock = false;
                continue;
            }
            if (preg_match('/^(AddHandler|AddType)\s+(\S+)/i', $line, $m) && preg_match('/php|x-httpd/i', $m[2])) {
                return $i + 1;
            }
            if (preg_match('/^(SetHandler|ForceType)\s+["\']?([^"\'\s]+)/i', $line, $m) && preg_match('/php/i', $m[2])) {
                return $i + 1;
            }
            if (preg_match('/^php_(flag|value)\s+engine\s+(on|1|true)\b/i', $line)) {
                return $i + 1;
            }
            if ($phpBlock && preg_match('/^(Allow\s+from\s+all|Require\s+all\s+granted|Satisfy\s+any)\b/i', $line)) {
                return $i + 1;
            }
        }

        return null;
    }

    /**
     * A rule that denies every PHP file in the folder but grants one by name:
     * the attacker's .htaccess found on a cleaned site in October 2026
     * (`<FilesMatch "\.(php...)$"> Require all denied` then
     * `<Files "wp-tinymce.php"> Require all granted`). It keeps every other
     * PHP file out so its own planted script is the only one that runs.
     *
     * @return array{name: string, line: int}|null
     */
    public static function htaccessShield(string $content): ?array
    {
        $lines = preg_split('/\r\n|\r|\n/', $content);
        $block = null; // array{php: bool, name: string}
        $denies = false;
        $granted = null;
        foreach (is_array($lines) ? $lines : array() as $i => $raw) {
            $line = trim($raw);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^<(FilesMatch|Files)\s+["\']?([^"\'>]+)["\']?\s*>$/i', $line, $m)) {
                $block = array('match' => strtolower($m[1]) === 'filesmatch', 'pattern' => trim($m[2]), 'line' => $i + 1);
                continue;
            }
            if (preg_match('#^</(FilesMatch|Files)>#i', $line)) {
                $block = null;
                continue;
            }
            if ($block === null) {
                continue;
            }
            $deny = (bool) preg_match('/^(Require\s+all\s+denied|Deny\s+from\s+all)\b/i', $line);
            $allow = (bool) preg_match('/^(Require\s+all\s+granted|Allow\s+from\s+all)\b/i', $line);
            if ($deny && $block['match'] && preg_match('/ph(p|t|ar)/i', $block['pattern'])) {
                $denies = true;
            }
            if ($allow && !$block['match'] && preg_match('/\.(php\d?|phtml|phar)$/i', $block['pattern'])) {
                $granted = array('name' => basename($block['pattern']), 'line' => $block['line']);
            }
        }

        return $denies && $granted !== null ? $granted : null;
    }

    /**
     * Where the file a shield rule protects actually is, inside the
     * .htaccess file's folder: relative paths, a few at most.
     *
     * @return string[]
     */
    public static function shieldTargets(string $htaccess, string $name): array
    {
        $base = realpath(dirname($htaccess));
        if ($base === false || $name === '' || strpos($name, '/') !== false) {
            return array();
        }
        $found = array();
        $seen = 0;
        try {
            $walk = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
                static function (\SplFileInfo $f): bool {
                    return !$f->isLink();
                }
            ));
            foreach ($walk as $file) {
                if (++$seen > 20000 || count($found) >= 5) {
                    break;
                }
                if ($file->isFile() && strcasecmp($file->getFilename(), $name) === 0) {
                    $found[] = ltrim(substr(str_replace(chr(92), '/', $file->getPathname()), strlen(str_replace(chr(92), '/', $base))), '/');
                }
            }
        } catch (\UnexpectedValueException $unreadable) {
            // A folder the web server cannot read: report what was seen.
        }

        return $found;
    }

    /** A backup copy of source: about.php.bak-old, functions.php.orig, header.php~. */
    public static function backupCopy(string $relative): bool
    {
        $name = strtolower(basename($relative));

        return (bool) preg_match('/\.(php\d?|phtml|inc)\.[^\/]+$/', $name)
            || (bool) preg_match('/\.(bak|orig|old|save|swp)([._-][^\/]*)?$/', $name)
            || substr($name, -1) === '~';
    }

    /** A theme's demo-import data: its sample-data folder, or a WordPress export (WXR). */
    private static function demoData(string $relative, string $bytes): bool
    {
        foreach (explode('/', strtolower($relative)) as $segment) {
            if (in_array($segment, self::DEMO_FOLDERS, true)) {
                return true;
            }
        }

        return self::extension($relative) === 'xml' && stripos($bytes, '<rss') !== false && stripos($bytes, 'wordpress.org/export') !== false;
    }

    /** "<?php" outside fenced or indented examples (Markdown, reST) or preformatted or code blocks (HTML). */
    private static function phpOutsideExamples(string $bytes, string $extension): bool
    {
        if ($extension === 'html' || $extension === 'htm') {
            $bytes = (string) preg_replace('#<(pre|code|textarea)\b.*?</\1>#is', '', $bytes);

            return stripos($bytes, '<?php') !== false;
        }
        $fence = null;
        foreach (preg_split('/\r\n|\r|\n/', $bytes) ?: array() as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line, $m)) {
                $fence = $fence === null ? $m[1] : ($fence === $m[1] ? null : $fence);
                continue;
            }
            if ($fence !== null || preg_match('/^(\t|    )/', $line) || preg_match('/`[^`]*<\?php[^`]*`/i', $line)) {
                continue; // inside an example
            }
            if (stripos($line, '<?php') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * True only when a languages/*.l10n.php file does nothing but return
     * an array literal, which is all WordPress writes into one. Anything
     * else in it (a call, a variable, an include) means it is not a
     * translation file, whatever its name.
     */
    public static function translationOnly(string $content): bool
    {
        if (!function_exists('token_get_all')) {
            return false; // cannot prove it, so it is not proven
        }
        $allowed = array(T_OPEN_TAG, T_RETURN, T_ARRAY, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_DOUBLE_ARROW, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT);
        $returns = 0;
        $first = true;
        foreach (token_get_all($content) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_STRING && in_array(strtolower($token[1]), array('null', 'true', 'false'), true)) {
                    continue;
                }
                if (!in_array($token[0], $allowed, true)) {
                    return false;
                }
                if ($first && $token[0] !== T_OPEN_TAG) {
                    return false; // anything before the opening tag is output
                }
                $first = false;
                $returns += (int) ($token[0] === T_RETURN);
                continue;
            }
            $first = false;
            // '.' joins literals: WordPress writes a plural as 'one' . " " . 'many'.
            if (!in_array($token, array('[', ']', '(', ')', ',', ';', '-', '.'), true)) {
                return false;
            }
        }

        return $returns === 1;
    }

    /**
     * Signals that count in $mode. LOOSE drops the single weak PHP signs
     * (one decoder, one run of built code, a long line), keeping decoder, runs_code and packed
     * only when all three are there together.
     *
     * @param array<string, int[]> $signals
     *
     * @return array<string, int[]>
     */
    public static function counted(array $signals, string $mode): array
    {
        if ($mode !== self::LOOSE) {
            return $signals;
        }
        $set = isset($signals['decoder'], $signals['runs_code'], $signals['packed']);
        $out = array();
        foreach ($signals as $signal => $lines) {
            if (in_array($signal, self::LOOSE_PHP, true) || in_array($signal, self::CRITICAL, true) || in_array($signal, self::HIGH, true) || in_array($signal, self::MEDIUM, true) || in_array($signal, self::LOW, true) || in_array($signal, self::INFO, true)
                || ($set && in_array($signal, self::HIGH_STRICT, true))) {
                $out[$signal] = $lines;
            }
        }

        return $out;
    }

    /** critical|high|medium|low|info|'' for a signal set, honouring $mode. */
    public static function severity(array $signals, string $mode): string
    {
        $keys = array_keys(self::counted($signals, $mode));
        if (array_intersect($keys, self::CRITICAL) !== array()) {
            return 'critical';
        }
        if (array_intersect($keys, self::HIGH) !== array() || array_intersect($keys, self::HIGH_STRICT) !== array()) {
            return 'high';
        }
        if (array_intersect($keys, self::MEDIUM) !== array() || array_intersect($keys, self::MEDIUM_STRICT) !== array()) {
            return 'medium';
        }
        if (array_intersect($keys, self::LOW) !== array()) {
            return 'low';
        }
        if (array_intersect($keys, self::INFO) !== array()) {
            return 'info';
        }

        return '';
    }

    /** Whether $name is on $list, a list of CRC32 checksums of lowercase names (see DECODERS). */
    public static function listed(string $name, array $list): bool
    {
        return in_array(hash('crc32b', strtolower($name)), $list, true);
    }

    /** Whether any of $names is on $list. */
    private static function anyListed(array $names, array $list): bool
    {
        foreach ($names as $name) {
            if (self::listed((string) $name, $list)) {
                return true;
            }
        }

        return false;
    }

    /** The position of the callable argument when $name is one of CALLBACKS, or null. */
    private static function callback(string $name): ?int
    {
        $key = hash('crc32b', strtolower($name));

        return isset(self::CALLBACKS[$key]) ? self::CALLBACKS[$key] : null;
    }

    /** What a signal means, for the Code screen, the history and emails. */
    public static function label(string $signal): string
    {
        $labels = array(
            'gzip_in_asset' => __('is compressed data posing as a stylesheet, script, image or font', 'ownertrail'),
            'php_in_media' => __('hides PHP code inside a file that should never contain any', 'ownertrail'),
            'php_in_asset' => __('mentions a PHP opening tag', 'ownertrail'),
            'polyglot' => __('starts like an image or font but carries PHP code', 'ownertrail'),
            'image_header_php' => __('is a PHP file disguised with an image or font header', 'ownertrail'),
            'decoder' => __('decodes hidden text (encoded or compressed)', 'ownertrail'),
            'runs_code' => __('runs code it builds while running', 'ownertrail'),
            'runs_decoded' => __('decodes hidden text and runs it', 'ownertrail'),
            'runs_input' => __('runs code or commands sent in a web request', 'ownertrail'),
            'file_manager_calls' => __('works as a file manager outside WordPress, the way remote control scripts do', 'ownertrail'),
            'remote_fetch_raw' => __('fetches from another server without WordPress\'s HTTP API', 'ownertrail'),
            'wrapper' => __('loads a file through a stream wrapper such as compress.zlib://', 'ownertrail'),
            'include_template' => __('loads a stylesheet or data file as PHP', 'ownertrail'),
            'ownertrail_hook' => __('changes how OwnerTrail itself behaves (hooks its filters or actions)', 'ownertrail'),
            'xor_strings' => __('builds a name or payload by XORing text, a way to hide what it runs', 'ownertrail'),
            'string_call' => __('calls a function whose name is a string pieced together on the spot', 'ownertrail'),
            'ini_prepend' => __('a .user.ini that runs a PHP file before every request (auto_prepend_file)', 'ownertrail'),
            'wrapper_literal' => __('names a compressed or archive stream (compress.zlib://, phar://) where code never belongs', 'ownertrail'),
            'include_asset' => __('loads a stylesheet, image or text file as PHP', 'ownertrail'),
            'disguised' => __('writes a PHP keyword in mixed case, a trick to get past scanners', 'ownertrail'),
            'nonascii_var' => __('uses variable names in non-Latin letters', 'ownertrail'),
            'packed' => __('holds a long encoded string', 'ownertrail'),
            'anon_class' => __('defines a class with no name', 'ownertrail'),
            'goto' => __('jumps with goto, rare outside obfuscated code', 'ownertrail'),
            'long_line' => __('has a line over 2,000 characters long', 'ownertrail'),
            'dropper_folder' => __('sits in a folder named the way malware droppers name theirs', 'ownertrail'),
            'hidden_folder' => __('sits in a hidden folder', 'ownertrail'),
            'dev_folder' => __('development files on a live site (not malware)', 'ownertrail'),
            'htaccess_shield' => __('blocks every PHP file in its folder except one named file, a common way to protect planted code', 'ownertrail'),
            'fake_translation' => __('is named like a translation file but holds code, not just strings', 'ownertrail'),
            'backup_source' => __('is PHP source readable as plain text (a backup copy)', 'ownertrail'),
            'docs_php' => __('shows PHP outside a code example in documentation', 'ownertrail'),
            'demo_data' => __('is demo import data; not needed on a live site', 'ownertrail'),
            'dynamic_call_input' => __('calls a function whose name comes from a web request or hidden text', 'ownertrail'),
            'callback_input' => __('hands a web request\'s value to a function that runs whatever it is given', 'ownertrail'),
            'preg_code' => __('uses a search-and-replace pattern that runs its result as PHP', 'ownertrail'),
            'hidden_function_name' => __('hides the name of a dangerous function in escaped text', 'ownertrail'),
            'reversed_name' => __('spells the name of a dangerous function backwards', 'ownertrail'),
            'chr_chain' => __('builds text one character code at a time, a way to hide what it says', 'ownertrail'),
            'uploader' => __('accepts file uploads with no WordPress login or permission check', 'ownertrail'),
            'admin_creator' => __('creates administrator accounts with no permission check', 'ownertrail'),
            'unchecked_login' => __('logs someone in from a value in a web request', 'ownertrail'),
            'bot_cloaking' => __('treats search engines differently from visitors (SEO spam cloaking)', 'ownertrail'),
            'search_redirect' => __('redirects visitors who arrive from a search engine', 'ownertrail'),
            'runs_remote' => __('fetches code from another server and runs it', 'ownertrail'),
            'include_input' => __('loads a file named in a web request', 'ownertrail'),
            'write_input' => __('writes a web request\'s content into a file', 'ownertrail'),
            'mailer_input' => __('sends email from a web request\'s values (a spam mailer)', 'ownertrail'),
            'extract_input' => __('turns every web request field into a variable', 'ownertrail'),
            'runner_preamble' => __('switches off errors and time limits the way remote control scripts start', 'ownertrail'),
            'js_runs_decoded' => __('decodes hidden text in JavaScript and runs it', 'ownertrail'),
            'js_charcode_chain' => __('builds JavaScript from long lists of character codes', 'ownertrail'),
            'js_miner' => __('mines cryptocurrency in visitors\' browsers', 'ownertrail'),
            'js_injector' => __('adds a script from a hidden address to the page', 'ownertrail'),
            'js_skimmer' => __('reads card fields and sends them somewhere (a card skimmer)', 'ownertrail'),
            'elfinder_tmb' => __('sits in a .tmb folder, which the elFinder file manager creates', 'ownertrail'),
            'md5_dat' => __('is a .dat file named like a hash, the way droppers store payloads', 'ownertrail'),
            'cache_lookalike' => __('sits in a folder dressed up as a cache', 'ownertrail'),
            'lookalike_name' => __('copies the name of a genuine file beside it, with a word added', 'ownertrail'),
            'htaccess_enables_php' => __('switches PHP back on for its folder', 'ownertrail'),
            'gitignore_payload' => __('is a .gitignore far larger than one ever is, or holds PHP', 'ownertrail'),
        );

        return isset($labels[$signal]) ? $labels[$signal] : $signal;
    }
}
