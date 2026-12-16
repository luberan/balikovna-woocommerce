<?php

use Balikovna_WC\Points;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/.github/scripts/points-contract.php';

final class PointsContractTest extends TestCase {
	const URL = 'https://example.test/points?type%5B%5D=BALIKOVNY';

	/**
	 * A transfer that fails with the given results and then delivers the directory.
	 *
	 * @param array<int,array{0:string,1:int,2:int}> $failures Error message, cURL error number and HTTP status.
	 */
	private function transfer( array $failures, array &$attempts ) {
		return function ( $url, $limit ) use ( &$failures, &$attempts ) {
			$attempts[] = array( $url, $limit );
			if ( $failures ) {
				list( $error, $errno, $status ) = array_shift( $failures );
				return array( null, $error, $errno, $status );
			}
			return array( '[{"id":"B10000"}]', '', 0, 200 );
		};
	}

	private function waits( array &$waits ) {
		return function ( $seconds, $reason ) use ( &$waits ) {
			$waits[] = array( $seconds, $reason );
		};
	}

	public function test_momentary_outage_is_repeated_until_the_directory_arrives(): void {
		$attempts = array();
		$waits    = array();

		$body = points_contract_download(
			self::URL,
			1000,
			$this->transfer(
				array(
					array( 'Connection timed out after 30001 milliseconds', CURLE_OPERATION_TIMEOUTED, 0 ),
					array( 'The requested URL returned error: 503', CURLE_HTTP_RETURNED_ERROR, 503 ),
				),
				$attempts
			),
			$this->waits( $waits )
		);

		$this->assertSame( '[{"id":"B10000"}]', $body );
		$this->assertSame( array( array( self::URL, 1000 ), array( self::URL, 1000 ), array( self::URL, 1000 ) ), $attempts );
		$this->assertSame( array( 10, 30 ), array_column( $waits, 0 ) );
		$this->assertSame( 'HTTP 0; cURL 28: Connection timed out after 30001 milliseconds', $waits[0][1] );
	}

	public function test_persistent_outage_fails_after_four_attempts(): void {
		$attempts = array();
		$waits    = array();
		$timeout  = array( 'Connection timed out after 30001 milliseconds', CURLE_OPERATION_TIMEOUTED, 0 );

		try {
			points_contract_download( self::URL, 1000, $this->transfer( array_fill( 0, 5, $timeout ), $attempts ), $this->waits( $waits ) );
			$this->fail( 'An API that stays unreachable must fail the check.' );
		} catch ( RuntimeException $error ) {
			$this->assertSame( 'HTTP 0; cURL 28: Connection timed out after 30001 milliseconds', $error->getMessage() );
		}

		$this->assertCount( 4, $attempts );
		$this->assertSame( array( 10, 30, 60 ), array_column( $waits, 0 ) );
	}

	public function test_oversized_refused_and_redirected_responses_fail_at_once(): void {
		foreach ( array(
			array( 'Response exceeded the plugin limit of 16.0 MiB', CURLE_WRITE_ERROR, 200 ),
			array( 'The requested URL returned error: 404', CURLE_HTTP_RETURNED_ERROR, 404 ),
			array( 'The requested URL returned error: 403', CURLE_HTTP_RETURNED_ERROR, 403 ),
			array( 'Unexpected response status', 0, 301 ),
		) as $failure ) {
			$attempts = array();
			try {
				points_contract_download(
					self::URL,
					1000,
					$this->transfer( array( $failure ), $attempts ),
					function () {
						$this->fail( 'Waiting would not change this response.' );
					}
				);
				$this->fail( 'The response must fail the check: ' . $failure[0] );
			} catch ( RuntimeException $error ) {
				$this->assertStringContainsString( 'HTTP ' . $failure[2] . '; cURL ' . $failure[1] . ': ' . $failure[0], $error->getMessage() );
			}
			$this->assertCount( 1, $attempts, $failure[0] );
		}
	}

	public function test_directory_fails_in_advance_from_three_quarters_of_the_limit(): void {
		$limit = 16 * MB_IN_BYTES;

		$this->assertNull( points_contract_size_warning( 'BALIKOVNY', 7409570, $limit ) );
		$this->assertNull( points_contract_size_warning( 'BALIKOVNY', 12 * MB_IN_BYTES - 1, $limit ) );
		$this->assertSame(
			'BALIKOVNY directory has 12.0 MiB, 75 % of the plugin limit of 16.0 MiB (warning from 75 %). Raise Points::MAX_RESPONSE_BYTES before stores reject the directory.',
			points_contract_size_warning( 'BALIKOVNY', 12 * MB_IN_BYTES, $limit )
		);
		$this->assertStringContainsString( 'POST_OFFICE directory has 15.5 MiB, 96 %', (string) points_contract_size_warning( 'POST_OFFICE', (int) ( 15.5 * MB_IN_BYTES ), $limit ) );
	}

	public function test_failure_reason_reaches_the_run_annotations_and_the_step_output(): void {
		$output = tempnam( sys_get_temp_dir(), 'balikovna-output-' );
		file_put_contents( $output, "earlier=1\n" );

		ob_start();
		points_contract_report_failure( "BALIKOVNY directory has 12.0 MiB,\n75 % of the limit", $output );
		points_contract_report_failure( str_repeat( 'x', 600 ), $output );
		$printed = ob_get_clean();
		$written = file_get_contents( $output );
		unlink( $output );

		$this->assertStringStartsWith( "::error title=Pickup directory contract::BALIKOVNY directory has 12.0 MiB, 75 %25 of the limit\n", $printed );
		$this->assertSame( "earlier=1\nreason=BALIKOVNY directory has 12.0 MiB, 75 % of the limit\nreason=" . str_repeat( 'x', 500 ) . "\n", $written );

		ob_start();
		points_contract_report_failure( 'Outside GitHub Actions', null );
		$this->assertSame( "::error title=Pickup directory contract::Outside GitHub Actions\n", ob_get_clean() );
	}

	public function test_check_uses_the_plugin_limit_and_the_shared_helpers(): void {
		$check = file_get_contents( dirname( __DIR__ ) . '/.github/scripts/check-points-api.php' );

		$this->assertSame( 16 * MB_IN_BYTES, Points::MAX_RESPONSE_BYTES );
		$this->assertStringContainsString( '$limit           = Balikovna_WC\Points::MAX_RESPONSE_BYTES;', $check );
		$this->assertStringNotContainsString( 'MB_IN_BYTES', $check, 'The check must not keep its own copy of the limit.' );
		$this->assertStringContainsString( "require_once __DIR__ . '/points-contract.php';", $check );
		$this->assertStringContainsString( 'points_contract_download( ', $check );
		$this->assertStringContainsString( 'points_contract_size_warning( ', $check );
		$this->assertStringContainsString( "points_contract_report_failure( \$error->getMessage(), getenv( 'GITHUB_OUTPUT' ) ?: null );", $check );
		$this->assertStringNotContainsString( 'curl_init', $check );
		$this->assertStringContainsString( "ini_set( 'memory_limit', '256M' );", $check );
	}
}
