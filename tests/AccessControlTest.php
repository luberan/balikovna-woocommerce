<?php

use Balikovna_WC\Blocks;
use Balikovna_WC\Checkout;
use Balikovna_WC\Export;
use Balikovna_WC\Order;
use Balikovna_WC\Points;
use Balikovna_WC\Services;
use Balikovna_WC\Tracking;
use Balikovna_WC\Tracking_Admin;
use Balikovna_WC\Tracking_Settings;
use PHPUnit\Framework\TestCase;

/**
 * Every write path must refuse a request without its own nonce or capability,
 * and the checkout must refuse a pickup point that belongs to another rate.
 */
final class AccessControlTest extends TestCase {
	protected function setUp(): void {
		remove_all_filters();
		$_POST                                  = array();
		$GLOBALS['wpdb']                        = new Balikovna_Test_Lock_Database();
		$GLOBALS['balikovna_test_denied_caps']  = array();
		$GLOBALS['balikovna_test_options']      = array();
		$GLOBALS['balikovna_test_transients']   = array();
		$GLOBALS['balikovna_test_wc']->session  = new Balikovna_Test_Session();
		$GLOBALS['balikovna_test_wc']->cart     = null;
		\WC_Admin_Settings::$errors             = array();
		\WC_Admin_Meta_Boxes::$errors           = array();
		WC()->session->set( 'chosen_shipping_methods', array( 'balikovna:4' ) );
		add_filter(
			'balikovna_wc_points_directory',
			function ( $directory, $type ) {
				return 'BALIKOVNY' === $type
					? array( 'B10000' => Points::sanitize( array( 'id' => 'B10000', 'name' => 'Praha 10', 'type' => 'BALIKOVNY' ) ) )
					: null;
			},
			10,
			2
		);
	}

	protected function tearDown(): void {
		$_POST                                 = array();
		$GLOBALS['balikovna_test_denied_caps'] = array();
		remove_all_filters();
	}

	private function save_tracking_number( $nonce ) {
		$item  = new WC_Order_Item_Shipping( 'balikovna_plus', '4', array( Order::META_TRACKING_NUMBER => 'DR1111111111C' ), 10 );
		$_POST = array( 'balikovna_tracking_numbers' => array( '10' => 'DR1234567890E' ) );
		if ( null !== $nonce ) {
			$_POST[ Order::TRACKING_NONCE_NAME ] = $nonce;
		}
		Order::instance()->save_tracking_numbers( 123, new WC_Order( array( $item ) ) );
		return $item->get_meta( Order::META_TRACKING_NUMBER );
	}

	public function test_tracking_number_is_saved_only_with_its_own_nonce(): void {
		$this->assertSame( 'DR1111111111C', $this->save_tracking_number( null ) );
		$this->assertSame( 'DR1111111111C', $this->save_tracking_number( 'forged' ) );
		$this->assertSame( 'DR1111111111C', $this->save_tracking_number( wp_create_nonce( 'woocommerce-settings' ) ), 'A nonce of another action is refused.' );
		$this->assertSame( 'DR1234567890E', $this->save_tracking_number( wp_create_nonce( Order::TRACKING_NONCE_ACTION ) ) );
	}

	public function test_tracking_number_requires_permission_to_edit_orders(): void {
		$GLOBALS['balikovna_test_denied_caps'] = array( 'edit_shop_orders' );
		$this->assertSame( 'DR1111111111C', $this->save_tracking_number( wp_create_nonce( Order::TRACKING_NONCE_ACTION ) ) );

		// Managing the shop settings is not required for recording a parcel number.
		$GLOBALS['balikovna_test_denied_caps'] = array( 'manage_woocommerce' );
		$this->assertSame( 'DR1234567890E', $this->save_tracking_number( wp_create_nonce( Order::TRACKING_NONCE_ACTION ) ) );
	}

	private function save_tracking_settings( $nonce ) {
		$_POST = array(
			'_wpnonce'           => $nonce,
			'balikovna_tracking' => array(
				'enabled'       => '1',
				'tracking_days' => '30',
			),
		);
		( new Tracking_Admin( new Tracking() ) )->save();
		return Tracking_Settings::get();
	}

