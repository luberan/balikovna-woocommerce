<?php

use Balikovna_WC\Eligible_Orders;
use Balikovna_WC\Napi_Authentication;
use Balikovna_WC\Napi_Client;
use Balikovna_WC\Napi_Error;
use Balikovna_WC\Napi_Transport_Interface;
use Balikovna_WC\Order;
use Balikovna_WC\Order_Status_Mapper;
use Balikovna_WC\Shipment_Synchronizer;
use Balikovna_WC\Status_Dictionary;
use Balikovna_WC\Tracking_Logger;
use Balikovna_WC\Tracking_Scheduler;
use Balikovna_WC\Tracking_Settings;
use PHPUnit\Framework\TestCase;

final class Balikovna_Test_Write_Guard extends \Balikovna_WC\Order_Write_Guard {
	public $allowed = true;
	public $supported = true;
	public $commit_actions = array();
	public function run( WC_Order $order, callable $write, ?array $expected = null, $commit_action = '' ) {
		$this->commit_actions[] = $commit_action;
		return $this->allowed ? $write() : false;
	}
	public function is_supported() {
		return $this->supported;
	}
}

final class Balikovna_Test_Sync_Transport implements Napi_Transport_Interface {
	public $requests = array();
	public $after_request;
	private $responses;

	public function __construct( array $responses ) {
		$this->responses = $responses;
	}

	public function request( $method, $url, array $args ) {
		$this->requests[] = compact( 'method', 'url', 'args' );
		if ( $this->after_request ) {
			call_user_func( $this->after_request );
		}
		return array_shift( $this->responses );
	}
}

final class Balikovna_Test_Tracking_Logger extends Tracking_Logger {
	public $errors = array();

	public function api_error( Napi_Error $error, $order_id = 0, $item_id = 0 ) {
		$this->errors[] = array( $error->get_code(), $order_id, $item_id );
	}
}

final class TrackingSynchronizationTest extends TestCase {
	private $dictionary;

	protected function setUp(): void {
		$GLOBALS['wpdb'] = new Balikovna_Test_Lock_Database();
		$GLOBALS['balikovna_test_orders'] = array();
		$GLOBALS['balikovna_test_scheduled_actions'] = array();
		$GLOBALS['balikovna_test_options']     = array();
		$GLOBALS['balikovna_test_filters']     = array();
		$GLOBALS['balikovna_test_actions']     = array();
		$GLOBALS['balikovna_test_did_actions'] = array();
		$GLOBALS['balikovna_test_order_query'] = null;
		$GLOBALS['balikovna_test_order_statuses'] = array(
			'wc-processing'   => 'Zpracovává se',
			'wc-completed'    => 'Dokončeno',
			'wc-cancelled'    => 'Zrušeno',
			'wc-refunded'     => 'Vráceno',
			'wc-failed'       => 'Selhalo',
			'wc-shipped'      => 'Odesláno',
			'wc-ready-pickup' => 'Připraveno k vyzvednutí',
			'wc-reviewing'    => 'Ruční kontrola',
		);
		$this->dictionary = array(
			'21/00' => array( 'code' => '21/00', 'status' => '21', 'reason' => '00', 'name' => 'PODÁNO' ),
			'44/01' => array( 'code' => '44/01', 'status' => '44', 'reason' => '01', 'name' => 'V PŘEPRAVĚ' ),
			'81/00' => array( 'code' => '81/00', 'status' => '81', 'reason' => '00', 'name' => 'ULOŽENO' ),
			'91/00' => array( 'code' => '91/00', 'status' => '91', 'reason' => '00', 'name' => 'DORUČENO' ),
		);
		$GLOBALS['balikovna_test_options'][ Status_Dictionary::OPTION_NAME ] = array(
			'updated_at' => time(),
			'statuses'   => $this->dictionary,
			'last_error' => array(),
		);
	}

	private function settings( array $overrides = array() ) {
		return array_merge(
			Tracking_Settings::defaults( $this->dictionary ),
			array(
				'enabled'           => true,
				'api_token'         => 'api-token',
				'secret_key'        => 'secret-key',
				'auto_order_status' => true,
			),
			$overrides
		);
	}

