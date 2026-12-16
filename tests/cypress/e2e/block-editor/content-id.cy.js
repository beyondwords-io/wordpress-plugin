/**
 * @group block-editor
 * @covers src/editor/components/content-id/,src/editor/components/data-panel/,src/editor/block/sidebar/
 */

/* global Cypress, cy, beforeEach, context, it, expect */

context( 'Block Editor: Content ID', () => {
	beforeEach( () => {
		cy.login();
	} );

	it( 'displays the Content ID field in the sidebar panel', () => {
		cy.createTestPost( {
			title: 'Cypress Test: content id field visible',
			status: 'draft',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.getLabel( 'Content ID' ).should( 'exist' );
		} );
	} );

	it( 'displays the Content ID field for a new post', () => {
		cy.createPost( {
			title: 'Cypress Test: content id new post',
			postType: { slug: 'post' },
		} );

		cy.openBeyondwordsDataPanel();

		cy.getLabel( 'Content ID' ).should( 'exist' );
	} );

	it( 'shows existing content ID value for posts with audio', () => {
		cy.createTestPostWithAudio( {
			title: 'Cypress Test: content id shows value',
			postStatus: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.get( '.beyondwords-sidebar__data input[type="text"]' )
				.filter(
					( _i, el ) => el.value === Cypress.expose('contentId')
				)
				.should( 'exist' );
		} );
	} );

	it( 'locks the Content ID for a user who cannot publish the post', () => {
		cy.createTestPost( {
			title: 'Cypress Test: content id locked',
			status: 'draft',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.getLabel( 'Content ID' )
				.parent()
				.find( 'input' )
				.should( 'be.enabled' );

			// Core lists the publish action only for users who can publish.
			cy.window().then( ( win ) => {
				const post = win.wp.data
					.select( 'core/editor' )
					.getCurrentPost();
				const links = { ...post._links };
				delete links[ 'wp:action-publish' ];

				win.wp.data
					.dispatch( 'core' )
					.receiveEntityRecords( 'postType', 'post', {
						...post,
						_links: links,
					} );
			} );

			cy.getLabel( 'Content ID' )
				.parent()
				.find( 'input' )
				.should( 'be.disabled' );
			cy.get( '.beyondwords-sidebar__data' )
				.contains( 'button', 'Fetch' )
				.should( 'not.exist' );
			cy.get( '.beyondwords-sidebar__data' ).should(
				'contain',
				'Only users who can publish this post can change the Content ID.'
			);
		} );
	} );

	it( 'successfully fetches content and updates post meta', () => {
		const testContentId = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

		cy.createTestPost( {
			title: 'Cypress Test: content id fetch success',
			status: 'draft',
			postType: 'post',
		} ).then( ( postId ) => {
			// Explicit generate_audio stops the preselect useEffect racing the Fetch editPost call.
			cy.task( 'setPostMeta', {
				postId,
				metaKey: 'beyondwords_generate_audio',
				metaValue: '1',
			} );

			// Fetch must replace an older project with the one in the plugin settings.
			cy.task( 'setPostMeta', {
				postId,
				metaKey: 'beyondwords_project_id',
				metaValue: '999',
			} );

			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.getLabel( 'Content ID' )
				.parent()
				.find( 'input' )
				.clear( { force: true } )
				.type( testContentId, { force: true } );

			cy.get( '.beyondwords-sidebar__data' )
				.contains( 'button', 'Fetch' )
				.click( { force: true } );

			// generate_audio is asserted after reload: the preselect
			// useEffect can race the Fetch editPost() call in-session.
			cy.window()
				.its( 'wp.data' )
				.should( ( data ) => {
					const meta = data
						.select( 'core/editor' )
						.getEditedPostAttribute( 'meta' );
					expect( meta.beyondwords_content_id ).to.equal(
						testContentId
					);
					expect( meta.beyondwords_language_code ).to.equal(
						'en_US'
					);
					expect( meta.beyondwords_preview_token ).to.equal(
						'd9ce36ea-ddc4-4611-b60c-4f90ed0fc082'
					);
					expect( meta.beyondwords_body_voice_id ).to.equal(
						'2517'
					);
					expect( meta.beyondwords_error_message ).to.equal( '' );
					expect( meta.beyondwords_project_id ).to.equal(
						String( Cypress.expose( 'projectId' ) )
					);
				} );

			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.window()
				.its( 'wp.data' )
				.then( ( data ) => {
					const meta = data
						.select( 'core/editor' )
						.getEditedPostAttribute( 'meta' );
					expect( meta.beyondwords_content_id ).to.equal(
						testContentId
					);
					expect( meta.beyondwords_generate_audio ).to.equal( '0' );
					expect( meta.beyondwords_preview_token ).to.equal(
						'd9ce36ea-ddc4-4611-b60c-4f90ed0fc082'
					);
				} );
		} );
	} );

	it( 'handles fetch error and sets error message', () => {
		cy.createTestPost( {
			title: 'Cypress Test: content id fetch error',
			status: 'draft',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.intercept(
				'GET',
				'**/beyondwords/v1/projects/*/content/not-found-content-id*',
				{
					statusCode: 404,
					body: { code: 404, message: 'Not Found' },
				}
			).as( 'fetchContent' );

			cy.getLabel( 'Content ID' )
				.parent()
				.find( 'input' )
				.clear( { force: true } )
				.type( 'not-found-content-id', { force: true } );

			cy.get( '.beyondwords-sidebar__data' )
				.contains( 'button', 'Fetch' )
				.click( { force: true } );

			cy.wait( '@fetchContent' );

			cy.window()
				.its( 'wp.data' )
				.should( ( data ) => {
					const meta = data
						.select( 'core/editor' )
						.getEditedPostAttribute( 'meta' );
					expect( meta.beyondwords_error_message ).to.not.be.empty;
					expect( meta.beyondwords_content_id ).to.equal(
						'not-found-content-id'
					);
				} );

			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.window()
				.its( 'wp.data' )
				.then( ( data ) => {
					const meta = data
						.select( 'core/editor' )
						.getEditedPostAttribute( 'meta' );
					expect( meta.beyondwords_error_message ).to.not.be.empty;
				} );
		} );
	} );

	it( 'fetched content is reflected on the frontend', () => {
		const testContentId = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

		cy.createTestPost( {
			title: 'Cypress Test: content id frontend',
			status: 'publish',
			postType: 'post',
		} ).then( ( postId ) => {
			cy.visitPostEditorById( postId );
			cy.openBeyondwordsDataPanel();

			cy.getLabel( 'Content ID' )
				.parent()
				.find( 'input' )
				.clear( { force: true } )
				.type( testContentId, { force: true } );

			cy.get( '.beyondwords-sidebar__data' )
				.contains( 'button', 'Fetch' )
				.click( { force: true } );

			// Wait for the fetch to complete by polling editor meta state
			cy.window()
				.its( 'wp.data' )
				.should( ( data ) => {
					const meta = data
						.select( 'core/editor' )
						.getEditedPostAttribute( 'meta' );
					expect( meta.beyondwords_content_id ).to.equal(
						testContentId
					);
				} );

			cy.viewPostById( postId );

			cy.getPlayerScriptTag()
				.should( 'have.attr', 'onload' )
				.and( 'include', testContentId );
		} );
	} );
} );
