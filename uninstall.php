<?php
/**
 * Uninstall handler.
 *
 * @package WebsilaImageCompressor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wsic_settings' );
delete_option( 'wsic_statistics' );
delete_option( 'wsic_batch_state' );
delete_option( 'wsic_queue_state' );
delete_option( 'wsic_queue_db_version' );

wp_clear_scheduled_hook( 'wsic_process_queue_cron' );
wp_clear_scheduled_hook( 'wsic_process_queue_continue' );

global $wpdb;

$wpdb->query(
	"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_wsic_processed', '_wsic_paths', '_wsic_queue_status')"
);

$table = $wpdb->prefix . 'wsic_queue';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

$upload_dir = wp_upload_dir();
$log_dir    = trailingslashit( $upload_dir['basedir'] ) . 'wsic-logs';

if ( is_dir( $log_dir ) ) {
	$files = glob( trailingslashit( $log_dir ) . '*' );
	if ( is_array( $files ) ) {
		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	@rmdir( $log_dir );
}
