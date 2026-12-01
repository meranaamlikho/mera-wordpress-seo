<?php
/**
 * Removes plugin settings and tables. Post SEO data (_vwseo_* meta) is kept
 * on purpose so reinstalling never loses your titles and descriptions.
 * Define VWSEO_REMOVE_ALL_DATA as true in wp-config.php to delete it too.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
delete_option( 'vwseo_settings' );
delete_option( 'vwseo_db_version' );
delete_option( 'vwseo_flush_rewrites' );
delete_transient( 'vwseo_llms_1' );
delete_transient( 'vwseo_llms_2' );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}vwseo_404" ); // phpcs:ignore

if ( defined( 'VWSEO_REMOVE_ALL_DATA' ) && VWSEO_REMOVE_ALL_DATA ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}vwseo_redirects" ); // phpcs:ignore
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_vwseo\\_%'" ); // phpcs:ignore
	$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '\\_vwseo\\_%'" ); // phpcs:ignore
	$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('vwseo_job_title','vwseo_sameas')" ); // phpcs:ignore
}
