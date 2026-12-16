<?php

use BeyondWords\Editor\Components\InspectPanel;
use \Symfony\Component\DomCrawler\Crawler;

class InspectTest extends TestCase
{
    /**
     * @var \WpunitTester
     */
    protected $tester;

    /**
     * @var \BeyondWords\Editor\Components\InspectPanel
     */
    private $_instance;

    public function setUp(): void
    {
        parent::setUp();

        set_current_screen('index.php');

        // save() requires a user who can edit the post.
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        global $wp_meta_boxes;
        $wp_meta_boxes = null;
    }

    public function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * @test
     */
    public function add_meta_box_callback()
    {
        global $wp_meta_boxes;

        InspectPanel::add_meta_box_callback('post');

        $this->assertArrayHasKey('beyondwords__inspect', $wp_meta_boxes['post']['advanced']['low']);

        $wp_meta_boxes = null;
    }

    /**
     * @test
     */
    public function render_meta_box_content()
    {
        $postMeta = [
            'beyondwords_project_id'          => BEYONDWORDS_TESTS_PROJECT_ID,
            'beyondwords_content_id'          => BEYONDWORDS_TESTS_CONTENT_ID,
            'beyondwords_podcast_id'          => BEYONDWORDS_TESTS_CONTENT_ID,
            'beyondwords_preview_token'       => 'my-preview-token',
            'beyondwords_language_code'       => 'en_US',
            'beyondwords_title_voice_id'      => '101',
            'beyondwords_body_voice_id'       => '2517',
            'beyondwords_summary_voice_id'    => '303',
            'beyondwords_disabled'            => '0',
            'beyondwords_error_message'       => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
            // v7 fields — exercise get_all_beyondwords_metadata picks them up.
            'beyondwords_source'              => 'post_and_script',
            'beyondwords_output'              => 'audio_and_video',
            'beyondwords_script_template_id'  => '42',
            'beyondwords_video_template_id'   => 'default',
            'beyondwords_video_size'          => 'landscape',
            'beyondwords_embed'               => 'audio_post',
            'speechkit_info'               => ["foo" => ["bar" => "baz"]],
            'speechkit_response'           => 'Value 7',
            'speechkit_retries'            => '1',
            '_speechkit_link'              => 'https://example.com/foo/bar?baz=1',
            '_speechkit_text'              => '<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit. Pellentesque viverra pellentesque vulputate. Praesent et justo in nibh aliquet dictum. Praesent gravida ipsum sed ante rhoncus maximus. Phasellus quis facilisis nisi. Aenean facilisis sagittis tortor eu dapibus. Maecenas ac venenatis leo. Class aptent taciti sociosqu ad litora torquent per conubia nostra, per inceptos himenaeos. Sed ac vulputate elit. Donec hendrerit augue sed elit dignissim lobortis. Aenean at imperdiet felis. Donec condimentum, sem non placerat maximus, risus lorem facilisis tellus, at accumsan enim metus vitae erat. Nam eu quam semper, facilisis ex eu, dictum augue. Sed euismod sodales risus, nec maximus dolor convallis eu. Nullam laoreet cursus pharetra. Aliquam velit enim, scelerisque id aliquet sed, varius in leo. Mauris aliquet eros eu ex porttitor, in tristique leo pellentesque.</p><p>Nulla neque justo, porta non elit quis, facilisis hendrerit urna. Donec cursus vestibulum est, at consectetur dui venenatis nec. Sed rutrum, massa sed mollis ullamcorper, enim nisi efficitur nibh, sed vehicula urna augue et orci. Aliquam non interdum nisi. Duis vitae orci ut metus lacinia tristique vel ut est. In pharetra blandit urna vel blandit. Nulla varius ultrices elementum. Maecenas iaculis eleifend libero sed ultricies. Nunc odio sem, euismod nec consequat quis, egestas quis dui.</p>',
        ];

        $post = $this->factory->post->create_and_get([
            'post_title' => 'InspectTest::render',
            'post_type' => 'post',
            'meta_input' => $postMeta,
        ]);

        $html = $this->capture_output(function () use ($post) {
            InspectPanel::render_meta_box_content($post);
        });

        $crawler = new Crawler($html);

        // has_meta() includes the meta_ids needed for the input selectors below.
        $meta = has_meta($post->ID);

        foreach ($meta as $data) {
            if (! array_key_exists($data['meta_key'], $postMeta)) {
                continue;
            }

            // Remove each rendered key so the assertEmpty() below proves all were output.
            unset($postMeta[$data['meta_key']]);

            $nameInput = $crawler->filter('input#beyondwords-inspect-'.$data['meta_id'].'-key');

            $this->assertCount(1, $nameInput);
            $this->assertEquals($data['meta_key'], $nameInput->attr('value'));

            $valueTextarea = $crawler->filter('textarea#beyondwords-inspect-'.$data['meta_id'].'-value');

            if ($data['meta_key'] === 'post_id') {
                $expect = "$post->ID";
            } else {
                $expect = get_post_meta($post->ID, $data['meta_key'], true);
            }

            $this->assertCount(1, $valueTextarea);
            $this->assertEquals($expect, html_entity_decode($valueTextarea->html()));
        }

        $this->assertEmpty($postMeta);

        wp_delete_post($post->ID, true);
    }

