/* global describe, it, expect, jest */

/**
 * Internal dependencies
 */
import {
	GENERATION_PENDING_FIELD,
	generationStatus,
	pollGeneration,
	receiveGeneratedPost,
	selectIsAwaitingGeneration,
} from './await-generation';

const ID = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

const queuedPost = {
	id: 1,
	meta: { beyondwords_content_id: '', beyondwords_project_id: '' },
	[ GENERATION_PENDING_FIELD ]: true,
};

const generatedPost = {
	id: 1,
	meta: { beyondwords_content_id: ID, beyondwords_project_id: '9' },
	[ GENERATION_PENDING_FIELD ]: false,
};

/**
 * A `select()` stand-in for the core/editor selectors the code reads.
 *
 * @param {Object} post  Persisted post attributes.
 * @param {Object} edits Edited post attributes.
 * @return {(store: string) => Object} select().
 */
function fakeSelect( post, edits = {} ) {
	return () => ( {
		getCurrentPostAttribute: ( key ) => post[ key ],
		getEditedPostAttribute: ( key ) =>
			( key in edits ? edits : post )[ key ],
	} );
}

describe( 'generationStatus', () => {
	it( 'is found once the job writes a content ID', () => {
		expect( generationStatus( generatedPost ) ).toBe( 'found' );
	} );

	it( 'is found once a Magic Embed job writes the project ID', () => {
		expect(
			generationStatus( {
				meta: {
					beyondwords_integration_method: 'client-side',
					beyondwords_project_id: '9',
				},
			} )
		).toBe( 'found' );
	} );

	it( 'is queued while the job is pending', () => {
		expect( generationStatus( queuedPost ) ).toBe( 'queued' );
	} );

	it( 'is error when the job ended with an error message', () => {
		expect(
			generationStatus( {
				meta: { beyondwords_error_message: 'Nope' },
				[ GENERATION_PENDING_FIELD ]: false,
			} )
		).toBe( 'error' );
	} );

	it( 'is skipped when the job ended without audio or an error', () => {
		expect(
			generationStatus( {
				meta: {},
				[ GENERATION_PENDING_FIELD ]: false,
			} )
		).toBe( 'skipped' );
		expect( generationStatus( undefined ) ).toBe( 'skipped' );
	} );
} );

describe( 'selectIsAwaitingGeneration', () => {
	const published = { ...queuedPost, status: 'publish' };

	it( 'waits while the job is pending and there is no content', () => {
		expect( selectIsAwaitingGeneration( fakeSelect( published ) ) ).toBe(
			true
		);
	} );

	it( 'does not wait once there is content to play', () => {
		expect(
			selectIsAwaitingGeneration(
				fakeSelect( { ...generatedPost, status: 'publish' } )
			)
		).toBe( false );
	} );

	it( 'does not wait when nothing is pending', () => {
		expect(
			selectIsAwaitingGeneration(
				fakeSelect( {
					...published,
					[ GENERATION_PENDING_FIELD ]: undefined,
				} )
			)
		).toBe( false );
	} );

	it( 'does not wait for a post pending review', () => {
		expect(
			selectIsAwaitingGeneration(
				fakeSelect( published, { status: 'pending' } )
			)
		).toBe( false );
	} );
} );

describe( 'pollGeneration', () => {
	it( 'keeps polling while queued and returns the post that ended it', async () => {
		const fetchPost = jest
			.fn()
			.mockResolvedValueOnce( queuedPost )
			.mockRejectedValueOnce( new Error( 'Network' ) )
			.mockResolvedValueOnce( generatedPost );

		const result = await pollGeneration( { fetchPost, intervalMs: 1 } );

		expect( fetchPost ).toHaveBeenCalledTimes( 3 );
		expect( result ).toEqual( {
			status: 'found',
			timedOut: false,
			post: generatedPost,
		} );
	} );

	it( 'times out while the job stays queued', async () => {
		const fetchPost = jest.fn().mockResolvedValue( queuedPost );

		const result = await pollGeneration( {
			fetchPost,
			intervalMs: 1,
			timeoutMs: 10,
		} );

		expect( result.status ).toBe( 'queued' );
		expect( result.timedOut ).toBe( true );
	} );

	it( 'stops when aborted', async () => {
		const controller = new AbortController();
		const fetchPost = jest.fn().mockImplementation( async () => {
			controller.abort();
			return queuedPost;
		} );

		await expect(
			pollGeneration( {
				fetchPost,
				intervalMs: 1,
				signal: controller.signal,
			} )
		).rejects.toMatchObject( { name: 'AbortError' } );
	} );
} );

describe( 'receiveGeneratedPost', () => {
	/**
	 * A registry stand-in recording the actions dispatched.
	 *
	 * @param {Object} persistedMeta Meta of the current post.
	 * @param {Object} edits         Unsaved post edits.
	 * @return {Object} The registry, plus `receiveEntityRecords` and `editPost` mocks.
	 */
	function fakeRegistry( persistedMeta, edits = {} ) {
		const receiveEntityRecords = jest.fn();
		const editPost = jest.fn();

		return {
			receiveEntityRecords,
			editPost,
			select: () => ( {
				getCurrentPost: () => ( { id: 1, meta: persistedMeta } ),
				getCurrentPostType: () => 'post',
				getPostEdits: () => edits,
			} ),
			dispatch: ( store ) =>
				store === 'core' ? { receiveEntityRecords } : { editPost },
		};
	}

	it( 'receives the post without editing it', () => {
		const registry = fakeRegistry( queuedPost.meta );

		receiveGeneratedPost( registry, generatedPost );

		expect( registry.receiveEntityRecords ).toHaveBeenCalledWith(
			'postType',
			'post',
			[ generatedPost ]
		);
		expect( registry.editPost ).not.toHaveBeenCalled();
	} );

	it( 'refreshes server-written meta in a pending meta edit, keeping the author’s changes', () => {
		const registry = fakeRegistry(
			{ ...queuedPost.meta, beyondwords_generate_audio: '1' },
			{
				meta: {
					...queuedPost.meta,
					beyondwords_generate_audio: '0',
					beyondwords_language_code: 'en_GB',
				},
			}
		);

		receiveGeneratedPost( registry, {
			...generatedPost,
			meta: { ...generatedPost.meta, beyondwords_generate_audio: '1' },
		} );

		expect( registry.editPost ).toHaveBeenCalledWith(
			{
				meta: {
					beyondwords_content_id: ID,
					beyondwords_project_id: '9',
				},
			},
			{ undoIgnore: true }
		);
	} );
} );
