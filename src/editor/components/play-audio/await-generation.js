/**
 * Wait for deferred (cron) generation to write a content ID, then hand off to the player.
 *
 * See doc/async-rest-migration.md.
 */

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useRegistry, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { pollContentStatus } from '../../lib/poll-content-status';
import { uneditedServerMetaKeys } from '../omit-unedited-meta';
import { hasPlayerContent } from './hooks';

export const GENERATION_PENDING_FIELD = 'beyondwords_generation_pending';

/**
 * Map a polled post to a poll status; only `queued` keeps polling.
 *
 * @param {Object} post Post from `wp/v2`, with `meta` and the pending field.
 *
 * @return {string} `found`, `queued`, `error` or `skipped`.
 */
export function generationStatus( post ) {
	const meta = post?.meta ?? {};

	if ( hasPlayerContent( meta ) ) {
		return 'found';
	}

	if ( post?.[ GENERATION_PENDING_FIELD ] ) {
		return 'queued';
	}

	return meta.beyondwords_error_message ? 'error' : 'skipped';
}

/**
 * Whether the editor is waiting on a queued or running generate job.
 *
 * Pending posts never preview, so they don't wait either.
 *
 * @param {(store: string) => Object} select Redux-style select() from `@wordpress/data`.
 *
 * @return {boolean} True while the job has yet to write a content ID.
 */
export function selectIsAwaitingGeneration( select ) {
	const { getCurrentPostAttribute, getEditedPostAttribute } =
		select( 'core/editor' );

	return (
		Boolean( getCurrentPostAttribute( GENERATION_PENDING_FIELD ) ) &&
		getEditedPostAttribute( 'status' ) !== 'pending' &&
		! hasPlayerContent( getEditedPostAttribute( 'meta' ) )
	);
}

/**
 * Poll the post itself until generation is no longer queued.
 *
 * @param {Object}                options           pollContentStatus() options, with `fetchPost` for `fetchStatus`.
 * @param {() => Promise<Object>} options.fetchPost Fetches the post.
 *
 * @return {Promise<{status: (string|undefined), timedOut: boolean, post: (Object|undefined)}>}
 *         The poll result and the last post fetched.
 */
export async function pollGeneration( { fetchPost, ...options } ) {
	let post;

	const result = await pollContentStatus( {
		...options,
		fetchStatus: async () => {
			post = await fetchPost();
			return { status: generationStatus( post ) };
		},
	} );

	return { ...result, post };
}

/**
 * Put the meta the job wrote into the editor store without marking the post dirty.
 *
 * @param {Object} registry `@wordpress/data` registry.
 * @param {Object} post     Post from `wp/v2`, with `id`, `meta` and the pending field.
 */
export function receiveGeneratedPost( registry, post ) {
	const { getCurrentPost, getCurrentPostType, getPostEdits } =
		registry.select( 'core/editor' );

	// A pending meta edit holds the old values; refresh the ones the author hasn't changed.
	const keys = uneditedServerMetaKeys(
		getPostEdits()?.meta,
		getCurrentPost()?.meta
	);

	registry
		.dispatch( 'core' )
		.receiveEntityRecords( 'postType', getCurrentPostType(), [ post ] );

	if ( keys.length ) {
		registry.dispatch( 'core/editor' ).editPost(
			{
				meta: Object.fromEntries(
					keys.map( ( key ) => [ key, post.meta[ key ] ] )
				),
			},
			{ undoIgnore: true }
		);
	}
}

/**
 * Wait on a queued or running generate job, then load what it wrote into the store.
 *
 * @return {{isPolling: boolean, isDone: boolean, status: (string|undefined), timedOut: boolean}}
 *         The wait state; `isDone` once it ended without a player to hand off to.
 */
export function useAwaitGeneration() {
	const registry = useRegistry();

	const { isAwaiting, path } = useSelect( ( select ) => {
		const { getCurrentPostId, getCurrentPostType } =
			select( 'core/editor' );
		const baseURL = select( 'core' ).getEntityConfig(
			'postType',
			getCurrentPostType()
		)?.baseURL;

		return {
			isAwaiting: selectIsAwaitingGeneration( select ),
			path: baseURL
				? `${ baseURL }/${ getCurrentPostId() }?context=edit&_fields=id,meta,${ GENERATION_PENDING_FIELD }`
				: null,
		};
	}, [] );

	const [ state, setState ] = useState( {
		isDone: false,
		status: undefined,
		timedOut: false,
	} );

	useEffect( () => {
		if ( ! isAwaiting || ! path ) {
			return;
		}

		const controller = new AbortController();

		setState( { isDone: false, status: undefined, timedOut: false } );

		pollGeneration( {
			fetchPost: () => apiFetch( { path, signal: controller.signal } ),
			isHidden: () => document.hidden,
			signal: controller.signal,
		} )
			.then( ( { status, timedOut, post } ) => {
				if ( controller.signal.aborted ) {
					return;
				}

				setState( { isDone: true, status, timedOut } );

				if ( ! timedOut ) {
					receiveGeneratedPost( registry, post );
				}
			} )
			.catch( () => {
				// Aborted (unmount or dependency change) — nothing to do.
			} );

		return () => controller.abort();
	}, [ isAwaiting, path, registry ] );

	return {
		isPolling: isAwaiting && ! state.isDone,
		isDone: state.isDone,
		status: state.status,
		timedOut: state.timedOut,
	};
}