    /**
     * @test
     */
    public function save_with_remove()
    {
        update_option('beyondwords_api_key', BEYONDWORDS_TESTS_API_KEY);
        update_option('beyondwords_project_id', BEYONDWORDS_TESTS_PROJECT_ID);

        $postId = $this->factory->post->create([
            'post_title' => 'InspectTest::save',
            'meta_input' => [
                'beyondwords_project_id'       => BEYONDWORDS_TESTS_PROJECT_ID,
                'beyondwords_content_id'       => BEYONDWORDS_TESTS_CONTENT_ID,
                'beyondwords_error_message'    => 'An error message',
            ],
        ]);

        $_POST['beyondwords_delete_content_nonce'] = wp_create_nonce('beyondwords_delete_content');
        $_POST['beyondwords_delete_content'] = '1';

        InspectPanel::save($postId);

        unset($_POST['beyondwords_delete_content']);

        $this->assertSame('1', get_post_meta($postId, 'beyondwords_delete_content', true));

        wp_delete_post($postId, true);

        delete_option('beyondwords_api_key');
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function hide_meta_box_adds_inspect_id_to_hidden_list()
    {
        $hidden = ['some_other_metabox'];

        $result = InspectPanel::hide_meta_box($hidden);

        $this->assertContains('beyondwords__inspect', $result);
        $this->assertContains('some_other_metabox', $result);
    }

    /**
     * @test
     */
    public function rest_api_init_callback_registers_inspect_route()
    {
        global $wp_rest_server;
        $wp_rest_server = new \WP_REST_Server();

        add_action('rest_api_init', [InspectPanel::class, 'rest_api_init_callback']);
        do_action('rest_api_init');

        $routes = $wp_rest_server->get_routes();

        $found = false;
        foreach (array_keys($routes) as $route) {
            if (str_starts_with($route, '/beyondwords/v1/projects/') && str_contains($route, '/content/')) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'Inspect REST route should be registered');

        remove_action('rest_api_init', [InspectPanel::class, 'rest_api_init_callback']);
    }

    /**
     * @test
     */
    public function rest_api_response_rejects_non_numeric_project_id()
    {
        $request = new \WP_REST_Request('GET', '/beyondwords/v1/projects/abc/content/xyz');
        $request->set_url_params(['projectId' => 'abc', 'beyondwordsId' => 'xyz']);

        // rest_ensure_response() returns a WP_Error directly when given one.
        $this->assertTrue(is_wp_error(InspectPanel::rest_api_response($request)));
    }

    /**
     * @test
     */
    public function rest_api_response_rejects_empty_content_id()
    {
        $request = new \WP_REST_Request('GET', '/beyondwords/v1/projects/123/content/');
        $request->set_url_params(['projectId' => '123', 'beyondwordsId' => '']);

        $this->assertTrue(is_wp_error(InspectPanel::rest_api_response($request)));
    }

    private const CONTENT_UUID = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

    private function content_request($projectId, $beyondwordsId, $postId): \WP_REST_Request
    {
        $request = new \WP_REST_Request('GET', "/beyondwords/v1/projects/{$projectId}/content/{$beyondwordsId}");
        $request->set_url_params(['projectId' => (string) $projectId, 'beyondwordsId' => (string) $beyondwordsId]);
        $request->set_param('postId', $postId);

        return $request;
    }

    /**
     * @test
     */
    public function rest_api_permission_needs_edit_post_for_the_post()
    {
        update_option('beyondwords_project_id', '123');

        $authorId      = self::factory()->user->create(['role' => 'author']);
        $contributorId = self::factory()->user->create(['role' => 'contributor']);
        $postId        = self::factory()->post->create([
            'post_author' => $authorId,
            'post_status' => 'publish',
        ]);

        $request = $this->content_request(123, self::CONTENT_UUID, $postId);

        wp_set_current_user($authorId);
        $this->assertTrue(InspectPanel::rest_api_permission($request), 'The author can edit their own post');

        // A contributor has edit_posts, but cannot edit someone else's published post.
        wp_set_current_user($contributorId);
        $this->assertTrue(current_user_can('edit_posts'));
        $this->assertFalse(InspectPanel::rest_api_permission($request), 'edit_posts alone is not enough');

        wp_set_current_user($authorId);
        $request->set_param('postId', 0);
        $this->assertFalse(InspectPanel::rest_api_permission($request), 'A missing post ID is refused');

        wp_set_current_user(0);
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function rest_api_permission_fetches_new_content_only_from_the_site_project()
    {
        update_option('beyondwords_project_id', '123');

        $authorId = self::factory()->user->create(['role' => 'author']);
        $postId   = self::factory()->post->create(['post_author' => $authorId]);

        wp_set_current_user($authorId);

        update_post_meta($postId, 'beyondwords_project_id', '999');

        $this->assertTrue(InspectPanel::rest_api_permission($this->content_request(123, self::CONTENT_UUID, $postId)), 'Fetch from the site\'s project');
        $this->assertFalse(InspectPanel::rest_api_permission($this->content_request(999, self::CONTENT_UUID, $postId)), 'Fetch from the post\'s older project');
        $this->assertFalse(InspectPanel::rest_api_permission($this->content_request(555, self::CONTENT_UUID, $postId)), 'Fetch from another project');

        // The player poll for content the post already holds, which can predate a project change.
        update_post_meta($postId, 'beyondwords_content_id', self::CONTENT_UUID);

        $this->assertTrue(InspectPanel::rest_api_permission($this->content_request(999, self::CONTENT_UUID, $postId)), 'Poll in the post\'s own project');
        $this->assertTrue(InspectPanel::rest_api_permission($this->content_request(123, self::CONTENT_UUID, $postId)), 'Poll in the site\'s project');
        $this->assertFalse(InspectPanel::rest_api_permission($this->content_request(555, self::CONTENT_UUID, $postId)), 'Poll in another project');

        wp_set_current_user(0);
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function rest_api_permission_needs_publish_rights_for_content_the_post_does_not_hold()
    {
        update_option('beyondwords_project_id', '123');

        $authorId      = self::factory()->user->create(['role' => 'author']);
        $contributorId = self::factory()->user->create(['role' => 'contributor']);
        $authorPost    = self::factory()->post->create(['post_author' => $authorId]);
        $draft         = self::factory()->post->create(['post_author' => $contributorId, 'post_status' => 'draft']);

        wp_set_current_user($authorId);
        $this->assertTrue(
            InspectPanel::rest_api_permission($this->content_request(123, '42', $authorPost)),
            'Fetch: a user who can publish can look up any ID'
        );

        wp_set_current_user($contributorId);
        $request = $this->content_request(123, self::CONTENT_UUID, $draft);
        $this->assertFalse(InspectPanel::rest_api_permission($request), 'A contributor cannot look up other content');

        update_post_meta($draft, 'beyondwords_content_id', self::CONTENT_UUID);
        $this->assertTrue(InspectPanel::rest_api_permission($request), 'The player poll: the post\'s own content');

        wp_set_current_user(0);
        delete_option('beyondwords_project_id');
    }

    /**
     * @test
     */
    public function rest_api_response_returns_only_the_fields_the_editors_read()
    {
        $filter = static fn() => [
            'response' => ['code' => 200, 'message' => 'OK'],
            'body'     => wp_json_encode([
                'id'            => self::CONTENT_UUID,
                'status'        => 'processed',
                'preview_token' => 'token',
                'language'      => 'en_US',
                'body_voice_id' => 3,
                'title'         => 'A private title',
                'body'          => '<p>Private text</p>',
                'source_id'     => '42',
            ]),
        ];
        add_filter('pre_http_request', $filter);

        $authorId      = self::factory()->user->create(['role' => 'author']);
        $contributorId = self::factory()->user->create(['role' => 'contributor']);
        $authorPost    = self::factory()->post->create(['post_author' => $authorId]);
        $draft         = self::factory()->post->create(['post_author' => $contributorId, 'post_status' => 'draft']);

        wp_set_current_user($authorId);
        $data = InspectPanel::rest_api_response($this->content_request(123, self::CONTENT_UUID, $authorPost))->get_data();

        $this->assertSame(
            [
                'id'            => self::CONTENT_UUID,
                'status'        => 'processed',
                'preview_token' => 'token',
                'language'      => 'en_US',
                'body_voice_id' => 3,
                'project_id'    => '123',
            ],
            $data
        );

        // Without publish rights the route only serves the player poll.
        wp_set_current_user($contributorId);
        $data = InspectPanel::rest_api_response($this->content_request(123, self::CONTENT_UUID, $draft))->get_data();

        $this->assertSame(['status' => 'processed', 'project_id' => '123'], $data);

        remove_filter('pre_http_request', $filter);
        wp_set_current_user(0);
    }

    /**
     * @test
     */
    public function inspect_route_requires_a_post_id_the_user_can_edit()
    {
        global $wp_rest_server;
        $server = $wp_rest_server = new \WP_REST_Server();

        add_action('rest_api_init', [InspectPanel::class, 'rest_api_init_callback']);
        do_action('rest_api_init');

        $authorId      = self::factory()->user->create(['role' => 'author']);
        $contributorId = self::factory()->user->create(['role' => 'contributor']);
        $postId        = self::factory()->post->create([
            'post_author' => $authorId,
            'post_status' => 'publish',
        ]);

        $path = '/beyondwords/v1/projects/123/content/' . self::CONTENT_UUID;

        wp_set_current_user($contributorId);

        // No postId: the route's arguments reject it before any API call.
        $response = $server->dispatch(new \WP_REST_Request('GET', $path));
        $this->assertSame(400, $response->get_status());

        // Someone else's post: the permission callback refuses it.
        $request = new \WP_REST_Request('GET', $path);
        $request->set_query_params(['postId' => $postId]);
        $response = $server->dispatch($request);
        $this->assertSame(403, $response->get_status());

        remove_action('rest_api_init', [InspectPanel::class, 'rest_api_init_callback']);
        wp_set_current_user(0);
    }
}
