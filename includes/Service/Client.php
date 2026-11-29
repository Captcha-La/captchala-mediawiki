<?php

/**
 * Captchala MediaWiki extension — SDK client wrapper.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace MediaWiki\Extension\Captchala\Service;

use Captchala\Client as SdkClient;
use Captchala\IssueResult;
use Captchala\ValidateResult;

/**
 * Thin wrapper around `Captchala\Client`.
 *
 * Exists so MediaWiki's DI container has a stable type to wire up,
 * and so unit tests can replace this service without monkey-patching
 * the SDK. All real work is delegated to the underlying client.
 */
final class Client {

	private SdkClient $sdk;

	public function __construct( string $appKey, string $appSecret ) {
		$this->sdk = new SdkClient( $appKey, $appSecret );
	}

	/**
	 * Issue a one-time server_token for an action.
	 */
	public function issueServerToken(
		string $action,
		?string $bindingIp = null,
		?int $ttl = 900,
		?int $maxUses = null,
		?string $bindUid = null
	): IssueResult {
		return $this->sdk->issueServerToken( $action, $bindingIp, $ttl, $maxUses, $bindUid );
	}

	/**
	 * Validate a `pt_` / `offline_` / `client_` token.
	 */
	public function validate( string $token ): ValidateResult {
		// The client IP is not sent: the pass token is single-use and
		// bound to its action.
		return $this->sdk->validate( $token, false, null );
	}

	/**
	 * Expose the raw SDK client for callers that need it.
	 */
	public function raw(): SdkClient {
		return $this->sdk;
	}

}
