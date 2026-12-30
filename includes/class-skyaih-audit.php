<?php
defined( 'ABSPATH' ) || exit;

/**
 * Free website audit: fetches one page, checks basic SEO, content and speed signals,
 * and scores it. The analysis only needs wp_parse_url, so tests can run it on its own.
 */
class SKYAIH_Audit {

	const MAX_BYTES = 1500000;

	/** One check: group, label, status (pass|warn|fail), what was found, and what to do. */
	private static function item( $group, $label, $status, $detail, $tip ) {
		return array( 'group' => $group, 'label' => $label, 'status' => $status, 'detail' => $detail, 'tip' => $tip );
	}

	private static function by_length( $length, $min, $max ) {
		if ( 0 === $length ) {
			return 'fail';
		}
		return $length >= $min && $length <= $max ? 'pass' : 'warn';
	}

	/**
	 * @param string $html  The page source.
	 * @param string $url   Final address of the page.
	 * @param int    $ms    Server response time in milliseconds, 0 if unknown.
	 * @param int    $bytes Size of the page source.
	 * @return array|null   Checks, or null when the page cannot be read.
	 */
	public static function analyse( $html, $url, $ms = 0, $bytes = 0 ) {
		if ( ! class_exists( 'DOMDocument' ) || '' === trim( (string) $html ) ) {
			return null;
		}
		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded ) {
			return null;
		}
		$xpath = new DOMXPath( $dom );
		$text  = function ( $query ) use ( $xpath ) {
			$node = $xpath->query( $query )->item( 0 );
			return $node ? trim( preg_replace( '/\s+/', ' ', $node->textContent ) ) : '';
		};
		$attr  = function ( $query, $name ) use ( $xpath ) {
			$node = $xpath->query( $query )->item( 0 );
			return $node instanceof DOMElement ? trim( $node->getAttribute( $name ) ) : '';
		};
		$count = function ( $query ) use ( $xpath ) {
			return $xpath->query( $query )->length;
		};
		$meta  = function ( $key, $value ) use ( $attr ) {
			return $attr( "//meta[translate(@{$key},'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='{$value}']", 'content' );
		};

		$checks = array();
		$seo    = 'SEO';

		$https    = 0 === stripos( $url, 'https://' );
		$checks[] = self::item( $seo, 'Secure connection (https)', $https ? 'pass' : 'fail', $https ? 'The page loads over https.' : 'The page loads over plain http.', 'Install an SSL certificate and redirect all pages to https. Browsers warn visitors about sites without it.' );

		$title    = $text( '//title' );
		$checks[] = self::item( $seo, 'Page title', self::by_length( strlen( $title ), 30, 60 ), '' === $title ? 'There is no page title.' : sprintf( '"%s" (%d characters).', $title, strlen( $title ) ), 'Write a title of 30 to 60 characters that says what the page offers and where. It is the headline people see in Google.' );

		$desc     = $meta( 'name', 'description' );
		$checks[] = self::item( $seo, 'Meta description', self::by_length( strlen( $desc ), 70, 160 ), '' === $desc ? 'There is no description.' : sprintf( '%d characters.', strlen( $desc ) ), 'Add a description of 70 to 160 characters. Google often shows it under your title, so write it to earn the click.' );

		$h1       = $count( '//h1' );
		$checks[] = self::item( $seo, 'Main heading (H1)', 1 === $h1 ? 'pass' : ( 0 === $h1 ? 'fail' : 'warn' ), sprintf( '%d main heading(s) found.', $h1 ), 'Use exactly one H1 that states the page topic in plain words.' );

		$canonical = $count( "//link[translate(@rel,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='canonical']" ) > 0;
		$checks[]  = self::item( $seo, 'Canonical address', $canonical ? 'pass' : 'warn', $canonical ? 'A canonical address is set.' : 'No canonical address is set.', 'Add a canonical link so Google knows which address is the main one when the same page can be reached in several ways.' );

		$viewport = '' !== $meta( 'name', 'viewport' );
		$checks[] = self::item( $seo, 'Works on phones', $viewport ? 'pass' : 'fail', $viewport ? 'A mobile viewport is set.' : 'No mobile viewport is set.', 'Add a viewport tag. Without it the page looks tiny on phones, and Google ranks mobile-friendly pages higher.' );

		$lang     = '' !== $attr( '//html', 'lang' );
		$checks[] = self::item( $seo, 'Page language', $lang ? 'pass' : 'warn', $lang ? 'The page language is declared.' : 'The page language is not declared.', 'Set the language on the html tag, for example lang="en".' );

		$robots   = strtolower( $meta( 'name', 'robots' ) );
		$hidden   = false !== strpos( $robots, 'noindex' );
		$checks[] = self::item( $seo, 'Open to search engines', $hidden ? 'fail' : 'pass', $hidden ? 'The page tells search engines not to list it.' : 'Search engines may list this page.', 'Remove the noindex setting (in WordPress: Settings, Reading, "Discourage search engines") unless you want the page hidden.' );

