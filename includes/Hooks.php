<?php

/**
 * Captchala MediaWiki extension — hook callbacks.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace MediaWiki\Extension\Captchala;

/**
 * Hook entry points. The only hook we need is ExtensionFunctions, which
 * fires after all extensions have registered their AutoloadNamespaces
 * and config — at that point ConfirmEdit's globals exist and we can
 * declare ourselves as the active captcha class.
 */
final class Hooks {

	/**
	 * Register Captchala as the active ConfirmEdit captcha driver.
	 *
	 * Site operators can still pin a different driver in
	 * LocalSettings.php after this runs (last-write-wins on globals);
	 * we set $wgCaptchaClass here as a sensible default so a one-line
	 * `wfLoadExtension('Captchala')` is enough for the common case.
	 *
	 * @return void
	 */
	public static function onExtensionFunctions(): void {
		Bootstrap::ensureSdk();

		// ConfirmEdit reads the captcha class name from this global.
		// We use the short name; ConfirmEdit prepends the
		// MediaWiki\Extension\ConfirmEdit\... namespace lookup, then
		// falls back to the legacy global namespace. Our class lives
		// under MediaWiki\Extension\Captchala\, so we set the FQCN.
		if ( !isset( $GLOBALS['wgCaptchaClass'] )
			|| $GLOBALS['wgCaptchaClass'] === ''
			|| $GLOBALS['wgCaptchaClass'] === 'SimpleCaptcha'
		) {
			$GLOBALS['wgCaptchaClass'] = Captchala::class;
		}

		// Bridge our own trigger config onto ConfirmEdit's
		// $wgCaptchaTriggers so admins who only flip CaptchalaTriggers
		// don't also have to mirror it. Only set entries we manage —
		// leave any operator overrides intact.
		$ourTriggers = $GLOBALS['wgCaptchalaTriggers'] ?? [];
		if ( !is_array( $ourTriggers ) ) {
			$ourTriggers = [];
		}
		if ( !isset( $GLOBALS['wgCaptchaTriggers'] ) || !is_array( $GLOBALS['wgCaptchaTriggers'] ) ) {
			$GLOBALS['wgCaptchaTriggers'] = [];
		}
		foreach ( [ 'createaccount', 'edit', 'addurl', 'sendemail', 'create' ] as $trigger ) {
			$enable = in_array( $trigger, $ourTriggers, true );
			// Only flip a trigger we actually manage; never flip one
			// the operator already pinned.
			if ( $enable && !array_key_exists( $trigger, $GLOBALS['wgCaptchaTriggers'] ) ) {
				$GLOBALS['wgCaptchaTriggers'][$trigger] = true;
			}
		}
	}

	private function __construct() {
	}

}
