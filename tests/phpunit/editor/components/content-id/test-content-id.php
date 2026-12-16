<?php

use BeyondWords\Editor\Components\ContentId;
use Symfony\Component\DomCrawler\Crawler;

class ContentIdTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        unset($_POST, $_REQUEST);

        // save() requires a user who can edit the post.
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    public function tearDown(): void
    {
        unset($_POST, $_REQUEST);
        parent::tearDown();
    }

    /**
     * @test
     */
    public function init()
    {
        ContentId::init();

        do_action('wp_loaded');

        $this->assertEquals(10, has_action('save_post_post', array(ContentId::class, 'save')));
        $this->assertEquals(10, has_action('save_post_page', array(ContentId::class, 'save')));
        $this->assertFalse(has_action('admin_enqueue_scripts', array(ContentId::class, 'admin_enqueue_scripts_callback')));
    }

    /**
     * @test
     */
    public function element_renders_without_content_id()
    {
        $post = self::factory()->post->create_and_get([
            'post_type' => 'post',
            'post_title' => 'ContentIdTest::elementRendersWithoutContentId',
        ]);

        $html = $this->capture_output(function () use ($post) {
            ContentId::element($post);
        });

        $crawler = new Crawler($html);

        $this->assertCount(1, $crawler->filter('#beyondwords_content_id_nonce'));

        $input = $crawler->filter('#beyondwords_content_id');
        $this->assertCount(1, $input);
        $this->assertSame('', $input->attr('value'));
        $this->assertSame('beyondwords_content_id', $input->attr('name'));

        $button = $crawler->filter('#beyondwords__content-id--fetch');
        $this->assertCount(1, $button);
        $this->assertStringContainsString('Fetch', $button->text());
        $this->assertSame((string) $post->ID, $button->attr('data-post-id'));

        wp_delete_post($post->ID, true);
    }

    /**
     * @test
     */
    public function element_renders_with_existing_content_id()
    {
        $contentId = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

        $post = self::factory()->post->create_and_get([
            'post_type' => 'post',
            'post_title' => 'ContentIdTest::elementRendersWithExistingContentId',
            'meta_input' => [
                'beyondwords_content_id' => $contentId,
                'beyondwords_project_id' => '999',
            ],
        ]);

        update_option('beyondwords_project_id', '123');

        $html = $this->capture_output(function () use ($post) {
            ContentId::element($post);
        });

        $crawler = new Crawler($html);

        $input = $crawler->filter('#beyondwords_content_id');
        $this->assertSame($contentId, $input->attr('value'));

        // Fetch looks up new content in the settings project, not the post's older one.
        $this->assertSame('123', $crawler->filter('#beyondwords__content-id--fetch')->attr('data-project-id'));

        delete_option('beyondwords_project_id');

        wp_delete_post($post->ID, true);
    }

    /**
     * @test
     */
    public function save_without_nonce()
    {
        $post = self::factory()->post->create_and_get([
            'post_type' => 'post',
            'post_title' => 'ContentIdTest::saveWithoutNonce',
        ]);

        $resultId = ContentId::save($post->ID);

        $this->assertFalse(metadata_exists('post', $post->ID, 'beyondwords_content_id'));

        wp_delete_post($post->ID, true);
    }

    /**
     * @test
     */
    public function save_with_invalid_nonce()
    {
        $_POST['beyondwords_content_id_nonce'] = 'invalid';

        $post = self::factory()->post->create_and_get([
            'post_type' => 'post',
            'post_title' => 'ContentIdTest::saveWithInvalidNonce',
        ]);

        $resultId = ContentId::save($post->ID);

        $this->assertFalse(metadata_exists('post', $post->ID, 'beyondwords_content_id'));

        wp_delete_post($post->ID, true);
    }

    /**
     * @test
     * @dataProvider save_provider
     */
    public function save($postValue, $expect)
    {
        $_POST['beyondwords_content_id_nonce'] = wp_create_nonce('beyondwords_content_id');
        $_POST['beyondwords_content_id'] = $postValue;

        $postId = self::factory()->post->create([
            'post_type' => 'post',
            'post_title' => 'ContentIdTest::save',
        ]);

        ContentId::save($postId);

        $this->assertSame($expect, get_post_meta($postId, 'beyondwords_content_id', true));

        wp_delete_post($postId, true);
    }

    /**
     * @test
     */
    public function only_users_who_can_publish_can_link_content()
    {
        $contributorId = self::factory()->user->create(['role' => 'contributor']);
        $post          = self::factory()->post->create_and_get(['post_author' => $contributorId]);

        update_post_meta($post->ID, 'beyondwords_content_id', 'generated-by-the-plugin');

        $_POST['beyondwords_content_id_nonce'] = wp_create_nonce('beyondwords_content_id');
        $_POST['beyondwords_content_id']       = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

        // capture_output() accumulates, so buffer each render separately.
        $render = function () use ($post) {
            ob_start();
            ContentId::element($post);

            return new Crawler(ob_get_clean());
        };

        // setUp() signs in an administrator.
        $crawler = $render();
        $this->assertNull($crawler->filter('#beyondwords_content_id')->attr('readonly'));
        $this->assertNull($crawler->filter('#beyondwords__content-id--fetch')->attr('disabled'));

        wp_set_current_user($contributorId);

        $crawler = $render();
        $this->assertNotNull($crawler->filter('#beyondwords_content_id')->attr('readonly'));
        $this->assertNotNull($crawler->filter('#beyondwords__content-id--fetch')->attr('disabled'));
        $this->assertStringContainsString('Only users who can publish', $crawler->filter('.description')->text());

        ContentId::save($post->ID);
        $this->assertSame('generated-by-the-plugin', get_post_meta($post->ID, 'beyondwords_content_id', true));

        wp_delete_post($post->ID, true);
    }

    public function save_provider()
    {
        return [
            'UUID content ID' => [
                'postValue' => '9279c9e0-e0b5-4789-9040-f44478ed3e9e',
                'expect'    => '9279c9e0-e0b5-4789-9040-f44478ed3e9e',
            ],
            'Empty content ID' => [
                'postValue' => '',
                'expect'    => '',
            ],
            'Script injection' => [
                'postValue' => '<script>alert("xss")</script>',
                'expect'    => '',
            ],
            'HTML tags stripped' => [
                'postValue' => 'abc<b>def</b>ghi',
                'expect'    => 'abcdefghi',
            ],
            // A crafted Content ID must not inject path/query segments into the
            // authenticated BeyondWords API URL — see Meta::sanitize_content_id().
            'Path traversal + query blanked' => [
                'postValue' => 'x/../../projects/999/content/abc?force=1',
                'expect'    => '',
            ],
            'Forward slash blanked' => [
                'postValue' => 'a/b',
                'expect'    => '',
            ],
            'Query string blanked' => [
                'postValue' => 'abc?force=1',
                'expect'    => '',
            ],
            'Ampersand blanked' => [
                'postValue' => 'a&b',
                'expect'    => '',
            ],
        ];
    }

}