		$social   = '' !== $meta( 'property', 'og:title' ) && '' !== $meta( 'property', 'og:image' );
		$checks[] = self::item( $seo, 'Link previews', $social ? 'pass' : 'warn', $social ? 'Title and image are set for shared links.' : 'Shared links will have no proper title or image.', 'Add Open Graph title and image tags so the page looks good when shared on WhatsApp, Facebook and LinkedIn.' );

		$schema   = $count( "//script[@type='application/ld+json']" ) > 0;
		$checks[] = self::item( $seo, 'Structured data', $schema ? 'pass' : 'warn', $schema ? 'Structured data was found.' : 'No structured data was found.', 'Add schema markup (business, product or FAQ) so Google can show richer results.' );

		$images   = $count( '//img' );
		$noalt    = $count( '//img[not(@alt)]' );
		$ratio    = $images ? $noalt / $images : 0;
		$checks[] = self::item( $seo, 'Image descriptions', 0 === $noalt ? 'pass' : ( $ratio <= 0.2 ? 'warn' : 'fail' ), $images ? sprintf( '%d of %d images have no alt text.', $noalt, $images ) : 'The page has no images.', 'Give every meaningful image a short alt description. It helps image search and visitors who use screen readers.' );

		$scripts = $count( '//script[@src]' );
		$content = 'Content';
		foreach ( $xpath->query( '//script|//style|//noscript' ) as $node ) {
			$node->parentNode->removeChild( $node );
		}
		$body     = $text( '//body' );
		$words    = '' === $body ? 0 : str_word_count( $body );
		$checks[] = self::item( $content, 'Amount of text', $words >= 300 ? 'pass' : ( $words >= 150 ? 'warn' : 'fail' ), sprintf( 'About %d words.', $words ), 'Pages with fewer than 300 words rarely rank well. Explain your offer, who it is for and how to get started.' );

		$h2       = $count( '//h2' );
		$checks[] = self::item( $content, 'Sub-headings', $h2 >= 2 ? 'pass' : ( 1 === $h2 ? 'warn' : 'fail' ), sprintf( '%d sub-heading(s) found.', $h2 ), 'Break the text into sections with H2 headings so readers and Google can scan it.' );

		$host     = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$internal = 0;
		foreach ( $xpath->query( '//a[@href]' ) as $link ) {
			$href = trim( $link->getAttribute( 'href' ) );
			$to   = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
			if ( '' !== $href && 0 !== strpos( $href, '#' ) && ! preg_match( '/^(mailto|tel|javascript):/i', $href ) && ( '' === $to || $to === $host ) ) {
				++$internal;
			}
		}
		$checks[] = self::item( $content, 'Links to your other pages', $internal >= 5 ? 'pass' : ( $internal >= 1 ? 'warn' : 'fail' ), sprintf( '%d internal link(s) found.', $internal ), 'Link to your related pages and services from the text. It helps visitors move on and spreads ranking strength.' );

		$speed = 'Speed';
		if ( $ms > 0 ) {
			$checks[] = self::item( $speed, 'Server response time', $ms < 800 ? 'pass' : ( $ms < 1800 ? 'warn' : 'fail' ), sprintf( '%d ms until the page started arriving.', $ms ), 'Slow servers cost visitors. Try page caching, a lighter theme, or better hosting.' );
		}
		if ( $bytes > 0 ) {
			$kb       = (int) round( $bytes / 1024 );
			$checks[] = self::item( $speed, 'Page code size', $bytes < 200000 ? 'pass' : ( $bytes < 500000 ? 'warn' : 'fail' ), sprintf( '%d KB of page code.', $kb ), 'Very large pages load slowly on phones. Remove unused plugins and page-builder blocks.' );
		}
		$checks[] = self::item( $speed, 'Script files', $scripts <= 15 ? 'pass' : ( $scripts <= 30 ? 'warn' : 'fail' ), sprintf( '%d script files load on the page.', $scripts ), 'Each script slows the page. Remove plugins you do not use and combine files where possible.' );

