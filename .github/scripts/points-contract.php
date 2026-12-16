<?php
/**
 * Download, size warning and failure report of the daily pickup directory contract check.
 */

declare( strict_types=1 );

require_once __DIR__ . '/integration-download.php';

/**
 * Share of the plugin's response limit from which the check fails in advance.
 */
const POINTS_CONTRACT_WARNING_SHARE = 0.75;

/**
 * Perform one HTTPS request for a pickup directory.
 *
 * The response is requested compressed as WordPress requests it, and the limit
 * applies to the decompressed body as it does in the plugin.
 *
 * @return array{0:?string,1:string,2:int,3:int} Body or null, error message, cURL error number and HTTP status.
 */
function points_contract_transfer( string $url, int $limit ): array {
	$body     = '';
	$exceeded = false;
	$curl     = curl_init( $url );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_ENCODING       => '',
			CURLOPT_FAILONERROR    => true,
			CURLOPT_TIMEOUT        => 30,
			CURLOPT_USERAGENT      => 'Balikovna-Contract-Monitor',
			CURLOPT_WRITEFUNCTION  => function ( $handle, string $chunk ) use ( &$body, &$exceeded, $limit ): int {
				if ( strlen( $body ) + strlen( $chunk ) > $limit ) {
					$exceeded = true;
					return 0;
				}
				$body .= $chunk;
				return strlen( $chunk );
			},
		)
	);
	$success = (bool) curl_exec( $curl );
	$status  = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
	if ( $exceeded ) {
		return array( null, 'Response exceeded the plugin limit of ' . points_contract_mib( $limit ), CURLE_WRITE_ERROR, $status );
	}
	if ( ! $success ) {
		return array( null, curl_error( $curl ), curl_errno( $curl ), $status );
	}
	if ( 200 !== $status ) {
		return array( null, 'Unexpected response status', 0, $status );
	}
	return array( $body, '', 0, $status );
}

/**
 * Report a failed attempt and wait before the next one.
 */
function points_contract_wait( int $seconds, string $reason ): void {
	fwrite( STDERR, sprintf( "Pickup directory request failed (%s); retrying in %d s.\n", $reason, $seconds ) );
	sleep( $seconds );
}

/**
 * Download a pickup directory.
 *
 * Transient failures are repeated three times, after 10, 30 and 60 seconds, so
 * a momentary outage of the Czech Post API does not open an incident. A body
 * over the limit, a refused request or a redirect fails at once.
 *
 * @param callable|null $transfer One request, see points_contract_transfer(); replaced in tests.
 * @param callable|null $wait     Pause between attempts, see points_contract_wait(); replaced in tests.
 */
function points_contract_download( string $url, int $limit, ?callable $transfer = null, ?callable $wait = null ): string {
	$transfer = $transfer ?? 'points_contract_transfer';
	$wait     = $wait ?? 'points_contract_wait';
	$delays   = array( 10, 30, 60 );

	for ( $attempt = 0; ; ++$attempt ) {
		list( $body, $error, $errno, $status ) = $transfer( $url, $limit );
		if ( null !== $body ) {
			return $body;
		}
		$reason = sprintf( 'HTTP %d; cURL %d: %s', $status, $errno, $error );
		if ( ! isset( $delays[ $attempt ] ) || ! integration_download_is_transient( (int) $errno, (int) $status ) ) {
			throw new RuntimeException( $reason );
		}
		$wait( $delays[ $attempt ], $reason );
	}
}

/**
 * Describe a directory that has reached the warning share of the limit.
 *
 * The check then fails while the plugin still accepts the directory, so the
 * limit can be raised before stores stop refreshing it.
 *
 * @return string|null Null while the directory stays below the warning share.
 */
function points_contract_size_warning( string $type, int $bytes, int $limit ): ?string {
	if ( $bytes < $limit * POINTS_CONTRACT_WARNING_SHARE ) {
		return null;
	}
	return sprintf(
		'%s directory has %s, %d %% of the plugin limit of %s (warning from %d %%). Raise Points::MAX_RESPONSE_BYTES before stores reject the directory.',
		$type,
		points_contract_mib( $bytes ),
		(int) floor( 100 * $bytes / $limit ),
		points_contract_mib( $limit ),
		(int) round( 100 * POINTS_CONTRACT_WARNING_SHARE )
	);
}

/**
 * Report why the check failed: as an error annotation of the run and as the
 * step output `reason`, which the incident report puts into the issue.
 *
 * @param string|null $output_file Path from GITHUB_OUTPUT, null outside GitHub Actions.
 */
function points_contract_report_failure( string $reason, ?string $output_file ): void {
	$reason = substr( trim( (string) preg_replace( '/\s+/', ' ', $reason ) ), 0, 500 );
	echo '::error title=Pickup directory contract::' . str_replace( '%', '%25', $reason ) . "\n";
	if ( null !== $output_file && '' !== $output_file ) {
		file_put_contents( $output_file, 'reason=' . $reason . "\n", FILE_APPEND );
	}
}

/**
 * Format a byte count for messages.
 */
function points_contract_mib( int $bytes ): string {
	return sprintf( '%.1f MiB', $bytes / 1048576 );
}
