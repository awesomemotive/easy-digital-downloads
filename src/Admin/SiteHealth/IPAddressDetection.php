<?php
/**
 * Site Health test for IP address detection.
 *
 * @package     EDD\Admin\SiteHealth
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Admin\SiteHealth;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Admin\Settings\IPAddressDetection as IPAddressDetectionSettings;
use EDD\Utils\IP\Range;
use EDD\Utils\IP\Resolver;

/**
 * Flags a site whose proxy forwards the customer's address from a hop the store does not trust.
 *
 * @since 3.7.4
 */
class IPAddressDetection extends Test {

	/**
	 * Gets the test.
	 *
	 * Skipped in cron: only a request from a browser passes through the proxy being checked for.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	public function get() {
		return array(
			'label'     => __( 'IP Address Detection', 'easy-digital-downloads' ),
			'test'      => array( $this, 'get_test_ip_address_detection' ),
			'skip_cron' => true,
		);
	}

	/**
	 * Tests whether the current request's forwarded headers were ignored.
	 *
	 * @since 3.7.4
	 * @return array
	 */
	public function get_test_ip_address_detection() {
		$result = array(
			'label'       => __( 'Your store can detect customer IP addresses', 'easy-digital-downloads' ),
			'status'      => 'good',
			'badge'       => $this->get_default_badge(),
			'description' => sprintf(
				'<p>%s</p>',
				__( 'Customer IP addresses are saved with orders and used to limit repeated requests.', 'easy-digital-downloads' )
			),
			'actions'     => '',
			'test'        => 'edd_ip_address_detection',
		);

		$resolver = new Resolver();
		if ( ! $resolver->ignores_forwarded_headers() ) {
			return $result;
		}

		$remote_addr = $this->get_server_value( 'REMOTE_ADDR' );
		// Shown in the form a trusted proxy entry must take to match.
		$remote_addr = Range::normalize( $remote_addr ) ?? $remote_addr;

		$is_ambiguous             = $resolver->ignores_only_client_side_addresses();
		$result['label']          = IPAddressDetectionSettings::get_warning_heading();
		$result['status']         = $is_ambiguous ? 'recommended' : 'critical';
		$result['badge']['color'] = $is_ambiguous ? 'orange' : 'red';
		$result['description']    = sprintf(
			'<p>%1$s</p><p>%2$s</p>%3$s',
			sprintf(
				/* translators: %s: The IP address the request connected from. */
				__( 'This page was loaded from %s with forwarded IP address headers that your store ignored. If your site uses a proxy, firewall, or load balancer service, every customer may appear to have this same address.', 'easy-digital-downloads' ),
				'<code>' . esc_html( $remote_addr ) . '</code>'
			),
			$this->get_advice( $resolver ),
			$this->get_detected_values( $remote_addr, $this->get_forwarded_headers() )
		);
		$result['actions'] = $this->get_action_button(
			IPAddressDetectionSettings::get_settings_url(),
			IPAddressDetectionSettings::get_review_label()
		);

		return $result;
	}

	/**
	 * Gets the advice for fixing the IP Address Detection setting.
	 *
	 * @since 3.7.4
	 * @param Resolver $resolver The resolver that ignored the headers.
	 * @return string
	 */
	private function get_advice( Resolver $resolver ): string {
		if ( $resolver->is_from_untrusted_cloudflare() ) {
			return IPAddressDetectionSettings::get_cloudflare_advice();
		}

		if ( $resolver->is_from_unlisted_cloudflare_egress() ) {
			return IPAddressDetectionSettings::get_cloudflare_egress_advice();
		}

		if ( $resolver->ignores_only_client_side_addresses() ) {
			return __( 'If you are using a VPN or a work network, it may have added these addresses and no change is needed. Otherwise, review the IP Address Detection setting: if your site uses a proxy service with public addresses, choose Custom trusted proxies and add the service\'s addresses and the connecting address shown below.', 'easy-digital-downloads' );
		}

		return __( 'Review the IP Address Detection setting. Automatic trusts proxies on a private network. For a proxy service with public addresses, choose Custom trusted proxies and add both the service\'s addresses and the connecting address shown below, since Custom does not trust your private network.', 'easy-digital-downloads' );
	}

	/**
	 * Gets the forwarded headers sent with this request.
	 *
	 * @since 3.7.4
	 * @return string[] Header values, keyed by header name.
	 */
	private function get_forwarded_headers(): array {
		$forwarded_headers = array();
		foreach ( Resolver::FORWARDED_HEADERS as $server_key => $header ) {
			$value = $this->get_server_value( $server_key );
			if ( '' !== $value ) {
				$forwarded_headers[ $header ] = $value;
			}
		}

		return $forwarded_headers;
	}

	/**
	 * Gets the list of addresses this request carried, for the owner to give their host.
	 *
	 * @since 3.7.4
	 * @param string   $remote_addr       The connecting address.
	 * @param string[] $forwarded_headers Header values, keyed by header name.
	 * @return string
	 */
	private function get_detected_values( string $remote_addr, array $forwarded_headers ): string {
		$items = array(
			sprintf(
				/* translators: %s: The IP address the request connected from. */
				__( 'Connecting address: %s', 'easy-digital-downloads' ),
				'<code>' . esc_html( $remote_addr ) . '</code>'
			),
		);
		foreach ( $forwarded_headers as $header => $value ) {
			$items[] = sprintf( '%1$s: <code>%2$s</code>', esc_html( $header ), esc_html( $value ) );
		}

		return '<ul><li>' . implode( '</li><li>', $items ) . '</li></ul>';
	}

	/**
	 * Gets a trimmed $_SERVER value as text.
	 *
	 * @since 3.7.4
	 * @param string $key The $_SERVER key.
	 * @return string
	 */
	private function get_server_value( string $key ): string {
		return isset( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}
}
