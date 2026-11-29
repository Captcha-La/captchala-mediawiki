<?php

/**
 * Captchala MediaWiki extension — authentication request for the
 * account creation / login forms (same shape as ConfirmEdit's
 * token-based drivers).
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace MediaWiki\Extension\Captchala;

use MediaWiki\Auth\AuthenticationRequest;
use MediaWiki\Extension\ConfirmEdit\Auth\CaptchaAuthenticationRequest;

class CaptchalaAuthenticationRequest extends CaptchaAuthenticationRequest {
	public function __construct() {
		parent::__construct( '', [] );
	}

	/** @inheritDoc */
	public function loadFromSubmission( array $data ) {
		return AuthenticationRequest::loadFromSubmission( $data );
	}

	/** @inheritDoc */
	public function getFieldInfo() {
		$fieldInfo = parent::getFieldInfo();

		return [
			'captchaWord' => [
				'type' => 'string',
				'label' => $fieldInfo['captchaInfo']['label'],
				'help' => wfMessage( 'captchala-help' ),
			],
		];
	}
}
