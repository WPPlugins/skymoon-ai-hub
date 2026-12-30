<?php
defined( 'ABSPATH' ) || exit;

// The questions live in the plugin's own table, so direct queries are expected. The only
// interpolated value is the table name, built from the site's prefix; values use prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * Daily counts (no text, always kept for 30 days) and, only if the owner turns it
 * on, the questions and answers themselves, deleted automatically.
 */
class SKYAIH_History {

	const CRON     = 'skyaih_daily';
	const MAX_ROWS = 5000;
	const DB_VERSION = '2';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'setup' ) );
		add_action( self::CRON, array( __CLASS__, 'purge' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'faq_published' ), 10, 3 );
		add_action( 'admin_post_skyaih_dismiss', array( __CLASS__, 'dismiss' ) );
		add_action( 'admin_post_skyaih_clear', array( __CLASS__, 'clear' ) );
		register_deactivation_hook( SKYAIH_FILE, array( __CLASS__, 'unschedule' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'skyaih_questions';
	}

	public static function setup() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		// Checked here because updating a plugin does not run its activation hook.
		if ( self::DB_VERSION === get_option( 'skyaih_db' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		// A failed query must not print anything into the page; it is tried again on the next request.
		$quiet = $wpdb->suppress_errors( true );
		// The index is kept under 767 bytes (utf8mb4) for older InnoDB settings.
		dbDelta( "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			session varchar(32) NOT NULL DEFAULT '',
			question varchar(300) NOT NULL DEFAULT '',
			norm varchar(190) NOT NULL DEFAULT '',
			answer text NOT NULL,
			type varchar(10) NOT NULL DEFAULT '',
			page varchar(300) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created (created),
			KEY type_norm (type,norm(180))
		) {$charset};" );
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		$wpdb->suppress_errors( $quiet );
		if ( $found === $table ) {
			update_option( 'skyaih_db', self::DB_VERSION );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function record( $question, array $result, $session, $page ) {
		$type  = in_array( $result['type'], array( 'faq', 'search', 'ai', 'none' ), true ) ? $result['type'] : 'none';
		$stats = get_option( 'skyaih_stats', array() );
		$today = wp_date( 'Y-m-d' );
		if ( ! isset( $stats[ $today ] ) ) {
			$stats[ $today ] = array( 'faq' => 0, 'search' => 0, 'ai' => 0, 'none' => 0 );
			krsort( $stats );
			$stats = array_slice( $stats, 0, 30, true );
		}
		++$stats[ $today ][ $type ];
		update_option( 'skyaih_stats', $stats, false );

		if ( ! SKYAIH_Settings::get()['history_enabled'] ) {
			return;
		}
		global $wpdb;
		$question = SKYAIH_Text::mask( $question );
		$wpdb->insert( self::table(), array(
			'created'  => current_time( 'mysql', true ),
			'session'  => substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $session ) ), 0, 32 ),
			'question' => $question,
			'norm'     => SKYAIH_Text::normalise( $question ),
			'answer'   => SKYAIH_Text::mask( $result['answer'], false ),
			'type'     => $type,
			// The query string can carry personal data, so only the address of the page is kept.
			'page'     => substr( esc_url_raw( strtok( (string) $page, '?#' ) ), 0, 300 ),
		) );
		if ( 0 === $wpdb->insert_id % 100 ) {
			self::purge();
		}
	}

	public static function purge() {
		global $wpdb;
		$table = self::table();
		$days  = (int) SKYAIH_Settings::get()['history_days'];
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		$oldest = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY id DESC LIMIT 1 OFFSET %d", self::MAX_ROWS ) );
		if ( $oldest ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id <= %d", $oldest ) );
		}
	}

	public static function unanswered( $limit = 50 ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT norm, MAX(question) AS question, COUNT(*) AS times, MAX(created) AS last FROM {$table} WHERE type = 'none' GROUP BY norm ORDER BY times DESC, last DESC LIMIT %d", $limit ) );
	}

	public static function latest( $limit, $offset ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", $limit, $offset ) );
	}

	public static function count() {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	private static function forget( $norm ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'type' => 'none', 'norm' => $norm ) );
	}

	/** A question stops being "unanswered" once a FAQ with the same wording is published. */
	public static function faq_published( $new_status, $old_status, $post ) {
		if ( 'publish' === $new_status && 'skyaih_faq' === $post->post_type ) {
			self::forget( SKYAIH_Text::normalise( $post->post_title ) );
		}
	}

	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=skyaih-history' ) );
		exit;
	}

	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'skymoon-ai-hub' ) );
		}
		check_admin_referer( 'skyaih_dismiss' );
		self::forget( isset( $_POST['norm'] ) ? sanitize_text_field( wp_unslash( $_POST['norm'] ) ) : '' );
		self::back();
	}

	public static function clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'skymoon-ai-hub' ) );
		}
		check_admin_referer( 'skyaih_clear' );
		global $wpdb;
		$table = self::table();
		$wpdb->query( "DELETE FROM {$table}" );
		self::back();
	}
}
