<?php

use Balikovna_WC\Napi_Authentication;
use Balikovna_WC\Napi_Client;
use Balikovna_WC\Napi_Error;
use Balikovna_WC\Napi_Transport_Interface;
use Balikovna_WC\Shipment_Status;
use PHPUnit\Framework\TestCase;

final class Balikovna_Test_Napi_Transport implements Napi_Transport_Interface {
	public $requests = array();
	private $responses;

	public function __construct( array $responses ) {
		$this->responses = $responses;
	}

	public function request( $method, $url, array $args ) {
		$this->requests[] = compact( 'method', 'url', 'args' );
		return array_shift( $this->responses );
	}
}

final class TrackingApiTest extends TestCase {
	private function client( array $responses, &$transport = null ) {
		$transport = new Balikovna_Test_Napi_Transport( $responses );
		$auth      = new Napi_Authentication(
			'public-api-token',
			'test-secret',
			function () {
				return 1593561601;
			},
			function () {
				return '74b03f83-04d5-4c60-9ed9-12b6657b4db7';
			}
		);
		return new Napi_Client( $auth, $transport, 'sandbox' );
	}

	private function response( $code, $body ) {
		return array(
			'response' => array( 'code' => $code ),
			'body'     => $body,
		);
	}

	public function test_bodyless_get_signature_matches_fixed_vector(): void {
		$auth = new Napi_Authentication(
			'public-api-token',
			'test-secret',
			function () {
				return 1593561601;
			},
			function () {
				return '74b03f83-04d5-4c60-9ed9-12b6657b4db7';
			}
		);

		$headers = $auth->headers();

		$this->assertSame( 'public-api-token', $headers['Api-Token'] );
		$this->assertSame( '1593561601', $headers['Authorization-Timestamp'] );
		$this->assertSame(
			'CP-HMAC-SHA256 nonce="74b03f83-04d5-4c60-9ed9-12b6657b4db7", signature="w448YJQ2qFtSfmCEKCigwa+xbSodGl3f7LZOpZgJnxo="',
			$headers['Authorization']
		);
		$this->assertArrayNotHasKey( 'Authorization-Content-SHA256', $headers );
		$this->assertSame(
			'Failure [redacted] [redacted] [redacted] parcel [redacted]',
			$auth->redact(
				'Failure public-api-token test-secret w448YJQ2qFtSfmCEKCigwa+xbSodGl3f7LZOpZgJnxo= parcel ABC123456',
				array( 'ABC123456' )
			)
		);
	}

	public function test_successful_status_info_is_parsed(): void {
		$client = $this->client(
			array(
				$this->response(
					200,
					json_encode(
						array(
							'idParcel'    => 'BA1234567890A',
							'parcelStatus' => array(
								'statusID'         => '44',
								'reasonID'         => '01',
								'datetime'         => '2026-08-12T10:00:00+02:00',
								'statusDescription' => 'V přepravě',
							),
						)
					)
				),
			),
			$transport
		);

		$status = $client->status_info( 'ba 1234567890 a' );

		$this->assertInstanceOf( Shipment_Status::class, $status );
		$this->assertSame( '44/01', $status->get_code() );
		$this->assertSame( 'V přepravě', $status->get_label() );
		$this->assertSame( '2026-08-12T10:00:00+02:00', $status->get_event_at() );
		$this->assertStringEndsWith( '/parcelStatuses/current/idParcel/BA1234567890A', $transport->requests[0]['url'] );
		$this->assertSame( 'GET', $transport->requests[0]['method'] );
	}

	public function test_requests_are_signed_bounded_and_never_follow_redirects(): void {
		$client = $this->client( array( $this->response( 404, '{}' ), $this->response( 500, '{}' ) ), $transport );
		$client->status_info( 'BA1234567890A' );
		$client->statuses_overview();

		$this->assertStringStartsWith( Napi_Client::ZSK_SANDBOX . '/', $transport->requests[0]['url'] );
		$this->assertStringStartsWith( Napi_Client::CIS_SANDBOX . '/', $transport->requests[1]['url'] );
		foreach ( $transport->requests as $request ) {
			$args      = $request['args'];
			$signature = ( new Napi_Authentication( 'public-api-token', 'test-secret' ) )->signature( '1593561601', '74b03f83-04d5-4c60-9ed9-12b6657b4db7' );
			$this->assertSame( 'public-api-token', $args['headers']['Api-Token'] );
			$this->assertSame( '1593561601', $args['headers']['Authorization-Timestamp'] );
			$this->assertSame( 'CP-HMAC-SHA256 nonce="74b03f83-04d5-4c60-9ed9-12b6657b4db7", signature="' . $signature . '"', $args['headers']['Authorization'] );
			$this->assertSame( 'application/json', $args['headers']['Accept'] );
			$this->assertArrayNotHasKey( 'Authorization-Content-SHA256', $args['headers'], 'A request without a body has no content hash.' );
			$this->assertSame( 0, $args['redirection'], 'Credentials are never sent to a redirect target.' );
			$this->assertSame( 2 * MB_IN_BYTES, $args['limit_response_size'] );
			$this->assertLessThanOrEqual( 15, $args['timeout'] );
		}

		$unconfigured = new Napi_Client( new Napi_Authentication( '', '' ), $transport );
		$this->assertSame( 'not_configured', $unconfigured->statuses_overview()->get_code() );
		$this->assertCount( 2, $transport->requests, 'Nothing is sent without credentials.' );
	}

