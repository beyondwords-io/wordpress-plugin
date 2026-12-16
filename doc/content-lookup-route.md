# Content lookup route

Who may call `GET beyondwords/v1/projects/{projectId}/content/{beyondwordsId}`
and what it returns. Implemented in
[src/editor/components/inspect-panel/class-inspect-panel.php](../src/editor/components/inspect-panel/class-inspect-panel.php)
(`rest_api_permission()`, `can_read_content_details()`, `rest_api_response()`).

The route proxies the BeyondWords API with the site's API key. Both editors
use it to poll a post's audio status and to **Fetch** a typed Content ID.

## Why the ID is the secret

Anyone who can edit a post can store any Content ID on it: linking existing
audio by ID is a feature. So "the ID matches the one stored on the post" is not
a security boundary, and neither is the `source_id` the API returns (source IDs
are not namespaced per site). What protects content is that a content UUID
cannot be guessed. Source IDs (WordPress post IDs) and legacy numeric content
IDs can.

## Rules

A request needs all of:

1. `postId`, and `edit_post` for it.
2. A `projectId` that is the site's project ID setting or the post's own.
3. A `beyondwordsId` that is one of:
   - a UUID;
   - anything, if the user has the post type's `edit_others_posts` capability;
   - the ID already stored on the post, so the player poll still works for
     posts with a legacy numeric ID.

## Response

Only the fields the editors read are returned, never the title or body text:
`id`, `status`, `preview_token`, `language`, `body_voice_id` and `project_id`.

A lookup allowed only by the last rule above returns `status` and `project_id`
alone. Without `id` and `preview_token` it cannot be used to link or play the
audio.
