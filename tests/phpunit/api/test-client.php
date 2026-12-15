<?php

declare(strict_types=1);

use BeyondWords\Api\Client;
use BeyondWords\Core\Urls;

class ClientTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();

        // Register the http_request_args filter that production runs from
        // Plugin::init() — without it API calls go out without an auth header.
        Client::init();

        // Clear existing admin notices, so we can test notices in isolation
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
    }

    public function tearDown(): void
    {
        remove_filter('http_request_args', [Client::class, 'filter_http_request_args'], 10);

        // Clear existing admin notices, so we can test notices in isolation
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');

        parent::tearDown();
    }

    /**
     * @test
     */
    public function init_registers_http_request_args_filter()
    {
        $this->assertEquals(10, has_filter('http_request_args', [Client::class, 'filter_http_request_args']));
    }

    /**
     * @test
     */
    public function init_loads_the_urls_class()
    {
        Client::init();

        // Autoload disabled: Urls must already be in memory, so the filter never
        // hits the filesystem mid-upgrade, after the plugin files were replaced.
        $this->assertTrue(class_exists(Urls::class, false));
    }

    /**
     * @test
     */
    public function filter_http_request_args_uses_the_url_resolved_at_init()
    {
        update_option('beyondwords_api_key', 'SECRET-API-KEY');

        $property = new ReflectionProperty(Client::class, 'api_url');
        $property->setAccessible(true);
        $property->setValue(null, 'https://api.example.test/v1');

        $args = Client::filter_http_request_args(
            ['method' => 'GET', 'headers' => []],
            'https://api.example.test/v1/projects/1234'
        );

        $this->assertSame('SECRET-API-KEY', $args['headers']['X-Api-Key']);

        $args = Client::filter_http_request_args(
            ['method' => 'GET', 'headers' => []],
            Urls::get_api_url() . '/projects/1234'
        );

        $this->assertArrayNotHasKey('X-Api-Key', $args['headers']);

        Client::init();

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     */
    public function filter_http_request_args_skips_non_beyondwords_urls()
    {
        update_option('beyondwords_api_key', 'SECRET-API-KEY');

        $args = Client::filter_http_request_args(
            ['method' => 'GET', 'headers' => ['Existing' => 'value']],
            'https://example.com/some/other/api'
        );

        $this->assertSame(['Existing' => 'value'], $args['headers']);
        $this->assertArrayNotHasKey('X-Api-Key', $args['headers']);

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     */
    public function filter_http_request_args_injects_api_key_for_beyondwords_urls()
    {
        update_option('beyondwords_api_key', 'SECRET-API-KEY');

        $args = Client::filter_http_request_args(
            ['method' => 'GET', 'headers' => []],
            Urls::get_api_url() . '/projects/1234'
        );

        $this->assertSame('SECRET-API-KEY', $args['headers']['X-Api-Key']);
        $this->assertArrayNotHasKey('Content-Type', $args['headers']);

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     */
    public function filter_http_request_args_injects_content_type_for_write_methods()
    {
        update_option('beyondwords_api_key', 'SECRET-API-KEY');

        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $args = Client::filter_http_request_args(
                ['method' => $method, 'headers' => []],
                Urls::get_api_url() . '/projects/1234/content'
            );

            $this->assertSame('application/json', $args['headers']['Content-Type'], "Content-Type should be set for {$method}");
        }

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     */
    public function filter_http_request_args_respects_caller_supplied_headers()
    {
        update_option('beyondwords_api_key', 'SECRET-API-KEY');

        $args = Client::filter_http_request_args(
            [
                'method'  => 'POST',
                'headers' => [
                    'X-Api-Key'    => 'CALLER-OVERRIDE',
                    'Content-Type' => 'text/html',
                ],
            ],
            Urls::get_api_url() . '/projects/1234/content'
        );

        $this->assertSame('CALLER-OVERRIDE', $args['headers']['X-Api-Key']);
        $this->assertSame('text/html', $args['headers']['Content-Type']);

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     */
    public function create_audio_without_project_id_setting()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioWithoutProjectIdSetting',
        ]);

        $response = Client::create_audio($postId);

        $this->assertSame('beyondwords_missing_id', $response->get_error_code());

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     * @group current
     */
    public function create_audio()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudio',
        ]);

        $response = Client::create_audio($postId);

        $this->assertIsArray($response);
        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID,  $response['id']);
        $this->assertSame('processed',  $response['status']);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * See doc/source-id-race.md.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_adopts_existing_content_on_duplicate_source_id()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $existingContentId = 'effef870-2fbf-41e2-ab92-c68168628e9f';

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioAdoptsExistingContentOnDuplicateSourceId',
        ]);

        $filter = $this->add_duplicate_source_id_filter($existingContentId);

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);

        // The content ID from the lookup, not the source ID we sent.
        $this->assertIsArray($response);
        $this->assertSame($existingContentId, $response['id']);
        $this->assertSame('a-preview-token', $response['preview_token']);

        $this->assertEmpty(get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * The lookup is what proves the content exists, so without it the 422 stands.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_keeps_the_error_when_the_lookup_fails()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioKeepsTheErrorWhenTheLookupFails',
        ]);

        $duplicateFilter = $this->add_duplicate_source_id_filter();
        $notFoundFilter  = $this->add_not_found_filter((string) $postId, ['GET']);

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $duplicateFilter);
        remove_filter('pre_http_request', $notFoundFilter);

        $this->assertWPError($response);
        $this->assertSame(422, Client::api_status($response));

        $this->assertSame(
            '#422: source_id has already been taken',
            get_post_meta($postId, 'beyondwords_error_message', true)
        );

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A transport loss after the API accepted the create must still attach the content ID.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_adopts_existing_content_on_transport_failure()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $existingContentId = 'effef870-2fbf-41e2-ab92-c68168628e9f';

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioAdoptsExistingContentOnTransportFailure',
        ]);

        $errorWrites  = 0;
        $captureWrite = function ($meta_id, $object_id, $meta_key) use (&$errorWrites, $postId) {
            if ((int) $object_id === $postId && $meta_key === 'beyondwords_error_message') {
                $errorWrites++;
            }
        };
        add_action('added_post_meta', $captureWrite, 10, 3);
        add_action('updated_post_meta', $captureWrite, 10, 3);

        $filter = $this->add_create_transport_failure_filter($existingContentId);

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);
        remove_action('added_post_meta', $captureWrite);
        remove_action('updated_post_meta', $captureWrite);

        $this->assertIsArray($response);
        $this->assertSame($existingContentId, $response['id']);
        $this->assertSame('a-preview-token', $response['preview_token']);

        // The create recorded its error, then adoption cleared it.
        $this->assertSame(1, $errorWrites);
        $this->assertEmpty(get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * Without a matching remote record, the transport error stands.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_keeps_the_transport_error_when_the_lookup_fails()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioKeepsTheTransportErrorWhenTheLookupFails',
        ]);

        $timeoutFilter  = $this->add_create_transport_failure_filter();
        $notFoundFilter = $this->add_not_found_filter((string) $postId, ['GET']);

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $timeoutFilter);
        remove_filter('pre_http_request', $notFoundFilter);

        $this->assertWPError($response);

        $errorMessage = get_post_meta($postId, 'beyondwords_error_message', true);

        $this->assertStringStartsWith('#500: ', $errorMessage);
        $this->assertStringContainsString(self::TRANSPORT_ERROR_MESSAGE, $errorMessage);
        $this->assertStringContainsString('support@beyondwords.io', $errorMessage);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A create that never left WordPress proves nothing was accepted, so no probe.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_skips_the_probe_when_the_request_never_left()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioSkipsTheProbeWhenTheRequestNeverLeft',
        ]);

        $probeAttempts = 0;

        $filter = function ($preempt, $parsedArgs, $url) use (&$probeAttempts, $postId) {
            $method = $parsedArgs['method'] ?? '';

            if ($method === 'POST' && str_ends_with($url, '/content')) {
                return new \WP_Error('http_request_not_executed', 'User has blocked requests through HTTP.');
            }

            if ($method === 'GET' && str_contains($url, '/content/' . $postId)) {
                $probeAttempts++;
                return new \WP_Error('http_request_failed', self::TRANSPORT_ERROR_MESSAGE);
            }

            return $preempt;
        };
        add_filter('pre_http_request', $filter, 10, 3);

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertWPError($response);
        $this->assertSame(0, $probeAttempts);
        $this->assertStringStartsWith('#500: ', get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * One failed probe marks the API unreachable and stops further transport
     * probes, without gating the 422 adoption path.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_stops_probing_while_the_api_is_marked_unreachable()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $existingContentId = 'effef870-2fbf-41e2-ab92-c68168628e9f';
        $probeAttempts     = 0;

        $firstPostId  = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioStopsProbingWhileTheApiIsMarkedUnreachable First',
        ]);
        $secondPostId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioStopsProbingWhileTheApiIsMarkedUnreachable Second',
        ]);
        $thirdPostId  = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioStopsProbingWhileTheApiIsMarkedUnreachable Third',
        ]);

        $downFilter = function ($preempt, $parsedArgs, $url) use (&$probeAttempts) {
            $method = $parsedArgs['method'] ?? '';

            if ($method === 'POST' && str_ends_with($url, '/content')) {
                return new \WP_Error('http_request_failed', self::TRANSPORT_ERROR_MESSAGE);
            }

            if ($method === 'GET' && str_contains($url, '/content/')) {
                $probeAttempts++;
                return new \WP_Error('http_request_failed', self::TRANSPORT_ERROR_MESSAGE);
            }

            return $preempt;
        };
        add_filter('pre_http_request', $downFilter, 10, 3);

        $this->assertWPError(Client::create_audio($firstPostId));
        $this->assertSame(1, $probeAttempts);

        // A second failure inside the negative-cache window probes nothing.
        $this->assertWPError(Client::create_audio($secondPostId));
        $this->assertSame(1, $probeAttempts);

        remove_filter('pre_http_request', $downFilter);

        // A 422 is the API answering, so adoption must ignore the negative cache.
        $duplicateFilter = $this->add_duplicate_source_id_filter($existingContentId);

        $response = Client::create_audio($thirdPostId);

        remove_filter('pre_http_request', $duplicateFilter);

        $this->assertIsArray($response);
        $this->assertSame($existingContentId, $response['id']);

        foreach ([$firstPostId, $secondPostId, $thirdPostId] as $postId) {
            wp_delete_post($postId, true);
        }

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A record filed under a different source ID — e.g. a legacy numeric content
     * ID that happens to equal this post's ID — must not be adopted.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_does_not_adopt_content_with_a_different_source_id()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioDoesNotAdoptContentWithADifferentSourceId',
        ]);

        $filter = $this->add_create_transport_failure_filter(
            'effef870-2fbf-41e2-ab92-c68168628e9f',
            home_url('/?p=999999'),
            '999999'
        );

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertWPError($response);

        $this->assertStringStartsWith(
            '#500: ',
            get_post_meta($postId, 'beyondwords_error_message', true)
        );

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function create_audio_uses_the_content_request_timeout()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioUsesTheContentRequestTimeout',
        ]);

        $captured = ['timeout' => null];
        $filter   = function ($preempt, $args, $url) use (&$captured) {
            if (($args['method'] ?? '') === 'POST' && str_ends_with($url, '/content')) {
                $captured['timeout'] = $args['timeout'] ?? null;
                return ['response' => ['code' => 500, 'message' => 'Internal Server Error'], 'body' => '', 'headers' => [], 'cookies' => []];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 10, 3);

        Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertSame(Client::CONTENT_REQUEST_TIMEOUT, $captured['timeout']);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A site moved from http to https still owns the content it created before the move.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_adopts_content_stored_under_another_scheme()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $existingContentId = 'effef870-2fbf-41e2-ab92-c68168628e9f';

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioAdoptsContentStoredUnderAnotherScheme',
        ]);

        $otherScheme = str_replace('http://', 'https://', home_url('/?p=' . $postId));
        $this->assertStringStartsWith('https://', $otherScheme);

        $filter = $this->add_duplicate_source_id_filter($existingContentId, $otherScheme);

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertIsArray($response);
        $this->assertSame($existingContentId, $response['id']);
        $this->assertEmpty(get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * Two installs on one project collide on every post ID; see doc/source-id-race.md.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_does_not_adopt_another_sites_content()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioDoesNotAdoptAnotherSitesContent',
        ]);

        $filter = $this->add_duplicate_source_id_filter(
            'effef870-2fbf-41e2-ab92-c68168628e9f',
            'https://another-site.example.com/?p=' . $postId
        );

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertWPError($response);

        $this->assertSame(
            '#422: source_id has already been taken',
            get_post_meta($postId, 'beyondwords_error_message', true)
        );

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A 422 about any other field is a real validation failure, not a collision.
     *
     * @test
     * @group source-id-race
     */
    public function create_audio_ignores_an_unrelated422()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::createAudioIgnoresAnUnrelated422',
        ]);

        $requestedMethods = [];

        $filter = function ($preempt, $args, $url) use (&$requestedMethods) {
            $requestedMethods[] = $args['method'] ?? '';

            if (str_ends_with($url, '/content')) {
                return [
                    'response' => ['code' => 422, 'message' => 'Unprocessable Entity'],
                    'body'     => '{"code":422,"message":"Invalid request body","errors":[{"location":"body","message":"is too short"}]}',
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }

            return $preempt;
        };
        add_filter('pre_http_request', $filter, 10, 3);

        $response = Client::create_audio($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertWPError($response);

        // No lookup was attempted.
        $this->assertSame(['POST'], $requestedMethods);

        $this->assertSame(
            '#422: body is too short',
            get_post_meta($postId, 'beyondwords_error_message', true)
        );

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function update_audio()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::updateAudio',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $response = Client::update_audio($postId);

        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID,  $response['id']);
        $this->assertSame('processed',  $response['status']);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function delete_audio()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::deleteAudio',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $response = Client::delete_audio($postId);

        // Response body is empty for 204 No Content responses
        $this->assertSame([], $response);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function delete_audio_by_ids_returns_an_error_when_ids_missing()
    {
        // A missing project or content ID short-circuits before any HTTP request.
        $apiCalled = false;
        $filter = function ($preempt, $args, $url) use (&$apiCalled) {
            $apiCalled = true;
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        $this->assertWPError(Client::delete_audio_by_ids(false, 'abc-123'));
        $this->assertWPError(Client::delete_audio_by_ids(1234, false));
        $this->assertWPError(Client::delete_audio_by_ids(0, 0));

        remove_filter('pre_http_request', $filter, 1);

        $this->assertFalse($apiCalled, 'No HTTP request should be made when an ID is missing');
    }

    /**
     * @test
     *
     * The deferred trash/delete cron job deletes audio by explicit IDs (the post
     * meta is already gone), using the short DEFAULT_REQUEST_TIMEOUT so it never
     * blocks a request for long.
     */
    public function delete_audio_by_ids_issues_delete_with_short_timeout()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $captured = ['method' => null, 'url' => null, 'timeout' => null];
        $filter = function ($preempt, $args, $url) use (&$captured) {
            if (str_contains((string) $url, '/content/')) {
                $captured['method']  = $args['method'] ?? null;
                $captured['url']     = $url;
                $captured['timeout'] = $args['timeout'] ?? null;
                return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        $response = Client::delete_audio_by_ids(BEYONDWORDS_TESTS_PROJECT_ID, BEYONDWORDS_TESTS_CONTENT_ID);

        remove_filter('pre_http_request', $filter, 1);

        // 204 with an empty body decodes to [].
        $this->assertSame([], $response);
        $this->assertSame('DELETE', $captured['method']);
        $this->assertStringContainsString(
            '/projects/' . BEYONDWORDS_TESTS_PROJECT_ID . '/content/' . BEYONDWORDS_TESTS_CONTENT_ID,
            (string) $captured['url']
        );
        $this->assertSame(Client::DEFAULT_REQUEST_TIMEOUT, $captured['timeout']);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function batch_delete_audio()
    {
        $numPosts = 20;

        $postIds = self::factory()->post->create_many($numPosts, [
            'post_title' => 'ClientTest::batchDeleteAudio %d',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $this->assertWPError(Client::batch_delete_audio($postIds));

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $deleted = Client::batch_delete_audio($postIds);

        $this->assertEquals($deleted, array_values($postIds));

        foreach ($deleted as $postId) {
            wp_delete_post($postId, true);
        }

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group voices
     */
    public function get_languages()
    {
        $response = Client::get_languages();
        $this->assertWPError($response);
        $this->assertSame('Authentication token was not recognized.', $response->get_error_message());

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $response = Client::get_languages();

        $this->assertSame('en_US', $response[32]['code']);
        $this->assertSame('en_GB', $response[34]['code']);
        $this->assertSame('cy_GB', $response[91]['code']);

        $this->assertSame(58, $response[32]['id']);
        $this->assertSame(50, $response[34]['id']);
        $this->assertSame(39, $response[91]['id']);

        $this->assertSame('English', $response[32]['name']);
        $this->assertSame('English', $response[34]['name']);
        $this->assertSame('Welsh',   $response[91]['name']);

        $this->assertSame('American', $response[32]['accent']);
        $this->assertSame('British',  $response[34]['accent']);
        $this->assertSame('Welsh',  $response[91]['accent']);

        $this->assertSame(2517, $response[32]['default_voices']['title']['id']);
        $this->assertSame(3558, $response[34]['default_voices']['title']['id']);
        $this->assertSame(3555, $response[91]['default_voices']['title']['id']);

        $this->assertSame('Ava (Multilingual)',  $response[32]['default_voices']['title']['name']);
        $this->assertSame('Ollie (Multilingual)',  $response[34]['default_voices']['title']['name']);
        $this->assertSame('Ada (Multilingual)', $response[91]['default_voices']['title']['name']);

        $this->assertSame(100,  $response[32]['default_voices']['title']['speaking_rate']);
        $this->assertSame(100,  $response[34]['default_voices']['title']['speaking_rate']);
        $this->assertSame(100, $response[91]['default_voices']['title']['speaking_rate']);

        $this->assertSame(2517, $response[32]['default_voices']['body']['id']);
        $this->assertSame(3558, $response[34]['default_voices']['body']['id']);
        $this->assertSame(3555, $response[91]['default_voices']['body']['id']);

        $this->assertSame('Ava (Multilingual)',  $response[32]['default_voices']['body']['name']);
        $this->assertSame('Ollie (Multilingual)',  $response[34]['default_voices']['body']['name']);
        $this->assertSame('Ada (Multilingual)', $response[91]['default_voices']['body']['name']);

        $this->assertSame(100,  $response[32]['default_voices']['body']['speaking_rate']);
        $this->assertSame(100, $response[34]['default_voices']['body']['speaking_rate']);
        $this->assertSame(100, $response[91]['default_voices']['body']['speaking_rate']);

        $this->assertSame(2517, $response[32]['default_voices']['summary']['id']);
        $this->assertSame(3558, $response[34]['default_voices']['summary']['id']);
        $this->assertSame(3555, $response[91]['default_voices']['summary']['id']);

        $this->assertSame('Ava (Multilingual)',  $response[32]['default_voices']['summary']['name']);
        $this->assertSame('Ollie (Multilingual)',  $response[34]['default_voices']['summary']['name']);
        $this->assertSame('Ada (Multilingual)', $response[91]['default_voices']['summary']['name']);

        $this->assertSame(100, $response[32]['default_voices']['summary']['speaking_rate']);
        $this->assertSame(100, $response[34]['default_voices']['summary']['speaking_rate']);
        $this->assertSame(100, $response[91]['default_voices']['summary']['speaking_rate']);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group voices
     */
    public function get_voices()
    {
        $response = Client::get_voices('en_US');
        $this->assertWPError($response);
        $this->assertSame('Authentication token was not recognized.', $response->get_error_message());

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $response = Client::get_voices('en_US');

        $this->assertSame(3555, $response[0]['id']);
        $this->assertSame(2517, $response[1]['id']);
        $this->assertSame(3558, $response[2]['id']);

        $this->assertSame('Ada (Multilingual)', $response[0]['name']);
        $this->assertSame('Ava (Multilingual)', $response[1]['name']);
        $this->assertSame('Ollie (Multilingual)', $response[2]['name']);

        $this->assertSame(array('code' => 'en_US'), $response[0]['language']);
        $this->assertSame(array('code' => 'en_US'), $response[1]['language']);
        $this->assertSame(array('code' => 'en_US'), $response[2]['language']);

        $this->assertSame(100, $response[0]['speaking_rate']);
        $this->assertSame(100, $response[1]['speaking_rate']);
        $this->assertSame(100, $response[2]['speaking_rate']);
    }

    /**
     * @test
     * @group settings
     */
    public function get_video_settings()
    {
        $response = Client::get_video_settings();
        $this->assertWPError($response);
        $this->assertSame('beyondwords_missing_id', $response->get_error_code());

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $response = Client::get_video_settings();

        $this->assertArrayHasKey('enabled', $response);
        $this->assertArrayHasKey('logo_image_url', $response);
        $this->assertArrayHasKey('logo_image_position', $response);
        $this->assertArrayHasKey('background_color', $response);
        $this->assertArrayHasKey('text_background_color', $response);
        $this->assertArrayHasKey('text_color', $response);
        $this->assertArrayHasKey('text_highlight_color', $response);
        $this->assertArrayHasKey('waveform_color', $response);
        $this->assertArrayHasKey('content_image_enabled', $response);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group settings
     */
    public function get_project()
    {
        $response = Client::get_project();
        $this->assertWPError($response);
        $this->assertSame('beyondwords_missing_id', $response->get_error_code());

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $response = Client::get_project();

        $this->assertSame('en_US', $response['language']);
        $this->assertArrayHasKey('body', $response);
        $this->assertSame(2517, $response['body']['voice']['id']);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group settings
     */
    public function get_summarization_settings_templates()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);

        $response = Client::get_summarization_settings_templates();

        $this->assertIsArray($response);
        $this->assertNotEmpty($response);
        $this->assertArrayHasKey('id', $response[0]);
        $this->assertArrayHasKey('name', $response[0]);

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     * @group settings
     */
    public function get_video_settings_templates()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);

        $response = Client::get_video_settings_templates();

        $this->assertIsArray($response);
        $this->assertNotEmpty($response);
        $this->assertArrayHasKey('id', $response[0]);
        $this->assertArrayHasKey('name', $response[0]);

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     * @group settings
     *
     * A successful editor-dropdown response is cached, so a second call within
     * the TTL is served from the transient and makes no HTTP request.
     */
    public function editor_dropdown_responses_are_cached()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $calls   = 0;
        $counter = function ($preempt, $args, $url) use (&$calls) {
            if (str_contains((string) $url, '/summarization_settings_templates')) {
                $calls++;
            }
            return $preempt; // Pass through — let the mock supply the response.
        };
        add_filter('pre_http_request', $counter, 0, 3);

        $first  = Client::get_summarization_settings_templates();
        $second = Client::get_summarization_settings_templates();

        remove_filter('pre_http_request', $counter, 0);

        $this->assertIsArray($first);
        $this->assertSame($first, $second);
        $this->assertSame(1, $calls, 'Second call should be served from the transient cache');

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group settings
     *
     * Voices is materially slower (~3.7s p95 vs ~250ms), so it has its own longer bound —
     * the short default would abandon cold-cache fetches and negative-cache a blank dropdown.
     */
    public function voices_get_uses_longer_timeout()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $captured = null;
        $filter = function ($preempt, $args, $url) use (&$captured) {
            if (str_contains((string) $url, '/organization/voices')) {
                $captured = $args['timeout'] ?? null;
            }
            return $preempt; // Pass through — let the mock supply the response.
        };
        add_filter('pre_http_request', $filter, 0, 3);

        Client::get_voices('en_US');

        remove_filter('pre_http_request', $filter, 0);

        $this->assertSame(Client::VOICES_REQUEST_TIMEOUT, $captured);
        $this->assertGreaterThan(
            Client::DEFAULT_REQUEST_TIMEOUT,
            Client::VOICES_REQUEST_TIMEOUT,
            'Voices needs a longer bound than every other request'
        );

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group settings
     *
     * A failed fetch is negative-cached for a short TTL, so an unreachable API is probed
     * at most once per interval; the cached call returns the same error, no HTTP.
     */
    public function failed_responses_are_negative_cached()
    {
        // No API key → the mock returns a 401, which is negative-cached.
        $calls   = 0;
        $counter = function ($preempt, $args, $url) use (&$calls) {
            if (str_contains((string) $url, '/summarization_settings_templates')) {
                $calls++;
            }
            return $preempt;
        };
        add_filter('pre_http_request', $counter, 0, 3);

        $first  = Client::get_summarization_settings_templates();
        $second = Client::get_summarization_settings_templates();

        remove_filter('pre_http_request', $counter, 0);

        $this->assertSame(1, $calls, 'A failed response should be negative-cached, so the second call is served from the transient');

        $this->assertWPError($first);
        $this->assertSame('beyondwords_api_error', $first->get_error_code());
        $this->assertSame(401, Client::api_status($first));
        $this->assertSame(424, $first->get_error_data()['status']);
        $this->assertEquals($first, $second, 'The cached failure matches the fetching call');
    }

    /**
     * @test
     * @group settings
     */
    public function failures_without_a_message_get_a_generic_one()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);

        $filter = function ($preempt, $args, $url) {
            if (str_contains((string) $url, '/summarization_settings_templates')) {
                return [
                    'response' => ['code' => 500, 'message' => ''],
                    'body'     => '',
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 10, 3);

        $first  = Client::get_summarization_settings_templates();
        $second = Client::get_summarization_settings_templates();

        remove_filter('pre_http_request', $filter, 10);
        delete_option('beyondwords_api_key');

        $this->assertWPError($first);
        $this->assertSame('The BeyondWords API request failed.', $first->get_error_message());
        $this->assertSame(502, $first->get_error_data()['status']);
        $this->assertEquals($first, $second, 'An empty cached message is still a cached failure');
    }

    /**
     * @test
     * @group settings
     *
     * A 2xx whose body isn't a JSON array is a failure too, not a cached `null`.
     */
    public function non_array_success_bodies_are_failures()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $filter = function ($preempt, $args, $url) {
            if (str_contains((string) $url, '/projects/')) {
                return [
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'body'     => '<html>Gateway</html>',
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 10, 3);

        $response = Client::get_project();

        remove_filter('pre_http_request', $filter, 10);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');

        $this->assertWPError($response);
        $this->assertSame('beyondwords_api_error', $response->get_error_code());
    }

    /**
     * @test
     * @group settings
     *
     * Every request uses the short default timeout — the API responds quickly everywhere
     * (audio generation is async server-side) and VIP caps workers at 3s. Voices excepted.
     */
    public function all_requests_use_the_short_default_timeout()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $timeouts = [];
        $capture  = function ($preempt, $args, $url) use (&$timeouts) {
            $timeouts[(string) $url] = $args['timeout'] ?? null;
            return $preempt;
        };
        add_filter('pre_http_request', $capture, 0, 3);

        Client::get_summarization_settings_templates();      // cached_get
        Client::get_content(BEYONDWORDS_TESTS_CONTENT_ID);   // direct call_api

        remove_filter('pre_http_request', $capture, 0);

        $render_timeout = null;
        $direct_timeout = null;
        foreach ($timeouts as $url => $timeout) {
            if (str_contains($url, '/summarization_settings_templates')) {
                $render_timeout = $timeout;
            } elseif (str_contains($url, '/content/')) {
                $direct_timeout = $timeout;
            }
        }

        $this->assertNotNull($render_timeout, 'Expected a render-path request to be captured');
        $this->assertSame(Client::DEFAULT_REQUEST_TIMEOUT, $render_timeout, 'Render-path GETs use the short default timeout');
        $this->assertSame(Client::DEFAULT_REQUEST_TIMEOUT, $direct_timeout, 'Direct call_api requests share the same short default');
        $this->assertLessThanOrEqual(3, Client::DEFAULT_REQUEST_TIMEOUT, 'DEFAULT_REQUEST_TIMEOUT must stay within VIP guidance (<= 3s)');

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     *
     * 401 when the API key is invalid ("missing" and "wrong" are treated the same).
     */
    public function request_with_invalid_api_key()
    {
        update_option('beyondwords_api_key', 'AN INVALID API KEY');

        $postId = $this->factory->post->create([
            'post_title' => 'ClientTest::callApiWithInvalidApiKey',
        ]);

        $url = Urls::get_api_url() . '/projects/1234/content';

        $response = Client::request('POST', $url, '{"body":"Hello"}', $postId);

        $this->assertSame('beyondwords_api_error', $response->get_error_code());
        $this->assertSame('Authentication token was not recognized.', $response->get_error_message());
        $this->assertSame(401, Client::api_status($response));
        $this->assertSame(424, $response->get_error_data()['status']);

        $error = sprintf(Client::ERROR_FORMAT, 401, 'Authentication token was not recognized.');
        $this->assertSame($error, get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     *
     * Caller-supplied Content-Type wins over the filter-injected default.
     */
    public function request_with_invalid_content_type()
    {
        update_option('beyondwords_api_key', 'AN INVALID API KEY');

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::callApiWithInvalidContentTypeHeader',
        ]);

        $url = Urls::get_api_url() . '/projects/1234/content';

        $response = Client::request('POST', $url, '{"body":"Hello"}', $postId, ['Content-Type' => 'text/html']);

        $this->assertSame(401, Client::api_status($response));

        $error = sprintf(Client::ERROR_FORMAT, 401, 'Authentication token was not recognized.');
        $this->assertSame($error, get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     *
     * Invalid URL which should get error message using is_wp_error().
     */
    public function request_with_invalid_endpoint()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::callApiWithInvalidEndpoint',
        ]);

        $url = Urls::get_api_url() . '/foo/1234/bar';

        $response = Client::request('POST', $url, '{"body":"Hello"}', $postId);

        $this->assertSame(404, Client::api_status($response));

        $this->assertSame('#404: Not Found', get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     *
     * Invalid URL which should get error message using is_wp_error().
     */
    public function request_with_invalid_domain()
    {
        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::callApiWithInvalidDomain',
        ]);

        $response = Client::request('POST', 'http://localhost:5678/foo', '{"body":"Hello"}', $postId);

        $this->assertWPError($response);
        $this->assertSame(0, Client::api_status($response));
        $this->assertSame(502, $response->get_error_data()['status']);

        $errorMessage = get_post_meta($postId, 'beyondwords_error_message', true);

        $this->assertStringStartsWith('#500:', $errorMessage);
        $this->assertStringContainsString(
            'cURL error',
            $errorMessage,
            'Transport WP_Error detail must surface alongside the generic fallback'
        );

        wp_delete_post($postId, true);
    }

    /**
     * @test
     */
    public function request_survives_an_errors_list_of_strings()
    {
        $filter = fn() => [
            'response' => ['code' => 429, 'message' => 'Too Many Requests'],
            'body'     => '{"errors":["Rate limit exceeded"]}',
            'headers'  => [],
            'cookies'  => [],
        ];
        add_filter('pre_http_request', $filter);

        $response = Client::request('GET', Urls::get_api_url() . '/organization/languages');

        remove_filter('pre_http_request', $filter);

        $this->assertWPError($response);
        $this->assertSame('Rate limit exceeded', $response->get_error_message());
        $this->assertSame(424, $response->get_error_data()['status']);
    }

    /**
     * @test
     */
    public function call_api_is_deprecated_and_returns_the_raw_response()
    {
        $this->setExpectedDeprecated('BeyondWords\Api\Client::call_api');

        $filter = fn() => [
            'response' => ['code' => 404, 'message' => 'Not Found'],
            'body'     => '{}',
            'headers'  => [],
            'cookies'  => [],
        ];
        add_filter('pre_http_request', $filter);

        $response = Client::call_api('GET', Urls::get_api_url() . '/projects/1234');

        remove_filter('pre_http_request', $filter);

        $this->assertSame(404, wp_remote_retrieve_response_code($response));
    }

    /**
     * @test
     */
    public function error_message_from_response_includes_wp_error_detail()
    {
        $message = Client::error_message_from_response(
            new \WP_Error('http_request_failed', self::TRANSPORT_ERROR_MESSAGE)
        );

        $this->assertStringContainsString(self::TRANSPORT_ERROR_MESSAGE, $message);
        $this->assertStringContainsString('support@beyondwords.io', $message);
    }

    /**
     * @test
     */
    public function error_message_from_response_coerces_non_string_wp_error_message()
    {
        $message = Client::error_message_from_response(
            new \WP_Error('http_request_failed', ['detail' => 'blocked'])
        );

        $this->assertIsString($message);
        $this->assertStringContainsString('blocked', $message);
    }

    /**
     * @test
     */
    public function error_message_from_response_leaves_an_empty_wp_error_to_the_fallback()
    {
        $this->assertSame(
            '',
            Client::error_message_from_response(new \WP_Error('http_request_failed'))
        );
    }

    /**
     * @test
     *
     * @dataProvider save_error_message_provider
     */
    public function save_error_message(string $message, int $code, string $expect)
    {
        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::error::' . $code,
        ]);

        Client::save_error_message($postId, $message, $code);

        $this->assertEquals($expect, get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);
    }

    public function save_error_message_provider()
    {
        return [
            '401' => [
                'message' => 'Unauthorized',
                'code'    => 401,
                'expect'  => '#401: Unauthorized',
            ],
            '403' => [
                'message' => 'Forbidden',
                'code'    => 403,
                'expect'  => '#403: Forbidden',
            ],
            '500' => [
                'message' => 'Server error',
                'code'    => 500,
                'expect'  => '#500: Server error',
            ],
        ];
    }

    /**
     * @test
     *
     * 404 errors ARE saved for REST_API posts even when the global is CLIENT_SIDE —
     * regression: saveErrorMessage checked the global option instead of post meta.
     */
    public function save_error_message404_for_rest_api_post_when_global_is_client_side()
    {
        update_option('beyondwords_integration_method', 'client-side');

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::saveErrorMessage404ForRestApiPostWhenGlobalIsClientSide',
            'meta_input' => [
                'beyondwords_integration_method' => 'rest-api',
            ],
        ]);

        Client::save_error_message($postId, 'Not Found', 404);

        // Saved: the post's REST_API meta wins over the global CLIENT_SIDE setting.
        $error = get_post_meta($postId, 'beyondwords_error_message', true);
        $this->assertEquals('#404: Not Found', $error);

        wp_delete_post($postId, true);
        delete_option('beyondwords_integration_method');
    }

    /**
     * @test
     *
     * 404 errors are NOT saved for CLIENT_SIDE posts.
     */
    public function save_error_message404_not_saved_for_client_side_post()
    {
        update_option('beyondwords_integration_method', 'rest-api');

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::saveErrorMessage404NotSavedForClientSidePost',
            'meta_input' => [
                'beyondwords_integration_method' => 'client-side',
            ],
        ]);

        Client::save_error_message($postId, 'Not Found', 404);

        // Not saved: the post's CLIENT_SIDE meta wins over the global REST_API setting.
        $error = get_post_meta($postId, 'beyondwords_error_message', true);
        $this->assertEmpty($error);

        wp_delete_post($postId, true);
        delete_option('beyondwords_integration_method');
    }

    /**
     * @test
     *
     * Legacy posts (no integration meta, pre-v6.0) with global=REST_API: 404s ARE saved.
     */
    public function save_error_message404_for_legacy_post_when_global_is_rest_api()
    {
        update_option('beyondwords_integration_method', 'rest-api');

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::saveErrorMessage404ForLegacyPostWhenGlobalIsRestApi',
            'meta_input' => [
                'beyondwords_content_id' => 'legacy-content-123', // Has content from REST API
                // Note: NO beyondwords_integration_method meta
            ],
        ]);

        Client::save_error_message($postId, 'Not Found', 404);

        // Saved: legacy posts fall back to the global setting (REST_API).
        $error = get_post_meta($postId, 'beyondwords_error_message', true);
        $this->assertEquals('#404: Not Found', $error);

        wp_delete_post($postId, true);
        delete_option('beyondwords_integration_method');
    }

    /**
     * @test
     *
     * Legacy posts (no integration meta, pre-v6.0) with global=CLIENT_SIDE: 404s are NOT saved.
     */
    public function save_error_message404_for_legacy_post_when_global_is_client_side()
    {
        update_option('beyondwords_integration_method', 'client-side');

        $postId = self::factory()->post->create([
            'post_title' => 'ClientTest::saveErrorMessage404ForLegacyPostWhenGlobalIsClientSide',
            'meta_input' => [
                'beyondwords_content_id' => 'legacy-content-123', // Has content from REST API
                // Note: NO beyondwords_integration_method meta
            ],
        ]);

        Client::save_error_message($postId, 'Not Found', 404);

        // Not saved: legacy posts fall back to the global setting (CLIENT_SIDE).
        $error = get_post_meta($postId, 'beyondwords_error_message', true);
        $this->assertEmpty($error);

        wp_delete_post($postId, true);
        delete_option('beyondwords_integration_method');
    }

    /**
     * @test
     */
    public function error_message_from_response()
    {
        $response = [
            'body' => wp_json_encode(['message' => 'Foo'])
        ];

        $result = Client::error_message_from_response($response);

        $this->assertEquals('Foo', $result);

        $response = [
            'body' => wp_json_encode(
                ['errors' => [
                [
                    'code' => 500,
                    'message' => 'Foo',
                ],
                [
                    'code' => 501,
                    'message' => 'Bar',
                ],
            ]])
        ];

        $result = Client::error_message_from_response($response);

        $this->assertEquals('500 Foo, 501 Bar', $result);
    }

    /**
     * A non-string `message` field must be coerced to a string rather than
     * thrown from the `: string` return type under strict_types.
     *
     * @test
     * @dataProvider provideNonStringMessages
     */
    public function error_message_from_response_coerces_non_string_message($message, $expected)
    {
        $response = [
            'body' => wp_json_encode(['message' => $message])
        ];

        $result = Client::error_message_from_response($response);

        $this->assertIsString($result);
        $this->assertEquals($expected, $result);
    }

    /**
     * @test
     * @dataProvider provideErrorsShapes
     */
    public function error_message_from_response_handles_any_errors_shape($errors, $expected)
    {
        $response = [
            'response' => ['code' => 429, 'message' => 'Too Many Requests'],
            'body'     => wp_json_encode(['errors' => $errors]),
        ];

        $this->assertSame($expected, Client::error_message_from_response($response));
    }

    public function provideErrorsShapes()
    {
        return [
            'list of strings' => [['Rate limit exceeded'], 'Rate limit exceeded'],
            'string'          => ['Rate limit exceeded', 'Rate limit exceeded'],
            'mixed'           => [[['location' => 'body', 'message' => 'is blank'], 'Slow down'], 'body is blank, Slow down'],
            'nested values'   => [[['message' => ['nested']]], 'Too Many Requests'],
            'empty'           => [[], 'Too Many Requests'],
        ];
    }

    public function provideNonStringMessages()
    {
        return [
            'null'         => [null, 'null'],
            'integer'      => [42, '42'],
            'nested array' => [['detail' => 'Boom'], '{"detail":"Boom"}'],
        ];
    }

    /**
     * @test
     */
    public function get_content_returns_an_error_without_project_id()
    {
        delete_option('beyondwords_project_id');

        $this->assertWPError(Client::get_content('abc-123'));
    }

    /**
     * @test
     */
    public function get_content_returns_an_error_without_content_id()
    {
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $this->assertWPError(Client::get_content(''));

        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function get_content_calls_expected_url()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $captured_url = null;
        // Priority 1 ensures we capture the URL before the mock plugin (priority 10).
        $filter = function ($preempt, $args, $url) use (&$captured_url) {
            $captured_url = $url;
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        $result = Client::get_content(BEYONDWORDS_TESTS_CONTENT_ID);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertIsArray($result);
        $this->assertStringContainsString(
            '/projects/' . BEYONDWORDS_TESTS_PROJECT_ID . '/content/' . BEYONDWORDS_TESTS_CONTENT_ID,
            (string) $captured_url
        );

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * Content IDs are charset-validated before storage, but Client must still defensively
     * rawurlencode() so no value can inject path/query segments into the request.
     *
     * @test
     */
    public function get_content_rawurlencodes_the_content_id()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $captured_url = null;
        $filter = function ($preempt, $args, $url) use (&$captured_url) {
            $captured_url = $url;
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Client::get_content('a/b?c=1');

        remove_filter('pre_http_request', $filter, 1);

        // Percent-encoding keeps the intended /content/<id> shape — no attacker path.
        $this->assertStringContainsString('/content/a%2Fb%3Fc%3D1', (string) $captured_url);
        $this->assertStringNotContainsString('/content/a/b?c=1', (string) $captured_url);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     *
     * A transport-level failure makes request() return a WP_Error; get_content() must
     * surface it (not TypeError) so InspectPanel can degrade to an error response.
     */
    public function get_content_returns_wp_error_on_connection_failure()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        // Priority 1 short-circuits before the mock plugin (priority 10), which
        // respects an earlier WP_Error and passes it straight through.
        $filter = function () {
            return new \WP_Error('http_request_failed', 'cURL error 6: Could not resolve host');
        };
        add_filter('pre_http_request', $filter, 1, 3);

        $result = Client::get_content(BEYONDWORDS_TESTS_CONTENT_ID);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertInstanceOf(\WP_Error::class, $result);
        $this->assertSame('http_request_failed', $result->get_error_code());

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function get_voice_returns_false_without_language_code()
    {
        $this->assertFalse(Client::get_voice(123, false));
    }

    /**
     * @test
     */
    public function get_voice_returns_false_when_no_voices_for_language()
    {
        $filter = function ($preempt, $args, $url) {
            if (str_contains($url, '/voices')) {
                return [
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'body'     => '[]',
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 10, 3);

        $this->assertFalse(Client::get_voice(123, 'en'));

        remove_filter('pre_http_request', $filter, 10);
    }

    /**
     * @test
     */
    public function get_voice_returns_false_when_voices_fail()
    {
        $this->assertWPError(Client::get_voices('en'));
        $this->assertFalse(Client::get_voice(123, 'en'));
    }

    /**
     * @test
     */
    public function get_voice_returns_matching_voice()
    {
        $filter = function ($preempt, $args, $url) {
            if (str_contains($url, '/voices')) {
                return [
                    'response' => ['code' => 200, 'message' => 'OK'],
                    'body'     => wp_json_encode([
                        ['id' => 100, 'name' => 'Alpha'],
                        ['id' => 200, 'name' => 'Beta'],
                    ]),
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 10, 3);

        $voice = Client::get_voice(200, 'en');

        remove_filter('pre_http_request', $filter, 10);

        $this->assertIsArray($voice);
        $this->assertSame('Beta', $voice['name']);
    }

    /**
     * @test
     */
    public function rest_response_keeps_the_upstream_status_but_not_its_body()
    {
        $error = new \WP_Error('beyondwords_api_error', 'Not Found', [
            'status'     => 424,
            'api_status' => 404,
            'body'       => ['code' => 404, 'message' => 'Not Found', 'errors' => [['location' => 'id']]],
        ]);

        $response = Client::rest_response($error);

        $this->assertWPError($response);
        $this->assertSame('beyondwords_api_error', $response->get_error_code());
        $this->assertSame('Not Found', $response->get_error_message());
        $this->assertSame(['status' => 424, 'api_status' => 404], $response->get_error_data());
        $this->assertSame(404, Client::api_status($response));
    }

    /**
     * @test
     */
    public function rest_response_wraps_a_decoded_body_as_a_rest_response()
    {
        $response = Client::rest_response(['id' => 'abc-123']);

        $this->assertInstanceOf(\WP_REST_Response::class, $response);
        $this->assertSame(200, $response->get_status());
        $this->assertSame(['id' => 'abc-123'], $response->get_data());
    }
}
