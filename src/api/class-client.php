<?php
/**
 * BeyondWords REST API client: one method per endpoint, errors normalised into post meta.
 *
 * Auth and Content-Type headers are injected via the `http_request_args`
 * filter, only for requests targeting the BeyondWords API host.
 *
 * @package BeyondWords\Api
 * @since   3.0.0
 * @since   7.0.0 Moved from BeyondWords\Core\ApiClient to BeyondWords\Api\Client.
 */

declare( strict_types = 1 );

namespace BeyondWords\Api;

defined( 'ABSPATH' ) || exit;

/**
 * BeyondWords API client.
 *
 * @since 7.0.0 Refactored to BeyondWords namespace with snake_case methods.
 */
class Client {

	/**
	 * Format for the `beyondwords_error_message` post meta value.
	 */
	const ERROR_FORMAT = '#%s: %s';

	/**
	 * How long to cache editor dropdown data (languages, voices, templates, project settings).
	 */
	const CACHE_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * How long to negative-cache a failed editor-dropdown fetch.
	 *
	 * Short enough that an outage self-heals within minutes, long enough that an
	 * unreachable API doesn't block every admin edit-screen render.
	 *
	 * @since 7.0.0
	 */
	const CACHE_TTL_ON_ERROR = 2 * MINUTE_IN_SECONDS;

	/**
	 * Default timeout, in seconds, for a BeyondWords API request.
	 *
	 * Kept short so synchronous save paths stay responsive; the slow endpoints
	 * get their own longer constants below.
	 *
	 * @since 7.0.0
	 */
	const DEFAULT_REQUEST_TIMEOUT = 3;

	/**
	 * Timeout, in seconds, for a content create.
	 *
	 * Creates have been observed exceeding the default 3s while the API still
	 * accepts the POST, stranding posts without a content ID. On VIP creates run
	 * async, so the longer wait never blocks a page load.
	 *
	 * @since 7.1.0
	 */
	const CONTENT_REQUEST_TIMEOUT = 8;

	/**
	 * Timeout, in seconds, for the post-create adoption probe.
	 *
	 * The probe only runs after a create outlived CONTENT_REQUEST_TIMEOUT, so
	 * healthy-path latency is the wrong yardstick — 2s buys a usable window
	 * against a degraded API while capping what it adds to a failing save.
	 *
	 * @since 7.1.0
	 */
	const ADOPTION_PROBE_TIMEOUT = 2;

	/**
	 * Timeout, in seconds, for the voices GET — the one slow endpoint.
	 *
	 * Voices is ~3.7s p95 against ~250ms for every other GET, so the default
	 * timeout would abandon (and then negative-cache) many cold-cache fetches.
	 *
	 * @since 7.0.0
	 */
	const VOICES_REQUEST_TIMEOUT = 8;

	/**
	 * API base URL, resolved once at bootstrap.
	 *
	 * @since 7.1.0
	 *
	 * @var string|null Null until `init()` runs.
	 */
	private static ?string $api_url = null;

	/**
	 * Register WordPress hooks.
	 *
	 * Must run early in the bootstrap so the filter precedes any API call.
	 */
	public static function init(): void {
		// WordPress fires http_request_args mid-upgrade, after the plugin files have
		// been replaced, so resolve (and load) Urls now — a lazy autoload would fatal.
		self::$api_url = \BeyondWords\Core\Urls::get_api_url();

		// The VIP warning targets raised timeouts; this filter only adds headers.
		// phpcs:ignore WordPressVIPMinimum.Hooks.RestrictedHooks.http_request_args
		add_filter( 'http_request_args', [ self::class, 'filter_http_request_args' ], 10, 2 );
	}

	/**
	 * Inject `X-Api-Key` and JSON `Content-Type` headers for BeyondWords API requests only.
	 *
	 * @param array<string,mixed> $args WordPress HTTP args.
	 * @param string              $url  Outbound request URL.
	 *
	 * @return array<string,mixed>
	 */
	public static function filter_http_request_args( $args, $url ) {
		if ( ! is_array( $args ) || ! is_string( $url ) ) {
			return $args;
		}

		$api_url = (string) self::$api_url;

		if ( '' === $api_url || ! str_starts_with( $url, $api_url ) ) {
			return $args;
		}

		$headers = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : [];

		// Caller-supplied X-Api-Key wins (lets tests inject deliberately bad keys).
		if ( ! isset( $headers['X-Api-Key'] ) ) {
			$headers['X-Api-Key'] = (string) get_option( 'beyondwords_api_key', '' );
		}

		$method = strtoupper( (string) ( $args['method'] ?? 'GET' ) );

		if (
			in_array( $method, [ 'POST', 'PUT', 'DELETE' ], true )
			&& ! isset( $headers['Content-Type'] )
		) {
			$headers['Content-Type'] = 'application/json';
		}

		$args['headers'] = $headers;

		return $args;
	}

