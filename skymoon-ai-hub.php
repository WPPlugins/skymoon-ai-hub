<?php
/**
 * Plugin Name: Skymoon AI Hub – Chatbot & Lead Capture
 * Description: A chat widget that answers visitor questions from your own site content and FAQs.
 * Version:     1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      Skymoon Infotech
 * Author URI:  https://skymooninfotech.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: skymoon-ai-hub
 */

defined( 'ABSPATH' ) || exit;

define( 'SKYAIH_VERSION', '1.0.0' );
define( 'SKYAIH_FILE', __FILE__ );
define( 'SKYAIH_DIR', plugin_dir_path( __FILE__ ) );

foreach ( array( 'settings', 'admin', 'text', 'faqs', 'search', 'ai', 'privacy', 'leads', 'history', 'audit', 'packs', 'scanner', 'dashboard', 'wizard', 'tour', 'rest', 'widget' ) as $skyaih_part ) {
	require_once SKYAIH_DIR . "includes/class-skyaih-{$skyaih_part}.php";
}

SKYAIH_Settings::init();
SKYAIH_Admin::init();
SKYAIH_FAQs::init();
SKYAIH_Privacy::init();
SKYAIH_Leads::init();
SKYAIH_History::init();
SKYAIH_Wizard::init();
SKYAIH_Tour::init();
SKYAIH_Packs::init();
SKYAIH_Scanner::init();
SKYAIH_REST::init();
SKYAIH_Widget::init();
