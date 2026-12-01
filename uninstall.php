<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// Disconnect first to revoke remote access. Never delete orders, accounts or subscriptions here.
delete_option( 'nutaan_commerce_connection' );
wp_unschedule_hook( 'nutaan_recovery_retry' );
global $wpdb;
foreach ( array( '_transient_nutaan_rc_', '_transient_nutaan_ri_' ) as $nutaan_prefix ) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress has no transient-prefix enumeration API; prepared uncached lookup is restricted to this plugin's keys during uninstall.
    $nutaan_names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $nutaan_prefix ) . '%' ) );
    foreach ( $nutaan_names as $nutaan_name ) { delete_transient( substr( $nutaan_name, strlen( '_transient_' ) ) ); }
}
