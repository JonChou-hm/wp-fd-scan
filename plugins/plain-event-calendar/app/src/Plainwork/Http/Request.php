<?php declare(strict_types=1);

namespace Plainwork\Http;

use Plainwork\Http\Uri;

class Request
{
    private string $path = '';
    private ?string $routePattern = null;
    private array $routeParams = [];
    private array $queryParams = [];
    private array $postParams = [];
    private ?self $parent = null;
    private string $requestMethod = 'GET';
    private array $headers = [];
    private array $parsedBody = [];
    private ?string $body = null;

    public function __construct(?string $path = null, array $queryParams = [], ?self $parent = null)
    {
        if (null !== $path){
            $this->path = $path;
        }
        $this->queryParams = $queryParams;
        $this->parent = $parent;
    }

    public function setPath(string $path): void
    {
        $this->path = $path;
    }

    public function setParent(?self $parent): void
    {
        $this->parent = $parent;
    }

    public function setPostParams(array $postParams): void
    {
        $this->postParams = $postParams;
    }

    public function postParam($k)
    {
        return $this->postParams[$k] ?? null;
    }

    public function setQueryParams(array $params): void
    {
        $this->queryParams = $params;
    }

    public function setQueryParam(string $k, $v): void
    {
        $this->queryParams[$k] = $v;
    }

    public function queryParams(): array
    {
        return $this->queryParams;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function queryParam(string $k, bool $checkFromParent = false)
    {
        if (array_key_exists($k, $this->routeParams)) {
            return $this->routeParams[$k];
        }
        if (array_key_exists($k, $this->queryParams)) {
            return $this->queryParams[$k];
        }
        if ($checkFromParent && $this->parent) {
            return $this->parent->queryParam($k, $checkFromParent);
        }

        return null;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setRequestMethod(string $method): void
    {
        $this->requestMethod = strtoupper($method);
    }

    public function setHeader(string $name, $value): void
    {
        $this->headers[$this->prepareHeaderName($name)] = $value;
    }

    public function setHeaders(array $vs): void
    {
        $this->headers = [];
        foreach ($vs as $name => $value) {
            while (is_array($value)) {
                $value = current($value);
            }
            $this->setHeader($name, $value);
        }
    }

    private function prepareHeaderName(string $name): string
    {
        $ret = $name;

        $ret = strtolower($ret);
        $ret = str_replace(' ', '-', $ret);
        $ret = str_replace('_', '-', $ret);

        return $ret;
    }

    public function isDelete(): bool
    {
        return ('DELETE' === $this->getRequestMethod()) ? true : false;
    }

    public function isPut(): bool
    {
        return ('PUT' === $this->getRequestMethod()) ? true : false;
    }

    public function isPatch(): bool
    {
        return ('PATCH' === $this->getRequestMethod()) ? true : false;
    }

    public function isPost(): bool
    {
        return ('POST' === $this->getRequestMethod()) ? true : false;
    }

    public function isGet(): bool
    {
        return ('GET' === $this->getRequestMethod()) ? true : false;
    }

    public function isHead(): bool
    {
        return ('HEAD' === $this->getRequestMethod()) ? true : false;
    }

    public function getRequestMethod(): string
    {
        return $this->requestMethod;
    }

    public function setRoutePattern(?string $v): void
    {
        $this->routePattern = $v;
    }

    public function setRouteParams(array $routeParams): void
    {
        $this->routeParams = $routeParams;
    }

    public function setRouteParam(string $k, $v): void
    {
        $this->routeParams[$k] = $v;
    }

    public function setParsedBody(array $data): void
    {
        $this->parsedBody = $data;
    }

    public function getParsedBody(): array
    {
        return $this->parsedBody;
    }

    public function setBody($v): void
    {
        $this->body = $v;
    }

    public function getHeader(string $name)
    {
        return $this->headers[$this->prepareHeaderName($name)] ?? null;
    }
}
