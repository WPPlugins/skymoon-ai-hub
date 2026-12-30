<?php
defined( 'ABSPATH' ) || exit;

class SKYAIH_Search {

	/** @return array{type:string,answer:string,sources:array} */
	public static function answer( $question ) {
		$settings = SKYAIH_Settings::get();
		$keywords = SKYAIH_Text::keywords( $question );

		$faqs = self::rank( $keywords, array( 'skyaih_faq' ) );
		// A FAQ counts as an answer only when its question itself matches.
		if ( $faqs && '' !== $faqs[0]['body'] && SKYAIH_Text::score( $keywords, $faqs[0]['title'], '' ) > 0 ) {
			return array( 'type' => 'faq', 'answer' => $faqs[0]['body'], 'sources' => array() );
		}

		$pages = array_slice( self::rank( $keywords, $settings['post_types'] ), 0, 3 );
		// The owner's notes can answer questions that no page covers, but only through AI.
		$notes = SKYAIH_AI::enabled() ? trim( $settings['ai_notes'] ) : '';
		if ( ! $pages && '' === $notes ) {
			return array( 'type' => 'none', 'answer' => $settings['no_answer'], 'sources' => array() );
		}

		$sources = array();
		foreach ( $pages as $page ) {
			$sources[] = array( 'title' => $page['title'], 'url' => get_permalink( $page['id'] ) );
		}
		if ( SKYAIH_AI::enabled() ) {
			$documents = array();
			foreach ( array_merge( array_slice( $faqs, 0, 1 ), $pages ) as $item ) {
				$documents[] = array(
					'title' => str_replace( '"', "'", $item['title'] ),
					'body'  => SKYAIH_Text::excerpt( $keywords, $item['body'], 1500 ),
				);
			}
			if ( '' !== $notes ) {
				$documents[] = array( 'title' => 'About the business', 'body' => $notes );
			}
			$ai = SKYAIH_AI::answer( $question, $documents );
			if ( '' === $ai ) {
				return array( 'type' => 'none', 'answer' => $settings['no_answer'], 'sources' => array() );
			}
			if ( null !== $ai ) {
				return array( 'type' => 'ai', 'answer' => $ai, 'sources' => $sources );
			}
		}

		if ( ! $pages ) {
			return array( 'type' => 'none', 'answer' => $settings['no_answer'], 'sources' => array() );
		}

		return array(
			'type'    => 'search',
			'answer'  => SKYAIH_Text::excerpt( $keywords, $pages[0]['body'] ),
			'sources' => $sources,
		);
	}

	private static function rank( array $keywords, array $types ) {
		global $wpdb;
		if ( ! $keywords || ! $types ) {
			return array();
		}

		$likes = array();
		$args  = array_values( $types );
		foreach ( $keywords as $word ) {
			// "ies" plurals are stored stemmed, so search without the final "y".
			$like    = '%' . $wpdb->esc_like( strlen( $word ) > 3 ? rtrim( $word, 'y' ) : $word ) . '%';
			$likes[] = '(post_title LIKE %s OR post_content LIKE %s)';
			$args[]  = $like;
			$args[]  = $like;
		}
		$type_marks = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$title_like = '%' . $wpdb->esc_like( $keywords[0] ) . '%';
		$args[]     = $title_like;

		// The interpolated parts are fixed SQL fragments and %s marks; every visitor value is passed to prepare().
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($type_marks) AND (" . implode( ' OR ', $likes ) . ') ORDER BY (post_title LIKE %s) DESC, post_modified DESC LIMIT 80', $args ) );

		$results = array();
		foreach ( (array) $posts as $post ) {
			if ( 'skyaih_faq' !== $types[0] && ! SKYAIH_Privacy::allowed( $post->ID ) ) {
				continue;
			}
			$body  = trim( html_entity_decode( wp_strip_all_tags( strip_shortcodes( preg_replace( '#</(p|h[1-6]|li|div)>#i', ' ', $post->post_content ) ) ), ENT_QUOTES, 'UTF-8' ) );
			$body  = SKYAIH_Text::strip_shortcode_tags( $body );
			$title = html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES, 'UTF-8' );
			$score = SKYAIH_Text::score( $keywords, $title, $body );
			if ( $score > 0 ) {
				$results[] = array( 'id' => (int) $post->ID, 'title' => $title, 'body' => $body, 'score' => $score );
			}
		}
		usort( $results, function ( $a, $b ) {
			return $b['score'] <=> $a['score'];
		} );
		return $results;
	}
}
