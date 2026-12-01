<?php
defined( 'ABSPATH' ) || exit;

final class Nutaan_Commerce_Recovery {
    private static $settings;
    private static $request;
    private static $shown = false;
    public static function boot( $settings, $request ) {
        self::$settings = $settings; self::$request = $request;
        add_action( 'woocommerce_after_checkout_form', array( __CLASS__, 'panel' ) );
        add_filter( 'render_block', array( __CLASS__, 'block_panel' ), 20, 2 );
        add_action( 'wp_ajax_nutaan_save_checkout', array( __CLASS__, 'capture' ) );
        add_action( 'wp_ajax_nopriv_nutaan_save_checkout', array( __CLASS__, 'capture' ) );
        add_action( 'woocommerce_cart_updated', array( __CLASS__, 'cart_changed' ) );
        add_action( 'nutaan_recovery_retry', array( __CLASS__, 'retry' ) );
        add_action( 'template_redirect', array( __CLASS__, 'links' ), 4 );
        add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
    }
    private static function enabled() { $s = call_user_func( self::$settings ); return ! empty( $s['store'] ) && ! empty( $s['token'] ) && ! empty( $s['recovery_enabled'] ); }
    private static function load( $id ) { $hash = get_transient( 'nutaan_ri_' . $id ); return $hash ? get_transient( 'nutaan_rc_' . $hash ) : false; }
    private static function save( $data ) {
        $ttl = max( 1, $data['expires'] - time() ); set_transient( 'nutaan_ri_' . $data['cartId'], $data['hash'], $ttl ); set_transient( 'nutaan_rc_' . $data['hash'], $data, $ttl );
    }
    private static function notify( $data ) {
        $saved = call_user_func( self::$settings );
        if ( empty( $saved['token'] ) ) { return false; }
        $body = array_merge( $data, array( 'site' => trailingslashit( home_url( '/' ) ), 'instance' => $saved['instance'], 'token' => $saved['token'] ) );
        unset( $body['hash'], $body['rows'], $body['expires'], $body['cartHash'], $body['retryAttempts'] );
        $result = call_user_func( self::$request, $body );
        if ( is_wp_error( $result ) ) {
            $data['retryAttempts'] = isset( $data['retryAttempts'] ) ? $data['retryAttempts'] + 1 : 1; self::save( $data );
            if ( $data['retryAttempts'] < 10 && ! wp_next_scheduled( 'nutaan_recovery_retry', array( $data['cartId'] ) ) ) { wp_schedule_single_event( time() + min( 3600, 60 * pow( 2, $data['retryAttempts'] ) ), 'nutaan_recovery_retry', array( $data['cartId'] ) ); }
            return false;
        }
        return true;
    }
    public static function retry( $id ) { $data = self::load( $id ); if ( $data && $data['expires'] > time() ) { self::notify( $data ); } }
    public static function block_panel( $html, $block ) {
        if ( 'woocommerce/checkout' !== $block['blockName'] || is_admin() ) { return $html; }
        ob_start(); self::panel(); return $html . ob_get_clean();
    }
    public static function panel() {
        if ( self::$shown || ! self::enabled() || ! function_exists( 'WC' ) || ! WC()->session ) { return; } self::$shown = true;
        WC()->session->set_customer_session_cookie( true );
        $nonce = WC()->session->get( 'nutaan_capture_nonce' ); if ( ! $nonce ) { $nonce = bin2hex( random_bytes( 24 ) ); WC()->session->set( 'nutaan_capture_nonce', $nonce ); }
        wp_enqueue_script( 'nutaan-commerce-recovery', plugins_url( '../assets/recovery.js', __FILE__ ), array(), '0.3.0', true );
        echo '<section class="woocommerce nutaan-recovery-panel" style="margin:28px 0;padding:24px;border:1px solid #ded8e8;border-radius:12px"><h3>' . esc_html__( 'Save this checkout for later', 'nutaan-commerce' ) . '</h3><p>' . esc_html__( 'Choose how this store may remind you. Saving is optional; it does not place an order.', 'nutaan-commerce' ) . '</p><form data-nutaan-recovery action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" method="post"><input type="hidden" name="action" value="nutaan_save_checkout"><input type="hidden" name="nonce" value="' . esc_attr( $nonce ) . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'nutaan_save_checkout' ) ) . '">';
        foreach ( array( 'name' => __( 'Name (optional)', 'nutaan-commerce' ), 'email' => __( 'Email', 'nutaan-commerce' ), 'phone' => __( 'Phone with country code (for calls/WhatsApp)', 'nutaan-commerce' ) ) as $field => $label ) {
            echo '<p><label>' . esc_html( $label ) . '<br><input style="max-width:100%;width:360px" name="' . esc_attr( $field ) . '" type="' . ( 'email' === $field ? 'email' : ( 'phone' === $field ? 'tel' : 'text' ) ) . '" maxlength="' . ( 'phone' === $field ? '16' : '254' ) . '" ' . ( 'email' === $field ? 'required' : '' ) . '></label></p>';
        }
        foreach ( array( 'emailConsent' => __( 'Email me about this saved checkout.', 'nutaan-commerce' ), 'whatsappConsent' => __( 'Send me WhatsApp reminders about this saved checkout.', 'nutaan-commerce' ), 'voiceConsent' => __( 'Call me about this saved checkout using an AI voice assistant.', 'nutaan-commerce' ) ) as $field => $label ) { echo '<p><label><input type="checkbox" name="' . esc_attr( $field ) . '" value="yes"> ' . esc_html( $label ) . '</label></p>'; }
        echo '<p><a href="https://nutaan.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'How Nutaan handles saved-checkout data', 'nutaan-commerce' ) . '</a></p><button type="submit" class="button">' . esc_html__( 'Save this checkout', 'nutaan-commerce' ) . '</button> <button type="button" class="button" data-nutaan-recovery-stop>' . esc_html__( 'Stop reminders for this checkout', 'nutaan-commerce' ) . '</button><p role="status" data-nutaan-recovery-status></p></form></section>';
    }
    private static function snapshot() {
        $rows = array(); $items = array();
        foreach ( WC()->cart->get_cart() as $line ) { $rows[] = array( 'productId' => (int) $line['product_id'], 'variationId' => (int) $line['variation_id'], 'quantity' => (int) $line['quantity'] ); $items[] = array( 'title' => $line['data']->get_name(), 'quantity' => (int) $line['quantity'] ); }
        return array( 'rows' => $rows, 'items' => $items, 'total' => (float) WC()->cart->get_total( 'edit' ) );
    }
    public static function capture() {
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || ! self::enabled() ) { wp_send_json_error( array( 'message' => 'Checkout saving is unavailable.' ), 403 ); }
        if ( ! WC()->cart || ! WC()->session ) { wc_load_cart(); }
        if ( ! check_ajax_referer( 'nutaan_save_checkout', '_wpnonce', false ) ) { wp_send_json_error( array( 'message' => 'Refresh checkout before saving.' ), 403 ); }
        // Second check: a random token bound to this shopper's WooCommerce session.
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : ''; $expected = WC()->session->get( 'nutaan_capture_nonce', '' );
        if ( ! is_string( $nonce ) || ! $expected || ! hash_equals( $expected, $nonce ) ) { wp_send_json_error( array( 'message' => 'Refresh checkout before saving.' ), 403 ); }
        if ( isset( $_POST['stop'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['stop'] ) ) ) {
            $id = WC()->session->get( 'nutaan_recovery_id' ); $data = $id ? self::load( $id ) : false;
            if ( $data ) { $data['event'] = 'optout'; self::save( $data ); self::notify( $data ); }
            wp_send_json_success( array( 'message' => 'Reminders for this checkout are stopped.' ) );
        }
        if ( (int) WC()->session->get( 'nutaan_capture_at', 0 ) > time() - 10 ) { wp_send_json_error( array( 'message' => 'Please wait a few seconds before saving again.' ), 429 ); }
        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; $phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
        $consents = array(); foreach ( array( 'emailConsent', 'voiceConsent', 'whatsappConsent' ) as $channel ) { $consents[ $channel ] = isset( $_POST[ $channel ] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST[ $channel ] ) ); }
        if ( ! is_email( $email ) || ! in_array( true, $consents, true ) || ( $phone && ! preg_match( '/^\+[1-9]\d{7,14}$/D', $phone ) ) || ( ( $consents['voiceConsent'] || $consents['whatsappConsent'] ) && ! $phone ) ) { wp_send_json_error( array( 'message' => 'Enter a valid destination and choose at least one reminder channel.' ), 400 ); }
        $snapshot = self::snapshot(); if ( ! $snapshot['rows'] || count( $snapshot['rows'] ) > 20 ) { wp_send_json_error( array( 'message' => 'Save a checkout with one to twenty items.' ), 400 ); }
        $id = WC()->session->get( 'nutaan_recovery_id' ); $old = $id ? self::load( $id ) : false;
        if ( $old && in_array( $old['event'], array( 'optout', 'ordered', 'empty' ), true ) ) { wp_send_json_error( array( 'message' => 'This saved checkout is closed. Start a new cart to save a new checkout.' ), 409 ); }
        $id = $old ? $id : bin2hex( random_bytes( 16 ) ); $token = WC()->session->get( 'nutaan_recovery_token' ); if ( ! $old || ! $token ) { $token = bin2hex( random_bytes( 32 ) ); }
        $data = array_merge( $snapshot, $consents, array( 'cartId' => $id, 'event' => 'capture', 'version' => $old ? $old['version'] + 1 : 1, 'hash' => hash( 'sha256', $token ), 'name' => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '', 'email' => $email, 'phone' => $phone,
            'capturedAt' => $old ? $old['capturedAt'] : gmdate( 'c' ), 'sourceAt' => gmdate( 'c' ), 'currency' => get_woocommerce_currency(), 'expires' => $old ? $old['expires'] : time() + 7 * DAY_IN_SECONDS, 'link' => add_query_arg( 'nutaan_recover', $token, trailingslashit( home_url( '/' ) ) ) ) );
        $data['cartHash'] = hash( 'sha256', wp_json_encode( $snapshot ) );
        self::save( $data ); WC()->session->set( 'nutaan_recovery_id', $id ); WC()->session->set( 'nutaan_recovery_token', $token ); WC()->session->set( 'nutaan_capture_at', time() );
        $synced = self::notify( $data ); wp_send_json_success( array( 'message' => $synced ? 'Checkout saved. You can stop reminders using the link in any reminder.' : 'Checkout saved locally. Connection sync is pending; no reminders can start until it is verified.' ) );
    }
    public static function cart_changed() {
        if ( ! self::enabled() || ! WC()->session || ! WC()->cart ) { return; }
        $id = WC()->session->get( 'nutaan_recovery_id' ); $data = $id ? self::load( $id ) : false;
        if ( ! $data || 'capture' !== $data['event'] ) { return; }
        $snapshot = self::snapshot(); $hash = hash( 'sha256', wp_json_encode( $snapshot ) ); if ( $hash === $data['cartHash'] ) { return; }
        $data = array_merge( $data, $snapshot ); $data['cartHash'] = $hash; $data['version']++; $data['sourceAt'] = gmdate( 'c' ); if ( ! $snapshot['rows'] ) { $data['event'] = 'empty'; }
        self::save( $data ); if ( ! wp_next_scheduled( 'nutaan_recovery_retry', array( $id ) ) ) { wp_schedule_single_event( time() + 1, 'nutaan_recovery_retry', array( $id ) ); }
    }
    private static function ordered( $data ) {
        $orders = wc_get_orders( array( 'billing_email' => $data['email'], 'date_created' => '>=' . strtotime( $data['capturedAt'] ), 'status' => array( 'pending', 'on-hold', 'processing', 'completed', 'refunded' ), 'limit' => 1 ) );
        return ! empty( $orders );
    }
    public static function routes() { register_rest_route( 'wc/v3', '/nutaan-recovery/(?P<id>[a-f0-9]{32})', array( 'methods' => 'GET', 'permission_callback' => array( 'Nutaan_Commerce_Workflows', 'permitted' ), 'callback' => array( __CLASS__, 'status' ) ) ); }
    public static function status( $request ) {
        $data = self::load( $request['id'] ); if ( ! $data ) { return array( 'active' => false ); }
        $reason = ! self::enabled() ? 'disabled' : ( $data['expires'] <= time() ? 'expired' : ( self::ordered( $data ) ? 'ordered' : ( 'capture' !== $data['event'] ? $data['event'] : '' ) ) );
        return array( 'active' => '' === $reason, 'reason' => $reason, 'version' => $data['version'], 'destinationHash' => hash( 'sha256', $data['email'] . '|' . $data['phone'] ), 'consents' => array( 'email' => $data['emailConsent'], 'voice' => $data['voiceConsent'], 'whatsapp' => $data['whatsappConsent'] ) );
    }
    public static function links() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- These are expiring 256-bit bearer links used across devices. The stored SHA-256 token and expiry are verified below; cart writes also require session-bound confirmation.
        $stop = isset( $_GET['nutaan_recovery_stop'] ); $raw = $stop ? sanitize_text_field( wp_unslash( $_GET['nutaan_recovery_stop'] ) ) : ( isset( $_GET['nutaan_recover'] ) ? sanitize_text_field( wp_unslash( $_GET['nutaan_recover'] ) ) : null );
        if ( null === $raw ) { return; }
        $token = is_string( $raw ) ? $raw : ''; $data = preg_match( '/^[a-f0-9]{64}$/D', $token ) ? get_transient( 'nutaan_rc_' . hash( 'sha256', $token ) ) : false;
        nocache_headers();
        if ( ! $data || $data['expires'] < time() ) { wp_die( esc_html__( 'This saved-checkout link has expired. Please shop directly on the website.', 'nutaan-commerce' ), '', array( 'response' => 410 ) ); }
        if ( $stop ) { $data['event'] = 'optout'; self::save( $data ); self::notify( $data ); wp_die( esc_html__( 'Reminders for this checkout have been stopped.', 'nutaan-commerce' ), '', array( 'response' => 200 ) ); }
        if ( ! self::enabled() || self::ordered( $data ) || 'empty' === $data['event'] ) { wp_die( esc_html__( 'This checkout is no longer waiting. Please check your orders or shop directly.', 'nutaan-commerce' ), '', array( 'response' => 409 ) ); }
        if ( ! WC()->cart || ! WC()->session ) { wc_load_cart(); }
        $coupon = isset( $_GET['nutaan_offer'] ) && is_string( $_GET['nutaan_offer'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_GET['nutaan_offer'] ) ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        Nutaan_Commerce_Cart::show( array( 'items' => $data['rows'], 'reference' => substr( hash( 'sha256', $data['cartId'] . ':' . $data['version'] . ':' . $coupon ), 0, 32 ) ), $coupon, $data['cartId'] );
    }
}
