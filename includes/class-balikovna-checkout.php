<?php
/**
 * Classic (shortcode) checkout integration.
 *
 * @package Balikovna_WC
 */

namespace Balikovna_WC;

defined( 'ABSPATH' ) || exit;

class Checkout {
	const SESSION_KEY  = 'balikovna_points';
	const NONCE_ACTION = 'woocommerce_balikovna_wc';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		// The classic form fires this hook even when shipping rows appear only after address entry.
		add_action( 'woocommerce_before_checkout_form', array( $this, 'enqueue_classic_script' ) );
		add_action( 'woocommerce_review_order_after_shipping', array( $this, 'render_picker' ) );

		// Prepend service logo to shipping method label in cart/checkout.
		add_filter( 'woocommerce_cart_shipping_method_full_label', array( $this, 'add_logo_to_label' ), 10, 2 );

		// Persist selection into session via AJAX.
		add_action( 'wc_ajax_balikovna_set_point', array( $this, 'ajax_set_point' ) );
		add_action( 'wp_ajax_balikovna_set_point', array( $this, 'ajax_set_point' ) );
		add_action( 'wp_ajax_nopriv_balikovna_set_point', array( $this, 'ajax_set_point' ) );

		// Validate the final posted shipping methods after WooCommerce updates its session.
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_selection' ), 10, 2 );

		// Save to order.
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_to_order' ), 10, 2 );

