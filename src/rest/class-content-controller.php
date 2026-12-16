<?php
/**
 * Content lookup REST route.
 *
 * @since 7.2.1
 */

declare( strict_types = 1 );

namespace BeyondWords\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Proxies `GET projects/:projectId/content/:beyondwordsId` to the BeyondWords API for the editors.
 *
 * @since 7.2.1 Moved from `InspectPanel`, which registered the route since 6.0.0.
 */
class ContentController {

	/**
	 * Register WordPress hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'register_routes' ] );
	}

	public static function register_routes(): void {
		register_rest_route(
			'beyondwords/v1',
			'/projects/(?P<projectId>[0-9]+)/content/(?P<beyondwordsId>[a-zA-Z0-9\-]+)',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ self::class, 'get_item' ],
				'permission_callback' => [ self::class, 'get_item_permissions_check' ],
				'args'                => [
					'projectId'     => [
						'description'       => __( 'BeyondWords project ID.', 'speechkit' ),
						'type'              => 'integer',
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'absint',
					],
					'beyondwordsId' => [
						'description'       => __( 'BeyondWords content ID, or the source ID it was created with.', 'speechkit' ),
						'type'              => 'string',
						'pattern'           => '^[a-zA-Z0-9\-]+$',
						'required'          => true,
						'validate_callback' => [ self::class, 'validate_beyondwords_id' ],
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
	}

	public static function get_item_permissions_check(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Schema validation, plus the `empty()` check the handler made before the schema existed.
	 */
	public static function validate_beyondwords_id( mixed $value, \WP_REST_Request $request, string $param ): bool|\WP_Error {
		// Client::get_content() treats "0" as no ID and returns false instead of a response.
		if ( empty( $value ) ) {
			return false;
		}

		return rest_validate_request_arg( $value, $request, $param );
	}

	/**
	 * Fetch a content object from the BeyondWords API.
	 *
	 * @return \WP_REST_Response|\WP_Error The decoded content object, plus `project_id`.
	 */
	public static function get_item( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$project_id     = $request['projectId'];
		$beyondwords_id = $request['beyondwordsId'];

		$response = \BeyondWords\Api\Client::get_content( $beyondwords_id, $project_id );

		if ( is_wp_error( $response ) ) {
			return rest_ensure_response(
				new \WP_Error(
					500,
					__( 'Could not connect to BeyondWords API', 'speechkit' ),
					$response->get_error_data()
				)
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( $code < 200 || $code >= 300 ) {
			return rest_ensure_response(
				new \WP_Error(
					$code,
					/* translators: %d is replaced with the error code. */
					sprintf( __( 'BeyondWords REST API returned error code %d', 'speechkit' ), $code ),
					[
						// Raw upstream body reaches the browser: candidate for trimming in a follow-up.
						'body' => $body,
					]
				)
			);
		}

		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return rest_ensure_response(
				new \WP_Error(
					500,
					__( 'Invalid response from BeyondWords API', 'speechkit' )
				)
			);
		}

		// A string, as callers got before the arg schema cast the URL segment to int.
		$data['project_id'] = (string) $project_id;

		return rest_ensure_response( $data );
	}
}
