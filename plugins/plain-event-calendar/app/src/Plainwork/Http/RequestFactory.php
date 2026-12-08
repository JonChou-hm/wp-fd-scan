<?php

namespace Plainwork\Http;

use Plainwork\Http\Request;
use Plainwork\Http\Href;
use Plainwork\Http\Router;

class RequestFactory
{
    public $href = Href::class;
    public $router = Router::class;
    private string $passParamPrefix = '-';
    private string $tempParamSuffix = '-';

    public function to(Request $req, string $path, array $params = []): ?Request
    {
        $path = trim($path, '/');
        $pathArray = strlen($path) ? explode('/', $path) : [];

        $parent = $ret = null;
        $path_ = null;

        while ($pathArray) {
            $p = array_shift($pathArray);
            if ('.' === $p) {
                $parent = $req;
            } elseif ('..' === $p) {
                $parent = $parent ? $parent->getParent() : $req->getParent();
            } else {
                if (null === $path_) {
                    $path_ = $parent ? explode('/', $parent->getPath()) : [];
                }
                $path_[] = $p;
                $ret = $this->make(join('/', $path_), [], $parent);
                if ($ret) {
                    $parent = $ret;
                }
            }
        }

        if (null === $ret) {
            if (null !== $parent) {
                $ret = clone $parent;
            }
        }

        if ($ret) {
            foreach ($params as $k => $v) {
                $ret->setQueryParam($k, $v);
            }
        }

        return $ret;
    }

    public function toUri(Request $req): array
    {
        $params = [];
        $path = $req->getPath();

        $req_ = $req;
        $passParamPrefix = '';
        do {
            foreach ($req_->queryParams() as $k => $v) {
                if (substr($k, -1) === $this->tempParamSuffix) {
                    continue;
                }
                $k2 = strlen($passParamPrefix) ? $passParamPrefix . $k : $k;
                $params[$k2] = $v;
            }
            $passParamPrefix .= $this->passParamPrefix;
        } while ($req_ = $req_->getParent());

        return [$path, $params];
    }

    public function make(string $path, array $params, ?Request $parent = null): ?Request
    {
    // resolve shortcuts
        // while ($shortcutTo = $this->router->isShortcut($path)) {
            // $path = $shortcutTo;
        // }

    // parse route pattern
        list($routePattern, $routeParams) = $this->router->parsePath($path);
    // no match? route non-existent
        if (null === $routePattern) {
            return null;
        }

    // with route we can filter params
        foreach (array_keys($params) as $k) {
            $v = $this->router->filterParam($routePattern, $k, $params[$k]);
            if ($v !== $params[$k]) {
                $params[$k] = $v;
            }
        }

        $ret = new Request($path, $params, $parent);
        $ret->setRoutePattern($routePattern);
        $ret->setRouteParams($routeParams);

        return $ret;
    }

