<?php
/**
 * Uninstall handler.
 *
 * @package WebsilaImageCompressor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$options = array(
	'wsic_settings',
	'wsic_statistics',
	'wsic_batch_state',
	'wsic_queue_state',
	'wsic_queue_db_version',
	'wsic_background_failures',
	'wsic_image_sizes_hash',
	'wsic_thumbnail_regen_pending',
	'wsic_duplicate_scan_results',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

wp_clear_scheduled_hook( 'wsic_process_queue_cron' );
wp_clear_scheduled_hook( 'wsic_process_queue_continue' );
wp_clear_scheduled_hook( 'wsic_regen_thumbs_cron' );
wp_clear_scheduled_hook( 'wsic_background_cron_process' );

global $wpdb;

$meta_keys = array(
	'_wsic_processed',
	'_wsic_paths',
	'_wsic_queue_status',
	'_wsic_last_error',
	'_wsic_file_hash',
	'_wsic_duplicate_of',
	'_wsic_skipped',
	'_wsic_pending_thumb_regen',
);

$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ({$placeholders})", ...$meta_keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

$table = $wpdb->prefix . 'wsic_queue';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'wsic_background_process_attachment', null, 'wsic' );
}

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
