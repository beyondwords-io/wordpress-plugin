/**
 * Wait for deferred (cron) generation to write a content ID, then hand off to the player.
 *
 * See doc/async-rest-migration.md.
 */

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { pollContentStatus } from '../../lib/poll-content-status';
import {
	SERVER_WRITTEN_META_KEYS,
	uneditedServerMetaKeys,
} from '../omit-unedited-meta';
import { hasPlayerContent } from './hooks';
import { store as generationStore } from './store';

export const GENERATION_PENDING_FIELD = 'beyondwords_generation_pending';

// VIP's cron runner usually starts a due job within a minute, but a backlog can take longer.
export const SLOW_AFTER_MS = 2 * 60 * 1000;
export const MAX_INTERVAL_MS = 30 * 1000;
export const TIMEOUT_MS = 15 * 60 * 1000;

/**
 * Map a polled post to a poll status; only `queued` keeps polling.
 *
 * @param {Object} post Post from `wp/v2`, with `meta` and the pending field.
 *
 * @return {string} `found`, `queued`, `error` or `skipped`.
 */
export function generationStatus( post ) {
	const meta = post?.meta ?? {};

	// The job writes the content ID before the preview token, so wait for it to end.
	if ( post?.[ GENERATION_PENDING_FIELD ] ) {
		return 'queued';
	}

	if ( hasPlayerContent( meta ) ) {
		return 'found';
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
 * @param {() => (Object|null)=}  options.savedPost The post as last saved, or null while saving.
 *
 * @return {Promise<{status: (string|undefined), timedOut: boolean, post: (Object|undefined)}>}
 *         The poll result and the last post fetched.
 */
export async function pollGeneration( { fetchPost, savedPost, ...options } ) {
	let post;

	const result = await pollContentStatus( {
		...options,
		fetchStatus: async () => {
			const before = savedPost?.();
			const fetched = await fetchPost();

			// A save around the request may have written newer meta than it read.
			if ( savedPost && ( before === null || before !== savedPost() ) ) {
				return { status: 'queued' };
			}

			post = fetched;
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
	const editedMeta = getPostEdits()?.meta;
	const meta = post.meta ?? {};

	// A pending meta edit holds the old values; refresh the ones the author hasn't changed.
	const keys = (
		editedMeta
			? uneditedServerMetaKeys( editedMeta, getCurrentPost()?.meta )
			: SERVER_WRITTEN_META_KEYS
	).filter( ( key ) => key in meta );

	registry
		.dispatch( 'core' )
		.receiveEntityRecords( 'postType', getCurrentPostType(), [ post ] );

	// Edited too, so a collaboration sync manager learns them; equal values leave the post clean.
	if ( keys.length ) {
		registry.dispatch( 'core/editor' ).editPost(
			{
				meta: Object.fromEntries(
					keys.map( ( key ) => [ key, meta[ key ] ] )
				),
			},
			{ undoIgnore: true }
		);
	}
}

/**
 * Wait on a queued or running generate job, then load what it wrote into the store.
 *
 * A plugin that renders nothing, so one wait runs whichever panels are open.
 */
export function GenerationWatcher() {
	const registry = useRegistry();
	const { resetGenerationWait, markGenerationSlow, finishGenerationWait } =
		useDispatch( generationStore );

	const { isAwaiting, path, savedAt } = useSelect( ( select ) => {
		const {
			getCurrentPostAttribute,
			getCurrentPostId,
			getCurrentPostType,
		} = select( 'core/editor' );
		const baseURL = select( 'core' ).getEntityConfig(
			'postType',
			getCurrentPostType()
		)?.baseURL;

		return {
			isAwaiting: selectIsAwaitingGeneration( select ),
			path: baseURL
				? `${ baseURL }/${ getCurrentPostId() }?context=edit&_fields=id,meta,${ GENERATION_PENDING_FIELD }`
				: null,
			savedAt: getCurrentPostAttribute( 'modified_gmt' ),
		};
	}, [] );

	// Each save starts afresh: it may queue a new job, or make the last result moot.
	useEffect( () => {
		resetGenerationWait();
	}, [ savedAt, resetGenerationWait ] );

	useEffect( () => {
		if ( ! isAwaiting || ! path ) {
			return;
		}

		const controller = new AbortController();
		const { getCurrentPost, isSavingPost } =
			registry.select( 'core/editor' );

		pollGeneration( {
			fetchPost: () => apiFetch( { path, signal: controller.signal } ),
			savedPost: () => ( isSavingPost() ? null : getCurrentPost() ),
			isHidden: () => document.hidden,
			signal: controller.signal,
			backoffAfterMs: SLOW_AFTER_MS,
			maxIntervalMs: MAX_INTERVAL_MS,
			timeoutMs: TIMEOUT_MS,
			onBackoff: markGenerationSlow,
		} )
			.then( ( { status, timedOut, post } ) => {
				if ( controller.signal.aborted ) {
					return;
				}

				// Received first, so a throw lands in the catch below as a broken wait.
				if ( ! timedOut ) {
					receiveGeneratedPost( registry, post );
				}

				finishGenerationWait( { status, timedOut, failed: false } );
			} )
			.catch( ( error ) => {
				if ( error?.name !== 'AbortError' ) {
					finishGenerationWait( {
						status: undefined,
						timedOut: false,
						failed: true,
					} );
				}
			} );

		return () => controller.abort();
	}, [
		isAwaiting,
		path,
		savedAt,
		registry,
		markGenerationSlow,
		finishGenerationWait,
	] );

	return null;
}