	private function response( $status, $reason, $label, $parcel_id = 'BA1234567890A' ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'idParcel'    => $parcel_id,
					'parcelStatus' => array(
						'statusID'         => $status,
						'reasonID'         => $reason,
						'datetime'         => '2026-08-12T10:00:00+02:00',
						'statusDescription' => $label,
					),
				)
			),
		);
	}

	private function synchronizer( array $responses, &$transport = null, &$logger = null, $clock = null, $guard = null ) {
		$guard = $guard ?: new Balikovna_Test_Write_Guard();
		$transport = new Balikovna_Test_Sync_Transport( $responses );
		$client    = new Napi_Client(
			new Napi_Authentication(
				'api-token',
				'secret-key',
				function () {
					return 1786521600;
				},
				function () {
					return '00000000-0000-4000-8000-000000000001';
				}
			),
			$transport
		);
		$logger = new Balikovna_Test_Tracking_Logger();
		$clock = is_callable( $clock ) ? $clock : function () {
			return 1786521600;
		};
		return new Shipment_Synchronizer(
			$client,
			new Status_Dictionary( $client ),
			new Eligible_Orders( $clock ),
			new Order_Status_Mapper( $guard ),
			$logger,
			$clock,
			$guard
		);
	}

	private function item( $tracking_number, array $status = array(), $id = 10, $method = 'balikovna' ) {
		$meta = array_merge(
			array( Order::META_TRACKING_NUMBER => $tracking_number ),
			$status
		);
		return new WC_Order_Item_Shipping( $method, '4', $meta, $id );
	}

	private function order( array $items, $status = 'processing', $created_at = null, $id = 100 ) {
		return new WC_Order(
			$items,
			array(),
			array(),
			array(),
			array(
				'id'           => $id,
				'status'       => $status,
				'date_created' => null === $created_at ? 1786521600 - HOUR_IN_SECONDS : $created_at,
			)
		);
	}

	public function test_status_unchanged_does_not_repeat_order_transition(): void {
		$item = $this->item(
			'BA1234567890A',
			array(
				Order::META_STATUS_CODE             => '44/01',
				Order::META_STATUS_LABEL            => 'V PŘEPRAVĚ',
				Order::META_STATUS_TRACKING_NUMBER  => 'BA1234567890A',
				Order::META_STATUS_EVALUATED_CODE   => '44/01',
				Order::META_STATUS_MAPPING_REVISION => 1,
			)
		);
		$order = $this->order( array( $item ), 'shipped' );
		$sync  = $this->synchronizer( array( $this->response( '44', '01', 'V přepravě' ) ), $transport );

		$result = $sync->sync_order( $order, $this->settings() );

		$this->assertSame( 1, $result['checked'] );
		$this->assertSame( array(), $order->status_updates );
		$this->assertCount( 1, $transport->requests );
		$this->assertSame( 1786521600, $item->get_meta( Order::META_STATUS_CHECKED_AT ) );
	}

	public function test_missing_tracking_blocks_mapping_until_every_parcel_is_delivered(): void {
		$delivered = array( Order::META_STATUS_CODE => '91/00', Order::META_STATUS_LABEL => 'DORUČENO' );
		$first = $this->item( 'BA1234567890A', $delivered );
		$second = $this->item( '', $delivered, 11 );
		$order = $this->order( array( $first, $second ) );
		$mapper = new Order_Status_Mapper( new Balikovna_Test_Write_Guard() );
		$settings = $this->settings();

		$this->assertSame( '', $mapper->apply( $order, Order::get_shipments( $order ), $settings ) );
		$this->assertSame( '', $mapper->apply( $order, array_reverse( Order::get_shipments( $order ) ), $settings ) );
		$this->assertSame( array(), $order->status_updates );

		$second->update_meta_data( Order::META_TRACKING_NUMBER, 'BA1234567891A' );
		$second->delete_meta_data( Order::META_STATUS_CODE );
		$this->assertSame( '', $mapper->apply( $order, Order::get_shipments( $order ), $settings ) );

		$second->update_meta_data( Order::META_STATUS_CODE, '91/00' );
		$this->assertSame( 'wc-completed', $mapper->apply( $order, Order::get_shipments( $order ), $settings ) );
		$this->assertSame( '', $mapper->apply( $order, Order::get_shipments( $order ), $settings ) );
		$this->assertSame( array( 'completed' ), $order->status_updates );
	}

	public function test_sync_does_not_complete_order_with_an_untracked_parcel(): void {
		$order = $this->order( array( $this->item( 'BA1234567890A' ), $this->item( '', array(), 11 ) ), 'processing', time() );
		$sync = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO' ) ), $transport );

		$result = $sync->sync_order( $order, $this->settings() );

		$this->assertSame( 1, $result['checked'] );
		$this->assertCount( 1, $transport->requests );
		$this->assertSame( array(), $order->status_updates );
	}

	public function test_mixed_carrier_order_requires_explicit_mapping_consent(): void {
		$delivered = $this->item( 'BA1234567890A', array( Order::META_STATUS_CODE => '91/00', Order::META_STATUS_LABEL => 'DORUČENO' ) );
		$other = $this->item( '', array(), 11, 'flat_rate' );
		$order = $this->order( array( $delivered, $other ) );
		$mapper = new Order_Status_Mapper( new Balikovna_Test_Write_Guard() );
		$this->assertSame( '', $mapper->apply( $order, Order::get_shipments( $order ), $this->settings() ) );
		$this->assertSame( array(), $order->status_updates );

		add_filter( 'balikovna_wc_allow_mixed_carrier_mapping', function () { return true; } );
		$this->assertSame( 'wc-completed', $mapper->apply( $order, Order::get_shipments( $order ), $this->settings() ) );
	}

	public function test_normal_status_flow_transitions_once_per_woocommerce_target(): void {
		$item  = $this->item( 'BA1234567890A' );
		$order = $this->order( array( $item ) );
		$sync  = $this->synchronizer(
			array(
				$this->response( '21', '00', 'PODÁNO' ),
				$this->response( '44', '01', 'V PŘEPRAVĚ' ),
				$this->response( '81', '00', 'ULOŽENO' ),
				$this->response( '91', '00', 'DORUČENO' ),
			)
		);
		$settings = $this->settings();

		$sync->sync_order( $order, $settings );
		$sync->sync_order( $order, $settings );
		$sync->sync_order( $order, $settings );
		$sync->sync_order( $order, $settings );

		$this->assertSame( array( 'shipped', 'ready-pickup', 'completed' ), $order->status_updates );
		$this->assertSame( '91/00', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( '91/00', $item->get_meta( Order::META_STATUS_EVALUATED_CODE ) );
	}

	public function test_mapping_disabled_still_synchronizes_shipment_status(): void {
		$item  = $this->item( 'BA1234567890A' );
		$order = $this->order( array( $item ) );
		$sync  = $this->synchronizer( array( $this->response( '21', '00', 'PODÁNO' ) ) );

		$result = $sync->sync_order( $order, $this->settings( array( 'auto_order_status' => false ) ) );

		$this->assertSame( 1, $result['checked'] );
		$this->assertSame( '21/00', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( array(), $order->status_updates );
	}

	public function test_unselected_or_old_order_and_missing_tracking_number_are_skipped(): void {
		$settings = $this->settings();
		$cases    = array(
			$this->order( array( $this->item( 'BA1234567890A' ) ), 'pending' ),
			$this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', 1786521600 - ( 15 * DAY_IN_SECONDS ) ),
			$this->order( array( $this->item( '' ) ) ),
		);
		$sync = $this->synchronizer( array(), $transport );

		foreach ( $cases as $order ) {
			$result = $sync->sync_order( $order, $settings );
			$this->assertSame( 0, $result['checked'] );
		}
		$this->assertCount( 0, $transport->requests );
	}

	public function test_one_delivered_and_one_transit_parcel_does_not_complete_order(): void {
		$delivered = $this->item( 'BA1234567890A', array(), 10, 'balikovna' );
		$transit   = $this->item( 'DR1234567890E', array(), 11, 'cp_do_ruky' );
		$order     = $this->order( array( $delivered, $transit ) );
		$sync      = $this->synchronizer(
			array(
				$this->response( '91', '00', 'DORUČENO' ),
				$this->response( '44', '01', 'V PŘEPRAVĚ', 'DR1234567890E' ),
			)
		);

		$sync->sync_order( $order, $this->settings() );

		$this->assertSame( array( 'shipped' ), $order->status_updates );
		$this->assertSame( '91/00', $delivered->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( '44/01', $transit->get_meta( Order::META_STATUS_CODE ) );
	}

	public function test_all_parcels_delivered_complete_order_once(): void {
		$first  = $this->item( 'BA1234567890A', array(), 10 );
		$second = $this->item( 'DR1234567890E', array(), 11, 'cp_do_ruky' );
		$order  = $this->order( array( $first, $second ), 'ready-pickup' );
		$sync   = $this->synchronizer(
			array(
				$this->response( '91', '00', 'DORUČENO' ),
				$this->response( '91', '00', 'DORUČENO', 'DR1234567890E' ),
			)
		);

		$sync->sync_order( $order, $this->settings() );

		$this->assertSame( array( 'completed' ), $order->status_updates );
	}

	public function test_ambiguous_custom_multi_parcel_mappings_do_not_change_order(): void {
		$first  = $this->item( 'BA1234567890A' );
		$second = $this->item( 'DR1234567890E', array(), 11, 'cp_do_ruky' );
		$order  = $this->order( array( $first, $second ) );
		$sync   = $this->synchronizer(
			array(
				$this->response( '21', '00', 'PODÁNO' ),
				$this->response( '44', '01', 'V PŘEPRAVĚ', 'DR1234567890E' ),
			)
		);
		$settings = $this->settings();
		$settings['status_mappings']['21/00'] = 'wc-reviewing';

		$sync->sync_order( $order, $settings );

		$this->assertSame( array(), $order->status_updates );
	}

	public function test_custom_mapping_cannot_complete_an_undelivered_parcel(): void {
		$item     = $this->item( 'BA1234567890A' );
		$order    = $this->order( array( $item ) );
		$sync     = $this->synchronizer( array( $this->response( '44', '01', 'V PŘEPRAVĚ' ) ) );
		$settings = $this->settings();
		$settings['status_mappings']['44/01'] = 'wc-completed';

		$sync->sync_order( $order, $settings );

		$this->assertSame( array(), $order->status_updates );
	}

	public function test_ineligible_cached_shipment_cannot_trigger_mapping(): void {
		$item = $this->item(
			'BA1234567890A',
			array(
				Order::META_STATUS_CODE            => '21/00',
				Order::META_STATUS_LABEL           => 'PODÁNO',
				Order::META_STATUS_TRACKING_NUMBER => 'BA1234567890A',
			)
		);
		$order = $this->order( array( $item ) );
		add_filter(
			'balikovna_wc_tracking_shipment_eligible',
			function () {
				return false;
			}
		);
		$sync = $this->synchronizer( array(), $transport );

		$sync->sync_order( $order, $this->settings() );

		$this->assertCount( 0, $transport->requests );
		$this->assertSame( array(), $order->status_updates );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_EVALUATED_CODE ) );
	}

	public function test_failed_woocommerce_status_write_remains_retryable(): void {
		$item                       = $this->item( 'BA1234567890A' );
		$order                      = $this->order( array( $item ) );
		$order->status_update_result = false;
		$sync                       = $this->synchronizer( array( $this->response( '21', '00', 'PODÁNO' ) ) );

		$sync->sync_order( $order, $this->settings() );

		$this->assertSame( 'processing', $order->get_status() );
		$this->assertSame( array(), $order->status_updates );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_EVALUATED_CODE ) );
	}

	public function test_authentication_failure_stops_remaining_parcel_calls(): void {
		$first  = $this->item( 'BA1234567890A' );
		$second = $this->item( 'DR1234567890E', array(), 11, 'cp_do_ruky' );
		$order  = $this->order( array( $first, $second ) );
		$sync   = $this->synchronizer(
			array(
				array(
					'response' => array( 'code' => 401 ),
					'body'     => '{"code":-1,"status":"401","message":"Invalid signature"}',
				),
			),
			$transport,
			$logger
		);

		$result = $sync->sync_order( $order, $this->settings() );

		$this->assertInstanceOf( Napi_Error::class, $result['global_error'] );
		$this->assertCount( 1, $transport->requests );
		$this->assertSame( array( array( 'authentication_failed', 100, 10 ) ), $logger->errors );
		$this->assertSame( '', $second->get_meta( Order::META_STATUS_ATTEMPTED_AT ) );
		$this->assertSame( array(), $order->status_updates );
	}

	public function test_concurrent_order_change_discards_the_in_flight_response(): void {
		$item = $this->item( 'BA1234567890A' );
		$order = $this->order( array( $item ) );
		$guard = new Balikovna_Test_Write_Guard();
		$sync = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO' ) ), $transport, $logger, null, $guard );
		$transport->after_request = function () use ( $guard ) { $guard->allowed = false; };
		$result = $sync->sync_order( $order, $this->settings() );
		$this->assertSame( 0, $result['checked'] );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_ATTEMPTED_AT ) );
		$this->assertSame( 0, $item->save_count );
		$this->assertSame( array(), $order->status_updates );
		$this->assertSame( 'order_write_deferred', $logger->errors[0][0] );
	}

	public function test_foreign_parcel_response_preserves_status_and_does_not_complete_order(): void {
		$item = $this->item( 'BA1234567890A', array(
			Order::META_STATUS_CODE => '44/01',
			Order::META_STATUS_LABEL => 'V PŘEPRAVĚ',
			Order::META_STATUS_TRACKING_NUMBER => 'BA1234567890A',
		) );
		$order = $this->order( array( $item ), 'shipped', time() );
		$sync = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO', 'DR9999999999E' ) ), $transport, $logger );

		$sync->sync_order( $order, $this->settings() );

		$this->assertCount( 1, $transport->requests );
		$this->assertSame( array( array( 'parcel_id_mismatch', 100, 10 ) ), $logger->errors );
		$this->assertSame( '44/01', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( 'V PŘEPRAVĚ', $item->get_meta( Order::META_STATUS_LABEL ) );
		$this->assertSame( 'BA1234567890A', $item->get_meta( Order::META_STATUS_TRACKING_NUMBER ) );
		$this->assertSame( array(), $order->status_updates );
	}

	public function test_transient_error_preserves_last_known_status_and_order_state(): void {
		$item = $this->item(
			'BA1234567890A',
			array(
				Order::META_STATUS_CODE            => '44/01',
				Order::META_STATUS_LABEL           => 'V PŘEPRAVĚ',
				Order::META_STATUS_TRACKING_NUMBER => 'BA1234567890A',
			)
		);
		$order = $this->order( array( $item ), 'shipped' );
		$sync  = $this->synchronizer(
			array(
				array(
					'response' => array( 'code' => 500 ),
					'body'     => '[{"code":-5,"status":"500","message":"Temporary failure"}]',
				),
			)
		);

		$sync->sync_order( $order, $this->settings() );

		$this->assertSame( '44/01', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( 'V PŘEPRAVĚ', $item->get_meta( Order::META_STATUS_LABEL ) );
		$this->assertSame( array(), $order->status_updates );
	}

	public function test_hpos_safe_selector_rotates_pages_without_starvation(): void {
		$first  = $this->order( array( $this->item( 'BA1234567890A', array(), 10 ) ), 'processing', null, 101 );
		$second = $this->order( array( $this->item( 'DR1234567890E', array(), 11, 'cp_do_ruky' ) ), 'processing', null, 102 );
		$queries = array();
		$GLOBALS['balikovna_test_order_query'] = function ( $args ) use ( $first, $second, &$queries ) {
			$queries[] = $args;
			return (object) array(
				'orders'        => 1 === $args['page'] ? array( $first ) : array( $second ),
				'total'         => 2,
				'max_num_pages' => 2,
			);
		};
		$settings               = $this->settings( array( 'batch_size' => 1 ) );
		$repository             = new Eligible_Orders( function () { return 1786521600; } );

		$first_batch  = $repository->find( $settings );
		$second_batch = $repository->find( $settings );

		$this->assertSame( array( 101 ), array_map( function ( $order ) { return $order->get_id(); }, $first_batch ) );
		$this->assertSame( array( 102 ), array_map( function ( $order ) { return $order->get_id(); }, $second_batch ) );
		$this->assertSame( array( 1, 2 ), array_column( $queries, 'page' ) );
		$this->assertSame( $settings['order_statuses'], $queries[0]['status'] );
		$this->assertStringStartsWith( '>', $queries[0]['date_modified'] );
		$this->assertSame( true, $queries[0]['paginate'] );
		$this->assertSame( 'objects', $queries[0]['return'] );
	}

	public function test_selector_preserves_page_overflow_and_rechecks_queued_orders(): void {
		$orders = array();
		foreach ( array( 101, 102, 103, 104 ) as $order_id ) {
			$orders[] = $this->order(
				array( $this->item( 102 === $order_id ? '' : 'BA1234567890A', array(), $order_id ) ),
				'processing',
				null,
				$order_id
			);
			$GLOBALS['balikovna_test_orders'][ $order_id ] = end( $orders );
		}
		$GLOBALS['balikovna_test_order_query'] = function ( $args ) use ( $orders ) {
			return (object) array(
				'orders'        => array_slice( $orders, ( $args['page'] - 1 ) * $args['limit'], $args['limit'] ),
				'max_num_pages' => (int) ceil( count( $orders ) / $args['limit'] ),
			);
		};
		$repository = new Eligible_Orders( function () { return 1786521600; } );
		$settings   = $this->settings( array( 'batch_size' => 2 ) );
		$first      = $repository->find( $settings );
		$this->assertSame( array( 101, 103 ), array_map( function ( $order ) { return $order->get_id(); }, $first ) );
		$this->assertSame( array( 104 ), get_option( Eligible_Orders::CURSOR_OPTION )['remaining'] );

		$settings['batch_size'] = 1;
		$second = $repository->find( $settings );
		$this->assertSame( array( 104 ), array_map( function ( $order ) { return $order->get_id(); }, $second ) );

		update_option( Eligible_Orders::CURSOR_OPTION, array( 'page' => 1, 'remaining' => array( 104, 999 ) ) );
		$GLOBALS['balikovna_test_orders'][104]->update_status( 'cancelled' );
		$third = $repository->find( $settings );
		$this->assertSame( array( 101 ), array_map( function ( $order ) { return $order->get_id(); }, $third ) );
	}

	public function test_unreadable_queued_order_is_reported_instead_of_aborting_selection(): void {
		$GLOBALS['balikovna_test_orders'][100] = new TypeError( 'Corrupted order data' );
		$GLOBALS['balikovna_test_orders'][101] = $this->order( array( $this->item( 'BA1234567890A', array(), 101 ) ), 'processing', null, 101 );
		update_option( Eligible_Orders::CURSOR_OPTION, array( 'page' => 1, 'remaining' => array( 100, 101 ) ) );
		$repository = new Eligible_Orders( function () { return 1786521600; } );

		$found = $repository->find( $this->settings( array( 'batch_size' => 2 ) ) );

		$this->assertSame( array( 101 ), array_map( function ( $order ) { return $order->get_id(); }, $found ) );
		$errors = $repository->take_errors();
		$this->assertSame( array( 100 ), array_keys( $errors ) );
		$this->assertInstanceOf( TypeError::class, $errors[100] );
		$this->assertSame( array(), $repository->take_errors() );
	}

	public function test_page_of_deferred_unreadable_orders_does_not_restart_the_scan(): void {
		$pages = array(
			1 => array( 100 ),
			2 => array( 101 ),
			3 => array( 102 ),
		);
		$GLOBALS['balikovna_test_orders'][100] = $this->order( array( $this->item( 'BA1234567890A', array(), 100 ) ), 'completed', null, 100 );
		$GLOBALS['balikovna_test_orders'][101] = new TypeError( 'Corrupted order data' );
		$GLOBALS['balikovna_test_orders'][102] = $this->order( array( $this->item( 'BA1234567891A', array(), 102 ) ), 'processing', null, 102 );
		$GLOBALS['balikovna_test_order_query'] = function ( $args ) use ( $pages ) {
			$ids = $pages[ $args['page'] ] ?? array();
			return (object) array(
				'orders'        => 'ids' === $args['return'] ? $ids : array_map( 'wc_get_order', $ids ),
				'max_num_pages' => count( $pages ),
			);
		};
		update_option( Eligible_Orders::CURSOR_OPTION, array( 'page' => 2, 'remaining' => array() ) );
		$repository = new Eligible_Orders( function () { return 1786521600; } );
		$skipped    = array();

		$found = $repository->find(
			$this->settings( array( 'batch_size' => 1 ) ),
			function ( $order_id ) use ( &$skipped ) {
				$skipped[] = $order_id;
				return 101 === $order_id;
			}
		);

		$this->assertSame( array( 102 ), array_map( function ( $order ) { return $order->get_id(); }, $found ) );
		$this->assertContains( 101, $skipped );
		$this->assertSame( array(), $repository->take_errors(), 'A deferred order is skipped before it is loaded.' );
	}

	public function test_order_age_filter_and_query_share_the_injected_clock(): void {
		$settings = $this->settings( array( 'tracking_days' => 14 ) );
		foreach ( array( 1577836800, 1786521600, 2208988800 ) as $now ) {
			$repository = new Eligible_Orders( function () use ( &$now ) { return $now; } );
			$cutoff = $now - 14 * DAY_IN_SECONDS;
			$recent = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', $cutoff + 1, 101 );
			$old = $this->order( array( $this->item( 'DR1234567890E' ) ), 'processing', $cutoff - 1, 102 );
			$queries = array();
			$GLOBALS['balikovna_test_order_query'] = function ( $args ) use ( &$queries, $recent, $old ) {
				$queries[] = $args;
				return (object) array( 'orders' => array( $recent, $old ), 'max_num_pages' => 1 );
			};

			$this->assertTrue( $repository->is_order_eligible( $recent, $settings ) );
			$this->assertFalse( $repository->is_order_eligible( $old, $settings ) );
			$this->assertSame( array( $recent ), $repository->find( $settings ) );
			$this->assertSame( '>' . $cutoff, $queries[0]['date_modified'] );

			$now += 2;
			$this->assertFalse( $repository->is_order_eligible( $recent, $settings ) );
			$this->assertSame( array(), $repository->find( $settings ) );
			$this->assertSame( '>' . ( $cutoff + 2 ), $queries[1]['date_modified'] );
		}
	}

	public function test_late_parcel_of_an_old_order_is_tracked_from_its_tracking_number(): void {
		$now        = 1786521600;
		$repository = new Eligible_Orders( function () use ( $now ) { return $now; } );
		$settings   = $this->settings( array( 'tracking_days' => 14 ) );
		$state      = array(
			'id'            => 100,
			'status'        => 'processing',
			'date_created'  => $now - 60 * DAY_IN_SECONDS,
			'date_modified' => $now - DAY_IN_SECONDS,
		);
		$stamped    = function ( $since, $number = 'BA1234567890A' ) use ( $state ) {
			$item = $this->item( 'BA1234567890A', array( Order::META_TRACKING_SINCE => $since, Order::META_TRACKING_SINCE_NUMBER => $number ) );
			return new WC_Order( array( $item ), array(), array(), array(), $state );
		};

		$late = $stamped( $now - DAY_IN_SECONDS );
		$this->assertTrue( $repository->is_order_eligible( $late, $settings ), 'An old order modified recently is examined.' );
		$this->assertTrue( $repository->has_work( $late, $settings ) );
		$this->assertFalse( $repository->has_work( $stamped( $now - 15 * DAY_IN_SECONDS ), $settings ), 'The window ends 14 days after the number was saved.' );
		$this->assertFalse( $repository->has_work( $stamped( $now - DAY_IN_SECONDS, 'BA0000000000A' ), $settings ), 'A stamp of another number falls back to the order date.' );

		$unstamped = new WC_Order( array( $this->item( 'BA1234567890A' ) ), array(), array(), array(), $state );
		$this->assertFalse( $repository->has_work( $unstamped, $settings ), 'Shipments without a stamp keep the order-date window.' );

		$untouched = new WC_Order( array(), array(), array(), array(), array( 'date_created' => $now - 60 * DAY_IN_SECONDS ) );
		$this->assertFalse( $repository->is_order_eligible( $untouched, $settings ) );
	}

	public function test_parcel_outside_its_tracking_window_is_not_polled(): void {
		$item  = $this->item(
			'BA1234567890A',
			array(
				Order::META_TRACKING_SINCE        => 1786521600 - 15 * DAY_IN_SECONDS,
				Order::META_TRACKING_SINCE_NUMBER => 'BA1234567890A',
			)
		);
		$order = $this->order( array( $item ) );
		$sync  = $this->synchronizer( array( $this->response( '44', '01', 'V přepravě' ) ), $transport );

		$result = $sync->sync_order( $order, $this->settings() );

		$this->assertSame( 0, $result['checked'] );
		$this->assertCount( 0, $transport->requests );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_CODE ) );
	}

	public function test_order_age_defaults_to_the_system_clock(): void {
		$repository = new Eligible_Orders();
		$settings = $this->settings( array( 'tracking_days' => 14 ) );
		$this->assertTrue( $repository->is_order_eligible( $this->order( array(), 'processing', time() - HOUR_IN_SECONDS ), $settings ) );
		$this->assertFalse( $repository->is_order_eligible( $this->order( array(), 'processing', time() - 15 * DAY_IN_SECONDS ), $settings ) );
	}

	public function test_selector_rechecks_new_tracking_number_after_terminal_old_status(): void {
		$item = $this->item(
			'BA1234567890A',
			array(
				Order::META_STATUS_CODE             => '91/00',
				Order::META_STATUS_LABEL            => 'DORUČENO',
				Order::META_STATUS_TRACKING_NUMBER  => 'BA0000000000A',
				Order::META_STATUS_EVALUATED_CODE   => '91/00',
				Order::META_STATUS_MAPPING_REVISION => 1,
			)
		);
		$order = $this->order( array( $item ) );
		// The fixture order is dated relative to this fixed clock.
		$clock = function () {
			return 1786521600;
		};

		$this->assertTrue( ( new Eligible_Orders( $clock ) )->has_work( $order, $this->settings() ) );
	}

	public function test_api_incompatible_legacy_tracking_number_is_not_endless_work(): void {
		// The fixture order is dated relative to this fixed clock; the system clock would put it outside the window.
		$clock = function () {
			return 1786521600;
		};

		$this->assertFalse( ( new Eligible_Orders( $clock ) )->has_work( $this->order( array( $this->item( 'ABCDEFGHIJKLMNOP' ) ) ), $this->settings() ) );
		$this->assertTrue( ( new Eligible_Orders( $clock ) )->has_work( $this->order( array( $this->item( 'BA1234567890A' ) ) ), $this->settings() ), 'A number the API accepts is work in the same window.' );
	}

	public function test_lock_heartbeat_extends_expiry_during_a_long_batch(): void {
		$now  = 1000;
		$sync = $this->synchronizer(
			array(),
			$transport,
			$logger,
			function () use ( &$now ) {
				return $now;
			}
		);
		$acquire = new ReflectionMethod( $sync, 'acquire_lock' );
		$refresh = new ReflectionMethod( $sync, 'refresh_lock' );
		$release = new ReflectionMethod( $sync, 'release_lock' );
		$token_property = new ReflectionProperty( $sync, 'lock_token' );
		if ( PHP_VERSION_ID < 80100 ) {
			$acquire->setAccessible( true );
			$refresh->setAccessible( true );
			$release->setAccessible( true );
			$token_property->setAccessible( true );
		}

		$token = $acquire->invoke( $sync );
		$token_property->setValue( $sync, $token );
		$now += Shipment_Synchronizer::LOCK_TTL - 1;
		$refresh->invoke( $sync );

		$this->assertSame( $now + Shipment_Synchronizer::LOCK_TTL, get_option( Shipment_Synchronizer::LOCK_OPTION )['expires'] );
		$release->invoke( $sync, $token );
		$this->assertSame( array(), get_option( Shipment_Synchronizer::LOCK_OPTION, array() ) );
	}

	private function private_method( $object, $name ) {
		$method = new ReflectionMethod( $object, $name );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method;
	}

	public function test_stale_lock_operations_never_delete_or_overwrite_a_new_owner(): void {
		$sync = $this->synchronizer( array(), $transport, $logger, function () { return 1000; } );
		$old = array( 'token' => 'old-owner', 'expires' => 999 );
		$new = array( 'token' => 'new-owner', 'expires' => 2000 );
		foreach ( array( 'acquire_lock', 'release_lock', 'refresh_lock' ) as $operation ) {
			update_option( Shipment_Synchronizer::LOCK_OPTION, $old );
			$property = new ReflectionProperty( $sync, 'lock_token' );
			if ( PHP_VERSION_ID < 80100 ) { $property->setAccessible( true ); }
			$property->setValue( $sync, 'old-owner' );
			$GLOBALS['wpdb']->before_query = function () use ( $new ) {
				update_option( Shipment_Synchronizer::LOCK_OPTION, $new );
			};
			$result = $this->private_method( $sync, $operation )->invokeArgs( $sync, 'release_lock' === $operation ? array( 'old-owner' ) : array() );
			$this->assertSame( $new, get_option( Shipment_Synchronizer::LOCK_OPTION ), $operation );
			if ( 'release_lock' !== $operation ) { $this->assertFalse( $result ); }
		}
		update_option( Shipment_Synchronizer::LOCK_OPTION, $old );
		$this->assertNotFalse( $this->private_method( $sync, 'acquire_lock' )->invoke( $sync ) );
		$this->assertFalse( $this->private_method( $sync, 'acquire_lock' )->invoke( $sync ) );
	}

	private function prepare_batch( array $orders ) {
		$GLOBALS['balikovna_test_options'][ Tracking_Settings::OPTION_NAME ] = $this->settings();
		foreach ( $orders as $order ) {
			$GLOBALS['balikovna_test_orders'][ $order->get_id() ] = $order;
		}
		$GLOBALS['balikovna_test_order_query'] = function () use ( $orders ) {
			return (object) array( 'orders' => $orders, 'max_num_pages' => 1 );
		};
	}

	public function test_slow_batch_resumes_inside_order_and_preserves_remaining_orders(): void {
		$now = time();
		$first = $this->order( array( $this->item( 'BA1234567890A' ), $this->item( 'DR1234567890E', array(), 11 ) ), 'processing', $now, 100 );
		$second = $this->order( array( $this->item( 'BA1234567891A', array(), 12 ) ), 'processing', $now, 101 );
		$this->prepare_batch( array( $first, $second ) );
		foreach ( array( 'BA1234567890A', 'DR1234567890E', 'BA1234567891A' ) as $index => $parcel ) {
			$sync = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO', $parcel ) ), $transport, $logger, function () use ( &$now ) { return $now; } );
			$transport->after_request = function () use ( &$now ) { $now += 15; };
			$result = $sync->run_batch();
			$this->assertSame( 1, $result['shipments'] );
			$this->assertCount( 1, $transport->requests );
			$this->assertStringEndsWith( '/' . $parcel, $transport->requests[0]['url'] );
			$this->assertSame( $index < 2, $result['pending'] );
			if ( 0 === $index ) {
				$this->assertSame( array( 100, 101 ), get_option( Shipment_Synchronizer::PENDING_OPTION )['orders'] );
				$this->assertSame( array(), $first->status_updates );
				$this->assertSame( Balikovna_WC\Tracking_Scheduler::CONTINUATION_HOOK, $GLOBALS['balikovna_test_scheduled_actions'][0]['hook'] );
				$GLOBALS['balikovna_test_order_query'] = function () { throw new RuntimeException( 'Must resume before selecting another page' ); };
			}
		}
		$this->assertSame( array( 'completed' ), $first->status_updates );
		$this->assertSame( array( 'completed' ), $second->status_updates );
		$this->assertSame( array(), get_option( Shipment_Synchronizer::PENDING_OPTION )['orders'] );
	}

	public function test_fast_batch_limits_requests_and_resumes_without_repolling(): void {
		$items = array();
		$responses = array();
		for ( $index = 0; $index < 11; ++$index ) {
			$parcel = sprintf( 'BA%010dA', $index );
			$items[] = $this->item( $parcel, array(), $index + 10 );
			$responses[] = $this->response( '44', '01', 'V PŘEPRAVĚ', $parcel );
		}
		$order = $this->order( $items, 'processing', time() );
		$this->prepare_batch( array( $order ) );
		$sync = $this->synchronizer( $responses, $transport );
		$first = $sync->run_batch();
		$this->assertSame( 10, $first['shipments'] );
		$this->assertTrue( $first['pending'] );
		$this->assertSame( array(), $order->status_updates );
		$second = $sync->run_batch();
		$this->assertSame( 1, $second['shipments'] );
		$this->assertFalse( $second['pending'] );
		$this->assertCount( 11, $transport->requests );
		$this->assertSame( array( 'shipped' ), $order->status_updates );
	}

	public function test_dictionary_refresh_consumes_the_same_time_budget(): void {
		$now = time();
		$order = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', $now );
		$this->prepare_batch( array( $order ) );
		$GLOBALS['balikovna_test_options'][ Status_Dictionary::OPTION_NAME ]['updated_at'] = 1;
		$sync = $this->synchronizer(
			array( array( 'response' => array( 'code' => 200 ), 'body' => '{"statusesList":[{"status":"44","reason":"01","name":"V PREPRAVE"}]}' ) ),
			$transport, $logger, function () use ( &$now ) { return $now; }
		);
		$transport->after_request = function () use ( &$now ) { $now += 15; };
		$result = $sync->run_batch();
		$this->assertSame( 0, $result['shipments'] );
		$this->assertTrue( $result['pending'] );
		$this->assertCount( 1, $transport->requests );
		$this->assertStringEndsWith( '/statusesOverview', $transport->requests[0]['url'] );
		$this->assertSame( array( 100 ), get_option( Shipment_Synchronizer::PENDING_OPTION )['orders'] );
	}

	public function test_slow_cis_outage_does_not_starve_resumed_parcels(): void {
		$now = time();
		$order = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', $now );
		$this->prepare_batch( array( $order ) );
		$GLOBALS['balikovna_test_options'][ Status_Dictionary::OPTION_NAME ]['updated_at'] = 1;
		$sync = $this->synchronizer(
			array( array( 'response' => array( 'code' => 500 ), 'body' => '{}' ), $this->response( '44', '01', 'V PŘEPRAVĚ' ) ),
			$transport, $logger, function () use ( &$now ) { return $now; }
		);
		$transport->after_request = function () use ( &$now ) { $now += 15; };
		$this->assertTrue( $sync->run_batch()['pending'] );
		$result = $sync->run_batch();
		$this->assertFalse( $result['pending'] );
		$this->assertSame( 1, $result['shipments'] );
		$this->assertCount( 2, $transport->requests );
		$this->assertStringEndsWith( '/idParcel/BA1234567890A', $transport->requests[1]['url'] );
	}

	public function test_lost_lock_discards_response_and_preserves_new_owner(): void {
		$item = $this->item( 'BA1234567890A' );
		$order = $this->order( array( $item ), 'processing', time() );
		$this->prepare_batch( array( $order ) );
		$sync = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO' ) ), $transport );
		$new = array( 'token' => 'new-owner', 'expires' => time() + 1000 );
		$transport->after_request = function () use ( $new ) { update_option( Shipment_Synchronizer::LOCK_OPTION, $new ); };
		$result = $sync->run_batch();
		$this->assertInstanceOf( Napi_Error::class, $result );
		$this->assertSame( 'synchronization_lock_lost', $result->get_code() );
		$this->assertSame( $new, get_option( Shipment_Synchronizer::LOCK_OPTION ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( array(), $order->status_updates );
	}

	public function test_stale_dictionary_survives_cis_outage_and_zsk_sync_continues(): void {
		$item  = $this->item( 'BA1234567890A' );
		$order = $this->order( array( $item ) );
		$GLOBALS['balikovna_test_options'][ Status_Dictionary::OPTION_NAME ]['updated_at'] = 1;
		$GLOBALS['balikovna_test_options'][ Tracking_Settings::OPTION_NAME ] = $this->settings();
		$GLOBALS['balikovna_test_order_query'] = function () use ( $order ) {
			return (object) array(
				'orders'        => array( $order ),
				'total'         => 1,
				'max_num_pages' => 1,
			);
		};
		$sync = $this->synchronizer(
			array(
				array(
					'response' => array( 'code' => 500 ),
					'body'     => '[{"code":-5,"status":"500","message":"CIS unavailable"}]',
				),
				$this->response( '44', '01', 'V PŘEPRAVĚ' ),
			),
			$transport
		);

		$result = $sync->run_batch();

		$this->assertSame( 1, $result['shipments'] );
		$this->assertCount( 2, $transport->requests );
		$this->assertSame( '44/01', $item->get_meta( Order::META_STATUS_CODE ) );
	}

	public function test_status_mapping_commits_before_woocommerce_transition_hooks(): void {
		$item  = $this->item( 'BA1234567890A' );
		$order = $this->order( array( $item ) );
		$guard = new Balikovna_Test_Write_Guard();
		$sync  = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO' ) ), $transport, $logger, null, $guard );

		$sync->sync_order( $order, $this->settings() );

		$this->assertSame( array( 'completed' ), $order->status_updates );
		$this->assertContains( 'woocommerce_after_order_object_save', $guard->commit_actions );
	}

	public function test_order_failing_during_processing_is_deferred_without_blocking_the_queue(): void {
		$now    = time();
		$broken = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', $now, 100 );
		$good   = $this->order( array( $this->item( 'BA1234567891A', array(), 12 ) ), 'processing', $now, 101 );
		$this->prepare_batch( array( $broken, $good ) );
		add_filter(
			'balikovna_wc_carrier_status_mapping',
			function ( $target, $code, $order ) {
				if ( 100 === $order->get_id() ) {
					throw new TypeError( 'Broken third-party status hook' );
				}
				return $target;
			},
			10,
			3
		);
		$sync = $this->synchronizer(
			array( $this->response( '91', '00', 'DORUČENO' ), $this->response( '91', '00', 'DORUČENO', 'BA1234567891A' ) ),
			$transport,
			$logger,
			function () use ( &$now ) {
				return $now;
			}
		);

		$result = $sync->run_batch();

		$this->assertSame( 1, $result['orders'] );
		$this->assertFalse( $result['pending'] );
		$this->assertSame( array(), $broken->status_updates );
		$this->assertSame( array( 'completed' ), $good->status_updates );
		$this->assertSame( array( 'order_sync_failed', 100, 0 ), $logger->errors[0] );
		$failed = get_option( Shipment_Synchronizer::FAILURES_OPTION );
		$this->assertSame( 1, $failed[100]['count'] );
		$this->assertSame( $now + Tracking_Scheduler::INTERVAL, $failed[100]['retry_at'] );
		$this->assertSame( array(), get_option( Shipment_Synchronizer::PENDING_OPTION )['orders'] );
		$this->assertFalse( get_option( Shipment_Synchronizer::LOCK_OPTION, false ) );
	}

	public function test_order_failing_during_selection_is_deferred_and_not_reevaluated(): void {
		$now    = time();
		$broken = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', $now, 100 );
		$good   = $this->order( array( $this->item( 'BA1234567891A', array(), 12 ) ), 'processing', $now, 101 );
		$this->prepare_batch( array( $broken, $good ) );
		$evaluated = array();
		add_filter(
			'balikovna_wc_tracking_shipment_eligible',
			function ( $eligible, $shipment, $order ) use ( &$evaluated ) {
				$evaluated[] = $order->get_id();
				if ( 100 === $order->get_id() ) {
					throw new TypeError( 'Broken third-party eligibility filter' );
				}
				return $eligible;
			},
			10,
			3
		);
		$sync = $this->synchronizer(
			array( $this->response( '91', '00', 'DORUČENO', 'BA1234567891A' ) ),
			$transport,
			$logger,
			function () use ( &$now ) {
				return $now;
			}
		);

		$result = $sync->run_batch();

		$this->assertSame( 1, $result['orders'] );
		$this->assertSame( array( 'completed' ), $good->status_updates );
		$this->assertSame( array( array( 'order_sync_failed', 100, 0 ) ), $logger->errors );
		$evaluated = array();
		$sync->run_batch();
		$this->assertNotContains( 100, $evaluated, 'A deferred order is not evaluated before its retry time.' );
		$this->assertCount( 1, $logger->errors );
	}

	public function test_unreadable_order_is_deferred_without_hiding_the_rest_of_its_page(): void {
		$now  = time();
		$good = $this->order( array( $this->item( 'BA1234567891A', array(), 12 ) ), 'processing', $now, 101 );
		$this->prepare_batch( array( $good ) );
		$GLOBALS['balikovna_test_orders'][100] = new TypeError( 'Corrupted order data' );
		$queries                               = array();
		$GLOBALS['balikovna_test_order_query'] = function ( $args ) use ( &$queries ) {
			$queries[] = $args['return'];
			if ( 'objects' === $args['return'] ) {
				return array_map( 'wc_get_order', array( 100, 101 ) );
			}
			return (object) array(
				'orders'        => array( 100, 101 ),
				'max_num_pages' => 1,
			);
		};
		$sync = $this->synchronizer(
			array( $this->response( '91', '00', 'DORUČENO', 'BA1234567891A' ) ),
			$transport,
			$logger,
			function () use ( &$now ) {
				return $now;
			}
		);

		$result = $sync->run_batch();

		$this->assertSame( array( 'objects', 'ids' ), $queries );
		$this->assertSame( 1, $result['orders'] );
		$this->assertSame( array( 'completed' ), $good->status_updates );
		$this->assertSame( array( array( 'order_sync_failed', 100, 0 ) ), $logger->errors );
		$this->assertSame( 1, get_option( Shipment_Synchronizer::FAILURES_OPTION )[100]['count'] );
		$sync->run_batch();
		$this->assertCount( 1, $logger->errors, 'A deferred unreadable order is not loaded again before its retry time.' );
	}

	public function test_failed_parcel_lookup_backs_off_until_a_success(): void {
		$now       = 1786521600;
		$item      = $this->item( 'BA1234567890A' );
		$order     = $this->order( array( $item ) );
		$not_found = array(
			'response' => array( 'code' => 404 ),
			'body'     => '{"message":"Parcel not found"}',
		);
		$clock     = function () use ( &$now ) {
			return $now;
		};
		$sync      = $this->synchronizer( array( $not_found, $not_found, $this->response( '44', '01', 'V PŘEPRAVĚ' ) ), $transport, $logger, $clock );
		$settings  = $this->settings();
		$selector  = new Eligible_Orders( $clock );

		$sync->sync_order( $order, $settings );
		$this->assertSame( 1, $item->get_meta( Order::META_STATUS_FAILURES ) );
		$this->assertSame( $now + Tracking_Scheduler::INTERVAL, Shipment_Synchronizer::next_attempt_at( $item ) );
		$sync->sync_order( $order, $settings );
		$this->assertCount( 1, $transport->requests, 'The parcel is not queried again during its backoff.' );
		$this->assertFalse( $selector->has_work( $order, $settings ) );

		$now += Tracking_Scheduler::INTERVAL;
		$this->assertTrue( $selector->has_work( $order, $settings ) );
		$sync->sync_order( $order, $settings );
		$this->assertCount( 2, $transport->requests );
		$this->assertSame( 2, $item->get_meta( Order::META_STATUS_FAILURES ) );
		$this->assertSame( $now + 2 * Tracking_Scheduler::INTERVAL, Shipment_Synchronizer::next_attempt_at( $item ) );

		$now += 2 * Tracking_Scheduler::INTERVAL;
		$sync->sync_order( $order, $settings );
		$this->assertSame( '44/01', $item->get_meta( Order::META_STATUS_CODE ) );
		$this->assertSame( '', $item->get_meta( Order::META_STATUS_FAILURES ) );

		$item->update_meta_data( Order::META_STATUS_FAILURES, 5 );
		$item->update_meta_data( Order::META_TRACKING_NUMBER, 'BA1234567899A' );
		$this->assertSame( 0, Shipment_Synchronizer::next_attempt_at( $item ), 'A new tracking number resets the backoff.' );
	}

	public function test_unsupported_database_stops_before_any_api_call(): void {
		$order = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', time() );
		$this->prepare_batch( array( $order ) );
		$guard            = new Balikovna_Test_Write_Guard();
		$guard->supported = false;
		$sync             = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO' ) ), $transport, $logger, null, $guard );

		$result = $sync->run_batch();

		$this->assertInstanceOf( Napi_Error::class, $result );
		$this->assertSame( 'unsupported_database', $result->get_code() );
		$this->assertCount( 0, $transport->requests );
		$this->assertSame( 'unsupported_database', $sync->diagnostics()['last_error']['code'] );
		$this->assertFalse( get_option( Shipment_Synchronizer::LOCK_OPTION, false ) );
	}

	public function test_disabled_or_unconfigured_tracking_never_calls_the_api(): void {
		$order = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', time() );
		foreach ( array( array( 'enabled' => false ), array( 'api_token' => '' ), array( 'secret_key' => '' ) ) as $overrides ) {
			$this->prepare_batch( array( $order ) );
			$GLOBALS['balikovna_test_options'][ Tracking_Settings::OPTION_NAME ] = $this->settings( $overrides );
			$sync = $this->synchronizer( array( $this->response( '91', '00', 'DORUČENO' ) ), $transport );

			$result = $sync->run_batch();

			$this->assertTrue( $result['skipped'], json_encode( $overrides ) );
			$this->assertCount( 0, $transport->requests, json_encode( $overrides ) );
		}
	}

	public function test_rate_limit_stops_the_batch_and_is_reported_in_diagnostics(): void {
		$first  = $this->order( array( $this->item( 'BA1234567890A' ) ), 'processing', time(), 100 );
		$second = $this->order( array( $this->item( 'BA1234567891A', array(), 11 ) ), 'processing', time(), 101 );
		$this->prepare_batch( array( $first, $second ) );
		$sync = $this->synchronizer(
			array( array( 'response' => array( 'code' => 429 ), 'body' => '{"message":"Too many requests"}' ), $this->response( '91', '00', 'DORUČENO', 'BA1234567891A' ) ),
			$transport
		);

		$result = $sync->run_batch();

		$this->assertInstanceOf( Napi_Error::class, $result );
		$this->assertSame( 'rate_limited', $result->get_code() );
		$this->assertCount( 1, $transport->requests, 'The next parcel is not requested after the carrier throttles.' );
		$this->assertSame( 'rate_limited', $sync->diagnostics()['last_error']['code'] );
		$this->assertSame( '', $first->get_shipping_methods()[0]->get_meta( Order::META_STATUS_FAILURES ), 'Throttling is not a failure of the parcel.' );
	}

	public function test_mapping_never_reopens_closed_orders_or_moves_backwards(): void {
		$mapper   = new Order_Status_Mapper( new Balikovna_Test_Write_Guard() );
		$settings = $this->settings( array( 'status_mappings' => array( '44/01' => 'wc-shipped', '81/00' => 'wc-ready-pickup', '91/00' => 'wc-completed' ) ) );
		$order_in = function ( $status, $code, $label ) {
			return $this->order( array( $this->item( 'BA1234567890A', array( Order::META_STATUS_CODE => $code, Order::META_STATUS_LABEL => $label ) ) ), $status );
		};

		foreach ( array( 'cancelled', 'refunded', 'failed' ) as $closed ) {
			$order = $order_in( $closed, '91/00', 'DORUČENO' );
			$this->assertSame( '', $mapper->apply( $order, Order::get_shipments( $order ), $settings ), $closed );
			$this->assertSame( array(), $order->status_updates, $closed );
		}

		$completed = $order_in( 'completed', '44/01', 'V PŘEPRAVĚ' );
		$this->assertSame( '', $mapper->apply( $completed, Order::get_shipments( $completed ), $settings ), 'A completed order is never reopened.' );
		$this->assertSame( array(), $completed->status_updates );

		$ready = $order_in( 'ready-pickup', '44/01', 'V PŘEPRAVĚ' );
		$this->assertSame( '', $mapper->apply( $ready, Order::get_shipments( $ready ), $settings ), 'A later carrier state never moves the order back.' );
		$this->assertSame( array(), $ready->status_updates );

		$shipped = $order_in( 'shipped', '81/00', 'ULOŽENO' );
		$this->assertSame( 'wc-ready-pickup', $mapper->apply( $shipped, Order::get_shipments( $shipped ), $settings ) );
		$this->assertSame( array( 'ready-pickup' ), $shipped->status_updates );
	}
}