<?php
/**
 * Link index: stores every internal link found in published content.
 *
 * @package SmokyLinks
 */

defined( 'ABSPATH' ) || exit;

class SmokyLinks_Index {

	const DB_VERSION = '1';

	/**
	 * Hook the indexer.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'delete_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'on_elementor_save' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'smokylinks_links';
	}

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		self::create_table();
		if ( false === get_option( 'smokylinks_indexed' ) ) {
			add_option( 'smokylinks_indexed', '0', '', false );
		}
	}

	/**
	 * Create the table when the stored schema version is old or missing.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'smokylinks_db_version' ) !== self::DB_VERSION ) {
			self::create_table();
		}
	}

	/**
	 * Create or update the links table.
	 */
	private static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_id bigint(20) unsigned NOT NULL,
			target_id bigint(20) unsigned NOT NULL,
			anchor varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY source_id (source_id),
			KEY target_id (target_id)
			) {$charset};"
		);

		update_option( 'smokylinks_db_version', self::DB_VERSION, false );
	}

	/**
	 * Plugin settings with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored = get_option( 'smokylinks_settings', array() );
		return wp_parse_args(
			is_array( $stored ) ? $stored : array(),
			array(
				'post_types'      => array( 'post', 'page' ),
				'max_suggestions' => 15,
			)
		);
	}

	/**
	 * Post types the plugin works with.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$settings = self::settings();
		$types    = is_array( $settings['post_types'] ) ? $settings['post_types'] : array();
		return array_values( array_filter( $types, 'post_type_exists' ) );
	}

	/**
	 * Re-index a post after it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, self::post_types(), true ) ) {
			self::remove_source( $post_id );
			return;
		}
		self::index_post( $post_id, $post->post_content );
	}

	/**
	 * Index again after Elementor has saved its own data.
	 *
	 * @param object $document Elementor document.
	 */
	public static function on_elementor_save( $document ) {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) ) {
			return;
		}
		$post = get_post( (int) $document->get_main_id() );
		if ( $post && 'publish' === $post->post_status && in_array( $post->post_type, self::post_types(), true ) ) {
			self::index_post( (int) $post->ID, $post->post_content );
		}
	}

	/**
	 * Text of Elementor widgets that contain links, for pages built with Elementor.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function builder_content( $post_id ) {
		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return '';
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return '';
		}

		$html = '';
		array_walk_recursive(
			$data,
			static function ( $value ) use ( &$html ) {
				if ( is_string( $value ) && false !== stripos( $value, '<a ' ) ) {
					$html .= ' ' . $value;
				}
			}
		);
		return $html;
	}

	/**
	 * Remove rows for a deleted post, both as source and as target.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete_post( $post_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'source_id' => (int) $post_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'target_id' => (int) $post_id ), array( '%d' ) );
	}

	/**
	 * Delete all links that start from a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remove_source( $post_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), array( 'source_id' => (int) $post_id ), array( '%d' ) );
	}

	/**
	 * Store the internal links of one post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $content Post content.
	 */
	public static function index_post( $post_id, $content ) {
		global $wpdb;

		self::remove_source( $post_id );

		$content .= self::builder_content( (int) $post_id );

		foreach ( self::extract_links( $content ) as $link ) {
			if ( (int) $link['target_id'] === (int) $post_id ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				self::table(),
				array(
					'source_id' => (int) $post_id,
					'target_id' => (int) $link['target_id'],
					'anchor'    => $link['anchor'],
				),
				array( '%d', '%d', '%s' )
			);
		}
	}

	/**
	 * Find internal links in HTML.
	 *
	 * @param string $content HTML.
	 * @return array[] Each item has target_id and anchor.
	 */
	public static function extract_links( $content ) {
		$links = array();

		if ( ! preg_match_all( '/<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', (string) $content, $matches, PREG_SET_ORDER ) ) {
			return $links;
		}

		foreach ( $matches as $match ) {
			$target_id = self::resolve_url( $match[2] );
			if ( ! $target_id ) {
				continue;
			}
			$anchor = trim( wp_strip_all_tags( $match[3] ) );
			$links[] = array(
				'target_id' => $target_id,
				'anchor'    => function_exists( 'mb_substr' ) ? mb_substr( $anchor, 0, 255 ) : substr( $anchor, 0, 255 ),
			);
		}

		return $links;
	}

	/**
	 * Turn a URL from a link into a post ID on this site, or 0.
	 *
	 * @param string $href Link URL.
	 * @return int
	 */
	private static function resolve_url( $href ) {
		static $cache = array();

		$href = trim( html_entity_decode( $href ) );
		if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript|sms):/i', $href ) ) {
			return 0;
		}

		$href = strtok( $href, '#' );
		if ( isset( $cache[ $href ] ) ) {
			return $cache[ $href ];
		}

		$parts = wp_parse_url( $href );
		$home  = wp_parse_url( home_url() );
		if ( false === $parts || empty( $home['host'] ) ) {
			return 0;
		}

		if ( ! empty( $parts['host'] ) ) {
			$link_host = strtolower( preg_replace( '/^www\./', '', $parts['host'] ) );
			$home_host = strtolower( preg_replace( '/^www\./', '', $home['host'] ) );
			if ( $link_host !== $home_host ) {
				return 0;
			}
			$url = $href;
		} else {
			$url = home_url( '/' . ltrim( $href, '/' ) );
		}

		$cache[ $href ] = (int) url_to_postid( $url );
		return $cache[ $href ];
	}

	/**
	 * Rebuild the index in batches.
	 *
	 * @param int $offset Batch start.
	 * @param int $limit  Batch size.
	 * @return array {processed, next, total, done}
	 */
	public static function reindex_batch( $offset, $limit = 20 ) {
		global $wpdb;

		$types = self::post_types();
		if ( empty( $types ) ) {
			update_option( 'smokylinks_indexed', '1', false );
			return array(
				'processed' => 0,
				'next'      => 0,
				'total'     => 0,
				'done'      => true,
			);
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table. Placeholder lists are generated from the number of values and every value goes through prepare(); ORDER BY comes from a whitelist.
		if ( 0 === (int) $offset ) {
			$table = esc_sql( self::table() );
			$wpdb->query( "TRUNCATE TABLE {$table}" );
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders})", $types ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders}) ORDER BY ID ASC LIMIT %d OFFSET %d",
				array_merge( $types, array( (int) $limit, (int) $offset ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		foreach ( (array) $rows as $row ) {
			self::index_post( (int) $row->ID, $row->post_content );
		}

		$next = (int) $offset + count( (array) $rows );
		$done = $next >= $total || empty( $rows );

		if ( $done ) {
			update_option( 'smokylinks_indexed', '1', false );
		}

		return array(
			'processed' => count( (array) $rows ),
			'next'      => $next,
			'total'     => $total,
			'done'      => $done,
		);
	}
}
