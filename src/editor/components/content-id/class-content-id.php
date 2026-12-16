<?php

declare( strict_types = 1 );

/**
 * BeyondWords Component: Content ID
 *
 * @package BeyondWords\Editor\Components
 * @author  Stuart McAlpine <stu@beyondwords.io>
 * @since   6.3.0
 * @since   7.0.0 Refactored to BeyondWords namespace with snake_case methods.
 */

namespace BeyondWords\Editor\Components;

/**
 * ContentId
 *
 * @since 6.3.0
 * @since 7.0.0 Refactored to BeyondWords namespace with snake_case methods.
 */
defined( 'ABSPATH' ) || exit;

class ContentId {

	/**
	 * Init.
	 *
	 * @since 6.3.0
	 * @since 7.0.0 Refactored to BeyondWords namespace with snake_case methods.
	 */
	public static function init() {
		add_action(
			'wp_loaded',
			function (): void {
				$post_types = \BeyondWords\Settings\Utils::get_compatible_post_types();

				if ( is_array( $post_types ) ) {
					foreach ( $post_types as $post_type ) {
						add_action( "save_post_{$post_type}", [ self::class, 'save'], 10 );
					}
				}
			}
		);
	}

	/**
	 * HTML output for this component.
	 *
	 * @since 6.3.0
	 * @since 7.0.0 Refactored to BeyondWords namespace with snake_case methods.
	 *
	 * @param \WP_Post $post The post object.
	 */
	public static function element( $post ) {
		$content_id       = \BeyondWords\Post\Meta::get_content_id( $post->ID ) ?: '';
		$project_id       = \BeyondWords\Post\Meta::get_project_id( $post->ID ) ?: get_option( 'beyondwords_project_id', '' );
		$post_type        = get_post_type( $post );
		$post_type_object = $post_type ? get_post_type_object( $post_type ) : null;
		$rest_base        = ( $post_type_object && ! empty( $post_type_object->rest_base ) ) ? $post_type_object->rest_base : $post_type;

		wp_nonce_field( 'beyondwords_content_id', 'beyondwords_content_id_nonce' );
		?>
		<div id="beyondwords-metabox-content-id">
			<p class="post-attributes-label-wrapper">
				<label for="beyondwords_content_id" class="post-attributes-label">
					<?php esc_html_e( 'Content ID', 'speechkit' ); ?>
				</label>
			</p>
			<?php // Firefox restores form state on reload under WP 6.7's admin headers. ?>
			<input
				type="text"
				id="beyondwords_content_id"
				name="beyondwords_content_id"
				class="beyondwords-metabox-content-id__input"
				value="<?php echo esc_attr( $content_id ); ?>"
				autocomplete="off"
			/>
			<input
				type="hidden"
				id="beyondwords_content_id_original"
				name="beyondwords_content_id_original"
				value="<?php echo esc_attr( $content_id ); ?>"
				autocomplete="off"
			/>
			<div class="beyondwords-metabox-content-id__actions">
				<button
					type="button"
					id="beyondwords__content-id--fetch"
					class="button"
					data-project-id="<?php echo esc_attr( $project_id ); ?>"
					data-rest-base="<?php echo esc_attr( $rest_base ); ?>"
				>
					<?php esc_html_e( 'Fetch', 'speechkit' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Save the meta when the post is saved.
	 *
	 * @since 6.3.0
	 * @since 7.0.0 Refactored to BeyondWords namespace with snake_case methods.
	 *
	 * @param int $post_id The ID of the post being saved.
	 */
	public static function save( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return $post_id;
		}

		if (
			! isset( $_POST['beyondwords_content_id_nonce'] ) ||
			! wp_verify_nonce(
				sanitize_key( $_POST['beyondwords_content_id_nonce'] ),
				'beyondwords_content_id'
			)
		) {
			return $post_id;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $post_id;
		}

		if ( ! isset( $_POST['beyondwords_content_id'] ) ) {
			return $post_id;
		}

		// Content IDs are interpolated into API URL paths, so they need a stricter
		// charset than sanitize_text_field() — see Meta::sanitize_content_id().
		$content_id = \BeyondWords\Post\Meta::sanitize_content_id(
			sanitize_text_field( wp_unslash( $_POST['beyondwords_content_id'] ) )
		);

		$original = isset( $_POST['beyondwords_content_id_original'] )
			? \BeyondWords\Post\Meta::sanitize_content_id(
				sanitize_text_field( wp_unslash( $_POST['beyondwords_content_id_original'] ) )
			)
			: '';

		// An untouched field can predate an ID written since the form loaded; see doc/async-rest-migration.md.
		if ( $content_id === $original ) {
			return $post_id;
		}

		update_post_meta( $post_id, 'beyondwords_content_id', $content_id );

		return $post_id;
	}
}
