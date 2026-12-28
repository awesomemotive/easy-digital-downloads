<?php
/**
 * Shared Turnstile configuration for CAPTCHA tests.
 *
 * @package     EDD\Tests\Captcha
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Tests\Captcha;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Captcha\Providers\Provider;

/**
 * Configures the Turnstile provider for CAPTCHA tests.
 *
 * @since 3.7.4
 */
trait ConfiguresTurnstile {

	/**
	 * The option values configure_turnstile() replaced, null when unset.
	 *
	 * @var array
	 */
	private $original_turnstile_options = array();

	/**
	 * Enables Turnstile with Cloudflare's test keys and CAPTCHA on checkout set to always.
	 *
	 * @since 3.7.4
	 */
	protected function configure_turnstile(): void {
		$options = array(
			'captcha_provider'     => 'turnstile',
			'turnstile_site_key'   => '1x00000000000000000000AA',
			'turnstile_secret_key' => '1x0000000000000000000000000000000AA',
			'recaptcha_checkout'   => 'always',
		);

		$this->clear_provider_cache();
		foreach ( $options as $option => $value ) {
			$this->original_turnstile_options[ $option ] = edd_get_option( $option, null );
			edd_update_option( $option, $value );
		}
	}

	/**
	 * Restores the options configure_turnstile() replaced.
	 *
	 * @since 3.7.4
	 */
	protected function reset_turnstile(): void {
		foreach ( $this->original_turnstile_options as $option => $value ) {
			if ( is_null( $value ) ) {
				edd_delete_option( $option );
			} else {
				edd_update_option( $option, $value );
			}
		}
		$this->original_turnstile_options = array();
		$this->clear_provider_cache();
	}

	/**
	 * Resets the provider's static cache so option changes take effect.
	 *
	 * @since 3.7.4
	 */
	private function clear_provider_cache(): void {
		$property = new \ReflectionProperty( Provider::class, 'providers' );
		$property->setAccessible( true );
		$property->setValue( null, array() );
	}
}
