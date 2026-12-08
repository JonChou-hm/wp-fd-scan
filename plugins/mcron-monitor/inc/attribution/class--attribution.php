<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Works out which plugin, theme, mu-plugin or core file registered a cron hook's callbacks.
 *
 * "Which plugin scheduled this job?" is the question this plugin exists to answer, and the
 * cron option cannot answer it: it stores a hook name, a schedule and some arguments, and
 * nothing at all about who hooked a function to that name. The only place the answer exists is
 * $wp_filter at the moment the hook fires, which is why this class works from callbacks rather
 * than from the option.
 *
 * The class is split into a pure half and a WordPress-aware half on purpose. Everything that
 * turns a callback into a name, a filename, or a component is static and calls no WordPress
 * function, so it is unit-testable without a bootstrap; only the directory map and the two
 * resolve() entry points need a live install.
 *
 * Reflection is the expensive part - it opens files and can trigger autoloads - so the recorder
 * is expected to call signature() on every run and only call resolve() when the signature moved.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Attribution
{
	/**
	 * The content directory map for this install, built once per request.
	 *
	 * Cached because content_dirs() calls get_theme_root(), which runs two filters, and a cron
	 * request can resolve dozens of hooks.
	 *
	 * @var array|null
	 */
	protected $aDirs = null;

	/**
	 * Nothing to inject: the WordPress-aware methods read constants and globals directly.
	 *
	 * The no-argument signature is fixed - CRONMON_Main constructs this class before the store
	 * and the inspector are wired together, so it cannot be handed either of them.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function __construct()
	{
	}

	/**
	 * A stable, printable name for any callback WordPress will accept.
	 *
	 * Never throws and never returns an empty string: this runs inside the cron request, so a
	 * malformed callback must degrade to the word "unknown" rather than to an error that takes
	 * the whole cron run down.
	 *
	 * Closures deliberately collapse to the bare string 'Closure' with no object hash in it.
	 * spl_object_hash() would make every closure unique per request, and signature() would then
	 * change on every single cron run for any site that hooks a closure - which is most of them -
	 * forcing the expensive reflection path forever. The cost of this choice is that swapping one
	 * closure for another closure on the same hook is invisible to the signature.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mCallback Anything: a string, an array pair, an object, or junk.
	 * @return string Non-empty. 'unknown' when the value carries no usable identity.
	 */
	public static function callback_name($mCallback)
	{
		if($mCallback instanceof Closure)
		{
			return 'Closure';
		}

		if(is_string($mCallback))
		{
			// Covers both 'strlen' and the 'Class::method' string form, which is already the
			// shape this method returns for arrays, so it passes through untouched.
			return '' === trim($mCallback) ? 'unknown' : $mCallback;
		}

		if(is_array($mCallback) && isset($mCallback[0], $mCallback[1]) && is_string($mCallback[1]))
		{
			if(is_object($mCallback[0]))
			{
				return get_class($mCallback[0]).'::'.$mCallback[1];
			}

			if(is_string($mCallback[0]) && '' !== $mCallback[0])
			{
				return $mCallback[0].'::'.$mCallback[1];
			}

			return 'unknown';
		}

		if(is_object($mCallback) && method_exists($mCallback, '__invoke'))
		{
			return get_class($mCallback).'::__invoke';
		}

		return 'unknown';
	}

	/**
	 * The Reflector behind a callback, for resolve_callbacks(), so the callback-shape handling and
	 * the double exception guard exist in exactly one place.
	 *
	 * Every reflection call is guarded twice. ReflectionException is the expected failure - a
	 * function or method that no longer exists - and Throwable is the unexpected one: naming a
	 * class here can fire an autoloader, and an autoloader that fatals inside a cron request
	 * would kill every event queued behind this one. Attribution is a nice-to-have; the cron run
	 * is not.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mCallback Any callback shape.
	 * @return ReflectionFunctionAbstract|null Null when the callback cannot be reflected at all.
	 */
	protected static function reflect($mCallback)
	{
		try
		{
			if($mCallback instanceof Closure)
			{
				return new ReflectionFunction($mCallback);
			}

			$sClass  = '';
			$sMethod = '';

			if(is_array($mCallback) && isset($mCallback[0], $mCallback[1]) && is_string($mCallback[1]))
			{
				$sClass  = is_object($mCallback[0]) ? get_class($mCallback[0]) : (string) $mCallback[0];
				$sMethod = $mCallback[1];
			}
			elseif(is_object($mCallback) && method_exists($mCallback, '__invoke'))
			{
				$sClass  = get_class($mCallback);
				$sMethod = '__invoke';
			}
			elseif(is_string($mCallback) && false !== strpos($mCallback, '::'))
			{
				// Split before reflecting. new ReflectionFunction('Class::method') throws,
				// where new ReflectionMethod('Class', 'method') is exactly what is wanted.
				list($sClass, $sMethod) = explode('::', $mCallback, 2);
			}
			elseif(is_string($mCallback) && '' !== $mCallback)
			{
				return function_exists($mCallback) ? new ReflectionFunction($mCallback) : null;
			}
			else
			{
				return null;
			}

			if('' === $sClass || '' === $sMethod)
			{
				return null;
			}

			// method_exists() rather than a bare ReflectionMethod so the common "callback points
			// at a class from a deactivated plugin" case costs no exception.
			if(!method_exists($sClass, $sMethod))
			{
				return null;
			}

			return new ReflectionMethod($sClass, $sMethod);
		}
		catch(ReflectionException $oError)
		{
			return null;
		}
		catch(Throwable $oError)
		{
			return null;
		}
	}

	/**
	 * Maps an absolute file onto the content directory that contains it.
	 *
	 * Pure, and deliberately not reordering $aDirs: precedence is the caller's decision, first
	 * match wins, and content_dirs() relies on that to put wp-content/mu-plugins/vendor/ ahead
	 * of wp-content/mu-plugins/.
	 *
	 * The name is the first path segment below the matched directory, never a deeper one. That
	 * is what makes a callback living in wp-content/plugins/woocommerce/vendor/acme/queue.php
	 * report as WooCommerce instead of as "acme" - the site owner deactivates WooCommerce, not
	 * one of its Composer packages.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sFile Absolute filename, either slash flavour.
	 * @param array  $aDirs Ordered map of type => absolute directory.
	 * @return array array('type' => string, 'name' => string, 'path' => string). type is 'unknown'
	 *               when nothing matched, and 'path' is '' in that case too - never the absolute half.
	 */
	public static function file_component($sFile, $aDirs)
	{
		$sPath = str_replace('\\', '/', (string) $sFile);

		if('' === $sPath || !is_array($aDirs))
		{
			return array('type' => 'unknown', 'name' => '', 'path' => '');
		}

		foreach($aDirs as $sType => $sDir)
		{
			$sDir = (string) $sDir;

			if('' === trim($sDir))
			{
				continue;
			}

			// The trailing slash is the whole point: without it wp-content/plugins-mu/ is a
			// prefix match for wp-content/plugins and every mu-plugin is reported as a plugin.
			// trailingslashit() would do this, but it is a WordPress function and this method
			// has to stay callable without a bootstrap.
			$sNeedle = rtrim(str_replace('\\', '/', $sDir), '/').'/';

			// Case-insensitive because Windows hands back "C:\www" and "c:\www" from different
			// APIs for the same directory, and NTFS does not care which.
			if(0 !== stripos($sPath, $sNeedle))
			{
				continue;
			}

			$sRest  = substr($sPath, strlen($sNeedle));
			$iSlash = strpos($sRest, '/');

			return array(
				'type' => (string) $sType,
				'name' => false === $iSlash ? $sRest : substr($sRest, 0, $iSlash),
				// The whole path below the matched directory, e.g. "woocommerce/includes/class-wc-cron.php"
				// for a plugin file. This is what makes a callback's file printable on an admin screen at
				// all: the absolute half of $sPath, everything up to and including $sNeedle, is exactly the
				// server layout a wordpress.org reviewer looks for, and $sRest never carries it.
				'path' => $sRest,
			);
		}

		return array('type' => 'unknown', 'name' => '', 'path' => '');
	}

	/**
	 * The relative path this admin screen is allowed to print for a callback's file.
	 *
	 * Reuses file_component() rather than re-deriving the prefix match: that method already carries
	 * the ordering subtlety (longest path first within a family, ABSPATH last because it is a prefix
	 * of everything else), and a second implementation here would be a second chance to get it wrong.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sFile Absolute filename, either slash flavour, or '' when unknown.
	 * @param array  $aDirs Ordered map of type => absolute directory, from content_dirs().
	 * @return string The path below the matched content directory, e.g.
	 *                "woocommerce/includes/class-wc-cron.php". '' when the file is unknown or matches
	 *                no configured directory - never the absolute path.
	 */
	public static function relative_path($sFile, $aDirs)
	{
		if('' === (string) $sFile)
		{
			return '';
		}

		$aComponent = self::file_component($sFile, $aDirs);

		return 'unknown' === $aComponent['type'] ? '' : $aComponent['path'];
	}

	/**
	 * Maps a symlinked plugin's real file path back to its path under WP_PLUGIN_DIR.
	 *
	 * Reflection returns the resolved path, so a plugin symlinked into wp-content/plugins/ from
	 * elsewhere matches no content directory and reads as "unknown". Core records each such link
	 * in $GLOBALS['wp_plugin_paths'] (link dir => real dir) and plugin_basename() maps through it;
	 * this does the same, without WordPress, so file_component() sees the path WordPress sees.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sFile        Absolute filename, either slash flavour, or ''.
	 * @param array  $aPluginPaths $GLOBALS['wp_plugin_paths'], or anything else when unset.
	 * @return string The path under the link directory when $sFile sits under a real directory in
	 *                the map, otherwise $sFile unchanged.
	 */
	public static function unresolve_plugin_symlink($sFile, $aPluginPaths)
	{
		$sPath = str_replace('\\', '/', (string) $sFile);

		if('' === $sPath || !is_array($aPluginPaths))
		{
			return (string) $sFile;
		}

		// Longest real directory first, as plugin_basename() does with arsort(), so a link nested
		// inside another linked directory wins over its parent.
		arsort($aPluginPaths);

		foreach($aPluginPaths as $sDir => $sRealDir)
		{
			// The trailing slash keeps /srv/acme from matching /srv/acme-pro/; case-insensitive for
			// the same Windows reason as file_component().
			$sNeedle = rtrim(str_replace('\\', '/', (string) $sRealDir), '/').'/';

			if('/' !== $sNeedle && 0 === stripos($sPath, $sNeedle))
			{
				return rtrim(str_replace('\\', '/', (string) $sDir), '/').'/'.substr($sPath, strlen($sNeedle));
			}
		}

		return (string) $sFile;
	}

	/**
	 * A cheap identity for a set of callback names.
	 *
	 * Sorted before hashing so that a plugin loading in a different order - which happens on
	 * every activation and every must-use plugin change - does not read as "the callbacks
	 * changed". The recorder stores this and only pays for reflection when it moves.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aCallbackNames Strings from callback_name().
	 * @return string 32-character md5. Not a security hash; collisions here cost one stale
	 *                attribution row, so speed beats strength.
	 */
	public static function signature($aCallbackNames)
	{
		$aNames = array();

		foreach((array) $aCallbackNames as $mName)
		{
			$aNames[] = is_scalar($mName) ? (string) $mName : '';
		}

		sort($aNames, SORT_STRING);

		return md5(implode('|', $aNames));
	}

	/**
	 * The directory map for this install, in the order file_component() needs it.
	 *
	 * Longest path first within each family, and ABSPATH last because it is a prefix of
	 * everything else on a default install - listed earlier it would swallow every plugin.
	 *
	 * @since 1.0.0
	 *
	 * @return array Ordered map of type => absolute directory.
	 */
	public function content_dirs()
	{
		if(null !== $this->aDirs)
		{
			return $this->aDirs;
		}

		$aDirs = array();

		if(defined('WP_PLUGIN_DIR'))
		{
			$aDirs['plugin'] = WP_PLUGIN_DIR;
		}

		if(defined('WPMU_PLUGIN_DIR'))
		{
			// wp-content/mu-plugins/vendor/ is a real must-use layout (Composer-managed sites
			// autoload their mu-plugins from it), so it gets its own type - and it has to come
			// before the plain mu-plugins entry or it can never win.
			$aDirs['mu-vendor'] = WPMU_PLUGIN_DIR.'/vendor';
			$aDirs['mu-plugin'] = WPMU_PLUGIN_DIR;
		}

		if(function_exists('get_theme_root'))
		{
			$aDirs['theme'] = get_theme_root();
		}

		if(defined('WP_CONTENT_DIR'))
		{
			$aDirs['content'] = WP_CONTENT_DIR;
		}

		if(defined('ABSPATH'))
		{
			$aDirs['core'] = ABSPATH;
		}

		$this->aDirs = $aDirs;

		return $this->aDirs;
	}

	/**
	 * Resolves every callback currently registered on a hook.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHook Hook name.
	 * @return array array('callbacks' => string[], 'components' => string[], 'locations' => string[],
	 *               'signature' => string). All are empty when nothing is listening.
	 */
	public function resolve($sHook)
	{
		$aCallbacks = array();
		$oFilter    = isset($GLOBALS['wp_filter'][$sHook]) ? $GLOBALS['wp_filter'][$sHook] : null;

		if(is_object($oFilter) && isset($oFilter->callbacks) && is_array($oFilter->callbacks))
		{
			foreach($oFilter->callbacks as $aBucket)
			{
				foreach((array) $aBucket as $mEntry)
				{
					if(!is_array($mEntry) || !array_key_exists('function', $mEntry))
					{
						continue;
					}

					$aCallbacks[] = $mEntry['function'];
				}
			}
		}

		return $this->resolve_callbacks($aCallbacks);
	}

	/**
	 * Resolves an already-extracted list of raw callbacks.
	 *
	 * This is the real implementation; resolve() is the convenience wrapper. The recorder
	 * already walks $wp_filter to count callbacks, so it hands the list over rather than making
	 * this class walk the same structure a second time.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aCallbacks Raw callbacks, any shape.
	 * @return array array('callbacks' => string[], 'components' => string[], 'locations' => string[],
	 *               'signature' => string). 'locations' runs parallel to 'callbacks' - one entry per
	 *               name, "relative/path.php:123" when both the file and the line are known, or ''
	 *               when either is not.
	 */
	public function resolve_callbacks($aCallbacks)
	{
		$aDirs       = $this->content_dirs();
		$aNames      = array();
		$aComponents = array();
		$aLocations  = array();

		foreach((array) $aCallbacks as $mCallback)
		{
			$sName = self::callback_name($mCallback);

			// The recorder wraps every cron hook in an open and a close bracket. Reporting them
			// would make this plugin the owner of every event on the site.
			if(0 === strpos($sName, 'CRONMON_'))
			{
				continue;
			}

			// One reflect() for both the file and the line, not one per fact.
			// resolve_callbacks() also runs on the cron request path
			// (CRONMON_Recorder::resolve_components()), whose own docblock calls reflection
			// "the expensive path", so halving it here is not a cosmetic saving.
			$oRef  = self::reflect($mCallback);
			$sFile = (null !== $oRef && is_string($oRef->getFileName())) ? $oRef->getFileName() : '';

			if('' !== $sFile && $this->is_own_file($sFile))
			{
				continue;
			}

			// After is_own_file(), which compares against CRONMON_PLUGIN_DIR - itself a real path.
			$sFile = self::unresolve_plugin_symlink($sFile, $GLOBALS['wp_plugin_paths'] ?? null);

			$aNames[]   = $sName;
			$sComponent = $this->component_for($mCallback, $sFile, $aDirs);

			if(!in_array($sComponent, $aComponents, true))
			{
				$aComponents[] = $sComponent;
			}

			$sPath = self::relative_path($sFile, $aDirs);
			$iLine = (null !== $oRef && is_int($oRef->getStartLine()) && $oRef->getStartLine() > 0) ? $oRef->getStartLine() : 0;

			$aLocations[] = ('' !== $sPath && $iLine > 0) ? $sPath.':'.$iLine : '';
		}

		return array(
			'callbacks'  => $aNames,
			'components' => $aComponents,
			'locations'  => $aLocations,
			'signature'  => self::signature($aNames),
		);
	}

	/**
	 * The "type:name" component string for one callback.
	 *
	 * Query Monitor gets first refusal when it is installed. It already resolves component
	 * ownership, it tracks core's directory layout as that layout changes between releases, and
	 * deferring to it means two plugins on the same site give the site owner the same answer
	 * instead of two subtly different ones. WP Crontrol does the same thing for the same reason.
	 *
	 * It is never a dependency: any failure, and any install without it, falls straight through
	 * to the standalone path, which is the default and is fully functional on its own.
	 *
	 * @since 1.5.1
	 *
	 * @param mixed  $mCallback The raw callback, for Query Monitor.
	 * @param string $sFile     The callback's declaring file from reflect(), for the standalone path.
	 * @param array  $aDirs     The directory map from content_dirs().
	 * @return string "type:name", e.g. "plugin:woocommerce".
	 */
	protected function component_for($mCallback, $sFile, $aDirs)
	{
		$sComponent = $this->qm_component($mCallback);

		if('' !== $sComponent)
		{
			return $sComponent;
		}

		$aOut = self::file_component($sFile, $aDirs);

		return $aOut['type'].':'.$aOut['name'];
	}

	/**
	 * Asks Query Monitor who owns a callback.
	 *
	 * @since 1.5.1
	 *
	 * @param mixed $mCallback The raw callback.
	 * @return string "type:name", or '' when Query Monitor is absent or could not tell.
	 */
	protected function qm_component($mCallback)
	{
		if(!class_exists('QM_Util') || !method_exists('QM_Util', 'populate_callback'))
		{
			return '';
		}

		try
		{
			$aCallback = QM_Util::populate_callback(array('function' => $mCallback));

			// QM reports its own failures in an 'error' key rather than by throwing.
			if(!is_array($aCallback) || isset($aCallback['error']) || empty($aCallback['component']))
			{
				return '';
			}

			$oComponent = $aCallback['component'];

			if(!is_object($oComponent) || empty($oComponent->type))
			{
				return '';
			}

			// context is the slug ("woocommerce"); name is the display string ("Plugin: X").
			// The slug is what this plugin stores, so it is preferred.
			$sName = '';

			if(isset($oComponent->context) && is_string($oComponent->context))
			{
				$sName = $oComponent->context;
			}
			elseif(isset($oComponent->name) && is_string($oComponent->name))
			{
				$sName = $oComponent->name;
			}

			return (string) $oComponent->type.':'.$sName;
		}
		catch(Throwable $oError)
		{
			return '';
		}
	}

	/**
	 * Whether a file belongs to this plugin.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sFile Absolute filename.
	 * @return bool True when the file sits under CRONMON_PLUGIN_DIR. False when the constant is
	 *              undefined, so attribution degrades to "not ours" rather than fatalling.
	 */
	protected function is_own_file($sFile)
	{
		if(!defined('CRONMON_PLUGIN_DIR'))
		{
			return false;
		}

		$aOwn = self::file_component($sFile, array('self' => CRONMON_PLUGIN_DIR));

		return 'self' === $aOwn['type'];
	}
}
