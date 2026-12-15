/**
 * @group classic-editor
 * @covers src/post/class-sync.php
 * @covers src/editor/classic/class-metabox.php
 * @covers src/editor/components/content-id/classic-metabox.js
 */

/* global cy, before, beforeEach, after, context, it, expect */

context( 'Classic Editor: Async (VIP) audio generation', () => {
	const postTypes = require( '../../../../tests/fixtures/post-types.json' );

	before( () => {
		cy.task( 'activatePlugin', 'classic-editor' );
		cy.task( 'activatePlugin', 'beyondwords-async-generation' );
	} );

	beforeEach( () => {
		cy.login();
	} );

	after( () => {
		cy.task( 'deactivatePlugin', 'beyondwords-async-generation' );
		cy.task( 'deactivatePlugin', 'classic-editor' );
	} );

	function stubContentStatus( status ) {
		cy.intercept( 'GET', '**/beyondwords/v1/projects/*/content/*', {
			statusCode: 200,
			body: { status },
		} ).as( `status-${ status }` );
	}

	function publishNewPost( postType, title, generateAudio ) {
		cy.visit( `/wp-admin/post-new.php?post_type=${ postType.slug }` );
		cy.classicSetPostTitle( title );
		cy.get( 'input#beyondwords_generate_audio' )[
			generateAudio ? 'check' : 'uncheck'
		]();
		cy.get( '#publish' ).click();
		cy.get( '#message.notice-success' );
		return cy
			.get( '#post_ID' )
			.invoke( 'val' )
			.then( ( postId ) => {
				// The player SDK stub attaches on cy.visit(), not on the publish redirect.
				cy.visit( `/wp-admin/post.php?post=${ postId }&action=edit` );
				return cy.wrap( postId );
			} );
	}

	postTypes
		.filter( ( x ) => x.supported && x.preselect )
		.forEach( ( postType ) => {
			it( `shows Generating while a ${ postType.name } is queued and processing, then embeds the player`, () => {
				cy.stubPlayerSdk();
				stubContentStatus( 'processing' );

				publishNewPost(
					postType,
					`Cypress Test: classic async ${ postType.name }`,
					true
				).then( ( postId ) => {
					cy.task( 'isAudioGenerationQueued', postId ).should(
						'equal',
						true
					);
					cy.task( 'getPostMeta', {
						postId,
						metaKey: 'beyondwords_content_id',
					} ).should( 'equal', '' );

					cy.get( '#beyondwords-metabox-player' )
						.should( 'have.attr', 'data-await-content', '1' )
						.and( 'contain', 'Generating' );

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

						// No reload: the metabox's meta poll must find the new ID itself.
						cy.wait( '@status-processing', { timeout: 15000 } );
						cy.get( '#beyondwords-metabox-player' )
							.should( 'contain', 'Generating' )
							.and( 'not.have.attr', 'data-await-content' );
						cy.get( '#beyondwords-metabox-player' ).should(
							'have.attr',
							'data-content-id',
							contentId
						);
						cy.window()
							.its( '__beyondwordsPlayerCalls' )
							.should( 'have.length', 0 );

						stubContentStatus( 'processed' );
						cy.wait( '@status-processed', { timeout: 15000 } );

						cy.window()
							.its( '__beyondwordsPlayerCalls' )
							.should( 'have.length', 1 )
							.its( 0 )
							.should( 'include', { contentId } );
						cy.get( '#beyondwords-metabox-player .spinner' ).should(
							'not.exist'
						);
					} );
				} );
			} );
		} );

	it( 'shows a failure message when queued generation ends in error', () => {
		cy.stubPlayerSdk();
		stubContentStatus( 'error' );

		publishNewPost(
			postTypes[ 0 ],
			'Cypress Test: classic async error',
			true
		).then( () => {
			cy.get( '#beyondwords-metabox-player' ).should(
				'have.attr',
				'data-await-content',
				'1'
			);

			cy.task( 'runAudioGenerationCron' );

			cy.wait( '@status-error', { timeout: 15000 } );
			cy.get( '#beyondwords-metabox-player' ).should(
				'contain',
				'Generation failed.'
			);
			cy.get( '#beyondwords-metabox-player .spinner' ).should(
				'not.exist'
			);
			cy.window()
				.its( '__beyondwordsPlayerCalls' )
				.should( 'have.length', 0 );
		} );
	} );

	it( 'queues nothing and shows no spinner when Generate audio is off', () => {
		publishNewPost(
			postTypes[ 0 ],
			'Cypress Test: classic async no audio',
			false
		).then( ( postId ) => {
			cy.task( 'isAudioGenerationQueued', postId ).should(
				'equal',
				false
			);
			cy.get( '#beyondwords-metabox-player' ).should( 'not.exist' );
		} );
	} );
} );
