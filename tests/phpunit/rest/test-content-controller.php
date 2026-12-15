<?php

declare(strict_types=1);

use BeyondWords\Rest\ContentController;

/**
 * @group rest
 */
class ContentControllerTest extends TestCase
{
    const ROUTE = '/beyondwords/v1/projects/(?P<projectId>[0-9]+)/content/(?P<beyondwordsId>[a-zA-Z0-9\-]+)';

    private \WP_REST_Server $server;

    private ?\Closure $httpFilter = null;

    /**
     * @var string[]
     */
    private array $requestedUrls = [];

    public function setUp(): void
    {
        parent::setUp();

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        global $wp_rest_server;
        $this->server = $wp_rest_server = new \WP_REST_Server();

        ContentController::init();
        do_action('rest_api_init');
    }

    public function tearDown(): void
    {
        if ($this->httpFilter) {
            remove_filter('pre_http_request', $this->httpFilter, 1);
        }

        global $wp_rest_server;
        $wp_rest_server = null;

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');

        parent::tearDown();
    }

    /**
     * @test
     */
    public function init_registers_routes_on_rest_api_init()
    {
        $this->assertSame(10, has_action('rest_api_init', [ContentController::class, 'register_routes']));
    }

    /**
     * @test
     */
    public function route_keeps_its_path_and_method()
    {
        $routes = $this->server->get_routes();

        $this->assertArrayHasKey(self::ROUTE, $routes);
        $this->assertCount(1, $routes[self::ROUTE]);
        $this->assertSame(['GET' => true], $routes[self::ROUTE][0]['methods']);
    }

    /**
     * @test
     * @dataProvider permission_provider
     */
    public function permission_check_requires_edit_posts(?string $role, bool $expected)
    {
        wp_set_current_user($role ? self::factory()->user->create(['role' => $role]) : 0);

        $this->assertSame($expected, ContentController::get_item_permissions_check());
    }

    public function permission_provider(): array
    {
        return [
            'logged out'    => [null, false],
            'subscriber'    => ['subscriber', false],
            'contributor'   => ['contributor', true],
            'author'        => ['author', true],
            'editor'        => ['editor', true],
            'administrator' => ['administrator', true],
        ];
    }

    /**
     * @test
     */
    public function dispatch_as_subscriber_is_forbidden_without_calling_the_api()
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->mock_upstream($this->upstream_response(200, '{"id":"abc"}'));

        $response = $this->server->dispatch(new \WP_REST_Request('GET', '/beyondwords/v1/projects/1234/content/abc'));