	/**
	 * GET /projects/:project/content/:content_id
	 *
	 * @return array<mixed>|\WP_Error Decoded response body, or WP_Error on failure
	 *                                or when an ID is missing.
	 */
	public static function get_content( int|string $content_id, int|string|null $project_id = null, int $timeout = self::DEFAULT_REQUEST_TIMEOUT ): array|\WP_Error {
		if ( ! $project_id ) {
			$project_id = get_option( 'beyondwords_project_id' );
		}

		if ( ! $project_id || ! $content_id ) {
			return self::missing_id_error();
		}

		$url = sprintf( '%s/projects/%d/content/%s', \BeyondWords\Core\Urls::get_api_url(), $project_id, rawurlencode( (string) $content_id ) );

		return self::request( 'GET', $url, '', false, [], $timeout );
	}

	/**
	 * POST /projects/:project/content
	 *
	 * @param int $post_id WordPress post ID.
	 *
	 * @return array<mixed>|\WP_Error Decoded response body — possibly an adopted
	 *                                existing record, see doc/source-id-race.md —
	 *                                or WP_Error when the create failed or the
	 *                                post has no project ID.
	 */
	public static function create_audio( int $post_id ): array|\WP_Error {
		$project_id = \BeyondWords\Post\Meta::get_project_id( $post_id );

		if ( ! $project_id ) {
			return self::missing_id_error();
		}

		$url      = sprintf( '%s/projects/%d/content', \BeyondWords\Core\Urls::get_api_url(), $project_id );
		$body     = \BeyondWords\Post\Content::get_content_params( $post_id );
		$response = self::request( 'POST', $url, $body, $post_id, [], self::CONTENT_REQUEST_TIMEOUT );

		if ( ! is_wp_error( $response ) ) {
			return $response;
		}

		return self::adopt_existing_content( $response, $post_id, $project_id ) ?? $response;
	}

	/**
	 * Recover content the create may already have written (422 race or transport loss).
	 *
	 * See doc/source-id-race.md.
	 *
	 * @since 7.0.0
	 *
	 * @param int $post_id WordPress post ID, which is also the content's source ID.
	 *
	 * @return array<mixed>|null Null when adoption does not apply, or the content
	 *                           couldn't be confirmed as this post's.
	 */
	private static function adopt_existing_content( \WP_Error $error, int $post_id, int|string $project_id ): ?array {
		$should_probe = self::api_status( $error )
			? self::is_duplicate_source_id( $error )
			: self::should_probe_after_transport_failure( $error );

		if ( ! $should_probe ) {
			return null;
		}

		$content = self::get_content( $post_id, $project_id, self::ADOPTION_PROBE_TIMEOUT );

		if ( is_wp_error( $content ) ) {
			if ( ! self::api_status( $content ) ) {
				// The API is unreachable; stop paying for a probe on every save.
				set_transient( self::cache_key( 'adopt_probe_down' ), 1, self::CACHE_TTL_ON_ERROR );
			}

			return null;
		}

		if ( empty( $content['id'] ) ) {
			return null;
		}

		// The lookup also resolves legacy numeric content IDs; require this post's source ID.
		if ( (string) $post_id !== (string) ( $content['source_id'] ?? '' ) ) {
			return null;
		}

		if ( ! self::is_this_sites_source_url( (string) ( $content['source_url'] ?? '' ) ) ) {
			return null;
		}

		// The create only failed because the content already exists (or the reply was lost).
		self::delete_errors( $post_id );

		return $content;
	}

	/**
	 * Whether a transport-failed create warrants probing for an accepted record.
	 *
	 * @since 7.1.0
	 */
	private static function should_probe_after_transport_failure( \WP_Error $error ): bool {
		// The request never left WordPress, so nothing can have been accepted.
		if ( 'http_request_not_executed' === $error->get_error_code() ) {
			return false;
		}

		return ! get_transient( self::cache_key( 'adopt_probe_down' ) );
	}

