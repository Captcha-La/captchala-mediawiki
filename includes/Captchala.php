<?php

/**
 * Captchala MediaWiki extension — ConfirmEdit driver.
 *
 * Subclasses ConfirmEdit's SimpleCaptcha so site operators select it with
 * $wgCaptchaClass. Works like ConfirmEdit's own token-based drivers
 * (Turnstile, hCaptcha): the form shows the CaptchaLa widget, which puts a
 * pass token into the `captchala_token` field, and passCaptcha() checks
 * that token once with the CaptchaLa API through the official PHP SDK.
 *
 * Each rendered widget starts from a single-use server token issued for
 * the form's action.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace MediaWiki\Extension\Captchala;

use Captchala\Cms\Action as CaptchalaAction;
use Captchala\Cms\Errors as CaptchalaErrors;
use Captchala\Cms\Widget as CaptchalaWidget;
use MediaWiki\Api\ApiBase;
use MediaWiki\Auth\AuthenticationRequest;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\Captchala\Service\Client as CaptchalaClient;
use MediaWiki\Extension\ConfirmEdit\Auth\CaptchaAuthenticationRequest;
use MediaWiki\Extension\ConfirmEdit\Hooks as ConfirmEditHooks;
use MediaWiki\Extension\ConfirmEdit\SimpleCaptcha\SimpleCaptcha;
use MediaWiki\Html\Html;
use MediaWiki\Language\RawMessage;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\MediaWikiServices;
use MediaWiki\Output\OutputPage;
use MediaWiki\Request\WebRequest;
use Psr\Log\LoggerInterface;

class Captchala extends SimpleCaptcha {

	/** Request field that carries the pass token. */
	public const FIELD = 'captchala_token';

	/** Server token lifetime in seconds. */
	private const TOKEN_TTL = 900;

	/** @var string used for captchala-edit, captchala-createaccount, ... via getMessage() */
	protected static $messagePrefix = 'captchala';

	/**
	 * @var string|null error of the last check that could not be completed
	 *   (service unreachable). ConfirmEdit shows it as an internal error, so a
	 *   plain wrong / missing token leaves it null.
	 */
	private $error = null;

	/** @var array{0:bool}|null result of this request's single validation */
	private static ?array $checked = null;

	/** @inheritDoc */
	public function getName(): string {
		return 'Captchala';
	}

	/**
	 * Widget for the edit form and the other non-HTMLForm call sites.
	 *
	 * @inheritDoc
	 */
	public function getFormInformation( $tabIndex = 1, ?OutputPage $out = null ) {
		return [ 'html' => $this->renderWidget( $this->resolveAction() ) ];
	}

	/**
	 * Render the widget markup for $action, or an inline notice when the
	 * extension is not configured / the server token could not be issued.
	 */
	public function renderWidget( string $action, string $bindTo = '' ): string {
		$config = $this->getMwConfig();
		$appKey = trim( (string)$config->get( 'CaptchalaAppKey' ) );
		if ( $appKey === '' || trim( (string)$config->get( 'CaptchalaAppSecret' ) ) === '' ) {
			return Html::rawElement( 'div', [ 'class' => 'captchala-error error' ],
				wfMessage( 'captchala-error-config-missing' )->escaped() );
		}

		$serverToken = $this->fetchServerToken( $action );
		if ( $serverToken === null ) {
			return Html::rawElement( 'div', [ 'class' => 'captchala-error error' ],
				wfMessage( 'captchala-error-issue-failed' )->escaped() );
		}

		$opts = [];
		$product = (string)$config->get( 'CaptchalaProduct' );
		if ( $product !== '' ) {
			$opts['product'] = $product;
		}
		$lang = (string)$config->get( 'CaptchalaLang' );
		if ( $lang !== '' ) {
			$opts['lang'] = $lang;
		}
		if ( $bindTo === '' && $action === CaptchalaAction::COMMENT ) {
			// The edit form also has Preview / Show changes buttons.
			$bindTo = '#editform [name="wpSave"]';
		}
		if ( $bindTo !== '' ) {
			$opts['bind_to'] = $bindTo;
		}

		$error = $this->error !== null
			? Html::rawElement( 'div', [ 'class' => 'error captchala-error' ],
				htmlspecialchars( self::errorText( $this->error ) ) )
			: '';

		return $error . CaptchalaWidget::renderHtml( $appKey, $serverToken, $action, $opts );
	}

	/** @inheritDoc */
	protected function getCaptchaParamsFromRequest( WebRequest $request ) {
		// The pass token is both the captcha id and the answer.
		$token = $request->getVal( self::FIELD, $request->getVal( 'captchaWord', $request->getVal( 'captchaword' ) ) );
		return [ 'not used', (string)$token ];
	}

	/**
	 * Check the pass token. A request validates at most one token (it is
	 * single-use, so a second check would fail).
	 *
	 * @param mixed $_ Not used
	 * @param string $word pass token
	 * @param mixed $user
	 * @return bool
	 */
	protected function passCaptcha( $_, $word, $user ) {
		if ( self::$checked === null ) {
			self::$checked = [ $this->checkToken( (string)$word ) ];
		}
		return self::$checked[0];
	}

	private function checkToken( string $token ): bool {
		$token = trim( $token );
		if ( $token === '' ) {
			return false;
		}
		try {
			$result = $this->getClient()->validate( $token );
		} catch ( \Throwable $e ) {
			$this->getLogger()->error( 'CaptchaLa validate() threw: {error}', [ 'error' => $e->getMessage() ] );
			$this->error = 'request_failed';
			return false;
		}
		if ( !$result->isValid() ) {
			$code = $result->getError() ?? 'unknown_error';
			if ( $code === 'request_failed' ) {
				$this->error = $code;
			}
			$this->getLogger()->info( 'CaptchaLa validation failed: {code}', [ 'code' => $code ] );
			return false;
		}
		return true;
	}

	public static function errorText( string $code ): string {
		return CaptchalaErrors::standardize( $code );
	}

	/** @inheritDoc */
	public function triggersCaptcha( $action, $title = null ) {
		$user = RequestContext::getMain()->getUser();
		if ( $this->userIsExempt( $user ) ) {
			return false;
		}
		$triggers = (array)$this->getMwConfig()->get( 'CaptchalaTriggers' );
		if ( in_array( (string)$action, $triggers, true ) ) {
			return true;
		}
		// Keep any extra trigger the operator wired into $wgCaptchaTriggers.
		return parent::triggersCaptcha( $action, $title );
	}

	/** @inheritDoc */
	public function getMessage( $action ) {
		$msg = parent::getMessage( $action );
		if ( $this->error ) {
			$msg = new RawMessage( '<div class="error">$1</div>', [ $msg ] );
		}
		return $msg;
	}

	/** @inheritDoc */
	protected function addCaptchaAPI( &$resultArr ) {
		$resultArr['captcha'] = $this->describeCaptchaType( $this->action );
		$resultArr['captcha']['error'] = $this->error;
	}

	/** @inheritDoc */
	public function describeCaptchaType( ?string $action = null ) {
		return [
			'type' => 'captchala',
			'mime' => 'application/javascript',
			'key' => (string)$this->getMwConfig()->get( 'CaptchalaAppKey' ),
		];
	}

	/**
	 * @param ApiBase $module
	 * @param array &$params
	 * @param int $flags
	 * @return bool
	 */
	public function apiGetAllowedParams( ApiBase $module, &$params, $flags ) {
		if ( $flags && $this->isAPICaptchaModule( $module ) ) {
			$params[self::FIELD] = [
				ApiBase::PARAM_HELP_MSG => 'captchala-apihelp-param-token',
			];
		}
		return true;
	}

	/** @inheritDoc */
	public function getError() {
		return $this->error;
	}

	/** @inheritDoc */
	public function storeCaptcha( $info ) {
		return 'not used';
	}

	/** @inheritDoc */
	public function retrieveCaptcha( $index ) {
		return [ 'index' => $index ];
	}

	/** @inheritDoc */
	public function getCaptcha() {
		return [];
	}

	/** @inheritDoc */
	public function getCaptchaInfo( $captchaData, $id ) {
		return '';
	}

	/**
	 * @return CaptchalaAuthenticationRequest
	 */
	public function createAuthenticationRequest() {
		return new CaptchalaAuthenticationRequest();
	}

	/**
	 * Account creation / login (badlogin) forms: replace ConfirmEdit's
	 * text field with the widget.
	 *
	 * @param array $requests
	 * @param array $fieldInfo
	 * @param array &$formDescriptor
	 * @param string $action
	 */
	public function onAuthChangeFormFields(
		array $requests, array $fieldInfo, array &$formDescriptor, $action
	) {
		/** @var CaptchaAuthenticationRequest $req */
		$req = AuthenticationRequest::getRequestByClass( $requests, CaptchaAuthenticationRequest::class, true );
		if ( !$req ) {
			return;
		}
		$captcha = ConfirmEditHooks::getInstance( $req->getAction() );
		$error = $captcha instanceof self ? $captcha->getError() : null;

		$formDescriptor['captchaWord'] = [
			'class' => HTMLCaptchalaField::class,
			'action' => $req->getAction() === 'createaccount' ? CaptchalaAction::REGISTER : CaptchalaAction::LOGIN,
			'error' => $error,
		] + $formDescriptor['captchaWord'];
	}

	// ---------------------------------------------------------------
	// Internals
	// ---------------------------------------------------------------

	private function resolveAction(): string {
		$context = RequestContext::getMain();
		$title = $context->getTitle();
		if ( $title !== null && $title->isSpecialPage() ) {
			$key = strtolower( $title->getDBkey() );
			if ( str_contains( $key, 'createaccount' ) ) {
				return CaptchalaAction::REGISTER;
			}
			if ( str_contains( $key, 'emailuser' ) ) {
				return CaptchalaAction::CONTACT_FORM;
			}
			if ( str_contains( $key, 'userlogin' ) ) {
				return CaptchalaAction::LOGIN;
			}
		}
		switch ( strtolower( (string)$context->getRequest()->getVal( 'action', '' ) ) ) {
			case 'edit':
			case 'submit':
				return CaptchalaAction::COMMENT;
			default:
				return CaptchalaAction::GENERIC_FORM;
		}
	}

	private function fetchServerToken( string $action ): ?string {
		try {
			$result = $this->getClient()->issueServerToken( $action, null, self::TOKEN_TTL, null, null );
		} catch ( \Throwable $e ) {
			$this->getLogger()->error( 'CaptchaLa server token issue threw: {error}', [ 'error' => $e->getMessage() ] );
			return null;
		}
		if ( !$result->isOk() || $result->getToken() === null ) {
			$this->getLogger()->warning( 'CaptchaLa server token issue failed: {error}',
				[ 'error' => $result->getError() ?? 'unknown_error' ] );
			return null;
		}
		return $result->getToken();
	}

	private function userIsExempt( $user ): bool {
		if ( !$user || !$user->isRegistered() ) {
			return false;
		}
		$exempt = (array)$this->getMwConfig()->get( 'CaptchalaSkipUserGroups' );
		if ( $exempt === [] ) {
			return false;
		}
		$ugm = MediaWikiServices::getInstance()->getUserGroupManager();
		// Effective groups include implicit ones such as autoconfirmed.
		foreach ( $ugm->getUserEffectiveGroups( $user ) as $g ) {
			if ( in_array( $g, $exempt, true ) ) {
				return true;
			}
		}
		return false;
	}

	private function getClient(): CaptchalaClient {
		Bootstrap::ensureSdk();
		return MediaWikiServices::getInstance()->getService( 'Captchala.Client' );
	}

	private function getMwConfig() {
		return MediaWikiServices::getInstance()->getMainConfig();
	}

	private function getLogger(): LoggerInterface {
		return LoggerFactory::getInstance( 'captchala' );
	}
}
