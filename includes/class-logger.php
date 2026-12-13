<?php
/**
 * Daily file-based logging system.
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Logger
 */
class WSIC_Logger {

	const LEVEL_DEBUG   = 'debug';
	const LEVEL_INFO    = 'info';
	const LEVEL_WARNING = 'warning';
	const LEVEL_ERROR   = 'error';

	/**
	 * Level priority (higher = more severe).
	 *
	 * @var array
	 */
	private static $level_priority = array(
		self::LEVEL_DEBUG   => 1,
		self::LEVEL_INFO    => 2,
		self::LEVEL_WARNING => 3,
		self::LEVEL_ERROR   => 4,
	);

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Logger|null
	 */
	private static $instance = null;

	/**
	 * Settings instance.
	 *
	 * @var WSIC_Settings
	 */
	private $settings;

	/**
	 * Get singleton instance.
	 *
	 * @return WSIC_Logger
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
		$this->settings = WSIC_Settings::instance();
	}

	/**
	 * Log directory absolute path.
	 *
	 * @return string
	 */
	public function get_log_dir() {
		$upload_dir = wp_upload_dir();
		$dir        = trailingslashit( $upload_dir['basedir'] ) . 'wsic-logs';

		/**
		 * Filter the WSIC log directory path.
		 *
		 * @param string $dir Absolute path.
		 */
		return apply_filters( 'wsic_log_dir', $dir );
	}

	/**
	 * Path for today's log file.
	 *
	 * @param string|null $date Y-m-d date or null for today.
	 * @return string
	 */
	public function get_log_file( $date = null ) {
		if ( null === $date ) {
			$date = gmdate( 'Y-m-d' );
		}
		return trailingslashit( $this->get_log_dir() ) . 'wsic-' . $date . '.php';
	}

	/**
	 * Resolve an existing log file for a date (new .php or legacy .log).
	 *
	 * @param string $date Y-m-d.
	 * @return string|false
	 */
	private function resolve_log_file( $date ) {
		$php = trailingslashit( $this->get_log_dir() ) . 'wsic-' . $date . '.php';
		if ( file_exists( $php ) ) {
			return $php;
		}

		$log = trailingslashit( $this->get_log_dir() ) . 'wsic-' . $date . '.log';
		if ( file_exists( $log ) ) {
			return $log;
		}

		return false;
	}

