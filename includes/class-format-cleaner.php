<?php
/**
 * Bulk deletion of generated WebP / AVIF sidecars.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Format_Cleaner
 */
class WSIC_Format_Cleaner {

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Format_Cleaner|null
	 */
	private static $instance = null;

	/**
	 * Logger instance.
	 *
	 * @var WSIC_Logger
	 */
	private $logger;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Format_Cleaner
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->logger = WSIC_Logger::instance();

		add_action( 'wp_ajax_wsic_delete_format_files', array( $this, 'ajax_delete_format_files' ) );
	}

	/**
	 * Delete all generated files for a format.
	 *
	 * @param string $format webp|avif.
	 * @return array{deleted:int,attachments:int,errors:int}
	 */
	public function delete_format_files( $format ) {
		$format = sanitize_key( $format );
		if ( ! in_array( $format, array( 'webp', 'avif' ), true ) ) {
			return array(
				'deleted'     => 0,
				'attachments' => 0,
				'errors'      => 1,
			);
		}

		$meta_key = 'avif' === $format ? 'wsic_avif' : 'wsic_webp';
		$path_key = $format;
		$deleted  = 0;
		$touched  = 0;
		$errors   = 0;
		$paged    = 1;
		$per_page = 100;

		do {
			$query = new WP_Query(
				array(
					'post_type'              => 'attachment',
					'post_status'            => 'inherit',
					'post_mime_type'         => 'image',
					'posts_per_page'         => $per_page,
					'paged'                  => $paged,
					'fields'                 => 'ids',
					'no_found_rows'          => false,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $query->posts as $attachment_id ) {
			$attachment_id = (int) $attachment_id;
			$file_deleted  = false;
			$metadata      = wp_get_attachment_metadata( $attachment_id );
			if ( ! is_array( $metadata ) ) {
				$metadata = array();
			}

			$upload_dir = wp_upload_dir();
			$base_dir   = trailingslashit( $upload_dir['basedir'] );
			$main_dir   = ! empty( $metadata['file'] ) ? dirname( $metadata['file'] ) : '';
			$protected  = $this->protected_paths_for_attachment( $attachment_id, $metadata, $base_dir, $main_dir );

			$paths = get_post_meta( $attachment_id, '_wsic_paths', true );
			if ( is_array( $paths ) && ! empty( $paths[ $path_key ] ) ) {
				$this->try_delete_sidecar( $paths[ $path_key ], $protected, $deleted, $file_deleted, $errors );
				unset( $paths[ $path_key ] );
				update_post_meta( $attachment_id, '_wsic_paths', $paths );
			}

			if ( ! empty( $metadata[ $meta_key ] ) ) {
				$candidate = $this->resolve_sidecar_path( $attachment_id, $metadata[ $meta_key ], $base_dir, $main_dir );
				$this->try_delete_sidecar( $candidate, $protected, $deleted, $file_deleted, $errors );
				unset( $metadata[ $meta_key ] );
			}

			if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
				foreach ( $metadata['sizes'] as $size_name => $size_data ) {
					if ( empty( $size_data[ $meta_key ] ) ) {
						continue;
					}

					$candidate = $base_dir . $main_dir . '/' . $size_data[ $meta_key ];
					$this->try_delete_sidecar( $candidate, $protected, $deleted, $file_deleted, $errors );
					unset( $metadata['sizes'][ $size_name ][ $meta_key ] );
				}
			}

			$original = get_attached_file( $attachment_id );
			if ( $original ) {
				$sidecar = preg_replace( '/\.[^.]+$/', '.' . $format, $original );
				$this->try_delete_sidecar( $sidecar, $protected, $deleted, $file_deleted, $errors );

				if ( ! empty( $metadata['sizes'] ) ) {
					foreach ( $metadata['sizes'] as $size_data ) {
						if ( empty( $size_data['file'] ) ) {
							continue;
						}
						$thumb   = $base_dir . $main_dir . '/' . $size_data['file'];
						$sidecar = preg_replace( '/\.[^.]+$/', '.' . $format, $thumb );
						$this->try_delete_sidecar( $sidecar, $protected, $deleted, $file_deleted, $errors );
					}
				}
			}

			if ( ! empty( $metadata ) ) {
				wp_update_attachment_metadata( $attachment_id, $metadata );
			}

			if ( $file_deleted ) {
				$touched++;
			}
			}

			$found = (int) $query->found_posts;
			$paged++;
			wp_reset_postdata();
		} while ( ! empty( $query->posts ) && ( ( $paged - 1 ) * $per_page ) < $found );

		$this->logger->info(
			'Format cleanup',
			sprintf( 'Deleted %s files: %d (attachments touched: %d, errors: %d)', strtoupper( $format ), $deleted, $touched, $errors ),
			array(
				'format'      => $format,
				'deleted'     => $deleted,
				'attachments' => $touched,
				'errors'      => $errors,
				'step'        => 'cleanup',
			)
		);

		return array(
			'deleted'     => $deleted,
			'attachments' => $touched,
			'errors'      => $errors,
		);
	}

	/**
	 * Count image attachments that have a generated format recorded in metadata.
	 *
	 * @param string $format webp|avif.
	 * @return int
	 */
	public function count_attachments_with_format( $format ) {
		global $wpdb;

		$format = sanitize_key( $format );
		if ( ! in_array( $format, array( 'webp', 'avif' ), true ) ) {
			return 0;
		}

		$needle = 'avif' === $format ? 'wsic_avif' : 'wsic_webp';

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID)
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attachment_metadata'
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE 'image/%%'
				AND pm.meta_value LIKE %s",
				'%' . $wpdb->esc_like( $needle ) . '%'
			)
		);

		return (int) $count;
	}

	/**
	 * Resolve sidecar path from metadata basename or relative path.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $name          Basename or path.
	 * @param string $base_dir      Uploads basedir.
	 * @param string $main_dir      Relative dir.
	 * @return string|false
	 */
	private function resolve_sidecar_path( $attachment_id, $name, $base_dir, $main_dir ) {
		unset( $attachment_id );

		if ( path_is_absolute( $name ) && file_exists( $name ) ) {
			return $name;
		}

		$candidate = $base_dir . $main_dir . '/' . $name;
		if ( file_exists( $candidate ) ) {
			return $candidate;
		}

		return false;
	}

	/**
	 * Paths that must never be deleted (attached original + registered sizes).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $metadata      Attachment metadata.
	 * @param string $base_dir      Uploads basedir.
	 * @param string $main_dir      Relative directory of the main file.
	 * @return array
	 */
	private function protected_paths_for_attachment( $attachment_id, array $metadata, $base_dir, $main_dir ) {
		$protected = array();
		$attached  = get_attached_file( $attachment_id );
		if ( $attached ) {
			$protected[] = $attached;
		}

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_data ) {
				if ( empty( $size_data['file'] ) ) {
					continue;
				}
				$protected[] = $base_dir . $main_dir . '/' . $size_data['file'];
			}
		}

		return $protected;
	}

	/**
	 * Whether two paths point at the same file.
	 *
	 * @param string $left  First path.
	 * @param string $right Second path.
	 * @return bool
	 */
	private function paths_are_same( $left, $right ) {
		if ( ! $left || ! $right ) {
			return false;
		}

		$left  = wp_normalize_path( $left );
		$right = wp_normalize_path( $right );

		$left_real  = realpath( $left );
		$right_real = realpath( $right );
		if ( $left_real && $right_real ) {
			return wp_normalize_path( $left_real ) === wp_normalize_path( $right_real );
		}

		return strtolower( $left ) === strtolower( $right );
	}

	/**
	 * Whether a candidate is the attachment original or a registered thumbnail file.
	 *
	 * @param string $path      Candidate path.
	 * @param array  $protected Protected paths.
	 * @return bool
	 */
	private function is_protected_path( $path, array $protected ) {
		foreach ( $protected as $keep ) {
			if ( $this->paths_are_same( $path, $keep ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Delete a sidecar unless it is the attached file or a registered size.
	 *
	 * @param string|false $path         Candidate path.
	 * @param array        $protected    Protected paths.
	 * @param int          $deleted      Deleted file count.
	 * @param bool         $file_deleted Whether this attachment lost a sidecar.
	 * @param int          $errors       Delete error count.
	 */
	private function try_delete_sidecar( $path, array $protected, &$deleted, &$file_deleted, &$errors ) {
		if ( ! $path || ! file_exists( $path ) ) {
			return;
		}

		if ( $this->is_protected_path( $path, $protected ) ) {
			return;
		}

		wp_delete_file( $path );
		if ( ! file_exists( $path ) ) {
			$deleted++;
			$file_deleted = true;
		} else {
			$errors++;
		}
	}

	/**
	 * AJAX handler for deleting format files.
	 */
	public function ajax_delete_format_files() {
		check_ajax_referer( 'wsic_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'websila-image-compressor' ) ) );
		}

		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : '';
		if ( ! in_array( $format, array( 'webp', 'avif' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'فرمت نامعتبر است.', 'websila-image-compressor' ) ) );
		}

		$result = $this->delete_format_files( $format );

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: format, 2: deleted files, 3: attachments */
					__( 'فایل‌های %1$s حذف شدند: %2$d فایل از %3$d تصویر.', 'websila-image-compressor' ),
					strtoupper( $format ),
					(int) $result['deleted'],
					(int) $result['attachments']
				),
				'result'  => $result,
			)
		);
	}
}
