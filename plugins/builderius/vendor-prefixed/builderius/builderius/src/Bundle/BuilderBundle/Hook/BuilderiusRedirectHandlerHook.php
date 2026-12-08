<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;
use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;

class BuilderiusRedirectHandlerHook extends AbstractFilter
{
    private const BUILDERIUS_PARAMETERS = [
        'builderius_inner_preview',
        'change_appl',
        'entity_id',
        'wrapper_id',
    ];

    private BuilderiusRuntimeObjectCache $cache;

    public function setCache(BuilderiusRuntimeObjectCache $cache): self
    {
        $this->cache = $cache;
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $location = $args[0] ?? '';
        
        if (empty($location) || !is_string($location)) {
            return $location;
        }

        // Get current builderius parameters from $_GET
        $builderiusParams = [];
        foreach (self::BUILDERIUS_PARAMETERS as $param) {
            if (isset($_GET[$param]) && !empty($_GET[$param])) {
                $builderiusParams[$param] = $_GET[$param];
            }
        }

        // If no builderius parameters present, return original location
        if (empty($builderiusParams)) {
            return $location;
        }

        // Check if we're in an iframe (builderius inner preview mode)
        $isInIframe = $this->isInIframe();
        
        // If we're in iframe with builderius parameters, handle redirect detection and blocking
        if ($isInIframe) {
            // Store redirect detection for this URL (any redirect attempt in iframe mode)
            $this->storeRedirectDetection($this->getCurrentUrlWithoutBuilderius());
            
            // Get current URL
            $currentUrl = $this->getCurrentUrl();
            
            // If redirecting to the same URL (or very similar), allow it
            if ($this->isSameUrl($location, $currentUrl)) {
                return $location;
            }
            
            // Check if redirect is to a different host or path - only then intervene
            $currentParsed = wp_parse_url($currentUrl);
            $redirectParsed = wp_parse_url($location);
            
            $currentHost = $currentParsed['host'] ?? '';
            $redirectHost = $redirectParsed['host'] ?? '';
            $currentPath = rtrim($currentParsed['path'] ?? '', '/');
            $redirectPath = rtrim($redirectParsed['path'] ?? '', '/');
            
            // Only prevent redirects to different hosts or significantly different paths
            if ($currentHost !== $redirectHost || 
                ($currentPath !== $redirectPath && !empty($redirectPath) && $redirectPath !== '/')) {
                // Return false to prevent the redirect entirely
                return false;
            }
            
            // For same host/path but different parameters, preserve builderius params
            return $this->preserveBuilderiusParametersInUrl($location, $builderiusParams);
        }

        // Parse the redirect URL
        $parsedUrl = wp_parse_url($location);
        
        // Get existing query parameters from redirect URL
        $existingParams = [];
        if (!empty($parsedUrl['query'])) {
            parse_str($parsedUrl['query'], $existingParams);
        }

        // Merge builderius parameters with existing ones (builderius params take precedence)
        $mergedParams = array_merge($existingParams, $builderiusParams);

        // Rebuild the URL with merged parameters
        $newQuery = http_build_query($mergedParams);
        
        // Reconstruct the URL
        $newLocation = '';
        if (!empty($parsedUrl['scheme'])) {
            $newLocation .= $parsedUrl['scheme'] . '://';
        }
        if (!empty($parsedUrl['host'])) {
            $newLocation .= $parsedUrl['host'];
        }
        if (!empty($parsedUrl['port'])) {
            $newLocation .= ':' . $parsedUrl['port'];
        }
        if (!empty($parsedUrl['path'])) {
            $newLocation .= $parsedUrl['path'];
        }
        if (!empty($newQuery)) {
            $newLocation .= '?' . $newQuery;
        }
        if (!empty($parsedUrl['fragment'])) {
            $newLocation .= '#' . $parsedUrl['fragment'];
        }

        return $newLocation;
    }

