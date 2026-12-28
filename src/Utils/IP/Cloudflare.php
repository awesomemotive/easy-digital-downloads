<?php
/**
 * Cloudflare edge ranges for client IP resolution.
 *
 * @package     EDD\Utils\IP
 * @copyright   Copyright (c) 2026, Sandhills Development, LLC
 * @license     https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       3.7.4
 */

namespace EDD\Utils\IP;

defined( 'ABSPATH' ) || exit; // @codeCoverageIgnore

use EDD\Utils\Transient;
use EDD\Vendor\Symfony\Component\HttpFoundation\IpUtils;

/**
 * Recognizes requests relayed by Cloudflare's edge network.
 *
 * @since 3.7.4
 */
class Cloudflare {

	/**
	 * The option holding refreshed ranges.
	 *
	 * @since 3.7.4
	 * @var string
	 */
	const OPTION_NAME = 'edd_cloudflare_ranges';

	/**
	 * The ranges published at cloudflare.com/ips, as of the release.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * The China Network ranges published at cloudflare.com/ips under JD Cloud, as of the release.
	 *
	 * @since 3.7.4
	 * @var string[]
	 */
	const JDCLOUD_RANGES = array(
		'14.204.96.224/27',
		'27.36.126.224/27',
		'27.128.218.224/27',
		'36.154.11.224/27',
		'42.236.121.160/27',
		'58.144.236.160/27',
		'60.13.99.64/26',
		'101.69.205.224/27',
		'103.44.252.32/27',
		'106.225.240.96/27',
		'111.7.87.160/27',
		'111.48.106.32/27',
		'111.124.70.32/27',
		'111.170.27.96/27',
		'112.49.47.96/27',
		'113.56.217.96/27',
		'114.67.161.32/27',
		'114.67.192.208/28',
		'116.163.41.64/26',
		'116.198.49.144/28',
		'116.198.165.16/28',
		'117.187.40.32/27',
		'117.187.185.32/27',
		'118.180.26.32/27',
		'119.0.67.32/27',
		'119.6.235.32/27',
		'119.188.204.32/27',
		'120.220.55.96/27',
		'120.226.37.160/27',
		'120.232.41.160/27',
		'121.17.125.32/27',
		'122.190.152.160/27',
		'122.226.163.224/27',
		'123.138.203.160/27',
		'124.166.232.32/27',
		'124.225.84.32/27',
		'124.236.72.32/27',
		'125.77.31.224/27',
		'150.138.153.192/26',
		'182.201.240.224/27',
		'183.131.87.224/27',
		'198.41.130.16/28',
		'218.30.73.160/27',
		'218.207.1.32/27',
		'220.185.189.128/25',
		'222.211.66.64/27',
		'223.85.111.224/27',
		'2400:cb00:164:0:1000::/68',
		'2403:1ec0:1200:ff98::/64',
		'2403:1ec0:1400:ff01::/64',
		'2403:1ec0:1400:ff05::/64',
		'2403:1ec0:1610:ff05::/64',
		'2408:8719:64:50:1000::/68',
		'2408:871a:8810:205:1000::/68',
		'2408:8720:806:102:1000::/68',
		'2408:8726:3000:fff4:1000::/68',
		'2408:8740:71fc:406:1000::/68',
		'2408:874f:8000:20:1000::/68',
		'2408:874f:b000:4:1000::/68',
		'2408:8752:600:6:1000::/68',
		'2408:8756:4cff:d002:1000::/68',
		'2408:8760:107:2:1000::/68',
		'2408:8766:5:3:1000::/68',
		'2408:876c:2c0:112:1000::/68',
		'2408:8773:fff:ffe1:1000::/68',
		'2409:8720:4001:2:1000::/68',
		'2409:8760:1e81:52:1000::/68',
		'2409:8c34:d00:6:1000::/68',
		'2409:8c3c:1400:5:1000::/68',
		'2409:8c44:1b00:d06:1000::/68',
		'2409:8c4c:c00:1505:1000::/68',
		'2409:8c50:a00:2213:1000::/68',
		'2409:8c54:4010:1a:1000::/68',
		'2409:8c62:e10:a04:1000::/68',
		'2409:8c6a:3a11:2:1000::/68',
		'2409:8c6a:4c11:1101:1000::/68',
		'240e:b1:9801:20d:1000::/68',
		'240e:cf:8800:1b:1000::/68',
		'240e:f7:4d0f:601:1000::/68',
		'240e:f7:7c00:821:1000::/68',
		'240e:90d:1101:203:1000::/68',
		'240e:914:4005:1:1000::/68',
		'240e:935:a04:2b21:1000::/68',
		'240e:938:a05:22:1000::/68',
		'240e:938:a08:305:1000::/68',
		'240e:940:e009:14e:1000::/68',
		'240e:944:8:5:1000::/68',
		'240e:954:2000:20e:1000::/68',
		'240e:95d:c02:7:1000::/68',
		'240e:965:820:105:1000::/68',
		'240e:974:e200:2305:1000::/68',
		'240e:97c:4014:102:1000::/68',
	);

	/**
	 * The edge ranges, built on first use.
	 *
	 * @since 3.7.4
	 * @var string[]|null
	 */
	private $ranges;

	/**
	 * Whether an address belongs to Cloudflare's edge.
	 *
	 * @since 3.7.4
	 * @param string $ip A validated IP address.
	 * @return bool
	 */
	public function contains( string $ip ): bool {
		try {
			return IpUtils::checkIp( $ip, $this->get_ranges() );
		} catch ( \RuntimeException $e ) {
			// PHP built without IPv6 support cannot compare an IPv6 address.
			return false;
		}
	}

	/**
	 * Gets the edge ranges, preferring a refreshed list over the bundled one.
	 *
	 * @since 3.7.4
	 * @return string[]
	 */
	public function get_ranges(): array {
		if ( is_null( $this->ranges ) ) {
			$refreshed_ranges = ( new Transient( self::OPTION_NAME ) )->get();
			$ranges           = ! empty( $refreshed_ranges ) && is_array( $refreshed_ranges ) ? $refreshed_ranges : array_merge( self::RANGES, self::JDCLOUD_RANGES );

			/**
			 * Filters the Cloudflare edge ranges trusted to send CF-Connecting-IP.
			 *
			 * @since 3.7.4
			 *
			 * @param string[] $ranges CIDR ranges.
			 */
			$this->ranges = array_values( array_filter( (array) apply_filters( 'edd/ip/cloudflare_ranges', $ranges ), 'is_string' ) );
		}

		return $this->ranges;
	}
}
