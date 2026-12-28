<?php

use Balikovna_WC\Order;
use Balikovna_WC\Points;
use Balikovna_WC\Shipping_Method_Base;
use PHPUnit\Framework\TestCase;

final class Balikovna_Test_Shipping_Method extends Shipping_Method_Base {
	public $rates = array();
	public $title = 'Test shipping';
	public function __construct() {}
	public function get_rate_id( $suffix = '' ) { return $this->id . ':1' . $suffix; }
	public function add_rate( $args = array() ) { $this->rates[] = $args; }

	public function resolve( $table, $weight ) {
		$this->weight_table = $table;
		return $this->resolve_weight_cost( $weight );
	}

	public function missing_metrics( $mode ) {
		$this->missing_metrics = $mode;
		return $this;
	}

	public function configure( $service_id, $service_codes, $parcel_type, $max_weight_kg ) {
		$this->id            = $service_id;
		$this->service       = Balikovna_WC\Services::get( $service_id );
		$this->service_codes = $service_codes;
		$this->parcel_type   = $parcel_type;
		$this->max_weight_kg = $max_weight_kg;
	}

	public function cost_for( $package, $service_id = 'balikovna', $free_shipping_min = '', $max_weight_kg = '', $cost_type = 'flat' ) {
		$this->id                = $service_id;
		$this->service           = Balikovna_WC\Services::get( $service_id );
		$this->cost              = '79';
		$this->cost_type         = $cost_type;
		$this->free_shipping_min = $free_shipping_min;
		$this->max_weight_kg     = $max_weight_kg;
		return $this->calculate_cost( $package );
	}
}

final class Balikovna_Test_Product {
	private $weight;
	private $dimensions;

	public function __construct( $weight, array $dimensions ) {
		$this->weight     = $weight;
		$this->dimensions = $dimensions;
	}

	public function get_weight() { return $this->weight; }
	public function get_length() { return $this->dimensions[0]; }
	public function get_width() { return $this->dimensions[1]; }
	public function get_height() { return $this->dimensions[2]; }
}

final class Balikovna_Test_Cart {
	private $contents;
	private $packages;

	public function __construct( array $contents, array $packages = array() ) {
		$this->contents = $contents;
		$this->packages = $packages;
	}

	public function get_cart() {
		return $this->contents;
	}

	public function get_shipping_packages() {
		return $this->packages;
	}
}

