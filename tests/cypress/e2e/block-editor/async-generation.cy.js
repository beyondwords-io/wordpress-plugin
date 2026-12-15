/**
 * @group block-editor
 * @covers src/post/class-sync.php
 * @covers src/settings/class-preselect.php
 * @covers src/editor/components/play-audio/
 * @covers src/editor/components/preview-panel/
 */

/* global cy, before, beforeEach, after, context, it, expect */

context( 'Block Editor: Async (VIP) audio generation', () => {
	const postTypes = require( '../../../../tests/fixtures/post-types.json' );

	before( () => {
		cy.task( 'activatePlugin', 'beyondwords-async-generation' );
	} );

	beforeEach( () => {
		cy.login();
	} );

	after( () => {
		cy.task( 'deactivatePlugin', 'beyondwords-async-generation' );
	} );

	// apiFetch appends `_locale`, hence the trailing wildcard.
	function stubContentStatus( status ) {
		cy.intercept( 'GET', '**/beyondwords/v1/projects/*/content/*', {
			statusCode: 200,
			body: { status },
		} ).as( `status-${ status }` );
	}

	function getCurrentPostId() {
		return cy
			.window()
			.then( ( win ) =>
				win.wp.data.select( 'core/editor' ).getCurrentPostId()
			);
	}

	postTypes
		.filter( ( x ) => x.supported && x.preselect )
		.forEach( ( postType ) => {
			it( `generates a preselected ${ postType.name } in cron, shows Generating until it is processed, without a reload`, () => {
				cy.stubPlayerSdk();

				cy.createPost( {
					title: `Cypress Test: block async ${ postType.name }`,
					postType,
				} );

				// Asserts the preselected state without clicking, so no meta is
				// written and the cron job must honour Preselect on its own.
				cy.checkGenerateAudio( postType );
				cy.publishWithConfirmation();

				getCurrentPostId().then( ( postId ) => {
					cy.task( 'isAudioGenerationQueued', postId ).should(
						'equal',
						true
					);
					cy.task( 'getPostMeta', {
						postId,
						metaKey: 'beyondwords_content_id',
					} ).should( 'equal', '' );

					cy.openBeyondwordsPluginSidebar();
					cy.get( '.beyondwords-sidebar__preview' )
						.find( '.beyondwords-player-loading' )
						.should( 'contain', 'Generating' );

					stubContentStatus( 'processing' );
					cy.task( 'runAudioGenerationCron' );

					cy.task( 'isAudioGenerationQueued', postId ).should(
						'equal',
						false
					);
					cy.task( 'getPostMeta', {
						postId,
						metaKey: 'beyondwords_content_id',
					} ).then( ( contentId ) => {
						expect( contentId ).to.not.equal( '' );

						// No reload: the editor's refetch must pick up the new ID itself.
						cy.wait( '@status-processing', { timeout: 15000 } );
						cy.get( '.beyondwords-sidebar__preview' )
							.find( '.beyondwords-player-loading' )
							.should( 'contain', 'Generating' );
						cy.window()
							.its( '__beyondwordsPlayerCalls' )
							.should( 'have.length', 0 );

						stubContentStatus( 'processed' );
						cy.wait( '@status-processed', { timeout: 15000 } );

						// PlayAudio also mounts in the document-setting panel,
						// so assert every embed rather than an exact count.
						cy.window()
							.its( '__beyondwordsPlayerCalls' )
							.should( 'have.length.at.least', 1 )
							.then( ( calls ) => {
								calls.forEach( ( call ) => {
									expect( call ).to.include( { contentId } );
								} );
							} );
						cy.get( '.beyondwords-sidebar__preview' )
							.find( '.beyondwords-player-loading' )
							.should( 'not.exist' );
					} );
				} );
			} );
		} );

	it( 'shows Generating for a queued post after a reload, then a failure message', () => {
		cy.stubPlayerSdk();

		cy.createPost( {
			title: 'Cypress Test: block async error',
			postType: postTypes[ 0 ],
		} );
		cy.checkGenerateAudio( postTypes[ 0 ] );
		cy.publishWithConfirmation();

		getCurrentPostId().then( ( postId ) => {
			cy.visitPostEditorById( postId );
			cy.openBeyondwordsPluginSidebar();
			cy.get( '.beyondwords-sidebar__preview' )
				.find( '.beyondwords-player-loading' )
				.should( 'contain', 'Generating' );

			stubContentStatus( 'error' );
			cy.task( 'runAudioGenerationCron' );

			cy.wait( '@status-error', { timeout: 15000 } );
			cy.get( '.beyondwords-sidebar__preview' )
				.find( '.beyondwords-player-message' )
				.should( 'contain', 'Generation failed.' );
			cy.get( '.beyondwords-sidebar__preview' )
				.find( '.beyondwords-player-loading' )
				.should( 'not.exist' );
			cy.window()
				.its( '__beyondwordsPlayerCalls' )
				.should( 'have.length', 0 );
		} );
	} );

	it( 'queues nothing when Generate audio is off', () => {
		cy.createPost( {
			title: 'Cypress Test: block async no audio',
			postType: postTypes[ 0 ],
		} );
		cy.uncheckGenerateAudio( postTypes[ 0 ] );
		cy.publishWithConfirmation();

		getCurrentPostId().then( ( postId ) => {
			cy.task( 'isAudioGenerationQueued', postId ).should(
				'equal',
				false
			);
			cy.hasAdminPlayerInstances( 0 );
		} );
	} );
} );