	/**
	 * Whether a content record's source URL belongs to this install.
	 *
	 * Host and path-segment comparison; scheme and port are ignored so a site
	 * that moved from http to https still owns its pre-move content. A root-path
	 * install cannot be told apart from a subdirectory install on the same host
	 * by URL alone — see doc/source-id-race.md.
	 *
	 * @since 7.1.0
	 */
	private static function is_this_sites_source_url( string $source_url ): bool {
		$site   = wp_parse_url( home_url() );
		$source = wp_parse_url( $source_url );

		$site_host   = strtolower( (string) ( $site['host'] ?? '' ) );
		$source_host = strtolower( (string) ( $source['host'] ?? '' ) );

		if ( '' === $site_host || $site_host !== $source_host ) {
			return false;
		}

		$site_path   = trailingslashit( (string) ( $site['path'] ?? '/' ) );
		$source_path = trailingslashit( (string) ( $source['path'] ?? '/' ) );

		return str_starts_with( $source_path, $site_path );
	}

	/**
	 * Whether a create response is the API rejecting an already-used `source_id`.
	 *
	 * @since 7.0.0
	 */
	private static function is_duplicate_source_id( \WP_Error $error ): bool {
		$errors = $error->get_error_data()['body']['errors'] ?? null;

		if ( 422 !== self::api_status( $error ) || ! is_array( $errors ) ) {
			return false;
		}

		foreach ( $errors as $item ) {
			// Matched on `location`; the message beside it is free-form.
			if ( is_array( $item ) && 'source_id' === ( $item['location'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * PUT /projects/:project/content/:content_id
	 *
	 * Falls back to the post ID as the content ID for Magic Embed posts that
	 * never had a BeyondWords-issued ID.
	 *
	 * @param int $post_id WordPress post ID.
	 *
	 * @return array<mixed>|\WP_Error Decoded response body, or WP_Error on failure
	 *                                or when an ID is missing.
	 */
	public static function update_audio( int $post_id ): array|\WP_Error {
		$project_id = \BeyondWords\Post\Meta::get_project_id( $post_id );
		$content_id = \BeyondWords\Post\Meta::get_content_id( $post_id, true );

		if ( ! $project_id || ! $content_id ) {
			return self::missing_id_error();
		}

		$url  = sprintf( '%s/projects/%d/content/%s', \BeyondWords\Core\Urls::get_api_url(), $project_id, rawurlencode( (string) $content_id ) );
		$body = \BeyondWords\Post\Content::get_content_params( $post_id );

		return self::request( 'PUT', $url, $body, $post_id );
	}

	/**
	 * DELETE /projects/:project/content/:content_id
	 *
	 * @param int $post_id WordPress post ID.
	 *
	 * @return array<mixed>|\WP_Error `[]` for an empty 2xx body, or WP_Error on failure.
	 */
	public static function delete_audio( int $post_id ): array|\WP_Error {
		$project_id = \BeyondWords\Post\Meta::get_project_id( $post_id );
		$content_id = \BeyondWords\Post\Meta::get_content_id( $post_id, true );

		return self::delete_audio_by_ids( $project_id, $content_id, $post_id );
	}

	/**
	 * DELETE /projects/:project/content/:content_id using explicit IDs.
	 *
	 * Split out from `delete_audio()` so the deferred trash/delete cron job can
	 * still delete after the post meta has been wiped.
	 *
	 * @since 7.0.0
	 *
	 * @param int|string|false $project_id BeyondWords project ID.
	 * @param int|string|false $content_id BeyondWords content ID.
	 * @param int|false        $post_id    Optional post ID for error attribution.
	 *
	 * @return array<mixed>|\WP_Error WP_Error when an ID is missing or the request failed.
	 */
	public static function delete_audio_by_ids( int|string|false $project_id, int|string|false $content_id, int|false $post_id = false ): array|\WP_Error {
		if ( ! $project_id || ! $content_id ) {
			return self::missing_id_error();
		}

		$url = sprintf( '%s/projects/%d/content/%s', \BeyondWords\Core\Urls::get_api_url(), $project_id, rawurlencode( (string) $content_id ) );

		return self::request( 'DELETE', $url, '', $post_id );
	}

	/**
	 * POST /projects/:project/content/batch_delete
	 *
	 * Refuses cross-project batches — the API only supports one project per request.
	 *
	 * @param int[] $post_ids WordPress post IDs.
	 *
	 * @return int[]|\WP_Error Updated post IDs on success, WP_Error on failure.
	 */
	public static function batch_delete_audio( array $post_ids ): array|\WP_Error {
		$content_ids      = [];
		$updated_post_ids = [];

		foreach ( $post_ids as $post_id ) {
			$project_id = \BeyondWords\Post\Meta::get_project_id( $post_id );
			if ( ! $project_id ) {
				continue;
			}

			$content_id = \BeyondWords\Post\Meta::get_content_id( $post_id );
			if ( ! $content_id ) {
				continue;
			}

			$content_ids[ $project_id ][] = $content_id;
			$updated_post_ids[]           = $post_id;
		}

		if ( empty( $content_ids ) ) {
			return new \WP_Error( 'beyondwords_missing_id', __( 'None of the selected posts had valid BeyondWords audio data.', 'speechkit' ), [ 'status' => 400 ] );
		}

		if ( count( $content_ids ) > 1 ) {
			return new \WP_Error( 'beyondwords_mixed_projects', __( 'Batch delete can only be performed on audio belonging a single project.', 'speechkit' ), [ 'status' => 400 ] );
		}

		$project_id = array_key_first( $content_ids );
		$url        = sprintf( '%s/projects/%d/content/batch_delete', \BeyondWords\Core\Urls::get_api_url(), $project_id );
		$response   = self::request( 'POST', $url, (string) wp_json_encode( [ 'ids' => $content_ids[ $project_id ] ] ) );

		// On failure, return the error so the caller keeps local meta and can retry.
		return is_wp_error( $response ) ? $response : $updated_post_ids;
	}

	/**
	 * GET /projects/:project/player/by_source_id/:post_id
	 *
	 * Magic Embed bootstrap: BeyondWords looks up or creates content for the source URL.
	 *
	 * @param int $post_id WordPress post ID used as the source ID.
	 *
	 * @return array<mixed>|\WP_Error
	 */
	public static function get_player_by_source_id( int $post_id ): array|\WP_Error {
		$project_id = \BeyondWords\Post\Meta::get_project_id( $post_id );

		if ( ! $project_id ) {
			return self::missing_id_error();
		}

		$url     = sprintf( '%s/projects/%d/player/by_source_id/%d', \BeyondWords\Core\Urls::get_api_url(), $project_id, $post_id );
		$headers = [
			'X-Import'  => 'true',
			'X-Referer' => esc_url( get_permalink( $post_id ) ),
		];

		return self::request( 'GET', $url, '', $post_id, $headers );
	}

	/**
	 * GET /organization/languages
	 *
	 * @return array<mixed>|\WP_Error
	 */
	public static function get_languages(): array|\WP_Error {
		$url = sprintf( '%s/organization/languages', \BeyondWords\Core\Urls::get_api_url() );

		return self::cached_get( 'languages', $url );
	}

	/**
	 * GET /organization/voices?filter[language.code]=…
	 *
	 * @param int|string $language_code BeyondWords language code (or numeric ID).
	 *
	 * @return array<mixed>|\WP_Error
	 */
	public static function get_voices( int|string $language_code ): array|\WP_Error {
		$url = sprintf(
			'%s/organization/voices?filter[language.code]=%s&filter[scopes][]=primary&filter[scopes][]=secondary',
			\BeyondWords\Core\Urls::get_api_url(),
			rawurlencode( strval( $language_code ) )
		);

		return self::cached_get( 'voices_' . $language_code, $url, self::VOICES_REQUEST_TIMEOUT );
	}

	/**
	 * Look up one voice by ID by listing all voices for a language.
	 *
	 * The API doesn't expose `/voices/:id`, so we fetch the list and filter.
	 *
	 * @param int              $voice_id      Voice ID.
	 * @param int|string|false $language_code Language code (required — no global fallback as of 7.0.0).
	 *
	 * @return object|array<mixed>|false Voice record, or false when missing.
	 */
	public static function get_voice( int $voice_id, int|string|false $language_code = false ): object|array|false {
		if ( ! $language_code ) {
			return false;
		}

		$voices = self::get_voices( $language_code );

		if ( is_wp_error( $voices ) || empty( $voices ) ) {
			return false;
		}

		return array_column( $voices, null, 'id' )[ $voice_id ] ?? false;
	}

	/**
	 * GET /projects/:id/video_settings
	 *
	 * @param int|null $project_id Optional override; falls back to the global option.
	 *
	 * @return array<mixed>|\WP_Error
	 */
	public static function get_video_settings( ?int $project_id = null ): array|\WP_Error {
		if ( ! $project_id ) {
			$project_id = get_option( 'beyondwords_project_id' );

			if ( ! $project_id ) {
				return self::missing_id_error();
			}
		}

		$url = sprintf( '%s/projects/%d/video_settings', \BeyondWords\Core\Urls::get_api_url(), (int) $project_id );

		return self::cached_get( 'video_settings_' . (int) $project_id, $url );
	}

	/**
	 * GET /projects/:id
	 *
	 * @since 7.0.0
	 *
	 * @param int|null $project_id Optional override; falls back to the global option.
	 *
	 * @return array<mixed>|\WP_Error
	 */
	public static function get_project( ?int $project_id = null ): array|\WP_Error {
		if ( ! $project_id ) {
			$project_id = get_option( 'beyondwords_project_id' );

			if ( ! $project_id ) {
				return self::missing_id_error();
			}
		}

		$url = sprintf( '%s/projects/%d', \BeyondWords\Core\Urls::get_api_url(), (int) $project_id );

		return self::cached_get( 'project_' . (int) $project_id, $url );
	}

	/**
	 * GET /summarization_settings_templates
	 *
	 * @since 7.0.0
	 *
	 * @return array<mixed>|\WP_Error
	 */
	public static function get_summarization_settings_templates(): array|\WP_Error {
		$url = sprintf( '%s/summarization_settings_templates', \BeyondWords\Core\Urls::get_api_url() );

		return self::cached_get( 'summarization_settings_templates', $url );
	}

	/**
	 * GET /video_settings_templates
	 *
	 * @since 7.0.0
	 *
	 * @return array<mixed>|\WP_Error
	 */
	public static function get_video_settings_templates(): array|\WP_Error {
		$url = sprintf( '%s/video_settings_templates', \BeyondWords\Core\Urls::get_api_url() );

		return self::cached_get( 'video_settings_templates', $url );
	}

	/**
	 * Make the API call, normalising errors into post meta when a post is supplied.
	 *
	 * A 401 also clears `beyondwords_valid_api_connection` so the settings page
	 * re-runs validation.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $url     Absolute URL.
	 * @param string               $body    Request body (already JSON-encoded for write methods).
	 * @param int|false            $post_id WordPress post ID for error attribution; false to suppress.
	 * @param array<string,string> $headers Extra per-request headers.
	 * @param int                  $timeout Request timeout in seconds. Defaults to DEFAULT_REQUEST_TIMEOUT.
	 *
	 * @return array<mixed>|\WP_Error Decoded 2xx body (`[]` when empty), or WP_Error for anything else.
	 */
	public static function request( string $method, string $url, string $body = '', int|false $post_id = false, array $headers = [], int $timeout = self::DEFAULT_REQUEST_TIMEOUT ): array|\WP_Error {
		$response = self::send( $method, $url, $body, $post_id, $headers, $timeout );
		$status   = (int) wp_remote_retrieve_response_code( $response );
		$raw      = (string) wp_remote_retrieve_body( $response );
		$decoded  = '' === $raw ? [] : json_decode( $raw, true );

		if ( ! is_wp_error( $response ) && $status >= 200 && $status < 300 && is_array( $decoded ) ) {
			return $decoded;
		}

		// 424 when the API rejected the request, 502 when it failed or never answered.
		$data = [
			'status'     => ( $status >= 400 && $status < 500 ) ? 424 : 502,
			'api_status' => $status,
			'body'       => is_array( $decoded ) ? $decoded : null,
		];

		if ( is_wp_error( $response ) ) {
			// Keep WordPress's transport code: adoption must tell http_request_not_executed apart.
			$response->add_data( $data );

			return $response;
		}

		$message = $status > 299 ? self::error_message_from_response( $response ) : '';

		return new \WP_Error( 'beyondwords_api_error', $message ? $message : __( 'The BeyondWords API request failed.', 'speechkit' ), $data );
	}

	/**
	 * Make the API call and return the raw WordPress HTTP response.
	 *
	 * @deprecated 7.2.1 Use request().
	 */
	public static function call_api( string $method, string $url, string $body = '', int|false $post_id = false, array $headers = [], int $timeout = self::DEFAULT_REQUEST_TIMEOUT ): array|\WP_Error {
		_deprecated_function( __METHOD__, '7.2.1', __CLASS__ . '::request()' );

		return self::send( $method, $url, $body, $post_id, $headers, $timeout );
	}

	private static function send( string $method, string $url, string $body, int|false $post_id, array $headers, int $timeout ): array|\WP_Error {
		self::delete_errors( $post_id );

		$response = wp_remote_request( $url, self::build_args( $method, $body, $headers, $timeout ) );
		$status   = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $status ) {
			delete_option( 'beyondwords_valid_api_connection' );
			// Drop the recent-check cache too, so the settings page revalidates immediately.
			delete_transient( \BeyondWords\Settings\Utils::CONNECTION_CHECK_TRANSIENT );
		}

		$post = get_post( $post_id );

		if (
			$post instanceof \WP_Post
			&& \BeyondWords\Settings\Fields::INTEGRATION_REST_API === \BeyondWords\Settings\Fields::get_integration_method( $post )
			&& ( is_wp_error( $response ) || $status > 299 )
		) {
			self::save_error_message( $post_id, self::error_message_from_response( $response ), $status );
		}

		return $response;
	}

	/**
	 * The upstream HTTP status of a failed request; 0 when the API was never reached.
	 */
	public static function api_status( \WP_Error $error ): int {
		$data = $error->get_error_data();

		return is_array( $data ) ? (int) ( $data['api_status'] ?? 0 ) : 0;
	}

	/**
	 * Wrap an endpoint result for a REST proxy, keeping the upstream status but not its body.
	 */
	public static function rest_response( array|\WP_Error $response ): \WP_REST_Response|\WP_Error {
		if ( ! is_wp_error( $response ) ) {
			return rest_ensure_response( $response );
		}

		$data = is_array( $response->get_error_data() ) ? $response->get_error_data() : [];

		return new \WP_Error(
			$response->get_error_code(),
			$response->get_error_message(),
			array_intersect_key( $data, array_flip( [ 'status', 'api_status' ] ) )
		);
	}

	private static function missing_id_error(): \WP_Error {
		return new \WP_Error( 'beyondwords_missing_id', __( 'The BeyondWords project or content ID is missing.', 'speechkit' ), [ 'status' => 400 ] );
	}

	/**
	 * Build the WordPress HTTP args for a BeyondWords API call.
	 *
	 * Auth and Content-Type headers are added by `filter_http_request_args()`,
	 * not here, so they also apply to third-party calls against the API.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $body    Request body.
	 * @param array<string,string> $headers Extra per-request headers.
	 * @param int                  $timeout Request timeout in seconds.
	 *
	 * @return array<string,mixed>
	 */
	private static function build_args( string $method, string $body = '', array $headers = [], int $timeout = self::DEFAULT_REQUEST_TIMEOUT ): array {
		return [
			'blocking' => true,
			'body'     => $body,
			'headers'  => $headers,
			'method'   => strtoupper( $method ),
			'timeout'  => $timeout,
		];
	}

	/**
	 * Build a transient key for a cached GET.
	 *
	 * Salted with the project ID + API key so changing either invalidates
	 * implicitly — no flush needed, which object-cache hosts can't do anyway.
	 *
	 * @since 7.0.0
	 *
	 * @param string $suffix Endpoint-specific key suffix.
	 */
	private static function cache_key( string $suffix ): string {
		$salt = substr(
			md5( (string) get_option( 'beyondwords_project_id', '' ) . '|' . (string) get_option( 'beyondwords_api_key', '' ) ),
			0,
			12
		);

		return 'beyondwords_api_' . $suffix . '_' . $salt;
	}

	/**
	 * GET an editor-render-path endpoint, caching both hits and failures.
	 *
	 * Failures are negative-cached for the shorter {@see CACHE_TTL_ON_ERROR} so
	 * an unreachable API is probed at most once per interval, not every render.
	 *
	 * @since 7.0.0
	 *
	 * @param string $suffix  Cache-key suffix (include any project/language id).
	 * @param string $url     Absolute endpoint URL.
	 * @param int    $timeout Request timeout in seconds.
	 *
	 * @return array<mixed>|\WP_Error Decoded body, or WP_Error on failure; either is cached.
	 */
	private static function cached_get( string $suffix, string $url, int $timeout = self::DEFAULT_REQUEST_TIMEOUT ): array|\WP_Error {
		$key    = self::cache_key( $suffix );
		$cached = get_transient( $key );

		if ( is_array( $cached ) || is_wp_error( $cached ) ) {
			return $cached;
		}

		$response = self::request( 'GET', $url, '', false, [], $timeout );

		set_transient( $key, $response, is_wp_error( $response ) ? self::CACHE_TTL_ON_ERROR : self::CACHE_TTL );

		return $response;
	}

	/**
	 * Pull a human-readable error string out of a BeyondWords API response.
	 *
	 * BeyondWords returns errors in two shapes — `errors[]` (validation) and
	 * `message` (other) — so we check both and fall back to the HTTP status text.
	 */
	public static function error_message_from_response( array|\WP_Error $response ): string {
		if ( is_wp_error( $response ) ) {
			$detail = $response->get_error_message();
			// Filters can attach non-string messages; coerce so the `: string` return holds.
			$detail = is_string( $detail ) ? $detail : (string) wp_json_encode( $detail );

			// An empty detail falls through to save_error_message()'s generic fallback.
			if ( '' === $detail ) {
				return '';
			}

			return sprintf(
				/* translators: %1$s is replaced with the support email link, %2$s with the transport error detail. */
				esc_html__( 'API request error. Please contact %1$s. (%2$s)', 'speechkit' ),
				'<a href="mailto:support@beyondwords.io">support@beyondwords.io</a>',
				$detail
			);
		}

		$body    = json_decode( wp_remote_retrieve_body( $response ), true );
		$message = wp_remote_retrieve_response_message( $response );

		if ( is_array( $body ) ) {
			if ( array_key_exists( 'errors', $body ) ) {
				$messages = [];
				foreach ( (array) $body['errors'] as $error ) {
					$messages[] = is_array( $error ) ? implode( ' ', array_filter( $error, 'is_scalar' ) ) : (string) $error;
				}
				$joined  = implode( ', ', array_filter( $messages ) );
				$message = '' !== $joined ? $joined : $message;
			} elseif ( array_key_exists( 'message', $body ) ) {
				// `message` is arbitrary JSON; coerce so the `: string` return
				// type holds under strict_types.
				$message = is_string( $body['message'] )
					? $body['message']
					: (string) wp_json_encode( $body['message'] );
			}
		}

		return $message;
	}

	/**
	 * Clear any error meta keys for a post.
	 *
	 * @param int|false $post_id WordPress post ID; false is a no-op.
	 */
	public static function delete_errors( int|false $post_id ): void {
		if ( ! $post_id ) {
			return;
		}

		delete_post_meta( $post_id, 'speechkit_error_message' );
		delete_post_meta( $post_id, 'beyondwords_error_message' );
	}

	/**
	 * Persist an error message to a post for surfacing in the editor.
	 *
	 * Skipped for Magic Embed 404s because client-side fetches retry on
	 * subsequent visits — surfacing a 404 here would be misleading.
	 *
	 * @param int|false  $post_id WordPress post ID; false is a no-op.
	 * @param string     $message Error message.
	 * @param int|string $code    HTTP status (or string code).
	 */
	public static function save_error_message( int|false $post_id, string $message = '', int|string $code = 500 ): void {
		if ( ! $post_id ) {
			return;
		}

		$post = get_post( $post_id );

		if (
			404 === $code
			&& $post instanceof \WP_Post
			&& \BeyondWords\Settings\Fields::INTEGRATION_CLIENT_SIDE === \BeyondWords\Settings\Fields::get_integration_method( $post )
		) {
			return;
		}

		if ( ! $message ) {
			$message = sprintf(
				/* translators: %s is replaced with the support email link */
				esc_html__( 'API request error. Please contact %s.', 'speechkit' ),
				'<a href="mailto:support@beyondwords.io">support@beyondwords.io</a>'
			);
		}

		if ( ! $code ) {
			$code = 500;
		}

		update_post_meta(
			$post_id,
			'beyondwords_error_message',
			sprintf( self::ERROR_FORMAT, (string) $code, $message )
		);
	}
}
