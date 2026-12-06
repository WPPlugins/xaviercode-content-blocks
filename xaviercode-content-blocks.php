<?php
/**
 * Plugin Name: Xaviercode AI-Friendly Content Blocks
 * Description: Editor blocks that make a page easy for people, search engines and AI assistants to read: a short summary, a comparison table and a breadcrumb trail, each also a shortcode. Also keeps pages made with Otter Blocks' layout blocks showing after Otter is switched off.
 * Version: 0.6.9
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: xaviercode
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: xaviercode-content-blocks
 * Domain Path: /languages
 *
 * @package Xaviercode_Content_Blocks
 */

defined( 'ABSPATH' ) || exit;

define( 'XAVIERCODE_CONTENT_BLOCKS_VERSION', '0.6.9' );
define( 'XAVIERCODE_CONTENT_BLOCKS_FILE', __FILE__ );
define( 'XAVIERCODE_CONTENT_BLOCKS_DIR', plugin_dir_path( __FILE__ ) );

require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-summary.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-table.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-breadcrumb.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-legacy.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-legacy-convert.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-legacy-css.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-legacy-conditions.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-otter.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-otter-admin.php';
require_once XAVIERCODE_CONTENT_BLOCKS_DIR . 'includes/class-xaviercode-content-blocks-reading.php';

Xaviercode_Content_Blocks::init();
Xaviercode_Content_Blocks_Legacy::init();
Xaviercode_Content_Blocks_Legacy_Convert::init();
Xaviercode_Content_Blocks_Reading::init(); // Reading options for visitors: off until switched on (Settings > Reading).

// Translations: WordPress loads them from translate.wordpress.org by itself (WordPress.org edition).
