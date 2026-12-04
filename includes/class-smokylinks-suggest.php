<?php
/**
 * Finds internal link opportunities in a piece of content.
 *
 * @package SmokyLinks
 */

defined( 'ABSPATH' ) || exit;

class SmokyLinks_Suggest {

	/**
	 * Maximum number of candidate posts that are compared.
	 */
	const MAX_CANDIDATES = 2000;

	/**
	 * Suggest links for the given content.
	 *
	 * @param int    $post_id Post being edited.
	 * @param string $content Current editor content (HTML or block markup).
	 * @return array[] Each item: post_id, title, url, anchor, score, orphan.
	 */
	public static function suggest( $post_id, $content ) {
		global $wpdb;

		$types = SmokyLinks_Index::post_types();
		if ( empty( $types ) ) {
			return array();
		}

		$settings = SmokyLinks_Index::settings();
		$max      = max( 1, min( 50, (int) $settings['max_suggestions'] ) );

		// Links that already exist in the content.
		$already = array();
		foreach ( SmokyLinks_Index::extract_links( $content ) as $link ) {
			$already[ (int) $link['target_id'] ] = true;
		}

		$text = self::plain_text( $content );
		if ( '' === $text ) {
			return array();
		}

		$lang         = self::content_language( (int) $post_id );
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$join         = '';
		$lang_where   = '';
		$args         = array_merge( $types, array( (int) $post_id ) );

		// Only suggest posts in the same language on multilingual sites.
		if ( 'wpml' === $lang['plugin'] ) {
			$join       = " INNER JOIN {$wpdb->prefix}icl_translations icl ON icl.element_id = p.ID AND icl.element_type = CONCAT('post_', p.post_type)";
			$lang_where = ' AND icl.language_code = %s';
			$args[]     = $lang['code'];
		} elseif ( 'polylang' === $lang['plugin'] ) {
			$join       = " INNER JOIN {$wpdb->term_relationships} pll_tr ON pll_tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} pll_tt ON pll_tt.term_taxonomy_id = pll_tr.term_taxonomy_id AND pll_tt.taxonomy = 'language' INNER JOIN {$wpdb->terms} pll_t ON pll_t.term_id = pll_tt.term_id";
			$lang_where = ' AND pll_t.slug = %s';
			$args[]     = $lang['code'];
		}
		$args[] = self::MAX_CANDIDATES;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table. Placeholder lists are generated from the number of values and every value goes through prepare(); ORDER BY comes from a whitelist.
		$candidates = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title FROM {$wpdb->posts} p {$join} WHERE p.post_status = 'publish' AND p.post_type IN ({$placeholders}) AND p.ID <> %d{$lang_where} ORDER BY p.ID DESC LIMIT %d",
				$args
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( empty( $candidates ) ) {
			return array();
		}

		$ids      = array_map( 'intval', wp_list_pluck( $candidates, 'ID' ) );
		$keywords = self::focus_keywords( $ids );
		$inbound  = self::inbound_counts();
		$stop     = self::stopwords( $lang['locale'] );

		$results = array();

		foreach ( $candidates as $candidate ) {
			$target_id = (int) $candidate->ID;
			if ( isset( $already[ $target_id ] ) ) {
				continue;
			}

			$phrases = self::phrases( $candidate->post_title, isset( $keywords[ $target_id ] ) ? $keywords[ $target_id ] : array(), $stop );

			$best = null;
			foreach ( $phrases as $phrase ) {
				$match = self::find_phrase( $text, $phrase['text'] );
				if ( null === $match ) {
					continue;
				}
				$score = $phrase['score'];
				if ( null === $best || $score > $best['score'] ) {
					$best = array(
						'anchor' => $match,
						'score'  => $score,
					);
				}
			}

			if ( null === $best ) {
				continue;
			}

			$orphan = empty( $inbound[ $target_id ] );
			if ( $orphan ) {
				$best['score'] += 5;
			}

			$results[] = array(
				'post_id' => $target_id,
				'title'   => html_entity_decode( get_the_title( $target_id ), ENT_QUOTES, 'UTF-8' ),
				'url'     => get_permalink( $target_id ),
				'anchor'  => $best['anchor'],
				'score'   => $best['score'],
				'orphan'  => $orphan,
			);
		}

		usort(
			$results,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		// One suggestion per anchor text.
		$used   = array();
		$output = array();
		foreach ( $results as $item ) {
			$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item['anchor'] ) : strtolower( $item['anchor'] );
			if ( isset( $used[ $key ] ) ) {
				continue;
			}
			$used[ $key ] = true;
			$output[]     = $item;
			if ( count( $output ) >= $max ) {
				break;
			}
		}

		return $output;
	}

