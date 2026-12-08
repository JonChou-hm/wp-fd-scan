<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Makes the copy of wp-config.php that goes into a backup safe to store off-site.
 *
 * The authentication keys and salts sign every login cookie, so they must never leave
 * the server. Their values are replaced with WordPress's own placeholder
 * ("put your unique phrase here"): on a restored site WordPress then generates fresh
 * keys by itself, and everyone simply logs in again. The rest of the file (database
 * details, table prefix, custom settings) is kept so a restore still works in one step.
 *
 * The file is read as PHP tokens, never executed, and the real values are never logged.
 * When a file cannot be cleaned with certainty, sanitize() returns null and the caller
 * leaves the file out of the backup.
 */
final class SWPB_Config_Sanitizer
{
    public const PLACEHOLDER = 'put your unique phrase here';

    /** Largest file that is treated as a config file (anything bigger is left out). */
    public const MAX_BYTES = 1048576;

    private const SECRET_NAMES = [
        'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
        'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT',
    ];

    /**
     * Other secrets that must stay unique per site, so they get a new random value instead
     * of the shared placeholder. WP_CACHE_KEY_SALT prefixes object cache keys (Redis,
     * Memcached); a placeholder there would let restored sites on one cache server share
     * entries. A new value only means the restored site starts with an empty cache.
     */
    private const RANDOMIZE_NAMES = ['WP_CACHE_KEY_SALT'];

    /**
     * Whether a file name is wp-config.php or a copy of it (wp-config.php.bak,
     * wp-config-old.php, …). The sample file only holds placeholders and is copied as is.
     */
    public static function is_config_file(string $name): bool
    {
        $name = strtolower($name);
        return strpos($name, 'wp-config') === 0 && $name !== 'wp-config-sample.php';
    }

    public static function is_available(): bool
    {
        return function_exists('token_get_all');
    }

    /**
     * Returns the file with every key and salt value replaced by the placeholder, or null
     * when that cannot be done safely.
     */
    public static function sanitize(string $source): ?string
    {
        if (!self::is_available()) {
            return null;
        }

        $tokens = token_get_all($source);
        $count = count($tokens);
        $out = '';
        $replaced = 0;
        $generated = [];
        $i = 0;

        while ($i < $count) {
            $end = self::secret_value_range($tokens, $i, $start, $name);
            if ($end !== null && $start !== null) {
                if (in_array($name, self::RANDOMIZE_NAMES, true)) {
                    // Hex only, so it is always safe inside a single-quoted PHP string.
                    $value = bin2hex(random_bytes(32));
                    $generated[] = $value;
                } else {
                    $value = self::PLACEHOLDER;
                    $replaced++;
                }
                // Keep the whitespace around the value; replace only the value itself.
                $last = $end - 1;
                while ($last >= $start && is_array($tokens[$last]) && $tokens[$last][0] === T_WHITESPACE) {
                    $last--;
                }
                $out .= self::text_range($tokens, $i, $start) . "'" . $value . "'" . self::text_range($tokens, $last + 1, $end);
                $i = $end;
                continue;
            }
            $out .= self::text($tokens[$i]);
            $i++;
        }

        if ($replaced > 0 || $generated) {
            $out = self::add_notice($out, $replaced > 0, (bool)$generated);
        }
        return self::is_clean($out, $generated) ? $out : null;
    }

    /**
     * If a define('NAME', value) or const NAME = value for a secret starts at $i, returns the
     * index just after its value, sets $start to the first token of the value and $found to
     * the constant's name.
     */
    private static function secret_value_range(array $tokens, int $i, ?int &$start, ?string &$found): ?int
    {
        $start = null;
        $found = null;
        $token = $tokens[$i];
        if (!is_array($token)) {
            return null;
        }

        if ($token[0] === T_STRING && strtolower(ltrim($token[1], '\\')) === 'define'
            || (defined('T_NAME_FULLY_QUALIFIED') && $token[0] === T_NAME_FULLY_QUALIFIED && strtolower($token[1]) === '\\define')) {
            $open = self::next_significant($tokens, $i + 1);
            if ($open === null || $tokens[$open] !== '(') {
                return null;
            }
            $name = self::next_significant($tokens, $open + 1);
            if ($name === null || !self::is_secret_name_literal($tokens[$name])) {
                return null;
            }
            $comma = self::next_significant($tokens, $name + 1);
            if ($comma === null || $tokens[$comma] !== ',') {
                return null;
            }
            $found = strtoupper(substr($tokens[$name][1], 1, -1));
            $start = self::next_significant($tokens, $comma + 1);
            return $start === null ? null : self::value_end($tokens, $start, [')', ',']);
        }

        if ($token[0] === T_CONST) {
            $name = self::next_significant($tokens, $i + 1);
            if ($name === null || !is_array($tokens[$name]) || $tokens[$name][0] !== T_STRING
                || !in_array(strtoupper($tokens[$name][1]), self::all_names(), true)) {
                return null;
            }
            $equals = self::next_significant($tokens, $name + 1);
            if ($equals === null || $tokens[$equals] !== '=') {
                return null;
            }
            $found = strtoupper($tokens[$name][1]);
            $start = self::next_significant($tokens, $equals + 1);
            return $start === null ? null : self::value_end($tokens, $start, [';', ',']);
        }

        return null;
    }

