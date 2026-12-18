# AGENTS.md

Conventions for working in the BeyondWords WordPress plugin codebase. These apply to humans and AI agents alike. Keep this file authoritative — update it when conventions change.

## Non-negotiables

1. **WordPress VIP compatibility is paramount.** All new and modified code must pass the `WordPress-VIP-Go` PHPCS ruleset without `phpcs:ignore` exceptions. If a sniff fires, fix the underlying code, not the comment.
2. **WordPress coding standards must be followed for both PHP and JavaScript — no exceptions.** Format new code accordingly; reformat surrounding code when you touch it.
3. **Keep documentation minimal — comments explain *why*, never *how*.** One line per inline comment; anything longer belongs in a [doc/](doc/) markdown file. Over-documenting is a defect, not diligence. See [Documentation](#documentation) — this rule applies to every edit you make.
4. **Every PR is listed in the changelog before it merges into `main`.** One bullet in the current unreleased block of [readme.txt](readme.txt): the PR link and a one-line title. The linked PR carries the full detail. See [Documentation rule 5](#5-every-pr-gets-one-changelog-entry-before-it-merges).

This file is the single source of truth — conventions are never restated elsewhere. Agents that don't load it by default are pointed here instead: [CLAUDE.md](CLAUDE.md) imports it via `@AGENTS.md`, and [.github/copilot-instructions.md](.github/copilot-instructions.md) links to it. Add a new agent's bootstrap file the same way, as a pointer.

## File structure

All PHP under `src/` follows the same WordPress-style layout:

```
src/
  posts-list/     class-{name}.php       — `edit.php` posts list-screen UI (column, bulk-edit, notices)
  api/             class-client.php       — outbound BeyondWords HTTP API wrapper
  compatibility/   class-{name}.php       — third-party plugin compatibility shims
  core/            class-{name}.php       — bootstrap, env, updater, uninstaller (cross-cutting plumbing)
  editor/                                 — everything that lives inside an editor screen
    block/         class-assets.php       — block editor JS bootstrap (PHP enqueue) + per-slot pages
      {sidebar,document-setting,prepublish}/index.js — `registerPlugin()` slots
      index.js                            — block editor JS entry, calls registerPlugin() per slot
    classic/       class-{metabox,assets}.php + classic.css — classic editor metabox container + assets
    components/    {feature}/             — reusable PHP+JS UI bits, consumed by both editor types
  player/          class-{name}.php       — front-end player + renderer/{base,amp,javascript}
  post/            class-{name}.php       — pure post-domain utilities (Sync, Meta, Head, Content)
  settings/        class-{name}.php       — plugin settings page + REST endpoints
  site-health/     class-{name}.php       — Site Health debug panel
  index.js         build entry that requires each block-editor page + each component
```

- **One class per file.** File name is `class-{kebab-case-name}.php` (e.g. `class-client.php` in `BeyondWords\Api` → `Client`).
- **1–2 levels of nesting.** Pure-PHP utilities sit at the feature root (`src/post/class-meta.php`). Components that bundle JS/CSS get their own subfolder so assets travel with the PHP (`src/editor/components/add-player/{class-add-player.php,index.js,add-player.css}`).
- **JS folders use kebab-case** to match the PHP folder convention (`src/editor/components/add-player/`, `src/editor/block/document-setting/`).
- **Group by feature, not by class type.** `Fields` lives next to `Tabs` because they're both part of the settings feature, not in a separate `Fields/` folder.

### Editor folder layout

Everything that *renders inside an editor screen* lives under `src/editor/`. The split inside is:

- **`block/`** — block-editor pages/slots. Each subfolder (`sidebar/`, `document-setting/`, `prepublish/`) registers a single `@wordpress/plugins` slot. `block/index.js` is the JS bootstrap that calls `registerPlugin()` for each slot; `block/class-assets.php` (`BeyondWords\Editor\Block\Assets`) registers the bundled JS via `enqueue_block_editor_assets`.
- **`classic/`** — classic-editor pages. Currently just the `BeyondWords` metabox container (`class-metabox.php`) plus its asset enqueue (`class-assets.php`) and stylesheet (`classic.css`); both classes live in `BeyondWords\Editor\Classic`. The metabox renders all the inline components from `components/`. Classic-editor JS for individual components (e.g. `classic-metabox.js`) lives **inside the component folder** alongside its block-editor `index.js` — not here.
- **`components/`** — reusable PHP+JS UI bits consumed by both editor types. Each subfolder has any subset of: a main `class-{feature}.php`, a sibling `class-assets.php`, an `index.js` (block-editor), a `classic-metabox.js` (classic-editor), CSS files. The main class exposes a static `element( $post )` method that the metabox renders inline; the `index.js` registers a block-editor component that mounts in one of the `block/` slots.

### Per-feature role files

Inside a feature folder, split distinct PHP responsibilities into role-named classes. A folder may contain any subset of:

| File                         | Class FQN                                  | Responsibility                                              |
|------------------------------|--------------------------------------------|-------------------------------------------------------------|
| `class-{feature}.php`        | `BeyondWords\…\{Feature}`                  | Main feature: REST routes, save handlers, render, etc.      |
| `class-assets.php`           | `BeyondWords\…\{Feature}\Assets`           | `wp_enqueue_script` / `wp_enqueue_style` registrations      |

The role classes live in a **nested namespace** named after the parent feature (`BeyondWords\Editor\Components\InspectPanel\Assets`), so each role gets its own short class name (`Assets`, …) without colliding with other features. The main feature class stays in the parent namespace (`BeyondWords\Editor\Components\InspectPanel`); the two coexist because PHP treats the namespace and the class identifier as distinct symbols.

Reserved top-level classes (don't reuse these names for per-feature files):

- `BeyondWords\Post\Meta` — read-side accessors over BeyondWords post meta (`get_content_id`, `has_content`, `get_project_id`, etc.). Lives at [src/post/class-meta.php](src/post/class-meta.php).

If a feature folder's only PHP responsibility is asset enqueue (e.g. `src/editor/components/error-notice/`, `src/editor/components/sidebar/`), skip the main `class-{feature}.php` entirely — only `class-assets.php` is needed.

Every role class follows the same `init()`-as-entry-point convention as main feature classes; wire them into [src/core/class-plugin.php](src/core/class-plugin.php) explicitly.

## Class structure

```php
<?php
declare( strict_types = 1 );

namespace BeyondWords\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Tab registration for the BeyondWords settings page.
 */
class Tabs {

	/**
	 * Register WordPress hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
	}

	public static function register(): void {
		// Cross-namespace references use FQN — see "Class references" below.
		\BeyondWords\Core\Utils::is_edit_screen();
	}
}
```

Rules:

- **Namespaces are required.** Top-level namespace is `BeyondWords\`, then the feature (e.g. `BeyondWords\Settings`). Class names stay short.
- **Static methods only.** No instances, no constructors, no DI. State lives in WordPress options/transients/post meta, not in objects.
- **`init()` is the entry point.** It owns all `add_action`/`add_filter` registrations for the class. It must be idempotent.
- **No bottom-of-file `Class::init();` self-call.** Autoloading wouldn't load the file until the class is referenced anyway, so `init()` is invoked explicitly from the plugin bootstrap ([src/core/class-plugin.php](src/core/class-plugin.php)).
- **snake_case for methods, variables, hook names, option keys.** Class names stay PascalCase to match WordPress conventions for class identifiers.
- **PHPDoc blocks are a one-line summary, and only where the name doesn't already say it.** Never restate a typed signature. See [Documentation](#documentation) — it governs every comment you write.

## Class references

**Use fully-qualified names inline** at every call site rather than top-of-file `use` imports. We deliberately removed all `use` statements from `src/` for two reasons:

1. **Locality.** Reading `\BeyondWords\Settings\Utils::has_valid_api_connection()` at the call site tells you exactly which class is being invoked without scrolling to the imports block.
2. **Refactor safety.** Moving a class to a new namespace requires updating every call site explicitly — no risk of an aliased import quietly resolving to the wrong class after a rename.

```php
// preferred — FQN inline.
$result = \BeyondWords\Core\Urls::get_api_url();
$post   = \WPGraphQL\Model\Post::class;

// avoid — top-of-file use imports.
use BeyondWords\Core\Urls;
use WPGraphQL\Model\Post;
```

**Exceptions** (when bare references are fine):

- **Same-namespace references.** Inside `BeyondWords\Core`, calling `Updater::run()` or `extends Base` resolves correctly without a leading `\` and without a `use` import.
- **`self::`, `static::`, `parent::`** are language constructs, not class references.
- **`\WP_Post`, `\WP_Error`, `\WP_REST_Response`** etc. are root-namespaced WordPress classes and the leading `\` is enough on its own — no further qualification needed.

If you find yourself wanting a `use` to shorten a deeply-nested namespace, that's usually a signal that the call site is doing too much — extract a helper.

## Autoloading

Composer **classmap** autoload covers the whole `src/` tree:

```json
"autoload": {
    "classmap": ["src/"]
}
```

Classmap (not PSR-4) is required because PSR-4 expects file names to match class names — incompatible with `class-tabs.php` style. Run `composer dump-autoload` after adding, removing, or renaming files in `src/`.

The bootstrap is [src/core/class-plugin.php](src/core/class-plugin.php) (`BeyondWords\Core\Plugin::init()`), invoked from [speechkit.php](speechkit.php). It calls each class's `init()` in dependency order — keep new classes' init wiring there.

## PHP standards

- **PHPCS ruleset:** `WordPress-VIP-Go` (via `automattic/vipwpcs`). Configured in [.phpcs.xml](.phpcs.xml). The PHPCS run is the source of truth — fix whatever it complains about.
- **Indentation:** tabs (per WordPress core standard).
- **Yoda conditions:** disabled in the ruleset (matches existing convention). Use whichever reads more naturally.
- **Escaping:** all output must be escaped (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`). All input must be sanitised (`sanitize_text_field`, `absint`, `rest_sanitize_boolean`).
- **Nonces:** every form submission and admin-side state change verifies a nonce.
- **Translation:** every user-facing string uses `__()` / `esc_html__()` with the `'speechkit'` text domain.
- **i18n placeholders:** numbered (`%1$s`, `%2$s`) when there's more than one — never positional.
- **Arrays:** always short syntax — `[]`, never `array()`. Enforced by `Generic.Arrays.DisallowLongArraySyntax` in `.phpcs.xml`; `npm run phpcbf` auto-fixes any long-form leftovers.
- **No `extract()`, `eval()`, `query_posts()`, `wp_reset_query()`, or direct `$wpdb` queries** unless there is no WP API equivalent.
- **Caching:** anything that hits the database in a hot path must be cached. VIP fails the build otherwise.

Run before commit:

```bash
npm run phpcs              # WordPress-VIP-Go check
npm run phpcbf             # auto-fix what can be fixed
npm run composer:tests -- test   # PHPUnit test suite + coverage check
```

## JavaScript standards

All JS code must follow the [Block Editor Handbook](https://developer.wordpress.org/block-editor/) conventions. In particular:

1. **Prefer WordPress block editor components and APIs over raw React.** Reach for `@wordpress/components`, `@wordpress/block-editor`, `@wordpress/data`, `@wordpress/core-data` etc. before writing custom React. If `<Panel>`, `<PanelBody>`, `<TextControl>`, `<SelectControl>`, `<Button>` exist, use them — don't reimplement.
2. **Every JS-driven feature must have a Cypress test that exercises its full functionality across every relevant post type.** No new editor surface ships without coverage in [tests/cypress/e2e/](tests/cypress/e2e/) — and the test must iterate over each compatible post type (post, page, and any CPT a user might enable BeyondWords for).
3. **Use modern WordPress/React idioms.** Prefer `useEntityProp` over manual `dispatch`/`select` plumbing for post meta. Use `useSelect` with the `isResolved` / `hasResolved` pattern instead of polling. Use `useDispatch`, `useEntityRecord`, `core/notices` for admin notices, etc. Function components + hooks only — no class components.

Other rules:

- **ESLint config:** `@wordpress/eslint-plugin` (already in `package.json`). Configured for WordPress JS Coding Standards.
- **JSDoc types:** write them the way Gutenberg core does. [eslint.config.mjs](eslint.config.mjs) enforces these as errors:
  - No `Function` or `*`: give the signature (`() => boolean`, `(store: string) => Object`) or `unknown`. Use `React.ComponentType` and `React.ChangeEvent<…>`, not `import('react')`.
  - Plain arrays as `Object[]` / `string[]`; keep `Array<{…}>` for arrays of objects.
  - Unions bare (`string|undefined`), not bracketed, except where needed, as in `(string|number)[]`.
  - Optional params as `{number} [options.x]`, not `{number=} options.x`.
- **Build tooling:** `@wordpress/scripts` (`wp-scripts`). Use `npm run build` / `npm start`.
- **Formatting:** `wp-scripts format` — Prettier with the WordPress config. The repo pins `prettier` to the `wp-prettier` alias (`"prettier": "npm:wp-prettier@3.9.6"` in `package.json`); without this the `@wordpress/prettier-config` setting `parenSpacing: true` is silently no-op'd and the WP-style spacing (`__( 'foo' )`) fails lint. The active config is declared in `package.json` (`"prettier": "@wordpress/prettier-config"`) so any IDE with a Prettier plugin picks it up automatically — no editor-specific settings file needed. If your IDE doesn't honour the project's prettier, install/enable a Prettier plugin and point its "use prettier from node_modules" option at this repo.
- **i18n:** `@wordpress/i18n` (`__`, `_x`, `sprintf`) with the `'speechkit'` text domain.
- **No jQuery in new code.** Use vanilla DOM or `@wordpress/element` (React).

Run before commit:

```bash
npm run lint:js
npm run lint:css
npm run format
```

## Documentation

**This section is a must-follow rule for every edit, in every language (PHP, JS, CSS), on new and touched code alike — and it governs the changelog entry every PR ships with (rule 5).**

Write the minimum documentation that answers a question the code cannot answer for itself. Over-documenting is a defect here, not diligence: every redundant line is one more thing that drifts out of sync with the code, and a comment that lies is worse than no comment at all. **Default to no comment.** Add one only when a competent reader of the language still couldn't work out *why* the code is the way it is.

### 1. Explain *why*, never *how*

The code already states how. A comment earns its place only by recording a reason a reader can't recover from the source: a constraint, a workaround, a non-obvious ordering, a bug it defends against, a deliberate deviation from the obvious approach.

```php
// Bad — restates the code.
// Loop through the posts and get the content ID for each one.

// Good — records a reason the code can't state.
// VIP's object cache silently drops keys over 250 chars, so hash the query args.
```

### 2. One line per inline comment

Aim for a single line. If the explanation genuinely doesn't fit on one, it does not belong in the source — see rule 4. Never narrate a block of code line by line, and never leave commented-out code behind; git has it.

### 3. Docblocks are a one-line summary, not a transcript of the signature

PHPDoc and JSDoc blocks go on public methods where the purpose isn't already obvious from the name. Keep them to a one-line summary, and:

- **Omit `@param` / `@return` that only restate a typed signature.** `@param int $post_id Post ID.` on `foo( int $post_id )` adds nothing.
- **Keep a `@param` / `@return` only when it carries what the type can't:** units, the shape of an array, allowed values, or what an empty/null return means.
- **Keep `@since` on files that already use it** — that's release history, not description. Don't add `@package`, `@subpackage`, or `@author` to new files; they're unmaintained boilerplate.
- **A drifted docblock is a bug.** [src/post/class-meta.php](src/post/class-meta.php) `get_renamed_post_meta()` still declares `@return string` on a `: mixed` signature — exactly the failure mode signature-restating docblocks invite. Fix or delete these when you touch them.

### 4. Anything needing a detailed explanation goes in `doc/`

Long-form rationale, migration rules, data shapes, architecture and cross-file flows belong in a markdown file under [doc/](doc/) — not in a comment header. Link to it from the code in one line:

```php
// Legacy rows may hold non-scalars; see doc/legacy-meta-migration.md.
```

Extend an existing `doc/` file rather than starting a near-duplicate. If the explanation is a *convention* rather than a one-off, it belongs in this file (AGENTS.md) instead.

### 5. Every PR gets one changelog entry before it merges

**No PR merges into `main` without being listed in the changelog.** These are the release notes users read, so they're written for users — not as a summary of the work.

Add the entry to the **current, unreleased version block** in [readme.txt](readme.txt) under `== Changelog ==`. Not [changelog.txt](changelog.txt) — that holds already-released versions only. File it under the heading it belongs to:

| Heading | For |
| --- | --- |
| `**Enhancements**` | New or improved user-facing behaviour |
| `**Fixes**` | Bugs a user could hit |
| `**Deprecations**` | Removed or superseded settings, meta keys, filters |
| `**Compatibility**` | Supported WordPress/PHP versions |
| `**Codebase Enhancements**` | Internal work with no user-visible effect — tooling, CI, tests, refactors, dependency bumps, docs |

A PR with no user-visible effect still gets a line — it goes under `**Codebase Enhancements**`, usually as a bare one-liner.

One bullet, one line — the PR link and a plain-English title:

```
* [#566](https://github.com/beyondwords-io/wordpress-plugin/pull/566) Poll the content status before embedding the player.
```

**The linked PR is the complete detail.** The changelog entry is a title/overview and nothing more. Don't restate the implementation, name the files or classes touched, or explain how the fix works — anyone who wants that follows the link.

Add an indented sub-bullet **only** when there is something the reader must know or act on that the title can't carry: a breaking change, a migration or upgrade step, a changed default, or a security fix and its CVE. Most fixes need none — look at the existing `**Fixes**` list, where the majority are a single line.

```
* [#588](https://github.com/beyondwords-io/wordpress-plugin/pull/588) Ship `symfony/dom-crawler` 5.4.52 to fix CVE-2026-45071 (XXE / local file disclosure).
    * The composer constraint now floors at the patched release, so a vulnerable version can no longer be bundled.
```

If you can't justify the sub-bullet against that list, leave it out. The same rule as everywhere else in this section: the minimum that answers a question the link doesn't.

### 6. Self-review before you finish

**PHPCS will not catch any of this** — the docblock sniffs are deliberately switched off in [.phpcs.xml](.phpcs.xml), so there is no automated gate. It is a review rule, and reviewers will hold you to it. Before you call a change done, re-read every comment line in your own diff and delete the ones that restate the code, and confirm your changelog entry is in place.

## Cypress test groups

**Never run the full Cypress suite blind** — it takes 20+ minutes and most specs will be unrelated to your change. Run only the specs that exercise the source you touched.

Each spec starts with a `@group` and one or more `@covers` header tags. To find the right specs:

```bash
# Specs that cover a file or directory
grep -rl '@covers .*content-id' tests/cypress/e2e/

# All specs in a group
grep -rl '@group block-editor' tests/cypress/e2e/
```

Then run only those:

```bash
npm run cypress:run -- --browser chrome --spec 'tests/cypress/e2e/block-editor/content-id.cy.js'

# Multiple (comma-separated, no spaces):
npm run cypress:run -- --browser chrome --spec 'tests/cypress/e2e/block-editor/content-id.cy.js,tests/cypress/e2e/classic-editor/content-id.cy.js'

# Whole group via glob:
npm run cypress:run -- --browser chrome --spec 'tests/cypress/e2e/settings/*.cy.js'
```

Groups in use:

| Group | Folder | Covers |
|---|---|---|
| `block-editor` | `tests/cypress/e2e/block-editor/` | Block (Gutenberg) editor — sidebar panels, document-setting, prepublish |
| `classic-editor` | `tests/cypress/e2e/classic-editor/` | Classic editor metabox + per-component classic JS |
| `settings` | `tests/cypress/e2e/settings/` | Settings page (Authentication / Integration / Preferences tabs) |
| `plugins` | `tests/cypress/e2e/plugins/` | Third-party plugin compatibility (AMP, WPGraphQL) |
| `posts-list` | `tests/cypress/e2e/bulk-actions.cy.js`, `tests/cypress/e2e/filters.cy.js` | `edit.php` posts list-screen UI |
| `site-health` | `tests/cypress/e2e/site-health.cy.js` | Site Health debug panel |

**Convention for new specs:** every new `.cy.js` file must start with a header listing its group and the source paths it exercises:

```js
/**
 * @group block-editor
 * @covers src/editor/components/<feature>/
 * @covers src/post/class-sync.php
 */
```

`@covers` paths are relative to repo root, can be files or directories, and must be greppable — keep them up to date when scope changes.

## Package management

- **Use npm.** The lockfile is `package-lock.json`. CI runs `npm ci`. Don't introduce `yarn.lock`, `pnpm-lock.yaml`, or `bun.lockb`.
- For npm scripts that themselves accept arguments (notably the `composer` / `composer:tests` passthroughs), forward args with `--`: `npm run composer:tests -- test`.

## Deprecating settings

When removing a setting:

1. Delete the field/tab classes and their tests.
2. Move the option key from the `current` array to the `deprecated` array in [src/core/class-utils.php](src/core/class-utils.php) `get_options()`. The uninstaller cleans up deprecated keys, so users upgrading lose stale data on plugin removal.
3. Delete every `get_option()` call and any code paths gated on it.
4. Replace runtime behaviour with one of: a hard-coded default, a `apply_filters()` hook, or per-post meta (whichever the spec calls for).
5. Add a version-gated migration to [src/core/class-updater.php](src/core/class-updater.php) if existing data needs to be transformed. To also strip deprecated options from the DB on update, call `Updater::delete_deprecated_options()` from inside the version block.

## Tests

### PHPUnit

Source: `tests/phpunit/` — folder layout mirrors `src/` (e.g. `tests/phpunit/Core/`, `tests/phpunit/Component/Post/...`). When a class is deleted, delete its test.

Run the suite (PHPUnit + clover coverage report + 90% coverage gate):

```bash
npm run composer:tests -- test
```

`composer:tests` dispatches into the tests-cli container ([.wp-env.tests.json](.wp-env.tests.json), port 8889), separate from the dev env, so PHPUnit doesn't disturb whatever you're working on locally. Use `npm run composer -- ...` (no `:tests` suffix) for composer commands targeting the dev env.

**Test secrets** — three constants are needed (`BEYONDWORDS_TESTS_API_KEY`, `BEYONDWORDS_TESTS_PROJECT_ID`, `BEYONDWORDS_TESTS_CONTENT_ID`). Provide them via:

- **Local**: copy [.wp-env.tests.override.json.example](.wp-env.tests.override.json.example) to `.wp-env.tests.override.json` and fill in. Read by the PHPUnit bootstrap directly — no env-var export needed.
- **CI**: GitHub Actions secrets (`BEYONDWORDS_TESTS_API_KEY` etc.) exported as env vars before phpunit runs.

**Coverage**: 90% gate enforced by `vendor/bin/coverage-check`. New code shouldn't lower it. HTML report lands in `tests/phpunit/_report/index.html`.

### Cypress

Source: `tests/cypress/e2e/` — same delete-when-the-UI-is-removed rule. (Detailed Cypress workflow is documented in [doc/running-tests.md](doc/running-tests.md); the suite is mid-rewrite for v7.0.0.)

## Versioning

**Always bump the version with the script — never edit the version by hand:**

```sh
scripts/bump-version.sh 7.0.0-beta.1
```

It sets the version everywhere it lives (and verifies each one), then you review
the diff and commit. It does not commit, tag, or touch the changelog — changelog
entries are added per PR as it merges, see [Documentation rule 5](#5-every-pr-gets-one-changelog-entry-before-it-merges).

The version lives in five places, all kept in sync by the script:

- [speechkit.php](speechkit.php) plugin header `Version:` line
- `BEYONDWORDS__PLUGIN_VERSION` constant in the same file
- `version` in [package.json](package.json) (informational; npm publish is not used)
- root `version` and `packages[""].version` in [package-lock.json](package-lock.json)
- `Stable tag:` in [readme.txt](readme.txt)

Bump on any release. Pre-release versions use semver pre-release identifiers, e.g. `7.0.0-beta.1`.
If you add a new place the version needs to appear, update [scripts/bump-version.sh](scripts/bump-version.sh) too.

## Known issues

Outstanding items surfaced by the 2026-02-02 REST API debug log analysis. Resolved items have been deleted — the regression tests that cover them are the source of truth (e.g. `CoreTest::on_add_or_update_post_skips_meta_box_loader_request`, `CoreTest::generate_audio_for_post_recovers_from404`).

### Inspect panel REST endpoint accepts garbage content IDs

**Where:** [src/post/inspect-panel/class-inspect-panel.php](src/post/inspect-panel/class-inspect-panel.php) — `InspectPanel::rest_api_response()`

The endpoint validates that `project_id` is numeric and `beyondwords_id` is non-empty, but does **not** validate the format of `beyondwords_id`. Garbage values (e.g. `nofewngoowg`) flow through to `BeyondWords\Api\Client::get_content()` and trigger an avoidable 404. Add a UUID-format check before the API call.

Reproducer:

```bash
curl -X GET 'https://api.beyondwords.io/v1/projects/53391/content/nofewngoowg' \
  -H 'X-Api-Key: YOUR_API_KEY'
# → {"code": 404, "message": "Not Found"}
```

### Languages and voices REST responses are uncached

**Where:** [src/post/select-voice/class-select-voice.php](src/post/select-voice/class-select-voice.php) — `SelectVoice::languages_rest_api_response()`, `SelectVoice::voices_rest_api_response()`

`/v1/organization/languages` and `/v1/organization/voices` are fetched on every editor load and again on save (observed: identical responses, twice within 2 minutes). Wrap the API calls in WordPress transients with a 5–15 minute TTL.
