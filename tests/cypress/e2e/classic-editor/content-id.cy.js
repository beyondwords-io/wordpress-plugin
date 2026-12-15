/**
 * @group classic-editor
 * @covers src/editor/components/content-id/,src/editor/classic/class-metabox.php,src/editor/lib/
 */

/* global Cypress, cy, before, beforeEach, after, context, it */

context( 'Classic Editor: Content ID', () => {
	before( () => {
		cy.task( 'activatePlugin', 'classic-editor' );
	} );

	beforeEach( () => {
		cy.login();
	} );

	after( () => {
		cy.task( 'deactivatePlugin', 'classic-editor' );
	} );

	it( 'displays the Content ID field in the metabox', () => {
		cy.createTestPost( {
			title: 'Cypress Test: classic content id field visible',
			status: 'draft',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.get( '#beyondwords-metabox-content-id' ).should( 'exist' );
			cy.get( '#beyondwords_content_id' ).should( 'exist' );
			cy.get( '#beyondwords__content-id--fetch' ).should( 'exist' );
		} );
	} );

	it( 'shows existing content ID value for posts with audio', () => {
		cy.createTestPostWithAudio( {
			title: 'Cypress Test: classic content id shows value',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.get( '#beyondwords_content_id' ).should(
				'have.value',
				Cypress.expose('contentId')
			);
		} );
	} );

	it( 'successfully fetches content and updates post meta', () => {
		const testContentId = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

		cy.createTestPost( {
			title: 'Cypress Test: classic content id fetch success',
			status: 'draft',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.intercept( 'POST', '**/wp/v2/posts/**' ).as( 'savePostMeta' );

			cy.get( '#beyondwords_content_id' )
				.clear()
				.type( testContentId );

			cy.get( '#beyondwords__content-id--fetch' ).click();

			cy.wait( '@savePostMeta', { timeout: 30000 } );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_content_id',
			} ).should( 'equal', testContentId );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_language_code',
			} ).should( 'equal', 'en_US' );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_preview_token',
			} ).should( 'equal', 'd9ce36ea-ddc4-4611-b60c-4f90ed0fc082' );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_body_voice_id',
			} ).should( 'equal', '2517' );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_generate_audio',
			} ).should( 'equal', '0' );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_error_message',
			} ).should( 'equal', '' );
		} );
	} );

	it( 'handles fetch error and sets error message', () => {
		cy.createTestPost( {
			title: 'Cypress Test: classic content id fetch error',
			status: 'draft',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.intercept(
				'GET',
				'**/beyondwords/v1/projects/*/content/not-found-content-id',
				{
					statusCode: 404,
					body: { code: 404, message: 'Not Found' },
				}
			).as( 'fetchContent' );

			cy.intercept( 'POST', '**/wp/v2/posts/**' ).as(
				'saveErrorMeta'
			);

			cy.get( '#beyondwords_content_id' )
				.clear()
				.type( 'not-found-content-id' );

			cy.get( '#beyondwords__content-id--fetch' ).click();

			cy.wait( '@fetchContent' );
			cy.wait( '@saveErrorMeta', { timeout: 30000 } );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_error_message',
			} ).should( 'not.be.empty' );

			cy.task( 'getPostMeta', {
				postId,
				metaKey: 'beyondwords_content_id',
			} ).should( 'equal', 'not-found-content-id' );
		} );
	} );

	it( 'shows a loading spinner while the content is still processing', () => {
		// The metabox polls GET /content on page load for a post that has
		// content. Stub it as still-processing so the spinner stays up and the
		// player is not embedded (which would have 404-cached before this fix).
		cy.intercept(
			'GET',
			'**/beyondwords/v1/projects/*/content/*',
			{
				statusCode: 200,
				body: { status: 'processing' },
			}
		).as( 'pollContent' );

		cy.createTestPostWithAudio( {
			title: 'Cypress Test: classic player polling spinner',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.wait( '@pollContent' );

			cy.get(
				'#beyondwords-metabox-player .spinner.is-active'
			).should( 'exist' );
			cy.get( '#beyondwords-metabox-player' ).should(
				'contain',
				'Generating'
			);
		} );
	} );

	it( 'shows a Generating state while deferred generation is still queued', () => {
		// No ID and still pending: the spinner must stay up, not go blank.
		cy.intercept( 'GET', '**/wp/v2/posts/*', {
			statusCode: 200,
			body: {
				meta: { beyondwords_content_id: '' },
				beyondwords_generation_pending: true,
			},
		} ).as( 'pollMeta' );

		cy.createTestPost( {
			title: 'Cypress Test: classic queued generation spinner',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.task( 'scheduleAudioGeneration', postId );

			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.wait( '@pollMeta' );

			cy.get( '#beyondwords-metabox-player' ).should(
				'have.attr',
				'data-await-content',
				'1'
			);
			cy.get( '#beyondwords-metabox-player .spinner.is-active' ).should(
				'exist'
			);
			cy.get( '#beyondwords-metabox-player' ).should(
				'contain',
				'Generating'
			);
		} );
	} );

	it( 'shows a Generating state while the job runs, after cron has dequeued it', () => {
		cy.intercept( 'GET', '**/wp/v2/posts/*', {
			statusCode: 200,
			body: {
				meta: { beyondwords_content_id: '' },
				beyondwords_generation_pending: true,
			},
		} ).as( 'pollMeta' );

		cy.createTestPost( {
			title: 'Cypress Test: classic running generation spinner',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			// The flag without a queued event is a job cron has started.
			cy.task( 'setPostMeta', {
				postId,
				metaKey: '_beyondwords_generation_pending',
				metaValue: String( Math.floor( Date.now() / 1000 ) ),
			} );

			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.wait( '@pollMeta' );

			cy.get( '#beyondwords-metabox-player' ).should(
				'have.attr',
				'data-await-content',
				'1'
			);
			cy.get( '#beyondwords-metabox-player' ).should(
				'contain',
				'Generating'
			);
		} );
	} );

	it( 'replaces the spinner with a message when the job ends without an ID', () => {
		cy.intercept( 'GET', '**/wp/v2/posts/*', {
			statusCode: 200,
			body: {
				meta: { beyondwords_content_id: '' },
				beyondwords_generation_pending: false,
			},
		} ).as( 'pollMeta' );

		cy.createTestPost( {
			title: 'Cypress Test: classic queued generation skipped',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.task( 'scheduleAudioGeneration', postId );

			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.wait( '@pollMeta' );

			cy.get( '#beyondwords-metabox-player' ).should(
				'contain',
				'No content was generated.'
			);
			cy.get( '#beyondwords-metabox-player .spinner.is-active' ).should(
				'not.exist'
			);
		} );
	} );

	it( 'hands off to the content-status poll once the queued job writes an ID', () => {
		cy.intercept( 'GET', '**/wp/v2/posts/*', {
			statusCode: 200,
			body: {
				meta: {
					beyondwords_content_id: Cypress.expose( 'contentId' ),
					beyondwords_project_id: Cypress.expose( 'projectId' ),
				},
			},
		} ).as( 'pollMeta' );

		// Terminal status, so reaching this route at all proves the handoff.
		cy.intercept( 'GET', '**/beyondwords/v1/projects/*/content/*', {
			statusCode: 200,
			body: { status: 'error' },
		} ).as( 'pollContent' );

		cy.createTestPost( {
			title: 'Cypress Test: classic queued generation handoff',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.task( 'scheduleAudioGeneration', postId );

			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.wait( '@pollMeta' );
			cy.wait( '@pollContent' );

			cy.get( '#beyondwords-metabox-player' ).should(
				'contain',
				'Generation failed.'
			);
			cy.get( '#beyondwords-metabox-player .spinner.is-active' ).should(
				'not.exist'
			);
		} );
	} );

	it( 'shows a failure message and no spinner when generation errored', () => {
		cy.intercept(
			'GET',
			'**/beyondwords/v1/projects/*/content/*',
			{
				statusCode: 200,
				body: { status: 'error' },
			}
		).as( 'pollContent' );

		cy.createTestPostWithAudio( {
			title: 'Cypress Test: classic player polling error',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );

			cy.wait( '@pollContent' );

			cy.get( '#beyondwords-metabox-player' ).should(
				'contain',
				'Generation failed.'
			);
			cy.get(
				'#beyondwords-metabox-player .spinner.is-active'
			).should( 'not.exist' );
		} );
	} );
} );
