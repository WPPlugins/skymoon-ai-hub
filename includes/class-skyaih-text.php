<?php
defined( 'ABSPATH' ) || exit;

/** English-only text matching. No WordPress calls, so it can be tested on its own. */
class SKYAIH_Text {

	const STOP_WORDS = array(
		'a', 'about', 'am', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'can', 'could', 'did', 'do', 'does',
		'for', 'from', 'get', 'give', 'has', 'have', 'hello', 'hey', 'hi', 'how', 'i', 'if', 'in', 'is', 'it',
		'know', 'me', 'my', 'need', 'of', 'on', 'or', 'our', 'please', 'tell', 'that', 'the', 'there', 'this',
		'to', 'want', 'was', 'we', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'would',
		'you', 'your',
	);

	public static function words( $text ) {
		preg_match_all( '/[a-z0-9]+/', strtolower( (string) $text ), $matches );
		return array_map( array( __CLASS__, 'stem' ), $matches[0] );
	}

	/** Light plural folding: "services" and "service" match. */
	public static function stem( $word ) {
		if ( strlen( $word ) > 4 && 'ies' === substr( $word, -3 ) ) {
			return substr( $word, 0, -3 ) . 'y';
		}
		if ( strlen( $word ) > 3 && 's' === substr( $word, -1 ) && 'ss' !== substr( $word, -2 ) ) {
			return substr( $word, 0, -1 );
		}
		return $word;
	}

	public static function keywords( $question ) {
		preg_match_all( '/[a-z0-9]+/', strtolower( (string) $question ), $matches );
		$words = array_diff( $matches[0], self::STOP_WORDS );
		$words = array_filter( $words, function ( $w ) {
			return strlen( $w ) > 1;
		} );
		return array_slice( array_values( array_unique( array_map( array( __CLASS__, 'stem' ), $words ) ) ), 0, 8 );
	}

	/**
	 * Returns 0 when half or fewer of the keywords appear, so that one
	 * incidental word does not produce a confident-looking wrong answer.
	 */
	public static function score( array $keywords, $title, $body ) {
		if ( ! $keywords ) {
			return 0;
		}
		$in_title = array_count_values( self::words( $title ) );
		$in_body  = array_count_values( self::words( $body ) );
		$score    = 0;
		$found    = 0;
		foreach ( $keywords as $word ) {
			$title_hit = isset( $in_title[ $word ] );
			$body_hits = isset( $in_body[ $word ] ) ? $in_body[ $word ] : 0;
			if ( $title_hit || $body_hits ) {
				++$found;
				$score += ( $title_hit ? 5 : 0 ) + min( 3, $body_hits );
			}
		}
		$coverage = $found / count( $keywords );
		// More than half must match, so "sell kayaks" does not answer from a page about selling bicycles.
		return $found * 2 <= count( $keywords ) && count( $keywords ) > 1 ? 0 : $score * $coverage;
	}

	/** Removes tags left by page builders whose shortcodes are not loaded. Their inner text stays. */
	public static function strip_shortcode_tags( $text ) {
		// Only closing tags, tags with attributes="..." and names like et_pb_text count,
		// so ordinary bracketed words such as [Mon to Sat] are left alone.
		$patterns = array(
			'/\[\/[a-z][a-z0-9_-]*\]/i',
			'/\[[a-z][a-z0-9_-]*\s[^\[\]]*=[^\[\]]*\]/i',
			'/\[[a-z][a-z0-9]*[_-][a-z0-9_-]*\s*\/?\]/i',
		);
		$text = preg_replace( $patterns, ' ', (string) $text );
		return trim( preg_replace( '/[ \t]{2,}/', ' ', $text ) );
	}

	/** True when the words suggest a medical emergency or self-harm. A blunt safety net, not a diagnosis. */
	public static function is_emergency( $question ) {
		return (bool) preg_match( '/\b(chest pain|heart attack|can(\'|no)?t breathe|cannot breathe|trouble breathing|difficulty breathing|not breathing|stroke|overdos(e|ed)|poison(ed|ing)?|suicid(e|al)|kill myself|end my life|self[- ]harm|severe bleeding|bleeding (heavily|badly)|unconscious|seizure|ambulance|medical emergency)\b/i', (string) $question );
	}

	/** True when the visitor is asking for a person to get in touch. */
	public static function wants_contact( $question ) {
		return (bool) preg_match( '/\b(contact|call ?back|call me|email me|reach (me|you)|(talk|speak) (to|with)|get in touch|quote|appointment|book(ing)?|enquir(y|e)|inquir(y|e))\b/i', (string) $question );
	}

	/** The sentence holding the most keywords, plus what follows it. */
	public static function excerpt( array $keywords, $body, $limit = 240 ) {
		$body      = trim( preg_replace( '/\s+/', ' ', (string) $body ) );
		$sentences = preg_split( '/(?<=[.!?])\s+/', $body );
		$best      = 0;
		$best_hits = 0;
		foreach ( $sentences as $i => $sentence ) {
			$hits = count( array_intersect( $keywords, self::words( $sentence ) ) );
			if ( $hits > $best_hits ) {
				$best      = $i;
				$best_hits = $hits;
			}
		}
		$out = implode( ' ', array_slice( $sentences, $best ) );
		if ( strlen( $out ) <= $limit ) {
			return $out;
		}
		$cut   = substr( $out, 0, $limit );
		$space = strrpos( $cut, ' ' );
		return rtrim( $space ? substr( $cut, 0, $space ) : $cut, ' ,;:' ) . '...';
	}

	/** Hides email addresses and phone numbers before a question is saved. */
	public static function mask( $text, $numbers = true ) {
		$text = preg_replace( '/[^\s@<>]+@[^\s@<>]+\.[a-z]{2,}/i', '[email]', (string) $text );
		// Answers come from the owner's own pages, so their phone numbers stay.
		return $numbers ? preg_replace( '/\+?\d(?:[\s().\-]*\d){6,}/', '[number]', $text ) : $text;
	}

	/** Same question, different punctuation or capitals, counts once. */
	public static function normalise( $text ) {
		$text = trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', strtolower( (string) $text ) ) );
		return substr( $text, 0, 180 );
	}

	/** "/path | greeting" lines; a path ending in * also covers the pages below it. */
	public static function greeting_for( $path, $rules, $default ) {
		$path = '/' . trim( (string) $path, '/' );
		foreach ( explode( "\n", (string) $rules ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( 2 !== count( $parts ) || '' === $parts[1] || 0 !== strpos( $parts[0], '/' ) ) {
				continue;
			}
			$wild = '*' === substr( $parts[0], -1 );
			$rule = '/' . trim( rtrim( $parts[0], '*' ), '/' );
			if ( $path === $rule || ( $wild && 0 === strpos( $path, rtrim( $rule, '/' ) . '/' ) ) ) {
				return $parts[1];
			}
		}
		return $default;
	}

	/** Whether a path is listed, one per line; a line ending in * also covers the pages below it. */
	public static function path_listed( $path, $list ) {
		foreach ( explode( "\n", (string) $list ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line && 'yes' === self::greeting_for( $path, $line . ' | yes', '' ) ) {
				return true;
			}
		}
		return false;
	}
}
