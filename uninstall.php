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

global $wpdb;

$wpdb->query(
	"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_wsic_processed', '_wsic_paths')"
);
