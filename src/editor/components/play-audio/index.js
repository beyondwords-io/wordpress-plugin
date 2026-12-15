/**
 * WordPress dependencies
 */
import { Spinner } from '@wordpress/components';
import { compose } from '@wordpress/compose';
import { withSelect } from '@wordpress/data';
import { Fragment, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { useAwaitGeneration } from './await-generation';
import { useBeyondWordsPlayer, useHasPlayAudioAction } from './hooks';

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

function PlayAudio( {
	contentId,
	previewToken,
	projectId,
	sourceId,
	wrapper = Fragment,
} ) {
	const Wrapper = wrapper;

	const [ target, setTarget ] = useState( null );

	const hasPlayAudio = useHasPlayAudioAction();
	const awaiting = useAwaitGeneration();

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
		isLoading = awaiting.isPolling;
		message = awaiting.isDone
			? terminalMessage( awaiting.status, awaiting.timedOut )
			: null;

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

export default compose( [
	withSelect( ( select ) => {
		const { getCurrentPostId, getEditedPostAttribute } =
			select( 'core/editor' );

		const beyondwordsProjectId =
			getEditedPostAttribute( 'meta' ).beyondwords_project_id;
		const speechkitProjectId =
			getEditedPostAttribute( 'meta' ).speechkit_project_id;

		const beyondwordsContentId =
			getEditedPostAttribute( 'meta' ).beyondwords_content_id;
		const beyondwordsPodcastId =
			getEditedPostAttribute( 'meta' ).beyondwords_podcast_id;
		const speechkitPodcastId =
			getEditedPostAttribute( 'meta' ).speechkit_podcast_id;

		const beyondwordsPreviewToken =
			getEditedPostAttribute( 'meta' ).beyondwords_preview_token;

		return {
			contentId:
				beyondwordsContentId ||
				beyondwordsPodcastId ||
				speechkitPodcastId,
			previewToken: beyondwordsPreviewToken,
			projectId: beyondwordsProjectId || speechkitProjectId,
			sourceId: getCurrentPostId(),
		};
	} ),
] )( PlayAudio );
