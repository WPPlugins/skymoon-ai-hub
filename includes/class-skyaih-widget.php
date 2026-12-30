<?php
defined( 'ABSPATH' ) || exit;

class SKYAIH_Widget {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		$s = SKYAIH_Settings::get();
		if ( ! $s['support_enabled'] || SKYAIH_Text::path_listed( self::path(), $s['hide_pages'] ) ) {
			return;
		}
		wp_enqueue_script( 'skyaih-widget', plugins_url( 'assets/widget.js', SKYAIH_FILE ), array(), SKYAIH_VERSION, true );
		$config             = self::config( $s );
		$config['greeting'] = SKYAIH_Text::greeting_for( self::path(), $s['page_greetings'], $s['greeting'] );
		wp_localize_script( 'skyaih-widget', 'skyaihConfig', $config );
	}

	/** The current address, relative to the site's home. */
	private static function path() {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/';
		$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		return '' !== $home && 0 === strpos( $path, $home ) ? substr( $path, strlen( $home ) ) : $path;
	}

	public static function config( array $s ) {
		return array(
			'endpoint' => esc_url_raw( rest_url( 'skymoon-ai-hub/v1/chat' ) ),
			'style'    => esc_url_raw( plugins_url( 'assets/widget.css', SKYAIH_FILE ) . '?ver=' . SKYAIH_VERSION ),
			'title'    => $s['title'],
			'greeting' => $s['greeting'],
			'color'    => $s['color'],
			'color2'   => $s['color2'],
			'status'   => $s['subtitle'],
			'placeholder' => $s['placeholder'],
			'theme'    => $s['theme'],
			'header'   => $s['header_style'],
			'corners'  => $s['corners'],
			'logo'     => $s['logo'],
			'position' => $s['position'],
			'side'     => (int) $s['offset_side'],
			'bottom'   => (int) $s['offset_bottom'],
			'launcher' => $s['launcher_style'],
			'launcherLabel' => $s['launcher_label'],
			'launcherIcon' => $s['launcher_icon'],
			'size'     => $s['launcher_size'],
			'showOn'   => $s['show_on'],
			'popupDelay' => (int) $s['popup_delay'],
			'suggestions' => array_values( array_filter( array_map( 'trim', explode( "\n", $s['suggestions'] ) ) ) ),
			'popup'    => $s['popup_enabled'] ? $s['popup_text'] : '',
			'privacyUrl' => esc_url_raw( get_privacy_policy_url() ),
			'aiNotice' => SKYAIH_AI::enabled() ? __( 'Some answers are written by AI (Google Gemini) and may be wrong. Do not share sensitive details.', 'skymoon-ai-hub' ) : '',
			'leadEndpoint' => $s['lead_enabled'] ? esc_url_raw( rest_url( 'skymoon-ai-hub/v1/lead' ) ) : '',
			'auditEndpoint' => $s['lead_enabled'] && $s['audit_enabled'] ? esc_url_raw( rest_url( 'skymoon-ai-hub/v1/audit' ) ) : '',
			'disclaimer' => $s['disclaimer'],
			'poweredBy'  => (bool) $s['powered_by'],
			'consent'  => $s['consent_text'],
			/* translators: %d: number of days. */
			'historyNotice' => $s['history_enabled'] ? sprintf( __( 'Chats are saved for %d days.', 'skymoon-ai-hub' ), (int) $s['history_days'] ) : '',
		);
	}
}
