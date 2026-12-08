<?php

namespace Builderius\Bundle\TemplateBundle\Cache;

use Builderius\Symfony\Component\Cache\Adapter\AbstractAdapter;
use Builderius\Symfony\Component\Cache\Marshaller\DefaultMarshaller;
use Builderius\Symfony\Component\Cache\PruneableInterface;
use Builderius\Symfony\Component\Cache\Traits\FilesystemTrait;

class BuilderiusPersistentObjectCache extends AbstractAdapter implements PruneableInterface
{
    use FilesystemTrait;

    /**
     * Where the site's own token lives, for a site that has no salts to borrow
     * one from. Autoloaded: this is read while WordPress is still loading
     * plugins, on every request.
     */
    public const TOKEN_OPTION = 'builderius_cache_path_token';

    public function __construct()
    {
        $this->marshaller = new DefaultMarshaller();
        parent::__construct();
        $this->init('', self::directory());
    }

    /**
     * Where the pool keeps its files.
     *
     * This directory lives under `uploads`, which every web server serves, and
     * the file names are not secret: Symfony names each one
     * `xxh128(static::class . $key)`, so anyone holding a copy of the plugin can
     * work out the path of any entry they can name. Most of what is in here is
     * public page HTML, but not all of it - the builder keeps its preview scratch
     * in the same pool, and that includes a developer's own PHP for data
     * variables, which is source code and may hold whatever they typed into it.
     *
     * Hence the segment. Apache and IIS are handled by the deny files that
     * Application::hardenCacheDirectory() writes, but nginx ignores `.htaccess`
     * entirely and OpenLiteSpeed ignores it unless configured to read it, and on
     * those servers the files are simply served as downloads. A path the attacker
     * cannot compute is what is left.
     *
     * Derived from the site's auth salt rather than stored in an option: no write,
     * nothing to lose, no failure mode where the token cannot be read and every
     * request invents a new directory. Rotating the salts orphans the cache once,
     * which is a thing that happens to caches.
     *
     * NOT Symfony's own namespace argument, which would be the obvious way to get
     * a subdirectory. The namespace is prepended to the stored key, and
     * `clear('published-')` compares that prefix against the key read back out of
     * each file - so a namespace would make every invalidation in the plugin match
     * nothing, silently. See PageCacheBehaviourTest, which is what would catch it.
     */
    public static function directory(): string
    {
        return sprintf(
            '%s/builderius/cache/persistent-objects/%s/',
            wp_upload_dir()['basedir'],
            self::pathSegment()
        );
    }

    /**
     * The unguessable part of the path, stable for the life of the site.
     *
     * Deliberately NOT wp_salt(), which is the obvious way to ask for this.
     * wp_salt() is pluggable, and wp-settings.php requires pluggable.php AFTER it
     * loads active plugins - so at the moment this pool is built, during the
     * plugin's own boot, the function does not exist yet. Asking for it there
     * silently took the fallback and every site shared one directory, which is
     * the thing this is meant to stop. Found by asserting the LIVE pool's
     * directory in PageCacheBehaviourTest rather than the value of a static call.
     *
     * The constants are read instead. wp-config.php defines them long before any
     * of this, and a site that has none has them generated into options, which
     * are readable here too - the kernel already reads one of its own while
     * booting.
     *
     * A fixed name is the last resort, and is no worse than the single shared
     * directory this replaces.
     */
    private static function pathSegment(): string
    {
        return self::segmentFor(self::secret());
    }

    /**
     * The directory segment a given secret produces.
     *
     * Separate from where the secret comes from, because those are two different
     * questions and only one of them can be asked of a site under test: the salt
     * constants are constants, and a test cannot undefine one.
     *
     * An empty secret means a site with no salts in wp-config.php and none in
     * options, which gets a fixed name - no worse than the single shared
     * directory this replaces.
     */
    public static function segmentFor(string $secret): string
    {
        return $secret === ''
            ? 'objects'
            : substr(hash_hmac('sha256', 'builderius-persistent-object-cache', $secret), 0, 16);
    }

    /**
     * Something secret and stable, from whichever source this site has.
     *
     * The salts come first because they cost nothing: wp-config.php defines them
     * long before any of this, and reading a constant touches no database.
     *
     * But a site need not have them, so the fallback is a token of our own,
     * minted once and autoloaded. The write happens on one request in the life of
     * the site, and if it cannot happen the segment falls back to a fixed name -
     * stable, and no worse than the single shared directory this replaces. What
     * must not happen is a different directory per request, and nothing here can
     * produce one.
     *
     * WordPress's OWN stored salts - the `auth_salt` and `nonce_salt` options it
     * mints lazily - were a source here too, between the constants and the token,
     * on the reasoning that borrowing an existing secret beats inventing one. It
     * was the wrong reasoning. An option that does not exist is not in
     * `alloptions`, so each one WordPress has not generated yet is a single-row
     * query, remembered only for the rest of the request: three queries per
     * request, measured, on a site with no salts in wp-config.php - and our own
     * token, which is autoloaded, was being consulted last. Borrowing is only
     * free when there is something to borrow.
     *
     * Rotating any of this orphans the cache once, which is a thing that happens
     * to caches - and the kernel removes the whole directory on the next version
     * change anyway.
     */
    private static function secret(): string
    {
        foreach (['AUTH_SALT', 'NONCE_SALT', 'AUTH_KEY'] as $constant) {
            if (defined($constant) && is_string(constant($constant)) && constant($constant) !== '') {
                return (string)constant($constant);
            }
        }

        if (!function_exists('get_option')) {
            return '';
        }

        $token = get_option(self::TOKEN_OPTION);
        if (is_string($token) && $token !== '') {
            return $token;
        }

        $token = bin2hex(random_bytes(16));
        if (!add_option(self::TOKEN_OPTION, $token, '', true)) {
            // Lost a race, or could not write. Re-reading settles the first; the
            // second takes the fixed name.
            $token = get_option(self::TOKEN_OPTION);
        }

        return is_string($token) && $token !== '' ? $token : '';
    }

    public function __serialize(): array
    {
        return [];
    }

    public function __unserialize(array $data): void
    {
        $this->__construct();
    }
}
