<?php
defined( 'ABSPATH' ) || exit;

final class Nutaan_Commerce_Cart {
    private static $settings;
    private static $request;
    public static function boot( $settings, $request ) {
        self::$settings = $settings; self::$request = $request;
        add_action( 'template_redirect', array( __CLASS__, 'handoff' ), 5 );
    }
    private static function fail( $message ) { wp_die( esc_html( $message ), esc_html__( 'Refresh your bag', 'nutaan-commerce' ), array( 'response' => 409, 'back_link' => true ) ); }
    public static function handoff() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Cross-device bearer link is verified by the authenticated Nutaan redemption request below; it never mutates a cart on GET.
        if ( ! isset( $_GET['nutaan_cart'] ) || ! function_exists( 'WC' ) ) { return; }
        $ticket = sanitize_text_field( wp_unslash( $_GET['nutaan_cart'] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( ! is_string( $ticket ) || strlen( $ticket ) > 16000 || ! preg_match( '/^[A-Za-z0-9_.-]+$/D', $ticket ) ) { self::fail( __( 'Invalid bag link.', 'nutaan-commerce' ) ); }
        $saved = call_user_func( self::$settings );
        if ( empty( $saved['store'] ) || empty( $saved['token'] ) || empty( $saved['instance'] ) ) { self::fail( __( 'The store connection is unavailable. Please shop directly on the website.', 'nutaan-commerce' ) ); }
        if ( ! WC()->cart || ! WC()->session ) { wc_load_cart(); }
        if ( ! WC()->cart || ! WC()->session ) { self::fail( __( 'Your cart could not be opened. Please enable cookies and retry.', 'nutaan-commerce' ) ); }
        $result = call_user_func( self::$request, array( 'site' => trailingslashit( home_url( '/' ) ), 'instance' => $saved['instance'], 'token' => $saved['token'], 'ticket' => $ticket ) );
        if ( is_wp_error( $result ) ) { self::fail( $result->get_error_message() ); }
        self::show( $result );
    }
    public static function show( $result, $coupon = '', $recovery_id = '' ) {
        if ( ! WC()->cart || ! WC()->session ) { wc_load_cart(); }
        if ( ! WC()->cart || ! WC()->session ) { self::fail( __( 'Your cart could not be opened.', 'nutaan-commerce' ) ); }
        if ( empty( $result['items'] ) || ! is_array( $result['items'] ) || count( $result['items'] ) > 20 || empty( $result['reference'] ) || ! preg_match( '/^[a-f0-9]{32}$/D', $result['reference'] ) ) { self::fail( __( 'The bag could not be verified.', 'nutaan-commerce' ) ); }
        $used = (array) WC()->session->get( 'nutaan_cart_used', array() );
        if ( isset( $used[ $result['reference'] ] ) ) { wp_safe_redirect( wc_get_cart_url() ); exit; }
        $items = array();
        foreach ( $result['items'] as $line ) {
            $id = isset( $line['productId'] ) ? absint( $line['productId'] ) : 0;
            $variation = isset( $line['variationId'] ) ? absint( $line['variationId'] ) : 0;
            $quantity = isset( $line['quantity'] ) ? absint( $line['quantity'] ) : 0;
            $parent = wc_get_product( $id ); $product = $variation ? wc_get_product( $variation ) : $parent;
            if ( ! $parent || ! $product || 'publish' !== $parent->get_status() || 'hidden' === $parent->get_catalog_visibility() || $quantity < 1 || $quantity > 10 || ! $product->is_purchasable() || ! $product->is_in_stock() || ! $product->has_enough_stock( $quantity ) || ( $variation ? ! $product->is_type( 'variation' ) || $product->get_parent_id() !== $id : ! $product->is_type( 'simple' ) ) || ( $product->is_sold_individually() && $quantity > 1 ) ) {
                self::fail( __( 'An item or quantity is no longer available. Return to the assistant to refresh your bag.', 'nutaan-commerce' ) );
            }
            $items[] = array( 'product' => $product, 'id' => $id, 'variation' => $variation, 'quantity' => $quantity );
        }
        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
            if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'nutaan_cart_confirm' ) ) { self::fail( __( 'Refresh this page to confirm your bag.', 'nutaan-commerce' ) ); }
            // Second check: a random token bound to this shopper's WooCommerce session.
            $nonce = isset( $_POST['nutaan_cart_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['nutaan_cart_confirm'] ) ) : '';
            $expected = WC()->session->get( 'nutaan_cart_nonce', '' );
            if ( ! is_string( $nonce ) || ! $expected || ! hash_equals( $expected, $nonce ) ) { self::fail( __( 'Refresh this page to confirm your bag.', 'nutaan-commerce' ) ); }
            $before = array(); foreach ( WC()->cart->get_cart() as $key => $row ) { $before[ $key ] = $row['quantity']; }
            try {
                foreach ( $items as $item ) {
                    $attributes = $item['variation'] ? $item['product']->get_variation_attributes() : array();
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This is WooCommerce's existing cart validation hook, not a new plugin hook.
                    $valid = apply_filters( 'woocommerce_add_to_cart_validation', true, $item['id'], $item['quantity'], $item['variation'], $attributes );
                    if ( ! $valid || ! WC()->cart->add_to_cart( $item['id'], $item['quantity'], $item['variation'], $attributes ) ) { throw new Exception( 'Cart validation failed.' ); }
                }
            } catch ( Throwable $error ) {
                foreach ( WC()->cart->get_cart() as $key => $row ) {
                    if ( isset( $before[ $key ] ) ) { WC()->cart->set_quantity( $key, $before[ $key ], false ); }
                    else { WC()->cart->remove_cart_item( $key ); }
                }
                WC()->cart->calculate_totals();
                self::fail( __( 'Your bag could not be added. Existing cart items were preserved. Please refresh and retry.', 'nutaan-commerce' ) );
            }
            $used = array_filter( $used, function( $time ) { return is_numeric( $time ) && $time > time() - 600; } );
            if ( $coupon ) { try { WC()->cart->apply_coupon( $coupon ); } catch ( Throwable $error ) { wc_add_notice( __( 'The offer could not be applied. Check your cart before checkout.', 'nutaan-commerce' ), 'notice' ); } }
            if ( $recovery_id ) { WC()->session->set( 'nutaan_recovery_id', $recovery_id ); }
            $used[ $result['reference'] ] = time(); WC()->session->set( 'nutaan_cart_used', array_slice( $used, -30, null, true ) );
            WC()->session->__unset( 'nutaan_cart_nonce' );
            wp_safe_redirect( wc_get_cart_url() ); exit;
        }
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) { self::fail( __( 'Open the bag link in your browser.', 'nutaan-commerce' ) ); }
        WC()->session->set_customer_session_cookie( true );
        $nonce = bin2hex( random_bytes( 24 ) ); WC()->session->set( 'nutaan_cart_nonce', $nonce );
        nocache_headers(); status_header( 200 ); get_header();
        echo '<main class="woocommerce" style="max-width:760px;margin:40px auto;padding:24px"><h1>' . esc_html__( 'Review your bag', 'nutaan-commerce' ) . '</h1><p>' . esc_html__( 'WooCommerce checks current prices and stock. Existing cart items will stay in your cart.', 'nutaan-commerce' ) . '</p><ul>';
        foreach ( $items as $item ) { echo '<li>' . esc_html( $item['product']->get_name() ) . ' × ' . esc_html( $item['quantity'] ) . ' — ' . wp_kses_post( wc_price( $item['product']->get_price() ) ) . '</li>'; }
        echo '</ul><form method="post"><input type="hidden" name="nutaan_cart_confirm" value="' . esc_attr( $nonce ) . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'nutaan_cart_confirm' ) ) . '"><button type="submit" class="button alt">' . esc_html__( 'Add items and open cart', 'nutaan-commerce' ) . '</button></form><p>' . esc_html__( 'No payment is taken on this page.', 'nutaan-commerce' ) . '</p></main>';
        get_footer(); exit;
    }
}
