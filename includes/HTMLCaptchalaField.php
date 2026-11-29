<?php

/**
 * Captchala MediaWiki extension — HTMLForm field that renders the widget.
 * The pass token is posted as `captchala_token`; Captchala reads it from
 * the request.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace MediaWiki\Extension\Captchala;

use MediaWiki\Extension\ConfirmEdit\Hooks as ConfirmEditHooks;
use MediaWiki\HTMLForm\HTMLFormField;

class HTMLCaptchalaField extends HTMLFormField {
	/** @var string CaptchaLa action of the form */
	protected $action;

	/**
	 * Parameters:
	 * - action: (string) CaptchaLa action
	 * - error: (string|null) error code from the previous round
	 * @param array $params
	 */
	public function __construct( array $params ) {
		$params += [ 'error' => null, 'action' => 'generic_form' ];
		parent::__construct( $params );
		$this->action = (string)$params['action'];
		$this->mName = Captchala::FIELD;
	}

	/** @inheritDoc */
	public function getInputHTML( $value ) {
		$captcha = ConfirmEditHooks::getInstance();
		if ( !$captcha instanceof Captchala ) {
			$captcha = new Captchala();
		}
		return $captcha->renderWidget( $this->action );
	}
}