        $this->assertSame(403, $response->get_status());
        $this->assertSame('rest_forbidden', $response->get_data()['code']);
        $this->assertSame([], $this->requestedUrls);
    }

    /**
     * @test
     * @dataProvider invalid_params_provider
     */
    public function schema_rejects_invalid_params(string $projectId, string $beyondwordsId, string $param)
    {
        $result = $this->validate_params($projectId, $beyondwordsId);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('rest_invalid_param', $result->get_error_code());
        $this->assertSame(400, $result->get_error_data()['status']);
        $this->assertArrayHasKey($param, $result->get_error_data()['params']);
    }

    public function invalid_params_provider(): array
    {
        return [
            'non-numeric project ID'    => ['abc', 'abc', 'projectId'],
            'empty project ID'          => ['', 'abc', 'projectId'],
            'decimal project ID'        => ['1.5', 'abc', 'projectId'],
            'empty content ID'          => ['1234', '', 'beyondwordsId'],
            'zero content ID'           => ['1234', '0', 'beyondwordsId'],
            'content ID with a slash'   => ['1234', 'a/b', 'beyondwordsId'],
            'content ID with a space'   => ['1234', 'a b', 'beyondwordsId'],
            'content ID with a query'   => ['1234', 'a?b=1', 'beyondwordsId'],
        ];
    }

    /**
     * @test
     * @dataProvider valid_params_provider
     */
    public function schema_accepts_valid_params(string $projectId, string $beyondwordsId)
    {
        $this->assertTrue($this->validate_params($projectId, $beyondwordsId));
    }

    public function valid_params_provider(): array
    {
        return [
            'content ID'      => ['1234', '9279c9e0-e0b5-4789-9040-f44478ed3e9e'],
            'source ID'       => ['1234', '42'],
            'zero project ID' => ['0', 'abc'],
        ];
    }

    /**
     * @test
     */
    public function dispatch_returns_the_decoded_content_with_project_id()
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $this->mock_upstream($this->upstream_response(200, '{"id":"abc-123","status":"processed","audio":[]}'));

        $response = $this->server->dispatch(new \WP_REST_Request('GET', '/beyondwords/v1/projects/1234/content/abc-123'));

        $this->assertSame(200, $response->get_status());
        $this->assertSame(
            ['id' => 'abc-123', 'status' => 'processed', 'audio' => [], 'project_id' => '1234'],
            $response->get_data()
        );
        $this->assertCount(1, $this->requestedUrls);
        $this->assertStringEndsWith('/projects/1234/content/abc-123', $this->requestedUrls[0]);
    }

    /**
     * @test
     * @dataProvider upstream_error_code_provider
     */
    public function get_item_returns_wp_error_for_non_2xx_upstream(int $code)
    {
        $body = '{"code":' . $code . ',"message":"Upstream error"}';
        $this->mock_upstream($this->upstream_response($code, $body));

        $result = ContentController::get_item($this->request(1234, 'abc'));

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame($code, $result->get_error_code());
        $this->assertSame("BeyondWords REST API returned error code {$code}", $result->get_error_message());
        $this->assertSame(['body' => $body], $result->get_error_data());
    }

    public function upstream_error_code_provider(): array
    {
        return [
            'redirect'     => [302],
            'not found'    => [404],
            'server error' => [503],
        ];
    }

    /**
     * @test
     */
    public function get_item_returns_wp_error_for_transport_failure()
    {
        $this->mock_upstream(new \WP_Error('http_request_failed', 'cURL error 6: Could not resolve host'));

        $result = ContentController::get_item($this->request(1234, 'abc'));

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame(500, $result->get_error_code());
        $this->assertSame('Could not connect to BeyondWords API', $result->get_error_message());
    }

    /**
     * @test
     * @dataProvider invalid_json_provider
     */
    public function get_item_returns_wp_error_for_invalid_json(string $body)
    {
        $this->mock_upstream($this->upstream_response(200, $body));

        $result = ContentController::get_item($this->request(1234, 'abc'));

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame(500, $result->get_error_code());
        $this->assertSame('Invalid response from BeyondWords API', $result->get_error_message());
    }

    public function invalid_json_provider(): array
    {
        return [
            'not JSON'    => ['<html>Bad Gateway</html>'],
            'JSON scalar' => ['"abc"'],
            'empty body'  => [''],
        ];
    }

    /**
     * Run the registered route's arg validation and sanitisation as WP_REST_Server::dispatch() does.
     *
     * Non-numeric project IDs never match the route's URL regex, so the schema is exercised directly.
     *
     * @return true|\WP_Error
     */
    private function validate_params(string $projectId, string $beyondwordsId)
    {
        $request = new \WP_REST_Request('GET', "/beyondwords/v1/projects/{$projectId}/content/{$beyondwordsId}");
        $request->set_url_params(['projectId' => $projectId, 'beyondwordsId' => $beyondwordsId]);
        $request->set_attributes($this->server->get_routes()[self::ROUTE][0]);

        $valid = $request->has_valid_params();

        return is_wp_error($valid) ? $valid : $request->sanitize_params();
    }

    private function request(int $projectId, string $beyondwordsId): \WP_REST_Request
    {
        $request = new \WP_REST_Request('GET', "/beyondwords/v1/projects/{$projectId}/content/{$beyondwordsId}");
        $request->set_url_params(['projectId' => $projectId, 'beyondwordsId' => $beyondwordsId]);

        return $request;
    }

    private function upstream_response(int $code, string $body): array
    {
        return [
            'response' => ['code' => $code, 'message' => ''],
            'body'     => $body,
            'headers'  => [],
            'cookies'  => [],
        ];
    }

    /**
     * Priority 1 answers before the mock API plugin, which passes an earlier preempt through.
     *
     * @param array|\WP_Error $response
     */
    private function mock_upstream($response): void
    {
        $this->httpFilter = function ($preempt, $args, $url) use ($response) {
            $this->requestedUrls[] = $url;

            return $response;
        };

        add_filter('pre_http_request', $this->httpFilter, 1, 3);
    }
}
