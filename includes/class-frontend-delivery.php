<?php
/**
 * Frontend delivery of modern image formats (WebP/AVIF).
 *
 * @package WebsilaImageCompressor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WSIC_Frontend_Delivery
 */
class WSIC_Frontend_Delivery {

	/**
	 * Singleton instance.
	 *
	 * @var WSIC_Frontend_Delivery|null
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
	 * @return WSIC_Frontend_Delivery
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

		if ( is_admin() || ! $this->settings->get( 'serve_modern_format', false ) ) {
			return;
		}

		$format = $this->settings->get( 'alt_format', 'webp' );
		if ( ! in_array( $format, array( 'webp', 'avif' ), true ) ) {
			return;
		}

		add_filter( 'wp_get_attachment_image', array( $this, 'filter_attachment_image' ), 20, 5 );
		add_filter( 'post_thumbnail_html', array( $this, 'filter_html' ), 20 );
		add_filter( 'the_content', array( $this, 'filter_html' ), 20 );
		add_filter( 'widget_text_content', array( $this, 'filter_html' ), 20 );

		if ( function_exists( 'wp_filter_content_tags' ) ) {
			add_filter( 'wp_content_img_tag', array( $this, 'filter_content_img_tag' ), 20, 3 );
		}
	}

	/**
	 * Filter attachment image HTML.
	 *
	 * @param string       $html          Image HTML.
	 * @param int          $attachment_id Attachment ID.
	 * @param string|int[] $size          Size.
	 * @param bool         $icon          Icon.
	 * @param string[]     $attr          Attributes.
	 * @return string
	 */
	public function filter_attachment_image( $html, $attachment_id, $size, $icon, $attr ) {
		unset( $attachment_id, $size, $icon, $attr );
		return $this->rewrite_img_html( $html );
	}

	/**
	 * Filter generic HTML containing images.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function filter_html( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<img' ) ) {
			return $html;
		}

		return preg_replace_callback(
			'/<picture\b[^>]*>.*?<\/picture>|<img\b[^>]*>/is',
			function ( $matches ) {
				if ( 0 === stripos( $matches[0], '<picture' ) ) {
					return $matches[0];
				}
				return $this->rewrite_img_tag( $matches[0] );
			},
			$html
		);
	}

	/**
	 * Filter a single content image tag (WP 6.x).
	 *
	 * @param string $filtered_image Full img tag.
	 * @param string $context        Context.
	 * @param int    $attachment_id  Attachment ID.
	 * @return string
	 */
	public function filter_content_img_tag( $filtered_image, $context, $attachment_id ) {
		unset( $context, $attachment_id );
		return $this->rewrite_img_tag( $filtered_image );
	}

	/**
	 * Rewrite HTML that may already contain picture wrappers.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function rewrite_img_html( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}

		if ( false !== stripos( $html, '<picture' ) ) {
			return $html;
		}

		return $this->rewrite_img_tag( $html );
	}

	/**
	 * Rewrite a single img tag to modern format or picture.
	 *
	 * @param string $img_tag Img HTML.
	 * @return string
	 */
	private function rewrite_img_tag( $img_tag ) {
		if ( false !== stripos( $img_tag, 'data-wsic-skip' ) ) {
			return $img_tag;
		}

		$src = $this->get_attr( $img_tag, 'src' );
		if ( ! $src ) {
			return $img_tag;
		}

		$format = $this->settings->get( 'alt_format', 'webp' );
		$modern = $this->resolve_modern_url( $src, $format );
		if ( ! $modern ) {
			return $img_tag;
		}

		$mime = 'avif' === $format ? 'image/avif' : 'image/webp';

		if ( $this->settings->get( 'picture_fallback', true ) ) {
			$modern_srcset = $this->convert_srcset( $this->get_attr( $img_tag, 'srcset' ), $format );
			$source_attrs  = 'type="' . esc_attr( $mime ) . '" srcset="' . esc_attr( $modern_srcset ? $modern_srcset : $modern ) . '"';

			$sizes = $this->get_attr( $img_tag, 'sizes' );
			if ( $sizes ) {
				$source_attrs .= ' sizes="' . esc_attr( $sizes ) . '"';
			}

			return '<picture><source ' . $source_attrs . '>' . $img_tag . '</picture>';
		}

		$new_tag = $this->set_attr( $img_tag, 'src', $modern );
		$srcset  = $this->get_attr( $new_tag, 'srcset' );
		if ( $srcset ) {
			$converted = $this->convert_srcset( $srcset, $format );
			if ( $converted ) {
				$new_tag = $this->set_attr( $new_tag, 'srcset', $converted );
			}
		}

		return $new_tag;
	}

