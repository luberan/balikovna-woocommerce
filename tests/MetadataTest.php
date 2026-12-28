<?php

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class MetadataTest extends TestCase {
	private function rootPath( $path ) {
		return dirname( __DIR__ ) . '/' . $path;
	}

	public function test_versions_are_clean_and_consistent(): void {
		$plugin = file_get_contents( $this->rootPath( 'balikovna-woocommerce.php' ) );
		$readme = file_get_contents( $this->rootPath( 'readme.txt' ) );
		preg_match( '/^[ \t\/*#@]*Version:\s*(.+)$/mi', $plugin, $header );
		preg_match( "/BALIKOVNA_WC_VERSION',\s*'([^']+)'/", $plugin, $constant );
		preg_match( '/^Stable tag:\s*(.+)$/mi', $readme, $stable );
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', trim( $header[1] ) );
		$this->assertSame( trim( $header[1] ), $constant[1] );
		$this->assertSame( trim( $header[1] ), trim( $stable[1] ) );
		$this->assertStringContainsString( 'Requires at least: 6.9', $plugin );
		$this->assertStringContainsString( 'Requires at least: 6.9', $readme );
		$this->assertMatchesRegularExpression( '/^ \* Requires Plugins: woocommerce\r?$/m', $plugin );
		$this->assertMatchesRegularExpression( '/^Tested up to: 7\.2\r?$/m', $readme );
		$this->assertStringContainsString( '| WordPress | 6.9 | 7.2 |', file_get_contents( $this->rootPath( 'README.md' ) ) );
		$this->assertStringContainsString( 'WC requires at least: 10.8', $plugin );
		$this->assertStringContainsString( 'WC tested up to: 11.4', $plugin );
		$this->assertStringContainsString( 'WC requires at least: 10.8', $readme );
		$this->assertStringContainsString( 'WC tested up to: 11.4', $readme );
		$this->assertStringContainsString( '| WooCommerce | 10.8 | 11.4.1 |', file_get_contents( $this->rootPath( 'README.md' ) ) );
		$profiles = json_decode( file_get_contents( $this->rootPath( 'tests/versions.json' ) ), true );
		$versions = $profiles['current'];
		$composer = json_decode( file_get_contents( $this->rootPath( 'composer.json' ) ), true );
		$this->assertSame( '7.2', $versions['wordpress'] );
		// Framework stubs can lag a patch release, those of WooCommerce also a minor one. WordPress spells X.Y.0 as X.Y.
		foreach ( array( 'wordpress' => 0, 'woocommerce' => 1 ) as $framework => $minor_lag ) {
			$stub   = $composer['require-dev'][ "php-stubs/{$framework}-stubs" ];
			$tested = array_pad( explode( '.', $versions[ $framework ] ), 3, '0' );
			$branch = explode( '.', $stub );
			$this->assertSame( $tested[0], $branch[0] );
			$this->assertLessThanOrEqual( $minor_lag, (int) $tested[1] - (int) $branch[1] );
			$this->assertTrue( version_compare( $stub, implode( '.', $tested ), '<=' ) );
		}
		$this->assertSame( '6.9', $profiles['minimum']['wordpress'] );
		$this->assertSame( '10.8.0', $profiles['minimum']['woocommerce'] );
	}

	public function test_updater_requires_the_release_asset(): void {
		$plugin  = file_get_contents( $this->rootPath( 'balikovna-woocommerce.php' ) );
		$updater = file_get_contents( $this->rootPath( 'includes/class-balikovna-update-checker.php' ) );
		$this->assertStringContainsString( 'Update_Checker::init()', $plugin );
		$this->assertStringContainsString( 'Api::REQUIRE_RELEASE_ASSETS', $updater );
		$this->assertStringContainsString( "\$checker->getUniqueName( 'vcs_update_detection_strategies' )", $updater );
		$this->assertStringContainsString( "array_intersect_key( (array) \$strategies, array( 'latest_release' => true ) )", $updater );
	}

	public function test_updater_never_falls_back_to_source_archives(): void {
		require_once $this->rootPath( 'includes/lib/plugin-update-checker/plugin-update-checker.php' );
		require_once $this->rootPath( 'includes/class-balikovna-update-checker.php' );
		$filter_name = 'balikovna_test_release_strategies';
		remove_all_filters( $filter_name );
		add_filter( $filter_name, array( Balikovna_WC\Update_Checker::class, 'filter_strategies' ) );
		$api = new class() extends \YahnisElsts\PluginUpdateChecker\v6p0\Vcs\GitHubApi {
			public $release;
			public $requests = array();
			public function __construct() {}
			protected function api( $url, $queryParams = array() ) {
				$this->requests[] = $url;
				if ( '/repos/:user/:repo/releases/latest' !== $url ) {
					throw new RuntimeException( 'Unexpected source archive fallback: ' . $url );
				}
				return $this->release;
			}
		};
		$api->enableReleaseAssets( '/^balikovna-woocommerce\.zip$/i', \YahnisElsts\PluginUpdateChecker\v6p0\Vcs\Api::REQUIRE_RELEASE_ASSETS );
		$api->setStrategyFilterName( $filter_name );
		$api->release = (object) array(
			'tag_name' => 'v9.0.0', 'zipball_url' => 'https://example.test/source.zip',
			'created_at' => '2026-09-07T00:00:00Z', 'assets' => array(),
		);
		$this->assertNull( $api->chooseReference( 'main' ) );
		$asset = (object) array( 'name' => 'other.zip', 'browser_download_url' => 'https://example.test/balikovna-woocommerce.zip', 'download_count' => 0 );
		$api->release->assets = array( $asset );
		$this->assertNull( $api->chooseReference( 'main' ) );
		$asset->name = 'balikovna-woocommerce.zip';
		$this->assertSame( $asset->browser_download_url, $api->chooseReference( 'main' )->downloadUrl );
		$api->release = new WP_Error( 'unavailable', 'Release unavailable' );
		$this->assertNull( $api->chooseReference( 'main' ) );
		$this->assertCount( 4, $api->requests );
		remove_all_filters( $filter_name );
	}

	public function test_blocks_bridge_has_cart_schema_and_update_callback(): void {
		$php = file_get_contents( $this->rootPath( 'includes/class-balikovna-blocks.php' ) );
		$js  = file_get_contents( $this->rootPath( 'assets/js/checkout-block.js' ) );
		$this->assertStringContainsString( 'CartSchema::IDENTIFIER', $php );
		$this->assertStringContainsString( 'register_update_callback', $php );
		$this->assertStringContainsString( "did_action( 'woocommerce_blocks_loaded' )", $php );
		$this->assertStringContainsString( 'packageKey', $js );
		$this->assertStringContainsString( 'event.source !== activeModal.iframe.contentWindow', $js );
		$this->assertStringContainsString( "[ 'pickerResult', 'pickResult' ].indexOf( data.message )", $js );
		$this->assertStringContainsString( "phone: String( data.phone || '' ).trim()", $js );
		$this->assertStringContainsString( 'setPageInert( wrap )', $js );
		$this->assertStringContainsString( 'activeModal === modal', $js );
		$this->assertStringContainsString( 'activeModal.saving && ! force', $js );
		$this->assertStringContainsString( "woocommerce_blocks_checkout_block_registration', array( \$this, 'register_integration' )", $php );
		$this->assertStringContainsString( "woocommerce_blocks_cart_block_registration', array( \$this, 'register_integration' )", $php );
		$this->assertStringNotContainsString( 'has_block(', $php );
		$this->assertStringContainsString( "wc.wcSettings.getSetting( NS + '_data', null )", $js );
		$this->assertStringNotContainsString( 'BalikovnaWCBlock', $js );
		$checkout = file_get_contents( $this->rootPath( 'includes/class-balikovna-checkout.php' ) );
		$this->assertStringNotContainsString( 'has_block(', $checkout );
		$this->assertStringContainsString( "'woocommerce_before_checkout_form', array( \$this, 'enqueue_classic_script' )", $checkout );
		$this->assertStringContainsString( 'woocommerce_after_checkout_validation', $checkout );
		$this->assertStringContainsString( 'woocommerce_cart_emptied', $checkout );
		$this->assertStringNotContainsString( 'woocommerce_checkout_order_processed', $checkout );
		$classic_js = file_get_contents( $this->rootPath( 'assets/js/checkout.js' ) );
		$plugin     = file_get_contents( $this->rootPath( 'includes/class-balikovna-plugin.php' ) );
		$this->assertStringContainsString( "['pickerResult', 'pickResult'].indexOf(data.message)", $classic_js );
		$this->assertStringContainsString( "phone: String(data.phone || '').trim()", $classic_js );
		$this->assertStringContainsString( "'messageId'    => self::WIDGET_MESSAGE_ID", $plugin );
		$this->assertStringContainsString( 'setPageInert($wrap[0])', $classic_js );
		$this->assertStringContainsString( 'modal === active', $classic_js );
	}

	public function test_ci_checks_all_first_party_javascript(): void {
		$ci = file_get_contents( $this->rootPath( '.github/workflows/ci.yml' ) );

		$this->assertStringContainsString( 'find assets/js -type f -name "*.js" -print0', $ci );
		$this->assertStringContainsString( 'xargs -0 -n1 node --check', $ci );
		$this->assertStringNotContainsString( 'node --check assets/js/checkout.js', $ci );
	}

	public function test_classic_checkout_uses_stored_row_error_reference(): void {
		$js = file_get_contents( $this->rootPath( 'assets/js/checkout.js' ) );

		$this->assertStringContainsString( '$rowError: $rowError', $js );
		$this->assertStringContainsString( "active.\$rowError.prop('hidden', true).empty()", $js );
		$this->assertStringContainsString( 'active.$rowError[0]', $js );
		$this->assertStringNotContainsString( 'active.rowError', $js );
	}

	public function test_blocks_schema_exposes_selection_phone(): void {
		$schema = ( new Balikovna_WC\Blocks() )->schema_callback();
		$this->assertSame(
			array( 'type' => 'string' ),
			$schema['selections']['items']['properties']['phone']
		);
	}

	public function test_plus_and_manual_tracking_are_registered(): void {
		$plugin = file_get_contents( $this->rootPath( 'includes/class-balikovna-plugin.php' ) );
		$order  = file_get_contents( $this->rootPath( 'includes/class-balikovna-order.php' ) );
		$this->assertStringContainsString( "methods['balikovna_plus']", $plugin );
		$this->assertStringContainsString( "woocommerce_process_shop_order_meta', array( \$this, 'save_tracking_numbers' ), 35", $order );
		$this->assertStringContainsString( "'parcelNumbers'", $order );
	}

	public function test_deactivation_hooks_stop_scheduled_work_across_the_network(): void {
		$plugin = file_get_contents( $this->rootPath( 'balikovna-woocommerce.php' ) );

		$this->assertStringContainsString( "'deactivate_woocommerce/woocommerce.php'", $plugin );
		$this->assertStringContainsString( 'Cleanup::woocommerce_deactivated( (bool) $network_wide )', $plugin );
		$this->assertStringContainsString( 'Cleanup::deactivate( (bool) $network_wide )', $plugin );
	}

	public function test_php_compatibility_check_targets_the_minimum_php_version(): void {
		$ruleset = simplexml_load_file( $this->rootPath( 'phpcs.xml.dist' ) );
		$configs = array();
		foreach ( $ruleset->config as $config ) {
			$configs[ (string) $config['name'] ] = (string) $config['value'];
		}

		// PHPCS ignores config elements nested inside a rule.
		$this->assertSame( '7.4-', $configs['testVersion'] ?? null );
		$this->assertCount( 0, $ruleset->xpath( '/ruleset/exclude-pattern' ), 'The bundled library stays in the PHP compatibility scan.' );
		$this->assertCount( 0, $ruleset->xpath( '/ruleset/rule[@ref="PHPCompatibilityWP"]/exclude-pattern' ) );
	}

	public function test_workflows_are_valid_and_actions_are_immutable(): void {
		foreach ( array( '.github/workflows/ci.yml', '.github/workflows/release-please.yml', '.github/workflows/points-contract.yml', '.github/workflows/dependabot-automerge.yml', '.github/workflows/composer-audit.yml' ) as $path ) {
			$contents = file_get_contents( $this->rootPath( $path ) );
			$this->assertIsArray( Yaml::parse( $contents ) );
			preg_match_all( '/uses:\s*[^@\s]+@([^\s#]+)/', $contents, $matches );
			foreach ( $matches[1] as $reference ) {
				$this->assertMatchesRegularExpression( '/^[0-9a-f]{40}$/', $reference );
			}
			$this->assertStringNotContainsString( 'RELEASE_PLEASE_TOKEN', $contents );
			$this->assertStringNotContainsString( '--clobber', $contents );
		}
		$release = file_get_contents( $this->rootPath( '.github/workflows/release-please.yml' ) );
		$this->assertStringContainsString( 'path: source', $release );
		$this->assertStringContainsString( 'path: tooling', $release );
		$this->assertStringContainsString( 'build-plugin.php source', $release );
		$ci = file_get_contents( $this->rootPath( '.github/workflows/ci.yml' ) );
		$this->assertStringNotContainsString( 'diff -u readme.txt', $ci );
	}

	public function test_translation_template_is_not_empty(): void {
		$pot = file_get_contents( $this->rootPath( 'languages/balikovna-wc.pot' ) );
		$this->assertSame( 1, preg_match( '/^msgid "(?!")/m', $pot ) );
	}

	public function test_changelog_does_not_repeat_entries(): void {
		$changelog = file_get_contents( $this->rootPath( 'CHANGELOG.md' ) );
		// Nested commits list several entries with one commit link; each entry appears once.
		preg_match_all( '~^\* .*/commit/[0-9a-f]{7,40}.*$~m', $changelog, $matches );
		$entries = array_map( 'trim', $matches[0] );
		$this->assertNotEmpty( $entries );
		$this->assertSame( count( array_unique( $entries ) ), count( $entries ) );
	}

	public function test_ci_runs_real_target_versions_and_bundled_dependency_checks(): void {
		$ci = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/ci.yml' ) ) );
		$integration = $ci['jobs']['integration'];
		$matrix = $integration['strategy']['matrix']['include'];
		$this->assertSame(
			array(
				'current/7.4/cpt/mariadb', 'current/7.4/hpos/mariadb', 'current/8.5/cpt/mariadb', 'current/8.5/hpos/mariadb',
				'current/8.6/cpt/mariadb', 'current/8.6/hpos/mariadb',
				'minimum/7.4/cpt/mariadb', 'minimum/7.4/hpos/mariadb', 'current/8.5/cpt/mysql', 'current/8.5/hpos/mysql',
				'current/8.6/cpt/mysql', 'current/8.6/hpos/mysql',
			),
			array_map( function ( $case ) { return $case['profile'] . '/' . $case['php'] . '/' . $case['storage'] . '/' . $case['database']; }, $matrix )
		);
		$this->assertSame( '${{ matrix.profile }}', $integration['env']['BALIKOVNA_TEST_VERSION_PROFILE'] );
		$this->assertSame( "\${{ matrix.database == 'mysql' && 'mysql:8.4' || 'mariadb:11.4.9' }}", $integration['services']['database']['image'] );
		$this->assertStringContainsString( 'matrix.database', $integration['name'] );
		$this->assertSame( array( '7.4', '8.2', '8.3', '8.4', '8.5', '8.6' ), $ci['jobs']['quality']['strategy']['matrix']['php'], 'Unit tests run on every supported PHP minor version.' );
		$commands = implode( "\n", array_column( $integration['steps'], 'run' ) );
		$this->assertStringContainsString( 'setup-integration.php', $commands );
		$this->assertStringContainsString( 'phpunit.integration.xml.dist', $commands );
		$this->assertStringContainsString( 'npm run test:e2e', $commands );
		$this->assertStringContainsString( 'setup-integration.php --baseline', $commands );
		$this->assertStringContainsString( 'tests/integration/upgrade.php', $commands );
		$this->assertStringContainsString( 'vendor-parsedown.php --check', implode( "\n", array_column( $ci['jobs']['quality']['steps'], 'run' ) ) );
	}

	public function test_dependabot_updates_all_ecosystems_daily_without_grouping_major_updates(): void {
		$config = Yaml::parse( file_get_contents( $this->rootPath( '.github/dependabot.yml' ) ) );
		$this->assertSame( 2, $config['version'] );
		$this->assertSame( array( 'github-actions', 'composer', 'npm' ), array_column( $config['updates'], 'package-ecosystem' ) );
		foreach ( $config['updates'] as $update ) {
			$this->assertSame( '/', $update['directory'] );
			$this->assertSame( 'daily', $update['schedule']['interval'] );
			$this->assertSame( 'Europe/Prague', $update['schedule']['timezone'] );
			foreach ( $update['groups'] as $group ) {
				$this->assertSame( array( 'minor', 'patch' ), $group['update-types'] );
			}
			$this->assertSame( array( 'default-days' => 7 ), $update['cooldown'], 'A fresh upstream release is not proposed immediately.' );
		}
	}

	public function test_development_only_changes_do_not_trigger_a_plugin_release(): void {
		$dependabot = Yaml::parse( file_get_contents( $this->rootPath( '.github/dependabot.yml' ) ) );
		$release    = json_decode( file_get_contents( $this->rootPath( '.release-please-config.json' ) ), true );
		$hidden     = array();
		foreach ( $release['changelog-sections'] as $section ) {
			$hidden[ $section['type'] ] = ! empty( $section['hidden'] );
		}

		$this->assertTrue( $hidden['ci'] );
		$this->assertTrue( $hidden['chore'] );
		$this->assertTrue( $hidden['test'] );
		$this->assertFalse( $hidden['fix'] );
		$this->assertFalse( $hidden['feat'] );
		foreach ( $dependabot['updates'] as $update ) {
			$this->assertTrue( $hidden[ $update['commit-message']['prefix'] ], $update['package-ecosystem'] );
		}
	}

	public function test_release_zip_is_built_without_write_access_and_published_only_when_attached(): void {
		$config  = json_decode( file_get_contents( $this->rootPath( '.release-please-config.json' ) ), true );
		$release = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/release-please.yml' ) ) );
		$build   = $release['jobs']['build-zip'];
		$publish = $release['jobs']['publish-zip'];

		// Sites are offered a release only after the ZIP is attached.
		$this->assertTrue( $config['draft'] );
		$this->assertTrue( $config['force-tag-creation'], 'release-please finds the previous release by its tag, which a draft does not create.' );

		$this->assertSame( array( 'contents' => 'read' ), $build['permissions'] );
		$refs = array();
		foreach ( $build['steps'] as $step ) {
			if ( isset( $step['uses'] ) && 0 === strpos( $step['uses'], 'actions/checkout@' ) ) {
				$refs[ $step['with']['path'] ] = $step['with']['ref'];
				$this->assertFalse( $step['with']['persist-credentials'] );
			}
			$this->assertArrayNotHasKey( 'env', $step, 'The build job receives no token.' );
		}

		$this->assertStringStartsWith( 'refs/tags/', $refs['source'] );
		$this->assertSame( 'main', $refs['tooling'] );

		$this->assertSame( array( 'release-please', 'build-zip' ), $publish['needs'] );
		$this->assertStringContainsString( "needs.build-zip.result == 'success'", $publish['if'] );
		$this->assertSame( array( 'contents' => 'write', 'id-token' => 'write', 'attestations' => 'write' ), $publish['permissions'] );
		foreach ( $publish['steps'] as $step ) {
			if ( isset( $step['uses'] ) ) {
				$this->assertStringStartsWith( 'actions/', $step['uses'], 'Only first-party actions run with write access.' );
			}
		}
		$uses = implode( "\n", array_column( $publish['steps'], 'uses' ) );
		$this->assertStringContainsString( 'actions/download-artifact@', $uses );
		$this->assertStringContainsString( 'actions/attest-build-provenance@', $uses );
		$commands = implode( "\n", array_column( $publish['steps'], 'run' ) );
		$attached  = strpos( $commands, 'gh release upload "$RELEASE_TAG" artifact/balikovna-woocommerce.zip' );
		$published = strpos( $commands, 'gh release edit "$RELEASE_TAG" --draft=false' );
		$this->assertIsInt( $attached );
		$this->assertIsInt( $published );
		$this->assertLessThan( $published, $attached, 'The release is published after the ZIP is attached.' );

		// A retry reuses an identical attached ZIP, stops on a different one and publishes only a draft.
		$this->assertStringContainsString( 'sha256sum artifact/balikovna-woocommerce.zip', $commands );
		$this->assertStringContainsString( 'if [ -z "$attached" ]; then', $commands );
		$this->assertStringContainsString( 'elif [ "$attached" = "$built" ]; then', $commands );
		$this->assertStringContainsString( 'exit 1', $commands );
		$this->assertLessThan( $published, strpos( $commands, '--json isDraft' ) );
	}

	public function test_dependabot_keeps_framework_stubs_with_their_integration_profiles(): void {
		$config = Yaml::parse( file_get_contents( $this->rootPath( '.github/dependabot.yml' ) ) );
		$updates = array_values( array_filter( $config['updates'], function ( $update ) {
			return 'composer' === $update['package-ecosystem'];
		} ) );
		$this->assertCount( 1, $updates );
		$this->assertSame( array( array( 'dependency-name' => 'php-stubs/*' ) ), $updates[0]['ignore'] );
	}

	public function test_composer_security_audit_checks_the_lockfile_daily_without_installing_dependencies(): void {
		$workflow = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/composer-audit.yml' ) ) );
		$this->assertArrayHasKey( 'workflow_dispatch', $workflow['on'] );
		$this->assertCount( 1, $workflow['on']['schedule'] );
		$this->assertMatchesRegularExpression( '/^\d+ \d+ \* \* \*$/', $workflow['on']['schedule'][0]['cron'] );
		$this->assertSame( array( 'contents' => 'read' ), $workflow['permissions'] );
		$job = $workflow['jobs']['audit'];
		$this->assertSame( 10, $job['timeout-minutes'] );
		$this->assertArrayNotHasKey( 'continue-on-error', $job );
		foreach ( $job['steps'] as $step ) {
			$this->assertArrayNotHasKey( 'continue-on-error', $step );
		}
		$commands = implode( "\n", array_column( $job['steps'], 'run' ) );
		$this->assertStringContainsString( 'composer validate --strict', $commands );
		$this->assertStringContainsString( 'composer audit --locked', $commands );
		$this->assertStringNotContainsString( 'composer install', $commands );
		$this->assertStringNotContainsString( 'composer update', $commands );
		$this->assertStringNotContainsString( '--no-dev', $commands );
		$npm = $workflow['jobs']['npm-audit'];
		$this->assertSame( 10, $npm['timeout-minutes'] );
		$this->assertStringContainsString( 'npm audit --package-lock-only', implode( "\n", array_column( $npm['steps'], 'run' ) ) );
	}

	public function test_required_ci_gate_checks_all_jobs_even_after_failure(): void {
		$ci = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/ci.yml' ) ) );
		$gate = $ci['jobs']['ci-result'];
		$this->assertArrayNotHasKey( 'workflow_dispatch', $ci['on'] );
		$this->assertSame( 'CI result', $gate['name'] );
		$this->assertSame( 'always()', $gate['if'] );
		$this->assertSame( array( 'php-lint', 'quality', 'integration' ), $gate['needs'] );
		$this->assertSame(
			array(
				'PHP_LINT' => '${{ needs.php-lint.result }}',
				'QUALITY' => '${{ needs.quality.result }}',
				'INTEGRATION' => '${{ needs.integration.result }}',
			),
			$gate['steps'][0]['env']
		);
		$this->assertStringContainsString( 'exit 1', $gate['steps'][0]['run'] );
	}

	public function test_privileged_dependabot_workflow_only_runs_trusted_base_code(): void {
		$workflow = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/dependabot-automerge.yml' ) ) );
		$this->assertArrayHasKey( 'pull_request_target', $workflow['on'] );
		$job = $workflow['jobs']['auto-merge'];
		$this->assertStringContainsString( "github.event.pull_request.user.login == 'dependabot[bot]'", $job['if'] );
		$this->assertStringContainsString( 'github.event.pull_request.head.repo.full_name == github.repository', $job['if'] );
		$this->assertSame( '${{ github.event.pull_request.base.sha }}', $job['steps'][0]['with']['ref'] );
		$this->assertFalse( $job['steps'][0]['with']['persist-credentials'] );
		$this->assertStringContainsString( '--disable', $job['steps'][1]['run'] );
		$this->assertArrayNotHasKey( 'if', $job['steps'][1] );
		$this->assertSame( "github.actor == 'dependabot[bot]'", $job['steps'][2]['if'] );
		$this->assertTrue( $workflow['concurrency']['cancel-in-progress'] );
	}

	public function test_release_changelog_is_prepared_before_manual_ci_approval_and_merge(): void {
		$release = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/release-please.yml' ) ) );
		$this->assertNotEmpty( $release['on']['schedule'] );
		$this->assertFalse( $release['concurrency']['cancel-in-progress'] );
		$this->assertArrayNotHasKey( 'actions', $release['jobs']['release-please']['permissions'] );
		$commands = implode( "\n", array_column( $release['jobs']['release-please']['steps'], 'run' ) );
		$this->assertStringContainsString( 'changelog-to-readme.php CHANGELOG.md readme.txt', $commands );
		$this->assertStringContainsString( 'git push origin "HEAD:$RELEASE_BRANCH"', $commands );
		$this->assertStringNotContainsString( 'gh workflow run ci.yml', $commands );
		$this->assertStringContainsString( 'Approve workflows to run', $commands );
		$this->assertStringContainsString( 'GITHUB_STEP_SUMMARY', $commands );
		$this->assertStringContainsString( 'gh api --method GET', $commands );
		$this->assertStringContainsString( 'head=$GITHUB_REPOSITORY_OWNER:$RELEASE_BRANCH', $commands );
		$this->assertStringNotContainsString( 'steps.release.outputs.pr', json_encode( $release ) );
		$this->assertSame( 'release-pr', $release['jobs']['release-please']['steps'][1]['id'] );
		$this->assertArrayNotHasKey( 'if', $release['jobs']['release-please']['steps'][1] );
		$this->assertStringNotContainsString( '[skip ci]', $commands );
		$this->assertStringNotContainsString( 'gh pr merge', $commands );
		$this->assertStringNotContainsString( 'git push', implode( "\n", array_column( $release['jobs']['build-zip']['steps'], 'run' ) ) );
	}

	public function test_directory_incidents_are_serialized_and_report_both_failure_and_recovery(): void {
		$workflow = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/points-contract.yml' ) ) );
		$this->assertFalse( $workflow['concurrency']['cancel-in-progress'] );
		$report = $workflow['jobs']['report'];
		$this->assertSame( 'directory', $report['needs'] );
		$this->assertStringContainsString( "needs.directory.result == 'success'", $report['if'] );
		$this->assertStringContainsString( "needs.directory.result == 'failure'", $report['if'] );
		$this->assertSame( 'write', $report['permissions']['issues'] );
		$this->assertArrayNotHasKey( 'issues', $workflow['permissions'] );

		// The reason written by the check reaches the issue, also from a failed job.
		$directory = $workflow['jobs']['directory'];
		$check     = array_values( array_filter( $directory['steps'], function ( $step ) {
			return isset( $step['run'] ) && 'php .github/scripts/check-points-api.php' === $step['run'];
		} ) );
		$this->assertCount( 1, $check );
		$this->assertSame( '${{ steps.' . $check[0]['id'] . '.outputs.reason }}', $directory['outputs']['reason'] );
		$this->assertSame( '${{ needs.directory.outputs.reason }}', end( $report['steps'] )['env']['DIRECTORY_REASON'] );
		$this->assertSame( 'node .github/scripts/report-points-contract.cjs', end( $report['steps'] )['run'] );
	}

	public function test_ci_cancels_only_stale_ci_runs_and_retains_failure_diagnostics(): void {
		$ci = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/ci.yml' ) ) );
		$this->assertTrue( $ci['concurrency']['cancel-in-progress'] );
		$this->assertSame( '${{ github.event.pull_request.number || github.ref }}', substr( $ci['concurrency']['group'], 3 ) );
		foreach ( array( 'php-lint' => 10, 'quality' => 15, 'integration' => 30, 'ci-result' => 5 ) as $job => $timeout ) {
			$this->assertSame( $timeout, $ci['jobs'][ $job ]['timeout-minutes'] );
		}
		$uploads = array_values( array_filter( $ci['jobs']['integration']['steps'], function ( $step ) {
			return isset( $step['uses'] ) && 0 === strpos( $step['uses'], 'actions/upload-artifact@' );
		} ) );
		$this->assertCount( 1, $uploads );
		$this->assertSame( 'failure()', $uploads[0]['if'] );
		$this->assertSame( 7, $uploads[0]['with']['retention-days'] );
		$this->assertStringContainsString( 'test-results/', $uploads[0]['with']['path'] );
		$this->assertStringContainsString( 'build/integration.log', $uploads[0]['with']['path'] );
		$this->assertStringContainsString( 'build/upgrade.log', $uploads[0]['with']['path'] );
		$this->assertStringContainsString( 'debug.log', $uploads[0]['with']['path'] );
		$this->assertStringContainsString( 'matrix.profile', $uploads[0]['with']['name'] );
		$this->assertStringContainsString( 'github.run_attempt', $uploads[0]['with']['name'] );
		foreach ( $ci['jobs']['integration']['steps'] as $step ) {
			if ( isset( $step['run'] ) && false !== strpos( $step['run'], 'tee build/' ) ) {
				$this->assertStringContainsString( 'set -e -o pipefail', $step['run'], 'Diagnostic logging must not mask a failed PHP command.' );
			}
		}
	}

	public function test_dependency_caches_store_downloads_and_remain_keyed_to_lock_files(): void {
		$ci = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/ci.yml' ) ) );
		foreach ( array( 'quality', 'integration' ) as $job ) {
			$steps = $ci['jobs'][ $job ]['steps'];
			$commands = implode( "\n", array_column( $steps, 'run' ) );
			$this->assertStringContainsString( 'composer config cache-files-dir', $commands );
			$caches = array_values( array_filter( $steps, function ( $step ) {
				return isset( $step['uses'] ) && 0 === strpos( $step['uses'], 'actions/cache@' );
			} ) );
			$this->assertCount( 1, $caches );
			$this->assertStringContainsString( "hashFiles('composer.lock')", $caches[0]['with']['key'] );
			$this->assertSame( '${{ steps.composer-cache.outputs.dir }}', $caches[0]['with']['path'] );
		}
		$node = array_values( array_filter( $ci['jobs']['integration']['steps'], function ( $step ) {
			return isset( $step['uses'] ) && 0 === strpos( $step['uses'], 'actions/setup-node@' );
		} ) );
		$this->assertSame( 'npm', $node[0]['with']['cache'] );
	}

	public function test_phpstan_is_blocking_and_targets_the_supported_php_floor_without_a_baseline(): void {
		$config = Yaml::parse( file_get_contents( $this->rootPath( 'phpstan.neon.dist' ) ) );
		$this->assertSame( 5, $config['parameters']['level'] );
		$this->assertSame( 70433, $config['parameters']['phpVersion'] );
		$this->assertArrayNotHasKey( 'ignoreErrors', $config['parameters'] );
		$this->assertCount( 1, $config['includes'] );
		$this->assertStringContainsString( 'phpstan-wordpress', $config['includes'][0] );
		$ci = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/ci.yml' ) ) );
		$this->assertStringContainsString( 'composer analyse', implode( "\n", array_column( $ci['jobs']['quality']['steps'], 'run' ) ) );
		$release = Yaml::parse( file_get_contents( $this->rootPath( '.github/workflows/release-please.yml' ) ) );
		$commands = implode( "\n", array_column( $release['jobs']['build-zip']['steps'], 'run' ) );
		$this->assertStringContainsString( 'php tooling/.github/scripts/build-plugin.php source', $commands );
		$this->assertStringNotContainsString( 'zip -r', $commands );
	}
}
