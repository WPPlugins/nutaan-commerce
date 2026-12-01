<?php
/**
 * Plugin Name: Nutaan-Commerce
 * Description: Connect your Nutaan Commerce account to your WooCommerce store.
 * Version: 0.4.0
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Tecosys AI Pvt Ltd
 * Author URI: https://nutaan.com/
 * License: GPL-2.0-or-later
 * Text Domain: nutaan-commerce
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/workflows.php';
require_once __DIR__ . '/includes/recovery.php';
add_action( 'before_woocommerce_init', function() {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

final class Nutaan_Commerce_Connector {
    const OPTION = 'nutaan_commerce_connection';
    const PAGE = 'nutaan-commerce';

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
        foreach ( array( 'connect', 'check', 'disconnect', 'widget', 'recovery', 'cod_consent' ) as $action ) {
            add_action( 'admin_post_nutaan_commerce_' . $action, array( __CLASS__, $action ) );
        }
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'storefront' ) );
        add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
        Nutaan_Commerce_Cart::boot( function() { return self::settings(); }, function( $payload ) { return self::request( 'cart', $payload ); } );
        Nutaan_Commerce_Workflows::boot( function() { return self::settings(); } );
        Nutaan_Commerce_Recovery::boot( function() { return self::settings(); }, function( $payload ) { return self::request( 'recovery', $payload ); } );
    }
    private static function allowed() {
        return current_user_can( 'manage_woocommerce' ) && current_user_can( 'manage_options' );
    }
    private static function authorize( $action ) {
        if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
            wp_die( esc_html__( 'Use the connection form to continue.', 'nutaan-commerce' ), '', array( 'response' => 405 ) );
        }
        if ( ! self::allowed() || ! class_exists( 'WooCommerce' ) ) {
            wp_die( esc_html__( 'WooCommerce administrator access is required.', 'nutaan-commerce' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'nutaan_commerce_' . $action );
    }
    private static function service() {
        return 'https://nutaan.com';
    }
    private static function settings() {
        $value = get_option( self::OPTION, array() );
        return is_array( $value ) ? $value : array();
    }
    private static function save( $value ) { update_option( self::OPTION, $value, false ); }
    private static function site() { return trailingslashit( home_url( '/' ) ); }
    private static function back( $message, $kind = 'success' ) {
        set_transient( 'nutaan_commerce_notice_' . get_current_user_id(), array( 'text' => $message, 'kind' => $kind ), 60 );
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
        exit;
    }
    private static function request( $action, $payload ) {
        $response = wp_remote_post( self::service() . '/api/commerce/woocommerce/plugin/' . $action, array(
            'timeout' => 20, 'redirection' => 0,
            'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body' => wp_json_encode( $payload ),
        ) );
        if ( is_wp_error( $response ) ) { return new WP_Error( 'unavailable', __( 'Nutaan could not be reached. Existing settings are unchanged; retry shortly.', 'nutaan-commerce' ) ); }
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        $code = wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
            return new WP_Error( 'refused', isset( $body['error'] ) && is_string( $body['error'] ) ? $body['error'] : __( 'Connection could not be verified.', 'nutaan-commerce' ) );
        }
        return $body;
    }
    public static function menu() {
        add_submenu_page( 'woocommerce', __( 'Nutaan-Commerce', 'nutaan-commerce' ), __( 'Nutaan-Commerce', 'nutaan-commerce' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'page' ) );
    }
    public static function styles( $hook ) {
        if ( 'woocommerce_page_nutaan-commerce' === $hook ) { wp_enqueue_style( 'nutaan-commerce-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), '0.4.0-branding' ); }
    }
    public static function storefront() {
        $saved = self::settings();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence only suppresses the launcher on the public bag review page; no query value is consumed or state modified.
        if ( is_admin() || is_feed() || isset( $_GET['nutaan_cart'] ) || empty( $saved['store'] ) || empty( $saved['token'] ) || empty( $saved['widget_enabled'] ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) { return; }
        wp_enqueue_script( 'nutaan-commerce-widget', plugins_url( 'assets/widget.js', __FILE__ ), array(), '0.2.0', array( 'strategy' => 'defer', 'in_footer' => true ) );
    }
    public static function script_tag( $tag, $handle ) {
        if ( 'nutaan-commerce-widget' !== $handle ) { return $tag; }
        $saved = self::settings();
        return str_replace( '<script ', '<script data-store="' . esc_attr( $saved['store'] ) . '" data-instance="' . esc_attr( $saved['instance'] ) . '" data-site="' . esc_attr( self::site() ) . '" ', $tag );
    }
    public static function widget() {
        self::authorize( 'widget' );
        $saved = self::settings();
        if ( empty( $saved['store'] ) ) { self::back( __( 'Verify your connection first.', 'nutaan-commerce' ), 'error' ); }
        $saved['widget_enabled'] = empty( $saved['widget_enabled'] ); self::save( $saved );
        self::back( $saved['widget_enabled'] ? __( 'Storefront assistant enabled.', 'nutaan-commerce' ) : __( 'Storefront assistant paused.', 'nutaan-commerce' ) );
    }
    private static function toggle_workflow( $action, $field ) {
        self::authorize( $action ); $saved = self::settings();
        if ( empty( $saved['store'] ) ) { self::back( __( 'Verify your connection first.', 'nutaan-commerce' ), 'error' ); }
        $saved[ $field ] = empty( $saved[ $field ] ); self::save( $saved );
        self::back( __( 'Checkout consent setting saved. Configure contact channels separately in Nutaan; this does not start calls or messages.', 'nutaan-commerce' ) );
    }
    public static function recovery() { self::toggle_workflow( 'recovery', 'recovery_enabled' ); }
    public static function cod_consent() { self::toggle_workflow( 'cod_consent', 'cod_consent_enabled' ); }
    public static function connect() {
        self::authorize( 'connect' );
        if ( 'https' !== wp_parse_url( self::site(), PHP_URL_SCHEME ) && 'local' !== wp_get_environment_type() ) { self::back( __( 'Use an HTTPS store before connecting.', 'nutaan-commerce' ), 'error' ); }
        if ( '/' !== wp_parse_url( self::site(), PHP_URL_PATH ) ) { self::back( __( 'Subdirectory stores need additional setup. Contact Nutaan before connecting.', 'nutaan-commerce' ), 'error' ); }
        $saved = self::settings();
        if ( empty( $saved['instance'] ) ) { $saved['instance'] = wp_generate_uuid4(); }
        $saved['challenge'] = bin2hex( random_bytes( 32 ) );
        $saved['expires'] = time() + 10 * MINUTE_IN_SECONDS;
        self::save( $saved );
        $url = add_query_arg( array( 'site' => self::site(), 'instance' => $saved['instance'], 'challenge' => $saved['challenge'] ), self::service() . '/commerce/woocommerce' );
        add_filter( 'allowed_redirect_hosts', function( $hosts ) { $hosts[] = wp_parse_url( self::service(), PHP_URL_HOST ); return $hosts; } );
        wp_safe_redirect( $url );
        exit;
    }
    public static function check() {
        self::authorize( 'check' );
        $saved = self::settings();
        if ( empty( $saved['instance'] ) ) { self::back( __( 'Choose Connect to Nutaan first.', 'nutaan-commerce' ), 'error' ); }
        $payload = array( 'site' => self::site(), 'instance' => $saved['instance'] );
        if ( ! empty( $saved['challenge'] ) && ! empty( $saved['expires'] ) && $saved['expires'] > time() ) { $payload['challenge'] = $saved['challenge']; }
        elseif ( ! empty( $saved['token'] ) ) { $payload['token'] = $saved['token']; }
        else { self::back( __( 'Approval expired. Choose Connect to Nutaan again.', 'nutaan-commerce' ), 'error' ); }
        $result = self::request( 'status', $payload );
        if ( is_wp_error( $result ) ) { self::back( $result->get_error_message(), 'error' ); }
        if ( ! isset( $result['status'] ) || 'ready' !== $result['status'] ) { self::back( ! empty( $result['notice'] ) ? $result['notice'] : __( 'Finish approval on Nutaan and WooCommerce, then check again.', 'nutaan-commerce' ), 'warning' ); }
        if ( empty( $result['store'] ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{1,48}$/D', $result['store'] ) || ( empty( $saved['token'] ) && empty( $result['token'] ) ) || ( ! empty( $result['token'] ) && ! preg_match( '/^[a-f0-9]{64}$/D', $result['token'] ) ) ) { self::back( __( 'Incomplete connection response. No new credentials were saved.', 'nutaan-commerce' ), 'error' ); }
        $saved['store'] = $result['store'];
        $saved['name'] = sanitize_text_field( isset( $result['name'] ) ? $result['name'] : $result['store'] );
        $saved['key_id'] = isset( $result['keyId'] ) ? absint( $result['keyId'] ) : 0;
        if ( ! empty( $result['token'] ) ) { $saved['token'] = $result['token']; }
        $saved['checked_at'] = time();
        if ( ! isset( $saved['widget_enabled'] ) ) { $saved['widget_enabled'] = true; }
        unset( $saved['challenge'], $saved['expires'] );
        self::save( $saved );
        self::back( ! empty( $result['notice'] ) ? $result['notice'] : __( 'Connection verified. Catalogue and orders sync in the background.', 'nutaan-commerce' ) );
    }
    public static function disconnect() {
        self::authorize( 'disconnect' );
        $saved = self::settings();
        if ( empty( $saved['token'] ) || empty( $saved['instance'] ) ) { delete_option( self::OPTION ); self::back( __( 'Pending local connection removed.', 'nutaan-commerce' ) ); }
        $result = self::request( 'disconnect', array( 'site' => self::site(), 'instance' => $saved['instance'], 'token' => $saved['token'] ) );
        if ( is_wp_error( $result ) || empty( $result['disconnected'] ) ) { self::back( __( 'Disconnect was not confirmed. Retry or revoke the Nutaan key in WooCommerce > Settings > Advanced > REST API.', 'nutaan-commerce' ), 'error' ); }
        $id = ! empty( $saved['key_id'] ) ? absint( $saved['key_id'] ) : 0;
        if ( $id && isset( $result['keyId'] ) && $id === absint( $result['keyId'] ) ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Woo has no API-key revocation CRUD API; read the exact saved key ID uncached immediately before scoped revocation.
            $description = $wpdb->get_var( $wpdb->prepare( "SELECT description FROM {$wpdb->prefix}woocommerce_api_keys WHERE key_id = %d", $id ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete only the matching Nutaan key after remote revocation and fresh description verification; cached credentials are unsafe here.
            if ( is_string( $description ) && 0 === strpos( $description, 'Nutaan Commerce' ) ) { $wpdb->delete( $wpdb->prefix . 'woocommerce_api_keys', array( 'key_id' => $id ), array( '%d' ) ); }
        }
        delete_option( self::OPTION );
        self::back( empty( $result['hooksRemoved'] ) ? __( 'Disconnected. Review remaining Nutaan webhooks in WooCommerce settings.', 'nutaan-commerce' ) : __( 'Disconnected. Orders and billing were not changed.', 'nutaan-commerce' ) );
    }
    private static function button( $action, $label, $primary = false ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nutaan_commerce_' . esc_attr( $action ) . '">';
        wp_nonce_field( 'nutaan_commerce_' . $action );
        submit_button( $label, $primary ? 'primary' : 'secondary', 'submit', false );
        echo '</form>';
    }
    public static function page() {
        if ( ! self::allowed() ) { wp_die( esc_html__( 'Administrator access is required.', 'nutaan-commerce' ) ); }
        $saved = self::settings();
        $notice = get_transient( 'nutaan_commerce_notice_' . get_current_user_id() );
        delete_transient( 'nutaan_commerce_notice_' . get_current_user_id() );
        echo '<div class="wrap nutaan-connector"><div class="nutaan-connector-card"><div class="nutaan-connector-brand"><img class="nutaan-connector-logo" src="' . esc_url( plugins_url( 'assets/nutaan-logo.jpg', __FILE__ ) ) . '" alt="" width="56" height="56"><p class="nutaan-connector-kicker">Nutaan-Commerce</p></div><h1>' . esc_html__( 'Your store, connected.', 'nutaan-commerce' ) . '</h1><p>' . esc_html__( 'Connect your existing WooCommerce workspace. No API keys to copy.', 'nutaan-commerce' ) . '</p>';
        if ( is_array( $notice ) ) { echo '<div role="status" class="notice notice-' . esc_attr( in_array( $notice['kind'], array( 'success', 'error', 'warning' ), true ) ? $notice['kind'] : 'info' ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>'; }
        if ( ! class_exists( 'WooCommerce' ) ) { echo '<p role="alert">' . esc_html__( 'Install and activate WooCommerce first.', 'nutaan-commerce' ) . '</p></div></div>'; return; }
        echo '<p><strong>' . esc_html( self::site() ) . '</strong></p>';
        if ( ! empty( $saved['store'] ) ) {
            echo '<p class="nutaan-connector-status">' . esc_html__( 'Connection approved', 'nutaan-commerce' ) . ' · ' . esc_html( $saved['name'] ?? $saved['store'] ) . '</p><p>' . esc_html__( 'Open Integrations for sync progress. The storefront assistant loads automatically when enabled.', 'nutaan-commerce' ) . '</p><a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( self::service() . '/commerce/' . rawurlencode( $saved['store'] ) . '?woocommerce=account' ) . '">' . esc_html__( 'Open dashboard', 'nutaan-commerce' ) . '</a>';
        } else { echo '<ol><li>' . esc_html__( 'Sign in to the Nutaan account that owns this store workspace.', 'nutaan-commerce' ) . '</li><li>' . esc_html__( 'Approve access on your own WooCommerce website.', 'nutaan-commerce' ) . '</li><li>' . esc_html__( 'Return here and check the connection.', 'nutaan-commerce' ) . '</li></ol>'; }
        echo '<div class="nutaan-connector-actions">';
        self::button( 'connect', ! empty( $saved['store'] ) ? __( 'Reconnect', 'nutaan-commerce' ) : __( 'Connect to Nutaan', 'nutaan-commerce' ), empty( $saved['store'] ) );
        if ( ! empty( $saved['instance'] ) ) { self::button( 'check', __( 'Check connection', 'nutaan-commerce' ) ); self::button( 'disconnect', __( 'Disconnect', 'nutaan-commerce' ) ); }
        if ( ! empty( $saved['store'] ) ) { self::button( 'widget', empty( $saved['widget_enabled'] ) ? __( 'Enable storefront assistant', 'nutaan-commerce' ) : __( 'Pause storefront assistant', 'nutaan-commerce' ) ); }
        if ( ! empty( $saved['store'] ) ) {
            self::button( 'recovery', empty( $saved['recovery_enabled'] ) ? __( 'Enable saved-checkout opt-in', 'nutaan-commerce' ) : __( 'Pause saved-checkout opt-in', 'nutaan-commerce' ) );
            self::button( 'cod_consent', empty( $saved['cod_consent_enabled'] ) ? __( 'Show COD contact opt-in', 'nutaan-commerce' ) : __( 'Hide COD contact opt-in', 'nutaan-commerce' ) );
        }
        echo '</div><p>' . esc_html__( 'No matching workspace yet?', 'nutaan-commerce' ) . ' <a href="https://calendly.com/wbavishek/demo" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Book a demo', 'nutaan-commerce' ) . '</a></p><hr><p>' . esc_html__( 'Connecting shares store details with Nutaan. After your separate WooCommerce approval, Nutaan can sync data and run approved actions. Activation does not start calls, marketing messages or subscription changes.', 'nutaan-commerce' ) . ' <a href="https://nutaan.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy policy', 'nutaan-commerce' ) . '</a></p></div></div>';
    }
}
Nutaan_Commerce_Connector::boot();