final class ShippingAndOrderTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['balikovna_test_wc']->session = new Balikovna_Test_Session();
		$GLOBALS['balikovna_test_wc']->cart    = null;
		$GLOBALS['balikovna_test_orders']      = array();
		$_POST = array();
	}

	public function test_weight_table_is_fail_closed(): void {
		$method = new Balikovna_Test_Shipping_Method();
		$this->assertSame( 119.0, $method->resolve( "5|79\n10|119\n15|159", 8 ) );
		$this->assertNull( $method->resolve( "5|79\n10|119\n15|159", 16 ) );
		$this->assertNull( $method->resolve( '', 1 ) );
		$this->assertNull( $method->resolve( 'invalid', 1 ) );
		$this->assertNull( $method->resolve( '5|-10', 1 ) );
	}

	public function test_package_exactly_at_a_limit_is_offered_despite_binary_rounding(): void {
		$package = function ( array $lines ) {
			$contents = array();
			foreach ( $lines as $line ) {
				$contents[] = array( 'data' => new Balikovna_Test_Product( $line[0], $line[2] ), 'quantity' => $line[1], 'line_total' => 100, 'line_tax' => 0 );
			}
			return array( 'destination' => array( 'country' => 'CZ' ), 'contents' => $contents );
		};
		$small   = array( 10, 10, 1 );
		$method  = new Balikovna_Test_Shipping_Method();
		$lines   = array( array( 0.1, 3, $small ), array( 8.3, 1, $small ), array( 6.4, 1, $small ) );
		$this->assertGreaterThan( 15.0, 0.1 * 3 + 8.3 + 6.4, 'The fixture reproduces the binary rounding.' );

		$this->assertSame( 79.0, $method->cost_for( $package( $lines ) ) );
		$this->assertNull( $method->cost_for( $package( array_merge( $lines, array( array( 0.001, 1, $small ) ) ) ) ), 'One gram over the limit is refused.' );

		$method->resolve( "15|159\n20|199", 1 );
		$this->assertSame( 159.0, $method->cost_for( $package( $lines ), 'balikovna', '', '', 'weight' ) );

		// 3 x 16.1 + 1.7 cm stacks to exactly 50 cm.
		$stack = array( array( 1, 3, array( 50, 50, 16.1 ) ), array( 1, 1, array( 50, 50, 1.7 ) ) );
		$this->assertSame( 79.0, $method->cost_for( $package( $stack ) ) );
	}

	public function test_shipping_settings_action_calls_the_boolean_saver_once(): void {
		$method = new class() extends Shipping_Method_Base {
			public $title = '';
			public $tax_status = '';
			public $method_title = 'Hook fixture';
			public $save_calls = 0;
			public function __construct() {
				$this->id = 'balikovna_hook_fixture';
				$this->service = Balikovna_WC\Services::get( 'balikovna' );
				$this->init();
			}
			public function init_form_fields() {}
			public function init_settings() {}
			public function process_admin_options() { ++$this->save_calls; return true; }
		};
		$hook = 'woocommerce_update_options_shipping_balikovna_hook_fixture';
		try {
			do_action( $hook );
			$this->assertSame( 1, $method->save_calls );
			$this->assertTrue( $method->process_admin_options() );
		} finally {
			remove_all_filters( $hook );
		}
	}

	public function test_weight_table_rejects_limits_that_collapse_when_saved(): void {
		$method = new Balikovna_Test_Shipping_Method();
		foreach ( array( '0.0001|10', "5.0001|10\n5.0002|20", str_repeat( '9', 400 ) . '|50', '5|' . str_repeat( '9', 400 ) ) as $table ) {
			try {
				$method->validate_textarea_field( 'weight_table', $table );
			} catch ( Exception $error ) {
				$this->assertNotSame( '', $error->getMessage() );
				continue;
			}
			$this->fail( 'A saved weight table must remain valid.' );
		}
	}

	public function test_invalid_weight_table_is_reported_to_the_zone_modal(): void {
		$method = new Balikovna_Test_Shipping_Method();
		$this->assertSame( "5.000|79.00\n10.000|119.00", $method->validate_textarea_field( 'weight_table', "10|119\n5,0|79" ) );
		\WC_Admin_Settings::$errors = array();
		try {
			$method->validate_textarea_field( 'weight_table', "2|59\n5,5|kč 89" );
			$this->fail( 'An invalid weight table must be rejected with an exception.' );
		} catch ( Exception $error ) {
			// WooCommerce turns validation exceptions into errors returned to the zone modal.
			$this->assertStringContainsString( 'kladná hmotnost|nezáporná cena', $error->getMessage() );
		}
		$this->assertSame( array(), \WC_Admin_Settings::$errors );
		$this->assertSame( 'kept', $method->validate_textarea_field( 'title', 'kept' ) );
	}

	public function test_free_shipping_cannot_bypass_weight_table_availability(): void {
		$method = new Balikovna_Test_Shipping_Method();
		$package = function ( $weight ) {
			return array(
				'destination' => array( 'country' => 'CZ' ),
				'contents' => array( array(
					'data' => new Balikovna_Test_Product( $weight, array( 20, 15, 10 ) ),
					'quantity' => 1, 'line_total' => 2000, 'line_tax' => 0,
				) ),
			);
		};
		$method->resolve( '5|79', 1 );
		foreach ( array( '', '1000' ) as $threshold ) {
			$this->assertNull( $method->cost_for( $package( 10 ), 'balikovna', $threshold, '', 'weight' ) );
			$this->assertNull( $method->cost_for( $package( '' ), 'balikovna', $threshold, '', 'weight' ) );
		}
		$this->assertSame( 79.0, $method->cost_for( $package( 5 ), 'balikovna', '', '', 'weight' ) );
		$this->assertSame( 0.0, $method->cost_for( $package( 5 ), 'balikovna', '1000', '', 'weight' ) );
		foreach ( array( '', 'invalid', '5|-10' ) as $table ) {
			$method->resolve( $table, 1 );
			$this->assertNull( $method->cost_for( $package( 1 ), 'balikovna', '1000', '', 'weight' ) );
		}
	}

	public function test_balikovna_limits_apply_before_flat_and_free_pricing(): void {
		$method  = new Balikovna_Test_Shipping_Method();
		$package = function ( $product, $country = 'CZ', $quantity = 1 ) {
			return array(
				'destination' => array( 'country' => $country ),
				'contents'    => array(
					array(
						'data'       => $product,
						'quantity'   => $quantity,
						'line_total' => 2000,
						'line_tax'   => 0,
					),
				),
			);
		};

		$this->assertSame( 79.0, $method->cost_for( $package( new Balikovna_Test_Product( 10, array( 40, 30, 20 ) ) ) ) );
		$this->assertNull( $method->cost_for( $package( new Balikovna_Test_Product( 16, array( 40, 30, 20 ) ) ) ) );
		$this->assertNull( $method->cost_for( $package( new Balikovna_Test_Product( 16, array( 40, 30, 20 ) ) ), 'balikovna', '1000' ) );
		$this->assertNull( $method->cost_for( $package( new Balikovna_Test_Product( 10, array( 51, 30, 20 ) ) ) ) );
		$this->assertSame( 79.0, $method->cost_for( $package( new Balikovna_Test_Product( '', array( 40, 30, 20 ) ) ) ) );
		$this->assertNull( $method->cost_for( $package( new Balikovna_Test_Product( '', array( 40, 30, 20 ) ) ), 'balikovna', '', '', 'weight' ) );
		$this->assertSame( 79.0, $method->cost_for( $package( new Balikovna_Test_Product( 10, array( '', 30, 20 ) ) ) ) );
		$this->assertSame( 79.0, $method->cost_for( $package( new Balikovna_Test_Product( 10, array( '', 30, 20 ) ) ), 'balikovna_na_adresu' ) );
		$this->assertNull( $method->cost_for( $package( new Balikovna_Test_Product( 10, array( 51, '', 20 ) ) ) ) );
		$this->assertNull( $method->cost_for( $package( new Balikovna_Test_Product( 10, array( 40, 30, 20 ) ), 'SK' ) ) );
	}

	public function test_fractional_quantities_count_in_full_toward_the_limits(): void {
		$method  = new Balikovna_Test_Shipping_Method();
		$package = function ( $quantity ) {
			return array(
				'destination' => array( 'country' => 'CZ' ),
				'contents'    => array( array( 'data' => new Balikovna_Test_Product( 10, array( 20, 10, 5 ) ), 'quantity' => $quantity ) ),
			);
		};

		$this->assertSame( 79.0, $method->cost_for( $package( 1.5 ) ) );
		$this->assertNull( $method->cost_for( $package( 1.6 ) ), '1.6 units of 10 kg exceed the 15 kg limit.' );
		$this->assertSame( 79.0, $method->missing_metrics( 'weight' )->cost_for( $package( '0.5' ) ), 'Half a unit still has a known weight.' );
		$this->assertNull( $method->missing_metrics( 'weight' )->cost_for( $package( 'two' ) ), 'A non-numeric quantity has no known weight.' );
	}

	public function test_limits_and_snapshots_convert_from_the_store_units(): void {
		$GLOBALS['balikovna_test_weight_unit']    = 'g';
		$GLOBALS['balikovna_test_dimension_unit'] = 'mm';
		try {
			$method  = new Balikovna_Test_Shipping_Method();
			$package = function ( $grams, array $millimetres ) {
				return array(
					'destination' => array( 'country' => 'CZ' ),
					'contents'    => array( array( 'data' => new Balikovna_Test_Product( $grams, $millimetres ), 'quantity' => 1, 'line_total' => 100, 'line_tax' => 0 ) ),
				);
			};

			$this->assertSame( 79.0, $method->cost_for( $package( 10000, array( 400, 300, 200 ) ) ), '10 kg in a 40 x 30 x 20 cm parcel fits.' );
			$this->assertNull( $method->cost_for( $package( 16000, array( 400, 300, 200 ) ) ), '16 kg exceeds the 15 kg limit.' );
			$this->assertNull( $method->cost_for( $package( 10000, array( 510, 300, 200 ) ) ), '51 cm exceeds the 50 cm limit.' );
			$method->resolve( "5|79\n10|119\n15|159", 1 );
			$this->assertSame( 119.0, $method->cost_for( $package( 7500, array( 400, 300, 200 ) ), 'balikovna', '', '', 'weight' ), 'The weight table is in kilograms.' );

			$item = new WC_Order_Item_Shipping( 'balikovna_na_adresu', '4' );
			Order::instance()->add_shipping_item_metadata( $item, '0', $package( 2500, array( 100, 100, 100 ) ), new WC_Order() );
			$this->assertSame( '2.500000', $item->get_meta( Order::META_PACKAGE_WEIGHT ) );

			$line = new WC_Order_Item_Product();
			Order::instance()->snapshot_line_item_weight( $line, 'key', array( 'data' => new Balikovna_Test_Product( 2500, array( 100, 100, 100 ) ) ), new WC_Order() );
			$this->assertSame( '2.500000', $line->get_meta( Order::META_UNIT_WEIGHT ) );
		} finally {
			unset( $GLOBALS['balikovna_test_weight_unit'], $GLOBALS['balikovna_test_dimension_unit'] );
		}
	}

	public function test_package_dimensions_bound_all_units_instead_of_only_one_product(): void {
		$method = new Balikovna_Test_Shipping_Method();
		$package = array( 'destination' => array( 'country' => 'CZ' ), 'contents' => array( array( 'data' => new Balikovna_Test_Product( 1, array( 30, 30, 30 ) ), 'quantity' => 2 ) ) );
		$this->assertNull( $method->cost_for( $package ) );
		$package['contents'][0]['data'] = new Balikovna_Test_Product( 1, array( 40, 30, 20 ) );
		$this->assertSame( 79.0, $method->cost_for( $package ) );
	}

	public function test_strict_metrics_filter_rejects_incomplete_balikovna_products(): void {
		add_filter(
			'balikovna_wc_require_complete_package_metrics',
			function () {
				return true;
			}
		);
		$method  = new Balikovna_Test_Shipping_Method();
		$package = array(
			'destination' => array( 'country' => 'CZ' ),
			'contents'    => array(
				array(
					'data'       => new Balikovna_Test_Product( 10, array( 40, '', 20 ) ),
					'quantity'   => 1,
					'line_total' => 1000,
					'line_tax'   => 210,
				),
			),
		);

		try {
			$this->assertNull( $method->cost_for( $package, 'balikovna' ) );
			$this->assertNull( $method->cost_for( $package, 'balikovna_na_adresu' ) );
			$this->assertNull( $method->cost_for( $package, 'balikovna_plus' ) );
		} finally {
			remove_all_filters( 'balikovna_wc_require_complete_package_metrics' );
		}
	}

	public function test_incomplete_item_cannot_hide_known_limit_violation_in_mixed_package(): void {
		$method  = new Balikovna_Test_Shipping_Method();
		$package = array(
			'destination' => array( 'country' => 'CZ' ),
			'contents'    => array(
				array(
					'data'       => new Balikovna_Test_Product( 5, array( 40, 30, 20 ) ),
					'quantity'   => 2,
					'line_total' => 1000,
					'line_tax'   => 210,
				),
				array(
					'data'       => new Balikovna_Test_Product( '', array( 51, '', 20 ) ),
					'quantity'   => 1,
					'line_total' => 500,
					'line_tax'   => 105,
				),
			),
		);

		$this->assertNull( $method->cost_for( $package, 'balikovna' ) );
		$this->assertNull( $method->cost_for( $package, 'balikovna_na_adresu' ) );
	}

	public function test_free_shipping_threshold_uses_the_whole_cart_across_packages(): void {
		$method  = new Balikovna_Test_Shipping_Method();
		$product = new Balikovna_Test_Product( 5, array( 20, 15, 10 ) );
		$item    = array(
			'data'       => $product,
			'quantity'   => 1,
			'line_total' => 600,
			'line_tax'   => 0,
		);
		$package = array(
			'destination' => array( 'country' => 'CZ' ),
			'contents'    => array( $item ),
		);

		$this->assertSame( 79.0, $method->cost_for( $package, 'balikovna', '1000' ) );
		$GLOBALS['balikovna_test_wc']->cart = new Balikovna_Test_Cart( array( $item, $item ) );
		$this->assertSame( 0.0, $method->cost_for( $package, 'balikovna', '1000' ) );
	}

	public function test_balikovna_plus_enforces_standard_contract_and_dimension_limits(): void {
		$method  = new Balikovna_Test_Shipping_Method();
		$package = function ( $weight, array $dimensions ) {
			return array(
				'destination' => array( 'country' => 'CZ' ),
				'contents'    => array(
					array(
						'data'       => new Balikovna_Test_Product( $weight, $dimensions ),
						'quantity'   => 1,
						'line_total' => 1000,
						'line_tax'   => 210,
					),
				),
			);
		};

		$this->assertSame( 79.0, $method->cost_for( $package( 31.5, array( 150, 80, 60 ) ), 'balikovna_plus' ) );
		$this->assertNull( $method->cost_for( $package( 32, array( 150, 80, 60 ) ), 'balikovna_plus' ) );
		$this->assertSame( 79.0, $method->cost_for( $package( 50, array( 150, 80, 60 ) ), 'balikovna_plus', '', '50' ) );
		$this->assertNull( $method->cost_for( $package( 50.1, array( 150, 80, 60 ) ), 'balikovna_plus', '', '50' ) );
		$this->assertNull( $method->cost_for( $package( 20, array( 180, 80, 50 ) ), 'balikovna_plus' ) );
		$this->assertNull( $method->cost_for( $package( 20, array( 201, 50, 40 ) ), 'balikovna_plus' ) );
	}

	public function test_instance_can_refuse_products_without_weight_or_dimensions(): void {
		$package = function ( $weight, array $dimensions ) {
			return array(
				'destination' => array( 'country' => 'CZ' ),
				'contents'    => array(
					array(
						'data'     => new Balikovna_Test_Product( $weight, $dimensions ),
						'quantity' => 1,
					),
				),
			);
		};
		$complete   = $package( 2, array( 20, 15, 10 ) );
		$no_weight  = $package( '', array( 20, 15, 10 ) );
		$no_size    = $package( 2, array( '', '', '' ) );
		$method     = new Balikovna_Test_Shipping_Method();
		$expected   = array(
			'allow'  => array( 79.0, 79.0, 79.0 ),
			'weight' => array( 79.0, null, 79.0 ),
			'all'    => array( 79.0, null, null ),
		);
		foreach ( $expected as $mode => $costs ) {
			$method->missing_metrics( $mode );
			$this->assertSame(
				$costs,
				array( $method->cost_for( $complete ), $method->cost_for( $no_weight ), $method->cost_for( $no_size ) ),
				$mode
			);
		}

		// The filter still has the last word for a single package.
		add_filter(
			'balikovna_wc_require_complete_package_metrics',
			function () {
				return true;
			}
		);
		try {
			$this->assertNull( $method->missing_metrics( 'allow' )->cost_for( $no_size ) );
		} finally {
			remove_all_filters( 'balikovna_wc_require_complete_package_metrics' );
		}
	}

	public function test_untracked_long_tracking_number_is_reported_when_tracking_is_enabled(): void {
		$save = function ( $number ) {
			$item  = new WC_Order_Item_Shipping( 'cp_do_ruky', '5', array(), 12 );
			$_POST = array(
				Order::TRACKING_NONCE_NAME   => wp_create_nonce( Order::TRACKING_NONCE_ACTION ),
				'balikovna_tracking_numbers' => array( '12' => $number ),
			);
			WC_Admin_Meta_Boxes::$errors = array();
			Order::instance()->save_tracking_numbers( 123, new WC_Order( array( $item ) ) );
			$this->assertSame( $number, $item->get_meta( Order::META_TRACKING_NUMBER ), 'The number is saved either way.' );
			return WC_Admin_Meta_Boxes::$errors;
		};
		try {
			$GLOBALS['balikovna_test_options'][ Balikovna_WC\Tracking_Settings::OPTION_NAME ] = array( 'enabled' => true );
			$this->assertSame( array(), $save( 'DR1234567890E' ) );
			$errors = $save( 'DR12345678901234567E' );
			$this->assertCount( 1, $errors );
			$this->assertStringContainsString( 'DR12345678901234567E', $errors[0] );

			$GLOBALS['balikovna_test_options'][ Balikovna_WC\Tracking_Settings::OPTION_NAME ] = array( 'enabled' => false );
			$this->assertSame( array(), $save( 'DR12345678901234567E' ), 'Nothing is reported while tracking is off.' );
		} finally {
			unset( $GLOBALS['balikovna_test_options'][ Balikovna_WC\Tracking_Settings::OPTION_NAME ] );
			WC_Admin_Meta_Boxes::$errors = array();
		}
	}

	public function test_rate_snapshots_the_effective_contract_weight_limit(): void {
		$method = new Balikovna_Test_Shipping_Method();
		$package = array( 'destination' => array( 'country' => 'CZ' ), 'contents' => array( array( 'data' => new Balikovna_Test_Product( 40, array( 100, 50, 40 ) ), 'quantity' => 1 ) ) );
		$method->cost_for( $package, 'balikovna_plus', '', '50' );
		$method->calculate_shipping( $package );
		$this->assertSame( '50', $method->order_item_settings()[ Order::META_MAX_WEIGHT ] );
		$this->assertArrayNotHasKey( 'meta_data', $method->rates[0], 'Contract settings stay out of the rate returned by the Store API.' );
		$this->assertNull( $method->cost_for( $package, 'balikovna_na_adresu', '', '500' ) );
	}

	public function test_balikovna_requires_valid_recipient_contact(): void {
		$valid = Balikovna_WC\Services::recipient_contact_errors(
			array( 'balikovna' ),
			'customer@example.test',
			'+420 777 123 456'
		);
		$invalid = Balikovna_WC\Services::recipient_contact_errors(
			array( 'balikovna_na_adresu' ),
			'not-an-email',
			'777123456'
		);

		$this->assertSame( array(), $valid );
		$this->assertArrayHasKey( 'balikovna_email_required', $invalid );
		$this->assertArrayHasKey( 'balikovna_phone_required', $invalid );
	}

	public function test_each_shipping_item_retains_its_own_point(): void {
		$balikovna = Points::sanitize( array( 'id' => 'B10000', 'name' => 'Praha 10', 'type' => 'BALIKOVNY' ) );
		$postOffice = Points::sanitize( array( 'id' => 'P10003', 'name' => 'Depo Praha', 'type' => 'POST_OFFICE' ) );
		$order = new WC_Order(
			array(
				new WC_Order_Item_Shipping( 'balikovna', '4', array( Order::META_KEY => $balikovna, Order::META_PACKAGE_KEY => '0' ) ),
				new WC_Order_Item_Shipping( 'cp_na_postu', '7', array( Order::META_KEY => $postOffice, Order::META_PACKAGE_KEY => '1' ) ),
			)
		);

		$shipments = Order::get_shipments( $order );
		$this->assertCount( 2, $shipments );
		$this->assertSame( 'B10000', $shipments[0]['point']['id'] );
		$this->assertSame( 'P10003', $shipments[1]['point']['id'] );
	}

	public function test_shipping_item_snapshots_package_contents_value_without_shipping(): void {
		$item    = new WC_Order_Item_Shipping( 'balikovna_na_adresu', '4' );
		$package = array(
			'contents' => array(
				array(
					'data'       => new Balikovna_Test_Product( 2, array( 20, 15, 10 ) ),
					'quantity'   => 2,
					'line_total' => 200,
					'line_tax'   => 42,
				),
			),
		);

		Order::instance()->add_shipping_item_metadata( $item, '0', $package, new WC_Order() );

		$this->assertSame( '242.00', $item->get_meta( Order::META_PACKAGE_VALUE ) );
		$this->assertSame( '4.000000', $item->get_meta( Order::META_PACKAGE_WEIGHT ) );
	}

	public function test_stale_order_meta_is_ignored_for_unrelated_shipping_item(): void {
		$order = new WC_Order(
			array( new WC_Order_Item_Shipping( 'flat_rate', '2' ) ),
			array(
				Order::META_KEY       => array( 'id' => 'B10000', 'name' => 'Old point' ),
				'_balikovna_service' => 'balikovna',
			)
		);
		$this->assertSame( array(), Order::get_shipments( $order ) );
	}

	public function test_draft_refreshes_snapshots_for_each_package_without_rate_change(): void {
		WC()->session->set( 'chosen_shipping_methods', array( 'balikovna_na_adresu:4', 'balikovna_na_adresu:4' ) );
		$packages = array(
			array( 'contents' => array( array( 'data' => new Balikovna_Test_Product( 2, array( 20, 15, 10 ) ), 'quantity' => 3, 'line_total' => 300, 'line_tax' => 63 ) ) ),
			array( 'contents' => array( array( 'data' => new Balikovna_Test_Product( 1, array( 20, 15, 10 ) ), 'quantity' => 2, 'line_total' => 80, 'line_tax' => 0 ) ) ),
		);
		WC()->cart = new Balikovna_Test_Cart( array(), $packages );
		$items = array();
		foreach ( array( '0', '1' ) as $package_key ) {
			$items[] = new WC_Order_Item_Shipping( 'balikovna_na_adresu', '4', array(
				Order::META_PACKAGE_KEY => $package_key,
				Order::META_PACKAGE_WEIGHT => '2',
				Order::META_PACKAGE_VALUE => '100',
			) );
		}

		Order::sync_shipping_points( new WC_Order( $items ) );

		$this->assertSame( '6.000000', $items[0]->get_meta( Order::META_PACKAGE_WEIGHT ) );
		$this->assertSame( '363.00', $items[0]->get_meta( Order::META_PACKAGE_VALUE ) );
		$this->assertSame( '2.000000', $items[1]->get_meta( Order::META_PACKAGE_WEIGHT ) );
		$this->assertSame( '80.00', $items[1]->get_meta( Order::META_PACKAGE_VALUE ) );
	}

	public function test_draft_without_matching_package_invalidates_old_snapshots(): void {
		WC()->session->set( 'chosen_shipping_methods', array( 'balikovna_na_adresu:4' ) );
		$item = new WC_Order_Item_Shipping( 'balikovna_na_adresu', '4', array(
			Order::META_PACKAGE_KEY => 'missing',
			Order::META_PACKAGE_WEIGHT => '2',
			Order::META_PACKAGE_VALUE => '100',
		) );

		$item->update_meta_data( Order::META_CONTENTS_SIGNATURE, 'old-contents' );
		Order::sync_shipping_points( new WC_Order( array( $item ) ) );

		$this->assertSame( '0', $item->get_meta( Order::META_PACKAGE_WEIGHT ) );
		$this->assertSame( '', $item->get_meta( Order::META_PACKAGE_VALUE ) );
		$this->assertSame( '', $item->get_meta( Order::META_CONTENTS_SIGNATURE ) );
	}

	public function test_admin_save_preserves_snapshots_until_contents_change(): void {
		$item = new WC_Order_Item_Shipping( 'balikovna_na_adresu', '4', array(
			Order::META_PACKAGE_WEIGHT => '2',
			Order::META_PACKAGE_VALUE => '100',
		) );
		$original = new WC_Order( array( $item ), array(), array(), array( new WC_Order_Item_Product( array(), 1, null, 100, 0 ) ) );
		$GLOBALS['balikovna_test_orders'][1] = $original;
		Order::instance()->capture_order_contents( 1 );
		Order::instance()->refresh_order_summary( 1 );
		$this->assertSame( '2', $item->get_meta( Order::META_PACKAGE_WEIGHT ) );
		$this->assertSame( '100', $item->get_meta( Order::META_PACKAGE_VALUE ) );

		$GLOBALS['balikovna_test_orders'][1] = new WC_Order( array( $item ), array(), array(), array( new WC_Order_Item_Product( array(), 3, null, 300, 0 ) ) );
		Order::instance()->refresh_order_summary( 1 );

		$this->assertSame( '', $item->get_meta( Order::META_PACKAGE_WEIGHT ) );
		$this->assertSame( '', $item->get_meta( Order::META_PACKAGE_VALUE ) );
	}

	public function test_order_item_takes_contract_settings_from_its_shipping_instance(): void {
		$method = new Balikovna_Test_Shipping_Method();
		$method->configure( 'balikovna_plus', '7+45+S', 'DE', '50' );
		$GLOBALS['balikovna_test_shipping_methods'] = array( 4 => $method );
		$package = array( 'contents' => array() );
		try {
			$item = new WC_Order_Item_Shipping( 'balikovna_plus', '4' );
			Order::instance()->add_shipping_item_metadata( $item, '0', $package, new WC_Order() );
			$this->assertSame( '7+45+S', $item->get_meta( Order::META_SERVICE_CODES ) );
			$this->assertSame( 'DE', $item->get_meta( Order::META_PARCEL_TYPE ) );
			$this->assertSame( '50', $item->get_meta( Order::META_MAX_WEIGHT ) );

			$other_service = new WC_Order_Item_Shipping( 'cp_do_ruky', '4' );
			Order::instance()->add_shipping_item_metadata( $other_service, '0', $package, new WC_Order() );
			$this->assertSame( '', $other_service->get_meta( Order::META_SERVICE_CODES ), 'Settings of another service are never copied.' );

			$unknown_instance = new WC_Order_Item_Shipping( 'balikovna_plus', '9' );
			Order::instance()->add_shipping_item_metadata( $unknown_instance, '0', $package, new WC_Order() );
			$this->assertSame( '', $unknown_instance->get_meta( Order::META_PARCEL_TYPE ) );
		} finally {
			unset( $GLOBALS['balikovna_test_shipping_methods'] );
		}
	}

	public function test_tracking_window_starts_when_the_tracking_number_is_saved(): void {
		$item   = new WC_Order_Item_Shipping( 'cp_do_ruky', '4', array( Order::META_TRACKING_NUMBER => 'DR1234567890E' ) );
		$before = time();

		Order::instance()->remove_stale_shipping_metadata( $item, null );
		$this->assertGreaterThanOrEqual( $before, $item->get_meta( Order::META_TRACKING_SINCE ) );
		$this->assertSame( 'DR1234567890E', $item->get_meta( Order::META_TRACKING_SINCE_NUMBER ) );

		$item->update_meta_data( Order::META_TRACKING_SINCE, 1000 );
		Order::instance()->remove_stale_shipping_metadata( $item, null );
		$this->assertSame( 1000, $item->get_meta( Order::META_TRACKING_SINCE ), 'Saving the same number again keeps the window.' );

		$item->update_meta_data( Order::META_TRACKING_NUMBER, 'DR0000000000E' );
		Order::instance()->remove_stale_shipping_metadata( $item, null );
		$this->assertGreaterThanOrEqual( $before, $item->get_meta( Order::META_TRACKING_SINCE ) );
		$this->assertSame( 'DR0000000000E', $item->get_meta( Order::META_TRACKING_SINCE_NUMBER ) );

		$item->delete_meta_data( Order::META_TRACKING_NUMBER );
		Order::instance()->remove_stale_shipping_metadata( $item, null );
		$this->assertSame( '', $item->get_meta( Order::META_TRACKING_SINCE ) );
		$this->assertSame( '', $item->get_meta( Order::META_TRACKING_SINCE_NUMBER ) );
	}

	public function test_status_only_save_of_an_unstamped_parcel_keeps_its_order_date_window(): void {
		// The number was stored before the tracking window was recorded per shipment.
		$GLOBALS['balikovna_test_item_meta'] = array( 10 => array( Order::META_TRACKING_NUMBER => 'DR1234567890E' ) );
		$order                               = new WC_Order( array(), array(), array(), array(), array( 'id' => 321, 'date_created' => 1000, 'date_modified' => 1000 ) );
		$GLOBALS['balikovna_test_orders']    = array( 321 => $order );
		try {
			$item = new WC_Order_Item_Shipping( 'cp_do_ruky', '4', array( Order::META_TRACKING_NUMBER => 'DR1234567890E' ), 10, 321 );
			$item->update_meta_data( Order::META_STATUS_TRACKING_NUMBER, 'DR1234567890E' );
			$item->update_meta_data( Order::META_STATUS_CODE, '44/01' );
			Order::instance()->remove_stale_shipping_metadata( $item, null );
			Order::instance()->touch_order_after_tracking_change( $item );

			$this->assertSame( '', $item->get_meta( Order::META_TRACKING_SINCE ), 'Saving a status does not start a new tracking window.' );
			$this->assertSame( '', $item->get_meta( Order::META_TRACKING_SINCE_NUMBER ) );
			$this->assertSame( '44/01', $item->get_meta( Order::META_STATUS_CODE ) );
			$this->assertSame( 1000, $order->get_date_modified()->getTimestamp() );

			$before = time();
			$item->update_meta_data( Order::META_TRACKING_NUMBER, 'DR0000000000E' );
			Order::instance()->remove_stale_shipping_metadata( $item, null );
			$this->assertGreaterThanOrEqual( $before, $item->get_meta( Order::META_TRACKING_SINCE ), 'A replaced number starts its own window.' );
		} finally {
			unset( $GLOBALS['balikovna_test_item_meta'] );
		}
	}

	public function test_new_tracking_number_marks_its_order_as_modified(): void {
		$old                              = time() - 60 * DAY_IN_SECONDS;
		$order                            = new WC_Order( array(), array(), array(), array(), array( 'id' => 322, 'date_created' => $old, 'date_modified' => $old ) );
		$GLOBALS['balikovna_test_orders'] = array( 322 => $order );
		$item                             = new WC_Order_Item_Shipping( 'cp_do_ruky', '4', array( Order::META_TRACKING_NUMBER => 'DR1234567890E' ), 11, 322 );

		// An integration that saves only the shipping item, without saving the order.
		Order::instance()->remove_stale_shipping_metadata( $item, null );
		Order::instance()->touch_order_after_tracking_change( $item );
		$this->assertGreaterThanOrEqual( time() - 5, $order->get_date_modified()->getTimestamp(), 'The tracking query selects orders by modification date.' );

		$order->set_date_modified( $old );
		Order::instance()->remove_stale_shipping_metadata( $item, null );
		Order::instance()->touch_order_after_tracking_change( $item );
		$this->assertSame( $old, $order->get_date_modified()->getTimestamp(), 'An unchanged number does not modify the order again.' );

		Order::instance()->touch_order_after_tracking_change( new stdClass() );
		$unsaved = new WC_Order_Item_Shipping( 'cp_do_ruky', '4', array( Order::META_TRACKING_NUMBER => 'DR1234567890E' ) );
		Order::instance()->remove_stale_shipping_metadata( $unsaved, null );
		Order::instance()->touch_order_after_tracking_change( $unsaved );
		$this->assertSame( $old, $order->get_date_modified()->getTimestamp() );
	}

	public function test_order_hooks_ignore_objects_that_are_not_orders(): void {
		ob_start();
		foreach ( array( new stdClass(), false, null ) as $not_an_order ) {
			Order::instance()->email_after_order_table( $not_an_order, false, false, null );
			Order::instance()->email_after_order_table( $not_an_order, false, true, null );
			Order::instance()->order_details( $not_an_order );
			Order::instance()->admin_after_shipping( $not_an_order );
			Order::instance()->render_orders_column( 'balikovna', $not_an_order );
		}
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_stale_plus_parcel_type_is_removed_after_shipping_method_change(): void {
		$item = new WC_Order_Item_Shipping(
			'cp_do_ruky',
			'4',
			array(
				Order::META_PARCEL_TYPE    => 'DE',
				Order::META_TRACKING_NUMBER => 'DR1234567890E',
			)
		);

		Order::instance()->remove_stale_shipping_metadata( $item, null );

		$this->assertSame( '', $item->get_meta( Order::META_PARCEL_TYPE ) );
		$this->assertSame( 'DR1234567890E', $item->get_meta( Order::META_TRACKING_NUMBER ) );
		$this->assertSame( 'DR', Order::get_shipments( new WC_Order( array( $item ) ) )[0]['parcelType'] );
	}

	public function test_contract_settings_follow_the_shipping_instance_even_within_one_service(): void {
		$item = new WC_Order_Item_Shipping(
			'balikovna_plus',
			'9',
			array(
				Order::META_RATE_ID       => 'balikovna_plus:4',
				Order::META_MAX_WEIGHT    => '50',
				Order::META_SERVICE_CODES => '7+45',
				Order::META_PARCEL_TYPE   => 'DV',
			)
		);
		Order::instance()->remove_stale_shipping_metadata( $item, null );
		$this->assertSame( 'balikovna_plus:9', $item->get_meta( Order::META_RATE_ID ) );
		$this->assertSame( '', $item->get_meta( Order::META_SERVICE_CODES ) );
		$this->assertSame( '', $item->get_meta( Order::META_PARCEL_TYPE ) );
		$this->assertSame( 31.5, Order::get_shipments( new WC_Order( array( $item ) ) )[0]['maxWeightKg'] );
	}

	public function test_contract_settings_of_the_previous_method_are_dropped_after_shipping_method_change(): void {
		$item = new WC_Order_Item_Shipping(
			'balikovna_plus',
			'4',
			array(
				Order::META_RATE_ID       => 'balikovna:4',
				Order::META_MAX_WEIGHT    => '15',
				Order::META_SERVICE_CODES => '7+45',
			)
		);

		Order::instance()->remove_stale_shipping_metadata( $item, null );

		$this->assertSame( '', $item->get_meta( Order::META_SERVICE_CODES ), 'Service codes of Balíkovna do not apply to Balíkovna plus.' );
		$this->assertSame( 'balikovna_plus:4', $item->get_meta( Order::META_RATE_ID ) );
		$this->assertSame( 31.5, Order::get_shipments( new WC_Order( array( $item ) ) )[0]['maxWeightKg'], 'The limit of the new service applies.' );

		$unchanged = new WC_Order_Item_Shipping(
			'balikovna_plus',
			'4',
			array(
				Order::META_RATE_ID       => 'balikovna_plus:4',
				Order::META_MAX_WEIGHT    => '50',
				Order::META_SERVICE_CODES => '7+45',
			)
		);
		Order::instance()->remove_stale_shipping_metadata( $unchanged, null );
		$this->assertSame( '50', $unchanged->get_meta( Order::META_MAX_WEIGHT ) );
		$this->assertSame( '7+45', $unchanged->get_meta( Order::META_SERVICE_CODES ) );
	}

	public function test_synchronized_item_meta_is_hidden_from_the_order_item_editor(): void {
		$hidden = Order::instance()->hide_internal_item_meta( array( '_qty', Order::META_STATUS_CODE ) );

		$this->assertContains( '_qty', $hidden, 'Keys hidden by WooCommerce stay hidden.' );
		$this->assertSame( array_values( array_unique( $hidden ) ), $hidden );
		// Everything the synchronization writes: an order form loaded earlier would post the old values back.
		foreach ( array( Order::META_STATUS_CODE, Order::META_STATUS_LABEL, Order::META_STATUS_EVENT_AT, Order::META_STATUS_CHECKED_AT, Order::META_STATUS_ATTEMPTED_AT, Order::META_STATUS_FAILURES, Order::META_STATUS_TRACKING_NUMBER, Order::META_STATUS_EVALUATED_CODE, Order::META_STATUS_MAPPING_REVISION, Order::META_TRACKING_NUMBER, Order::META_TRACKING_SINCE, Order::META_TRACKING_SINCE_NUMBER ) as $key ) {
			$this->assertContains( $key, $hidden );
		}
		// Contract settings and the package weight remain editable.
		foreach ( array( Order::META_MAX_WEIGHT, Order::META_SERVICE_CODES, Order::META_PARCEL_TYPE, Order::META_PACKAGE_WEIGHT, Order::META_PACKAGE_VALUE ) as $key ) {
			$this->assertNotContains( $key, $hidden );
		}
		$this->assertSame( $hidden, Order::instance()->hide_internal_item_meta( $hidden ), 'Applying the filter twice adds nothing.' );
		$this->assertNotEmpty( Order::instance()->hide_internal_item_meta( null ) );
	}

	public function test_weight_limits_are_stored_with_a_decimal_point_in_every_locale(): void {
		$this->assertSame( '31.5', Balikovna_WC\Services::format_weight_kg( 31.5 ) );
		$this->assertSame( '50', Balikovna_WC\Services::format_weight_kg( 50 ) );
		$this->assertSame( '15', Balikovna_WC\Services::format_weight_kg( '15.000' ) );
		$this->assertSame( '0', Balikovna_WC\Services::format_weight_kg( 0.0 ) );

		$method = new Balikovna_Test_Shipping_Method();
		$method->configure( 'balikovna_plus', '', 'DR', '' );
		$method->method_title = 'Balíkovna plus';
		$method->init_form_fields();
		$this->assertSame( array( '31.5', '50' ), array_map( 'strval', array_keys( $method->instance_form_fields['max_weight_kg']['options'] ) ) );
		$this->assertSame( '31.5', $method->order_item_settings()[ Order::META_MAX_WEIGHT ] );
	}

	public function test_legacy_point_is_preserved_when_summary_is_first_synchronized(): void {
		$order = new WC_Order(
			array( new WC_Order_Item_Shipping( 'balikovna', '4' ) ),
			array(
				Order::META_KEY       => array( 'id' => 'B10000', 'name' => 'Legacy point' ),
				'_balikovna_service' => 'balikovna',
			)
		);
		Order::sync_order_summary( $order );
		$this->assertSame( 'B10000', $order->get_meta( '_balikovna_point_id' ) );
	}

	public function test_plain_text_email_does_not_emit_html_entities(): void {
		$point = Points::sanitize( array( 'id' => 'B10000', 'name' => 'A & B', 'type' => 'BALIKOVNY' ) );
		$order = new WC_Order( array( new WC_Order_Item_Shipping( 'balikovna', '4', array( Order::META_KEY => $point ) ) ) );
		ob_start();
		Order::instance()->email_after_order_table( $order, false, true, null );
		$output = ob_get_clean();
		$this->assertStringContainsString( 'A & B', $output );
		$this->assertStringNotContainsString( '&amp;', $output );
	}

	public function test_manual_tracking_is_saved_per_shipping_item(): void {
		$first  = new WC_Order_Item_Shipping(
			'balikovna_plus',
			'4',
			array(
				Order::META_TRACKING_NUMBER => 'DR0000000000A',
				Order::META_STATUS_CODE     => '44/00',
				Order::META_STATUS_LABEL    => 'V přepravě',
			),
			10
		);
		$second = new WC_Order_Item_Shipping( 'cp_do_ruky', '5', array( Order::META_TRACKING_NUMBER => 'DR1111111111C' ), 11 );
		$order  = new WC_Order( array( $first, $second ) );
		$_POST  = array(
			Order::TRACKING_NONCE_NAME => wp_create_nonce( Order::TRACKING_NONCE_ACTION ),
			'balikovna_tracking_numbers' => array(
				'10' => ' dr 1234567890 e ',
			),
		);

		Order::instance()->save_tracking_numbers( 123, $order );

		$this->assertSame( 'DR1234567890E', $first->get_meta( Order::META_TRACKING_NUMBER ) );
		$this->assertSame( '', $first->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( '', $first->get_meta( Order::META_STATUS_LABEL ) );
		$this->assertSame( 'DR1111111111C', $second->get_meta( Order::META_TRACKING_NUMBER ) );
	}

	public function test_removing_tracking_number_clears_stale_status(): void {
		$item = new WC_Order_Item_Shipping(
			'cp_na_postu',
			'7',
			array(
				Order::META_TRACKING_NUMBER => 'NP1234567890A',
				Order::META_STATUS_CODE     => '81/00',
				Order::META_STATUS_LABEL    => 'Uloženo',
			),
			10
		);
		$_POST = array(
			Order::TRACKING_NONCE_NAME => wp_create_nonce( Order::TRACKING_NONCE_ACTION ),
			'balikovna_tracking_numbers' => array( '10' => '' ),
		);

		Order::instance()->save_tracking_numbers( 123, new WC_Order( array( $item ) ) );

		$this->assertSame( '', $item->get_meta( Order::META_TRACKING_NUMBER ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_LABEL ) );
	}

	public function test_shipping_item_crud_change_clears_status_from_previous_tracking_number(): void {
		$item = new WC_Order_Item_Shipping(
			'cp_do_ruky',
			'7',
			array(
				Order::META_TRACKING_NUMBER        => 'DR1234567890E',
				Order::META_STATUS_TRACKING_NUMBER => 'DR0000000000A',
				Order::META_STATUS_CODE            => '91/00',
				Order::META_STATUS_LABEL           => 'DORUČENO',
			),
			10
		);

		Order::instance()->remove_stale_shipping_metadata( $item, null );

		$this->assertSame( 'DR1234567890E', $item->get_meta( Order::META_TRACKING_NUMBER ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_LABEL ) );
	}

	public function test_shipping_item_crud_change_clears_failed_attempt_metadata(): void {
		$item = new WC_Order_Item_Shipping(
			'cp_do_ruky',
			'7',
			array(
				Order::META_TRACKING_NUMBER        => 'DR1234567890E',
				Order::META_STATUS_TRACKING_NUMBER => 'DR0000000000A',
				Order::META_STATUS_ATTEMPTED_AT    => 1786521600,
			),
			10
		);

		Order::instance()->remove_stale_shipping_metadata( $item, null );

		$this->assertSame( '', $item->get_meta( Order::META_STATUS_TRACKING_NUMBER ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_ATTEMPTED_AT ) );
	}

	public function test_invalid_manual_tracking_does_not_replace_existing_number(): void {
		$item  = new WC_Order_Item_Shipping( 'balikovna_plus', '4', array( Order::META_TRACKING_NUMBER => 'DR1111111111C' ), 10 );
		$order = new WC_Order( array( $item ) );
		$_POST = array(
			Order::TRACKING_NONCE_NAME => wp_create_nonce( Order::TRACKING_NONCE_ACTION ),
			'balikovna_tracking_numbers' => array( '10' => 'https://example.test/?parcel=1' ),
		);

		Order::instance()->save_tracking_numbers( 123, $order );

		$this->assertSame( 'DR1111111111C', $item->get_meta( Order::META_TRACKING_NUMBER ) );
	}

	public function test_plain_text_email_contains_manual_tracking_link_for_address_service(): void {
		$item  = new WC_Order_Item_Shipping( 'balikovna_plus', '4', array( Order::META_TRACKING_NUMBER => 'DR1234567890E' ) );
		$order = new WC_Order( array( $item ) );

		ob_start();
		Order::instance()->email_after_order_table( $order, false, true, null );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'DR1234567890E', $output );
		$this->assertStringContainsString( 'parcelNumbers=DR1234567890E', $output );
	}

	public function test_order_admin_displays_per_shipment_status_and_localized_times(): void {
		$item = new WC_Order_Item_Shipping(
			'balikovna',
			'4',
			array(
				Order::META_TRACKING_NUMBER  => 'BA1234567890A',
				Order::META_STATUS_CODE      => '44/01',
				Order::META_STATUS_LABEL     => 'V PŘEPRAVĚ',
				Order::META_STATUS_EVENT_AT  => '2026-08-12T10:00:00+02:00',
				Order::META_STATUS_CHECKED_AT => 1786521600,
			),
			10
		);

		ob_start();
		Order::instance()->admin_after_shipping( new WC_Order( array( $item ) ) );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'BA1234567890A', $output );
		$this->assertStringContainsString( 'Stav zásilky', $output );
		$this->assertStringContainsString( 'V PŘEPRAVĚ', $output );
		$this->assertStringContainsString( 'Čas poslední změny', $output );
		$this->assertStringContainsString( '12. 8. 2026 10:00', $output );
		$this->assertStringContainsString( 'Naposledy zkontrolováno', $output );
		$this->assertStringContainsString( 'Sledovat zásilku', $output );
	}

	public function test_order_admin_reads_carrier_times_as_czech_time_and_never_invents_a_time(): void {
		$render = function ( $event_at ) {
			$item = new WC_Order_Item_Shipping(
				'balikovna',
				'4',
				array(
					Order::META_TRACKING_NUMBER => 'BA1234567890A',
					Order::META_STATUS_CODE     => '44/01',
					Order::META_STATUS_EVENT_AT => $event_at,
				),
				10
			);
			ob_start();
			Order::instance()->admin_after_shipping( new WC_Order( array( $item ) ) );
			return ob_get_clean();
		};

		// A value without an offset is Czech local time, not UTC.
		$this->assertStringContainsString( 'Čas poslední změny:</strong> 12. 8. 2026 10:00<', $render( '2026-08-12T10:00:00' ) );
		$this->assertStringContainsString( 'Čas poslední změny:</strong> 12. 8. 2026 10:00<', $render( '2026-08-12T08:00:00Z' ) );
		// A day without a time stays that day and gets no time.
		$this->assertStringContainsString( 'Čas poslední změny:</strong> 12. 8. 2026<', $render( '2026-08-12' ) );
		$this->assertStringNotContainsString( 'Čas poslední změny', $render( 'not a date' ) );
	}

	public function test_modern_summary_never_fills_a_second_shipping_item(): void {
		$point = Points::sanitize( array( 'id' => 'B10000', 'name' => 'Praha 10', 'type' => 'BALIKOVNY' ) );
		$order = new WC_Order(
			array(
				new WC_Order_Item_Shipping( 'balikovna', '4', array( Order::META_KEY => $point, Order::META_DATA_VERSION => Order::DATA_VERSION ) ),
				new WC_Order_Item_Shipping( 'balikovna', '5', array( Order::META_DATA_VERSION => Order::DATA_VERSION ) ),
			),
			array( Order::META_KEY => $point, '_balikovna_service' => 'balikovna' )
		);
		Order::sync_order_summary( $order, false );
		$shipments = Order::get_shipments( $order );
		$this->assertSame( 'B10000', $shipments[0]['point']['id'] );
		$this->assertSame( array(), $shipments[1]['point'] );
		$this->assertSame( '', $order->get_meta( Order::META_KEY ) );
	}

	public function test_live_sync_without_selection_removes_item_and_summary_point(): void {
		WC()->session->set( 'chosen_shipping_methods', array( 'balikovna:4' ) );
		$point = Points::sanitize( array( 'id' => 'B10000', 'name' => 'Praha 10', 'type' => 'BALIKOVNY' ) );
		$item = new WC_Order_Item_Shipping(
			'balikovna',
			'4',
			array(
				Order::META_KEY          => $point,
				Order::META_PACKAGE_KEY  => '0',
				Order::META_RATE_ID      => 'balikovna:4',
				Order::META_DATA_VERSION => Order::DATA_VERSION,
			)
		);
		$order = new WC_Order( array( $item ), array( Order::META_KEY => $point, '_balikovna_service' => 'balikovna' ) );
		Order::sync_shipping_points( $order );
		$this->assertSame( '', $item->get_meta( Order::META_KEY ) );
		$this->assertSame( '', $order->get_meta( Order::META_KEY ) );
		$this->assertSame( array(), Order::get_shipments( $order )[0]['point'] );
	}

	public function test_same_rate_id_never_reuses_the_second_package_selection(): void {
		WC()->session->set( 'chosen_shipping_methods', array( 'balikovna:4', 'balikovna:4' ) );
		$point = Points::sanitize( array( 'id' => 'B10000', 'name' => 'Praha 10', 'type' => 'BALIKOVNY' ) );
		Balikovna_WC\Checkout::set_session_selections(
			array(
				'1' => array( 'packageKey' => '1', 'rateId' => 'balikovna:4', 'serviceId' => 'balikovna', 'point' => $point ),
			)
		);
		$first = new WC_Order_Item_Shipping(
			'balikovna',
			'4',
			array( Order::META_PACKAGE_KEY => '0', Order::META_RATE_ID => 'balikovna:4', Order::META_DATA_VERSION => Order::DATA_VERSION )
		);
		$second = new WC_Order_Item_Shipping(
			'balikovna',
			'4',
			array( Order::META_PACKAGE_KEY => '1', Order::META_RATE_ID => 'balikovna:4', Order::META_DATA_VERSION => Order::DATA_VERSION )
		);
		$order = new WC_Order( array( $first, $second ) );
		Order::sync_shipping_points( $order );

		$this->assertSame( '0', $first->get_meta( Order::META_PACKAGE_KEY ) );
		$this->assertSame( '', $first->get_meta( Order::META_KEY ) );
		$this->assertSame( '1', $second->get_meta( Order::META_PACKAGE_KEY ) );
		$this->assertSame( 'B10000', $second->get_meta( Order::META_KEY )['id'] );
	}

	public function test_duplicate_explicit_package_key_is_not_remapped_to_another_package(): void {
		WC()->session->set( 'chosen_shipping_methods', array( 'balikovna:4', 'balikovna:4' ) );
		$point = Points::sanitize( array( 'id' => 'B10000', 'name' => 'Praha 10', 'type' => 'BALIKOVNY' ) );
		Balikovna_WC\Checkout::set_session_selections(
			array(
				'1' => array( 'packageKey' => '1', 'rateId' => 'balikovna:4', 'serviceId' => 'balikovna', 'point' => $point ),
			)
		);
		$first = new WC_Order_Item_Shipping(
			'balikovna',
			'4',
			array( Order::META_PACKAGE_KEY => '0', Order::META_RATE_ID => 'balikovna:4', Order::META_DATA_VERSION => Order::DATA_VERSION )
		);
		$duplicate = new WC_Order_Item_Shipping(
			'balikovna',
			'4',
			array( Order::META_PACKAGE_KEY => '0', Order::META_RATE_ID => 'balikovna:4', Order::META_DATA_VERSION => Order::DATA_VERSION )
		);
		$order = new WC_Order( array( $first, $duplicate ) );
		Order::sync_shipping_points( $order );

		$this->assertSame( '0', $first->get_meta( Order::META_PACKAGE_KEY ) );
		$this->assertSame( '', $first->get_meta( Order::META_KEY ) );
		$this->assertSame( '', $duplicate->get_meta( Order::META_PACKAGE_KEY ) );
		$this->assertSame( '', $duplicate->get_meta( Order::META_KEY ) );
	}
}
