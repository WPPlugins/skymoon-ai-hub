<?php
defined( 'ABSPATH' ) || exit;

/**
 * Smart setup: reads the site's own published content and works out what the
 * chat needs, so the owner only reviews instead of typing. It finds the
 * business's contact details and opening hours, the questions and answers
 * already on the site, the kind of business, and the theme colour.
 *
 * Everything is read from this site. Nothing is sent anywhere, and nothing is
 * invented: every answer is text the owner already published.
 */
class SKYAIH_Scanner {

	const MAX_POSTS  = 150;
	const MAX_FAQS   = 20;
	const PLAN_HOURS = 1;

	// ---------------------------------------------------------------------
	// Reading text (no WordPress functions, so these can be tested alone).
	// ---------------------------------------------------------------------

	/** The visible text of some HTML, one block of text per line. */
	public static function lines( $html ) {
		$html = preg_replace( '#<(script|style|noscript|svg|template|head)\b.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#<!--.*?-->#s', ' ', $html );
		$html = preg_replace( '#</?(p|h[1-6]|li|ul|ol|div|section|article|summary|details|dt|dd|tr|br|header|footer|nav|blockquote|button|address)\b[^>]*>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$out  = array();
		foreach ( explode( "\n", $text ) as $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', str_replace( "\xc2\xa0", ' ', $line ) ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/** Question and answer pairs already written on the page. */
	public static function faq_pairs( array $lines ) {
		$pairs = array();
		$count = count( $lines );
		for ( $i = 0; $i < $count; $i++ ) {
			$q = preg_replace( '/^\s*(?:q(?:uestion)?\s*[:.\-)]|\d+\s*[.)])\s*/i', '', $lines[ $i ] );
			if ( ! self::is_question( $q ) ) {
				continue;
			}
			$answer = '';
			for ( $j = $i + 1; $j < $count && $j <= $i + 3; $j++ ) {
				$next = $lines[ $j ];
				if ( '?' === substr( $next, -1 ) || strlen( $next ) < 20 ) {
					break;
				}
				$answer .= ( '' === $answer ? '' : ' ' ) . $next;
				if ( strlen( $answer ) >= 450 ) {
					break;
				}
			}
			$answer = self::shorten( $answer, 450 );
			if ( strlen( $answer ) >= 25 ) {
				$pairs[] = array( 'q' => $q, 'a' => $answer );
			}
		}
		return $pairs;
	}

	private static function is_question( $line ) {
		return strlen( $line ) >= 12 && strlen( $line ) <= 140 && '?' === substr( $line, -1 )
			&& preg_match( '/^(what|how|do|does|did|can|could|is|are|will|would|should|where|when|why|which|who|am|may|have|has)\b/i', $line );
	}

	private static function shorten( $text, $limit ) {
		$text = trim( $text );
		if ( strlen( $text ) <= $limit ) {
			return $text;
		}
		$cut = substr( $text, 0, $limit );
		$end = max( strrpos( $cut, '. ' ), strrpos( $cut, '! ' ), strrpos( $cut, '? ' ) );
		if ( $end && $end > $limit * 0.5 ) {
			return substr( $cut, 0, $end + 1 );
		}
		$space = strrpos( $cut, ' ' );
		return rtrim( $space ? substr( $cut, 0, $space ) : $cut, ' ,;:' ) . '...';
	}

	/** Phone numbers, email addresses, opening hours and an address found in a page. */
	public static function facts( $html ) {
		$facts = array( 'phones' => array(), 'emails' => array(), 'hours' => array(), 'address' => '' );
		$html  = (string) $html;

		if ( preg_match_all( '/href=["\']tel:([^"\']+)["\']/i', $html, $m ) ) {
			foreach ( $m[1] as $raw ) {
				self::add_phone( $facts, rawurldecode( $raw ) );
			}
		}
		if ( preg_match_all( '/href=["\']mailto:([^"\'?]+)/i', $html, $m ) ) {
			foreach ( $m[1] as $raw ) {
				self::add_email( $facts, rawurldecode( $raw ) );
			}
		}
		if ( preg_match_all( '#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $html, $m ) ) {
			foreach ( $m[1] as $json ) {
				$data = json_decode( trim( $json ), true );
				if ( is_array( $data ) ) {
					self::from_schema( $data, $facts );
				}
			}
		}

		foreach ( self::lines( $html ) as $line ) {
			if ( preg_match( '/\b(?:call|phone|tel|mobile|whatsapp|contact)\b[^\d+]{0,25}(\+?\d[\d\s().\-]{7,18}\d)/i', $line, $m ) ) {
				self::add_phone( $facts, $m[1] );
			}
			if ( preg_match_all( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $line, $m ) ) {
				foreach ( $m[0] as $email ) {
					self::add_email( $facts, $email );
				}
			}
			$hours = self::hours_in( $line );
			if ( '' !== $hours && ! in_array( $hours, $facts['hours'], true ) ) {
				$facts['hours'][] = $hours;
			}
			if ( '' === $facts['address'] && preg_match( '/^(?:address|visit us|find us|our (?:office|clinic|shop|store|location)|location)\s*[:\-–]\s*(.{15,160})$/i', $line, $m ) ) {
				$facts['address'] = trim( $m[1] );
			}
		}
		$facts['hours'] = array_slice( $facts['hours'], 0, 2 );
		return $facts;
	}

	public static function hours_in( $line ) {
		$day = '(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?';
		$sep = '(?:-|–|—|to|&|and|,)';
		$re  = "/\\b{$day}\\s*(?:{$sep}\\s*{$day}\\s*)?[:\\-–,]?\\s*\\d{1,2}(?::\\d{2})?\\s*(?:am|pm)?\\s*(?:-|–|—|to)\\s*\\d{1,2}(?::\\d{2})?\\s*(?:am|pm)?/i";
		if ( preg_match( $re, $line, $m ) && ( preg_match( '/am|pm|:/i', $m[0] ) ) ) {
			return substr( trim( $m[0] ), 0, 100 );
		}
		if ( preg_match( '/\bopen\b[^.]{0,20}(?:24\s*\/\s*7|24 hours)/i', $line, $m ) ) {
			return 'Open 24 hours';
		}
		return '';
	}

	private static function add_phone( array &$facts, $raw ) {
		$raw    = trim( preg_replace( '/[^\d+\s().\-]/', '', $raw ) );
		$digits = strlen( preg_replace( '/\D/', '', $raw ) );
		// A date such as 2026-12-06 has eight digits too, so dates are skipped.
		if ( $digits < 7 || $digits > 15 || preg_match( '/^\d{4}[-.]\d{1,2}[-.]\d{1,2}$/', $raw ) ) {
			return;
		}
		$key = preg_replace( '/\D/', '', $raw );
		foreach ( $facts['phones'] as $have ) {
			if ( preg_replace( '/\D/', '', $have ) === $key ) {
				return;
			}
		}
		$facts['phones'][] = trim( preg_replace( '/\s+/', ' ', $raw ) );
	}

	private static function add_email( array &$facts, $email ) {
		$email = strtolower( trim( $email ) );
		if ( ! preg_match( '/^[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}$/', $email ) || preg_match( '/\.(png|jpe?g|gif|svg|webp)$|example\.|sentry|wixpress|yourdomain|domain\.com/', $email ) ) {
			return;
		}
		if ( ! in_array( $email, $facts['emails'], true ) ) {
			$facts['emails'][] = $email;
		}
	}

	/** Business details that sites publish for search engines (JSON-LD). */
	private static function from_schema( array $node, array &$facts ) {
		foreach ( $node as $key => $value ) {
			if ( 'telephone' === $key && is_string( $value ) ) {
				self::add_phone( $facts, $value );
			} elseif ( 'email' === $key && is_string( $value ) ) {
				self::add_email( $facts, $value );
			} elseif ( 'openingHours' === $key ) {
				foreach ( (array) $value as $h ) {
					if ( is_string( $h ) && '' !== trim( $h ) ) {
						$facts['hours'][] = substr( trim( wp_strip_all_tags( $h ) ), 0, 100 );
					}
				}
			} elseif ( 'address' === $key && is_array( $value ) && '' === $facts['address'] ) {
				$bits = array();
				foreach ( array( 'streetAddress', 'addressLocality', 'addressRegion', 'postalCode' ) as $part ) {
					if ( ! empty( $value[ $part ] ) && is_string( $value[ $part ] ) ) {
						$bits[] = $value[ $part ];
					}
				}
				$facts['address'] = implode( ', ', $bits );
			} elseif ( is_array( $value ) ) {
				self::from_schema( $value, $facts );
			}
		}
	}

	/** Guesses the kind of business from its words. Returns 'clinic', 'legal', 'home' or ''. */
	public static function industry( $text ) {
		$lists = array(
			'clinic' => array( 'doctor', 'clinic', 'patient', 'appointment', 'treatment', 'dental', 'dentist', 'hospital', 'medical', 'physician', 'therapy', 'therapist', 'surgery', 'diagnosis', 'healthcare' ),
			'legal'  => array( 'lawyer', 'attorney', 'law firm', 'legal', 'litigation', 'advocate', 'solicitor', 'counsel', 'court', 'barrister', 'notary', 'accountant', 'tax return' ),
			'home'   => array( 'plumber', 'plumbing', 'electrician', 'repair', 'roof', 'cleaning', 'handyman', 'renovation', 'installation', 'hvac', 'pest control', 'painting', 'carpentry', 'leak', 'quote' ),
		);
		$text   = strtolower( $text );
		$scores = array();
		foreach ( $lists as $key => $words ) {
			$hits = 0;
			foreach ( $words as $word ) {
				if ( false !== strpos( $text, $word ) ) {
					++$hits;
				}
			}
			$scores[ $key ] = $hits;
		}
		arsort( $scores );
		$keys   = array_keys( $scores );
		$top    = $scores[ $keys[0] ];
		$second = $scores[ $keys[1] ];
		return $top >= 3 && $top >= $second * 1.5 ? $keys[0] : '';
	}

	/** Relative brightness, 0 (black) to 1 (white). */
	public static function luminance( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$out = 0;
		foreach ( array( array( 0.2126, 0 ), array( 0.7152, 2 ), array( 0.0722, 4 ) ) as $part ) {
			list( $weight, $at ) = $part;
			$c    = hexdec( substr( $hex, $at, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$out += $weight * $c;
		}
		return $out;
	}

	/** A colour dark enough for white text, close to the given one. */
	public static function readable( $hex ) {
		$hex = '#' . ltrim( $hex, '#' );
		if ( ! preg_match( '/^#([0-9a-f]{6}|[0-9a-f]{3})$/i', $hex ) ) {
			return '';
		}
		for ( $i = 0; $i < 8; $i++ ) {
			if ( 1.05 / ( self::luminance( $hex ) + 0.05 ) >= 4.5 ) {
				return strtolower( $hex );
			}
			$hex = self::darken( $hex, 0.12 );
		}
		return '';
	}

	public static function darken( $hex, $by ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$out = '#';
		foreach ( array( 0, 2, 4 ) as $at ) {
			$out .= str_pad( dechex( (int) round( hexdec( substr( $hex, $at, 2 ) ) * ( 1 - $by ) ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	// ---------------------------------------------------------------------
	// Scanning this site.
	// ---------------------------------------------------------------------

	public static function init() {
		add_action( 'admin_post_skyaih_scan', array( __CLASS__, 'run' ) );
		add_action( 'admin_post_skyaih_scan_apply', array( __CLASS__, 'apply' ) );
	}

	private static function plan_key() {
		return 'skyaih_plan_' . get_current_user_id();
	}

	public static function plan() {
		$plan = get_transient( self::plan_key() );
		return is_array( $plan ) ? $plan : null;
	}

	/** The plain-text address of the site's own page, to see content that page builders draw at display time. */
	private static function rendered( $url ) {
		$verify   = (bool) apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$response = wp_remote_get( $url, array( 'timeout' => 6, 'redirection' => 2, 'limit_response_size' => 600000, 'sslverify' => $verify, 'headers' => array( 'Accept' => 'text/html' ) ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/** The rendered home page shows its own content, or the latest posts, so their exclusion settings apply to it. */
	private static function home_allowed() {
		if ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ) {
			return SKYAIH_Privacy::allowed( (int) get_option( 'page_on_front' ) );
		}
		$shown = get_posts( array( 'numberposts' => (int) get_option( 'posts_per_page' ), 'post_status' => 'publish', 'fields' => 'ids', 'suppress_filters' => true ) );
		foreach ( array_merge( $shown, (array) get_option( 'sticky_posts' ) ) as $id ) {
			if ( ! SKYAIH_Privacy::allowed( (int) $id ) ) {
				return false;
			}
		}
		return true;
	}

	public static function scan( $use_ai = false ) {
		$settings = SKYAIH_Settings::get();
		$types    = $settings['post_types'] ? $settings['post_types'] : array( 'page', 'post' );
		$posts    = get_posts( array(
			'post_type'        => $types,
			'post_status'      => 'publish',
			'has_password'     => false,
			'posts_per_page'   => self::MAX_POSTS,
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'suppress_filters' => true,
		) );

		$pairs  = array();
		$found  = array( 'phones' => array(), 'emails' => array(), 'hours' => array(), 'address' => '' );
		$tally  = array( 'phones' => array(), 'emails' => array(), 'hours' => array() );
		$sample = get_bloginfo( 'name' ) . ' ' . get_bloginfo( 'description' );
		$read   = 0;
		$chars  = 0;
		$pages  = array();

		$merge = function ( array $facts ) use ( &$found, &$tally ) {
			foreach ( array( 'phones', 'emails', 'hours' ) as $kind ) {
				foreach ( $facts[ $kind ] as $item ) {
					$tally[ $kind ][ $item ] = ( isset( $tally[ $kind ][ $item ] ) ? $tally[ $kind ][ $item ] : 0 ) + 1;
				}
			}
			if ( '' === $found['address'] && '' !== $facts['address'] ) {
				$found['address'] = $facts['address'];
			}
		};

		foreach ( $posts as $post ) {
			if ( ! SKYAIH_Privacy::allowed( $post->ID ) || $chars > 400000 ) {
				continue;
			}
			$html   = (string) $post->post_content;
			$chars += strlen( $html );
			++$read;
			$lines = self::lines( $html );
			foreach ( self::faq_pairs( $lines ) as $pair ) {
				$pair['source'] = $post->post_title;
				$pairs[]        = $pair;
			}
			$merge( self::facts( $html ) );
			$sample .= ' ' . $post->post_title . ' ' . substr( implode( ' ', $lines ), 0, 600 );
			$pages[ $post->ID ] = $post;
		}

		// Headers, footers and page-builder content are drawn when the page is shown, so read the front page and any contact page as visitors see them.
		$urls = self::home_allowed() ? array( home_url( '/' ) ) : array();
		foreach ( $pages as $post ) {
			if ( count( $urls ) < 4 && preg_match( '/contact|about|location|visit|reach/i', $post->post_name . ' ' . $post->post_title ) ) {
				$urls[] = get_permalink( $post );
			}
		}
		foreach ( $urls as $url ) {
			$html = self::rendered( $url );
			if ( '' !== $html ) {
				$merge( self::facts( $html ) );
				$label = home_url( '/' ) === $url ? __( 'your home page', 'skymoon-ai-hub' ) : __( 'your contact page', 'skymoon-ai-hub' );
				foreach ( self::faq_pairs( self::lines( $html ) ) as $pair ) {
					$pair['source'] = $label;
					$pairs[]        = $pair;
				}
			}
		}

		foreach ( array( 'phones', 'emails', 'hours' ) as $kind ) {
			arsort( $tally[ $kind ] );
			$found[ $kind ] = array_slice( array_keys( $tally[ $kind ] ), 0, 'hours' === $kind ? 1 : 2 );
		}

		// Existing FAQs are never duplicated.
		$have = array();
		foreach ( get_posts( array( 'post_type' => 'skyaih_faq', 'post_status' => 'any', 'posts_per_page' => 500, 'fields' => 'ids' ) ) as $id ) {
			$have[ SKYAIH_Text::normalise( get_the_title( $id ) ) ] = true;
		}

		$faqs = array();
		$add  = function ( $q, $a, $source, $ai = false ) use ( &$faqs, &$have ) {
			$norm = SKYAIH_Text::normalise( $q );
			if ( '' === $norm || isset( $have[ $norm ] ) || count( $faqs ) >= SKYAIH_Scanner::MAX_FAQS ) {
				return;
			}
			$have[ $norm ] = true;
			$faqs[]        = array( 'q' => $q, 'a' => $a, 'source' => $source, 'ai' => $ai );
		};

		$ways = array();
		if ( $found['phones'] ) {
			/* translators: %s: phone number. */
			$ways[] = sprintf( __( 'call us on %s', 'skymoon-ai-hub' ), $found['phones'][0] );
		}
		if ( $found['emails'] ) {
			/* translators: %s: email address. */
			$ways[] = sprintf( __( 'email %s', 'skymoon-ai-hub' ), $found['emails'][0] );
		}
		if ( $ways ) {
			$add( __( 'How can I contact you?', 'skymoon-ai-hub' ), ucfirst( implode( __( ' or ', 'skymoon-ai-hub' ), $ways ) ) . '. ' . __( 'You can also leave your details in this chat and we will get back to you.', 'skymoon-ai-hub' ), __( 'your contact details', 'skymoon-ai-hub' ) );
		}
		if ( $found['hours'] ) {
			/* translators: %s: opening hours. */
			$add( __( 'What are your opening hours?', 'skymoon-ai-hub' ), sprintf( __( 'We are open %s.', 'skymoon-ai-hub' ), $found['hours'][0] ), __( 'your opening hours', 'skymoon-ai-hub' ) );
		}
		if ( '' !== $found['address'] ) {
			/* translators: %s: street address. */
			$add( __( 'Where are you located?', 'skymoon-ai-hub' ), sprintf( __( 'You can find us at %s.', 'skymoon-ai-hub' ), $found['address'] ), __( 'your address', 'skymoon-ai-hub' ) );
		}
		foreach ( $pairs as $pair ) {
			/* translators: %s: page title. */
			$add( $pair['q'], $pair['a'], sprintf( __( 'the page "%s"', 'skymoon-ai-hub' ), $pair['source'] ) );
		}

		$ai_note = '';
		if ( $use_ai && SKYAIH_AI::enabled() && $pages ) {
			$docs  = array();
			$total = 0;
			foreach ( $pages as $post ) {
				$body = substr( implode( ' ', self::lines( $post->post_content ) ), 0, 900 );
				if ( strlen( $body ) < 80 ) {
					continue;
				}
				$docs[] = array( 'title' => $post->post_title, 'body' => $body );
				$total += strlen( $body );
				if ( $total > 9000 ) {
					break;
				}
			}
			$drafts = $docs ? SKYAIH_AI::draft_faqs( $docs ) : array();
			if ( null === $drafts ) {
				$ai_note = __( 'The AI could not be reached, so only answers found on your website are shown.', 'skymoon-ai-hub' );
			} else {
				foreach ( $drafts as $draft ) {
					$add( $draft['q'], $draft['a'], __( 'an AI draft, please check it', 'skymoon-ai-hub' ), true );
				}
			}
		}

		return array(
			'ai_note'  => $ai_note,
			'site'     => get_bloginfo( 'name' ),
			'read'     => $read,
			'facts'    => $found,
			'industry' => self::industry( $sample ),
			'faqs'     => $faqs,
			'color'    => self::theme_color(),
			'email'    => $settings['notify_email'] ? $settings['notify_email'] : get_option( 'admin_email' ),
		);
	}

	/** The theme's main colour, if it has one dark enough for white text. */
	public static function theme_color() {
		$palette = array();
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$set     = wp_get_global_settings( array( 'color', 'palette' ) );
			$palette = is_array( $set ) && isset( $set['theme'] ) ? $set['theme'] : array();
		}
		if ( ! $palette ) {
			$support = get_theme_support( 'editor-color-palette' );
			$palette = is_array( $support ) && isset( $support[0] ) ? $support[0] : array();
		}
		$pick = '';
		foreach ( array( '/primary|brand|main/i', '/accent|secondary/i', '/./' ) as $pattern ) {
			foreach ( $palette as $item ) {
				if ( ! empty( $item['color'] ) && ! empty( $item['slug'] ) && preg_match( $pattern, $item['slug'] ) ) {
					$candidate = self::readable( $item['color'] );
					if ( '' !== $candidate && self::saturated( $candidate ) ) {
						$pick = $candidate;
						break 2;
					}
				}
			}
		}
		return '' === $pick ? null : array( $pick, self::darken( $pick, 0.22 ) );
	}

	/** Greys and near-blacks make dull chat colours, so only real colours count. */
	private static function saturated( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$rgb = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		return ( max( $rgb ) - min( $rgb ) ) >= 40;
	}

	// ---------------------------------------------------------------------
	// Admin actions.
	// ---------------------------------------------------------------------

	public static function run() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'skymoon-ai-hub' ) );
		}
		check_admin_referer( 'skyaih_scan' );
		// phpcs:ignore WordPress.Security.NonceVerification -- the nonce was checked above.
		$use_ai = ! empty( $_POST['use_ai'] );
		set_transient( self::plan_key(), self::scan( $use_ai ), self::PLAN_HOURS * HOUR_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=skyaih-setup&step=2' ) );
		exit;
	}

	public static function apply() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'skymoon-ai-hub' ) );
		}
		check_admin_referer( 'skyaih_scan_apply' );
		$plan = self::plan();
		if ( ! $plan ) {
			wp_safe_redirect( admin_url( 'admin.php?page=skyaih-setup&step=1' ) );
			exit;
		}

		// Only the FAQs the owner left ticked are saved, with any edits they made.
		$added     = 0;
		$questions = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each field is sanitised below.
		$rows = isset( $_POST['faq'] ) && is_array( $_POST['faq'] ) ? wp_unslash( $_POST['faq'] ) : array();
		foreach ( array_slice( $rows, 0, self::MAX_FAQS ) as $row ) {
			if ( empty( $row['use'] ) || ! is_array( $row ) ) {
				continue;
			}
			$q = isset( $row['q'] ) ? substr( sanitize_text_field( $row['q'] ), 0, 140 ) : '';
			$a = isset( $row['a'] ) ? substr( sanitize_textarea_field( $row['a'] ), 0, 800 ) : '';
			if ( '' === $q || '' === $a ) {
				continue;
			}
			$id = wp_insert_post( wp_slash( array( 'post_type' => 'skyaih_faq', 'post_status' => 'publish', 'post_title' => $q, 'post_content' => $a ) ) );
			if ( $id && ! is_wp_error( $id ) ) {
				++$added;
				$questions[] = $q;
			}
		}

		$pack = isset( $_POST['pack'] ) ? sanitize_key( wp_unslash( $_POST['pack'] ) ) : '';
		if ( '' !== $pack ) {
			SKYAIH_Packs::apply_settings( $pack );
		}
		$settings = SKYAIH_Settings::get();
		if ( ! empty( $_POST['suggest'] ) && $questions ) {
			$settings['suggestions'] = implode( "\n", array_slice( $questions, 0, 4 ) );
		}
		if ( ! empty( $_POST['colors'] ) && ! empty( $plan['color'] ) ) {
			$settings['color']  = $plan['color'][0];
			$settings['color2'] = $plan['color'][1];
		}
		if ( ! empty( $_POST['site_name'] ) && '' !== $plan['site'] ) {
			/* translators: %s: website name. */
			$settings['greeting'] = '' === $pack ? sprintf( __( 'Hi! Ask me anything about %s, or leave your details and we will get back to you.', 'skymoon-ai-hub' ), $plan['site'] ) : $settings['greeting'];
		}
		$email = isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '';
		if ( '' !== $email ) {
			$settings['notify_email'] = $email;
		}
		update_option( 'skyaih_settings', $settings );
		delete_transient( self::plan_key() );
		wp_safe_redirect( admin_url( 'admin.php?page=skyaih-setup&step=3&added=' . $added ) );
		exit;
	}
}