	public function test_tracking_settings_are_saved_only_with_the_settings_nonce_and_capability(): void {
		$this->assertFalse( $this->save_tracking_settings( 'forged' )['enabled'] );
		$this->assertFalse( $this->save_tracking_settings( wp_create_nonce( Order::TRACKING_NONCE_ACTION ) )['enabled'], 'A nonce of another action is refused.' );
		$this->assertFalse( get_option( Tracking_Settings::OPTION_NAME ), 'A refused request stores nothing.' );

		$GLOBALS['balikovna_test_denied_caps'] = array( 'manage_woocommerce' );
		$this->assertFalse( $this->save_tracking_settings( wp_create_nonce( 'woocommerce-settings' ) )['enabled'] );
		$this->assertFalse( get_option( Tracking_Settings::OPTION_NAME ) );

		$GLOBALS['balikovna_test_denied_caps'] = array();
		$saved                                 = $this->save_tracking_settings( wp_create_nonce( 'woocommerce-settings' ) );
		$this->assertTrue( $saved['enabled'] );
		$this->assertSame( 30, $saved['tracking_days'] );
	}

	private function ajax( array $post ) {
		$_POST = $post;
		try {
			Checkout::instance()->ajax_set_point();
		} catch ( Balikovna_Test_Json_Response $response ) {
			return $response;
		}
		$this->fail( 'The AJAX handler must send a JSON response.' );
	}

	public function test_pickup_selection_requires_the_checkout_nonce_and_the_chosen_rate(): void {
		$point = array( 'package_key' => '0', 'rate_id' => 'balikovna:4', 'point' => array( 'id' => 'B10000' ) );

		foreach ( array( array(), array( 'nonce' => 'forged' ), array( 'nonce' => wp_create_nonce( Order::TRACKING_NONCE_ACTION ) ) ) as $nonce ) {
			$response = $this->ajax( $nonce + $point );
			$this->assertSame( 403, $response->status );
			$this->assertSame( array(), Checkout::get_session_selections( false ) );
		}

		$valid = array( 'nonce' => wp_create_nonce( Checkout::NONCE_ACTION ) );
		// The customer switched to another rate while the widget was open.
		$stale = $this->ajax( $valid + array( 'rate_id' => 'balikovna:9' ) + $point );
		$this->assertFalse( $stale->success );
		$this->assertSame( 409, $stale->status );
		$this->assertSame( array(), Checkout::get_session_selections( false ) );

		$this->assertTrue( $this->ajax( $valid + $point )->success );
		$this->assertSame( 'B10000', Checkout::get_session_selection( '0', 'balikovna:4' )['point']['id'] );
	}

	public function test_classic_checkout_refuses_a_point_selected_for_another_rate(): void {
		$selection = array( 'packageKey' => '0', 'rateId' => 'balikovna:4', 'serviceId' => 'balikovna', 'point' => Points::validate( array( 'id' => 'B10000' ), 'balikovna' ) );
		Checkout::set_session_selections( array( '0' => $selection ) );
		$data = array( 'billing_email' => 'customer@example.test', 'billing_phone' => '+420777123456' );

		$errors = new WP_Error();
		Checkout::instance()->validate_selection( $data + array( 'shipping_method' => array( 'balikovna:4' ) ), $errors );
		$this->assertSame( array(), $errors->get_error_codes() );

		// The same service in another shipping zone instance is a different rate.
		$errors = new WP_Error();
		Checkout::instance()->validate_selection( $data + array( 'shipping_method' => array( 'balikovna:9' ) ), $errors );
		$this->assertSame( array( 'balikovna_point_required' ), $errors->get_error_codes() );
	}

	private function store_api_request() {
		return new class() {
			public function get_method() {
				return 'POST';
			}

			public function get_route() {
				return '/wc/store/v1/checkout/123';
			}
		};
	}

	public function test_block_checkout_refuses_missing_point_and_invalid_recipient_contact(): void {
		$point = Points::validate( array( 'id' => 'B10000' ), 'balikovna' );
		$order = function ( array $meta, array $address ) {
			return new WC_Order( array( new WC_Order_Item_Shipping( 'balikovna', '4', $meta, 10 ) ), array(), $address );
		};
		$valid = array( 'billing_email' => 'customer@example.test', 'billing_phone' => '+420777123456' );
		$cases = array(
			'balikovna_point_required' => $order( array( Order::META_DATA_VERSION => Order::DATA_VERSION ), $valid ),
			'balikovna_email_required' => $order( array( Order::META_KEY => $point ), array( 'billing_email' => 'not-an-email' ) + $valid ),
			// A landline cannot receive the pickup code.
			'balikovna_phone_required' => $order( array( Order::META_KEY => $point ), array( 'billing_phone' => '+420222123456' ) + $valid ),
		);

		foreach ( $cases as $code => $invalid_order ) {
			try {
				( new Blocks() )->update_order_from_request( $invalid_order, $this->store_api_request() );
				$this->fail( 'The order must be refused: ' . $code );
			} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $error ) {
				$this->assertSame( $code, $error->getErrorCode() );
				$this->assertSame( 400, $error->getCode() );
			}
		}

