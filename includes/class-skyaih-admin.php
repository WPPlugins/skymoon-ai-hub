<?php
defined( 'ABSPATH' ) || exit;

/** The shared layout of the plugin's admin screens: sidebar, page header and cards. */
class SKYAIH_Admin {

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'list_sidebar' ) );
		add_filter( 'views_edit-skyaih_faq', array( __CLASS__, 'list_intro' ) );
		add_filter( 'views_edit-skyaih_lead', array( __CLASS__, 'list_intro' ) );
	}

	private static function pages() {
		return array(
			'skymoon-ai-hub'    => array( __( 'Dashboard', 'skymoon-ai-hub' ), 'dashboard', 'admin.php?page=skymoon-ai-hub' ),
			'skyaih-general'    => array( __( 'General', 'skymoon-ai-hub' ), 'admin-settings', 'admin.php?page=skyaih-general' ),
			'skyaih-appearance' => array( __( 'Appearance', 'skymoon-ai-hub' ), 'art', 'admin.php?page=skyaih-appearance' ),
			'skyaih-ai'         => array( __( 'AI answers', 'skymoon-ai-hub' ), 'superhero-alt', 'admin.php?page=skyaih-ai' ),
			'skyaih-history'    => array( __( 'Conversations', 'skymoon-ai-hub' ), 'format-chat', 'admin.php?page=skyaih-history' ),
			'skyaih-packs'      => array( __( 'Starter packs', 'skymoon-ai-hub' ), 'category', 'admin.php?page=skyaih-packs' ),
			'faqs'              => array( __( 'FAQs', 'skymoon-ai-hub' ), 'editor-help', 'edit.php?post_type=skyaih_faq' ),
			'leads'             => array( __( 'Leads', 'skymoon-ai-hub' ), 'groups', 'edit.php?post_type=skyaih_lead' ),
			'skyaih-setup'      => array( __( 'Setup', 'skymoon-ai-hub' ), 'yes-alt', 'admin.php?page=skyaih-setup' ),
		);
	}

	/** Which of our screens is open: a page slug, "faqs", "leads" or nothing. */
	private static function current() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->post_type, array( 'skyaih_faq', 'skyaih_lead' ), true ) ) {
			return 'skyaih_faq' === $screen->post_type ? 'faqs' : 'leads';
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- only decides which files to load.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return isset( self::pages()[ $page ] ) ? $page : '';
	}

	public static function body_class( $classes ) {
		$page = self::current();
		return $page && ! in_array( $page, array( 'faqs', 'leads' ), true ) ? $classes . ' skyaih-screen' : $classes;
	}

	/** The FAQ and Lead screens are WordPress's own; this gives them the same sidebar as ours. */
	public static function list_sidebar() {
		$current = self::current();
		$screen  = get_current_screen();
		// The block editor fills the whole window, so it is left alone.
		if ( ! in_array( $current, array( 'faqs', 'leads' ), true ) || ( $screen && $screen->is_block_editor() ) ) {
			return;
		}
		echo '<div class="skyaih-listside">';
		self::sidebar( $current );
		echo '</div>';
	}

	/** Adds the line under the title and the live badge, then leaves the list filters as they were. */
	public static function list_intro( $views ) {
		$text = 'faqs' === self::current()
			? __( 'Your own questions and answers. The chat uses these first.', 'skymoon-ai-hub' )
			: __( 'People who left their details in the chat.', 'skymoon-ai-hub' );
		echo '<div class="skyaih-intro"><p>' . esc_html( $text ) . '</p>';
		self::pill();
		echo '</div>';
		return $views;
	}

	private static function sidebar( $current ) {
		echo '<nav class="skyaih-side"><div class="skyaih-brand"><span class="skyaih-logo"><img src="' . esc_url( plugins_url( 'assets/mark.svg', SKYAIH_FILE ) ) . '" alt=""></span><span>Skymoon AI Hub';
		echo '<a class="skyaih-by" href="https://skymooninfotech.com" target="_blank" rel="noopener">' . esc_html__( 'by Skymoon Infotech', 'skymoon-ai-hub' ) . '</a></span></div>';
		foreach ( self::pages() as $slug => $page ) {
			echo '<a class="skyaih-nav' . ( $slug === $current ? ' is-active" aria-current="page' : '' ) . '" href="' . esc_url( admin_url( $page[2] ) ) . '"><span class="dashicons dashicons-' . esc_attr( $page[1] ) . '"></span>' . esc_html( $page[0] ) . '</a>';
		}
		echo '<div class="skyaih-version"><a href="' . esc_url( SKYAIH_Tour::url() ) . '">' . esc_html__( 'Take the tour', 'skymoon-ai-hub' ) . '</a><span>' . esc_html( 'v' . SKYAIH_VERSION ) . '</span></div></nav>';
	}

	private static function pill() {
		$live = SKYAIH_Settings::get()['support_enabled'];
		echo '<span class="skyaih-pill' . ( $live ? ' is-live' : '' ) . '">' . esc_html( $live ? __( 'Chat is live', 'skymoon-ai-hub' ) : __( 'Chat is off', 'skymoon-ai-hub' ) ) . '</span>';
	}

	/** The menu icon is the same mark as the sidebar, painted in the menu's own colours. */
	private static function menu_icon_css() {
		$url = esc_url_raw( plugins_url( 'assets/mark.svg', SKYAIH_FILE ) );
		return '#adminmenu .toplevel_page_skymoon-ai-hub .wp-menu-image{background-color:#a7aaad;-webkit-mask:url(' . $url . ') center/20px no-repeat;mask:url(' . $url . ') center/20px no-repeat}'
			. '#adminmenu .toplevel_page_skymoon-ai-hub:hover .wp-menu-image,#adminmenu .toplevel_page_skymoon-ai-hub.wp-has-current-submenu .wp-menu-image{background-color:#fff}'
			. '#adminmenu .toplevel_page_skymoon-ai-hub .wp-menu-image:before{content:none}';
	}

	public static function enqueue() {
		wp_register_style( 'skyaih-menu', false, array(), SKYAIH_VERSION );
		wp_enqueue_style( 'skyaih-menu' );
		wp_add_inline_style( 'skyaih-menu', self::menu_icon_css() );
		$page = self::current();
		if ( ! $page ) {
			return;
		}
		wp_enqueue_style( 'skyaih-admin', plugins_url( 'assets/admin.css', SKYAIH_FILE ), array( 'dashicons' ), SKYAIH_VERSION );
		if ( 'skyaih-appearance' !== $page ) {
			return;
		}
		wp_enqueue_media(); // For choosing a logo.
		// The preview runs the same script visitors get, so it cannot drift from the real chat.
		wp_register_script( 'skyaih-widget', plugins_url( 'assets/widget.js', SKYAIH_FILE ), array(), SKYAIH_VERSION, true );
		wp_localize_script( 'skyaih-widget', 'skyaihPreviewBase', SKYAIH_Widget::config( SKYAIH_Settings::get() ) );
		wp_enqueue_script( 'skyaih-admin', plugins_url( 'assets/admin.js', SKYAIH_FILE ), array( 'skyaih-widget' ), SKYAIH_VERSION, true );
	}

	public static function open( $current, $title, $description ) {
		echo '<div class="skyaih-app">';
		self::sidebar( $current );
		echo '<main class="skyaih-main">';
		echo '<header class="skyaih-header"><div><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $description ) . '</p></div>';
		self::pill();
		echo '</header>';
		// WordPress moves notices to just after this marker.
		echo '<hr class="wp-header-end">';
		settings_errors();
	}

	public static function close() {
		echo '</main></div>';
	}

	public static function card( $title, $description = '' ) {
		echo '<section class="skyaih-card"><h2>' . esc_html( $title ) . '</h2>';
		if ( $description ) {
			echo '<p class="skyaih-muted">' . esc_html( $description ) . '</p>';
		}
	}

	public static function end_card() {
		echo '</section>';
	}

	public static function toggle( $name, $checked, $label ) {
		echo '<label class="skyaih-toggle"><input type="checkbox" role="switch" name="' . esc_attr( $name ) . '" value="1" ' . checked( $checked, 1, false ) . '><span>' . esc_html( $label ) . '</span></label>';
	}

	public static function field( $key, $label, $value, $type = 'text', $help = '', $attributes = array() ) {
		$id = 'skyaih-' . $key;
		echo '<div class="skyaih-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		$extra = '';
		foreach ( $attributes as $name => $attribute ) {
			$extra .= ' ' . sanitize_key( $name ) . '="' . esc_attr( $attribute ) . '"';
		}
		if ( 'textarea' === $type ) {
			// phpcs:ignore WordPress.Security.EscapeOutput -- $extra is escaped above.
			echo '<textarea rows="4" id="' . esc_attr( $id ) . '" name="skyaih_settings[' . esc_attr( $key ) . ']"' . $extra . '>' . esc_textarea( $value ) . '</textarea>';
		} else {
			// phpcs:ignore WordPress.Security.EscapeOutput -- $extra is escaped above.
			echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="skyaih_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"' . $extra . '>';
		}
		if ( $help ) {
			echo '<p class="skyaih-muted">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}
}