	/**
	 * Strip markup and existing links, collapse whitespace.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	private static function plain_text( $content ) {
		$content = (string) $content;
		$content = preg_replace( '/<!--.*?-->/s', ' ', $content );
		$content = preg_replace( '/<a\b[^>]*>.*?<\/a>/is', ' ', $content );
		$content = preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $content );
		$content = wp_strip_all_tags( $content );
		$content = html_entity_decode( $content, ENT_QUOTES, 'UTF-8' );
		$content = preg_replace( '/\s+/u', ' ', $content );
		return trim( (string) $content );
	}

	/**
	 * Focus keywords from Rank Math and Yoast, keyed by post ID.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array
	 */
	private static function focus_keywords( array $ids ) {
		global $wpdb;

		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table. Placeholder lists are generated from the number of values and every value goes through prepare(); ORDER BY comes from a whitelist.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('rank_math_focus_keyword', '_yoast_wpseo_focuskw') AND post_id IN ({$placeholders})",
				$ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$map = array();
		foreach ( (array) $rows as $row ) {
			foreach ( explode( ',', (string) $row->meta_value ) as $keyword ) {
				$keyword = trim( $keyword );
				if ( '' !== $keyword ) {
					$map[ (int) $row->post_id ][] = $keyword;
				}
			}
		}

		return $map;
	}

