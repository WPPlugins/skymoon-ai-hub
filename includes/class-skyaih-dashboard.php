<?php
defined( 'ABSPATH' ) || exit;

/** The overview screen and the conversations screen. */
class SKYAIH_Dashboard {

	private static function new_leads() {
		$query = new WP_Query( array(
			'post_type'      => SKYAIH_Leads::TYPE,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => SKYAIH_Leads::status_query( 'new' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		) );
		return (int) $query->found_posts;
	}

	private static function tile( $label, $value, $note, $icon ) {
		echo '<div class="skyaih-tile"><i class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></i><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong><small>' . esc_html( $note ) . '</small></div>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = SKYAIH_Settings::get();
		$stats = get_option( 'skyaih_stats', array() );
		$total = 0;
		$none  = 0;
		$days  = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$date  = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$day   = isset( $stats[ $date ] ) ? $stats[ $date ] : array();
			$count = (int) array_sum( $day );
			$total += $count;
			$none  += isset( $day['none'] ) ? (int) $day['none'] : 0;
			if ( $i < 14 ) {
				$days[ $date ] = $count;
			}
		}
		$leads = wp_count_posts( SKYAIH_Leads::TYPE );

		SKYAIH_Admin::open( 'skymoon-ai-hub', __( 'Dashboard', 'skymoon-ai-hub' ), __( 'The last 30 days at a glance.', 'skymoon-ai-hub' ) );

		if ( ! $s['support_enabled'] ) {
			SKYAIH_Admin::card( __( 'Your chat is not live yet', 'skymoon-ai-hub' ), __( 'Three short steps will put it on your website.', 'skymoon-ai-hub' ) );
			echo '<div class="skyaih-actions"><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=skyaih-setup' ) ) . '">' . esc_html__( 'Start setup', 'skymoon-ai-hub' ) . '</a></div>';
			SKYAIH_Admin::end_card();
		}

		echo '<div class="skyaih-tiles">';
		self::tile( __( 'Questions asked', 'skymoon-ai-hub' ), number_format_i18n( $total ), __( 'Last 30 days', 'skymoon-ai-hub' ), 'format-chat' );
		/* translators: %s: number of questions. */
		self::tile( __( 'Answered', 'skymoon-ai-hub' ), $total ? round( 100 * ( $total - $none ) / $total ) . '%' : '–', sprintf( __( '%s without an answer', 'skymoon-ai-hub' ), number_format_i18n( $none ) ), 'yes-alt' );
		/* translators: %s: number of enquiries. */
		self::tile( __( 'New leads', 'skymoon-ai-hub' ), number_format_i18n( self::new_leads() ), sprintf( __( '%s in total', 'skymoon-ai-hub' ), number_format_i18n( isset( $leads->private ) ? $leads->private : 0 ) ), 'groups' );
		self::tile( __( 'AI answers today', 'skymoon-ai-hub' ), SKYAIH_AI::enabled() ? number_format_i18n( SKYAIH_AI::used_today() ) : '–', SKYAIH_AI::enabled() ? __( 'AI is on', 'skymoon-ai-hub' ) : __( 'AI is off', 'skymoon-ai-hub' ), 'superhero-alt' );
		echo '</div>';

		SKYAIH_Admin::card( __( 'Questions per day', 'skymoon-ai-hub' ) );
		$max = max( 1, max( $days ) );
		echo '<div class="skyaih-chart">';
		foreach ( $days as $date => $count ) {
			$label = wp_date( 'j M', strtotime( $date . ' 12:00:00' ) );
			echo '<div title="' . esc_attr( $label . ': ' . $count ) . '"><b>' . ( $count ? (int) $count : '' ) . '</b><i style="height:' . (int) round( 100 * $count / $max ) . '%"></i><span>' . esc_html( $label ) . '</span></div>';
		}
		echo '</div>';
		SKYAIH_Admin::end_card();

		echo '<div class="skyaih-columns">';
		SKYAIH_Admin::card( __( 'Waiting for an answer', 'skymoon-ai-hub' ) );
		$open = $s['history_enabled'] ? SKYAIH_History::unanswered( 5 ) : array();
		if ( ! $s['history_enabled'] ) {
			echo '<p class="skyaih-muted">' . esc_html__( 'Turn on conversation history to see which questions your website could not answer.', 'skymoon-ai-hub' ) . '</p><p><a href="' . esc_url( admin_url( 'admin.php?page=skyaih-general' ) ) . '">' . esc_html__( 'Open General settings', 'skymoon-ai-hub' ) . '</a></p>';
		} elseif ( ! $open ) {
			echo '<p class="skyaih-muted">' . esc_html__( 'Nothing is waiting.', 'skymoon-ai-hub' ) . '</p>';
		} else {
			echo '<ul class="skyaih-list">';
			foreach ( $open as $row ) {
				echo '<li><span>' . esc_html( $row->question ) . '</span><a href="' . esc_url( self::faq_url( $row->question ) ) . '">' . esc_html__( 'Add as FAQ', 'skymoon-ai-hub' ) . '</a></li>';
			}
			echo '</ul>';
		}
		SKYAIH_Admin::end_card();

		SKYAIH_Admin::card( __( 'Latest leads', 'skymoon-ai-hub' ) );
		$recent = get_posts( array( 'post_type' => SKYAIH_Leads::TYPE, 'post_status' => 'any', 'numberposts' => 5 ) );
		if ( ! $recent ) {
			echo '<p class="skyaih-muted">' . esc_html__( 'No leads yet.', 'skymoon-ai-hub' ) . '</p>';
		} else {
			echo '<ul class="skyaih-list">';
			foreach ( $recent as $lead ) {
				echo '<li><a href="' . esc_url( get_edit_post_link( $lead->ID ) ) . '">' . esc_html( $lead->post_title ) . '</a><span class="skyaih-muted">' . esc_html( SKYAIH_Leads::status_label( $lead->ID ) . ' · ' . get_the_date( '', $lead ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		SKYAIH_Admin::end_card();
		echo '</div>';
		SKYAIH_Admin::close();
	}

	private static function faq_url( $question ) {
		return admin_url( 'post-new.php?post_type=skyaih_faq&post_title=' . rawurlencode( $question ) );
	}

	private static function when( $gmt ) {
		return get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}

	public static function render_history() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = SKYAIH_Settings::get();
		SKYAIH_History::purge();
		// phpcs:ignore WordPress.Security.NonceVerification -- paging changes nothing.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per   = 30;
		$total = SKYAIH_History::count();

		SKYAIH_Admin::open( 'skyaih-history', __( 'Conversations', 'skymoon-ai-hub' ), __( 'What visitors asked, and what the chat could not answer.', 'skymoon-ai-hub' ) );

		if ( ! $s['history_enabled'] ) {
			SKYAIH_Admin::card( __( 'Conversation history is off', 'skymoon-ai-hub' ), __( 'Questions are not saved. You can turn this on under General.', 'skymoon-ai-hub' ) );
			echo '<div class="skyaih-actions"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=skyaih-general' ) ) . '">' . esc_html__( 'Open General settings', 'skymoon-ai-hub' ) . '</a></div>';
			SKYAIH_Admin::end_card();
			if ( ! $total ) {
				SKYAIH_Admin::close();
				return;
			}
		}

		SKYAIH_Admin::card( __( 'Unanswered questions', 'skymoon-ai-hub' ), __( 'Add a FAQ and the chat will answer it next time. Keep the question as the FAQ title to clear it from this list.', 'skymoon-ai-hub' ) );
		$open = SKYAIH_History::unanswered();
		if ( ! $open ) {
			echo '<p class="skyaih-muted">' . esc_html__( 'Nothing is waiting.', 'skymoon-ai-hub' ) . '</p>';
		}
		foreach ( $open as $row ) {
			/* translators: %d: number of times asked. */
			$times = sprintf( _n( 'Asked %d time', 'Asked %d times', (int) $row->times, 'skymoon-ai-hub' ), (int) $row->times );
			echo '<div class="skyaih-question"><div><strong>' . esc_html( $row->question ) . '</strong><span class="skyaih-muted">' . esc_html( $times . ' · ' . self::when( $row->last ) ) . '</span></div>';
			echo '<a class="button button-primary" href="' . esc_url( self::faq_url( $row->question ) ) . '">' . esc_html__( 'Add as FAQ', 'skymoon-ai-hub' ) . '</a>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="skyaih_dismiss"><input type="hidden" name="norm" value="' . esc_attr( $row->norm ) . '">';
			wp_nonce_field( 'skyaih_dismiss' );
			echo '<button type="submit" class="button">' . esc_html__( 'Dismiss', 'skymoon-ai-hub' ) . '</button></form></div>';
		}
		SKYAIH_Admin::end_card();

		/* translators: %d: number of days. */
		SKYAIH_Admin::card( __( 'All questions', 'skymoon-ai-hub' ), sprintf( __( 'Deleted automatically after %d days. Email addresses and phone numbers are hidden.', 'skymoon-ai-hub' ), (int) $s['history_days'] ) );
		$types = array( 'faq' => __( 'FAQ', 'skymoon-ai-hub' ), 'search' => __( 'Search', 'skymoon-ai-hub' ), 'ai' => __( 'AI', 'skymoon-ai-hub' ), 'none' => __( 'No answer', 'skymoon-ai-hub' ) );
		$rows  = SKYAIH_History::latest( $per, ( $paged - 1 ) * $per );
		if ( ! $rows ) {
			echo '<p class="skyaih-muted">' . esc_html__( 'No questions saved yet.', 'skymoon-ai-hub' ) . '</p>';
		}
		foreach ( $rows as $row ) {
			echo '<details class="skyaih-entry"><summary><span class="skyaih-tag is-' . esc_attr( $row->type ) . '">' . esc_html( isset( $types[ $row->type ] ) ? $types[ $row->type ] : $row->type ) . '</span><strong>' . esc_html( $row->question ) . '</strong><span class="skyaih-muted">' . esc_html( self::when( $row->created ) ) . '</span></summary>';
			echo '<p>' . nl2br( esc_html( $row->answer ) ) . '</p><p class="skyaih-muted">';
			if ( $row->session ) {
				/* translators: %s: short visitor code. */
				echo esc_html( sprintf( __( 'Conversation %s', 'skymoon-ai-hub' ), substr( $row->session, 0, 6 ) ) ) . ' · ';
			}
			echo esc_html( $row->page ) . '</p></details>';
		}
		if ( $total > $per ) {
			echo '<div class="skyaih-actions">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => (int) ceil( $total / $per ) ) ) ) . '</div>';
		}
		SKYAIH_Admin::end_card();

		if ( $total ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(this.dataset.ask)" data-ask="' . esc_attr__( 'Delete all saved conversations? This cannot be undone.', 'skymoon-ai-hub' ) . '"><input type="hidden" name="action" value="skyaih_clear">';
			wp_nonce_field( 'skyaih_clear' );
			echo '<button type="submit" class="button">' . esc_html__( 'Delete all conversations', 'skymoon-ai-hub' ) . '</button></form>';
		}
		SKYAIH_Admin::close();
	}
}
