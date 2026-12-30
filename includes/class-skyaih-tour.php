<?php
defined( 'ABSPATH' ) || exit;

/**
 * A short guided tour of the plugin screens. It starts once, the first time an
 * administrator opens the dashboard, and can be taken again from the sidebar.
 */
class SKYAIH_Tour {

	const META = 'skyaih_tour_done';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_skyaih_tour_done', array( __CLASS__, 'done' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SKYAIH_FILE ), array( __CLASS__, 'row_links' ) );
	}

	public static function url() {
		return admin_url( 'admin.php?page=skymoon-ai-hub&skyaih_tour=1' );
	}

	public static function row_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=skyaih-setup' ) ) . '">' . esc_html__( 'Set up', 'skymoon-ai-hub' ) . '</a>',
			'<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Take the tour', 'skymoon-ai-hub' ) . '</a>'
		);
		return $links;
	}

	/** @return array<int,array{target:string,title:string,text:string}> */
	private static function steps() {
		$nav = function ( $page ) {
			return '.skyaih-side a[href*="' . $page . '"]';
		};
		return array(
			array(
				'target' => '',
				'title'  => __( 'Welcome to Skymoon AI Hub', 'skymoon-ai-hub' ),
				'text'   => __( 'This one-minute tour shows where everything is. You can skip it at any time.', 'skymoon-ai-hub' ),
			),
			array(
				'target' => $nav( 'skyaih-setup' ),
				'title'  => __( 'Start here: Setup', 'skymoon-ai-hub' ),
				'text'   => __( 'The plugin reads your website and fills in your contact details, opening hours and answers. You check them, then switch the chat on. It takes a few minutes.', 'skymoon-ai-hub' ),
			),
			array(
				'target' => $nav( 'skyaih-appearance' ),
				'title'  => __( 'Make it look like your brand', 'skymoon-ai-hub' ),
				'text'   => __( 'Choose colours, dark or light, your logo, the button style and where it sits. A live preview shows each change.', 'skymoon-ai-hub' ),
			),
			array(
				'target' => $nav( 'post_type=skyaih_faq' ),
				'title'  => __( 'Your own answers', 'skymoon-ai-hub' ),
				'text'   => __( 'Write a question and its answer. The chat always uses these first, so the answer is exactly what you wrote.', 'skymoon-ai-hub' ),
			),
			array(
				'target' => $nav( 'skyaih-ai' ),
				'title'  => __( 'AI answers are optional', 'skymoon-ai-hub' ),
				'text'   => __( 'Without AI, the chat answers from your FAQs and your pages. To add AI, paste your own Google Gemini key here. Google bills you directly, and you choose the style: support, sales or receptionist.', 'skymoon-ai-hub' ),
			),
			array(
				'target' => $nav( 'skyaih-history' ),
				'title'  => __( 'See what people ask', 'skymoon-ai-hub' ),
				'text'   => __( 'Questions the chat could not answer are listed here. Turn each one into a FAQ in one click.', 'skymoon-ai-hub' ),
			),
			array(
				'target' => $nav( 'post_type=skyaih_lead' ),
				'title'  => __( 'Enquiries arrive here', 'skymoon-ai-hub' ),
				'text'   => __( 'When a visitor leaves their details, you get an email and the enquiry is saved here. You can export them as a CSV file.', 'skymoon-ai-hub' ),
			),
			array(
				'target' => '',
				'title'  => __( 'You are ready', 'skymoon-ai-hub' ),
				'text'   => __( 'Open Setup to put your chat live. You can repeat this tour any time from the sidebar.', 'skymoon-ai-hub' ),
			),
		);
	}

	public static function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification -- only decides whether to show a help overlay.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'skymoon-ai-hub' !== $page || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification
		$asked = isset( $_GET['skyaih_tour'] );
		if ( ! $asked && get_user_meta( get_current_user_id(), self::META, true ) ) {
			return;
		}
		wp_enqueue_style( 'skyaih-tour', plugins_url( 'assets/tour.css', SKYAIH_FILE ), array(), SKYAIH_VERSION );
		wp_enqueue_script( 'skyaih-tour', plugins_url( 'assets/tour.js', SKYAIH_FILE ), array(), SKYAIH_VERSION, true );
		wp_localize_script(
			'skyaih-tour',
			'skyaihTour',
			array(
				'steps' => self::steps(),
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'skyaih_tour' ),
				'text'  => array(
					'next'   => __( 'Next', 'skymoon-ai-hub' ),
					'back'   => __( 'Back', 'skymoon-ai-hub' ),
					'skip'   => __( 'Skip tour', 'skymoon-ai-hub' ),
					'finish' => __( 'Finish', 'skymoon-ai-hub' ),
					/* translators: 1: current step number, 2: total number of steps. */
					'step'   => __( 'Step %1$d of %2$d', 'skymoon-ai-hub' ),
				),
			)
		);
	}

	public static function done() {
		check_ajax_referer( 'skyaih_tour', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::META, 1 );
		wp_send_json_success();
	}
}