		// Keep the selection for failed payment retries; successful checkout empties the cart.
		add_action( 'woocommerce_cart_emptied', array( $this, 'clear_session' ) );
	}

	public function enqueue() {
		if ( ! function_exists( 'is_checkout' ) ) {
			return;
		}
		if ( ! is_checkout() && ! is_cart() ) {
			return;
		}
		self::enqueue_style();
	}

	public static function enqueue_style() {
		wp_enqueue_style(
			'balikovna-wc',
			BALIKOVNA_WC_URL . 'assets/css/checkout.css',
			array(),
			BALIKOVNA_WC_VERSION
		);
	}

	/**
	 * Load the classic picker only for the classic checkout form.
	 */
	public function enqueue_classic_script() {
		if ( wp_script_is( 'balikovna-wc', 'enqueued' ) ) {
			return;
		}
		self::enqueue_style();
		wp_enqueue_script(
			'balikovna-wc',
			BALIKOVNA_WC_URL . 'assets/js/checkout.js',
			array( 'jquery', 'wc-checkout' ),
			BALIKOVNA_WC_VERSION,
			true
		);

		wp_localize_script(
			'balikovna-wc',
			'BalikovnaWC',
			array(
				'ajaxUrl'  => \WC_AJAX::get_endpoint( 'balikovna_set_point' ),
				'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
				'services' => self::picker_services(),
				'selected' => array_values( self::get_session_selections() ),
				'debug'    => Plugin::is_debug(),
				'i18n'     => self::picker_i18n(),
			)
		);
	}

	/**
	 * Pickup services exposed to the picker scripts.
	 *
	 * @return array<string,array>
	 */
	public static function picker_services() {
		$services = array();
		foreach ( Services::all() as $sid => $cfg ) {
			if ( ! empty( $cfg['pickup'] ) ) {
				$services[ $sid ] = array(
					'pickup'    => $cfg['pickup'],
					'widgetUrl' => Plugin::widget_url( $cfg['pickup'] ),
					'label'     => $cfg['label'],
				);
			}
		}
		return $services;
	}

	/**
	 * Picker strings shared by the classic and block checkout.
	 *
	 * @return array<string,string>
	 */
	public static function picker_i18n() {
		return array(
			'choose'    => __( 'Vybrat výdejní místo', 'balikovna-wc' ),
			'change'    => __( 'Změnit výdejní místo', 'balikovna-wc' ),
			'selected'  => __( 'Zvolené místo:', 'balikovna-wc' ),
			'required'  => __( 'Prosím zvolte výdejní místo.', 'balikovna-wc' ),
			'title'     => __( 'Výběr výdejního místa', 'balikovna-wc' ),
			'close'     => __( 'Zavřít', 'balikovna-wc' ),
			'saving'    => __( 'Ukládám výdejní místo…', 'balikovna-wc' ),
			'saveError' => __( 'Výdejní místo se nepodařilo uložit. Zkuste to prosím znovu.', 'balikovna-wc' ),
		);
	}

	/**
	 * Přidá logo služby ČP před popisek shipping metody v košíku/checkoutu (klasický).
	 *
	 * @param string                $label
	 * @param \WC_Shipping_Rate     $method
	 * @return string
	 */
	public function add_logo_to_label( $label, $method ) {
		if ( ! $method instanceof \WC_Shipping_Rate ) {
			return $label;
		}
		$service = Services::get( $method->get_method_id() );
		if ( ! $service || empty( $service['logo'] ) ) {
			return $label;
		}
		$src = BALIKOVNA_WC_URL . 'assets/img/' . $service['logo'];
		$img = sprintf(
			'<img src="%s" alt="%s" class="balikovna-method-logo" style="height:18px;width:auto;vertical-align:middle;margin-right:6px;" />',
			esc_url( $src ),
			esc_attr( $service['label'] )
		);
		return $img . $label;
	}

	public function render_picker() {
		?>
		<tr class="balikovna-row" style="display:none;">
			<th><?php esc_html_e( 'Výdejní místo', 'balikovna-wc' ); ?></th>
			<td data-title="<?php esc_attr_e( 'Výdejní místo', 'balikovna-wc' ); ?>">
				<div id="balikovna-pickers"></div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Vrátí pickup služby zvolené pro jednotlivé shipping balíky.
	 *
	 * @return array<string,array>
	 */
	public static function chosen_pickup_services() {
		return self::pickup_services_from_rates( self::chosen_shipping_rates() );
	}

	/**
	 * Return normalized package-keyed shipping rate IDs from the session.
	 *
	 * @return array<string,string>
	 */
	public static function chosen_shipping_rates() {
		$chosen = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array();
		$result = array();
		foreach ( is_array( $chosen ) ? $chosen : array() as $package_key => $rate_id ) {
			$package_key = self::normalize_package_key( $package_key );
			if ( null !== $package_key && is_string( $rate_id ) ) {
				$result[ $package_key ] = sanitize_text_field( $rate_id );
			}
		}
		return $result;
	}

	/**
	 * Convert package-keyed rate IDs to pickup service contexts.
	 *
	 * @param array $chosen Package-keyed shipping rate IDs.
	 * @return array<string,array>
	 */
	public static function pickup_services_from_rates( array $chosen ) {
		$result     = array();
		$pickup_ids = Services::pickup_ids();
		foreach ( $chosen as $package_key => $rate ) {
			$normalized_key = self::normalize_package_key( $package_key );
			if ( null === $normalized_key || ! is_string( $rate ) ) {
				continue;
			}
			// Rate ID má tvar `method_id:instance_id` — porovnávej přesně method_id,
			// ne prefix (jinak `balikovna` chybně matchne `balikovna_na_adresu`).
			$method_id = self::service_id_from_rate( $rate );
			if ( in_array( $method_id, $pickup_ids, true ) ) {
				$result[ $normalized_key ] = array(
					'packageKey' => $normalized_key,
					'rateId'     => sanitize_text_field( $rate ),
					'serviceId'  => $method_id,
				);
			}
		}
		return $result;
	}

	/**
	 * Backwards-compatible helper returning the first selected pickup service.
	 */
	public static function chosen_pickup_service() {
		$chosen = self::chosen_pickup_services();
		$first  = reset( $chosen );
		return $first ? $first['serviceId'] : null;
	}

	public function ajax_set_point() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			wp_send_json_error( array( 'message' => 'no_session' ) );
		}

		$package_key = isset( $_POST['package_key'] ) ? self::normalize_package_key( sanitize_text_field( wp_unslash( $_POST['package_key'] ) ) ) : null;
		$rate_id     = isset( $_POST['rate_id'] ) ? sanitize_text_field( wp_unslash( $_POST['rate_id'] ) ) : '';
		$chosen      = self::chosen_pickup_services();
		if ( null === $package_key || ! isset( $chosen[ $package_key ] ) || $rate_id !== $chosen[ $package_key ]['rateId'] ) {
			wp_send_json_error( array( 'message' => __( 'Zvolená doprava se změnila. Vyberte místo znovu.', 'balikovna-wc' ) ), 409 );
		}

		$point = isset( $_POST['point'] ) && is_array( $_POST['point'] ) ? map_deep( wp_unslash( $_POST['point'] ), 'sanitize_text_field' ) : array();
		if ( ! is_array( $point ) ) {
			$point = array();
		}

		$phone     = isset( $point['phone'] ) ? $point['phone'] : '';
		$validated = Points::validate( $point, $chosen[ $package_key ]['serviceId'] );
		if ( is_wp_error( $validated ) ) {
			wp_send_json_error( array( 'message' => $validated->get_error_message() ), 400 );
		}

		$selection                  = self::with_recipient_phone( $chosen[ $package_key ], $phone );
		$selection['point']         = $validated;
		$selections                 = self::get_session_selections( false );
		$selections[ $package_key ] = $selection;
		self::set_session_selections( $selections );

		wp_send_json_success( $selection );
	}

	public function validate_selection( $data, $errors ) {
		$rates      = self::rates_for_order( $data );
		$chosen     = self::pickup_services_from_rates( $rates );
		$selections = self::get_session_selections( false );
		foreach ( $chosen as $package_key => $service ) {
			if ( empty( $selections[ $package_key ]['point']['id'] ) || $service['rateId'] !== $selections[ $package_key ]['rateId'] ) {
				$errors->add( 'balikovna_point_required', __( 'Prosím zvolte výdejní místo pro každý balík.', 'balikovna-wc' ) );
				if ( ! isset( $data['shipping_method'][ $package_key ] ) || $service['rateId'] !== $data['shipping_method'][ $package_key ] ) {
					// The form still shows the replaced rate and no picker; ask WooCommerce to reload it.
					WC()->session->set( 'refresh_totals', true );
				}
				break;
			}
		}

		$service_ids = self::service_ids_from_rates( $rates );
		$email       = isset( $data['billing_email'] ) && is_scalar( $data['billing_email'] ) ? (string) $data['billing_email'] : '';
		$phone       = isset( $data['billing_phone'] ) && is_scalar( $data['billing_phone'] ) ? (string) $data['billing_phone'] : '';
		$phone       = self::recipient_phone_with_session_fallback( $phone, $service_ids );
		$phone       = Services::recipient_phone( $data['shipping_phone'] ?? '', $phone, $service_ids );
		foreach ( Services::recipient_contact_errors( $service_ids, $email, $phone ) as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	public function save_to_order( $order, $data ) {
		self::apply_session_phone_to_order( $order, self::service_ids_from_rates( self::rates_for_order( $data ) ) );
		Order::sync_order_summary( $order, false );
	}

	/**
	 * Shipping rates WooCommerce puts on the order that is being placed.
	 *
	 * It takes them from the session, not from the submitted form. A submitted rate that is
	 * missing or no longer offered has already been replaced there by the default rate, which
	 * can need a pickup point the customer was never asked for.
	 *
	 * @param mixed $data Submitted checkout data.
	 * @return array<int|string,mixed> Rate IDs keyed by package.
	 */
	private static function rates_for_order( $data ) {
		$woocommerce = WC();
		$cart        = $woocommerce->cart ?? null;
		if ( $cart && is_callable( array( $cart, 'needs_shipping' ) ) && ! $cart->needs_shipping() ) {
			return array();
		}
		// The session can still hold rates of packages the cart no longer has.
		$packages = is_callable( array( $woocommerce, 'shipping' ) ) ? $woocommerce->shipping()->get_packages() : array();
		if ( is_array( $packages ) && $packages ) {
			return array_intersect_key( self::chosen_shipping_rates(), $packages );
		}
		return isset( $data['shipping_method'] ) && is_array( $data['shipping_method'] ) ? $data['shipping_method'] : array();
	}

	public function clear_session() {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, null );
			WC()->session->set( 'balikovna_point', null );
		}
	}

	public static function get_session_point() {
		$selections = self::get_session_selections();
		$first      = reset( $selections );
		return $first && isset( $first['point'] ) ? $first['point'] : array();
	}

	public static function sanitize_point( array $point ) {
		return Points::sanitize( $point );
	}

	/**
	 * Return validated session selections, by default only those of the chosen rates.
	 *
	 * The others stay in the session. A cart request of another block can run while the customer
	 * compares shipping methods, and the picker on the page keeps showing their point.
	 *
	 * @param bool $only_chosen Whether to leave out selections for rates that are not chosen now.
	 * @return array<string,array>
	 */
	public static function get_session_selections( $only_chosen = true ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}

		$stored = WC()->session->get( self::SESSION_KEY );
		$stored = is_array( $stored ) ? $stored : array();
		$valid  = array();
		foreach ( $stored as $package_key => $selection ) {
			$normalized_key = self::normalize_package_key( $package_key );
			if ( null === $normalized_key || ! is_array( $selection ) || empty( $selection['point'] ) || ! is_array( $selection['point'] ) ) {
				continue;
			}

			$rate_id    = isset( $selection['rateId'] ) ? sanitize_text_field( (string) $selection['rateId'] ) : '';
			$service_id = self::service_id_from_rate( $rate_id );
			$point      = Points::sanitize( $selection['point'] );
			if ( ! Services::get( $service_id ) || ! Points::matches_service( $point, $service_id ) ) {
				continue;
			}

			$normalized_selection = array(
				'packageKey' => $normalized_key,
				'rateId'     => $rate_id,
				'serviceId'  => $service_id,
				'point'      => $point,
			);

			$phone = isset( $selection['phone'] ) ? Services::normalize_recipient_phone( $selection['phone'] ) : '';
			if ( Services::is_valid_recipient_phone( $phone, array( $service_id ) ) ) {
				$normalized_selection['phone'] = $phone;
			}
			$valid[ $normalized_key ] = $normalized_selection;
		}

		if ( $stored !== $valid ) {
			self::set_session_selections( $valid );
		}

		if ( $only_chosen ) {
			$chosen = self::chosen_pickup_services();
			foreach ( $valid as $package_key => $selection ) {
				if ( ! isset( $chosen[ $package_key ] ) || $chosen[ $package_key ]['rateId'] !== $selection['rateId'] ) {
					unset( $valid[ $package_key ] );
				}
			}
		}
		return $valid;
	}

	public static function get_session_selection( $package_key, $rate_id ) {
		$package_key = self::normalize_package_key( $package_key );
		$selections  = self::get_session_selections();
		if ( null === $package_key || ! isset( $selections[ $package_key ] ) || $rate_id !== $selections[ $package_key ]['rateId'] ) {
			return array();
		}
		return $selections[ $package_key ];
	}

	public static function set_session_selections( array $selections ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, $selections ? $selections : null );
			WC()->session->set( 'balikovna_point', null );
		}
	}

	public static function with_recipient_phone( array $selection, $phone ) {
		$service_ids = ! empty( $selection['serviceId'] ) ? array( (string) $selection['serviceId'] ) : array();
		$phone       = Services::normalize_recipient_phone( $phone );
		if ( Services::is_valid_recipient_phone( $phone, $service_ids ) ) {
			$selection['phone'] = $phone;
		}
		return $selection;
	}

	public static function recipient_phone_with_session_fallback( $phone, array $service_ids ) {
		if ( Services::is_valid_recipient_phone( $phone, $service_ids ) ) {
			return Services::normalize_recipient_phone( $phone );
		}

		if ( ! is_scalar( $phone ) || '' !== trim( (string) $phone ) ) {
			return $phone;
		}

		// Only points of the currently chosen rates count.
		$phones = array();
		foreach ( self::get_session_selections() as $selection ) {
			if ( $service_ids && ! in_array( $selection['serviceId'], $service_ids, true ) ) {
				continue;
			}
			if ( ! empty( $selection['phone'] ) && Services::is_valid_recipient_phone( $selection['phone'], array( $selection['serviceId'] ) ) ) {
				$normalized_phone            = Services::normalize_recipient_phone( $selection['phone'] );
				$phones[ $normalized_phone ] = true;
			}
		}

		return 1 === count( $phones ) ? (string) array_key_first( $phones ) : $phone;
	}

	public static function apply_session_phone_to_order( $order, array $service_ids ) {
		// An order shipped by another carrier is not ours to reformat.
		if ( ! $service_ids ) {
			return;
		}
		if ( ! is_object( $order ) || ! is_callable( array( $order, 'get_billing_phone' ) ) || ! is_callable( array( $order, 'set_billing_phone' ) ) ) {
			return;
		}
		$current_phone = (string) $order->get_billing_phone();
		$phone         = self::recipient_phone_with_session_fallback( $current_phone, $service_ids );
		if ( $phone !== $current_phone && Services::is_valid_recipient_phone( $phone, $service_ids ) ) {
			$order->set_billing_phone( Services::normalize_recipient_phone( $phone ) );
		}
	}

	private static function service_ids_from_rates( array $rates ) {
		$service_ids = array();
		foreach ( $rates as $rate_id ) {
			$service_id = self::service_id_from_rate( $rate_id );
			if ( Services::get( $service_id ) ) {
				$service_ids[] = $service_id;
			}
		}
		return array_values( array_unique( $service_ids ) );
	}

	public static function normalize_package_key( $package_key ) {
		if ( ! is_scalar( $package_key ) ) {
			return null;
		}
		$package_key = (string) $package_key;
		return preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $package_key ) ? $package_key : null;
	}

	public static function service_id_from_rate( $rate_id ) {
		$parts = explode( ':', is_scalar( $rate_id ) ? (string) $rate_id : '', 2 );
		return sanitize_key( $parts[0] );
	}
}
