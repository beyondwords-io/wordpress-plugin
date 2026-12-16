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
- The cron job runs `generate_deferred_audio_for_post()`, which re-checks
  eligibility (resolving an unset flag via Preselect, as the queuing save did)
  and passes the API response to `process_response()` → writes
  `beyondwords_project_id`, `beyondwords_content_id` and
  `beyondwords_preview_token` exactly as the synchronous path does. Language and
  voice meta are deliberately not copied back from the response: those keys hold
  explicit editor choices. No webhook/poll needed.
- An untouched Preselect leaves `beyondwords_generate_audio` unset, which only
  resolves during a REST save, so queuing the job stores the resolved `1`.
- Error meta is written when the job runs (≈1 cron tick later) rather than
  inline, so the editor surfaces an API error on its next load.

### Editor state while the job is queued

Deferral means the post-publish page load has **no content ID at all**, so there
is nothing for the content-status poll (`#566`) to query. Left alone, both
editors rendered no player, spinner or message until the author reloaded after
the job had run.

#### The pending flag

`Sync::schedule_audio_generation()` stamps the protected post meta
`_beyondwords_generation_pending` (`Sync::GENERATION_PENDING_META_KEY`) with the
time. The cron handler, `Sync::run_queued_generation()`, stamps it again when
the job starts and clears it in a `finally` when the job ends: success, API
failure, skip or ineligible post. It leaves the flag alone if a save during the
run queued another job. Trashing or deleting the post, or saving it with Remove
ticked, clears it along with the event; a queued job left behind by Remove would
fall back to Preselect and recreate the audio.

`Sync::is_generation_pending()` is true while the event is queued, and for
`Sync::GENERATION_RUNNING_TIMEOUT` (5 minutes) after a job starts. The flag
covers the running window, when cron has already dequeued the event so
`wp_next_scheduled()` is false. The timeout stops a job killed mid-run (a fatal
skips the `finally`) from leaving it set for good. The queue is checked before
the flag, and the handler stamps every job it starts, so a job queued before
7.3.0 (with no flag) still counts.

`Sync::process_response()` writes the content ID after the preview token, so a
reload or save response mid-job that sees the ID also sees its token. Both
editors' polls still treat a post as queued while the flag is set, even once it
has a content ID, so they receive the job's final meta. A Magic Embed job writes
no content ID: both polls count its client-side integration method and project
ID as done, and the classic editor then embeds by source ID.

The editors read it from a read-only `beyondwords_generation_pending` REST field
(`edit` context only) rather than registered meta: the block editor resends the
whole meta object on save, which would write a stale flag back after the job
cleared it.

#### Block editor

`selectIsAwaitingGeneration()`
([play-audio/await-generation.js](../src/editor/components/play-audio/await-generation.js))
is true when the flag is set and the post has nothing to play. The save that
queues the job returns the flag in its response, so the play-audio panel (and
the sidebar Preview panel) shows "Generating…" straight after publish, and on
any load while the job is pending.

`GenerationWatcher` then polls the post over `wp/v2` until the job ends and
puts what it wrote into the store with `receiveEntityRecords()`, which doesn't
mark the post dirty. It is registered as a plugin that renders nothing, so one
poll runs whichever panels are open, and keeps how the wait went in the
`beyondwords/generation` store for the panels to read. It also re-applies the
server-written keys as an `undoIgnore` edit: a value equal to the saved one
leaves the post clean, a pending meta edit no longer hides the new values, and a
collaborative editing session hears of them. Keys the author has edited are left
alone, by the same test as [Saves from a stale editor](#saves-from-a-stale-editor).
A response fetched while a save was in flight, or before one finished, may
predate what the save wrote, so it counts as `queued` and the poll goes on.

The existing `useBeyondWordsPlayer()` path takes over from there and still waits
for `processed` before embedding, so no 404 is CDN-cached. A job that ends
without an ID shows "Generation failed." (plus the error notice) or "No content
was generated."; a poll that breaks shows "Could not check on the audio.".

Cron on VIP can lag behind a busy queue, so after 2 minutes the poll backs off
(×1.5 a tick, up to 30 seconds) and says "Generation is taking longer than
expected." beside the spinner. It gives up after 15 minutes of visible time.

It polls rather than using a resolver: `getEntityRecord()` with `_fields`
short-circuits once the post is in the store, and a full refetch renders the
whole post on the server every tick. Heartbeat runs every 15 to 60 seconds, and
less often in a background tab, which is too slow for a panel the author is
watching.

#### Classic editor

`Metabox::awaiting_generation_embed()` covers the same window: when
`Sync::is_generation_pending()` is true but no content ID exists, it renders the
loading container with `data-post-id` / `data-await-content`. `awaitContentId()`
in `content-id/classic-metabox.js` then polls the post over `wp/v2` until the
job ends. Once the ID lands it sets the data attributes and hands off to
`initMetaboxPlayer()`; a job that ends without an ID shows the same messages as
the block editor.

#### Both editors

Both read the same flag and reuse `pollContentStatus()` by reporting `queued`
(already a non-terminal status) until the job ends, inheriting its hidden-tab
handling. The classic editor keeps the default 2-minute budget. Gating on a pending job matters: a post with nothing
queued has no audio coming, so a spinner there would never resolve.

### Saves from a stale editor

An editor loaded before the job (or another tab) wrote the content ID still
holds the old, usually empty, value. Saving it back would unlink audio that
still exists in BeyondWords, so neither editor sends server-written meta the
author hasn't changed:

- Classic: `ContentId::save()` writes the Content ID field only when it differs
  from the value the form loaded with (`beyondwords_content_id_original`).
  `awaitContentId()` also fills the field in once the ID lands.
- Block: the editor sends the whole meta object on any meta edit, so an
  `editor.preSavePost` filter
  ([omit-unedited-meta/index.js](../src/editor/components/omit-unedited-meta/index.js))
  drops the server-written keys (`SERVER_WRITTEN_META_KEYS`) the author
  hasn't changed, then resets those edits to the saved values so the next save
  doesn't resend them. Those hooks only fire from WordPress 6.7, which is why
  that is the minimum supported version.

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
