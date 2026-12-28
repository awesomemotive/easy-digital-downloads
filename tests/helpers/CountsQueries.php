<?php
/**
 * Shared helper for tests that count the database queries a call runs.
 *
 * @package   EDD\Tests\Helpers
 * @copyright (c) 2026, Sandhills Development, LLC
 * @license https://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since 3.7.4
 */

namespace EDD\Tests\Helpers;

/**
 * Counts the queries a callable runs.
 *
 * @since 3.7.4
 */
trait CountsQueries {

	/**
	 * Runs a callable and counts the queries it sent that contain any of the given fragments.
	 *
	 * @since 3.7.4
	 * @param string[] $fragments The SQL fragments that mark a query as counted.
	 * @param callable $run       The code to run.
	 * @return int
	 */
	private function count_queries_matching( array $fragments, callable $run ) {
		$matching_queries = 0;
		add_filter(
			'query',
			function ( $query ) use ( $fragments, &$matching_queries ) {
				foreach ( $fragments as $fragment ) {
					if ( false !== strpos( $query, $fragment ) ) {
						++$matching_queries;
						break;
					}
				}

				return $query;
			}
		);

		$run();

		return $matching_queries;
	}
}
