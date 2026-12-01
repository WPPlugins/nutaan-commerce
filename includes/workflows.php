<?php
defined( 'ABSPATH' ) || exit;

final class Nutaan_Commerce_Workflows {
    private static $settings;
    public static function boot( $settings ) {
        self::$settings = $settings;
        add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
        add_action( 'woocommerce_init', array( __CLASS__, 'block_field' ) );
        add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'classic_field' ) );
        add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'classic_order' ), 20, 2 );
        add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'block_order' ), 20, 2 );
    }
    public static function permitted() { return current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_shop_orders' ); }
    public static function routes() {
        // Woo's existing HTTPS REST authentication and read permissions apply in this namespace.
        register_rest_route( 'wc/v3', '/nutaan-orders/(?P<id>\d+)', array( 'methods' => 'GET', 'permission_callback' => array( __CLASS__, 'permitted' ), 'callback' => array( __CLASS__, 'order_data' ) ) );
    }
    public static function order_data( $request ) {
        $order = wc_get_order( absint( $request['id'] ) );
        if ( ! $order || ! is_a( $order, 'WC_Order' ) ) { return new WP_Error( 'not_found', 'Order not found.', array( 'status' => 404 ) ); }
        $lines = array(); foreach ( $order->get_items() as $id => $line ) { $lines[] = array( 'id' => $id, 'quantity' => $line->get_quantity(), 'refunded' => abs( $order->get_qty_refunded_for_item( $id ) ) ); }
        $gateways = WC()->payment_gateways()->payment_gateways(); $gateway = isset( $gateways[ $order->get_payment_method() ] ) ? $gateways[ $order->get_payment_method() ] : null;
        return array( 'id' => $order->get_id(), 'version' => WC_VERSION, 'canPreview' => version_compare( WC_VERSION, '11.1', '>=' ), 'canRefund' => $gateway && $gateway->supports( 'refunds' ), 'lines' => $lines );
    }
    private static function enabled() { $saved = call_user_func( self::$settings ); return ! empty( $saved['store'] ) && ! empty( $saved['cod_consent_enabled'] ); }
    private static function label() { return __( 'I agree to email, phone or WhatsApp contact to verify this cash-on-delivery order.', 'nutaan-commerce' ); }
    public static function block_field() {
        if ( ! self::enabled() || ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) { return; }
        woocommerce_register_additional_checkout_field( array( 'id' => 'nutaan-commerce/cod-contact', 'label' => self::label(), 'location' => 'order', 'type' => 'checkbox', 'required' => false ) );
    }
    public static function classic_field( $checkout ) {
        if ( self::enabled() ) { woocommerce_form_field( 'nutaan_cod_contact', array( 'type' => 'checkbox', 'label' => self::label(), 'required' => false ), false ); }
    }
    public static function classic_order( $order, $data ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce validates its checkout nonce before invoking woocommerce_checkout_create_order.
        if ( self::enabled() ) { $order->update_meta_data( '_nutaan_cod_contact', isset( $_POST['nutaan_cod_contact'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['nutaan_cod_contact'] ) ) ); }
        if ( WC()->session && WC()->session->get( 'nutaan_recovery_id' ) ) { $order->update_meta_data( '_nutaan_recovery', WC()->session->get( 'nutaan_recovery_id' ) ); }
    }
    public static function block_order( $order, $request ) {
        if ( self::enabled() ) { $fields = (array) $request->get_param( 'additional_fields' ); $order->update_meta_data( '_nutaan_cod_contact', isset( $fields['nutaan-commerce/cod-contact'] ) && true === $fields['nutaan-commerce/cod-contact'] ); }
        if ( WC()->session && WC()->session->get( 'nutaan_recovery_id' ) ) { $order->update_meta_data( '_nutaan_recovery', WC()->session->get( 'nutaan_recovery_id' ) ); }
    }
}
