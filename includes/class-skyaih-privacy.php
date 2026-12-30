<?php
defined( 'ABSPATH' ) || exit;

/** Per-page "do not use" switch and suggested privacy policy wording. */
class SKYAIH_Privacy {

	const EXCLUDE = '_skyaih_exclude';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	public static function meta_box( $post_type ) {
		if ( in_array( $post_type, SKYAIH_Settings::get()['post_types'], true ) ) {
			add_meta_box( 'skyaih_exclude', __( 'Skymoon AI Hub', 'skymoon-ai-hub' ), array( __CLASS__, 'box' ), $post_type, 'side' );
		}
	}

	public static function box( $post ) {
		wp_nonce_field( 'skyaih_exclude', 'skyaih_exclude_nonce' );
		echo '<label><input type="checkbox" name="skyaih_exclude" value="1" ' . checked( get_post_meta( $post->ID, self::EXCLUDE, true ), '1', false ) . '> ' . esc_html__( 'Never use this in chat answers', 'skymoon-ai-hub' ) . '</label>';
	}

	public static function save( $post_id ) {
		$nonce = isset( $_POST['skyaih_exclude_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['skyaih_exclude_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'skyaih_exclude' ) || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( empty( $_POST['skyaih_exclude'] ) ) {
			delete_post_meta( $post_id, self::EXCLUDE );
		} else {
			update_post_meta( $post_id, self::EXCLUDE, '1' );
		}
	}

	/** Membership and similar plugins can hide published posts with this filter. */
	public static function allowed( $post_id ) {
		return '1' !== get_post_meta( $post_id, self::EXCLUDE, true )
			&& (bool) apply_filters( 'skyaih_can_use_post', true, (int) $post_id );
	}

	public static function policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = __( 'If you send an enquiry through the chat, we store your name, contact details, message, the page you sent it from and your consent, and email them to our team. A short-lived scrambled form of your network address is used to limit abuse. If AI answers are turned on, your question and matching text from our website are sent to Google Gemini to write the reply.', 'skymoon-ai-hub' );
		$settings = SKYAIH_Settings::get();
		if ( $settings['audit_enabled'] ) {
			$text .= ' ' . __( 'If you use the free website audit, the address you enter is opened by our server and, when a speed score is shown, sent to Google PageSpeed Insights. The result is saved with your enquiry if you ask for the full report.', 'skymoon-ai-hub' );
		}
		/* translators: %d: number of days. */
		$history = sprintf( __( 'Questions asked in the chat and the replies are stored for %d days, with email addresses and phone numbers hidden.', 'skymoon-ai-hub' ), (int) $settings['history_days'] );
		$text   .= ' ' . ( $settings['history_enabled'] ? $history : __( 'Chat questions are not stored.', 'skymoon-ai-hub' ) );
		wp_add_privacy_policy_content( 'Skymoon AI Hub', wp_kses_post( wpautop( $text ) ) );
	}
}
