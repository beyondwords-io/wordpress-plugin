/**
 * WordPress dependencies
 */
import { addAction, addFilter } from '@wordpress/hooks';
import { dispatch, select } from '@wordpress/data';

// Written by the server after the editor loads; see doc/async-rest-migration.md.
export const SERVER_WRITTEN_META_KEYS = [
	'beyondwords_content_id',
	'beyondwords_project_id',
	'beyondwords_preview_token',
	'beyondwords_integration_method',
	'beyondwords_error_message',
	'beyondwords_generate_audio',
];

/**
 * Server-written meta keys the author hasn't changed since the last save.
 *
 * @param {Object} meta          Meta about to be saved.
 * @param {Object} persistedMeta Meta as last received from the server.
 * @return {string[]} Meta keys.
 */
export function uneditedServerMetaKeys( meta, persistedMeta ) {
	if ( ! meta || ! persistedMeta ) {
		return [];
	}

	return SERVER_WRITTEN_META_KEYS.filter(
		( key ) => key in meta && meta[ key ] === persistedMeta[ key ]
	);
}

let sentMeta = null;

addFilter(
	'editor.preSavePost',
	'beyondwords/omit-unedited-meta',
	( edits ) => {
		sentMeta = edits?.meta ?? null;

		const omittedKeys = uneditedServerMetaKeys(
			edits?.meta,
			select( 'core/editor' ).getCurrentPost()?.meta
		);

		if ( ! omittedKeys.length ) {
			return edits;
		}

		const meta = { ...edits.meta };
		omittedKeys.forEach( ( key ) => delete meta[ key ] );

		return { ...edits, meta };
	}
);

// Trimmed meta stops core clearing the saved edits, so match them to the server here.
addAction(
	'editor.savePost',
	'beyondwords/omit-unedited-meta',
	( post, options ) => {
		const persistedMeta = select( 'core/editor' ).getCurrentPost()?.meta;
		const editedMeta =
			select( 'core/editor' ).getEditedPostAttribute( 'meta' );

		// An autosave leaves the current post untouched, so there is nothing to reset to.
		if (
			sentMeta &&
			persistedMeta &&
			editedMeta &&
			! options?.isAutosave
		) {
			const meta = Object.fromEntries(
				Object.keys( sentMeta )
					// Keep anything the author changed while the save was running.
					.filter( ( key ) => editedMeta[ key ] === sentMeta[ key ] )
					.filter( ( key ) => key in persistedMeta )
					.map( ( key ) => [ key, persistedMeta[ key ] ] )
			);

			dispatch( 'core/editor' ).editPost(
				{ meta },
				{ undoIgnore: true }
			);
		}

		sentMeta = null;
	}
);
