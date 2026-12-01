<?php

/**
 * Fails a test during which the plugin raised a PHP warning, notice or deprecation.
 *
 * The error handler of the integration bootstrap replaces the one of PHPUnit,
 * so nothing else would report them.
 */
abstract class Balikovna_Integration_Test_Case extends PHPUnit\Framework\TestCase {
	protected function assertPostConditions(): void {
		$errors                                  = $GLOBALS['balikovna_integration_errors'];
		$GLOBALS['balikovna_integration_errors'] = array();
		$this->assertSame( array(), $errors, 'The plugin raised PHP warnings, notices or deprecations.' );
	}
}
