<?php
defined( 'ABSPATH' ) || exit;

/** Setup: scan the site, review what was found, try a question, go live. */
class SKYAIH_Wizard {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_post_skyaih_wizard', array( __CLASS__, 'save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function menu() {
		add_submenu_page( 'skymoon-ai-hub', 'Setup', 'Setup', 'manage_options', 'skyaih-setup', array( __CLASS__, 'render' ) );
	}

	private static function url( $step ) {
		return admin_url( 'admin.php?page=skyaih-setup&step=' . (int) $step );
	}

	public static function notice() {
		$screen = get_current_screen();
		if ( ! current_user_can( 'manage_options' ) || SKYAIH_Settings::get()['support_enabled'] || ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Skymoon AI Hub is not live yet.', 'skymoon-ai-hub' ) . ' <a href="' . esc_url( self::url( 1 ) ) . '">' . esc_html__( 'Set it up', 'skymoon-ai-hub' ) . '</a></p></div>';
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'skymoon-ai-hub' ) );
		}
		check_admin_referer( 'skyaih_wizard' );
		$settings = SKYAIH_Settings::get();
		$step     = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 1;

		if ( 1 === $step ) {
			$settings['post_types']   = isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array();
			$settings['notify_email'] = isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '';
			$settings['lead_enabled'] = empty( $_POST['lead_enabled'] ) ? 0 : 1;
			$settings['ai_enabled']   = empty( $_POST['ai_enabled'] ) ? 0 : 1;
			$key = isset( $_POST['skyaih_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['skyaih_api_key'] ) ) : '';
			if ( '' !== $key ) {
				update_option( 'skyaih_api_key', $key, false );
			}
			$next                     = 2;
		} else {
			$settings['support_enabled'] = 1;
			$next                        = 4;
		}
		update_option( 'skyaih_settings', $settings );
		wp_safe_redirect( self::url( $next ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- reading the step and a test question changes nothing.
		$step     = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1;
		$question = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		// phpcs:enable
		// A test can spend paid AI quota, so it must come from this form.
		if ( '' !== $question ) {
			check_admin_referer( 'skyaih_test' );
		}
		$s = SKYAIH_Settings::get();

		SKYAIH_Admin::open( 'skyaih-setup', __( 'Set up your chat', 'skymoon-ai-hub' ), __( 'It reads your website and fills in the chat for you. You can change everything later.', 'skymoon-ai-hub' ) );
		self::steps( $step );
		self::step( $step, $question, $s );
		SKYAIH_Admin::close();
	}

	private static function steps( $current ) {
		$names = array( __( 'Scan your website', 'skymoon-ai-hub' ), __( 'Check what was found', 'skymoon-ai-hub' ), __( 'Try a question', 'skymoon-ai-hub' ), __( 'Go live', 'skymoon-ai-hub' ) );
		echo '<ol class="skyaih-steps">';
		foreach ( $names as $i => $name ) {
			$number = $i + 1;
			$class  = $number === $current ? 'is-current' : ( $number < $current ? 'is-done' : '' );
			echo '<li class="' . esc_attr( $class ) . '"><b>' . (int) $number . '</b>' . esc_html( $name ) . '</li>';
		}
		echo '</ol>';
	}

	private static function step( $step, $question, $s ) {
		if ( 3 === $step ) {
			// phpcs:ignore WordPress.Security.NonceVerification -- reading a result count changes nothing.
			$added = isset( $_GET['added'] ) ? absint( $_GET['added'] ) : 0;
			if ( $added ) {
				/* translators: %d: number of FAQs saved. */
				echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( _n( 'Saved %d answer from your website.', 'Saved %d answers from your website.', $added, 'skymoon-ai-hub' ), $added ) ) . '</p></div>';
			}
			SKYAIH_Admin::card( __( 'Try a question', 'skymoon-ai-hub' ), __( 'Ask what a customer would ask and check the answer.', 'skymoon-ai-hub' ) );
			echo '<form method="get" class="skyaih-inline"><input type="hidden" name="page" value="skyaih-setup"><input type="hidden" name="step" value="3">';
			wp_nonce_field( 'skyaih_test', '_wpnonce', false );
			echo '<input type="text" name="q" value="' . esc_attr( $question ) . '" aria-label="' . esc_attr__( 'Test question', 'skymoon-ai-hub' ) . '" placeholder="' . esc_attr__( 'What would a customer ask?', 'skymoon-ai-hub' ) . '">';
			submit_button( __( 'Test', 'skymoon-ai-hub' ), 'secondary', '', false );
			echo '</form>';
			if ( '' !== $question ) {
				$result = SKYAIH_Search::answer( $question );
				echo '<div class="skyaih-answer"><p><strong>' . esc_html( 'ai' === $result['type'] ? __( 'AI answer', 'skymoon-ai-hub' ) : __( 'Answer from search', 'skymoon-ai-hub' ) ) . '</strong></p><p>' . esc_html( $result['answer'] ) . '</p>';
				$error = get_option( 'skyaih_ai_error' );
				if ( SKYAIH_AI::enabled() && 'search' === $result['type'] && $error ) {
					echo '<p>' . esc_html__( 'AI was not used:', 'skymoon-ai-hub' ) . ' ' . esc_html( $error['message'] ) . '</p>';
				}
				foreach ( $result['sources'] as $source ) {
					echo '<p><a href="' . esc_url( $source['url'] ) . '">' . esc_html( $source['title'] ) . '</a></p>';
				}
				echo '</div><p class="skyaih-muted">' . esc_html__( 'Not the answer you wanted? Add a FAQ with that question.', 'skymoon-ai-hub' ) . '</p>';
			}
			SKYAIH_Admin::end_card();
			echo '<div class="skyaih-actions"><a class="button button-primary" href="' . esc_url( self::url( 4 ) ) . '">' . esc_html__( 'Continue', 'skymoon-ai-hub' ) . '</a></div>';
			return;
		}

		if ( 5 === $step && $s['support_enabled'] ) {
			SKYAIH_Admin::card( __( 'The chat is now live', 'skymoon-ai-hub' ), __( 'Send yourself a test enquiry to check that email arrives.', 'skymoon-ai-hub' ) );
			echo '<div class="skyaih-actions"><a class="button button-primary" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'View your website', 'skymoon-ai-hub' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=skyaih-appearance' ) ) . '">' . esc_html__( 'Change how it looks', 'skymoon-ai-hub' ) . '</a></div>';
			SKYAIH_Admin::end_card();
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification -- choosing which screen to show changes nothing.
		$manual = ! empty( $_GET['manual'] );
		if ( 1 === $step && ! $manual ) {
			self::scan_screen();
			return;
		}
		if ( 2 === $step ) {
			self::review_screen();
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="skyaih_wizard">';
		wp_nonce_field( 'skyaih_wizard' );

		if ( 4 === $step ) {
			echo '<input type="hidden" name="step" value="4">';
			SKYAIH_Admin::card( __( 'Go live', 'skymoon-ai-hub' ), __( 'The chat button will appear on every page of your website.', 'skymoon-ai-hub' ) );
			submit_button( __( 'Show the chat on my website', 'skymoon-ai-hub' ) );
			SKYAIH_Admin::end_card();
		} else {
			echo '<input type="hidden" name="step" value="1">';
			SKYAIH_Admin::card( __( 'Answer from', 'skymoon-ai-hub' ) );
			echo '<div class="skyaih-checks">';
			SKYAIH_Settings::post_type_boxes( 'post_types[]', $s['post_types'] );
			echo '</div>';
			SKYAIH_Admin::end_card();
			SKYAIH_Admin::card( __( 'Enquiries', 'skymoon-ai-hub' ) );
			SKYAIH_Admin::toggle( 'lead_enabled', $s['lead_enabled'], __( 'Let visitors leave their details', 'skymoon-ai-hub' ) );
			echo '<div class="skyaih-field"><label for="skyaih-notify">' . esc_html__( 'Send alerts to', 'skymoon-ai-hub' ) . '</label><input type="email" id="skyaih-notify" name="notify_email" value="' . esc_attr( $s['notify_email'] ? $s['notify_email'] : get_option( 'admin_email' ) ) . '"></div>';
			SKYAIH_Admin::end_card();
			SKYAIH_Admin::card( __( 'AI answers (optional)', 'skymoon-ai-hub' ) );
			SKYAIH_Admin::toggle( 'ai_enabled', $s['ai_enabled'], __( 'Use Google Gemini with my own key', 'skymoon-ai-hub' ) );
			echo '<div class="skyaih-field"><label for="skyaih-key">' . esc_html__( 'Gemini API key', 'skymoon-ai-hub' ) . '</label>';
			SKYAIH_Settings::key_field();
			echo '</div>';
			SKYAIH_Settings::ai_notice();
			SKYAIH_Admin::end_card();
			echo '<div class="skyaih-actions">';
			submit_button( __( 'Continue', 'skymoon-ai-hub' ), 'primary', 'submit', false );
			echo '</div>';
		}
		echo '</form>';
	}

	private static function scan_screen() {
		SKYAIH_Admin::card( __( 'Let the plugin read your website', 'skymoon-ai-hub' ), __( 'It reads your published pages and posts, then works out your phone number, email, opening hours, the questions you already answer on your site, and the colours of your theme. This takes a few seconds. Nothing leaves your website.', 'skymoon-ai-hub' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="skyaih-actions"><input type="hidden" name="action" value="skyaih_scan">';
		wp_nonce_field( 'skyaih_scan' );
		submit_button( __( 'Scan my website', 'skymoon-ai-hub' ), 'primary', 'submit', false );
		if ( SKYAIH_AI::enabled() ) {
			echo '<label class="skyaih-ai-opt"><input type="checkbox" name="use_ai" value="1"> ' . esc_html__( 'Also let AI draft extra answers. This sends the text of your pages to Google Gemini with your own key and counts towards your Gemini usage.', 'skymoon-ai-hub' ) . '</label>';
		}
		echo '</form>';
		if ( ! SKYAIH_AI::enabled() ) {
			echo '<p class="skyaih-muted">' . esc_html__( 'Optional: add a Gemini key under AI answers to let AI draft extra answers too.', 'skymoon-ai-hub' ) . '</p>';
		}
		echo '<p class="skyaih-muted">' . esc_html__( 'Prefer to do it yourself?', 'skymoon-ai-hub' ) . ' <a href="' . esc_url( self::url( 1 ) . '&manual=1' ) . '">' . esc_html__( 'Choose settings by hand', 'skymoon-ai-hub' ) . '</a> · <a href="' . esc_url( admin_url( 'admin.php?page=skyaih-packs' ) ) . '">' . esc_html__( 'Use a starter pack', 'skymoon-ai-hub' ) . '</a></p>';
		SKYAIH_Admin::end_card();
	}

	private static function review_screen() {
		$plan = SKYAIH_Scanner::plan();
		if ( ! $plan ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The scan result has expired.', 'skymoon-ai-hub' ) . '</p></div>';
			self::scan_screen();
			return;
		}
		$packs = SKYAIH_Packs::all();
		$f     = $plan['facts'];
		if ( ! empty( $plan['ai_note'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $plan['ai_note'] ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="skyaih_scan_apply">';
		wp_nonce_field( 'skyaih_scan_apply' );

		/* translators: %d: number of pages read. */
		SKYAIH_Admin::card( __( 'What we found', 'skymoon-ai-hub' ), sprintf( _n( 'We read %d page.', 'We read %d pages.', (int) $plan['read'], 'skymoon-ai-hub' ), (int) $plan['read'] ) );
		echo '<ul class="skyaih-points">';
		echo '<li>' . esc_html__( 'Phone:', 'skymoon-ai-hub' ) . ' ' . esc_html( $f['phones'] ? implode( ', ', $f['phones'] ) : __( 'not found', 'skymoon-ai-hub' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Email:', 'skymoon-ai-hub' ) . ' ' . esc_html( $f['emails'] ? implode( ', ', $f['emails'] ) : __( 'not found', 'skymoon-ai-hub' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Opening hours:', 'skymoon-ai-hub' ) . ' ' . esc_html( $f['hours'] ? $f['hours'][0] : __( 'not found', 'skymoon-ai-hub' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Address:', 'skymoon-ai-hub' ) . ' ' . esc_html( '' !== $f['address'] ? $f['address'] : __( 'not found', 'skymoon-ai-hub' ) ) . '</li>';
		echo '</ul>';
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Your kind of business', 'skymoon-ai-hub' ), __( 'This sets the wording, such as the greeting and notices. Choose "General" to keep it neutral.', 'skymoon-ai-hub' ) );
		echo '<div class="skyaih-field"><select name="pack" aria-label="' . esc_attr__( 'Kind of business', 'skymoon-ai-hub' ) . '"><option value="">' . esc_html__( 'General (keep my current wording)', 'skymoon-ai-hub' ) . '</option>';
		foreach ( $packs as $key => $pack ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $plan['industry'], $key, false ) . '>' . esc_html( $pack['name'] ) . '</option>';
		}
		echo '</select></div>';
		SKYAIH_Admin::end_card();

		if ( $plan['faqs'] ) {
			SKYAIH_Admin::card( __( 'Answers to publish', 'skymoon-ai-hub' ), __( 'Taken from your own website. Untick any you do not want, and edit the wording if you like.', 'skymoon-ai-hub' ) );
			foreach ( $plan['faqs'] as $i => $faq ) {
				echo '<div class="skyaih-faqrow"><label><input type="checkbox" name="faq[' . (int) $i . '][use]" value="1"' . ( empty( $faq['ai'] ) ? ' checked' : '' ) . '> <strong>' . esc_html__( 'Use', 'skymoon-ai-hub' ) . '</strong> <span class="skyaih-muted">' . esc_html( sprintf( /* translators: %s: where the answer came from. */ __( 'from %s', 'skymoon-ai-hub' ), $faq['source'] ) ) . '</span></label>';
				echo '<input type="text" name="faq[' . (int) $i . '][q]" value="' . esc_attr( $faq['q'] ) . '" aria-label="' . esc_attr__( 'Question', 'skymoon-ai-hub' ) . '">';
				echo '<textarea rows="2" name="faq[' . (int) $i . '][a]" aria-label="' . esc_attr__( 'Answer', 'skymoon-ai-hub' ) . '">' . esc_textarea( $faq['a'] ) . '</textarea></div>';
			}
			SKYAIH_Admin::end_card();
		} else {
			SKYAIH_Admin::card( __( 'No ready-made answers found', 'skymoon-ai-hub' ), __( 'That is fine. The chat will still search your pages and posts. You can add FAQs later or pick a starter pack.', 'skymoon-ai-hub' ) );
			SKYAIH_Admin::end_card();
		}

		SKYAIH_Admin::card( __( 'Finishing touches', 'skymoon-ai-hub' ) );
		echo '<div class="skyaih-field"><label for="skyaih-notify">' . esc_html__( 'Send enquiry alerts to', 'skymoon-ai-hub' ) . '</label><input type="email" id="skyaih-notify" name="notify_email" value="' . esc_attr( $plan['email'] ) . '"></div>';
		SKYAIH_Admin::toggle( 'suggest', 1, __( 'Show my best questions as quick buttons in the chat', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'site_name', 1, __( 'Greet visitors with my website name', 'skymoon-ai-hub' ) );
		if ( ! empty( $plan['color'] ) ) {
			echo '<div class="skyaih-field"><label><input type="checkbox" name="colors" value="1" checked> ' . esc_html__( 'Match the chat colours to my theme', 'skymoon-ai-hub' ) . ' <span style="display:inline-block;width:14px;height:14px;border-radius:3px;vertical-align:middle;background:' . esc_attr( $plan['color'][0] ) . '"></span></label></div>';
		}
		SKYAIH_Admin::end_card();

		echo '<div class="skyaih-actions"><a class="button" href="' . esc_url( self::url( 1 ) ) . '">' . esc_html__( 'Back', 'skymoon-ai-hub' ) . '</a> ';
		submit_button( __( 'Save and continue', 'skymoon-ai-hub' ), 'primary', 'submit', false );
		echo '</div></form>';
	}
}
