<?php
defined( 'ABSPATH' ) || exit;

/**
 * Starter packs: ready-made wording and draft FAQs for common businesses.
 * Applying a pack changes the chat wording only. FAQs are saved as drafts,
 * because they contain [brackets] the owner must fill in before they go live.
 */
class SKYAIH_Packs {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_post_skyaih_pack', array( __CLASS__, 'apply' ) );
	}

	public static function menu() {
		add_submenu_page( 'skymoon-ai-hub', 'Starter packs', 'Starter packs', 'manage_options', 'skyaih-packs', array( __CLASS__, 'render' ) );
	}

	/** @return array<string,array> */
	public static function all() {
		return array(
			'clinic' => array(
				'name'     => __( 'Clinic or healthcare', 'skymoon-ai-hub' ),
				'summary'  => __( 'For clinics, dentists, hospitals and therapists. Adds a safety message for medical emergencies and a notice that the chat gives no medical advice.', 'skymoon-ai-hub' ),
				'settings' => array(
					'title'          => 'Ask the clinic',
					'greeting'       => 'Hello! I can help with appointments, timings and our services. What would you like to know?',
					'suggestions'    => "How do I book an appointment?\nWhat are your opening hours?\nWhich services do you offer?\nWhere are you located?",
					'popup_text'     => 'Need to book a visit? Ask me.',
					'no_answer'      => 'I could not find that. Please request a callback and our team will help you.',
					'consent_text'   => 'I agree to be contacted about my appointment or enquiry.',
					'disclaimer'     => 'This chat cannot give medical advice. Do not share health details here.',
					'emergency_text' => 'This sounds urgent. Please call your local emergency number or go to the nearest hospital now. This chat cannot give medical advice.',
					'color'          => '#0369a1',
					'color2'         => '#0f766e',
				),
				'faqs'     => array(
					'How do I book an appointment?'   => 'You can request a callback here in the chat, or call us on [phone number]. We will confirm a time that suits you.',
					'What are your opening hours?'    => 'We are open [days] from [opening time] to [closing time]. We are closed on [holidays].',
					'Which services do you offer?'    => 'We offer [list your main services or specialities]. Ask us if you cannot see what you need.',
					'Where are you located?'          => 'We are at [full address]. Parking: [parking details]. Nearest landmark: [landmark].',
					'Do you accept health insurance?' => 'We accept [insurance providers]. Please bring your card and photo ID to your visit.',
					'How much is a consultation?'     => 'A first consultation costs [fee]. Other treatments are priced after your examination.',
					'What should I bring to my first visit?' => 'Please bring a photo ID, your insurance card, any previous reports and a list of your current medicines.',
				),
			),
			'legal'  => array(
				'name'     => __( 'Law firm or consultant', 'skymoon-ai-hub' ),
				'summary'  => __( 'For lawyers, accountants and advisers. Adds a "general information, not advice" notice and a consent line that contact does not create a client relationship.', 'skymoon-ai-hub' ),
				'settings' => array(
					'title'          => 'Ask our team',
					'greeting'       => 'Hello! I can tell you about our practice areas, fees and how to arrange a consultation.',
					'suggestions'    => "What areas do you practise?\nHow do I book a consultation?\nHow much do you charge?\nWhere is your office?",
					'popup_text'     => 'Want to talk to us? Ask me how.',
					'no_answer'      => 'I could not find that. Please leave your details and one of our team will get back to you.',
					'consent_text'   => 'I agree to be contacted. I understand that contacting the firm does not create a lawyer-client relationship.',
					'disclaimer'     => 'General information only, not legal advice. Do not share confidential details here.',
					'emergency_text' => '',
					'color'          => '#1e293b',
					'color2'         => '#475569',
				),
				'faqs'     => array(
					'What areas do you practise?'      => 'We act in [list your practice areas]. If your matter is not listed, please ask and we will tell you whether we can help.',
					'How do I book a consultation?'    => 'Request a callback here in the chat or call [phone number]. A first consultation lasts about [duration] and costs [fee or "nothing"].',
					'How much do you charge?'          => 'Our fees depend on the matter. We charge [fixed fee, hourly rate or both] and will give you a written estimate before we start.',
					'Is what I tell you kept confidential?' => '[Describe how you protect client confidentiality.] Please do not put confidential details into this chat; wait for a consultation.',
					'What should I bring to the first meeting?' => 'Please bring a photo ID and any documents about your matter, such as contracts, letters, notices or court papers.',
					'Where is your office?'            => 'Our office is at [full address]. We are open [days and hours], and also offer meetings by [phone or video].',
				),
			),
			'home'   => array(
				'name'     => __( 'Home services', 'skymoon-ai-hub' ),
				'summary'  => __( 'For plumbers, electricians, cleaners, builders, repairers and similar trades. Focuses on quotes, areas served and quick callbacks.', 'skymoon-ai-hub' ),
				'settings' => array(
					'title'          => 'Ask us',
					'greeting'       => 'Hi! Need a repair or a quote? Ask me, or leave your number and we will call you back.',
					'suggestions'    => "Can I get a free quote?\nWhich areas do you serve?\nDo you do same-day visits?\nHow much does it cost?",
					'popup_text'     => 'Need a quote? Ask me.',
					'no_answer'      => 'I am not sure about that. Please request a callback and we will sort it out.',
					'consent_text'   => 'I agree to be contacted about my enquiry.',
					'disclaimer'     => '',
					'emergency_text' => '',
					'color'          => '#c2410c',
					'color2'         => '#be185d',
				),
				'faqs'     => array(
					'Can I get a free quote?'      => 'Yes. Tell us what you need through the callback form or call [phone number]. We will give you a quote [before work starts / after a free visit].',
					'Which areas do you serve?'    => 'We serve [list towns, areas or postcodes]. If you are nearby but not listed, please ask.',
					'Do you do same-day visits?'   => 'For urgent jobs we can often visit the same day. Call [phone number] before [cut-off time] and we will do our best.',
					'How much does it cost?'       => 'Prices depend on the job. A typical [common job] costs about [price]. You always get a quote before we start.',
					'Do you give a warranty?'      => 'Yes, our work comes with a [length] warranty. Parts are covered by the maker\'s warranty.',
					'How can I pay?'               => 'We accept [cash, bank transfer, cards, UPI or other methods]. You pay [after the job / in stages].',
					'What are your working hours?' => 'We work [days] from [opening time] to [closing time]. [Emergency visits are / are not] available outside these hours.',
				),
			),
		);
	}

	/** Applies only a pack's chat wording and colours, without adding its draft FAQs. */
	public static function apply_settings( $key ) {
		$packs = self::all();
		if ( isset( $packs[ $key ] ) ) {
			update_option( 'skyaih_settings', array_merge( SKYAIH_Settings::get(), $packs[ $key ]['settings'] ) );
		}
	}

	public static function apply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'skymoon-ai-hub' ) );
		}
		check_admin_referer( 'skyaih_pack' );
		$key   = isset( $_POST['pack'] ) ? sanitize_key( wp_unslash( $_POST['pack'] ) ) : '';
		$packs = self::all();
		if ( ! isset( $packs[ $key ] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=skyaih-packs' ) );
			exit;
		}

		update_option( 'skyaih_settings', array_merge( SKYAIH_Settings::get(), $packs[ $key ]['settings'] ) );

		$added = 0;
		foreach ( $packs[ $key ]['faqs'] as $title => $body ) {
			$found = get_posts( array( 'post_type' => 'skyaih_faq', 'post_status' => 'any', 'title' => $title, 'numberposts' => 1, 'fields' => 'ids' ) );
			if ( $found ) {
				continue;
			}
			$id = wp_insert_post( wp_slash( array( 'post_type' => 'skyaih_faq', 'post_status' => 'draft', 'post_title' => $title, 'post_content' => $body ) ) );
			if ( $id && ! is_wp_error( $id ) ) {
				++$added;
			}
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'skyaih-packs', 'applied' => $key, 'faqs' => $added ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification -- reading a result message changes nothing.
		$applied = isset( $_GET['applied'] ) ? sanitize_key( wp_unslash( $_GET['applied'] ) ) : '';
		$added   = isset( $_GET['faqs'] ) ? absint( $_GET['faqs'] ) : 0;
		// phpcs:enable
		$packs = self::all();

		SKYAIH_Admin::open( 'skyaih-packs', __( 'Starter packs', 'skymoon-ai-hub' ), __( 'Start from wording written for your kind of business. You can change everything afterwards.', 'skymoon-ai-hub' ) );
		if ( isset( $packs[ $applied ] ) ) {
			echo '<div class="notice notice-success inline"><p><strong>' . esc_html( $packs[ $applied ]['name'] ) . '</strong> ' . esc_html__( 'is applied.', 'skymoon-ai-hub' ) . ' ';
			/* translators: %d: number of draft FAQs. */
			echo esc_html( sprintf( _n( '%d starter FAQ was added as a draft.', '%d starter FAQs were added as drafts.', $added, 'skymoon-ai-hub' ), $added ) );
			echo ' <a href="' . esc_url( admin_url( 'edit.php?post_type=skyaih_faq&post_status=draft' ) ) . '">' . esc_html__( 'Fill in the [brackets] and publish them', 'skymoon-ai-hub' ) . '</a>.</p></div>';
		}
		foreach ( $packs as $key => $pack ) {
			SKYAIH_Admin::card( $pack['name'], $pack['summary'] );
			echo '<ul class="skyaih-points">';
			/* translators: %d: number of starter FAQs. */
			echo '<li>' . esc_html( sprintf( __( '%d starter FAQs, saved as drafts for you to complete', 'skymoon-ai-hub' ), count( $pack['faqs'] ) ) ) . '</li>';
			echo '<li>' . esc_html__( 'Greeting, suggested questions, pop-up, colours and consent wording', 'skymoon-ai-hub' ) . '</li>';
			if ( $pack['settings']['disclaimer'] ) {
				echo '<li>' . esc_html__( 'A notice under the chat:', 'skymoon-ai-hub' ) . ' <em>' . esc_html( $pack['settings']['disclaimer'] ) . '</em></li>';
			}
			if ( $pack['settings']['emergency_text'] ) {
				echo '<li>' . esc_html__( 'Urgent medical wording (for example chest pain) gets a safety message instead of a search result', 'skymoon-ai-hub' ) . '</li>';
			}
			echo '</ul>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="skyaih-actions"><input type="hidden" name="action" value="skyaih_pack"><input type="hidden" name="pack" value="' . esc_attr( $key ) . '">';
			wp_nonce_field( 'skyaih_pack' );
			submit_button( __( 'Use this pack', 'skymoon-ai-hub' ), 'secondary', 'submit', false, array( 'onclick' => "return confirm('" . esc_js( __( 'This replaces your chat title, greeting, suggested questions, pop-up, colours and consent wording. Continue?', 'skymoon-ai-hub' ) ) . "');" ) );
			echo '</form>';
			SKYAIH_Admin::end_card();
		}
		SKYAIH_Admin::close();
	}
}
