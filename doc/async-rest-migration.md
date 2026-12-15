# Async REST / non-blocking API calls

Goal: keep blocking BeyondWords API requests off the hot paths — page render and
the save request.

## How it works

### Read caching

The editor-dropdown reads go through `Client::cached_get()`, which stores the
decoded response in a transient:
[src/api/class-client.php](../src/api/class-client.php).

- `Client::get_languages()`
- `Client::get_voices()` (and `get_voice()`, which filters that list)
- `Client::get_project()`
- `Client::get_video_settings()`
- `Client::get_summarization_settings_templates()`
- `Client::get_video_settings_templates()`

These power both the block-editor REST proxies and the classic-editor render, so
both get fewer and more resilient API calls.

- The cache key is salted with the project ID + API key, so changing either
  invalidates implicitly — no flush needed, which matters on object-cache hosts
  (e.g. VIP) where `_transient_*` rows can't be enumerated.
- Successful 2xx array responses are cached for `Client::CACHE_TTL` (15
  minutes).
- Failures are negative-cached: an empty array is stored for the shorter
  `Client::CACHE_TTL_ON_ERROR` (2 minutes). Because `cached_get()` returns any
  value it finds (`false !== $cached`), that stored `[]` short-circuits the next
  fetch, so an unreachable API is probed at most once per interval rather than
  on every render.
- Requests use `Client::DEFAULT_REQUEST_TIMEOUT` (3 seconds), except voices,
  which uses `Client::VOICES_REQUEST_TIMEOUT` (8 seconds) — it is the one slow
  endpoint, and the default would abandon (and then negative-cache) many
  cold-cache fetches.

### Background create/update (VIP only)

The blocking `create_audio`/`update_audio` call on `wp_after_insert_post` made
saving slow. `Sync::on_add_or_update_post()` defers `generate_audio_for_post()`
to a WP-Cron single event (`Sync::GENERATE_AUDIO_CRON_HOOK`) so the save request
returns immediately: [src/post/class-sync.php](../src/post/class-sync.php).

- **Gated to WordPress VIP only** (`Sync::is_async_generation_enabled()`), detected
  by VIP-only cron symbols (`Automattic\WP\Cron_Control\Main`,
  `wpcom_vip_schedule_single_event`, `VIP_GO_APP_ENVIRONMENT`). Off-VIP, WP-Cron
  is traffic-triggered and unreliable, so we keep the synchronous call. VIP runs
  WP-Cron from a real system cron, so the deferred job fires promptly.
- Overridable via the `beyondwords_async_generate_audio` filter.
- The cron job re-runs `generate_audio_for_post()`, which re-checks eligibility
  and passes the API response to `process_response()` → writes
  `beyondwords_project_id`, `beyondwords_content_id` and
  `beyondwords_preview_token` exactly as the synchronous path does. Language and
  voice meta are deliberately not copied back from the response: those keys hold
  explicit editor choices. No webhook/poll needed.
- Error meta is written when the job runs (≈1 cron tick later) rather than
  inline, so the editor surfaces an API error on its next load.

### Editor state while the job is queued

Deferral means the post-publish page load has **no content ID at all**, so there
is nothing for the content-status poll (`#566`) to query. Left alone the classic
metabox rendered the "Player" heading and nothing else — no player, no spinner,
no message — until the author reloaded.

`Metabox::awaiting_generation_embed()` covers that window: when
`wp_next_scheduled( Sync::GENERATE_AUDIO_CRON_HOOK, … )` is set but no content ID
exists, it renders the loading container with `data-post-id` /
`data-await-content`. `awaitContentId()` in `content-id/classic-metabox.js` then
polls the post's own meta over `wp/v2` until the cron job writes an ID, sets the
data attributes and hands off to `initMetaboxPlayer()` — so the player still
waits for `processed` rather than embedding a 404 the CDN would cache.

It reuses `pollContentStatus()` by reporting `queued` (already a non-terminal
status) until the ID lands, inheriting the time budget, hidden-tab handling and
supersede token. Gating on the scheduled job matters: a post with nothing queued
has no audio coming, so a spinner there would never resolve.

