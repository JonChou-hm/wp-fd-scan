<?php
/**
 * Auth Response DTO
 *
 * @package Rma\DataAccess
 * @since 1.7.0
 */

namespace Rma\DataAccess;

/**
 * Data Transfer Object for OAuth2 token response
 *
 * @since 1.7.0
 */
class AuthResponse {
	/**
	 * Access token
	 *
	 * @var string
	 */
	public string $access_token;

	/**
	 * Token expiration time in seconds
	 *
	 * @var int
	 */
	public int $expires_in;

	/**
	 * Token type (typically "Bearer")
	 *
	 * @var string
	 */
	public string $token_type;

	/**
	 * Token scope
	 *
	 * @var string
	 */
	public string $scope;
}
