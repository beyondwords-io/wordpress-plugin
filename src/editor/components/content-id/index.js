/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import {
	Button,
	Flex,
	FlexItem,
	TextControl,
	Spinner,
} from '@wordpress/components';
import { useSelect, useDispatch, select } from '@wordpress/data';
import { Fragment, useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

const updatePostMeta = ( postId, meta ) => {
	const postType = select( 'core/editor' ).getCurrentPostType();
	const postTypeInfo = select( 'core' ).getPostType( postType );
	const restBase = postTypeInfo?.rest_base || postType;

	return apiFetch( {
		path: `/wp/v2/${ restBase }/${ postId }`,
		method: 'POST',
		data: { meta },
	} );
};
export function ContentId( { wrapper } ) {
	const Wrapper = wrapper || Fragment;

	const { editPost } = useDispatch( 'core/editor' );

	const postId = useSelect(
		() => select( 'core/editor' ).getCurrentPostId(),
		[]
	);

	const savedContentId = useSelect(
		() =>
			select( 'core/editor' ).getEditedPostAttribute( 'meta' )
				?.beyondwords_content_id || '',
		[]
	);

	const settingsProjectId = useSelect( () => {
		const metaProjectId =
			select( 'core/editor' ).getEditedPostAttribute(
				'meta'
			)?.beyondwords_project_id;
		const settings = select( 'beyondwords/settings' ).getSettings() || {};

		return metaProjectId || settings.projectId;
	}, [] );

	const restUrl = useSelect(
		() => select( 'beyondwords/settings' ).getSettings()?.restUrl,
		[]
	);

	// How core itself decides between Publish and Submit for Review.
	const canLink = useSelect(
		() =>
			!! select( 'core/editor' ).getCurrentPost()?._links?.[
				'wp:action-publish'
			],
		[]
	);

	const [ contentId, setContentId ] = useState( savedContentId );
	const [ isLoading, setIsLoading ] = useState( false );

	// Keep local state in sync when savedContentId changes externally.
	useEffect( () => {
		setContentId( savedContentId );
	}, [ savedContentId ] );

	const handleFetch = async () => {
		if ( ! contentId || ! settingsProjectId ) {
			return;
		}

		setIsLoading( true );

		// Plain permalinks put `?rest_route=` in the REST root.
		const separator = restUrl?.includes( '?' ) ? '&' : '?';

		try {
			const response = await fetch(
				`${ restUrl }beyondwords/v1/projects/${ encodeURIComponent(
					settingsProjectId
				) }/content/${ encodeURIComponent(
					contentId
				) }${ separator }postId=${ encodeURIComponent( postId ) }`,
				{
					credentials: 'same-origin',
					headers: {
						'X-WP-Nonce': window.wpApiSettings?.nonce,
					},
				}
			);

			if ( ! response.ok ) {
				const errorMeta = {
					beyondwords_content_id: contentId,
					beyondwords_error_message: __(
						'Failed to fetch content. Please check the Content ID.',
						'speechkit'
					),
				};

				await updatePostMeta( postId, errorMeta );
				editPost( { meta: errorMeta } );
				return;
			}

			const data = await response.json();

			/* eslint-disable camelcase */
			const { body_voice_id, id, language, preview_token, project_id } =
				data;

			const meta = {
				beyondwords_generate_audio: '0',
				beyondwords_project_id: String( project_id || '' ),
				beyondwords_content_id: id || '',
				beyondwords_preview_token: preview_token || '',
				beyondwords_language_code: language || '',
				beyondwords_body_voice_id: String( body_voice_id || '' ),
				beyondwords_delete_content: '',
				beyondwords_error_message: '',
			};
			/* eslint-enable camelcase */

			await updatePostMeta( postId, meta );
			editPost( { meta } );

			setContentId( id || '' );
		} catch {
			const errorMeta = {
				beyondwords_content_id: contentId,
				beyondwords_error_message: __(
					'Failed to fetch content. Please check the Content ID.',
					'speechkit'
				),
			};

			try {
				await updatePostMeta( postId, errorMeta );
			} catch {
				// Persist failed — still update local editor state below.
			}
			editPost( { meta: errorMeta } );
		} finally {
			setIsLoading( false );
		}
	};

	return (
		<Wrapper>
			<Flex align="flex-end" gap={ 2 }>
				<FlexItem isBlock>
					<TextControl
						label={ __( 'Content ID', 'speechkit' ) }
						value={ contentId }
						onChange={ setContentId }
						disabled={ isLoading || ! canLink }
						help={
							! canLink &&
							__(
								'Only users who can publish this post can change the Content ID.',
								'speechkit'
							)
						}
						__nextHasNoMarginBottom
						__next40pxDefaultSize
					/>
				</FlexItem>
				{ canLink && (
					<FlexItem>
						<Button
							variant="secondary"
							onClick={ handleFetch }
							disabled={ isLoading || ! contentId }
							__next40pxDefaultSize
						>
							{ isLoading ? (
								<Spinner style={ { margin: 0 } } />
							) : (
								__( 'Fetch', 'speechkit' )
							) }
						</Button>
					</FlexItem>
				) }
			</Flex>
		</Wrapper>
	);
}

export default ContentId;
