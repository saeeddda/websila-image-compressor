<?php
/**
 * Plugin Name:       Websila Image Compressor
 * Plugin URI:        https://websila.ir
 * Description:       بهینه‌سازی خودکار تصاویر قبل از ثبت در Media Library — Resize، Compression، WebP، AVIF، صف پردازش و حذف EXIF.
 * Version:           2.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Websila
 * Author URI:        https://websila.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       websila-image-compressor
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WSIC_VERSION', '2.0.1' );
define( 'WSIC_PLUGIN_FILE', __FILE__ );
define( 'WSIC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WSIC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WSIC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once WSIC_PLUGIN_DIR . 'includes/class-plugin.php';

/**
 * Initialize the plugin.
 *
 * @return WSIC_Plugin
 */
function wsic() {
	return WSIC_Plugin::instance();
}

wsic();
