<?php
/**
 * Daily contract check of the public Czech Post pickup directory.
 *
 * Downloads both point types as the plugin does, runs the production parser on
 * them and fails in advance when a directory nears the plugin's size limit. The
 * reason of a failure becomes the step output `reason` for the incident report.
 *
 * Usage: php .github/scripts/check-points-api.php
 */

declare( strict_types=1 );

// The plugin parses the directory after wp_raise_memory_limit(), 256M by default; the
// runner's 128M would end a directory near the limit with a fatal error, not a warning.
ini_set( 'memory_limit', '256M' );

require dirname( __DIR__, 2 ) . '/tests/bootstrap.php';
require_once __DIR__ . '/points-contract.php';

$GLOBALS['wpdb'] = new Balikovna_Test_Lock_Database();
$limit           = Balikovna_WC\Points::MAX_RESPONSE_BYTES;
$warnings        = array();

try {
	foreach ( array( 'BALIKOVNY' => 'balikovna', 'POST_OFFICE' => 'cp_na_postu' ) as $type => $service ) {
		try {
			$body = points_contract_download( Balikovna_WC\Points::API_URL . '?type%5B%5D=' . $type, $limit );
		} catch ( RuntimeException $error ) {
			throw new RuntimeException( 'Pickup directory request failed: ' . $type . '; ' . $error->getMessage(), 0, $error );
		}
		try {
			$rows = json_decode( $body, true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $error ) {
			throw new RuntimeException( 'Pickup directory is not valid JSON: ' . $type . '; ' . $error->getMessage(), 0, $error );
		}
		if ( ! is_array( $rows ) || count( $rows ) < 100 || empty( $rows[0]['id'] ) ) {
			throw new RuntimeException( 'Unexpected pickup directory shape: ' . $type );
		}
		$total    = count( $rows );
		$first_id = $rows[0]['id'];
		// The production parser decodes the body again; both copies need not be held at once.
		unset( $rows );

		$GLOBALS['balikovna_test_points_http'] = function () use ( $body ) {
			return array( 'response' => array( 'code' => 200 ), 'body' => $body );
		};
		$point  = Balikovna_WC\Points::validate( array( 'id' => $first_id ), $service );
		$stored = Balikovna_WC\Points::directory_status( $type );
		if ( is_wp_error( $point ) || empty( $point['name'] ) || 'fresh' !== $stored['state'] || $stored['count'] < $total * 0.99 ) {
			throw new RuntimeException( 'Production pickup parser rejected the current directory: ' . $type );
		}
		echo $type . ': ' . $stored['count'] . ' canonical points, ' . strlen( $body ) . ' bytes, ' . (int) floor( 100 * strlen( $body ) / $limit ) . " % of the plugin limit.\n";

		$warning = points_contract_size_warning( $type, strlen( $body ), $limit );
		if ( null !== $warning ) {
			$warnings[] = $warning;
		}
		unset( $body, $GLOBALS['balikovna_test_points_http'] );
	}
	if ( $warnings ) {
		throw new RuntimeException( implode( ' ', $warnings ) );
	}
} catch ( Throwable $error ) {
	points_contract_report_failure( $error->getMessage(), getenv( 'GITHUB_OUTPUT' ) ?: null );
	fwrite( STDERR, (string) $error . "\n" );
	exit( 1 );
}