	public function test_rate_limiting_is_a_global_transient_error(): void {
		$result = $this->client( array( $this->response( 429, '{"message":"Slow down"}' ) ) )->status_info( 'BA1234567890A' );

		$this->assertSame( 'rate_limited', $result->get_code() );
		$this->assertTrue( $result->is_global() );
		$this->assertTrue( $result->is_transient() );
	}

	public function test_status_for_a_different_or_missing_parcel_is_rejected(): void {
		foreach ( array( 'DR9999999999E', '', null, 123456789, array( 'BA1234567890A' ), 'BA1234567890A<script>' ) as $parcel_id ) {
			$body = array(
				'parcelStatus' => array( 'statusID' => '91', 'reasonID' => '00', 'statusDescription' => 'DORUČENO' ),
			);
			if ( null !== $parcel_id ) {
				$body['idParcel'] = $parcel_id;
			}
			$client = $this->client( array( $this->response( 200, json_encode( $body ) ) ) );
			$result = $client->status_info( 'BA1234567890A' );

			$this->assertInstanceOf( Napi_Error::class, $result );
			$this->assertSame( 'parcel_id_mismatch', $result->get_code() );
			$this->assertTrue( $result->is_transient() );
			$this->assertFalse( $result->is_global() );
			$this->assertStringNotContainsString( 'DR9999999999E', $result->get_message() );
			$this->assertStringNotContainsString( 'BA1234567890A', $result->get_message() );
		}
	}

	public function test_parcel_id_comparison_accepts_case_and_surrounding_spaces(): void {
		$client = $this->client( array( $this->response( 200, '{"idParcel":" ba1234567890a ","parcelStatus":{"statusID":"44","reasonID":"01"}}' ) ) );
		$this->assertInstanceOf( Shipment_Status::class, $client->status_info( 'ba 1234567890 a' ) );
	}

	public function test_malformed_status_response_is_rejected(): void {
		$client = $this->client(
			array( $this->response( 200, '{"idParcel":"BA1234567890A","parcelStatus":{"reasonID":"00"}}' ) )
		);

		$result = $client->status_info( 'BA1234567890A' );

		$this->assertInstanceOf( Napi_Error::class, $result );
		$this->assertSame( 'malformed_response', $result->get_code() );
		$this->assertTrue( $result->is_transient() );
	}

	public function test_invalid_json_is_rejected(): void {
		$client = $this->client( array( $this->response( 200, '{not-json' ) ) );

		$result = $client->status_info( 'BA1234567890A' );

		$this->assertInstanceOf( Napi_Error::class, $result );
		$this->assertSame( 'invalid_json', $result->get_code() );
	}

	public function test_unknown_carrier_status_is_preserved_without_guessed_semantics(): void {
		$client = $this->client(
			array(
				$this->response(
					200,
					'{"idParcel":"BA1234567890A","parcelStatus":{"statusID":"NEW","reasonID":"X 1","statusDescription":"Nový stav"}}'
				)
			)
		);

		$status = $client->status_info( 'BA1234567890A' );

		$this->assertInstanceOf( Shipment_Status::class, $status );
		$this->assertSame( 'NEW/X%201', $status->get_code() );
		$this->assertSame( Shipment_Status::SEMANTIC_UNKNOWN, Shipment_Status::semantic_for_label( $status->get_label() ) );
	}

	public function test_statuses_overview_uses_cis_and_preserves_case_sensitive_codes(): void {
		$client = $this->client(
			array(
				$this->response(
					200,
					'{"statusesList":[{"status":"9I","reason":"00","name":"DORUČENO"},{"status":"9i","reason":"  ","name":"Jiný stav"}]}'
				)
			),
			$transport
		);

		$dictionary = $client->statuses_overview();

		$this->assertIsArray( $dictionary );
		$this->assertArrayHasKey( '9I/00', $dictionary );
		$this->assertArrayHasKey( '9i/%20%20', $dictionary );
		$this->assertStringStartsWith( Napi_Client::CIS_SANDBOX, $transport->requests[0]['url'] );
	}

	public function test_authentication_error_is_global_for_single_object_and_error_array(): void {
		foreach (
			array(
				'{"code":-1,"status":"401","message":"Invalid credentials"}',
				'[{"code":-1,"status":"401","message":"Invalid signature"}]',
			) as $body
		) {
			$client = $this->client( array( $this->response( 401, $body ) ) );
			$result = $client->status_info( 'BA1234567890A' );

			$this->assertInstanceOf( Napi_Error::class, $result );
			$this->assertSame( 'authentication_failed', $result->get_code() );
			$this->assertTrue( $result->is_global() );
		}
	}

	public function test_http_server_error_is_transient_and_stops_the_batch(): void {
		$client = $this->client(
			array( $this->response( 500, '[{"code":-5,"status":"500","message":"Temporary failure"}]' ) )
		);

		$result = $client->status_info( 'BA1234567890A' );

		$this->assertInstanceOf( Napi_Error::class, $result );
		$this->assertSame( 'service_unavailable', $result->get_code() );
		$this->assertTrue( $result->is_transient() );
		$this->assertTrue( $result->is_global() );
	}

	public function test_api_error_redacts_exact_nonstandard_parcel_identifier(): void {
		$client = $this->client(
			array( $this->response( 404, '{"message":"Parcel ABC123456 not found"}' ) )
		);

		$result = $client->status_info( 'ABC123456' );

		$this->assertInstanceOf( Napi_Error::class, $result );
		$this->assertSame( 'Parcel [redacted] not found', $result->get_message() );
	}
}