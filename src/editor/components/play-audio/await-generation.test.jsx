// @vitest-environment jsdom

/**
 * External dependencies
 */
import { vi, describe, it, expect, beforeEach, afterEach } from 'vitest';

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import {
	createReduxStore,
	createRegistry,
	RegistryProvider,
} from '@wordpress/data';
import { createRoot, flushSync } from '@wordpress/element';

/**
 * Internal dependencies
 */
import {
	GENERATION_PENDING_FIELD,
	GenerationWatcher,
	generationStatus,
	pollGeneration,
	receiveGeneratedPost,
	selectIsAwaitingGeneration,
} from './await-generation';
import { store as generationStore } from './store';

vi.mock( '@wordpress/api-fetch', () => ( { default: vi.fn() } ) );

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

	it( 'is queued while a running job has yet to write the preview token', () => {
		expect(
			generationStatus( {
				...generatedPost,
				[ GENERATION_PENDING_FIELD ]: true,
			} )
		).toBe( 'queued' );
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
		const fetchPost = vi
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
		const fetchPost = vi.fn().mockResolvedValue( queuedPost );

		const result = await pollGeneration( {
			fetchPost,
			intervalMs: 1,
			timeoutMs: 10,
		} );

		expect( result.status ).toBe( 'queued' );
		expect( result.timedOut ).toBe( true );
	} );

	it( 'discards a response that a save overtook, and polls again', async () => {
		const savedPost = vi
			.fn()
			.mockReturnValueOnce( queuedPost )
			.mockReturnValue( { ...queuedPost } );
		const fetchPost = vi.fn().mockResolvedValue( generatedPost );

		const result = await pollGeneration( {
			fetchPost,
			savedPost,
			intervalMs: 1,
		} );

		expect( fetchPost ).toHaveBeenCalledTimes( 2 );
		expect( result.status ).toBe( 'found' );
	} );

	it( 'discards a response fetched while the post was saving', async () => {
		const savedPost = vi
			.fn()
			.mockReturnValueOnce( null )
			.mockReturnValue( queuedPost );
		const fetchPost = vi.fn().mockResolvedValue( generatedPost );

		await pollGeneration( { fetchPost, savedPost, intervalMs: 1 } );

		expect( fetchPost ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'stops when aborted', async () => {
		const controller = new AbortController();
		const fetchPost = vi.fn().mockImplementation( async () => {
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
		const receiveEntityRecords = vi.fn();
		const editPost = vi.fn();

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

	it( 'receives the post and re-applies the server-written meta as an edit', () => {
		const registry = fakeRegistry( queuedPost.meta );

		receiveGeneratedPost( registry, generatedPost );

		expect( registry.receiveEntityRecords ).toHaveBeenCalledWith(
			'postType',
			'post',
			[ generatedPost ]
		);
		expect( registry.editPost ).toHaveBeenCalledWith(
			{ meta: generatedPost.meta },
			{ undoIgnore: true }
		);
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

describe( 'GenerationWatcher', () => {
	let container;
	let root;

	beforeEach( () => {
		apiFetch.mockReset();
		container = document.createElement( 'div' );
		root = createRoot( container );
	} );

	afterEach( () => {
		flushSync( () => root.unmount() );
	} );

	/**
	 * A registry with stand-in editor and core stores around one post.
	 *
	 * @param {Object}  post                  The post as last saved.
	 * @param {Object}  options               Options.
	 * @param {boolean} options.receiveThrows Whether receiving a record throws.
	 * @return {Object} The registry.
	 */
	function fakeEditor( post, { receiveThrows = false } = {} ) {
		const registry = createRegistry();

		registry.register(
			createReduxStore( 'core/editor', {
				reducer: ( state = { post, edits: {} }, action ) => {
					if ( action.type === 'RECEIVE' ) {
						return {
							...state,
							post: { ...state.post, ...action.post },
						};
					}
					if ( action.type === 'EDIT' ) {
						return {
							...state,
							edits: { ...state.edits, ...action.edits },
						};
					}
					return state;
				},
				selectors: {
					getCurrentPost: ( state ) => state.post,
					getCurrentPostId: ( state ) => state.post.id,
					getCurrentPostType: () => 'post',
					getCurrentPostAttribute: ( state, key ) =>
						state.post[ key ],
					getEditedPostAttribute: ( state, key ) =>
						( key in state.edits ? state.edits : state.post )[
							key
						],
					getPostEdits: ( state ) => state.edits,
					isSavingPost: () => false,
				},
				actions: {
					editPost: ( edits ) => ( { type: 'EDIT', edits } ),
					receive: ( record ) => ( {
						type: 'RECEIVE',
						post: record,
					} ),
				},
			} )
		);

		registry.register(
			createReduxStore( 'core', {
				reducer: ( state = {} ) => state,
				selectors: {
					getEntityConfig: () => ( { baseURL: '/wp/v2/posts' } ),
				},
				actions: {
					receiveEntityRecords:
						( kind, name, [ record ] ) =>
						( { registry: { dispatch } } ) => {
							if ( receiveThrows ) {
								throw new Error( 'Nope' );
							}
							dispatch( 'core/editor' ).receive( record );
						},
				},
			} )
		);

		registry.register( generationStore );

		return registry;
	}

	/**
	 * Render the watcher, then let its poll settle.
	 *
	 * @param {Object} registry The registry to render it in.
	 */
	async function renderWatcher( registry ) {
		flushSync( () =>
			root.render(
				<RegistryProvider value={ registry }>
					<GenerationWatcher />
				</RegistryProvider>
			)
		);
		await settle();
	}

	// Lets the poll's promises and any re-render they schedule run.
	const settle = async () => {
		for ( let i = 0; i < 5; i++ ) {
			await new Promise( ( resolve ) => setTimeout( resolve ) );
		}
	};

	const pendingPost = {
		...queuedPost,
		status: 'publish',
		modified_gmt: '2026-12-15T10:00:00',
	};

	it( 'puts a finished job into the store and records how it ended', async () => {
		apiFetch.mockResolvedValue( generatedPost );
		const registry = fakeEditor( pendingPost );

		await renderWatcher( registry );

		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( apiFetch.mock.calls[ 0 ][ 0 ].path ).toBe(
			`/wp/v2/posts/1?context=edit&_fields=id,meta,${ GENERATION_PENDING_FIELD }`
		);
		expect(
			registry.select( 'core/editor' ).getCurrentPost().meta
		).toEqual( generatedPost.meta );
		expect(
			registry.select( generationStore ).getGenerationResult()
		).toEqual( { status: 'found', timedOut: false, failed: false } );
	} );

	it( 'marks the wait as failed when the post cannot be received', async () => {
		apiFetch.mockResolvedValue( generatedPost );
		const registry = fakeEditor( pendingPost, { receiveThrows: true } );

		await renderWatcher( registry );

		expect(
			registry.select( generationStore ).getGenerationResult()
		).toMatchObject( { failed: true } );
	} );

	it( 'does not poll when nothing is pending', async () => {
		const registry = fakeEditor( {
			...pendingPost,
			[ GENERATION_PENDING_FIELD ]: false,
		} );

		await renderWatcher( registry );

		expect( apiFetch ).not.toHaveBeenCalled();
	} );

	it( 'starts afresh when a save queues another job', async () => {
		apiFetch.mockResolvedValueOnce( {
			id: 1,
			meta: {},
			[ GENERATION_PENDING_FIELD ]: false,
		} );
		const registry = fakeEditor( pendingPost );

		await renderWatcher( registry );
		expect(
			registry.select( generationStore ).getGenerationResult()
		).toMatchObject( { status: 'skipped' } );

		apiFetch.mockResolvedValueOnce( generatedPost );
		registry.dispatch( 'core/editor' ).receive( {
			[ GENERATION_PENDING_FIELD ]: true,
			modified_gmt: '2026-12-15T10:05:00',
		} );
		await settle();

		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
		expect(
			registry.select( generationStore ).getGenerationResult()
		).toEqual( { status: 'found', timedOut: false, failed: false } );
	} );
} );