    public function fromGlobals(string $prefix = '', string $rootPath = ''): Request
    {
        $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        $body = file_get_contents('php://input');

    // headers
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                // $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
                $name = substr($name, strlen('HTTP_'));
                $headers[$name] = $value;
                // $ret->setHeader($name, $value);
            }
        }

    // query params
        $getParams = [];
        foreach ($_GET as $k => $v) {
            if (strlen($prefix)) {
                if (substr($k, 0, strlen($prefix)) === $prefix) {
                    $k = substr($k, strlen($prefix));
                } else {
                    continue;
                }
            }
            $getParams[$k] = $v;
        }
        $getParams = array_map([$this, 'cleanInput'], $getParams);

    // post params
        $postParams = [];
        foreach ($_POST as $k => $v) {
            if (strlen($prefix)) {
                if (substr($k, 0, strlen($prefix)) === $prefix) {
                    $k = substr($k, strlen($prefix));
                } else {
                    continue;
                }
            }
            $postParams[$k] = $v;
        }
        $postParams = array_map([$this, 'cleanInput'], $postParams);

    // determine path
        $pathParam = $this->href->getPathParam();
        $path = $getParams[$pathParam] ?? '';
        $path = $this->href->normalizePath($path);

    // don't need route as param anymore
        unset($getParams[$pathParam]);

    // if root path is supplied then allow only within this path
        if (strlen($rootPath)) {
            if (strlen($thisPath)) {
                if (($rootPath . '/') !== substr($path, 0, strlen($rootPath) + 1)) {
                    $path = '';
                }
            }
            if (!strlen($path)) {
                $path = $rootPath;
            }
        }

    // build the whole uri stack with parents
        $req = null;

        $pathComponents = explode('/', $path);
        $pathLen = count($pathComponents);

        for ($i = 0; $i <= $pathLen; $i++) {
            $thisPath = join('/', array_slice($pathComponents, 0, $i));

            $thisParams = [];
            $j = $pathLen - $i;
            $thisParamPrefix = str_repeat($this->passParamPrefix, $j);
            $thisPrefixLen = strlen($thisParamPrefix);

            foreach ($getParams as $k => $v) {
                if ($thisPrefixLen) {
                    if ($thisParamPrefix !== substr($k, 0, $thisPrefixLen)) {
                        continue;
                    }
                }
                $k = substr($k, $thisPrefixLen);
                if ($this->passParamPrefix === substr($k, 0, 1)) {
                    continue;
                }

                $thisParams[$k] = $v;
            }

            $req = $this->make($thisPath, $thisParams, $req);
        }

        $req->setRequestMethod($requestMethod);
        $req->setPostParams($postParams);
        $req->setBody($body);

    // json params
        if (strlen($body)) {
            $parsedBody = json_decode($body, true);
            if ((null === $parsedBody) && (JSON_ERROR_NONE !== json_last_error())) {
                // Ensure subsequent calls receive error instance.
                // $this->parsed_json = false;

                $error = [
                    'json_error_code'    => json_last_error(),
                    'json_error_message' => json_last_error_msg(),
                ];

                $parsedBody = [];
                // return new WP_Error( 'rest_invalid_json', __( 'Invalid JSON body passed.' ), $error_data );
            }
            $req->setParsedBody($parsedBody);
        }

        return $req;
    }

    private function cleanInput($v)
    {
        if (is_array($v)) {
            return array_map([$this, 'cleanInput'], $v);
        }

        $needStrip = false;
        if (version_compare(PHP_VERSION, '5.4', '<') && get_magic_quotes_gpc()) {
            $needStrip = true;
        } elseif (defined('WPINC')) {
            $needStrip = true;
        }

        if ($needStrip) {
            $v = stripslashes($v);
        }

        // standardize newlines
        if (false !== strpos($v, "\r")) {
            $v = str_replace(["\r\n", "\r", "\r\n\n"], PHP_EOL, $v);
        }

        $v = $this->removeInvisibleCharacters($v);

        return $v;
    }

    private function removeInvisibleCharacters(string $str, bool $urlEncoded = true): string
    {
        $nonDisplayables = [];

        // every control character except newline (dec 10)
        // carriage return (dec 13), and horizontal tab (dec 09)
        if ($urlEncoded) {
            $nonDisplayables[] = '/%0[0-8bcef]/'; // url encoded 00-08, 11, 12, 14, 15
            $nonDisplayables[] = '/%1[0-9a-f]/'; // url encoded 16-31
        }
        $nonDisplayables[] = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/S'; // 00-08, 11, 12, 14-31, 127

        do {
            $str = preg_replace($nonDisplayables, '', $str, -1, $count);
        } while ($count);

        return $str;
    }

    private function isParamTemporary(string $paramName): bool
    {
        if (substr($paramName, -strlen(static::$tempParamSuffix)) === static::$tempParamSuffix) {
            $ret = true;
        } else {
            $ret = false;
        }

        return $ret;
    }
}
