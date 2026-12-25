<?php
/**
 * Plugin Name:       SmokyLinks – Internal Link Suggestions
 * Description:       Suggests internal links while you write, adds them with one click, and shows which pages have no internal links pointing to them.
 * Version:           0.2.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            SmokySystems
 * Author URI:        https://www.smokysystems.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smokylinks
 * Domain Path:       /languages
 *
 * @package SmokyLinks
 */

defined( 'ABSPATH' ) || exit;

define( 'SMOKYLINKS_VERSION', '0.2.2' );
define( 'SMOKYLINKS_FILE', __FILE__ );
define( 'SMOKYLINKS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMOKYLINKS_URL', plugin_dir_url( __FILE__ ) );

if ( ! function_exists( 'mb_stripos' ) || ! function_exists( 'mb_strtolower' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'SmokyLinks needs the PHP mbstring extension. Please ask your host to enable it.', 'smokylinks' ) . '</p></div>';
		}
	);
	return;
}

require_once SMOKYLINKS_DIR . 'includes/class-smokylinks-languages.php';
require_once SMOKYLINKS_DIR . 'includes/class-smokylinks-index.php';
require_once SMOKYLINKS_DIR . 'includes/class-smokylinks-suggest.php';
require_once SMOKYLINKS_DIR . 'includes/class-smokylinks-rest.php';
require_once SMOKYLINKS_DIR . 'includes/class-smokylinks-admin.php';

register_activation_hook( __FILE__, array( 'SmokyLinks_Index', 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		SmokyLinks_Languages::init();
		SmokyLinks_Index::init();
		SmokyLinks_REST::init();
		SmokyLinks_Admin::init();
	}
);
