<?php

/**
 * Captchala MediaWiki extension — MediaWiki service wiring.
 *
 * Registers a `Captchala.Client` service that returns a configured
 * Service\Client wrapper around the Captchala PHP SDK. Done through
 * MediaWikiServices so the captcha class can request the client via
 * dependency injection (or the static service-locator fallback for
 * code paths where ConfirmEdit hands us no DI context).
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use MediaWiki\Extension\Captchala\Bootstrap;
use MediaWiki\Extension\Captchala\Service\Client as CaptchalaClient;
use MediaWiki\MediaWikiServices;

return [
	'Captchala.Client' => static function ( MediaWikiServices $services ): CaptchalaClient {
		Bootstrap::ensureSdk();
		$config = $services->getMainConfig();
		return new CaptchalaClient(
			(string)$config->get( 'CaptchalaAppKey' ),
			(string)$config->get( 'CaptchalaAppSecret' )
		);
	},
];
