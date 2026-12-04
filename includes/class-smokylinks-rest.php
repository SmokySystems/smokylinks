<?php
/**
 * REST API routes used by the editor panel and the report page.
 *
 * @package SmokyLinks
 */

defined( 'ABSPATH' ) || exit;

class SmokyLinks_REST {

	const NAMESPACE_V1 = 'smokylinks/v1';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/suggest',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'suggest' ),
				'permission_callback' => array( __CLASS__, 'can_suggest' ),
				'args'                => array(
					'post_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'content' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/reindex',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'reindex' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'offset' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Only people who can edit the post may ask for suggestions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_suggest( $request ) {
		$post_id = absint( $request['post_id'] );
		return $post_id && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Return link suggestions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function suggest( $request ) {
		$suggestions = SmokyLinks_Suggest::suggest( absint( $request['post_id'] ), (string) $request['content'] );
		return rest_ensure_response( array( 'suggestions' => $suggestions ) );
	}

	/**
	 * Re-index one batch of posts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function reindex( $request ) {
		return rest_ensure_response( SmokyLinks_Index::reindex_batch( absint( $request['offset'] ) ) );
	}
}
