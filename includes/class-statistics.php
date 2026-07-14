<?php
/**
 * Processing statistics tracker.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Statistics
 */
class WSIC_Statistics {

	const OPTION_KEY = 'wsic_statistics';

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Statistics|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Statistics
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default statistics.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'processed_count'  => 0,
			'failed_count'     => 0,
			'original_size'    => 0,
			'final_size'       => 0,
			'saved_size'       => 0,
		);
	}

	/**
	 * Get all statistics.
	 *
	 * @return array
	 */
	public function get_all() {
		return wp_parse_args(
			get_option( self::OPTION_KEY, array() ),
			self::get_defaults()
		);
	}

	/**
	 * Record a successful processing.
	 *
	 * @param int $original_size Original file size in bytes.
	 * @param int $final_size    Final file size in bytes.
	 */
	public function record_success( $original_size, $final_size ) {
		$stats = $this->get_all();

		$stats['processed_count']++;
		$stats['original_size'] += (int) $original_size;
		$stats['final_size']    += (int) $final_size;
		$stats['saved_size']     = max( 0, $stats['original_size'] - $stats['final_size'] );

		update_option( self::OPTION_KEY, $stats );
	}

	/**
	 * Record a failed processing.
	 */
	public function record_failure() {
		$stats = $this->get_all();
		$stats['failed_count']++;
		update_option( self::OPTION_KEY, $stats );
	}

	/**
	 * Get average compression percentage.
	 *
	 * @return float
	 */
	public function get_average_reduction() {
		$stats = $this->get_all();

		if ( empty( $stats['original_size'] ) ) {
			return 0.0;
		}

		return round(
			( $stats['saved_size'] / $stats['original_size'] ) * 100,
			1
		);
	}

	/**
	 * Format bytes to human-readable string.
	 *
	 * @param int $bytes File size in bytes.
	 * @return string
	 */
	public static function format_bytes( $bytes ) {
		$bytes = (int) $bytes;

		if ( $bytes >= 1073741824 ) {
			return round( $bytes / 1073741824, 2 ) . ' GB';
		}
		if ( $bytes >= 1048576 ) {
			return round( $bytes / 1048576, 2 ) . ' MB';
		}
		if ( $bytes >= 1024 ) {
			return round( $bytes / 1024, 2 ) . ' KB';
		}
		return $bytes . ' B';
	}
}
