/**
 * WordPress dependencies
 */
import { Spinner } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { Fragment, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { selectIsAwaitingGeneration } from './await-generation';
import { useBeyondWordsPlayer, useHasPlayAudioAction } from './hooks';
import { store as generationStore } from './store';

/**
 * The message to show when the player did not (yet) embed.
 *
 * @param {string|undefined} status   Last-seen content status.
 * @param {boolean}          timedOut Whether polling gave up.
 *
 * @return {string|null} The message, or null when there is nothing to say.
 */
function terminalMessage( status, timedOut ) {
	if ( timedOut ) {
		return __(
			'Generation is taking longer than expected. Refresh to check again.',
			'speechkit'
		);
	}
	if ( status === 'error' ) {
		return __( 'Generation failed.', 'speechkit' );
	}
	if ( status === 'skipped' ) {
		return __( 'No content was generated.', 'speechkit' );
	}
	return null;
}

/**
 * The status line while, or after, waiting on a queued generate job.
 *
 * @param {Object}      wait            The wait.
 * @param {boolean}     wait.isAwaiting Whether the job is still pending.
 * @param {boolean}     wait.isSlow     Whether the job is taking a while.
 * @param {Object|null} wait.result     How the wait ended, if it did.
 *
 * @return {{isLoading: boolean, message: (string|null)}} What to show.
 */
function generationWaitState( { isAwaiting, isSlow, result } ) {
	if ( result?.failed ) {
		return {
			isLoading: false,
			message: __(
				'Could not check on the audio. Refresh to check again.',
				'speechkit'
			),
		};
	}

	if ( isAwaiting && ! result?.timedOut ) {
		return {
			isLoading: true,
			message: isSlow
				? __(
						'Generation is taking longer than expected.',
						'speechkit'
					)
				: null,
		};
	}

	return {
		isLoading: false,
		message: result
			? terminalMessage( result.status, result.timedOut )
			: null,
	};
}

export default function PlayAudio( { wrapper = Fragment } ) {
	const Wrapper = wrapper;

	const [ target, setTarget ] = useState( null );

	// Flat values only: useSelect compares shallowly.
	const {
		contentId,
		previewToken,
		projectId,
		sourceId,
		isAwaiting,
		isSlow,
		result,
	} = useSelect( ( select ) => {
		const { getCurrentPostId, getEditedPostAttribute } =
			select( 'core/editor' );
		const meta = getEditedPostAttribute( 'meta' ) ?? {};
		const { isGenerationSlow, getGenerationResult } =
			select( generationStore );

		return {
			contentId:
				meta.beyondwords_content_id ||
				meta.beyondwords_podcast_id ||
				meta.speechkit_podcast_id,
			previewToken: meta.beyondwords_preview_token,
			projectId: meta.beyondwords_project_id || meta.speechkit_project_id,
			sourceId: getCurrentPostId(),
			isAwaiting: selectIsAwaitingGeneration( select ),
			isSlow: isGenerationSlow(),
			result: getGenerationResult(),
		};
	}, [] );

	const hasPlayAudio = useHasPlayAudioAction();

	const { player, status, isPolling, timedOut } = useBeyondWordsPlayer( {
		target,
		projectId,
		sourceId,
		contentId,
		previewToken,
	} );

	// Only speak up once polling has settled without a player (error/skipped/
	// timeout). While polling, the spinner covers it.
	let isLoading = isPolling;
	let message =
		! isPolling && ! player ? terminalMessage( status, timedOut ) : null;

	// No player yet: a queued generate job may still be writing the content ID.
	if ( ! hasPlayAudio ) {
		( { isLoading, message } = generationWaitState( {
			isAwaiting,
			isSlow,
			result,
		} ) );

		if ( ! isLoading && ! message ) {
			return null;
		}
	}

	return (
		<Wrapper>
			<div className="beyondwords-player-box-wrapper">
				{ /* Live region scoped to the status text only, so the
				     player's own DOM isn't announced when it embeds. */ }
				{ ( isLoading || message ) && (
					<div role="status" aria-live="polite">
						{ isLoading && (
							<p className="beyondwords-player-loading">
								<Spinner />
								{ __( 'Generating…', 'speechkit' ) }
							</p>
						) }
						{ message && (
							<p className="beyondwords-player-message">
								{ message }
							</p>
						) }
					</div>
				) }
				{ /* Stays mounted while the player can load, so it has a stable target. */ }
				{ hasPlayAudio && <div ref={ setTarget }></div> }
			</div>
		</Wrapper>
	);
}