    /**
     * Index of the token that ends a value starting at $start: the first of $stops outside
     * any brackets. Returns null for a value that never ends (broken file).
     */
    private static function value_end(array $tokens, int $start, array $stops): ?int
    {
        $depth = 0;
        for ($j = $start, $count = count($tokens); $j < $count; $j++) {
            $t = $tokens[$j];
            if (is_array($t)) {
                continue;
            }
            if ($depth === 0 && in_array($t, $stops, true)) {
                return $j;
            }
            if ($t === '(' || $t === '[' || $t === '{') {
                $depth++;
            } elseif ($t === ')' || $t === ']' || $t === '}') {
                $depth--;
            }
        }
        return null;
    }

    private static function is_secret_name_literal($token): bool
    {
        if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
            return false;
        }
        return in_array(strtoupper(substr($token[1], 1, -1)), self::all_names(), true);
    }

    private static function all_names(): array
    {
        return array_merge(self::SECRET_NAMES, self::RANDOMIZE_NAMES);
    }

    private static function next_significant(array $tokens, int $from): ?int
    {
        for ($j = $from, $count = count($tokens); $j < $count; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $j;
        }
        return null;
    }

    /**
     * Final check on the result, independent of the token walk: every place that names a
     * secret as a define() argument or a const must now be followed by the placeholder, or
     * (for RANDOMIZE_NAMES) by a value generated in this run. Anything else (an unusual
     * syntax the walk did not recognise, or an original value) fails.
     *
     * @param string[] $generated Random values written by sanitize().
     */
    private static function is_clean(string $php, array $generated): bool
    {
        $allowed = [preg_quote(self::PLACEHOLDER, '/')];
        foreach (self::all_names() as $name) {
            $values = in_array($name, self::RANDOMIZE_NAMES, true) ? array_map('preg_quote', $generated) : $allowed;
            $value = $values ? '(?:' . implode('|', $values) . ')' : '(?!)';
            $mentions = preg_match_all('/([\'"])' . $name . '\1/i', $php)
                + preg_match_all('/\bconst\s+' . $name . '\b/i', $php);
            $cleaned = preg_match_all('/([\'"])' . $name . '\1\s*,\s*\'' . $value . '\'/i', $php)
                + preg_match_all('/\bconst\s+' . $name . '\s*=\s*\'' . $value . '\'/i', $php);
            if ($mentions !== $cleaned) {
                return false;
            }
            // Any other assignment to the name ("AUTH_SALT = '…'" in a const list, a variable
            // of that name, …) is treated as a value that was not cleaned.
            if (preg_match('/\b' . $name . '\s*=\s*+(?!\'' . $value . '\')/i', $php)) {
                return false;
            }
        }
        return true;
    }

    private static function add_notice(string $php, bool $keys, bool $cache_salt): string
    {
        $notice = "\n/*\n";
        if ($keys) {
            $notice .= " * seljeBackup: the authentication keys and salts in this backup copy were replaced\n"
                . " * with placeholders, so they are never stored outside your server. After a restore,\n"
                . " * paste new ones from https://api.wordpress.org/secret-key/1.1/salt/ over the eight\n"
                . " * lines below that say '" . self::PLACEHOLDER . "'. If you skip this, WordPress\n"
                . " * creates its own keys; either way everyone has to log in again.\n";
        }
        if ($cache_salt) {
            $notice .= ($keys ? " *\n * " : " * seljeBackup: ")
                . "WP_CACHE_KEY_SALT was given a new random value in this copy (the object\n"
                . " * cache simply starts empty after a restore).\n";
        }
        $notice .= " */\n";
        $count = 0;
        $result = preg_replace('/<\?php\b/', '<?php' . $notice, $php, 1, $count);
        return $count > 0 && is_string($result) ? $result : $php;
    }

    private static function text($token): string
    {
        return is_array($token) ? $token[1] : $token;
    }

    private static function text_range(array $tokens, int $from, int $to): string
    {
        $text = '';
        for ($j = $from; $j < $to; $j++) {
            $text .= self::text($tokens[$j]);
        }
        return $text;
    }
}
