<?php
/**
 * Minimal HTTP abstraction so courier clients can be tested without network.
 *
 * Every call returns: status (null = no HTTP response at all), body, error
 * (transport error text) and content_type.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Transport;

interface HttpTransport {

	/**
	 * POST a JSON body.
	 *
	 * @param array<string,string> $headers
	 * @return array{status:int|null,body:string|null,error:string,content_type?:string}
	 */
	public function post_json( string $url, string $json, array $headers, int $timeout ): array;

	/**
	 * GET a URL.
	 *
	 * @param array<string,string> $headers
	 * @return array{status:int|null,body:string|null,error:string,content_type?:string}
	 */
	public function get( string $url, array $headers, int $timeout, int $redirects = 0 ): array;

	/**
	 * Any other request: a form POST, PUT or DELETE. The body is sent as given;
	 * the caller sets its Content-Type header.
	 *
	 * @param array<string,string> $headers
	 * @return array{status:int|null,body:string|null,error:string,content_type?:string}
	 */
	public function send( string $method, string $url, ?string $body, array $headers, int $timeout ): array;
}
