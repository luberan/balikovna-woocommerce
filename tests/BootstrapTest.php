<?php

use PHPUnit\Framework\TestCase;

/**
 * Helper scripts load the test bootstraps in a plain PHP process, where no
 * PHPUnit class exists.
 */
final class BootstrapTest extends TestCase {
	public function test_unit_bootstrap_works_in_a_process_without_phpunit(): void {
		$code    = 'require ' . var_export( __DIR__ . '/bootstrap.php', true ) . ';'
			. ' echo class_exists( "PHPUnit\\\\Framework\\\\TestCase" ) ? "phpunit" : "plain";'
			. ' $missing = array(); echo @$missing["key"], $missing["key"]; echo " done";';
		$process = proc_open(
			array( PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-r', $code ),
			array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
			$pipes
		);
		$this->assertIsResource( $process );
		$output = stream_get_contents( $pipes[1] );
		$errors = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );

		$this->assertSame( 0, proc_close( $process ), $errors );
		$this->assertSame( 'plain done', $output, 'A warning outside PHPUnit keeps the default PHP handling instead of a missing class error.' );
		// PHP 7.4 words it "Undefined index", PHP 8 "Undefined array key".
		$this->assertMatchesRegularExpression( '/Undefined (?:index|array key)/', $errors );
		$this->assertStringNotContainsString( 'Fatal', $errors );
	}

	public function test_integration_bootstrap_declares_no_phpunit_class_for_plain_scripts(): void {
		$bootstrap = file_get_contents( __DIR__ . '/integration/bootstrap.php' );

		// configure.php, upgrade.php and the E2E order verification require the bootstrap without PHPUnit.
		foreach ( array( 'integration/configure.php', 'integration/upgrade.php', 'e2e/verify-order.php' ) as $script ) {
			$this->assertStringContainsString( 'bootstrap.php', file_get_contents( __DIR__ . '/' . $script ), $script );
		}
		$this->assertDoesNotMatchRegularExpression( '/\bextends\s+\\\\?PHPUnit\b/', $bootstrap );
		$this->assertStringContainsString( "if ( class_exists( 'PHPUnit\\Framework\\TestCase' ) ) {\n\trequire_once __DIR__ . '/IntegrationTestCase.php';", str_replace( "\r\n", "\n", $bootstrap ) );
		$this->assertStringContainsString( 'extends PHPUnit\Framework\TestCase', file_get_contents( __DIR__ . '/integration/IntegrationTestCase.php' ) );
	}
}
