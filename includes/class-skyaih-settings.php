<?php
defined( 'ABSPATH' ) || exit;

class SKYAIH_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 ); // Before core adds the FAQ submenu.
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	public static function defaults() {
		return array(
			'support_enabled' => 0, // Nothing appears on the public site until the owner turns it on.
			'title'           => 'Ask us',
			'greeting'        => 'Hi! Ask a question and I will search this site for you.',
			'no_answer'       => 'I could not find that on this site. Please try different words or contact us.',
			'color'           => '#18181b',
			'color2'          => '#3f3f46',
			'suggestions'     => "What services do you offer?\nHow can I contact you?",
			'popup_enabled'   => 1,
			'powered_by'      => 0,
			'popup_delay'     => 3,
			'theme'           => 'light',
			'header_style'    => 'gradient',
			'corners'         => 'rounded',
			'logo'            => '',
			'subtitle'        => 'Answers from this website',
			'placeholder'     => 'Type your question',
			'position'        => 'right',
			'offset_side'     => 24,
			'offset_bottom'   => 24,
			'launcher_style'  => 'circle',
			'launcher_label'  => 'Chat with us',
			'launcher_icon'   => 'chat',
			'launcher_size'   => 'medium',
			'show_on'         => 'all',
			'hide_pages'      => '',
			'popup_text'      => 'Hi there! Have a question? Ask me.',
			'post_types'      => array( 'page', 'post' ),
			'lead_enabled'    => 1,
			'notify_email'    => '',
			'consent_text'    => 'I agree to be contacted about my enquiry.',
			'ai_enabled'      => 0,
			'model'           => 'gemini-3.5-flash-lite',
			'daily_limit'     => 100,
			'ai_role'         => 'support',
			'ai_tone'         => 'friendly',
			'ai_notes'        => '',
			'proxy'           => 'none',
			'delete_data'     => 0,
			'history_enabled' => 0, // Visitors' questions are not saved unless the owner asks.
			'history_days'    => 30,
			'page_greetings'  => '',
			'disclaimer'      => '',
			'emergency_text'  => '',
			'audit_enabled'   => 0, // The visitor audit contacts other websites, so it starts off.
			'audit_speed'     => 1,
		);
	}

	public static function get() {
		return wp_parse_args( get_option( 'skyaih_settings', array() ), self::defaults() );
	}

	public static function menu() {
		add_menu_page( 'Skymoon AI Hub', 'AI Hub', 'manage_options', 'skymoon-ai-hub', array( 'SKYAIH_Dashboard', 'render' ), 'none' );
		add_submenu_page( 'skymoon-ai-hub', 'Dashboard', 'Dashboard', 'manage_options', 'skymoon-ai-hub', array( 'SKYAIH_Dashboard', 'render' ) );
		add_submenu_page( 'skymoon-ai-hub', 'General', 'General', 'manage_options', 'skyaih-general', array( __CLASS__, 'render' ) );
		add_submenu_page( 'skymoon-ai-hub', 'Appearance', 'Appearance', 'manage_options', 'skyaih-appearance', array( __CLASS__, 'render_appearance' ) );
		add_submenu_page( 'skymoon-ai-hub', 'AI answers', 'AI answers', 'manage_options', 'skyaih-ai', array( __CLASS__, 'render_ai' ) );
		add_submenu_page( 'skymoon-ai-hub', 'Conversations', 'Conversations', 'manage_options', 'skyaih-history', array( 'SKYAIH_Dashboard', 'render_history' ) );
	}

	public static function register() {
		register_setting( 'skyaih', 'skyaih_settings', array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
		register_setting( 'skyaih', 'skyaih_api_key', array( 'sanitize_callback' => array( __CLASS__, 'sanitize_key_field' ) ) );
		register_setting( 'skyaih', 'skyaih_psi_key', array( 'sanitize_callback' => array( __CLASS__, 'sanitize_psi_key' ) ) );
	}

	/** Same rule as the Gemini key: an empty field keeps the saved key. */
	public static function sanitize_psi_key( $value ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- options.php has verified the nonce.
		if ( ! empty( $_POST['skyaih_remove_psi_key'] ) ) {
			return '';
		}
		$value = preg_replace( '/[^A-Za-z0-9_\-.]/', '', trim( (string) $value ) );
		return '' === $value ? (string) get_option( 'skyaih_psi_key', '' ) : $value;
	}

	/** The saved key is never printed back, so an empty field means "keep it". */
	public static function sanitize_key_field( $value ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- options.php has verified the nonce.
		if ( ! empty( $_POST['skyaih_remove_key'] ) ) {
			return '';
		}
		$value = preg_replace( '/[^A-Za-z0-9_\-.]/', '', trim( (string) $value ) );
		// A new key or setting deserves a fresh attempt.
		delete_transient( 'skyaih_ai_paused' );
		return '' === $value ? SKYAIH_AI::key() : $value;
	}

	/** Which settings each screen holds. Saving one screen must not reset the others. */
	private static function sections() {
		return array(
			'general'    => array( 'support_enabled', 'post_types', 'lead_enabled', 'notify_email', 'consent_text', 'no_answer', 'proxy', 'delete_data', 'history_enabled', 'history_days', 'audit_enabled', 'audit_speed' ),
			'appearance' => array( 'title', 'greeting', 'color', 'color2', 'suggestions', 'popup_enabled', 'popup_text', 'popup_delay', 'page_greetings', 'disclaimer', 'emergency_text', 'theme', 'header_style', 'corners', 'logo', 'subtitle', 'placeholder', 'position', 'offset_side', 'offset_bottom', 'launcher_style', 'launcher_label', 'launcher_icon', 'launcher_size', 'show_on', 'hide_pages', 'powered_by' ),
			'ai'         => array( 'ai_enabled', 'model', 'daily_limit', 'ai_role', 'ai_tone', 'ai_notes' ),
		);
	}

	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$section  = isset( $input['_section'] ) ? sanitize_key( $input['_section'] ) : '';
		$sections = self::sections();
		if ( isset( $sections[ $section ] ) ) {
			// An unticked box sends nothing, so only this screen's fields come from the form.
			$input = array_merge( array_diff_key( self::get(), array_flip( $sections[ $section ] ) ), $input );
		}
		$defaults = self::defaults();
		$public   = get_post_types( array( 'public' => true ) );
		$color    = sanitize_hex_color( isset( $input['color'] ) ? $input['color'] : '' );
		$color2   = sanitize_hex_color( isset( $input['color2'] ) ? $input['color2'] : '' );
		$chips    = explode( "\n", sanitize_textarea_field( isset( $input['suggestions'] ) ? $input['suggestions'] : '' ) );
		$chips    = array_slice( array_filter( array_map( 'trim', $chips ) ), 0, 4 );
		$days     = isset( $input['history_days'] ) ? absint( $input['history_days'] ) : 30;
		$rules    = explode( "\n", sanitize_textarea_field( isset( $input['page_greetings'] ) ? $input['page_greetings'] : '' ) );
		$rules    = array_slice( array_filter( array_map( 'trim', $rules ) ), 0, 20 );
		$clean    = array(
			'audit_enabled'   => empty( $input['audit_enabled'] ) ? 0 : 1,
			'audit_speed'     => empty( $input['audit_speed'] ) ? 0 : 1,
			'history_enabled' => empty( $input['history_enabled'] ) ? 0 : 1,
			'history_days'    => in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30,
			'page_greetings'  => implode( "\n", $rules ),
			'support_enabled' => empty( $input['support_enabled'] ) ? 0 : 1,
			'color'           => $color ? $color : $defaults['color'],
			'color2'          => $color2 ? $color2 : $defaults['color2'],
			'suggestions'     => implode( "\n", array_map( function ( $line ) {
				return substr( $line, 0, 80 );
			}, $chips ) ),
			'popup_enabled'   => empty( $input['popup_enabled'] ) ? 0 : 1,
			'powered_by'      => empty( $input['powered_by'] ) ? 0 : 1,
			'lead_enabled'    => empty( $input['lead_enabled'] ) ? 0 : 1,
			'delete_data'     => empty( $input['delete_data'] ) ? 0 : 1,
			'ai_enabled'      => empty( $input['ai_enabled'] ) ? 0 : 1,
			'model'           => preg_replace( '/[^a-z0-9.\-]/', '', strtolower( isset( $input['model'] ) ? $input['model'] : '' ) ),
			'daily_limit'     => max( 1, min( 5000, absint( isset( $input['daily_limit'] ) ? $input['daily_limit'] : 100 ) ) ),
			'ai_role'         => isset( $input['ai_role'] ) && in_array( $input['ai_role'], array( 'sales', 'reception' ), true ) ? $input['ai_role'] : 'support',
			'ai_tone'         => isset( $input['ai_tone'] ) && 'formal' === $input['ai_tone'] ? 'formal' : 'friendly',
			'ai_notes'        => substr( sanitize_textarea_field( isset( $input['ai_notes'] ) ? $input['ai_notes'] : '' ), 0, 1500 ),
			'proxy'           => isset( $input['proxy'] ) && in_array( $input['proxy'], array( 'cloudflare', 'forwarded' ), true ) ? $input['proxy'] : 'none',
			'notify_email'    => sanitize_email( isset( $input['notify_email'] ) ? $input['notify_email'] : '' ),
			'post_types'      => array_values( array_intersect( (array) ( isset( $input['post_types'] ) ? $input['post_types'] : array() ), $public ) ),
		);
		foreach ( self::choices() as $key => $allowed ) {
			$value         = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
			$clean[ $key ] = isset( $allowed[ $value ] ) ? $value : $defaults[ $key ];
		}
		foreach ( array( 'offset_side' => 200, 'offset_bottom' => 200, 'popup_delay' => 60 ) as $key => $max ) {
			$clean[ $key ] = isset( $input[ $key ] ) && '' !== $input[ $key ] ? min( $max, absint( $input[ $key ] ) ) : $defaults[ $key ];
		}
		$clean['logo'] = esc_url_raw( isset( $input['logo'] ) ? $input['logo'] : '', array( 'http', 'https' ) );
		$hidden        = explode( "\n", sanitize_textarea_field( isset( $input['hide_pages'] ) ? $input['hide_pages'] : '' ) );
		$clean['hide_pages'] = implode( "\n", array_slice( array_filter( array_map( 'trim', $hidden ) ), 0, 30 ) );
		foreach ( array( 'subtitle', 'placeholder', 'launcher_label' ) as $key ) {
			$value         = sanitize_text_field( isset( $input[ $key ] ) ? $input[ $key ] : '' );
			$clean[ $key ] = '' === $value ? $defaults[ $key ] : substr( $value, 0, 60 );
		}
		foreach ( array( 'disclaimer', 'emergency_text' ) as $key ) {
			$clean[ $key ] = substr( sanitize_text_field( isset( $input[ $key ] ) ? $input[ $key ] : '' ), 0, 300 );
		}
		foreach ( array( 'title', 'greeting', 'no_answer', 'consent_text', 'popup_text' ) as $key ) {
			$value         = sanitize_text_field( isset( $input[ $key ] ) ? $input[ $key ] : '' );
			$clean[ $key ] = '' === $value ? $defaults[ $key ] : $value;
		}
		if ( '' === $clean['model'] ) {
			$clean['model'] = $defaults['model'];
		}
		return $clean;
	}

	/** The appearance options that offer a fixed set of values. */
	public static function choices() {
		return array(
			'theme'          => array( 'light' => __( 'Light', 'skymoon-ai-hub' ), 'dark' => __( 'Dark', 'skymoon-ai-hub' ), 'auto' => __( 'Match visitor', 'skymoon-ai-hub' ) ),
			'header_style'   => array( 'gradient' => __( 'Gradient', 'skymoon-ai-hub' ), 'solid' => __( 'Solid', 'skymoon-ai-hub' ) ),
			'corners'        => array( 'rounded' => __( 'Rounded', 'skymoon-ai-hub' ), 'soft' => __( 'Slight', 'skymoon-ai-hub' ), 'square' => __( 'Square', 'skymoon-ai-hub' ) ),
			'position'       => array( 'right' => __( 'Bottom right', 'skymoon-ai-hub' ), 'left' => __( 'Bottom left', 'skymoon-ai-hub' ) ),
			'launcher_style' => array( 'circle' => __( 'Icon only', 'skymoon-ai-hub' ), 'pill' => __( 'Icon and words', 'skymoon-ai-hub' ) ),
			'launcher_icon'  => array( 'chat' => __( 'Bubble', 'skymoon-ai-hub' ), 'spark' => __( 'Spark', 'skymoon-ai-hub' ), 'help' => __( 'Question', 'skymoon-ai-hub' ), 'headset' => __( 'Headset', 'skymoon-ai-hub' ) ),
			'launcher_size'  => array( 'small' => __( 'Small', 'skymoon-ai-hub' ), 'medium' => __( 'Medium', 'skymoon-ai-hub' ), 'large' => __( 'Large', 'skymoon-ai-hub' ) ),
			'show_on'        => array( 'all' => __( 'All devices', 'skymoon-ai-hub' ), 'desktop' => __( 'Computers only', 'skymoon-ai-hub' ), 'mobile' => __( 'Phones only', 'skymoon-ai-hub' ) ),
		);
	}

	/** A choice shown as a row of buttons. */
	private static function segmented( $key, $label, $value ) {
		echo '<fieldset class="skyaih-field"><legend>' . esc_html( $label ) . '</legend><div class="skyaih-segments">';
		foreach ( self::choices()[ $key ] as $option => $text ) {
			echo '<label><input type="radio" name="skyaih_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $option ) . '" ' . checked( $value, $option, false ) . '><span>' . esc_html( $text ) . '</span></label>';
		}
		echo '</div></fieldset>';
	}

	/** Cards belonging to one tab of the Appearance screen. */
	private static function panel( $id ) {
		echo '<div class="skyaih-panel" data-panel="' . esc_attr( $id ) . '">';
	}

	public static function post_type_boxes( $name, array $selected ) {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		foreach ( $types as $type ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $type->name ) . '" ' . checked( in_array( $type->name, $selected, true ), true, false ) . '> ' . esc_html( $type->labels->name ) . '</label><br>';
		}
	}

	public static function ai_notice() {
		echo '<p class="description">' . esc_html__( 'When on, visitor questions and matching text from your published pages are sent to Google. Google bills you for use. On the free tier, Google may use this content to improve its products and people may review it. Mention this in your privacy policy.', 'skymoon-ai-hub' )
			. ' <a href="https://ai.google.dev/gemini-api/terms" target="_blank" rel="noopener">' . esc_html__( 'Gemini terms', 'skymoon-ai-hub' ) . '</a> · <a href="https://aistudio.google.com/api-keys" target="_blank" rel="noopener">' . esc_html__( 'Get a key', 'skymoon-ai-hub' ) . '</a></p>';
	}

	public static function key_field() {
		$key  = SKYAIH_AI::key();
		/* translators: %s: last four characters of the key. */
		$hint = $key ? sprintf( __( 'Saved, ends in %s', 'skymoon-ai-hub' ), substr( $key, -4 ) ) : __( 'Paste your key', 'skymoon-ai-hub' );
		echo '<input type="password" class="regular-text" id="skyaih-key" name="skyaih_api_key" value="" autocomplete="new-password" placeholder="' . esc_attr( $hint ) . '">';
	}

	private static function form_start( $section ) {
		echo '<form method="post" action="options.php">';
		settings_fields( 'skyaih' );
		echo '<input type="hidden" name="skyaih_settings[_section]" value="' . esc_attr( $section ) . '">';
	}

	private static function form_end() {
		echo '<div class="skyaih-actions">';
		submit_button( __( 'Save changes', 'skymoon-ai-hub' ), 'primary', 'submit', false );
		echo '</div></form>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = self::get();
		SKYAIH_Admin::open( 'skyaih-general', __( 'General', 'skymoon-ai-hub' ), __( 'Turn the chat on, choose what it answers from and where enquiries go.', 'skymoon-ai-hub' ) );
		self::form_start( 'general' );

		SKYAIH_Admin::card( __( 'Support chat', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[support_enabled]', $s['support_enabled'], __( 'Show the chat on my website', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Answers', 'skymoon-ai-hub' ), __( 'Only published content without a password is used. FAQs are always included.', 'skymoon-ai-hub' ) );
		echo '<div class="skyaih-checks">';
		self::post_type_boxes( 'skyaih_settings[post_types][]', $s['post_types'] );
		echo '</div>';
		SKYAIH_Admin::field( 'no_answer', __( 'Message when nothing is found', 'skymoon-ai-hub' ), $s['no_answer'] );
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Enquiries', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[lead_enabled]', $s['lead_enabled'], __( 'Let visitors leave their details', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::field( 'notify_email', __( 'Send alerts to', 'skymoon-ai-hub' ), $s['notify_email'], 'email', '', array( 'placeholder' => get_option( 'admin_email' ) ) );
		SKYAIH_Admin::field( 'consent_text', __( 'Consent checkbox text', 'skymoon-ai-hub' ), $s['consent_text'] );
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Conversation history', 'skymoon-ai-hub' ), __( 'Off by default. When on, visitors are told their chats are saved. Update your privacy policy too.', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[history_enabled]', $s['history_enabled'], __( 'Save questions and answers', 'skymoon-ai-hub' ) );
		echo '<div class="skyaih-field"><label for="skyaih-days">' . esc_html__( 'Delete after', 'skymoon-ai-hub' ) . '</label><select id="skyaih-days" name="skyaih_settings[history_days]">';
		foreach ( array( 7, 30, 90 ) as $days ) {
			/* translators: %d: number of days. */
			echo '<option value="' . (int) $days . '" ' . selected( $s['history_days'], $days, false ) . '>' . esc_html( sprintf( __( '%d days', 'skymoon-ai-hub' ), $days ) ) . '</option>';
		}
		echo '</select></div>';
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Free website audit', 'skymoon-ai-hub' ), __( 'Visitors enter their website address, see a score and three problems, and leave their details to get the full report. It needs "Let visitors leave their details" above.', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[audit_enabled]', $s['audit_enabled'], __( 'Offer a free website audit in the chat', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[audit_speed]', $s['audit_speed'], __( 'Also show a Google mobile speed score', 'skymoon-ai-hub' ) );
		$psi = (string) get_option( 'skyaih_psi_key', '' );
		/* translators: %s: last four characters of the key. */
		$hint = $psi ? sprintf( __( 'Saved, ends in %s', 'skymoon-ai-hub' ), substr( $psi, -4 ) ) : __( 'Paste your Google key', 'skymoon-ai-hub' );
		echo '<div class="skyaih-field"><label for="skyaih-psi">' . esc_html__( 'Google PageSpeed key (free)', 'skymoon-ai-hub' ) . '</label><input type="password" class="regular-text" id="skyaih-psi" name="skyaih_psi_key" value="" autocomplete="new-password" placeholder="' . esc_attr( $hint ) . '"></div>';
		if ( $psi ) {
			echo '<p><label><input type="checkbox" name="skyaih_remove_psi_key" value="1"> ' . esc_html__( 'Remove the saved key', 'skymoon-ai-hub' ) . '</label></p>';
		}
		echo '<p class="skyaih-muted">' . esc_html__( 'Your server opens the address the visitor enters. The speed score needs your own free key, because Google\'s shared allowance without one is used up. Without a key the audit still checks server speed and page size. The address is sent to Google PageSpeed Insights.', 'skymoon-ai-hub' ) . ' <a href="https://developers.google.com/speed/docs/insights/v5/get-started" target="_blank" rel="noopener">' . esc_html__( 'How to get a key', 'skymoon-ai-hub' ) . '</a></p>';
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Advanced', 'skymoon-ai-hub' ) );
		echo '<div class="skyaih-field"><label for="skyaih-proxy">' . esc_html__( 'My site is behind', 'skymoon-ai-hub' ) . '</label><select id="skyaih-proxy" name="skyaih_settings[proxy]">';
		$proxies = array(
			'none'       => __( 'No proxy or not sure', 'skymoon-ai-hub' ),
			'cloudflare' => 'Cloudflare',
			'forwarded'  => __( 'Another proxy or load balancer', 'skymoon-ai-hub' ),
		);
		foreach ( $proxies as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $s['proxy'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="skyaih-muted">' . esc_html__( 'Used to limit each visitor separately. Choose a proxy only if your site really uses one.', 'skymoon-ai-hub' ) . '</p>';
		if ( 'none' === $s['proxy'] && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			echo '<p><strong>' . esc_html__( 'Your site appears to use Cloudflare. Select it above.', 'skymoon-ai-hub' ) . '</strong></p>';
		}
		echo '</div>';
		SKYAIH_Admin::toggle( 'skyaih_settings[delete_data]', $s['delete_data'], __( 'If the plugin is deleted, also delete all leads and FAQs. This cannot be undone.', 'skymoon-ai-hub' ) );
		echo '<p class="skyaih-muted">' . esc_html__( 'Settings and the API key are always deleted.', 'skymoon-ai-hub' ) . '</p>';
		SKYAIH_Admin::end_card();

		self::form_end();
		SKYAIH_Admin::close();
	}

	public static function render_appearance() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = self::get();
		SKYAIH_Admin::open( 'skyaih-appearance', __( 'Appearance', 'skymoon-ai-hub' ), __( 'Change the look and wording. The preview updates as you type; visitors see it after you save.', 'skymoon-ai-hub' ) );
		echo '<div class="skyaih-split"><div>';
		self::form_start( 'appearance' );

		$tabs = array(
			'style'    => __( 'Style', 'skymoon-ai-hub' ),
			'launcher' => __( 'Chat button', 'skymoon-ai-hub' ),
			'words'    => __( 'Wording', 'skymoon-ai-hub' ),
			'rules'    => __( 'Where it shows', 'skymoon-ai-hub' ),
		);
		echo '<div class="skyaih-subtabs" role="tablist">';
		foreach ( $tabs as $id => $name ) {
			echo '<button type="button" role="tab" data-tab="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</button>';
		}
		echo '</div>';

		self::panel( 'style' );
		SKYAIH_Admin::card( __( 'Colours', 'skymoon-ai-hub' ), __( 'Pick darker colours so the white text stays readable.', 'skymoon-ai-hub' ) );
		echo '<div class="skyaih-swatches">';
		$themes = array(
			'Onyx'    => array( '#18181b', '#3f3f46' ),
			'Skymoon' => array( '#006cff', '#745eff' ),
			'Ocean'   => array( '#0369a1', '#0f766e' ),
			'Forest'  => array( '#166534', '#0f766e' ),
			'Sunset'  => array( '#c2410c', '#be185d' ),
			'Plum'    => array( '#6d28d9', '#a21caf' ),
			'Slate'   => array( '#1e293b', '#475569' ),
			'Ruby'    => array( '#b91c1c', '#9f1239' ),
			'Midnight' => array( '#111827', '#1e3a8a' ),
		);
		foreach ( $themes as $name => $pair ) {
			echo '<button type="button" class="skyaih-swatch" data-c1="' . esc_attr( $pair[0] ) . '" data-c2="' . esc_attr( $pair[1] ) . '"><i style="background:linear-gradient(135deg,' . esc_attr( $pair[0] ) . ',' . esc_attr( $pair[1] ) . ')"></i>' . esc_html( $name ) . '</button>';
		}
		echo '</div><div class="skyaih-row">';
		SKYAIH_Admin::field( 'color', __( 'First colour', 'skymoon-ai-hub' ), $s['color'], 'color' );
		SKYAIH_Admin::field( 'color2', __( 'Second colour', 'skymoon-ai-hub' ), $s['color2'], 'color' );
		echo '</div><p class="skyaih-warn" id="skyaih-contrast" hidden>' . esc_html__( 'White text may be hard to read on this colour. Try a darker one.', 'skymoon-ai-hub' ) . '</p>';
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Chat window', 'skymoon-ai-hub' ) );
		self::segmented( 'theme', __( 'Theme', 'skymoon-ai-hub' ), $s['theme'] );
		self::segmented( 'header_style', __( 'Header', 'skymoon-ai-hub' ), $s['header_style'] );
		self::segmented( 'corners', __( 'Corners', 'skymoon-ai-hub' ), $s['corners'] );
		echo '<div class="skyaih-field"><label for="skyaih-logo">' . esc_html__( 'Your logo or photo (optional)', 'skymoon-ai-hub' ) . '</label><div class="skyaih-inline"><input type="url" id="skyaih-logo" name="skyaih_settings[logo]" value="' . esc_attr( $s['logo'] ) . '" placeholder="https://"><button type="button" class="button" id="skyaih-pick">' . esc_html__( 'Choose image', 'skymoon-ai-hub' ) . '</button></div><p class="skyaih-muted">' . esc_html__( 'A square image works best. It replaces the spark icon in the chat.', 'skymoon-ai-hub' ) . '</p></div>';
		SKYAIH_Admin::end_card();
		echo '</div>';

		self::panel( 'launcher' );
		SKYAIH_Admin::card( __( 'Chat button', 'skymoon-ai-hub' ) );
		self::segmented( 'launcher_style', __( 'Style', 'skymoon-ai-hub' ), $s['launcher_style'] );
		SKYAIH_Admin::field( 'launcher_label', __( 'Words on the button', 'skymoon-ai-hub' ), $s['launcher_label'], 'text', __( 'Used with "Icon and words".', 'skymoon-ai-hub' ), array( 'maxlength' => 30 ) );
		self::segmented( 'launcher_icon', __( 'Icon', 'skymoon-ai-hub' ), $s['launcher_icon'] );
		self::segmented( 'launcher_size', __( 'Size', 'skymoon-ai-hub' ), $s['launcher_size'] );
		SKYAIH_Admin::end_card();
		SKYAIH_Admin::card( __( 'Position', 'skymoon-ai-hub' ), __( 'Move it up or inwards if it covers a cookie banner or a bar on your site.', 'skymoon-ai-hub' ) );
		self::segmented( 'position', __( 'Corner', 'skymoon-ai-hub' ), $s['position'] );
		echo '<div class="skyaih-row">';
		SKYAIH_Admin::field( 'offset_side', __( 'From the side (px)', 'skymoon-ai-hub' ), $s['offset_side'], 'number', '', array( 'min' => 0, 'max' => 200 ) );
		SKYAIH_Admin::field( 'offset_bottom', __( 'From the bottom (px)', 'skymoon-ai-hub' ), $s['offset_bottom'], 'number', '', array( 'min' => 0, 'max' => 200 ) );
		echo '</div>';
		SKYAIH_Admin::end_card();
		SKYAIH_Admin::card( __( 'Greeting pop-up', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[popup_enabled]', $s['popup_enabled'], __( 'Show a small message beside the chat button', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::field( 'popup_text', __( 'Pop-up message', 'skymoon-ai-hub' ), $s['popup_text'] );
		SKYAIH_Admin::field( 'popup_delay', __( 'Show it after (seconds)', 'skymoon-ai-hub' ), $s['popup_delay'], 'number', '', array( 'min' => 0, 'max' => 60 ) );
		SKYAIH_Admin::end_card();
		echo '</div>';

		self::panel( 'words' );
		SKYAIH_Admin::card( __( 'Wording', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::field( 'title', __( 'Chat title', 'skymoon-ai-hub' ), $s['title'] );
		SKYAIH_Admin::field( 'subtitle', __( 'Line under the title', 'skymoon-ai-hub' ), $s['subtitle'] );
		SKYAIH_Admin::field( 'greeting', __( 'Greeting', 'skymoon-ai-hub' ), $s['greeting'] );
		SKYAIH_Admin::field( 'suggestions', __( 'Suggested questions', 'skymoon-ai-hub' ), $s['suggestions'], 'textarea', __( 'One per line, up to four.', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::field( 'placeholder', __( 'Hint inside the question box', 'skymoon-ai-hub' ), $s['placeholder'] );
		SKYAIH_Admin::field( 'disclaimer', __( 'Notice under the chat (optional)', 'skymoon-ai-hub' ), $s['disclaimer'], 'text', __( 'For example: "General information only, not legal advice."', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::field( 'emergency_text', __( 'Urgent medical message (optional)', 'skymoon-ai-hub' ), $s['emergency_text'], 'text', __( 'If a visitor mentions things like chest pain or an overdose, they see this message instead of a search result. Leave empty to switch off. It is a safety net, not a medical tool.', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::end_card();
		SKYAIH_Admin::card( __( 'Page greetings', 'skymoon-ai-hub' ), __( 'Greet visitors differently on some pages. The preview shows your normal greeting.', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::field( 'page_greetings', __( 'One per line: page address, a | sign, then the greeting', 'skymoon-ai-hub' ), $s['page_greetings'], 'textarea', __( 'End the address with * to include the pages below it.', 'skymoon-ai-hub' ), array( 'placeholder' => '/services/* | Need help choosing a service?' ) );
		SKYAIH_Admin::end_card();
		echo '</div>';

		self::panel( 'rules' );
		SKYAIH_Admin::card( __( 'Where the chat shows', 'skymoon-ai-hub' ) );
		self::segmented( 'show_on', __( 'Devices', 'skymoon-ai-hub' ), $s['show_on'] );
		SKYAIH_Admin::field( 'hide_pages', __( 'Hide on these pages', 'skymoon-ai-hub' ), $s['hide_pages'], 'textarea', __( 'One page address per line, such as /checkout/ . End with * to include the pages below it.', 'skymoon-ai-hub' ), array( 'placeholder' => '/checkout/*' ) );
		SKYAIH_Admin::end_card();
		SKYAIH_Admin::card( __( 'Credit', 'skymoon-ai-hub' ), __( 'Off unless you turn it on.', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[powered_by]', $s['powered_by'], __( 'Show "Powered by Skymoon Infotech" with a link under the chat', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::end_card();
		echo '</div>';

		self::form_end();
		echo '</div><aside class="skyaih-preview"><h2>' . esc_html__( 'Preview', 'skymoon-ai-hub' ) . '</h2><div id="skyaih-preview"></div></aside></div>';
		SKYAIH_Admin::close();
	}

	private static function select( $key, $label, $value, array $options ) {
		echo '<div class="skyaih-field"><label for="skyaih-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><select id="skyaih-' . esc_attr( $key ) . '" name="skyaih_settings[' . esc_attr( $key ) . ']">';
		foreach ( $options as $option => $text ) {
			echo '<option value="' . esc_attr( $option ) . '" ' . selected( $value, $option, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></div>';
	}

	public static function render_ai() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = self::get();
		SKYAIH_Admin::open( 'skyaih-ai', __( 'AI answers', 'skymoon-ai-hub' ), __( 'Optional. Without it, the chat answers from your FAQs and website search.', 'skymoon-ai-hub' ) );
		self::form_start( 'ai' );

		SKYAIH_Admin::card( __( 'Google Gemini', 'skymoon-ai-hub' ) );
		SKYAIH_Admin::toggle( 'skyaih_settings[ai_enabled]', $s['ai_enabled'], __( 'Use Google Gemini with my own key', 'skymoon-ai-hub' ) );
		self::ai_notice();
		echo '<div class="skyaih-field"><label for="skyaih-key">' . esc_html__( 'Gemini API key', 'skymoon-ai-hub' ) . '</label>';
		self::key_field();
		if ( SKYAIH_AI::key() ) {
			echo '<p><label><input type="checkbox" name="skyaih_remove_key" value="1"> ' . esc_html__( 'Remove the saved key', 'skymoon-ai-hub' ) . '</label></p>';
		}
		echo '</div>';
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Assistant style', 'skymoon-ai-hub' ), __( 'How AI answers sound. It always answers only from your content and the notes below. Saved FAQs and plain search answers are not changed.', 'skymoon-ai-hub' ) );
		self::select( 'ai_role', __( 'Role', 'skymoon-ai-hub' ), $s['ai_role'], array(
			'support'   => __( 'Customer support: solves questions clearly', 'skymoon-ai-hub' ),
			'sales'     => __( 'Sales: highlights services and invites an enquiry', 'skymoon-ai-hub' ),
			'reception' => __( 'Receptionist: visits, timings and who to contact', 'skymoon-ai-hub' ),
		) );
		self::select( 'ai_tone', __( 'Tone', 'skymoon-ai-hub' ), $s['ai_tone'], array(
			'friendly' => __( 'Friendly', 'skymoon-ai-hub' ),
			'formal'   => __( 'Formal', 'skymoon-ai-hub' ),
		) );
		SKYAIH_Admin::field( 'ai_notes', __( 'About your business (optional)', 'skymoon-ai-hub' ), $s['ai_notes'], 'textarea', __( 'Facts your pages do not say, such as areas you serve or current offers. Sent to Google with AI questions, so do not write anything private.', 'skymoon-ai-hub' ), array( 'maxlength' => 1500, 'placeholder' => 'We serve Ahmedabad and Gandhinagar. First check-up is free in December.' ) );
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Limits', 'skymoon-ai-hub' ) );
		/* translators: %d: number of AI answers. */
		$used = sprintf( __( 'Used today: %d. After the limit, visitors get search answers.', 'skymoon-ai-hub' ), SKYAIH_AI::used_today() );
		SKYAIH_Admin::field( 'daily_limit', __( 'AI answers per day, at most', 'skymoon-ai-hub' ), $s['daily_limit'], 'number', $used, array( 'min' => 1, 'max' => 5000 ) );
		SKYAIH_Admin::field( 'model', __( 'Gemini model', 'skymoon-ai-hub' ), $s['model'] );
		$error = get_option( 'skyaih_ai_error' );
		if ( $error ) {
			echo '<p class="skyaih-problem"><strong>' . esc_html__( 'Last AI problem:', 'skymoon-ai-hub' ) . '</strong> ' . esc_html( $error['time'] . ' — ' . $error['message'] ) . '</p>';
		}
		SKYAIH_Admin::end_card();

		self::form_end();
		SKYAIH_Admin::close();
	}
}
