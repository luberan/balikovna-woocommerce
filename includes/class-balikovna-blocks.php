<?php
/**
 * Block-based checkout integration (Cart/Checkout blocks).
 *
 * Registers a Store API endpoint extension that exposes/accepts the chosen
 * Balíkovna point, plus enqueues a frontend block-integration script that
 * renders the picker button under the shipping method.
 *
 * @package Balikovna_WC
 */

namespace Balikovna_WC;

use Automattic\WooCommerce\StoreApi\StoreApi;
use Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema;
use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

defined( 'ABSPATH' ) || exit;

class Blocks {

	const NS = 'balikovna-wc';

	private static $instance = null;
	private $registered      = false;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init() {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register();
			return;
		}
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register' ) );
	}

	public function register() {
		if ( $this->registered || ! class_exists( '\Automattic\WooCommerce\StoreApi\StoreApi' ) ) {
			return;
		}
		$this->registered = true;

		// Extend cart schema so blocks checkout can read/write the point.
		try {
			$extend = StoreApi::container()->get( ExtendSchema::class );
			foreach (
				array(
					\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
					\Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
				) as $endpoint
			) {
				$extend->register_endpoint_data(
					array(
						'endpoint'        => $endpoint,
						'namespace'       => self::NS,
						'data_callback'   => array( $this, 'data_callback' ),
						'schema_callback' => array( $this, 'schema_callback' ),
						'schema_type'     => ARRAY_A,
					)
				);
			}

			$extend->register_update_callback(
				array(
					'namespace' => self::NS,
					'callback'  => array( $this, 'update_cart_from_request' ),
				)
			);
		} catch ( \Throwable $e ) {
			// Bail silently if Store API not fully available.
		}

		add_action(
			'woocommerce_store_api_checkout_update_order_from_request',
			array( $this, 'update_order_from_request' ),
			10,
			2
		);
		// Checkout routes for shopping agents (WooCommerce 11.4) create the order without the action above.
		add_action( 'woocommerce_checkout_validate_order_before_payment', array( $this, 'validate_order_before_payment' ), 10, 2 );
		// WooCommerce enqueues integration scripts whenever the block renders,
		// including blocks placed in templates or synced patterns.
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_integration' ) );
		add_action( 'woocommerce_blocks_cart_block_registration', array( $this, 'register_integration' ) );
		add_filter( 'render_block_woocommerce/checkout', array( $this, 'enqueue_style' ) );
		add_filter( 'render_block_woocommerce/cart', array( $this, 'enqueue_style' ) );
	}

	/**
	 * @param \Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $registry Block integration registry.
	 */
	public function register_integration( $registry ) {
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'register' )
			|| ! interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
			return;
		}
		require_once BALIKOVNA_WC_PATH . 'includes/class-balikovna-blocks-integration.php';
		if ( method_exists( $registry, 'is_registered' ) && $registry->is_registered( self::NS ) ) {
			return;
		}
		$registry->register( new Blocks_Integration() );
	}

	/**
	 * Load picker styles when a Cart or Checkout block is rendered.
	 *
	 * @param string $content Rendered block content.
	 * @return string
	 */
	public function enqueue_style( $content ) {
		Checkout::enqueue_style();
		return $content;
	}

	public function data_callback() {
		return array(
			'selections' => array_values( Checkout::get_session_selections() ),
			'widgetUrl'  => Plugin::widget_url(),
		);
	}

	public function schema_callback() {
		$point_schema = array(
			'type'       => 'object',
			'properties' => array(
				'id'      => array( 'type' => 'string' ),
				'name'    => array( 'type' => 'string' ),
				'street'  => array( 'type' => 'string' ),
				'city'    => array( 'type' => 'string' ),
				'zip'     => array( 'type' => 'string' ),
				'country' => array( 'type' => 'string' ),
				'type'    => array( 'type' => 'string' ),
				'subtype' => array( 'type' => 'string' ),
				'lat'     => array( 'type' => 'string' ),
				'lng'     => array( 'type' => 'string' ),
			),
		);
		return array(
			'selections' => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'packageKey' => array( 'type' => 'string' ),
						'rateId'     => array( 'type' => 'string' ),
						'serviceId'  => array( 'type' => 'string' ),
						'phone'      => array( 'type' => 'string' ),
						'point'      => $point_schema,
					),
				),
			),
			'widgetUrl'  => array( 'type' => 'string' ),
		);
	}

	public function update_cart_from_request( $data ) {
		$payload     = is_array( $data ) ? $data : array();
		$package_key = isset( $payload['packageKey'] ) ? Checkout::normalize_package_key( $payload['packageKey'] ) : null;
		$rate_id     = isset( $payload['rateId'] ) && is_scalar( $payload['rateId'] ) ? sanitize_text_field( (string) $payload['rateId'] ) : '';
		$chosen      = Checkout::chosen_pickup_services();
		if ( null === $package_key || ! isset( $chosen[ $package_key ] ) || $rate_id !== $chosen[ $package_key ]['rateId'] ) {
			throw new RouteException(
				'balikovna_stale_shipping_rate',
				esc_html__( 'Zvolená doprava se změnila. Vyberte místo znovu.', 'balikovna-wc' ),
				409
			);
		}

		// Same treatment as the classic checkout request, so filters never receive raw request values.
		$point = isset( $payload['point'] ) && is_array( $payload['point'] ) ? map_deep( $payload['point'], 'sanitize_text_field' ) : array();
		$phone = isset( $point['phone'] ) ? $point['phone'] : '';
		$point = Points::validate( $point, $chosen[ $package_key ]['serviceId'] );
		if ( is_wp_error( $point ) ) {
			throw new RouteException( sanitize_key( $point->get_error_code() ), esc_html( $point->get_error_message() ), 400 );
		}

		$selection                  = Checkout::with_recipient_phone( $chosen[ $package_key ], $phone );
		$selection['point']         = $point;
		$selections                 = Checkout::get_session_selections( false );
		$selections[ $package_key ] = $selection;
		Checkout::set_session_selections( $selections );
	}

	public function update_order_from_request( $order, $request ) {
		$existing_order = $this->is_existing_order_request( $request );
		if ( ! $existing_order ) {
			Order::sync_shipping_points( $order );
		}

		// Validace probíhá jen na finálním odeslání objednávky (POST /checkout),
		// ne při průběžných aktualizacích košíku — jinak by panel zůstal viset
		// v načítacím stavu. Na finálním submitu odmítni objednávku bez místa.
		if ( ! $this->is_final_checkout_request( $request ) ) {
			return;
		}

		$shipments = Order::get_shipments( $order, $existing_order );
		if ( ! $existing_order ) {
			Checkout::apply_session_phone_to_order( $order, array_column( $shipments, 'serviceId' ) );
		}
		$errors = $this->shipment_errors( $order, $shipments );
		if ( $errors ) {
			$raw_code = array_key_first( $errors );
			throw new RouteException( sanitize_key( $raw_code ), esc_html( $errors[ $raw_code ] ), 400 );
		}
	}

	/**
	 * Refuse an order that cannot be shipped on every Store API route that takes payment.
	 *
	 * @param mixed $order  Order about to be paid.
	 * @param mixed $errors Error collector provided by WooCommerce.
	 */
	public function validate_order_before_payment( $order, $errors ) {
		if ( ! $order instanceof \WC_Order || ! $errors instanceof \WP_Error ) {
			return;
		}
		foreach ( $this->shipment_errors( $order, Order::get_shipments( $order ) ) as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	/**
	 * @param \WC_Order $order     Order about to be paid.
	 * @param array[]   $shipments Shipments from Order::get_shipments().
	 * @return array<string,string> Messages keyed by error code.
	 */
	private function shipment_errors( \WC_Order $order, array $shipments ) {
		foreach ( $shipments as $shipment ) {
			if ( ! empty( $shipment['service']['pickup'] ) && empty( $shipment['point']['id'] ) ) {
				return array( 'balikovna_point_required' => __( 'Prosím zvolte výdejní místo pro každý balík.', 'balikovna-wc' ) );
			}
		}

		$service_ids = array_column( $shipments, 'serviceId' );
		return Services::recipient_contact_errors(
			$service_ids,
			$order->get_billing_email(),
			Services::recipient_phone( $order->get_shipping_phone(), $order->get_billing_phone(), $service_ids )
		);
	}

	/**
	 * Rozliší finální odeslání objednávky (POST /checkout) od průběžných
	 * aktualizací draftu, aby se validační výjimka nevyhazovala předčasně.
	 *
	 * @param \WP_REST_Request $request
	 * @return bool
	 */
	protected function is_final_checkout_request( $request ) {
		return is_object( $request )
			&& method_exists( $request, 'get_method' )
			&& 'POST' === strtoupper( (string) $request->get_method() );
	}

	/**
	 * Pay-for-order používá existující shipping itemy bez košíkové session.
	 *
	 * @param \WP_REST_Request $request
	 * @return bool
	 */
	protected function is_existing_order_request( $request ) {
		if ( ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return false;
		}

		return 1 === preg_match( '#/checkout/\d+/?$#', (string) $request->get_route() );
	}
}
