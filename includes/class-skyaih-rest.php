<?php
defined( 'ABSPATH' ) || exit;

class SKYAIH_REST {

	const LIMIT_PER_MINUTE = 15;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route( 'skymoon-ai-hub/v1', '/chat', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'chat' ),
			// Public on purpose: visitors are anonymous and page caches would serve stale nonces.
			// It only reads published content and is rate limited.
			'permission_callback' => '__return_true',
			'args'                => array(
				'message' => array( 'type' => 'string', 'required' => true ),
			),
		) );

		register_rest_route( 'skymoon-ai-hub/v1', '/lead', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'lead' ),
			// Public for the same reason as /chat; guarded by consent, a honeypot and a rate limit.
			'permission_callback' => '__return_true',
		) );

		// Public for the same reasons: visitors are anonymous; guarded by a strict rate limit.
		register_rest_route( 'skymoon-ai-hub/v1', '/audit', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'audit' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'skymoon-ai-hub/v1', '/audit-speed', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'audit_speed' ),
			'permission_callback' => '__return_true',
		) );
	}

	private static function audit_allowed() {
		$s = SKYAIH_Settings::get();
		return $s['support_enabled'] && $s['lead_enabled'] && $s['audit_enabled'];
	}

	private static function audit_token( $request ) {
		$token = $request->get_param( 'token' );
		return is_string( $token ) && preg_match( '/^[A-Za-z0-9]{20}$/', $token ) ? $token : '';
	}

	public static function audit( WP_REST_Request $request ) {
		if ( ! self::audit_allowed() ) {
			return new WP_Error( 'skyaih_off', __( 'The website audit is turned off.', 'skymoon-ai-hub' ), array( 'status' => 403 ) );
		}
		$param = $request->get_param( 'url' );
		$url   = SKYAIH_Audit::clean_url( is_string( $param ) ? $param : '' );
		if ( '' === $url ) {
			return new WP_Error( 'skyaih_url', __( 'Please enter a website address such as www.example.com.', 'skymoon-ai-hub' ), array( 'status' => 400 ) );
		}
		if ( self::over_limit( 'audit', 2, 10 * MINUTE_IN_SECONDS ) || self::over_limit( 'audit-all', 40, HOUR_IN_SECONDS, false ) ) {
			return new WP_Error( 'skyaih_rate', __( 'Too many checks. Please try again later.', 'skymoon-ai-hub' ), array( 'status' => 429 ) );
		}

		$cache_key = 'skyaih_au_' . md5( $url );
		$report    = get_transient( $cache_key );
		if ( ! is_array( $report ) ) {
			$run = SKYAIH_Audit::run( $url );
			if ( is_wp_error( $run ) ) {
				return new WP_Error( 'skyaih_audit', $run->get_error_message(), array( 'status' => 422 ) );
			}
			$report = array( 'url' => $run['url'], 'checks' => $run['checks'], 'score' => SKYAIH_Audit::score( $run['checks'] ), 'speed' => null );
			set_transient( $cache_key, $report, 15 * MINUTE_IN_SECONDS );
		}

		$token = wp_generate_password( 20, false );
		set_transient( 'skyaih_audit_' . $token, $report, HOUR_IN_SECONDS );

		$problems = SKYAIH_Audit::problems( $report['checks'] );
		$counts   = array( 'pass' => 0, 'warn' => 0, 'fail' => 0 );
		foreach ( $report['checks'] as $check ) {
			++$counts[ $check['status'] ];
		}
		return rest_ensure_response( array(
			'token'   => $token,
			'url'     => $report['url'],
			'score'   => $report['score'],
			'counts'  => $counts,
			'preview' => array_map( function ( $c ) {
				return array( 'label' => $c['label'], 'status' => $c['status'] );
			}, array_slice( $problems, 0, 3 ) ),
			'more'    => max( 0, count( $problems ) - 3 ),
			'speed'   => (bool) SKYAIH_Settings::get()['audit_speed'] && '' !== (string) get_option( 'skyaih_psi_key', '' ),
		) );
	}

	/** Google's speed test is slow, so the score arrives after the rest of the report. */
	public static function audit_speed( WP_REST_Request $request ) {
		$token  = self::audit_token( $request );
		$report = $token ? get_transient( 'skyaih_audit_' . $token ) : false;
		if ( ! self::audit_allowed() || ! is_array( $report ) ) {
			return new WP_Error( 'skyaih_off', __( 'This report has expired. Please run the check again.', 'skymoon-ai-hub' ), array( 'status' => 403 ) );
		}
		if ( ! SKYAIH_Settings::get()['audit_speed'] || '' === (string) get_option( 'skyaih_psi_key', '' ) ) {
			return rest_ensure_response( array( 'speed' => null ) );
		}
		if ( null === $report['speed'] ) {
			if ( self::over_limit( 'speed', 2, 10 * MINUTE_IN_SECONDS ) || self::over_limit( 'speed-all', 40, HOUR_IN_SECONDS, false ) ) {
				return rest_ensure_response( array( 'speed' => null ) );
			}
			$report['speed'] = SKYAIH_Audit::pagespeed( $report['url'] );
			set_transient( 'skyaih_audit_' . $token, $report, HOUR_IN_SECONDS );
		}
		return rest_ensure_response( array( 'speed' => $report['speed'] ? array( 'score' => $report['speed']['score'] ) : null ) );
	}

	/**
	 * Proxy headers can be forged by anyone who reaches the server directly, so
	 * they are read only when the owner says a proxy is in front of the site.
	 */
	private static function visitor_ip() {
		$proxy = SKYAIH_Settings::get()['proxy'];
		$value = '';
		if ( 'cloudflare' === $proxy && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$value = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( 'forwarded' === $proxy && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// The last entry is the one added by the nearest proxy.
			$chain = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$value = trim( end( $chain ) );
		}
		if ( ! filter_var( $value, FILTER_VALIDATE_IP ) ) {
			$value = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}
		return $value;
	}

	private static function over_limit( $bucket, $max, $seconds, $per_visitor = true ) {
		$key  = 'skyaih_rate_' . substr( wp_hash( $bucket . '|' . ( $per_visitor ? self::visitor_ip() : 'all' ) . '|' . floor( time() / $seconds ) ), 0, 20 );
		$used = (int) get_transient( $key );
		if ( $used >= $max ) {
			return true;
		}
		set_transient( $key, $used + 1, 2 * $seconds );
		return false;
	}

	public static function lead( WP_REST_Request $request ) {
		$settings = SKYAIH_Settings::get();
		if ( ! $settings['support_enabled'] || ! $settings['lead_enabled'] ) {
			return new WP_Error( 'skyaih_off', __( 'Enquiries are turned off.', 'skymoon-ai-hub' ), array( 'status' => 403 ) );
		}
		$text = function ( $key, $max ) use ( $request ) {
			$value = $request->get_param( $key );
			return is_string( $value ) ? substr( trim( sanitize_text_field( $value ) ), 0, $max ) : '';
		};
		// A field people never see; only bots fill it.
		if ( '' !== $text( 'website', 100 ) ) {
			return rest_ensure_response( array( 'ok' => true ) );
		}

		$name    = $text( 'name', 100 );
		$email   = $text( 'email', 190 );
		$phone   = $text( 'phone', 30 );
		$raw     = $request->get_param( 'message' );
		$message = is_string( $raw ) ? substr( trim( sanitize_textarea_field( $raw ) ), 0, 1000 ) : '';
		$digits  = strlen( preg_replace( '/\D/', '', $phone ) );

		$error = '';
		if ( '' === $name ) {
			$error = __( 'Please enter your name.', 'skymoon-ai-hub' );
		} elseif ( '' === $email && '' === $phone ) {
			$error = __( 'Please enter an email address or a phone number.', 'skymoon-ai-hub' );
		} elseif ( '' !== $email && ! is_email( $email ) ) {
			$error = __( 'Please check the email address.', 'skymoon-ai-hub' );
		} elseif ( '' !== $phone && ( $digits < 7 || $digits > 15 ) ) {
			$error = __( 'Please check the phone number.', 'skymoon-ai-hub' );
		} elseif ( true !== $request->get_param( 'consent' ) ) {
			$error = __( 'Please tick the consent box.', 'skymoon-ai-hub' );
		}
		if ( $error ) {
			return new WP_Error( 'skyaih_invalid', $error, array( 'status' => 400 ) );
		}
		if ( self::over_limit( 'lead', 3, 10 * MINUTE_IN_SECONDS ) || self::over_limit( 'lead-all', 40, HOUR_IN_SECONDS, false ) ) {
			return new WP_Error( 'skyaih_rate', __( 'Too many enquiries. Please try again later.', 'skymoon-ai-hub' ), array( 'status' => 429 ) );
		}

		// A visitor who asked for the full audit report gets it once their details are saved.
		$report = null;
		$param  = $request->get_param( 'audit' );
		$stored = is_string( $param ) && preg_match( '/^[A-Za-z0-9]{20}$/', $param ) ? get_transient( 'skyaih_audit_' . $param ) : false;
		if ( is_array( $stored ) && self::audit_allowed() ) {
			$report  = $stored;
			$summary = SKYAIH_Audit::as_text( $stored['url'], $stored['score'], $stored['checks'], $stored['speed'] );
			$message = '' === $message ? $summary : $message . "\n\n" . $summary;
		}

		$page = $request->get_param( 'page' );
		$id   = SKYAIH_Leads::create( array(
			'name'    => $name,
			'email'   => $email,
			'phone'   => $phone,
			'message' => $message,
			'page'    => is_string( $page ) ? esc_url_raw( substr( $page, 0, 300 ) ) : '',
			'consent' => $settings['consent_text'],
		) );
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'skyaih_save', __( 'Your enquiry could not be saved. Please try again.', 'skymoon-ai-hub' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'ok' => true, 'report' => $report ? $report['checks'] : null ) );
	}

	public static function chat( WP_REST_Request $request ) {
		$settings = SKYAIH_Settings::get();
		if ( ! $settings['support_enabled'] ) {
			return new WP_Error( 'skyaih_off', __( 'Chat is turned off.', 'skymoon-ai-hub' ), array( 'status' => 403 ) );
		}

		$message = trim( sanitize_text_field( $request->get_param( 'message' ) ) );
		if ( '' === $message || strlen( $message ) > 300 ) {
			return new WP_Error( 'skyaih_length', __( 'Please ask a question of up to 300 characters.', 'skymoon-ai-hub' ), array( 'status' => 400 ) );
		}

		if ( self::over_limit( 'chat', self::LIMIT_PER_MINUTE, MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'skyaih_rate', __( 'Too many questions. Please wait a minute.', 'skymoon-ai-hub' ), array( 'status' => 429 ) );
		}

		// Urgent medical wording gets a fixed safety message. Nothing about it is stored or sent to AI.
		if ( '' !== $settings['emergency_text'] && SKYAIH_Text::is_emergency( $message ) ) {
			return rest_ensure_response( array( 'type' => 'safety', 'answer' => $settings['emergency_text'], 'sources' => array(), 'offer_lead' => false ) );
		}

		$result               = SKYAIH_Search::answer( $message );
		SKYAIH_History::record( $message, $result, $request->get_param( 'session' ), $request->get_param( 'page' ) );
		$result['offer_lead'] = $settings['lead_enabled'] && ( 'none' === $result['type'] || SKYAIH_Text::wants_contact( $message ) );
		return rest_ensure_response( $result );
	}
}