	/**
	 * Ensure log directory exists and is protected.
	 *
	 * @return bool
	 */
	public function ensure_log_dir() {
		$dir = $this->get_log_dir();

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$htaccess = trailingslashit( $dir ) . '.htaccess';
		$rules    = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
		file_put_contents( $htaccess, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$web_config = trailingslashit( $dir ) . 'web.config';
		$xml        = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <authorization>\n      <deny users=\"*\" />\n    </authorization>\n  </system.webServer>\n</configuration>\n";
		file_put_contents( $web_config, $xml ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$index_html = trailingslashit( $dir ) . 'index.html';
		if ( ! file_exists( $index_html ) ) {
			file_put_contents( $index_html, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return true;
	}

	/**
	 * Whether logging is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->settings->get( 'logging_enabled', true );
	}

	/**
	 * Check if a level should be written based on settings.
	 *
	 * @param string $level Log level.
	 * @return bool
	 */
	private function should_log( $level ) {
		if ( ! $this->is_enabled() ) {
			return false;
		}

		$min = $this->settings->get( 'log_level', self::LEVEL_ERROR );
		$req = self::$level_priority[ $level ] ?? 0;
		$min_p = self::$level_priority[ $min ] ?? 4;

		return $req >= $min_p;
	}

	/**
	 * Write a log entry.
	 *
	 * @param string $level   Log level.
	 * @param string $title   Short title / exception name.
	 * @param string $message Error or event message.
	 * @param array  $context Extra context (file, step, codes, etc.).
	 * @return bool
	 */
	public function log( $level, $title, $message, array $context = array() ) {
		if ( ! $this->should_log( $level ) ) {
			return false;
		}

		if ( ! $this->ensure_log_dir() ) {
			return false;
		}

		$entry = array(
			'timestamp' => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			'level'     => strtoupper( $level ),
			'title'     => $title,
			'message'   => $message,
			'context'   => $context,
		);

		if ( ! empty( $context['exception'] ) && is_array( $context['exception'] ) ) {
			$entry['exception'] = $context['exception'];
			unset( $entry['context']['exception'] );
		}

		$line = wp_json_encode( $entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $line ) {
			return false;
		}

		$file = $this->get_log_file();
		if ( ! file_exists( $file ) ) {
			file_put_contents( $file, "<?php exit;\n", LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$result = file_put_contents( $file, $line . PHP_EOL, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$this->maybe_cleanup();

		return false !== $result;
	}

	/**
	 * Log error.
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function error( $title, $message, array $context = array() ) {
		return $this->log( self::LEVEL_ERROR, $title, $message, $context );
	}

	/**
	 * Log warning.
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function warning( $title, $message, array $context = array() ) {
		return $this->log( self::LEVEL_WARNING, $title, $message, $context );
	}

	/**
	 * Log info.
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function info( $title, $message, array $context = array() ) {
		return $this->log( self::LEVEL_INFO, $title, $message, $context );
	}

	/**
	 * Log debug.
	 *
	 * @param string $title   Title.
	 * @param string $message Message.
	 * @param array  $context Context.
	 * @return bool
	 */
	public function debug( $title, $message, array $context = array() ) {
		return $this->log( self::LEVEL_DEBUG, $title, $message, $context );
	}

	/**
	 * Log a WP_Error.
	 *
	 * @param WP_Error $error   Error object.
	 * @param string   $title   Optional title override.
	 * @param array    $context Extra context.
	 * @return bool
	 */
	public function wp_error( WP_Error $error, $title = '', array $context = array() ) {
		$code = $error->get_error_code();
		$msg  = $error->get_error_message();

		if ( '' === $title ) {
			$title = $code ? (string) $code : 'WP_Error';
		}

		$context['error_code'] = $code;
		$data                  = $error->get_error_data();
		if ( null !== $data ) {
			$context['error_data'] = $data;
		}

		return $this->error( $title, $msg, $context );
	}

	/**
	 * Log a Throwable / Exception with full details.
	 *
	 * @param Throwable $e       Exception.
	 * @param string    $title   Optional title.
	 * @param array     $context Extra context.
	 * @return bool
	 */
	public function exception( $e, $title = '', array $context = array() ) {
		if ( ! ( $e instanceof Exception || ( interface_exists( 'Throwable' ) && $e instanceof Throwable ) ) ) {
			return $this->error( 'Invalid exception', (string) $e, $context );
		}

		if ( '' === $title ) {
			$title = get_class( $e );
		}

		$exception = array(
			'class'   => get_class( $e ),
			'message' => $e->getMessage(),
			'code'    => $e->getCode(),
			'file'    => $e->getFile(),
			'line'    => $e->getLine(),
		);

		if ( $this->settings->get( 'log_include_trace', true ) ) {
			$exception['trace'] = $e->getTraceAsString();
		}

		$context['exception'] = $exception;

		return $this->error( $title, $e->getMessage(), $context );
	}

	/**
	 * List available log files (newest first).
	 *
	 * @return array Array of array{ date: string, path: string, size: int }.
	 */
	public function list_logs() {
		$dir = $this->get_log_dir();
		if ( ! is_dir( $dir ) ) {
			return array();
		}

		$files = glob( trailingslashit( $dir ) . 'wsic-*.php' );
		$legacy = glob( trailingslashit( $dir ) . 'wsic-*.log' );
		if ( is_array( $legacy ) ) {
			$files = array_merge( is_array( $files ) ? $files : array(), $legacy );
		}
		if ( empty( $files ) ) {
			return array();
		}

		rsort( $files );

		$logs = array();
		foreach ( $files as $path ) {
			$base = basename( $path );
			$base = preg_replace( '/\.(php|log)$/', '', $base );
			$date = preg_replace( '/^wsic-/', '', $base );
			$logs[] = array(
				'date' => $date,
				'path' => $path,
				'size' => file_exists( $path ) ? (int) filesize( $path ) : 0,
			);
		}

		return $logs;
	}

	/**
	 * Read a log file contents (newest lines last).
	 *
	 * @param string $date    Y-m-d.
	 * @param int    $max_lines Max lines to return from end.
	 * @return array List of decoded entries.
	 */
	public function read_log( $date, $max_lines = 200 ) {
		$file = $this->resolve_log_file( $date );
		if ( ! $file ) {
			return array();
		}

		$lines = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( false === $lines ) {
			return array();
		}

		if ( count( $lines ) > $max_lines ) {
			$lines = array_slice( $lines, -$max_lines );
		}

		$entries = array();
		foreach ( $lines as $line ) {
			if ( 0 === strpos( ltrim( $line ), '<?php' ) ) {
				continue;
			}
			$decoded = json_decode( $line, true );
			if ( is_array( $decoded ) ) {
				$entries[] = $decoded;
			} else {
				$entries[] = array(
					'timestamp' => '',
					'level'     => 'INFO',
					'title'     => 'raw',
					'message'   => $line,
					'context'   => array(),
				);
			}
		}

		return $entries;
	}

	/**
	 * Remove logs older than retention setting.
	 *
	 * @param bool $force Run even if already cleaned this request.
	 */
	public function maybe_cleanup( $force = false ) {
		static $done = false;
		if ( $done && ! $force ) {
			return;
		}
		$done = true;

		$days = (int) $this->settings->get( 'log_retention_days', 14 );
		if ( $days < 1 ) {
			return;
		}

		$cutoff = strtotime( '-' . $days . ' days', time() );
		foreach ( $this->list_logs() as $log ) {
			$log_time = strtotime( $log['date'] . ' 00:00:00 UTC' );
			if ( false !== $log_time && $log_time < $cutoff && file_exists( $log['path'] ) ) {
				wp_delete_file( $log['path'] );
			}
		}
	}

	/**
	 * Delete a specific day's log.
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public function delete_log( $date ) {
		$date    = preg_replace( '/[^0-9\-]/', '', $date );
		$deleted = false;

		foreach ( array( '.php', '.log' ) as $ext ) {
			$file = trailingslashit( $this->get_log_dir() ) . 'wsic-' . $date . $ext;
			if ( file_exists( $file ) ) {
				$deleted = (bool) wp_delete_file( $file ) || $deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Delete all log files.
	 *
	 * @return int Number deleted.
	 */
	public function clear_all() {
		$deleted = 0;
		foreach ( $this->list_logs() as $log ) {
			if ( file_exists( $log['path'] ) && wp_delete_file( $log['path'] ) ) {
				$deleted++;
			}
		}
		return $deleted;
	}
}
