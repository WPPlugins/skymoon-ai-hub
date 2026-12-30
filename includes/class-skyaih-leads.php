<?php
defined( 'ABSPATH' ) || exit;

/** Sales module: stores enquiries, notifies the owner, supports WordPress privacy tools. */
class SKYAIH_Leads {

	const TYPE = 'skyaih_lead';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::TYPE, array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post_' . self::TYPE, array( __CLASS__, 'save_status' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filters' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_list' ) );
		add_action( 'admin_post_skyaih_export', array( __CLASS__, 'csv' ) );
		add_filter( 'post_date_column_status', function ( $status, $post ) {
			return self::TYPE === $post->post_type ? __( 'Received', 'skymoon-ai-hub' ) : $status;
		}, 10, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'states' ), 10, 2 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	public static function register() {
		// Leads hold personal data, so only administrators may see them.
		$admin = 'manage_options';
		register_post_type( self::TYPE, array(
			'labels'       => array(
				'name'          => __( 'Leads', 'skymoon-ai-hub' ),
				'singular_name' => __( 'Lead', 'skymoon-ai-hub' ),
				'edit_item'     => __( 'Lead', 'skymoon-ai-hub' ),
				'not_found'     => __( 'No leads yet.', 'skymoon-ai-hub' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => 'skymoon-ai-hub',
			'supports'     => array( 'title' ),
			'map_meta_cap' => false,
			'capabilities' => array(
				'edit_post'          => $admin,
				'read_post'          => $admin,
				'delete_post'        => $admin,
				'edit_posts'         => $admin,
				'edit_others_posts'  => $admin,
				'publish_posts'      => $admin,
				'read_private_posts' => $admin,
				'delete_posts'       => $admin,
				'create_posts'       => 'do_not_allow',
			),
		) );
	}

	/** @param array $lead Already validated: name, email, phone, message, page, consent. */
	public static function create( array $lead ) {
		$id = wp_insert_post( wp_slash( array(
			'post_type'    => self::TYPE,
			'post_status'  => 'private',
			'post_title'   => $lead['name'],
			'post_content' => $lead['message'],
		) ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		foreach ( array( 'email', 'phone', 'page', 'consent' ) as $key ) {
			update_post_meta( $id, "_skyaih_{$key}", wp_slash( $lead[ $key ] ) );
		}
		update_post_meta( $id, '_skyaih_mailed', self::notify( $lead ) ? 'yes' : 'no' );
		return $id;
	}

	private static function notify( array $lead ) {
		$settings = SKYAIH_Settings::get();
		$to       = $settings['notify_email'] ? $settings['notify_email'] : get_option( 'admin_email' );
		$body     = "Name: {$lead['name']}\nEmail: {$lead['email']}\nPhone: {$lead['phone']}\nPage: {$lead['page']}\n\n{$lead['message']}\n";
		$headers  = $lead['email'] ? array( 'Reply-To: ' . $lead['email'] ) : array();
		/* translators: %s: visitor's name. */
		return (bool) wp_mail( $to, sprintf( __( 'New enquiry from your website: %s', 'skymoon-ai-hub' ), $lead['name'] ), $body, $headers );
	}

	public static function columns() {
		return array(
			'cb'      => '<input type="checkbox">',
			'title'   => __( 'Name', 'skymoon-ai-hub' ),
			'contact' => __( 'Contact', 'skymoon-ai-hub' ),
			'message' => __( 'Message', 'skymoon-ai-hub' ),
			'status'  => __( 'Status', 'skymoon-ai-hub' ),
			'mailed'  => __( 'Email alert', 'skymoon-ai-hub' ),
			'date'    => __( 'Date', 'skymoon-ai-hub' ),
		);
	}

	public static function column( $column, $id ) {
		if ( 'contact' === $column ) {
			echo esc_html( trim( get_post_meta( $id, '_skyaih_email', true ) . ' ' . get_post_meta( $id, '_skyaih_phone', true ) ) );
		} elseif ( 'message' === $column ) {
			echo esc_html( wp_trim_words( get_post_field( 'post_content', $id ), 20 ) );
		} elseif ( 'status' === $column ) {
			echo esc_html( self::status_label( $id ) );
		} elseif ( 'mailed' === $column ) {
			echo 'yes' === get_post_meta( $id, '_skyaih_mailed', true ) ? esc_html__( 'Sent', 'skymoon-ai-hub' ) : esc_html__( 'Not sent', 'skymoon-ai-hub' );
		}
	}

	/** Every lead is stored as private, so WordPress's "Private" label says nothing. */
	public static function states( $states, $post ) {
		return self::TYPE === $post->post_type ? array() : $states;
	}

	public static function statuses() {
		return array(
			'new'       => __( 'New', 'skymoon-ai-hub' ),
			'contacted' => __( 'Contacted', 'skymoon-ai-hub' ),
			'won'       => __( 'Won', 'skymoon-ai-hub' ),
			'closed'    => __( 'Closed', 'skymoon-ai-hub' ),
		);
	}

	public static function status( $id ) {
		$status = get_post_meta( $id, '_skyaih_status', true );
		return isset( self::statuses()[ $status ] ) ? $status : 'new';
	}

	public static function status_label( $id ) {
		return self::statuses()[ self::status( $id ) ];
	}

	/** Leads saved before statuses existed have none, and count as new. */
	public static function status_query( $status ) {
		$query = array( array( 'key' => '_skyaih_status', 'value' => $status ) );
		if ( 'new' === $status ) {
			$query = array( 'relation' => 'OR', $query[0], array( 'key' => '_skyaih_status', 'compare' => 'NOT EXISTS' ) );
		}
		return $query;
	}

	public static function status_box( $post ) {
		wp_nonce_field( 'skyaih_status', 'skyaih_status_nonce' );
		echo '<select name="skyaih_status" aria-label="' . esc_attr__( 'Status', 'skymoon-ai-hub' ) . '">';
		foreach ( self::statuses() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( self::status( $post->ID ), $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p>' . esc_html__( 'Press Update to save.', 'skymoon-ai-hub' ) . '</p>';
	}

	public static function save_status( $id ) {
		$nonce = isset( $_POST['skyaih_status_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['skyaih_status_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'skyaih_status' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$status = isset( $_POST['skyaih_status'] ) ? sanitize_key( wp_unslash( $_POST['skyaih_status'] ) ) : '';
		if ( isset( self::statuses()[ $status ] ) ) {
			update_post_meta( $id, '_skyaih_status', $status );
		}
	}

	private static function chosen_status() {
		// phpcs:ignore WordPress.Security.NonceVerification -- filtering a list changes nothing.
		$status = isset( $_GET['skyaih_status_filter'] ) ? sanitize_key( wp_unslash( $_GET['skyaih_status_filter'] ) ) : '';
		return isset( self::statuses()[ $status ] ) ? $status : '';
	}

	public static function filters( $post_type ) {
		if ( self::TYPE !== $post_type ) {
			return;
		}
		echo '<select name="skyaih_status_filter" aria-label="' . esc_attr__( 'Status', 'skymoon-ai-hub' ) . '"><option value="">' . esc_html__( 'All statuses', 'skymoon-ai-hub' ) . '</option>';
		foreach ( self::statuses() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( self::chosen_status(), $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=skyaih_export' ), 'skyaih_export' );
		echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Export all as CSV', 'skymoon-ai-hub' ) . '</a>';
	}

	public static function filter_list( $query ) {
		if ( is_admin() && $query->is_main_query() && self::TYPE === $query->get( 'post_type' ) && self::chosen_status() ) {
			$query->set( 'meta_query', self::status_query( self::chosen_status() ) );
		}
	}

	/** Spreadsheet programs run cells that start like a formula, and visitors write these cells. */
	public static function safe_cell( $value ) {
		return preg_match( '/^\s*[=+\-@]|^[\t\r]/', (string) $value ) ? "'" . $value : (string) $value;
	}

	public static function csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'skymoon-ai-hub' ) );
		}
		check_admin_referer( 'skyaih_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="leads-' . wp_date( 'Y-m-d' ) . '.csv"' );
		// phpcs:disable WordPress.WP.AlternativeFunctions -- writes straight to the download, no file is created.
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Date', 'Status', 'Name', 'Email', 'Phone', 'Message', 'Sent from', 'Consent given' ), ',', '"', '' );
		$page = 1;
		do {
			$posts = get_posts( array( 'post_type' => self::TYPE, 'post_status' => 'any', 'numberposts' => 200, 'paged' => $page++ ) );
			foreach ( $posts as $post ) {
				$row = array_merge( array( get_the_date( 'Y-m-d H:i', $post ), self::status_label( $post->ID ) ), array_values( self::fields( $post ) ) );
				fputcsv( $out, array_map( array( __CLASS__, 'safe_cell' ), $row ), ',', '"', '' );
			}
		} while ( 200 === count( $posts ) );
		fclose( $out );
		// phpcs:enable
		exit;
	}

	public static function meta_box() {
		add_meta_box( 'skyaih_status', __( 'Status', 'skymoon-ai-hub' ), array( __CLASS__, 'status_box' ), self::TYPE, 'side', 'high' );
		add_meta_box( 'skyaih_lead', __( 'Enquiry', 'skymoon-ai-hub' ), array( __CLASS__, 'details' ), self::TYPE, 'normal' );
	}

	public static function details( $post ) {
		foreach ( self::fields( $post ) as $label => $value ) {
			echo '<p><strong>' . esc_html( $label ) . ':</strong><br>' . nl2br( esc_html( $value ) ) . '</p>';
		}
	}

	private static function fields( $post ) {
		return array(
			'Name'          => $post->post_title,
			'Email'         => get_post_meta( $post->ID, '_skyaih_email', true ),
			'Phone'         => get_post_meta( $post->ID, '_skyaih_phone', true ),
			'Message'       => $post->post_content,
			'Sent from'     => get_post_meta( $post->ID, '_skyaih_page', true ),
			'Consent given' => get_post_meta( $post->ID, '_skyaih_consent', true ),
		);
	}

	private static function by_email( $email ) {
		// Runs only when an administrator exports or erases one person's data.
		return get_posts( array(
			'post_type'   => self::TYPE,
			'post_status' => 'any',
			'numberposts' => 100,
			'meta_key'    => '_skyaih_email', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		) );
	}

	public static function exporters( $exporters ) {
		$exporters['skymoon-ai-hub'] = array( 'exporter_friendly_name' => 'Skymoon AI Hub leads', 'callback' => array( __CLASS__, 'export' ) );
		return $exporters;
	}

	public static function export( $email ) {
		$items = array();
		foreach ( self::by_email( $email ) as $post ) {
			$data = array();
			foreach ( self::fields( $post ) as $name => $value ) {
				$data[] = array( 'name' => $name, 'value' => $value );
			}
			$items[] = array( 'group_id' => 'skyaih_leads', 'group_label' => 'Website enquiries', 'item_id' => "skyaih-{$post->ID}", 'data' => $data );
		}
		return array( 'data' => $items, 'done' => true );
	}

	public static function erasers( $erasers ) {
		$erasers['skymoon-ai-hub'] = array( 'eraser_friendly_name' => 'Skymoon AI Hub leads', 'callback' => array( __CLASS__, 'erase' ) );
		return $erasers;
	}

	public static function erase( $email ) {
		$posts = self::by_email( $email );
		foreach ( $posts as $post ) {
			wp_delete_post( $post->ID, true );
		}
		return array( 'items_removed' => (bool) $posts, 'items_retained' => false, 'messages' => array(), 'done' => count( $posts ) < 100 );
	}
}
