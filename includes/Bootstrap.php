<?php

/**
 * Captchala MediaWiki extension — SDK autoloader bridge.
 *
 * MediaWiki extensions are not Composer-installed by default; site
 * operators drop the extension folder under `extensions/Captchala/`
 * and call `wfLoadExtension('Captchala')`. The Captchala PHP SDK
 * lives under `vendor/` after a one-shot `composer install --no-dev`
 * inside the extension dir, so we lazy-require its autoloader on
 * extension load.
 *
 * Doing it here (instead of inside Hooks::onExtensionFunctions) keeps
 * the autoloader available to ServiceWiring.php, which fires before
 * ExtensionFunctions during MediaWiki bootstrap.
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace MediaWiki\Extension\Captchala;

/**
 * Tiny static helper. Idempotent — safe to call from both
 * ServiceWiring.php and Hooks::onExtensionFunctions.
 */
final class Bootstrap {

	private static bool $loaded = false;

	/**
	 * Require the Captchala PHP SDK autoloader, if present.
	 *
	 * If MediaWiki's global Composer vendor already provides
	 * `Captchala\Client`, this is a no-op. Otherwise we look for a
	 * vendor/autoload.php shipped inside the extension itself.
	 */
	public static function ensureSdk(): void {
		if ( self::$loaded ) {
			return;
		}
		self::$loaded = true;

		if ( class_exists( \Captchala\Client::class ) ) {
			return;
		}

		$candidate = __DIR__ . '/../vendor/autoload.php';
		if ( is_readable( $candidate ) ) {
			require_once $candidate;
		}
	}

	private function __construct() {
	}

}
