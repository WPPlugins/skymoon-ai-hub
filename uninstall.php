<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Settings and the API key always go. Leads and FAQs go only if the owner asked. */
function skyaih_uninstall_site() {
	$settings = get_option( 'skyaih_settings', array() );
	if ( ! empty( $settings['delete_data'] ) ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the post types are not registered during uninstall.
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('skyaih_lead','skyaih_faq')" );
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
		delete_post_meta_by_key( '_skyaih_exclude' );
	}
	// Saved conversations are short-lived personal data, so they never outlive the plugin.
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}skyaih_questions" );
	wp_clear_scheduled_hook( 'skyaih_daily' );
	foreach ( array( 'skyaih_settings', 'skyaih_api_key', 'skyaih_psi_key', 'skyaih_usage', 'skyaih_ai_error', 'skyaih_stats', 'skyaih_db' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'skyaih_ai_paused' );
	// Audit reports and rate-limit counters are short-lived, but are removed too.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_skyaih\\_%' OR option_name LIKE '\\_transient\\_timeout\\_skyaih\\_%'" );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $skyaih_site ) {
		switch_to_blog( $skyaih_site );
		skyaih_uninstall_site();
		restore_current_blog();
	}
} else {
	skyaih_uninstall_site();
}