    /**
     * Check if the current request is in an iframe
     */
    private function isInIframe(): bool
    {
        return true;
        // Check for Sec-Fetch-Dest header (modern browsers)
        if (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'iframe') {
            return true;
        }

        // Check for Sec-Fetch-Mode header
        if (isset($_SERVER['HTTP_SEC_FETCH_MODE']) && $_SERVER['HTTP_SEC_FETCH_MODE'] === 'navigate') {
            // Additional check for iframe context
            if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] === 'same-origin') {
                return true;
            }
        }

        // Check HTTP Referer - if it exists and contains current domain, likely iframe
        if (isset($_SERVER['HTTP_REFERER']) && !empty($_SERVER['HTTP_REFERER'])) {
            $refererHost = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
            $currentHost = $_SERVER['HTTP_HOST'] ?? '';
            
            // If referer is from same host, likely iframe request
            if ($refererHost === $currentHost && isset($_GET['builderius_inner_preview'])) {
                return true;
            }
        }

        // Check for X-Requested-With header
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            return true;
        }

        // Fallback: if we have builderius inner preview params, assume iframe
        if (isset($_GET['builderius_inner_preview']) && isset($_GET['entity_id'])) {
            return true;
        }

        return false;
    }

    /**
     * Get the current URL
     */
    private function getCurrentUrl(): string
    {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        
        return $protocol . '://' . $host . $uri;
    }

    /**
     * Check if two URLs are essentially the same (ignoring parameter order)
     */
    private function isSameUrl(string $url1, string $url2): bool
    {
        $parsed1 = wp_parse_url($url1);
        $parsed2 = wp_parse_url($url2);
        
        // Compare scheme, host, port, and path
        $scheme1 = $parsed1['scheme'] ?? '';
        $scheme2 = $parsed2['scheme'] ?? '';
        $host1 = $parsed1['host'] ?? '';
        $host2 = $parsed2['host'] ?? '';
        $port1 = $parsed1['port'] ?? '';
        $port2 = $parsed2['port'] ?? '';
        $path1 = rtrim($parsed1['path'] ?? '', '/');
        $path2 = rtrim($parsed2['path'] ?? '', '/');
        
        if ($scheme1 !== $scheme2 || $host1 !== $host2 || $port1 !== $port2 || $path1 !== $path2) {
            return false;
        }
        
        // Compare query parameters (ignoring order)
        $params1 = [];
        $params2 = [];
        
        if (!empty($parsed1['query'])) {
            parse_str($parsed1['query'], $params1);
        }
        if (!empty($parsed2['query'])) {
            parse_str($parsed2['query'], $params2);
        }
        
        // Sort arrays for comparison
        ksort($params1);
        ksort($params2);
        
        return $params1 === $params2;
    }

    /**
     * Add builderius parameters to a URL
     */
    private function preserveBuilderiusParametersInUrl(string $url, array $builderiusParams): string
    {
        $parsedUrl = wp_parse_url($url);
        
        // Get existing query parameters
        $existingParams = [];
        if (!empty($parsedUrl['query'])) {
            parse_str($parsedUrl['query'], $existingParams);
        }

        // Merge builderius parameters with existing ones
        $mergedParams = array_merge($existingParams, $builderiusParams);

        // Rebuild the URL with merged parameters
        $newQuery = http_build_query($mergedParams);
        
        // Reconstruct the URL
        $newLocation = '';
        if (!empty($parsedUrl['scheme'])) {
            $newLocation .= $parsedUrl['scheme'] . '://';
        }
        if (!empty($parsedUrl['host'])) {
            $newLocation .= $parsedUrl['host'];
        }
        if (!empty($parsedUrl['port'])) {
            $newLocation .= ':' . $parsedUrl['port'];
        }
        if (!empty($parsedUrl['path'])) {
            $newLocation .= $parsedUrl['path'];
        }
        if (!empty($newQuery)) {
            $newLocation .= '?' . $newQuery;
        }
        if (!empty($parsedUrl['fragment'])) {
            $newLocation .= '#' . $parsedUrl['fragment'];
        }

        return $newLocation;
    }

    /**
     * Get current URL without builderius parameters (for applicant matching)
     */
    private function getCurrentUrlWithoutBuilderius(): string
    {
        $currentUrl = $this->getCurrentUrl();
        $parsedUrl = wp_parse_url($currentUrl);
        
        // Get query parameters and remove builderius ones
        $params = [];
        if (!empty($parsedUrl['query'])) {
            parse_str($parsedUrl['query'], $params);
            foreach (self::BUILDERIUS_PARAMETERS as $param) {
                unset($params[$param]);
            }
        }
        
        // Rebuild URL without builderius parameters
        $cleanUrl = '';
        if (!empty($parsedUrl['scheme'])) {
            $cleanUrl .= $parsedUrl['scheme'] . '://';
        }
        if (!empty($parsedUrl['host'])) {
            $cleanUrl .= $parsedUrl['host'];
        }
        if (!empty($parsedUrl['port'])) {
            $cleanUrl .= ':' . $parsedUrl['port'];
        }
        if (!empty($parsedUrl['path'])) {
            $cleanUrl .= $parsedUrl['path'];
        }
        if (!empty($params)) {
            $cleanUrl .= '?' . http_build_query($params);
        }
        if (!empty($parsedUrl['fragment'])) {
            $cleanUrl .= '#' . $parsedUrl['fragment'];
        }
        
        return $cleanUrl;
    }

    /**
     * Store redirect detection for a specific URL
     */
    private function storeRedirectDetection(string $url): void
    {
        $transientKey = 'builderius_redirect_detected_' . md5($url);
        // Store for 1 minute - enough time for user to navigate and see the notice
        set_transient($transientKey, true, 300);
    }

    /**
     * Check if redirect was detected for a specific URL
     */
    public static function wasRedirectDetected(string $url): bool
    {
        $transientKey = 'builderius_redirect_detected_' . md5($url);

        return get_transient($transientKey) !== false;
    }
}