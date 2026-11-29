<?php

/**
 * Captchala MediaWiki extension — minimal structural tests.
 *
 * These do not require a live MediaWiki / DB. They only assert:
 *   - extension.json parses and declares the expected fields
 *   - the i18n/en.json and i18n/qqq.json key sets match
 *   - the Captchala class extends ConfirmEdit's SimpleCaptcha (when
 *     the parent class is autoloadable in the test environment)
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

namespace MediaWiki\Extension\Captchala\Tests;

use PHPUnit\Framework\TestCase;

final class CaptchalaTest extends TestCase {

	private const EXT_ROOT = __DIR__ . '/../..';

	public function testExtensionJsonShape(): void {
		$path = self::EXT_ROOT . '/extension.json';
		$this->assertFileExists( $path );

		$json = json_decode( (string)file_get_contents( $path ), true, 32, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $json );

		$this->assertSame( 'Captchala', $json['name'] );
		$this->assertSame( '1.0.0', $json['version'] );
		$this->assertSame( 'antispam', $json['type'] );
		$this->assertSame( 'GPL-2.0-or-later', $json['license-name'] );
		$this->assertSame( 2, $json['manifest_version'] );

		// Required fields per spec
		$this->assertArrayHasKey( 'requires', $json );
		$this->assertArrayHasKey( 'MediaWiki', $json['requires'] );
		$this->assertStringContainsString( '1.43', $json['requires']['MediaWiki'] );
		$this->assertArrayHasKey( 'extensions', $json['requires'] );
		$this->assertArrayHasKey( 'ConfirmEdit', $json['requires']['extensions'] );

		$this->assertArrayHasKey( 'AutoloadNamespaces', $json );
		$this->assertSame(
			'includes/',
			$json['AutoloadNamespaces']['MediaWiki\\Extension\\Captchala\\']
		);

		$this->assertArrayHasKey( 'ExtensionFunctions', $json );
		$this->assertContains(
			'MediaWiki\\Extension\\Captchala\\Hooks::onExtensionFunctions',
			$json['ExtensionFunctions']
		);
		$this->assertTrue( $json['load_composer_autoloader'] );

		$this->assertArrayHasKey( 'ServiceWiringFiles', $json );
		$this->assertContains( 'includes/ServiceWiring.php', $json['ServiceWiringFiles'] );

		$this->assertArrayHasKey( 'config', $json );
		foreach (
			[
				'CaptchalaAppKey',
				'CaptchalaAppSecret',
				'CaptchalaProduct',
				'CaptchalaLang',
				'CaptchalaTriggers',
				'CaptchalaSkipUserGroups',
			]
			as $key
		) {
			$this->assertArrayHasKey( $key, $json['config'], "Missing config key: $key" );
		}

		$this->assertSame(
			[ 'createaccount', 'edit', 'addurl', 'sendemail' ],
			$json['config']['CaptchalaTriggers']['value']
		);
	}

	public function testI18nEnAndQqqHaveSameKeys(): void {
		$en = json_decode(
			(string)file_get_contents( self::EXT_ROOT . '/i18n/en.json' ),
			true,
			32,
			JSON_THROW_ON_ERROR
		);
		$qqq = json_decode(
			(string)file_get_contents( self::EXT_ROOT . '/i18n/qqq.json' ),
			true,
			32,
			JSON_THROW_ON_ERROR
		);

		unset( $en['@metadata'], $qqq['@metadata'] );

		$enKeys = array_keys( $en );
		$qqqKeys = array_keys( $qqq );

		sort( $enKeys );
		sort( $qqqKeys );

		$this->assertSame( $enKeys, $qqqKeys, 'i18n/en.json and i18n/qqq.json keys must match.' );

		$this->assertArrayHasKey( 'captchala-form-label', $en );
		$this->assertArrayHasKey( 'captchala-error-validate-failed', $en );
		$this->assertArrayHasKey( 'captchala-error-token-expired', $en );
	}

	public function testCaptchalaSubclassesSimpleCaptchaWhenAvailable(): void {
		// Defer require so the test still exercises extension.json + i18n
		// even on a minimal CI without MediaWiki.
		$simpleCaptcha = 'MediaWiki\\Extension\\ConfirmEdit\\SimpleCaptcha\\SimpleCaptcha';

		if ( !class_exists( $simpleCaptcha ) ) {
			$this->markTestSkipped(
				'ConfirmEdit\\SimpleCaptcha\\SimpleCaptcha not on autoload path; ' .
				'subclass conformance check skipped (run the test inside MediaWiki).'
			);
		}

		require_once self::EXT_ROOT . '/includes/Bootstrap.php';
		require_once self::EXT_ROOT . '/includes/Captchala.php';

		$this->assertTrue(
			is_subclass_of(
				'MediaWiki\\Extension\\Captchala\\Captchala',
				$simpleCaptcha
			),
			'Captchala must extend ConfirmEdit\'s SimpleCaptcha so it can ' .
			'be plugged in via $wgCaptchaClass.'
		);
	}
}
