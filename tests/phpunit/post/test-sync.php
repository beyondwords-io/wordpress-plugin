<?php

declare(strict_types=1);

use BeyondWords\Settings\Fields;
use BeyondWords\Post\Sync;

class SyncTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * @test
     */
    public function init()
    {
        Sync::init();

        $this->assertEquals(99, has_action('init', array(Sync::class, 'register_meta')));
        $this->assertEquals(10, has_action('rest_api_init', array(Sync::class, 'register_rest_meta_visibility')));
        $this->assertEquals(99, has_action('wp_after_insert_post', array(Sync::class, 'on_add_or_update_post')));
        $this->assertEquals(10, has_action('wp_trash_post', array(Sync::class, 'on_trash_post')));
        $this->assertEquals(10, has_action('before_delete_post', array(Sync::class, 'on_delete_post')));
        $this->assertEquals(10, has_action('rest_api_init', array(Sync::class, 'register_rest_fields')));
        $this->assertEquals(10, has_action(Sync::GENERATE_AUDIO_CRON_HOOK, array(Sync::class, 'run_queued_generation')));
        $this->assertEquals(10, has_action(Sync::DELETE_AUDIO_CRON_HOOK, array(Sync::class, 'delete_audio_by_ids')));
        $this->assertEquals(10, has_action('is_protected_meta', array(Sync::class, 'is_protected_meta')));
        $this->assertEquals(10, has_action('get_post_metadata', array(Sync::class, 'get_lang_code_from_json_if_empty')));
    }

    /**
     * @test
     * @dataProvider success_response
     */
    public function meta_generate_audio_will_create_audio($response)
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_type' => 'post',
            'post_title' => 'CoreTest::metaGenerateAudioWillCreateAudio',
            'post_content' => '<p>The body.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        $this->assertNotFalse(Sync::generate_audio_for_post($postId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @dataProvider success_response
     */
    public function meta_content_id_and_meta_project_id_will_update_audio($response)
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = $this->factory->post->create([
            'post_title' => 'CoreTest::metaContentIdAndMetaProjectIdWillUpdateAudio',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $this->assertNotFalse(Sync::generate_audio_for_post($postId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @dataProvider success_response
     */
    public function meta_content_id_and_settings_project_id_will_update_audio($response)
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = $this->factory->post->create([
            'post_title' => 'CoreTest::metaContentIdAndSettingsProjectIdWillUpdateAudio',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $this->assertNotFalse(Sync::generate_audio_for_post($postId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    public function success_response()
    {
        return [
            'success response' => [
                [
                    'id' => BEYONDWORDS_TESTS_CONTENT_ID,
                    'external_id' => 42,
                    'state' => 'unprocessed',
                    'media' => [],
                    'image_url' => '',
                    'deleted' => false,
                    'access_key' => 'abcd9969abcd9969abcd9969abcd9969',
                    'metadata' => [],
                ]
            ],
        ];
    }

    /**
     * @test
     */
    public function empty_post_meta_will_not_create_audio()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::emptyPostMetaWillNotCreateAudio',
        ]);

        $this->assertFalse(Sync::generate_audio_for_post($postId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function missing_project_id_will_not_create_audio()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::missingProjectIdWillNotCreateAudio',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        $this->assertFalse(Sync::generate_audio_for_post($postId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
    }

    /**
     * @test
     */
    public function revision_will_not_create_audio()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::revisionWillNotCreateAudio',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        $revisionId = wp_save_post_revision($postId);

        $this->assertFalse(Sync::generate_audio_for_post($revisionId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group post-statuses
     *
     * @dataProvider should_process_post_status_provider
     */
    public function should_process_post_status($expect, $status)
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        // Add 'my_custom_status' to the list of statuses we process
        $filter = function($statuses) {
            array_push($statuses, 'my_custom_status');
            return array_unique($statuses);
        };

        add_filter('beyondwords_settings_post_statuses', $filter);

        $this->assertEquals($expect, Sync::should_process_post_status($status));

        remove_filter('beyondwords_settings_post_statuses', $filter);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    public function should_process_post_status_provider() {
        return [
            'draft' => [
                'expect' => false,
                'status' => 'draft'
            ],
            'pending' => [
                'expect' => true,
                'status' => 'pending'
            ],
            'publish' => [
                'expect' => true,
                'status' => 'publish'
            ],
            'private' => [
                'expect' => true,
                'status' => 'private'
            ],
            'future'  => [
                'expect' => true,
                'status' => 'future'
            ],
            'trash' => [
                'expect' => false,
                'status' => 'trash'
            ],
            'my_custom_status' => [
                'expect' => true,
                'status' => 'my_custom_status'
            ],
        ];
    }

    /**
     * @test
     *
     * @dataProvider post_statuses_to_exclude_provider
     */
    public function excluded_post_status_will_not_create_audio($status)
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::excludedPostStatusWillNotCreateAudio',
            'post_status' => $status,
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        $this->assertFalse(Sync::generate_audio_for_post($postId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function on_delete_post()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onDeletePost',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        Sync::on_delete_post($postId);

        wp_delete_post($postId, true);

        $this->assertSame('', get_post_meta($postId, 'beyondwords_error_message', true));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_project_id', true));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function on_trash_post()
    {
        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onTrashPost',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        Sync::on_trash_post($postId);

        wp_trash_post($postId);

        $this->assertSame('', get_post_meta($postId, 'beyondwords_error_message', true));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_project_id', true));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     *
     * @dataProvider post_statuses_to_exclude_provider
     */
    public function post_statuses_filter_processes_added_statuses($status)
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::excludePostStatusesFilter',
            'post_status' => $status,
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        // Add $status to the list of statuses we process
        $filter = function($statuses) use ($status) {
            array_push($statuses, $status);
            return array_unique($statuses);
        };

        add_filter('beyondwords_settings_post_statuses', $filter);

        $this->assertNotFalse(Sync::generate_audio_for_post($postId));

        remove_filter('beyondwords_settings_post_statuses', $filter);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     *
     * @dataProvider post_statuses_to_process_provider
     */
    public function post_statuses_filter_excludes_removed_statuses($status)
    {
        // Empty the list of statuses we process
        $filter = function($statuses) {
            return [];
        };

        add_filter('beyondwords_settings_post_statuses', $filter);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::excludePostStatusesFilter',
            'post_status' => $status,
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        $this->assertFalse(Sync::generate_audio_for_post($postId));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');

        remove_filter('beyondwords_settings_post_statuses', $filter);
    }

    public function post_statuses_to_process_provider() {
        return [
            'pending' => ['pending'],
            'publish' => ['publish'],
            'private' => ['private'],
            'future'  => ['future'],
        ];
    }

    public function post_statuses_to_exclude_provider() {
        return [
            'draft' => ['draft'],
            'trash' => ['trash'],
            'my_custom_status' => ['my_custom_status'],
        ];
    }

    /**
     * @test
     *
     * @dataProvider generate_audio_for_post_preserves_integration_method_custom_field_provider
     */
    public function generate_audio_for_post_preserves_integration_method_custom_field($expect, $optionValue, $metaInput)
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);
        update_option('beyondwords_integration_method', $optionValue);

        $postId = self::factory()->post->create([
            'meta_input' => $metaInput,
        ]);

        $this->assertNotFalse(Sync::generate_audio_for_post($postId));
        $this->assertEquals($expect, get_post_meta($postId, 'beyondwords_integration_method', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
        delete_option('beyondwords_integration_method');
    }

    public function generate_audio_for_post_preserves_integration_method_custom_field_provider() {
        return [
            'Sets rest-api custom field' => [
                'expect'       => 'rest-api',
                'option_value' => 'rest-api',
                'meta_input'   => [
                    'beyondwords_generate_audio' => '1',
                ],
            ],
            'Preserves rest-api custom field' => [
                'expect'       => 'rest-api',
                'option_value' => 'client-side',
                'meta_input'   => [
                    'beyondwords_generate_audio' => '1',
                    'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                    'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
                    'beyondwords_integration_method' => 'rest-api',
                ],
            ],
            'Sets client-side custom field' => [
                'expect'       => 'client-side',
                'option_value' => 'client-side',
                'meta_input'   => [
                    'beyondwords_generate_audio' => '1',
                ],
            ],
            'Preserves client-side custom field' => [
                'expect'       => 'client-side',
                'option_value' => 'rest-api',
                'meta_input'   => [
                    'beyondwords_generate_audio' => '1',
                    'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                    'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
                    'beyondwords_integration_method' => 'client-side',
                ],
            ],
        ];
    }

    /**
     * @test
     * @dataProvider process_response_provider
     */
    public function process_response($response, $projectId, $contentId, $language, $bodyVoiceId) {
        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::processResponse',
        ]);

        Sync::process_response($response, BEYONDWORDS_TESTS_PROJECT_ID, $postId);

        $this->assertSame($projectId, get_post_meta($postId, 'beyondwords_project_id', true));
        $this->assertSame($contentId, get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertSame($language, get_post_meta($postId, 'beyondwords_language_code', true));
        $this->assertSame($bodyVoiceId, get_post_meta($postId, 'beyondwords_body_voice_id', true));

        // `language`/`body_voice_id` are not copied back from the response — those keys
        // hold the editor's explicit choices, which project defaults must not overwrite.

        // Deprecated keys are no longer copied from the API response.
        $this->assertSame('', get_post_meta($postId, 'beyondwords_summary_voice_id', true));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_title_voice_id', true));

        wp_delete_post($postId, true);
    }

    public function process_response_provider() {
        return [
            'Response includes Content ID' => [
                'response' => [
                    'id'               => BEYONDWORDS_TESTS_CONTENT_ID,
                    'language'         => 'en_US',
                    'summary_voice_id' => '3555',
                    'title_voice_id'   => '2517',
                    'body_voice_id'    => '3558',
                ],
                'projectId'    => BEYONDWORDS_TESTS_PROJECT_ID,
                'contentId'    => BEYONDWORDS_TESTS_CONTENT_ID,
                'language'     => '',
                'bodyVoiceId'  => '',
            ],
            'Response is not an array' => [
                'response'    => new StdClass(),
                'projectId'   => '',
                'contentId'   => '',
                'language'    => '',
                'bodyVoiceId' => '',
            ],
        ];
    }

    /**
     * @test
     */
    public function register_meta()
    {
        Sync::register_meta();

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::registerMeta',
            'meta_input' => [
                'beyondwords_generate_audio'        => 'beyondwords_generate_audio',
                'beyondwords_disabled'              => 'beyondwords_disabled',
                'beyondwords_error_message'         => 'beyondwords_error_message',
                // Content ID is charset-validated on save (Meta::sanitize_content_id),
                // so it needs a valid value here rather than the meta-key placeholder.
                'beyondwords_content_id'            => BEYONDWORDS_TESTS_CONTENT_ID,
                'beyondwords_podcast_id'            => 'beyondwords_podcast_id',
                'beyondwords_preview_token'         => 'beyondwords_preview_token',
                'beyondwords_project_id'            => 'beyondwords_project_id',
                'speechkit_info'                    => 'speechkit_info',
                'speechkit_response'                => 'speechkit_response',
                'speechkit_retries'                 => 'speechkit_retries',
                'speechkit_status'                  => 'speechkit_status',
                '_speechkit_link'                   => '_speechkit_link',
                '_speechkit_text'                   => '_speechkit_text',
            ],
        ]);

        $meta = get_registered_metadata('post', $postId);

        $this->assertArrayHasKey('beyondwords_generate_audio', $meta);
        $this->assertSame('beyondwords_generate_audio', get_post_meta($postId, 'beyondwords_generate_audio', true));

        $this->assertArrayHasKey('beyondwords_disabled', $meta);
        $this->assertSame('beyondwords_disabled', get_post_meta($postId, 'beyondwords_disabled', true));

        $this->assertArrayHasKey('beyondwords_error_message', $meta);
        $this->assertSame('beyondwords_error_message', get_post_meta($postId, 'beyondwords_error_message', true));

        $this->assertArrayHasKey('beyondwords_content_id', $meta);
        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));

        $this->assertArrayHasKey('beyondwords_podcast_id', $meta);
        $this->assertSame('beyondwords_podcast_id', get_post_meta($postId, 'beyondwords_podcast_id', true));

        $this->assertArrayHasKey('beyondwords_preview_token', $meta);
        $this->assertSame('beyondwords_preview_token', get_post_meta($postId, 'beyondwords_preview_token', true));

        $this->assertArrayHasKey('beyondwords_project_id', $meta);
        $this->assertSame('beyondwords_project_id', get_post_meta($postId, 'beyondwords_project_id', true));

        $this->assertArrayHasKey('speechkit_info', $meta);
        $this->assertSame('speechkit_info', get_post_meta($postId, 'speechkit_info', true));

        $this->assertArrayHasKey('speechkit_response', $meta);
        $this->assertSame('speechkit_response', get_post_meta($postId, 'speechkit_response', true));

        $this->assertArrayHasKey('speechkit_retries', $meta);
        $this->assertSame('speechkit_retries', get_post_meta($postId, 'speechkit_retries', true));

        $this->assertArrayHasKey('speechkit_status', $meta);
        $this->assertSame('speechkit_status', get_post_meta($postId, 'speechkit_status', true));

        $this->assertArrayHasKey('_speechkit_link', $meta);
        $this->assertSame('_speechkit_link', get_post_meta($postId, '_speechkit_link', true));

        $this->assertArrayHasKey('_speechkit_text', $meta);
        $this->assertSame('_speechkit_text', get_post_meta($postId, '_speechkit_text', true));

        wp_delete_post($postId, true);
    }

    /**
     * Meta with `show_in_rest` is readable by anyone in the `view` context (no capability
     * check) — secrets stay unregistered or stripped publicly; `edit` context keeps them.
     *
     * @test
     */
    public function register_meta_does_not_expose_private_meta_to_the_public()
    {
        global $wp_rest_server;
        $server = $wp_rest_server = new \WP_REST_Server;
        do_action('rest_api_init');

        Sync::register_meta();
        Sync::register_rest_meta_visibility();

        $postId = self::factory()->post->create([
            'post_type'   => 'post',
            'post_status' => 'publish',
            'post_title'  => 'SyncTest::register_meta_does_not_expose_private_meta_to_the_public',
            'meta_input'  => [
                // Sensitive keys the block editor needs (edit context only).
                'beyondwords_error_message' => 'Internal API error message',
                'beyondwords_preview_token' => 'secret-preview-token',
                'speechkit_error_message'   => 'Legacy internal error message',
                '_speechkit_link'           => 'https://example.com/a/12345',
                // Secret / internal keys the editor never reads over REST.
                'speechkit_access_key'      => 'legacy-per-post-secret-access-key',
                '_speechkit_text'           => 'Legacy article text',
                'speechkit_status'          => 'processed',
                // Non-sensitive keys that stay publicly readable.
                'beyondwords_content_id'    => '12345',
                'speechkit_project_id'      => '67890',
            ],
        ]);

        // --- Anonymous `view` request (the vulnerable path). ---
        wp_set_current_user(0);
        $response = $server->dispatch(new \WP_REST_Request('GET', "/wp/v2/posts/{$postId}"));
        $this->assertSame(200, $response->get_status());
        $meta = $response->get_data()['meta'];

        // Sensitive keys are registered for REST but hidden from the public.
        $this->assertArrayNotHasKey('beyondwords_error_message', $meta);
        $this->assertArrayNotHasKey('beyondwords_preview_token', $meta);
        $this->assertArrayNotHasKey('speechkit_error_message', $meta);
        $this->assertArrayNotHasKey('_speechkit_link', $meta);

        // Secret / internal keys are never registered for REST at all.
        $this->assertArrayNotHasKey('speechkit_access_key', $meta);
        $this->assertArrayNotHasKey('_speechkit_text', $meta);
        $this->assertArrayNotHasKey('speechkit_status', $meta);

        // Non-sensitive keys remain publicly readable (e.g. for headless use).
        $this->assertArrayHasKey('beyondwords_content_id', $meta);
        $this->assertSame('12345', $meta['beyondwords_content_id']);
        $this->assertArrayHasKey('speechkit_project_id', $meta);
        $this->assertSame('67890', $meta['speechkit_project_id']);

        // --- Authenticated `edit` request (the block editor). ---
        $editorId = self::factory()->user->create(['role' => 'editor']);
        wp_set_current_user($editorId);

        $request = new \WP_REST_Request('GET', "/wp/v2/posts/{$postId}");
        $request->set_param('context', 'edit');
        $response = $server->dispatch($request);
        $this->assertSame(200, $response->get_status());
        $meta = $response->get_data()['meta'];

        // The editor still sees the sensitive keys it needs to render the UI.
        $this->assertArrayHasKey('beyondwords_error_message', $meta);
        $this->assertSame('Internal API error message', $meta['beyondwords_error_message']);
        $this->assertArrayHasKey('beyondwords_preview_token', $meta);
        $this->assertSame('secret-preview-token', $meta['beyondwords_preview_token']);
        $this->assertArrayHasKey('speechkit_error_message', $meta);
        $this->assertArrayHasKey('_speechkit_link', $meta);

        // But the secret access key is never exposed, even to editors.
        $this->assertArrayNotHasKey('speechkit_access_key', $meta);

        // Reset the current user before deleting it so the global doesn't point at a missing row.
        wp_set_current_user(0);
        wp_delete_user($editorId);
        wp_delete_post($postId, true);
    }

    /**
     * The block editor echoes the whole meta object on save; see doc/rest-meta-visibility.md.
     *
     * @test
     */
    public function rest_save_succeeds_with_legacy_non_scalar_meta()
    {
        global $wp_rest_server, $wpdb;
        $server = $wp_rest_server = new \WP_REST_Server;
        do_action('rest_api_init');

        Sync::register_meta();

        $editorId = self::factory()->user->create(['role' => 'editor']);
        wp_set_current_user($editorId);

        $postId = self::factory()->post->create([
            'post_title'  => 'SyncTest::rest_save_succeeds_with_legacy_non_scalar_meta',
            'post_author' => $editorId,
            'meta_input'  => [
                'beyondwords_error_message' => 'Stale error',
            ],
        ]);

        $wpdb->insert(
            $wpdb->postmeta,
            [
                'post_id'    => $postId,
                'meta_key'   => 'speechkit_error_message',
                'meta_value' => serialize(['error' => 'Legacy SpeechKit error']),
            ]
        );
        wp_cache_delete($postId, 'post_meta');

        $get = new \WP_REST_Request('GET', "/wp/v2/posts/{$postId}");
        $get->set_param('context', 'edit');
        $meta = $server->dispatch($get)->get_data()['meta'];
        $this->assertSame('', $meta['speechkit_error_message']);
        $this->assertSame('Stale error', $meta['beyondwords_error_message']);

        // What the block editor sends: the full meta object plus the edit, as JSON.
        $meta['beyondwords_output'] = 'video';

        $request = new \WP_REST_Request('POST', "/wp/v2/posts/{$postId}");
        $request->set_header('content-type', 'application/json');
        $request->set_body(wp_json_encode(['meta' => $meta]));
        $response = $server->dispatch($request);

        $this->assertSame(200, $response->get_status());
        $this->assertSame('video', get_post_meta($postId, 'beyondwords_output', true));
        $this->assertSame('', get_post_meta($postId, 'speechkit_error_message', true));
        $this->assertSame('Stale error', get_post_meta($postId, 'beyondwords_error_message', true));

        wp_set_current_user(0);
        wp_delete_user($editorId);
        wp_delete_post($postId, true);
    }

    /**
     * @test
     * @dataProvider prepare_rest_meta_value_provider
     */
    public function prepare_rest_meta_value($expect, $value)
    {
        $this->assertSame($expect, Sync::prepare_rest_meta_value($value));
    }

    public function prepare_rest_meta_value_provider()
    {
        return [
            'string'      => ['abc', 'abc'],
            'empty'       => ['', ''],
            'markup kept' => ['<b>x</b>', '<b>x</b>'],
            'array'       => ['', ['error' => 'x']],
            'object'      => ['', new \WP_Error('x', 'y')],
            'null'        => ['', null],
            'integer'     => ['5', 5],
            'float'       => ['1.5', 1.5],
            'true'        => ['1', true],
            'false'       => ['', false],
        ];
    }

    /**
     * beyondwords_content_id has a strict sanitize callback so the REST write path can't
     * persist a Content ID that injects URL path/query segments (Meta::sanitize_content_id).
     *
     * @test
     */
    public function register_meta_sanitizes_content_id_on_write()
    {
        Sync::register_meta();

        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::registerMetaSanitizesContentIdOnWrite',
        ]);

        // A crafted value with URL path/query characters is blanked on save.
        update_post_meta($postId, 'beyondwords_content_id', 'x/../../projects/999/content/abc?force=1');
        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));

        // A legitimate UUID Content ID is stored unchanged.
        update_post_meta($postId, 'beyondwords_content_id', BEYONDWORDS_TESTS_CONTENT_ID);
        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));

        wp_delete_post($postId, true);
    }

    function remove_delete_actions($core) {
        remove_action('before_delete_post', array($core, 'onDeletePost'));
    }

    /**
     * @test
     * @dataProvider is_protected_meta_provider
     */
    public function is_protected_meta($expect, $protected, $metaKey)
    {
        $this->assertSame($expect, Sync::is_protected_meta($protected, $metaKey));
    }

    public function is_protected_meta_provider()
    {
        return [
            'BeyondWords meta key with protected=true' => [
                'expect' => true,
                'protected' => true,
                'metaKey' => 'beyondwords_project_id',
            ],
            'BeyondWords meta key with protected=false' => [
                'expect' => true,
                'protected' => false,
                'metaKey' => 'beyondwords_content_id',
            ],
            'BeyondWords meta key with protected=null' => [
                'expect' => true,
                'protected' => null,
                'metaKey' => 'beyondwords_generate_audio',
            ],
            'Deprecated meta key with protected=null' => [
                'expect' => true,
                'protected' => null,
                'metaKey' => 'speechkit_status',
            ],
            'Non-BeyondWords meta key with protected=true' => [
                'expect' => true,
                'protected' => true,
                'metaKey' => 'some_other_meta_key',
            ],
            'Non-BeyondWords meta key with protected=false' => [
                'expect' => false,
                'protected' => false,
                'metaKey' => 'some_other_meta_key',
            ],
            'Non-BeyondWords meta key with protected=null' => [
                'expect' => false,
                'protected' => null,
                'metaKey' => 'wp_persisted_preferences',
            ],
            'Null meta key with protected=true' => [
                'expect' => true,
                'protected' => true,
                'metaKey' => null,
            ],
            'Null meta key with protected=false' => [
                'expect' => false,
                'protected' => false,
                'metaKey' => null,
            ],
            'Null meta key with protected=null' => [
                'expect' => false,
                'protected' => null,
                'metaKey' => null,
            ],
        ];
    }

    /**
     * @test
     * @dataProvider lang_codes
     */
    public function get_lang_code_from_json_if_empty($language_id, $language_code) {
        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::getLangCodeFromJsonIfEmpty',
            'meta_input' => [
                'beyondwords_language_id' => $language_id,
            ],
        ]);

        $this->assertSame('foo', Sync::get_lang_code_from_json_if_empty('foo', $postId, 'beyondwords_language_foo', true));
        $this->assertSame('bar', Sync::get_lang_code_from_json_if_empty('bar', $postId, 'beyondwords_language_code', true));
        $this->assertSame(["$language_code"], Sync::get_lang_code_from_json_if_empty('', $postId, 'beyondwords_language_code', true));
    }

    /**
     * @test
     */
    public function get_lang_code_from_json_if_empty_handles_null_meta_key() {
        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::getLangCodeFromJsonIfEmptyHandlesNullMetaKey',
            'meta_input' => [
                'beyondwords_language_id' => '50',
            ],
        ]);

        // A null meta_key (get_post_meta without a key) must return the value unchanged.
        $this->assertNull(Sync::get_lang_code_from_json_if_empty(null, $postId, null));
        $this->assertSame('foo', Sync::get_lang_code_from_json_if_empty('foo', $postId, null));
        $this->assertSame(['bar'], Sync::get_lang_code_from_json_if_empty(['bar'], $postId, null));

        wp_delete_post($postId, true);
    }

    public function lang_codes()
    {
        return [
            'en_GB' => [
                'language_id' => "50",
                'language_code' => "en_GB",
            ],
            'en_US' => [
                'language_id' => "58",
                'language_code' => "en_US",
            ],
            'ar_SA' => [
                'language_id' => "10",
                'language_code' => "ar_SA",
            ],
            'zh_CN_shandong' => [
                'language_id' => "273",
                'language_code' => "zh_CN_shandong",
            ],
            'zh_CN_liaoning' => [
                'language_id' => "269",
                'language_code' => "zh_CN_liaoning",
            ],
            'zh_TW' => [
                'language_id' => "234",
                'language_code' => "zh_TW",
            ],
        ];
    }

    /**
     * @test
     * @group generateAudio
     * @dataProvider should_generate_audio_for_post_provider
     */
    public function should_generate_audio_for_post($expect, $post_status, $meta_input) {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::shouldGenerateAudioForPost',
            'post_status' => $post_status,
            'meta_input' => $meta_input,
        ]);

        $this->assertSame($expect, Sync::should_generate_audio_for_post($postId));

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');

        wp_delete_post($postId, true);
    }

    public function should_generate_audio_for_post_provider()
    {
        return [
            'no post meta' => [
                'expect' => false,
                'post_status' => 'publish',
                'meta_input' => [],
            ],
            'beyondwords_generate_audio = ""' => [
                'expect' => false,
                'post_status' => 'publish',
                'meta_input' => [
                    'beyondwords_generate_audio' => '',
                ],
            ],
            'beyondwords_generate_audio = 0' => [
                'expect' => false,
                'post_status' => 'publish',
                'meta_input' => [
                    'beyondwords_generate_audio' => '0',
                ],
            ],
            'beyondwords_generate_audio = 1' => [
                'expect' => true,
                'post_status' => 'publish',
                'meta_input' => [
                    'beyondwords_generate_audio' => '1',
                ],
            ],
            'draft' => [
                'expect' => false,
                'post_status' => 'draft',
                'meta_input' => [
                    'beyondwords_generate_audio' => '1',
                ],
            ],
            'trash' => [
                'expect' => false,
                'post_status' => 'trash',
                'meta_input' => [
                    'beyondwords_generate_audio' => '1',
                ],
            ],
            // Legacy key only — must still be honoured (migrated on read).
            'legacy speechkit_generate_audio = 1' => [
                'expect' => true,
                'post_status' => 'publish',
                'meta_input' => [
                    'speechkit_generate_audio' => '1',
                ],
            ],
            'legacy speechkit_generate_audio = 0' => [
                'expect' => false,
                'post_status' => 'publish',
                'meta_input' => [
                    'speechkit_generate_audio' => '0',
                ],
            ],
        ];
    }

    /**
     * @test
     * @group deduplication
     */
    public function on_add_or_update_post_skips_meta_box_loader_request()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onAddOrUpdatePostSkipsMetaBoxLoaderRequest',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        $hadMetaBoxLoader = isset($_REQUEST['meta-box-loader']);
        $originalMetaBoxLoader = $hadMetaBoxLoader ? $_REQUEST['meta-box-loader'] : null;

        try {
            // Simulate Gutenberg's meta box compat request
            $_REQUEST['meta-box-loader'] = '1';

            $result = Sync::on_add_or_update_post($postId);

            $this->assertFalse($result);
        } finally {
            if ($hadMetaBoxLoader) {
                $_REQUEST['meta-box-loader'] = $originalMetaBoxLoader;
            } else {
                unset($_REQUEST['meta-box-loader']);
            }
        }

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group deduplication
     */
    public function on_add_or_update_post_runs_without_meta_box_loader()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onAddOrUpdatePostRunsWithoutMetaBoxLoader',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        $hadMetaBoxLoader = isset($_REQUEST['meta-box-loader']);
        $originalMetaBoxLoader = $hadMetaBoxLoader ? $_REQUEST['meta-box-loader'] : null;

        try {
            unset($_REQUEST['meta-box-loader']);

            $result = Sync::on_add_or_update_post($postId);

            $this->assertTrue($result);
        } finally {
            if ($hadMetaBoxLoader) {
                $_REQUEST['meta-box-loader'] = $originalMetaBoxLoader;
            } else {
                unset($_REQUEST['meta-box-loader']);
            }
        }

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group delete
     */
    public function on_delete_post_skips_revisions()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onDeletePostSkipsRevisions',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $revisionId = wp_save_post_revision($postId);

        // Spy on HTTP — if deleteAudio fires, this records it.
        $apiCalled = false;
        $filter = function () use (&$apiCalled) {
            $apiCalled = true;
            return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::on_delete_post($revisionId);

        remove_filter('pre_http_request', $filter);

        // Revisions are skipped, so no API call should have been made.
        $this->assertFalse($apiCalled);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group delete
     */
    public function on_delete_post_skips_posts_without_content()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        // Post with no BeyondWords meta (e.g. a Jetpack sitemap post, auto-draft, etc.)
        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onDeletePostSkipsPostsWithoutContent',
        ]);

        $apiCalled = false;
        $filter = function () use (&$apiCalled) {
            $apiCalled = true;
            return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::on_delete_post($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertFalse($apiCalled);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group trash
     */
    public function on_trash_post_skips_revisions()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onTrashPostSkipsRevisions',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $revisionId = wp_save_post_revision($postId);

        $apiCalled = false;
        $filter = function () use (&$apiCalled) {
            $apiCalled = true;
            return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::on_trash_post($revisionId);

        remove_filter('pre_http_request', $filter);

        $this->assertFalse($apiCalled);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group trash
     */
    public function on_trash_post_skips_posts_without_content()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onTrashPostSkipsPostsWithoutContent',
        ]);

        $apiCalled = false;
        $filter = function () use (&$apiCalled) {
            $apiCalled = true;
            return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::on_trash_post($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertFalse($apiCalled);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group 404-recovery
     */
    public function generate_audio_for_post_recovers_from404()
    {
        $staleContentId = '00000000-0000-0000-0000-000000000000';

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::generateAudioForPostRecoversFrom404',
            'post_content' => '<p>Test content for 404 recovery.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => $staleContentId,
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $filter = $this->add_not_found_filter($staleContentId, ['PUT']);

        $response = Sync::generate_audio_for_post($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertIsArray($response);
        $this->assertArrayHasKey('id', $response);

        $newContentId = get_post_meta($postId, 'beyondwords_content_id', true);
        $this->assertNotEmpty($newContentId);
        $this->assertNotEquals($staleContentId, $newContentId);

        $this->assertEmpty(get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group 404-recovery
     */
    public function generate_audio_for_post_clears_legacy_ids_on404()
    {
        $staleContentId = '00000000-0000-0000-0000-000000000000';

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::generateAudioForPostClearsLegacyIdsOn404',
            'post_content' => '<p>Test content.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => $staleContentId,
                'beyondwords_podcast_id' => 'stale-podcast-id',
                'speechkit_podcast_id' => 'stale-speechkit-id',
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $filter = $this->add_not_found_filter($staleContentId, ['PUT']);

        Sync::generate_audio_for_post($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertEmpty(get_post_meta($postId, 'beyondwords_podcast_id', true));
        $this->assertEmpty(get_post_meta($postId, 'speechkit_podcast_id', true));

        $newContentId = get_post_meta($postId, 'beyondwords_content_id', true);
        $this->assertNotEmpty($newContentId);
        $this->assertNotEquals($staleContentId, $newContentId);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * End-to-end cover for the reported bug; see doc/source-id-race.md.
     *
     * @test
     * @group source-id-race
     */
    public function generate_audio_for_post_recovers_from_duplicate_source_id()
    {
        $existingContentId = 'effef870-2fbf-41e2-ab92-c68168628e9f';

        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::generateAudioForPostRecoversFromDuplicateSourceId',
            'post_content' => '<p>Test content for source_id recovery.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $filter = $this->add_duplicate_source_id_filter($existingContentId);

        $response = Sync::generate_audio_for_post($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertIsArray($response);
        $this->assertSame($existingContentId, get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertSame('a-preview-token', get_post_meta($postId, 'beyondwords_preview_token', true));
        $this->assertEmpty(get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A create lost to a transport failure still ends with the content attached.
     *
     * @test
     * @group source-id-race
     */
    public function generate_audio_for_post_recovers_from_transport_failure()
    {
        $existingContentId = 'effef870-2fbf-41e2-ab92-c68168628e9f';

        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::generateAudioForPostRecoversFromTransportFailure',
            'post_content' => '<p>Test content for transport recovery.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $filter = $this->add_create_transport_failure_filter($existingContentId);

        $response = Sync::generate_audio_for_post($postId);

        remove_filter('pre_http_request', $filter);

        $this->assertIsArray($response);
        $this->assertSame($existingContentId, get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertSame('a-preview-token', get_post_meta($postId, 'beyondwords_preview_token', true));
        $this->assertEmpty(get_post_meta($postId, 'beyondwords_error_message', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group source-id-race
     */
    public function generate_audio_for_post_skips_create_while_the_lock_is_held()
    {
        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::generateAudioForPostSkipsCreateWhileTheLockIsHeld',
            'post_content' => '<p>Test content.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
                Sync::CREATE_LOCK_META_KEY => (string) time(),
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $requested = false;
        $filter = function ($preempt, $args, $url) use (&$requested) {
            $requested = true;
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        $this->assertFalse(Sync::generate_audio_for_post($postId));

        remove_filter('pre_http_request', $filter, 1);

        $this->assertFalse($requested);
        $this->assertEmpty(get_post_meta($postId, 'beyondwords_content_id', true));

        // The holder's lock is left for the holder to release.
        $this->assertNotEmpty(get_post_meta($postId, Sync::CREATE_LOCK_META_KEY, true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A request that dies mid-create must not lock the post out of audio forever.
     *
     * @test
     * @group source-id-race
     */
    public function generate_audio_for_post_steals_an_abandoned_create_lock()
    {
        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::generateAudioForPostStealsAnAbandonedCreateLock',
            'post_content' => '<p>Test content.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
                Sync::CREATE_LOCK_META_KEY => (string) (time() - Sync::CREATE_LOCK_TIMEOUT - 1),
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $this->assertIsArray(Sync::generate_audio_for_post($postId));

        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertEmpty(get_post_meta($postId, Sync::CREATE_LOCK_META_KEY, true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group source-id-race
     */
    public function generate_audio_for_post_releases_the_create_lock()
    {
        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::generateAudioForPostReleasesTheCreateLock',
            'post_content' => '<p>Test content.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        Sync::generate_audio_for_post($postId);

        $this->assertEmpty(get_post_meta($postId, Sync::CREATE_LOCK_META_KEY, true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * A request arriving after the lock lifted but before the write would create again.
     *
     * @test
     * @group source-id-race
     */
    public function generate_audio_for_post_stores_the_content_id_before_releasing_the_lock()
    {
        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::generateAudioForPostStoresTheContentIdBeforeReleasingTheLock',
            'post_content' => '<p>Test content.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $lockHeldAtWrite = null;

        $observer = function ($metaId, $objectId, $metaKey) use ($postId, &$lockHeldAtWrite) {
            if ($objectId === $postId && $metaKey === 'beyondwords_content_id') {
                $lockHeldAtWrite = (bool) get_post_meta($postId, Sync::CREATE_LOCK_META_KEY, true);
            }
        };
        add_action('added_post_meta', $observer, 10, 3);
        add_action('updated_post_meta', $observer, 10, 3);

        Sync::generate_audio_for_post($postId);

        remove_action('added_post_meta', $observer, 10);
        remove_action('updated_post_meta', $observer, 10);

        $this->assertTrue($lockHeldAtWrite, 'The content ID was stored after the lock was released.');
        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * The winner finishes between this request's content-ID read and it taking the lock.
     *
     * @test
     * @group source-id-race
     */
    public function generate_audio_for_post_skips_create_when_content_appeared_under_the_lock()
    {
        global $wpdb;

        $postId = self::factory()->post->create([
            'post_title' => 'SyncTest::generateAudioForPostSkipsCreateWhenContentAppearedUnderTheLock',
            'post_content' => '<p>Test content.</p>',
            'meta_input' => [
                'beyondwords_generate_audio' => '1',
                // Pre-set so generate_audio_for_post()'s own write can't flush the cache.
                'beyondwords_integration_method' => Fields::INTEGRATION_REST_API,
            ],
        ]);

        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        // Prime the meta cache, then write behind it.
        get_post_meta($postId, 'beyondwords_content_id', true);

        $wpdb->insert(
            $wpdb->postmeta,
            [
                'post_id'    => $postId,
                'meta_key'   => 'beyondwords_content_id',
                'meta_value' => BEYONDWORDS_TESTS_CONTENT_ID,
            ]
        );

        $requested = false;
        $filter = function ($preempt, $args, $url) use (&$requested) {
            $requested = true;
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        $this->assertFalse(Sync::generate_audio_for_post($postId));

        remove_filter('pre_http_request', $filter, 1);

        $this->assertFalse($requested);
        $this->assertEmpty(get_post_meta($postId, Sync::CREATE_LOCK_META_KEY, true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function delete_audio_for_post_delegates_to_api_client()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $captured_method = null;
        $filter = function ($preempt, $args, $url) use (&$captured_method) {
            if (str_contains($url, '/content/')) {
                $captured_method = $args['method'] ?? null;
                return [
                    'response' => ['code' => 204, 'message' => 'No Content'],
                    'body'     => '',
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::delete_audio_for_post($postId);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertSame('DELETE', $captured_method);

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function batch_delete_audio_for_posts_delegates_to_api_client()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postIds = [];
        for ($i = 0; $i < 2; $i++) {
            $postIds[] = self::factory()->post->create([
                'meta_input' => [
                    'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                    'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
                ],
            ]);
        }

        $hit = false;
        $filter = function ($preempt, $args, $url) use (&$hit) {
            if (str_contains($url, '/content')) {
                $hit = true;
                return [
                    'response' => ['code' => 204, 'message' => 'No Content'],
                    'body'     => '',
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::batch_delete_audio_for_posts($postIds);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertTrue($hit, 'batch_delete should issue an HTTP request to /content');

        foreach ($postIds as $id) {
            wp_delete_post($id, true);
        }

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function is_async_generation_enabled_defaults_to_false_off_vip()
    {
        // The test environment has none of the VIP cron symbols.
        $this->assertFalse(Sync::is_async_generation_enabled());

        // …but the filter can force it on.
        add_filter('beyondwords_async_generate_audio', '__return_true');
        $this->assertTrue(Sync::is_async_generation_enabled());
        remove_filter('beyondwords_async_generate_audio', '__return_true');
    }

    /**
     * @test
     */
    public function on_add_or_update_post_runs_synchronously_off_vip()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_status' => 'publish',
            'meta_input'  => ['beyondwords_generate_audio' => '1'],
        ]);

        // No async → the API runs inline and the content ID lands immediately.
        Sync::on_add_or_update_post($postId);

        $this->assertFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));
        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function on_add_or_update_post_defers_to_cron_when_async_enabled()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        add_filter('beyondwords_async_generate_audio', '__return_true');

        $postId = self::factory()->post->create([
            'post_status' => 'publish',
            'meta_input'  => ['beyondwords_generate_audio' => '1'],
        ]);

        $result = Sync::on_add_or_update_post($postId);

        // The save returns immediately: the job is queued and no content ID is written yet.
        $this->assertTrue($result);
        $this->assertNotFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));

        // Running the queued job performs the API call and writes the content ID.
        Sync::generate_audio_for_post($postId);
        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));

        remove_filter('beyondwords_async_generate_audio', '__return_true');
        wp_unschedule_event(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function deferred_job_resolves_an_unset_flag_via_preselect()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);
        update_option('beyondwords_preselect', ['post' => ['mode' => 'all']]);

        $postId = self::factory()->post->create(['post_status' => 'publish']);

        // Outside REST an unset flag means "don't generate"…
        $this->assertFalse(Sync::generate_audio_for_post($postId));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));

        // …but the job an editor save queued honours Preselect, without storing the flag.
        Sync::generate_deferred_audio_for_post($postId);
        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertSame('', get_post_meta($postId, 'beyondwords_generate_audio', true));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
        delete_option('beyondwords_preselect');
    }

    /**
     * @test
     */
    public function deferred_job_respects_preselect_off()
    {
        update_option('beyondwords_preselect', ['post' => ['mode' => 'off']]);

        $postId = self::factory()->post->create(['post_status' => 'publish']);

        $this->assertFalse(Sync::generate_deferred_audio_for_post($postId));

        wp_delete_post($postId, true);
        delete_option('beyondwords_preselect');
    }

    /**
     * @test
     * @group generateAudio
     */
    public function bulk_generate_audio_for_posts_defers_to_cron_when_async_enabled()
    {
        add_filter('beyondwords_async_generate_audio', '__return_true');

        $postIds = [
            self::factory()->post->create(['post_status' => 'publish']),
            self::factory()->post->create(['post_status' => 'publish']),
            self::factory()->post->create(['post_status' => 'publish']),
        ];

        $counts = Sync::bulk_generate_audio_for_posts($postIds);

        // Every post is queued and reported as requested; nothing runs inline.
        $this->assertSame(count($postIds), $counts['generated']);
        $this->assertSame(0, $counts['failed']);
        $this->assertSame(0, $counts['skipped']);
        $this->assertSame(0, $counts['deferred']);

        foreach ($postIds as $postId) {
            $this->assertEquals('1', get_post_meta($postId, 'beyondwords_generate_audio', true));
            $this->assertNotFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));
            $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));
        }

        foreach ($postIds as $postId) {
            wp_unschedule_event(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
            wp_delete_post($postId, true);
        }
        remove_filter('beyondwords_async_generate_audio', '__return_true');
    }

    /**
     * @test
     * @group generateAudio
     */
    public function bulk_generate_audio_for_posts_caps_synchronous_batch_off_vip()
    {
        // Off VIP the synchronous batch is capped; expectations derive from the
        // constant so this still holds if the cap is retuned.
        $overflow = 2;
        $selected = Sync::BULK_GENERATE_SYNC_LIMIT + $overflow;

        // No credentials → each processed post fails before any (mock) API call,
        // giving a deterministic count without hitting the network.
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');

        $postIds = [];
        for ($i = 0; $i < $selected; $i++) {
            $postIds[] = self::factory()->post->create(['post_status' => 'publish']);
        }

        // Give the last post existing audio so the "needs update" ordering branch
        // is exercised — it must be deferred behind the fresh generations.
        update_post_meta($postIds[$selected - 1], 'beyondwords_content_id', 'existing-content-id');

        $counts = Sync::bulk_generate_audio_for_posts($postIds);

        $this->assertSame(Sync::BULK_GENERATE_SYNC_LIMIT, $counts['failed']);
        $this->assertSame(0, $counts['generated']);
        $this->assertSame(0, $counts['skipped']);
        $this->assertSame($overflow, $counts['deferred']);

        // The already-generated post is ordered last, so it is one of the deferred
        // ones and keeps its content ID untouched.
        $this->assertSame('existing-content-id', get_post_meta($postIds[$selected - 1], 'beyondwords_content_id', true));

        // Every selected post is flagged, including the deferred ones.
        foreach ($postIds as $postId) {
            $this->assertEquals('1', get_post_meta($postId, 'beyondwords_generate_audio', true));
        }

        // Guards against retuning the cap or the shared timeouts into a combination
        // that could exceed a typical PHP/VIP execution limit. The worst bulk item
        // holds a stale content ID: update (default) + recreate (create) + probe.
        $this->assertLessThanOrEqual(
            60,
            Sync::BULK_GENERATE_SYNC_LIMIT * (
                \BeyondWords\Api\Client::DEFAULT_REQUEST_TIMEOUT
                + \BeyondWords\Api\Client::CONTENT_REQUEST_TIMEOUT
                + \BeyondWords\Api\Client::ADOPTION_PROBE_TIMEOUT
            ),
            'Worst-case bulk generate (cap x (update + recreate + probe timeouts)) must stay within a 60s execution limit.'
        );

        foreach ($postIds as $postId) {
            wp_delete_post($postId, true);
        }
    }

    /**
     * A post BeyondWords doesn't process — here a draft — is nothing to do rather
     * than a failure, so the notice can't report failures that never happened.
     *
     * @test
     * @group generateAudio
     */
    public function bulk_generate_audio_for_posts_counts_ineligible_posts_as_skipped()
    {
        $postIds = [
            self::factory()->post->create(['post_status' => 'draft']),
            self::factory()->post->create(['post_status' => 'draft']),
        ];

        $httpAttempted = false;
        $filter = function ($preempt) use (&$httpAttempted) {
            $httpAttempted = true;
            return new WP_Error('blocked', 'No HTTP expected in this test.');
        };
        add_filter('pre_http_request', $filter, 10, 1);

        $counts = Sync::bulk_generate_audio_for_posts($postIds);

        remove_filter('pre_http_request', $filter, 10);

        $this->assertSame(0, $counts['generated']);
        $this->assertSame(0, $counts['failed']);
        $this->assertSame(count($postIds), $counts['skipped']);
        $this->assertSame(0, $counts['deferred']);
        $this->assertFalse($httpAttempted, 'An ineligible post should not reach the API.');

        // The single-post entry point still reports falsy, so on_add_or_update_post()
        // and the cron callback are unaffected by the outcome split.
        $this->assertFalse(Sync::generate_audio_for_post($postIds[0]));

        foreach ($postIds as $postId) {
            wp_delete_post($postId, true);
        }
    }

    /**
     * The request that loses the create lock did no work, so it must not inflate
     * the failure count either.
     *
     * @test
     * @group generateAudio
     */
    public function bulk_generate_audio_for_posts_counts_a_locked_create_as_skipped()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create(['post_status' => 'publish']);

        // Stand in for another request that is mid-create with a fresh lock.
        add_post_meta($postId, Sync::CREATE_LOCK_META_KEY, (string) time(), true);

        $httpAttempted = false;
        $filter = function ($preempt) use (&$httpAttempted) {
            $httpAttempted = true;
            return new WP_Error('blocked', 'No HTTP expected in this test.');
        };
        add_filter('pre_http_request', $filter, 10, 1);

        $counts = Sync::bulk_generate_audio_for_posts([$postId]);

        remove_filter('pre_http_request', $filter, 10);

        $this->assertSame(0, $counts['generated']);
        $this->assertSame(0, $counts['failed']);
        $this->assertSame(1, $counts['skipped']);
        $this->assertFalse($httpAttempted, 'The lock holder is creating the audio; this request should not.');

        // The lock belongs to the other request, so this one leaves it in place.
        $this->assertNotEmpty(get_post_meta($postId, Sync::CREATE_LOCK_META_KEY, true));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group generateAudio
     */
    public function bulk_generate_audio_for_posts_normalises_ids()
    {
        add_filter('beyondwords_async_generate_audio', '__return_true');

        $postId = self::factory()->post->create(['post_status' => 'publish']);

        // Duplicates, zero, and negative IDs must be dropped/deduped.
        $counts = Sync::bulk_generate_audio_for_posts([$postId, $postId, 0, -5]);

        $this->assertSame(1, $counts['generated']);
        $this->assertSame(0, $counts['failed']);
        $this->assertSame(0, $counts['skipped']);
        $this->assertSame(0, $counts['deferred']);
        $this->assertNotFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));

        wp_unschedule_event(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        wp_delete_post($postId, true);
        remove_filter('beyondwords_async_generate_audio', '__return_true');
    }

    /**
     * @test
     * @group generateAudio
     */
    public function should_generate_audio_for_post_returns_false_for_missing_post()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_status' => 'publish',
            'meta_input'  => ['beyondwords_generate_audio' => '1'],
        ]);

        // Remove the post so get_post_status() returns false — mimics a post
        // trashed/deleted between a deferred job being queued and the cron firing.
        wp_delete_post($postId, true);

        // Regression: an uncaught TypeError under strict_types — get_post_status() returns
        // false for a missing post but should_process_post_status() requires a string.
        $this->assertFalse(Sync::should_generate_audio_for_post($postId));

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group generateAudio
     */
    public function generate_audio_for_post_returns_false_for_missing_post()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_status' => 'publish',
            'meta_input'  => ['beyondwords_generate_audio' => '1'],
        ]);

        wp_delete_post($postId, true);

        // The deferred cron callback must no-op rather than fatal when its post is gone.
        $this->assertFalse(Sync::generate_audio_for_post($postId));

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group trash
     */
    public function on_trash_post_unschedules_pending_generate_audio_event()
    {
        $postId = self::factory()->post->create([
            'post_status' => 'publish',
        ]);

        wp_schedule_single_event(time(), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        $this->assertNotFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));

        Sync::on_trash_post($postId);

        // The pending deferred job must be cleared so it can't fire for a trashed post.
        $this->assertFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));

        wp_delete_post($postId, true);
    }

    /**
     * @test
     * @group delete
     */
    public function on_delete_post_unschedules_pending_generate_audio_event()
    {
        $postId = self::factory()->post->create([
            'post_status' => 'publish',
        ]);

        wp_schedule_single_event(time(), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        $this->assertNotFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));

        Sync::on_delete_post($postId);

        // The pending deferred job must be cleared so it can't fire for a deleted post.
        $this->assertFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));

        wp_delete_post($postId, true);
    }

    /**
     * @test
     * @group trash
     */
    public function on_trash_post_defers_delete_to_cron_when_async_enabled()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        add_filter('beyondwords_async_generate_audio', '__return_true');

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onTrashPostDefersDeleteToCron',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        // Capture the exact IDs the handler will schedule, before the meta is wiped.
        $projectId = \BeyondWords\Post\Meta::get_project_id($postId);
        $contentId = \BeyondWords\Post\Meta::get_content_id($postId, true);

        // No synchronous DELETE may be made on the deferred (schedule-only) path.
        $apiCalled = false;
        $filter = function ($preempt, $args, $url) use (&$apiCalled) {
            if (str_contains((string) $url, '/content/')) {
                $apiCalled = true;
                return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::on_trash_post($postId);

        remove_filter('pre_http_request', $filter, 1);

        // The blocking DELETE is deferred to a single background cron event carrying
        // the project + content IDs (not the post ID, since the meta is now gone).
        $this->assertFalse($apiCalled, 'Trash must not make a synchronous DELETE when async is enabled');
        $this->assertNotFalse(wp_next_scheduled(Sync::DELETE_AUDIO_CRON_HOOK, [$projectId, $contentId]));

        // Local metadata is still cleared immediately.
        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));

        wp_unschedule_event(
            wp_next_scheduled(Sync::DELETE_AUDIO_CRON_HOOK, [$projectId, $contentId]),
            Sync::DELETE_AUDIO_CRON_HOOK,
            [$projectId, $contentId]
        );
        remove_filter('beyondwords_async_generate_audio', '__return_true');
        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group delete
     */
    public function on_delete_post_defers_delete_to_cron_when_async_enabled()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        add_filter('beyondwords_async_generate_audio', '__return_true');

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onDeletePostDefersDeleteToCron',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $projectId = \BeyondWords\Post\Meta::get_project_id($postId);
        $contentId = \BeyondWords\Post\Meta::get_content_id($postId, true);

        $apiCalled = false;
        $filter = function ($preempt, $args, $url) use (&$apiCalled) {
            if (str_contains((string) $url, '/content/')) {
                $apiCalled = true;
                return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::on_delete_post($postId);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertFalse($apiCalled, 'Permanent delete must not make a synchronous DELETE when async is enabled');
        $this->assertNotFalse(wp_next_scheduled(Sync::DELETE_AUDIO_CRON_HOOK, [$projectId, $contentId]));

        wp_unschedule_event(
            wp_next_scheduled(Sync::DELETE_AUDIO_CRON_HOOK, [$projectId, $contentId]),
            Sync::DELETE_AUDIO_CRON_HOOK,
            [$projectId, $contentId]
        );
        remove_filter('beyondwords_async_generate_audio', '__return_true');
        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group trash
     */
    public function on_trash_post_deletes_synchronously_off_vip()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = self::factory()->post->create([
            'post_title' => 'CoreTest::onTrashPostSyncOffVip',
            'meta_input' => [
                'beyondwords_project_id' => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id' => BEYONDWORDS_TESTS_CONTENT_ID,
            ],
        ]);

        $projectId = \BeyondWords\Post\Meta::get_project_id($postId);
        $contentId = \BeyondWords\Post\Meta::get_content_id($postId, true);

        $captured = ['method' => null, 'timeout' => null];
        $filter = function ($preempt, $args, $url) use (&$captured) {
            if (str_contains((string) $url, '/content/')) {
                $captured['method']  = $args['method'] ?? null;
                $captured['timeout'] = $args['timeout'] ?? null;
                return ['response' => ['code' => 204, 'message' => 'No Content'], 'body' => '', 'headers' => [], 'cookies' => []];
            }
            return $preempt;
        };
        add_filter('pre_http_request', $filter, 1, 3);

        Sync::on_trash_post($postId);

        remove_filter('pre_http_request', $filter, 1);

        // Off-VIP the DELETE runs inline, bounded by the short timeout; nothing is queued.
        $this->assertSame('DELETE', $captured['method']);
        $this->assertSame(\BeyondWords\Api\Client::DEFAULT_REQUEST_TIMEOUT, $captured['timeout']);
        $this->assertFalse(wp_next_scheduled(Sync::DELETE_AUDIO_CRON_HOOK, [$projectId, $contentId]));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group delete
     */
    public function delete_audio_by_ids_delegates_to_api_client()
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

        // The cron callback deletes by explicit IDs (the meta is already gone).
        Sync::delete_audio_by_ids(BEYONDWORDS_TESTS_PROJECT_ID, BEYONDWORDS_TESTS_CONTENT_ID);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertSame('DELETE', $captured['method']);
        $this->assertStringContainsString(
            '/projects/' . BEYONDWORDS_TESTS_PROJECT_ID . '/content/' . BEYONDWORDS_TESTS_CONTENT_ID,
            (string) $captured['url']
        );
        $this->assertSame(\BeyondWords\Api\Client::DEFAULT_REQUEST_TIMEOUT, $captured['timeout']);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * Stub the BeyondWords API: a create returns new content, any other call fails.
     */
    private function stubApi(int $createCode = 201): \Closure
    {
        $filter = function ($preempt, $args, $url) use ($createCode) {
            if (! str_contains((string) $url, '/content')) {
                return $preempt;
            }

            if ('POST' === ($args['method'] ?? '') && 201 === $createCode) {
                return [
                    'response' => ['code' => 201, 'message' => 'Created'],
                    'body'     => wp_json_encode(['id' => BEYONDWORDS_TESTS_CONTENT_ID, 'preview_token' => 'token']),
                    'headers'  => [],
                    'cookies'  => [],
                ];
            }

            return [
                'response' => ['code' => 500, 'message' => 'Internal Server Error'],
                'body'     => wp_json_encode(['message' => 'Internal Server Error']),
                'headers'  => [],
                'cookies'  => [],
            ];
        };

        add_filter('pre_http_request', $filter, 1, 3);

        return $filter;
    }

    /**
     * Queue generation for a new published post through the save handler.
     */
    private function queueGeneration(array $meta = ['beyondwords_generate_audio' => '1']): int
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);
        add_filter('beyondwords_async_generate_audio', '__return_true');

        // Creating the post fires wp_after_insert_post, which queues the job.
        $postId = self::factory()->post->create([
            'post_status' => 'publish',
            'meta_input'  => $meta,
        ]);

        $this->assertNotFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));

        return $postId;
    }

    /**
     * Run a post's queued job the way WP-Cron does: unschedule, then fire the hook.
     */
    private function runQueuedJob(int $postId): void
    {
        $timestamp = wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        wp_unschedule_event($timestamp, Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);

        do_action(Sync::GENERATE_AUDIO_CRON_HOOK, $postId);
    }

    private function cleanUpQueuedGeneration(int $postId): void
    {
        wp_clear_scheduled_hook(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        remove_filter('beyondwords_async_generate_audio', '__return_true');
        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group generationPending
     */
    public function queuing_generation_flags_it_as_pending()
    {
        $postId = $this->queueGeneration();

        $this->assertNotEmpty(get_post_meta($postId, Sync::GENERATION_PENDING_META_KEY, true));
        $this->assertTrue(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function bulk_generation_flags_queued_posts_as_pending()
    {
        add_filter('beyondwords_async_generate_audio', '__return_true');

        $postId = self::factory()->post->create(['post_status' => 'publish']);

        Sync::bulk_generate_audio_for_posts([$postId]);

        $this->assertTrue(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function generation_is_not_flagged_as_pending_when_async_is_off()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);
        $filter = $this->stubApi();

        $postId = self::factory()->post->create([
            'post_status' => 'publish',
            'meta_input'  => ['beyondwords_generate_audio' => '1'],
        ]);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertFalse(metadata_exists('post', $postId, Sync::GENERATION_PENDING_META_KEY));
        $this->assertFalse(Sync::is_generation_pending($postId));

        wp_delete_post($postId, true);
        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     * @group generationPending
     */
    public function queued_job_clears_the_pending_flag_on_success()
    {
        $postId = $this->queueGeneration();
        $filter = $this->stubApi();

        $this->runQueuedJob($postId);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertSame(BEYONDWORDS_TESTS_CONTENT_ID, get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertFalse(metadata_exists('post', $postId, Sync::GENERATION_PENDING_META_KEY));
        $this->assertFalse(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function queued_job_clears_the_pending_flag_when_the_api_fails()
    {
        $postId = $this->queueGeneration();
        $filter = $this->stubApi(500);

        $this->runQueuedJob($postId);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertNotEmpty(get_post_meta($postId, 'beyondwords_error_message', true));
        $this->assertFalse(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     * @dataProvider skippedJobs
     */
    public function queued_job_clears_the_pending_flag_when_it_skips(array $update)
    {
        $postId = $this->queueGeneration();
        $filter = $this->stubApi();

        // Change the post between queuing and running, as an author could.
        remove_filter('beyondwords_async_generate_audio', '__return_true');
        if (isset($update['meta'])) {
            update_post_meta($postId, 'beyondwords_generate_audio', $update['meta']);
        } else {
            wp_update_post(['ID' => $postId, 'post_status' => $update['status']]);
        }

        $this->runQueuedJob($postId);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertSame('', get_post_meta($postId, 'beyondwords_content_id', true));
        $this->assertFalse(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    public function skippedJobs(): array
    {
        return [
            'Generate audio unticked' => [['meta' => '0']],
            'ineligible status'       => [['status' => 'draft']],
        ];
    }

    /**
     * @test
     * @group generationPending
     */
    public function queued_job_clears_the_pending_flag_when_it_throws()
    {
        $postId = $this->queueGeneration();

        $throw = function () {
            throw new \RuntimeException('Job failed');
        };
        add_filter('beyondwords_settings_post_statuses', $throw);

        try {
            $this->runQueuedJob($postId);
            $this->fail('The job should have thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Job failed', $e->getMessage());
        } finally {
            remove_filter('beyondwords_settings_post_statuses', $throw);
        }

        $this->assertFalse(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function queued_job_keeps_the_pending_flag_when_a_save_queues_another()
    {
        $postId = $this->queueGeneration();

        // A save while the job runs queues a follow-up job.
        $filter = function ($preempt, $args, $url) use ($postId) {
            wp_schedule_single_event(time(), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
            return [
                'response' => ['code' => 201, 'message' => 'Created'],
                'body'     => wp_json_encode(['id' => BEYONDWORDS_TESTS_CONTENT_ID]),
                'headers'  => [],
                'cookies'  => [],
            ];
        };
        add_filter('pre_http_request', $filter, 1, 3);

        $this->runQueuedJob($postId);

        remove_filter('pre_http_request', $filter, 1);

        $this->assertTrue(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function pending_flag_counts_while_queued_and_expires_once_running()
    {
        $postId = self::factory()->post->create(['post_status' => 'publish']);
        $stale  = (string) (time() - Sync::GENERATION_RUNNING_TIMEOUT - 1);

        update_post_meta($postId, Sync::GENERATION_PENDING_META_KEY, $stale);

        // A queued job counts however long it waits for its turn.
        wp_schedule_single_event(time(), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        $this->assertTrue(Sync::is_generation_pending($postId));

        // A job that died mid-run no longer counts.
        wp_clear_scheduled_hook(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        $this->assertFalse(Sync::is_generation_pending($postId));

        update_post_meta($postId, Sync::GENERATION_PENDING_META_KEY, (string) time());
        $this->assertTrue(Sync::is_generation_pending($postId));

        wp_delete_post($postId, true);
    }

    /**
     * @test
     * @group generationPending
     */
    public function trashing_a_post_mid_queue_clears_the_pending_flag()
    {
        $postId = $this->queueGeneration();

        wp_trash_post($postId);

        $this->assertFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));
        $this->assertFalse(metadata_exists('post', $postId, Sync::GENERATION_PENDING_META_KEY));
        $this->assertFalse(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function deleting_a_post_mid_queue_clears_the_pending_flag()
    {
        $postId = $this->queueGeneration();

        wp_delete_post($postId, true);

        $this->assertFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));
        $this->assertFalse(Sync::is_generation_pending($postId));

        // The job fires for the deleted post anyway, e.g. queued before an upgrade.
        Sync::run_queued_generation($postId);

        $this->assertFalse(metadata_exists('post', $postId, Sync::GENERATION_PENDING_META_KEY));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function process_response_writes_the_content_id_after_the_preview_token()
    {
        $postId = self::factory()->post->create(['post_status' => 'publish']);

        $written = [];
        $spy = function ($metaId, $objectId, $metaKey) use (&$written) {
            $written[] = $metaKey;
        };
        add_action('added_post_meta', $spy, 10, 3);
        add_action('updated_post_meta', $spy, 10, 3);

        Sync::process_response(
            ['id' => BEYONDWORDS_TESTS_CONTENT_ID, 'preview_token' => 'token'],
            BEYONDWORDS_TESTS_PROJECT_ID,
            $postId
        );

        remove_action('added_post_meta', $spy, 10);
        remove_action('updated_post_meta', $spy, 10);

        $this->assertSame(
            ['beyondwords_project_id', 'beyondwords_preview_token', 'beyondwords_content_id'],
            $written
        );

        wp_delete_post($postId, true);
    }

    /**
     * @test
     * @group generationPending
     */
    public function removing_audio_mid_queue_drops_the_queued_job()
    {
        $postId = $this->queueGeneration();

        update_post_meta($postId, 'beyondwords_delete_content', '1');
        Sync::on_add_or_update_post($postId);

        $this->assertFalse(wp_next_scheduled(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]));
        $this->assertFalse(metadata_exists('post', $postId, Sync::GENERATION_PENDING_META_KEY));
        $this->assertFalse(Sync::is_generation_pending($postId));

        $this->cleanUpQueuedGeneration($postId);
    }

    /**
     * @test
     * @group generationPending
     */
    public function a_job_queued_before_the_pending_flag_existed_counts_as_pending()
    {
        $postId = self::factory()->post->create(['post_status' => 'publish']);

        wp_schedule_single_event(time(), Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);

        $this->assertFalse(metadata_exists('post', $postId, Sync::GENERATION_PENDING_META_KEY));
        $this->assertTrue(Sync::is_generation_pending($postId));

        // Cron dequeues the event before running it, so only the flag covers the run.
        wp_clear_scheduled_hook(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);

        $pendingWhileRunning = null;
        $spy = function ($statuses) use ($postId, &$pendingWhileRunning) {
            $pendingWhileRunning = Sync::is_generation_pending($postId);
            return $statuses;
        };
        add_filter('beyondwords_settings_post_statuses', $spy);

        Sync::run_queued_generation($postId);

        remove_filter('beyondwords_settings_post_statuses', $spy);

        $this->assertTrue($pendingWhileRunning);
        $this->assertFalse(Sync::is_generation_pending($postId));

        wp_delete_post($postId, true);
    }

    /**
     * @test
     * @group generationPending
     */
    public function rest_exposes_generation_pending_in_the_edit_context_only()
    {
        global $wp_rest_server;
        $server = $wp_rest_server = new \WP_REST_Server;
        do_action('rest_api_init');

        $postId = $this->queueGeneration();

        $editorId = self::factory()->user->create(['role' => 'editor']);
        wp_set_current_user($editorId);

        $request = new \WP_REST_Request('GET', "/wp/v2/posts/{$postId}");
        $request->set_param('context', 'edit');
        $data = $server->dispatch($request)->get_data();

        $this->assertTrue($data[Sync::GENERATION_PENDING_REST_FIELD]);
        $this->assertArrayNotHasKey(Sync::GENERATION_PENDING_META_KEY, $data['meta']);

        $data = $server->dispatch(new \WP_REST_Request('GET', "/wp/v2/posts/{$postId}"))->get_data();
        $this->assertArrayNotHasKey(Sync::GENERATION_PENDING_REST_FIELD, $data);

        wp_clear_scheduled_hook(Sync::GENERATE_AUDIO_CRON_HOOK, [$postId]);
        delete_post_meta($postId, Sync::GENERATION_PENDING_META_KEY);

        $request = new \WP_REST_Request('GET', "/wp/v2/posts/{$postId}");
        $request->set_param('context', 'edit');
        $this->assertFalse($server->dispatch($request)->get_data()[Sync::GENERATION_PENDING_REST_FIELD]);

        // A stale value echoed back on save is ignored, not written.
        update_post_meta($postId, 'beyondwords_generate_audio', '0');
        $request = new \WP_REST_Request('POST', "/wp/v2/posts/{$postId}");
        $request->set_param(Sync::GENERATION_PENDING_REST_FIELD, true);
        $this->assertSame(200, $server->dispatch($request)->get_status());
        $this->assertFalse(metadata_exists('post', $postId, Sync::GENERATION_PENDING_META_KEY));

        wp_set_current_user(0);
        wp_delete_user($editorId);
        $this->cleanUpQueuedGeneration($postId);
    }
}