	/**
	 * Number of internal links pointing at each post.
	 *
	 * @return array target_id => count
	 */
	private static function inbound_counts() {
		global $wpdb;
		$table = esc_sql( SmokyLinks_Index::table() );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table. Placeholder lists are generated from the number of values and every value goes through prepare(); ORDER BY comes from a whitelist.
		$rows = $wpdb->get_results( "SELECT target_id, COUNT(*) AS total FROM {$table} GROUP BY target_id" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row->target_id ] = (int) $row->total;
		}
		return $map;
	}

	/**
	 * Language of the content being edited, with the multilingual plugin that reports it.
	 *
	 * @param int $post_id Post ID.
	 * @return array code, locale, plugin
	 */
	private static function content_language( $post_id ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$slug   = pll_get_post_language( $post_id, 'slug' );
			$locale = pll_get_post_language( $post_id, 'locale' );
			if ( ! $slug && function_exists( 'pll_current_language' ) ) {
				$slug   = pll_current_language( 'slug' );
				$locale = pll_current_language( 'locale' );
			}
			if ( $slug ) {
				return array(
					'code'   => (string) $slug,
					'locale' => $locale ? (string) $locale : (string) $slug,
					'plugin' => 'polylang',
				);
			}
		}

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook defined by WPML.
			$details = apply_filters( 'wpml_post_language_details', null, $post_id );
			$code    = is_array( $details ) && ! empty( $details['language_code'] ) ? $details['language_code'] : '';
			if ( '' === $code ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook defined by WPML.
				$code = apply_filters( 'wpml_current_language', null );
			}
			if ( $code && 'all' !== $code ) {
				return array(
					'code'   => (string) $code,
					'locale' => is_array( $details ) && ! empty( $details['locale'] ) ? (string) $details['locale'] : (string) $code,
					'plugin' => 'wpml',
				);
			}
		}

		return array(
			'code'   => '',
			'locale' => get_locale(),
			'plugin' => '',
		);
	}

	/**
	 * Words ignored at the start and end of a title phrase.
	 *
	 * @param string $locale Locale or language code of the content.
	 * @return array word => true
	 */
	private static function stopwords( $locale = '' ) {
		$lists = array(
			'en' => array( 'a', 'an', 'and', 'are', 'as', 'at', 'be', 'by', 'for', 'from', 'how', 'in', 'is', 'it', 'of', 'on', 'or', 'our', 'that', 'the', 'this', 'to', 'vs', 'was', 'what', 'when', 'where', 'which', 'who', 'why', 'with', 'you', 'your' ),
			'es' => array( 'a', 'al', 'con', 'de', 'del', 'el', 'en', 'es', 'la', 'las', 'lo', 'los', 'para', 'por', 'que', 'se', 'su', 'un', 'una', 'y', 'o', 'como', 'cómo', 'qué' ),
			'pt' => array( 'a', 'as', 'com', 'da', 'das', 'de', 'do', 'dos', 'e', 'em', 'na', 'nas', 'no', 'nos', 'o', 'os', 'ou', 'para', 'por', 'que', 'um', 'uma', 'como' ),
			'fr' => array( 'à', 'au', 'aux', 'avec', 'ce', 'ces', 'dans', 'de', 'des', 'du', 'en', 'et', 'la', 'le', 'les', 'ou', 'par', 'pour', 'que', 'qui', 'sur', 'un', 'une', 'comment' ),
			'de' => array( 'aber', 'als', 'am', 'an', 'auf', 'aus', 'bei', 'das', 'dem', 'den', 'der', 'des', 'die', 'ein', 'eine', 'einen', 'für', 'im', 'in', 'ist', 'mit', 'oder', 'und', 'von', 'vom', 'zu', 'zum', 'zur', 'wie' ),
			'it' => array( 'a', 'al', 'con', 'da', 'dei', 'del', 'della', 'di', 'e', 'il', 'in', 'la', 'le', 'lo', 'per', 'un', 'una', 'come', 'che' ),
			'nl' => array( 'aan', 'bij', 'de', 'dat', 'die', 'een', 'en', 'het', 'in', 'is', 'met', 'naar', 'of', 'om', 'op', 'te', 'van', 'voor', 'hoe' ),
			'tr' => array( 've', 'ile', 'için', 'bir', 'bu', 'şu', 'da', 'de', 'mi', 'mı', 'nasıl', 'ne', 'veya', 'ya' ),
		);

		$lang = strtolower( substr( '' !== $locale ? $locale : get_locale(), 0, 2 ) );
		$base = isset( $lists[ $lang ] ) ? $lists[ $lang ] : $lists['en'];

		$words = apply_filters( 'smokylinks_stopwords', $base );
		return array_fill_keys( array_map( 'mb_strtolower', (array) $words ), true );
	}

	/**
	 * Candidate anchor phrases for one target post.
	 *
	 * @param string   $title    Post title.
	 * @param string[] $keywords Focus keywords.
	 * @param array    $stop     Stopwords.
	 * @return array[] Each item: text, score.
	 */
	private static function phrases( $title, array $keywords, array $stop ) {
		$phrases = array();
		$title   = trim( html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ) );

		foreach ( $keywords as $keyword ) {
			$count = self::word_count( $keyword );
			if ( $count >= 1 && mb_strlen( $keyword ) >= 4 ) {
				$phrases[ mb_strtolower( $keyword ) ] = array(
					'text'  => $keyword,
					'score' => $count * 10 + 40,
				);
			}
		}

		if ( '' === $title ) {
			return array_values( $phrases );
		}

		$words = preg_split( '/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
		$total = count( $words );

		if ( 1 === $total ) {
			if ( mb_strlen( $title ) >= 4 ) {
				$phrases[ mb_strtolower( $title ) ] = array(
					'text'  => $title,
					'score' => 20,
				);
			}
			return array_values( $phrases );
		}

		// Full title.
		$phrases[ mb_strtolower( $title ) ] = array(
			'text'  => $title,
			'score' => $total * 10 + 30,
		);

		// Shorter runs of the title, at least two words.
		for ( $len = min( $total - 1, 5 ); $len >= 2; $len-- ) {
			for ( $start = 0; $start + $len <= $total; $start++ ) {
				$slice = array_slice( $words, $start, $len );
				$first = mb_strtolower( trim( $slice[0], " \t\n\r\0\x0B.,:;!?\"'()[]" ) );
				$last  = mb_strtolower( trim( $slice[ $len - 1 ], " \t\n\r\0\x0B.,:;!?\"'()[]" ) );
				if ( isset( $stop[ $first ] ) || isset( $stop[ $last ] ) ) {
					continue;
				}
				$text = trim( implode( ' ', $slice ), " \t\n\r\0\x0B.,:;!?\"'()[]-–—" );
				$key  = mb_strtolower( $text );
				if ( '' === $text || isset( $phrases[ $key ] ) ) {
					continue;
				}
				$phrases[ $key ] = array(
					'text'  => $text,
					'score' => $len * 10,
				);
			}
		}

		return array_values( $phrases );
	}

	/**
	 * Number of words in a string.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function word_count( $text ) {
		return count( preg_split( '/\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY ) );
	}

	/**
	 * Look for a whole-word phrase and return it as written in the text.
	 *
	 * @param string $text   Plain text.
	 * @param string $phrase Phrase to find.
	 * @return string|null
	 */
	private static function find_phrase( $text, $phrase ) {
		if ( false === mb_stripos( $text, $phrase ) ) {
			return null;
		}

		$pattern = '/(?<![\p{L}\p{N}])' . str_replace( ' ', '\s+', preg_quote( $phrase, '/' ) ) . '(?![\p{L}\p{N}])/iu';
		if ( preg_match( $pattern, $text, $match ) ) {
			return $match[0];
		}
		return null;
	}
}
