/**
 * External dependencies
 */
import { vi, describe, it, expect, beforeEach } from 'vitest';

/**
 * WordPress dependencies
 */
import { applyFilters, doAction } from '@wordpress/hooks';

/**
 * Internal dependencies
 */
import { uneditedServerMetaKeys } from './index';

const mockEditor = { current: {}, edited: {} };
const mockEditPost = vi.fn();

vi.mock( '@wordpress/data', () => ( {
	select: () => ( {
		getCurrentPost: () => ( { meta: mockEditor.current } ),
		getEditedPostAttribute: () => mockEditor.edited,
	} ),
	dispatch: () => ( { editPost: mockEditPost } ),
} ) );

const ID = '9279c9e0-e0b5-4789-9040-f44478ed3e9e';

describe( 'uneditedServerMetaKeys', () => {
	it( 'lists server-written keys the author has not changed', () => {
		const meta = {
			beyondwords_content_id: '',
			beyondwords_project_id: '',
			beyondwords_integration_method: 'rest-api',
			beyondwords_generate_audio: '0',
		};
		const persisted = {
			beyondwords_content_id: '',
			beyondwords_project_id: '',
			beyondwords_integration_method: 'rest-api',
			beyondwords_generate_audio: '1',
		};

		expect( uneditedServerMetaKeys( meta, persisted ) ).toEqual( [
			'beyondwords_content_id',
			'beyondwords_project_id',
			'beyondwords_integration_method',
		] );
	} );

	it( 'leaves out keys the author has changed', () => {
		expect(
			uneditedServerMetaKeys(
				{ beyondwords_content_id: ID, beyondwords_project_id: '1' },
				{ beyondwords_content_id: '', beyondwords_project_id: '1' }
			)
		).toEqual( [ 'beyondwords_project_id' ] );
	} );

	it( 'leaves out a cleared Content ID', () => {
		expect(
			uneditedServerMetaKeys(
				{ beyondwords_content_id: '' },
				{ beyondwords_content_id: ID }
			)
		).toEqual( [] );
	} );

	it( 'returns nothing without meta', () => {
		expect( uneditedServerMetaKeys( undefined, {} ) ).toEqual( [] );
		expect( uneditedServerMetaKeys( {}, undefined ) ).toEqual( [] );
	} );
} );

describe( 'save hooks', () => {
	beforeEach( () => {
		mockEditPost.mockClear();
	} );

	const saveWith = ( sentMeta, persistedAfter, editedAfter ) => {
		mockEditor.current = { beyondwords_content_id: '' };
		const sent = applyFilters( 'editor.preSavePost', { meta: sentMeta } );
		mockEditor.current = persistedAfter;
		mockEditor.edited = editedAfter;
		doAction( 'editor.savePost', {}, {} );
		return sent;
	};

	it( 'omits an unedited Content ID, then resets it to the saved one', () => {
		const sent = saveWith(
			{ beyondwords_content_id: '' },
			{ beyondwords_content_id: ID },
			{ beyondwords_content_id: '' }
		);

		expect( sent.meta ).toEqual( {} );
		expect( mockEditPost ).toHaveBeenCalledWith(
			{ meta: { beyondwords_content_id: ID } },
			{ undoIgnore: true }
		);
	} );

	it( 'resets a sent key the server cleared', () => {
		saveWith(
			{ beyondwords_content_id: '', beyondwords_delete_content: '1' },
			{ beyondwords_content_id: '', beyondwords_delete_content: '' },
			{ beyondwords_content_id: '', beyondwords_delete_content: '1' }
		);

		expect( mockEditPost.mock.calls[ 0 ][ 0 ].meta ).toEqual( {
			beyondwords_content_id: '',
			beyondwords_delete_content: '',
		} );
	} );

	it( 'keeps a change made while the save was running', () => {
		saveWith(
			{ beyondwords_generate_audio: '0' },
			{ beyondwords_generate_audio: '0' },
			{ beyondwords_generate_audio: '1' }
		);

		expect( mockEditPost.mock.calls[ 0 ][ 0 ].meta ).toEqual( {} );
	} );

	it( 'does nothing after an autosave', () => {
		applyFilters( 'editor.preSavePost', {
			meta: { beyondwords_content_id: '' },
		} );
		doAction( 'editor.savePost', {}, { isAutosave: true } );

		expect( mockEditPost ).not.toHaveBeenCalled();
	} );
} );