	/**
	 * Resolve modern format URL if the sidecar file exists.
	 *
	 * @param string $url    Original URL.
	 * @param string $format webp|avif.
	 * @return string|false
	 */
	private function resolve_modern_url( $url, $format ) {
		$path_part = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path_part ) {
			return false;
		}

		$ext = strtolower( pathinfo( $path_part, PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'webp', 'avif', 'svg', 'gif' ), true ) ) {
			return false;
		}

		$modern_url = preg_replace( '/\.[^.]+$/', '.' . $format, $url );
		$path       = $this->url_to_path( $url );
		if ( ! $path ) {
			return false;
		}

		$modern_path = preg_replace( '/\.[^.]+$/', '.' . $format, $path );
		if ( ! $modern_path || ! file_exists( $modern_path ) ) {
			return false;
		}

		return $modern_url;
	}

	/**
	 * Convert srcset URLs to modern format where files exist.
	 *
	 * @param string $srcset Srcset attribute.
	 * @param string $format Format.
	 * @return string
	 */
	private function convert_srcset( $srcset, $format ) {
		if ( ! $srcset ) {
			return '';
		}

		$parts  = array_map( 'trim', explode( ',', $srcset ) );
		$result = array();

		foreach ( $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}

			$chunks = preg_split( '/\s+/', $part, 2 );
			$url    = $chunks[0];
			$desc   = isset( $chunks[1] ) ? ' ' . $chunks[1] : '';
			$modern = $this->resolve_modern_url( $url, $format );

			if ( $modern ) {
				$result[] = $modern . $desc;
			}
		}

		return implode( ', ', $result );
	}

	/**
	 * Map uploads URL to filesystem path.
	 *
	 * @param string $url URL.
	 * @return string|false
	 */
	private function url_to_path( $url ) {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return false;
		}

		$baseurl = trailingslashit( $uploads['baseurl'] );
		$basedir = trailingslashit( $uploads['basedir'] );

		// Normalize protocol-relative URLs.
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}

		$url_path = wp_parse_url( $url, PHP_URL_PATH );
		$base_path = wp_parse_url( $baseurl, PHP_URL_PATH );

		if ( $url_path && $base_path && 0 === strpos( $url_path, $base_path ) ) {
			$relative = ltrim( substr( $url_path, strlen( $base_path ) ), '/' );
			return $basedir . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
		}

		if ( 0 === strpos( $url, $baseurl ) ) {
			$relative = substr( $url, strlen( $baseurl ) );
			$relative = strtok( $relative, '?' );
			return $basedir . str_replace( '/', DIRECTORY_SEPARATOR, $relative );
		}

		return false;
	}

	/**
	 * Get HTML attribute value.
	 *
	 * @param string $tag  HTML tag.
	 * @param string $name Attribute name.
	 * @return string
	 */
	private function get_attr( $tag, $name ) {
		if ( preg_match( '/\s' . preg_quote( $name, '/' ) . '=("|\')(.*?)\1/i', $tag, $m ) ) {
			return html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
		}
		return '';
	}

	/**
	 * Set HTML attribute value.
	 *
	 * @param string $tag   HTML tag.
	 * @param string $name  Attribute name.
	 * @param string $value Value.
	 * @return string
	 */
	private function set_attr( $tag, $name, $value ) {
		$quoted = esc_attr( $value );
		if ( preg_match( '/\s' . preg_quote( $name, '/' ) . '=("|\')(.*?)\1/i', $tag ) ) {
			return preg_replace(
				'/\s' . preg_quote( $name, '/' ) . '=("|\')(.*?)\1/i',
				' ' . $name . '="' . $quoted . '"',
				$tag,
				1
			);
		}

		return preg_replace( '/<img\b/i', '<img ' . $name . '="' . $quoted . '"', $tag, 1 );
	}
}