		( new Blocks() )->update_order_from_request( $order( array( Order::META_KEY => $point ), $valid ), $this->store_api_request() );
		$this->addToAssertionCount( 1 );
	}

	public function test_every_store_api_payment_route_refuses_an_order_that_cannot_be_shipped(): void {
		$point   = Points::validate( array( 'id' => 'B10000' ), 'balikovna' );
		$contact = array( 'billing_email' => 'customer@example.test', 'billing_phone' => '+420777123456' );
		$codes   = function ( array $meta, array $address, $method = 'balikovna' ) {
			$errors = new WP_Error();
			$order  = new WC_Order( array( new WC_Order_Item_Shipping( $method, '4', $meta, 10 ) ), array(), $address );
			( new Blocks() )->validate_order_before_payment( $order, $errors );
			return $errors->get_error_codes();
		};

		$this->assertSame( array( 'balikovna_point_required' ), $codes( array( Order::META_DATA_VERSION => Order::DATA_VERSION ), $contact ) );
		$this->assertSame( array( 'balikovna_email_required', 'balikovna_phone_required' ), $codes( array( Order::META_KEY => $point ), array() ) );
		$this->assertSame( array(), $codes( array( Order::META_KEY => $point ), $contact ) );
		$this->assertSame( array(), $codes( array(), array(), 'flat_rate' ), 'Orders of other carriers are not validated.' );

		( new Blocks() )->validate_order_before_payment( null, null );
	}

	public function test_block_checkout_accepts_the_phone_of_the_shipping_address(): void {
		$point = Points::validate( array( 'id' => 'B10000' ), 'balikovna' );
		$order = new WC_Order(
			array( new WC_Order_Item_Shipping( 'balikovna', '4', array( Order::META_KEY => $point ), 10 ) ),
			array(),
			array( 'billing_email' => 'customer@example.test', 'shipping_phone' => '+420 606 123 456' )
		);

		( new Blocks() )->update_order_from_request( $order, $this->store_api_request() );

		$this->assertSame( '', $order->get_billing_phone(), 'The phone of the recipient does not become the phone of the payer.' );
	}

	public function test_paying_an_existing_order_does_not_copy_another_carts_phone(): void {
		$point = Points::validate( array( 'id' => 'B10000' ), 'balikovna' );
		Checkout::set_session_selections(
			array( Checkout::with_recipient_phone( array( 'rateId' => 'balikovna:4', 'serviceId' => 'balikovna', 'point' => $point ), '+420777123456' ) )
		);
		$item  = new WC_Order_Item_Shipping( 'balikovna', '4', array( Order::META_KEY => $point ) );
		$order = new WC_Order( array( $item ), array(), array( 'billing_email' => 'customer@example.test' ) );
		try {
			( new Blocks() )->update_order_from_request( $order, $this->store_api_request() );
			$this->fail( 'The existing order needs its own phone number.' );
		} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $error ) {
			$this->assertSame( 'balikovna_phone_required', $error->getErrorCode() );
		}
		$this->assertSame( '', $order->get_billing_phone() );
	}

	public function test_recipient_phone_must_be_a_czech_mobile_number(): void {
		foreach ( array( '+420777123456', '00420 606 123 456', '+420 (777) 123-456' ) as $mobile ) {
			$this->assertTrue( Services::is_valid_recipient_phone( $mobile ), $mobile );
		}
		foreach ( array( '+420222123456', '777123456', '+421777123456', '+4207771234567', '+42077712345', '', array( '+420777123456' ) ) as $invalid ) {
			$this->assertFalse( Services::is_valid_recipient_phone( $invalid ), json_encode( $invalid ) );
		}
	}

	public function test_bulk_export_ignores_other_actions_and_users_who_cannot_manage_the_shop(): void {
		$export = Export::instance();

		$this->assertSame( 'orders.php', $export->handle_bulk_hpos( 'orders.php', 'mark_completed', array( 1 ) ) );

		$GLOBALS['balikovna_test_denied_caps'] = array( 'manage_woocommerce' );
		$this->assertSame( 'orders.php', $export->handle_bulk_hpos( 'orders.php', 'balikovna_export', array( 1 ) ), 'No CSV is produced without the capability.' );
	}
}