		return $checks;
	}

	public static function score( array $checks ) {
		if ( ! $checks ) {
			return 0;
		}
		$points = 0;
		foreach ( $checks as $check ) {
			$points += 'pass' === $check['status'] ? 1 : ( 'warn' === $check['status'] ? 0.5 : 0 );
		}
		return (int) round( 100 * $points / count( $checks ) );
	}

	/** Problems first, worst first. */
	public static function problems( array $checks ) {
		$order = array( 'fail' => 0, 'warn' => 1, 'pass' => 2 );
		usort( $checks, function ( $a, $b ) use ( $order ) {
			return $order[ $a['status'] ] - $order[ $b['status'] ];
		} );
		return array_values( array_filter( $checks, function ( $c ) {
			return 'pass' !== $c['status'];
		} ) );
	}

	/** A plain address from whatever the visitor typed, or '' if it cannot be used. */
	public static function clean_url( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input || strlen( $input ) > 300 || preg_match( '/\s/', $input ) ) {
			return '';
		}
		if ( ! preg_match( '#^https?://#i', $input ) ) {
			$input = 'https://' . $input;
		}
		$parts = wp_parse_url( $input );
		if ( empty( $parts['host'] ) || false === strpos( $parts['host'], '.' ) || ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return '';
		}
		$url = esc_url_raw( $input );
		return $url && wp_http_validate_url( $url ) && self::host_allowed( $url ) ? $url : '';
	}

	/** True for an address on the public internet, not a private, local or reserved one. */
	public static function public_ip( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		// Shared address space used inside provider networks (100.64.0.0/10).
		$parts = explode( '.', $ip );
		return ! ( 4 === count( $parts ) && 100 === (int) $parts[0] && (int) $parts[1] >= 64 && (int) $parts[1] <= 127 );
	}

	/**
	 * Checked here as well as by WordPress, because any plugin or host can switch
	 * WordPress's own block off. This site's own address is always allowed.
	 */
	private static function host_allowed( $url ) {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url() );
		$port  = isset( $parts['port'] ) ? $parts['port'] : 0;
		if ( 0 === strcasecmp( $parts['host'], $home['host'] ) && ( isset( $home['port'] ) ? $home['port'] : 0 ) === $port ) {
			return true;
		}
		$host = rtrim( $parts['host'], '.' );
		$ip   = filter_var( $host, FILTER_VALIDATE_IP ) ? $host : gethostbyname( $host );
		return self::public_ip( $ip );
	}

	/** @return array|WP_Error Checks plus the final address. */
	public static function run( $url ) {
		$started  = microtime( true );
		// Redirects are followed one at a time, so each new address is checked too.
		$target = $url;
		for ( $hop = 0; $hop <= 3; $hop++ ) {
			$response = wp_safe_remote_get( $target, array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'user-agent'          => 'SkymoonAIHub-Audit/' . SKYAIH_VERSION . '; ' . home_url(),
				'headers'             => array( 'Accept' => 'text/html' ),
			) );
			$location = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'location' );
			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( '' === $location || $status < 300 || $status > 399 ) {
				break;
			}
			$target = self::clean_url( WP_Http::make_absolute_url( $location, $target ) );
			if ( '' === $target ) {
				$response = new WP_Error( 'skyaih_audit_redirect', 'Blocked redirect.' );
				break;
			}
		}
		$ms = (int) round( ( microtime( true ) - $started ) * 1000 );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'skyaih_audit_fetch', __( 'We could not open that address. Please check it and try again.', 'skymoon-ai-hub' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( $code < 200 || $code > 299 || false === stripos( $type, 'html' ) ) {
			return new WP_Error( 'skyaih_audit_fetch', __( 'That address did not return a web page we can check.', 'skymoon-ai-hub' ) );
		}
		$html   = wp_remote_retrieve_body( $response );
		$checks = self::analyse( $html, $target, $ms, strlen( $html ) );
		if ( null === $checks ) {
			return new WP_Error( 'skyaih_audit_fetch', __( 'We could not read that page.', 'skymoon-ai-hub' ) );
		}
		return array( 'url' => $url, 'checks' => $checks );
	}

	/**
	 * Google's PageSpeed service, mobile test, using the owner's own free key. Slow and
	 * rate limited, so any trouble just means the speed score is left out.
	 *
	 * @return array|null Score out of 100 and the main timings.
	 */
	public static function pagespeed( $url ) {
		$key = (string) get_option( 'skyaih_psi_key', '' );
		if ( '' === $key ) {
			return null;
		}
		$response = wp_safe_remote_get( add_query_arg( array( 'url' => $url, 'strategy' => 'mobile', 'category' => 'performance' ), 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' ), array( 'timeout' => 30, 'headers' => array( 'x-goog-api-key' => $key ) ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data  = json_decode( wp_remote_retrieve_body( $response ), true );
		$audit = isset( $data['lighthouseResult']['audits'] ) ? $data['lighthouseResult']['audits'] : array();
		if ( ! isset( $data['lighthouseResult']['categories']['performance']['score'] ) ) {
			return null;
		}
		$shown = function ( $key ) use ( $audit ) {
			return isset( $audit[ $key ]['displayValue'] ) ? sanitize_text_field( $audit[ $key ]['displayValue'] ) : '';
		};
		return array(
			'score' => (int) round( 100 * (float) $data['lighthouseResult']['categories']['performance']['score'] ),
			'lcp'   => $shown( 'largest-contentful-paint' ),
			'cls'   => $shown( 'cumulative-layout-shift' ),
			'tbt'   => $shown( 'total-blocking-time' ),
		);
	}

	/** The report as plain text, for the enquiry email. */
	public static function as_text( $url, $score, array $checks, $speed ) {
		$lines = array( "Website audit for {$url}", "Score: {$score}/100" );
		if ( $speed ) {
			$lines[] = "Google mobile speed score: {$speed['score']}/100";
		}
		foreach ( $checks as $check ) {
			$lines[] = strtoupper( $check['status'] ) . ' - ' . $check['label'] . ': ' . $check['detail'];
		}
		return implode( "\n", $lines );
	}
}