The block editor can't call `wp_next_scheduled()`, so `Sync::register_rest_generation_queued()`
adds an `edit`-context REST field, `beyondwords_generation_queued`, to every
compatible post type. It is in the save response, so the editor knows straight
after publishing. While it is true and there is no content ID,
`useAwaitQueuedGeneration()` in
[play-audio/hooks.js](../src/editor/components/play-audio/hooks.js) shows
"Generating…" and polls the post on the `pollContentStatus()` schedule with
`_fields=id,meta,beyondwords_generation_queued`, so each poll skips rendering
the post body. (Core-data's `getEntityRecord( …, { _fields } )` can't poll: its
resolver returns early once the stored record has those fields, even after
invalidation.) When the field turns false it hands the result to core-data's
`receiveEntityRecords()`, which merges those fields into the saved record and
leaves title, content and unsaved edits alone. The merged meta carries the
content ID or error the job wrote, so the existing content-status poll or the
error notice takes over without a reload.

### Background delete (VIP only)

The trash and permanent-delete handlers use the same mechanism.
`Sync::on_trash_post()` and `Sync::on_delete_post()` call
`delete_audio_for_post_or_defer()`, which on VIP schedules
`Sync::DELETE_AUDIO_CRON_HOOK` via `schedule_audio_deletion()` and off VIP
deletes inline.

- The cron event carries the BeyondWords project + content IDs, not a post ID:
  the meta is wiped (trash) or the post row is gone (permanent delete) by the
  time the job runs. `Sync::delete_audio_by_ids()` handles the event and calls
  `Client::delete_audio_by_ids()`.
- Both handlers first call `unschedule_audio_generation()` to drop any pending
  generate event for the post.
- The save-time "delete content" branch in `Sync::on_add_or_update_post()`
  (`beyondwords_delete_content` meta) still deletes synchronously.

### Bulk generation

`Sync::bulk_generate_audio_for_posts()` backs the posts-list "Generate audio"
bulk action ([src/posts-list/class-bulk-edit.php](../src/posts-list/class-bulk-edit.php)).
It sets `beyondwords_generate_audio` meta on every selected post, then:

- On VIP, queues one cron event per post and returns immediately.
- Off VIP, generates inline up to `Sync::BULK_GENERATE_SYNC_LIMIT` (10) — each
  post is a blocking API call, so the cap keeps the batch inside execution
  limits. Posts without a content ID are processed first, so re-running the
  action makes forward progress. The remainder is reported as a `deferred`
  count and surfaced by `Notices::deferred_notice()`
  ([src/posts-list/class-notices.php](../src/posts-list/class-notices.php));
  their generate flag is already set, so re-running the action completes them.

Each inline generate is counted as `generated`, `skipped` or `failed`. Skipped
means there was nothing to do, not that anything went wrong: an ineligible post
status, an existing recording with `BEYONDWORDS_AUTOREGENERATE` off, or another
request already creating the audio ([source-id-race.md](source-id-race.md)).
`Sync::generate_audio_result()` carries that outcome alongside the API response,
because a falsy response alone can't tell the two apart —
`Sync::generate_audio_for_post()` still returns just the response, so the save
and cron callers are unaffected. `Notices::skipped_notice()` surfaces the count.

## Known limitations

### Classic-editor server-side reads

The block editor is fully async (it populates dropdowns from the
`beyondwords/v1` REST proxies via React). The classic editor still calls the API
**server-side during metabox render**:

- `SelectVoice::element()` → `get_languages()` + `get_voices()`
- `SettingsFields::render_content_section()` → `get_summarization_settings_templates()`
- `SettingsFields::render_format_section()` → `get_video_settings_templates()` + `get_video_settings()`

Read caching (above) means these only hit the network on a cold cache, so the
per-render blocking is largely mitigated.

Removing it entirely is partly done.
[src/editor/components/select-voice/classic-metabox.js](../src/editor/components/select-voice/classic-metabox.js)
already fetches from the REST proxies — `hydrate()` re-fetches the saved
language's voices on load, and `applyProjectDefaultLanguage()` fetches
`/projects/{id}` when Customize is switched on — so the model/voice dropdowns
could be rendered empty and filled client-side.
The language list has no client-side fetch, and
[src/editor/components/settings-fields/classic-metabox.js](../src/editor/components/settings-fields/classic-metabox.js)
does no fetching at all, so its template and video-size dropdowns would need one
written from scratch.

Not a priority: classic-on-VIP is rare and the rewrite touches the render + JS
of both components plus their Cypress specs. The REST proxies it needs already
exist (`/languages`, `/languages/{code}/voices`,
`/summarization-settings-templates`, `/video-settings-templates`,
`/projects/{id}`, `/projects/{id}/video-settings`).
