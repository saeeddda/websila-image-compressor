<?php
/**
 * Plugin settings management.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Settings
 */
class WSIC_Settings {

	const OPTION_KEY = 'wsic_settings';

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Settings|null
	 */
	private static $instance = null;

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private $settings = null;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'resize_enabled'       => true,
			'resize_max_width'     => 1920,
			'resize_max_height'    => 0,
			'jpeg_quality'         => 82,
			'webp_quality'         => 82,
			'avif_quality'         => 65,
			'alt_format'           => 'webp',
			'serve_modern_format'  => false,
			'picture_fallback'     => true,
			'exif_removal_enabled' => true,
			'backup_original_enabled' => false,
			'backup_marker'           => '-original',
			'backup_position'         => 'suffix',
			'delete_original'      => false,
			'max_file_size'        => 15 * 1024 * 1024,
			'max_width'            => 5000,
			'max_height'           => 5000,
			'batch_size'           => 10,
			'image_editor'         => 'auto',
			'logging_enabled'      => true,
			'log_level'            => 'error',
			'log_retention_days'   => 14,
			'log_include_trace'    => true,
			'queue_enabled'          => false,
			'queue_schedule_enabled' => false,
			'queue_schedule_time'    => '02:00',
			'queue_schedule_times'   => array( '02:00' ),
			'queue_schedule_days'    => array( 0, 1, 2, 3, 4, 5, 6 ),
			'queue_batch_size'       => 20,
			'queue_max_runtime'      => 600,
			'queue_max_items_per_run' => 500,
			'queue_max_retries'      => 3,
			'queue_auto_continue'    => true,
			'thumbnail_regen_auto'   => false,
			'background_processing_enabled' => false,
			'png_to_jpeg_enabled'    => false,
			'watermark_enabled'      => false,
			'watermark_image_id'     => 0,
			'watermark_position'     => 'bottom-right',
			'watermark_opacity'      => 80,
			'watermark_scale'        => 20,
			'duplicate_detection_enabled' => false,
			'duplicate_action'       => 'warn',
		);
	}

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array
	 */
	public function get_all() {
		if ( null === $this->settings ) {
			$stored         = get_option( self::OPTION_KEY, array() );
			$this->settings = wp_parse_args(
				is_array( $stored ) ? $stored : array(),
				self::get_defaults()
			);
			$this->settings = $this->migrate_legacy_format_flags( $this->settings, is_array( $stored ) ? $stored : array() );
			$this->settings = $this->migrate_schedule_times( $this->settings, is_array( $stored ) ? $stored : array() );
		}
		return $this->settings;
	}

	/**
	 * Migrate old webp_enabled/avif_enabled checkboxes to exclusive alt_format.
	 *
	 * @param array $settings Merged settings.
	 * @param array $stored   Raw stored option.
	 * @return array
	 */
	private function migrate_legacy_format_flags( array $settings, array $stored ) {
		if ( isset( $stored['alt_format'] ) ) {
			return $settings;
		}

		if ( ! array_key_exists( 'webp_enabled', $stored ) && ! array_key_exists( 'avif_enabled', $stored ) ) {
			return $settings;
		}

		$webp = ! empty( $stored['webp_enabled'] );
		$avif = ! empty( $stored['avif_enabled'] );

		if ( $webp ) {
			$settings['alt_format'] = 'webp';
		} elseif ( $avif ) {
			$settings['alt_format'] = 'avif';
		} else {
			$settings['alt_format'] = 'none';
		}

		return $settings;
	}

	/**
	 * Migrate single queue_schedule_time to queue_schedule_times array.
	 *
	 * @param array $settings Merged settings.
	 * @param array $stored   Raw stored option.
	 * @return array
	 */
	private function migrate_schedule_times( array $settings, array $stored ) {
		if ( isset( $stored['queue_schedule_times'] ) && is_array( $stored['queue_schedule_times'] ) ) {
			return $settings;
		}

		$time = $settings['queue_schedule_time'] ?? '02:00';
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $time ) ) {
			$time = '02:00';
		}

		$settings['queue_schedule_times'] = array( $time );
		return $settings;
	}

	/**
	 * Whether WebP generation is selected.
	 *
	 * @return bool
	 */
	public function is_webp_selected() {
		return 'webp' === $this->get( 'alt_format', 'webp' );
	}

	/**
	 * Whether AVIF generation is selected.
	 *
	 * @return bool
	 */
	public function is_avif_selected() {
		return 'avif' === $this->get( 'alt_format', 'webp' );
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$settings = $this->get_all();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Update settings.
	 *
	 * @param array $new_settings New settings to merge.
	 * @return bool
	 */
	public function update( array $new_settings ) {
		$sanitized      = $this->sanitize( $new_settings );
		$merged         = wp_parse_args( $sanitized, $this->get_all() );
		$this->settings = $merged;
		$result         = update_option( self::OPTION_KEY, $merged );

		if ( class_exists( 'WSIC_Queue' ) ) {
			WSIC_Queue::instance()->reschedule_cron();
		}

		return $result;
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public function sanitize( array $input ) {
		$output = array();

		$output['resize_enabled']       = ! empty( $input['resize_enabled'] );
		$output['resize_max_width']     = absint( $input['resize_max_width'] ?? 1920 );
		$output['resize_max_height']    = absint( $input['resize_max_height'] ?? 0 );
		$output['jpeg_quality']         = min( 100, max( 1, absint( $input['jpeg_quality'] ?? 82 ) ) );
		$output['webp_quality']         = min( 100, max( 1, absint( $input['webp_quality'] ?? 82 ) ) );
		$output['avif_quality']         = min( 100, max( 1, absint( $input['avif_quality'] ?? 65 ) ) );

		$alt_format = sanitize_key( $input['alt_format'] ?? 'webp' );
		$output['alt_format'] = in_array( $alt_format, array( 'webp', 'avif', 'none' ), true ) ? $alt_format : 'webp';

		$output['serve_modern_format']  = ! empty( $input['serve_modern_format'] );
		$output['picture_fallback']     = ! empty( $input['picture_fallback'] );
		$output['exif_removal_enabled'] = ! empty( $input['exif_removal_enabled'] );
		$output['backup_original_enabled'] = ! empty( $input['backup_original_enabled'] );

		$marker = sanitize_text_field( $input['backup_marker'] ?? '-original' );
		$marker = preg_replace( '/[^a-zA-Z0-9._-]/', '', $marker );
		$output['backup_marker'] = '' !== $marker ? $marker : '-original';

		$position = sanitize_key( $input['backup_position'] ?? 'suffix' );
		$output['backup_position'] = in_array( $position, array( 'prefix', 'suffix' ), true ) ? $position : 'suffix';

		$output['delete_original']      = ! empty( $input['delete_original'] );

		$max_mb = isset( $input['max_file_size_mb'] ) ? (float) $input['max_file_size_mb'] : 15;
		$max_mb = min( 512, max( 1, $max_mb ) );
		$output['max_file_size']        = (int) round( $max_mb * 1024 * 1024 );
		$output['max_width']            = absint( $input['max_width'] ?? 5000 );
		$output['max_height']           = absint( $input['max_height'] ?? 5000 );
		$output['batch_size']           = min( 50, max( 1, absint( $input['batch_size'] ?? 10 ) ) );

		$editor = sanitize_key( $input['image_editor'] ?? 'auto' );
		$output['image_editor'] = in_array( $editor, array( 'auto', 'imagick', 'gd' ), true ) ? $editor : 'auto';

		$output['logging_enabled']    = ! empty( $input['logging_enabled'] );
		$level                        = sanitize_key( $input['log_level'] ?? 'error' );
		$output['log_level']          = in_array( $level, array( 'debug', 'info', 'warning', 'error' ), true ) ? $level : 'error';
		$output['log_retention_days'] = min( 365, max( 1, absint( $input['log_retention_days'] ?? 14 ) ) );
		$output['log_include_trace']  = ! empty( $input['log_include_trace'] );

		$output['queue_enabled']          = ! empty( $input['queue_enabled'] );
		$output['queue_schedule_enabled'] = ! empty( $input['queue_schedule_enabled'] );

		$schedule_times = array();
		$raw_times      = $input['queue_schedule_times_text'] ?? '';
		if ( is_string( $raw_times ) && '' !== trim( $raw_times ) ) {
			foreach ( preg_split( '/[\r\n,]+/', $raw_times ) as $line ) {
				$normalized = class_exists( 'WSIC_Queue' )
					? WSIC_Queue::normalize_schedule_time( $line )
					: '';
				if ( $normalized ) {
					$schedule_times[] = $normalized;
				}
			}
		} elseif ( isset( $input['queue_schedule_times'] ) && is_array( $input['queue_schedule_times'] ) ) {
			foreach ( $input['queue_schedule_times'] as $line ) {
				$normalized = class_exists( 'WSIC_Queue' )
					? WSIC_Queue::normalize_schedule_time( sanitize_text_field( $line ) )
					: '';
				if ( $normalized ) {
					$schedule_times[] = $normalized;
				}
			}
		}

		$schedule_times = array_values( array_unique( $schedule_times ) );
		if ( empty( $schedule_times ) ) {
			$schedule_times = array( '02:00' );
		}

		$output['queue_schedule_times'] = $schedule_times;
		$output['queue_schedule_time']  = $schedule_times[0];

		$days = array();
		if ( isset( $input['queue_schedule_days'] ) && is_array( $input['queue_schedule_days'] ) ) {
			foreach ( $input['queue_schedule_days'] as $day ) {
				$day = absint( $day );
				if ( $day <= 6 ) {
					$days[] = $day;
				}
			}
			$days = array_values( array_unique( $days ) );
		}
		$output['queue_schedule_days'] = ! empty( $days ) ? $days : array( 0, 1, 2, 3, 4, 5, 6 );

		$output['queue_batch_size']        = min( 200, max( 1, absint( $input['queue_batch_size'] ?? 20 ) ) );
		$output['queue_max_runtime']       = min( 3600, max( 0, absint( $input['queue_max_runtime'] ?? 600 ) ) );
		$output['queue_max_items_per_run'] = min( 5000, max( 0, absint( $input['queue_max_items_per_run'] ?? 500 ) ) );
		$output['queue_max_retries']       = min( 10, max( 1, absint( $input['queue_max_retries'] ?? 3 ) ) );
		$output['queue_auto_continue']     = ! empty( $input['queue_auto_continue'] );

		$output['thumbnail_regen_auto'] = ! empty( $input['thumbnail_regen_auto'] );
		$output['background_processing_enabled'] = ! empty( $input['background_processing_enabled'] );
		$output['png_to_jpeg_enabled']  = ! empty( $input['png_to_jpeg_enabled'] );

		$output['watermark_enabled']  = ! empty( $input['watermark_enabled'] );
		$output['watermark_image_id'] = absint( $input['watermark_image_id'] ?? 0 );

		$positions = array( 'top-left', 'top-center', 'top-right', 'center-left', 'center', 'center-right', 'bottom-left', 'bottom-center', 'bottom-right' );
		$position  = sanitize_key( $input['watermark_position'] ?? 'bottom-right' );
		$output['watermark_position'] = in_array( $position, $positions, true ) ? $position : 'bottom-right';

		$output['watermark_opacity'] = min( 100, max( 1, absint( $input['watermark_opacity'] ?? 80 ) ) );
		$output['watermark_scale']   = min( 100, max( 5, absint( $input['watermark_scale'] ?? 20 ) ) );

		$output['duplicate_detection_enabled'] = ! empty( $input['duplicate_detection_enabled'] );
		$dup_action = sanitize_key( $input['duplicate_action'] ?? 'warn' );
		$output['duplicate_action'] = in_array( $dup_action, array( 'warn', 'block', 'log' ), true ) ? $dup_action : 'warn';

		return $output;
	}
}
