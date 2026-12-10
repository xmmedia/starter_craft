# AGENTS.md

This file provides guidance to agents when working with code in this repository.

## The Starter and Its Projects

Every XM Media Craft site starts as a copy of the starter,
**https://github.com/xmmedia/starter_craft** (public, `master`), made with
`composer create-project xm/starter_craft … --remove-vcs`. This file is copied along too, so
it's in use on both sides — the starter is the one that still has `xm_starter_craft` in
`package.json` and unresolved `@todo-craft` markers.

The starter is a skeleton, never a deployed site: it's copied, the `@todo-craft` markers are
resolved, and the site is built out from there. So everything below describing content,
sections, blocks or templates is a *starting point* — in a project, read the project's own
files rather than assuming the starter's are still what's there. Deployment and provisioning
apply to the project only; nothing deploys from the starter, and its `.gitlab-ci.yml` only
ever runs the static stage.

**Porting changes.** The two repos share no history, so `git merge` / `rebase` / `pull`
against the starter are out. **`git cherry-pick` works** — it applies a commit's patch
against that commit's own parent, no shared ancestor needed, and only conflicts if both
sides edited the same lines. It works in reverse too (project → starter), minus anything
project-specific.

```sh
git remote add starter https://github.com/xmmedia/starter_craft.git  # once
git fetch starter
git log starter/master --oneline -20        # what's changed upstream
git cherry-pick <sha>                       # port one commit across (-n to stage only,
                                            #   for commits that also touch project values)
git diff starter/master -- vite.config.mjs  # or just compare one path
```

**`@todo-craft` markers** are how the skeleton flags what a new project has to decide —
across `.env.example*`, `.gitignore`, `.gitlab-ci.yml`, `.ddev/`, `package.json`,
`vite.config.mjs`, `config/`, `public/css/` and `templates/`. List them with
`grep -rn '@todo-craft' --exclude-dir={node_modules,vendor,.git} .`
- Most mark a value to replace (site URL, timezone, app ID, from-address); some mark a
  decision (CSS to uncomment if the design needs it, favicons to regenerate, files to stop
  ignoring). Remove the marker once it's resolved — a project with
  none left is fully set up
- Any project-specific value added to the starter needs a marker on it

**Working in the starter**: some changes are worth porting into existing projects, others
only apply to new ones (setup scripts, scaffolding, defaults too disruptive to retrofit) —
don't assume either way, and ask when it's unclear. Keep changes generic, with anything
project-specific behind a marker. One commit is the unit of porting: keep unrelated changes in separate commits, and note
"new projects only" in the message where it applies. When existing projects need more than the diff to take a
change (a manual step, data or config to move, a change that only works applied whole, a package major with traps),
add an entry to `UPGRADING.md` in the same commit, under that commit's change: what a project has to do & what
catches people out. Add one too for a trap found while upgrading a site. `/xm:sync-starter` reads the entries after a
project's baseline; `/xm:new-project` deletes the file.

**Starter-owned** (a change here often belongs on both sides): `bin/`, `modules/`,
`.gitlab-ci.yml`, `.ddev/`, `vite.config.mjs`, `.yarnrc.yml`,
`eslint.config.mjs`, `stylelint.config.mjs`, `.twig_cs.php`, `php_cs.dist`, `rector.php`,
`phpstan.neon.dist`, and this file.

**Project-owned** (the starter's versions are only a starting point): `templates/`,
`public/css/`, `public/js/src/`, `public/images/`, `config/project/`, `config/custom.php`.
`config/general.php` and `config/app.php` are shared, with project values behind
`@todo-craft`.

## Project Configuration

Set per project and all marked `@todo-craft`. The values shown are the starter's own — in a
project, read them from the files listed:

| Setting | Starter value | Where it lives |
|---------|---------------|----------------|
| Project slug | `craftstarter` | `.ddev/config.yaml` (`name`) |
| Local URL | `https://craftstarter.ddev.site/` | Derived from the slug — DDEV sets `PRIMARY_SITE_URL` (`.ddev/.env.web`), and `config/vite.php` & `vite.config.mjs` build from it |

## System Requirements

- PHP 8.5+
- MySQL 8.4
- Node 26
- [Yarn v4](https://yarnpkg.com/en/docs/install)

## Development Commands

### Frontend (JavaScript/CSS)

Node/yarn run in the DDEV web container (Node from `.nvmrc`, `nodejs_version: auto`) —
`ddev yarn <command>` for everything, `ddev yarn install` to install. `node_modules` is synced
between host and container (Mutagen), which is why `.yarnrc.yml` widens
`supportedArchitectures` (darwin/linux × arm64/x64 × glibc/musl) — without it the
container dies on a missing `@rolldown/binding-linux-*`.

- **Dev server with HMR**: `ddev vite` installs packages, then runs `yarn dev`; stop it
  with Ctrl-C or `ddev vite-stop` (`.ddev/commands/web/`). Assets are served **through
  Apache** at `https://{local URL}/vite-dev/`, not from the Vite port directly — see
  **Vite through Apache's proxy** below
  - Only one can run (`strictPort`), so `ddev vite` stops one that's already running &
    takes over — usually it's a forgotten one in another tab. `ddev yarn dev` fails on the
    port instead
  - **Agents**: don't take over a developer's dev server. Check first
    (`ddev exec pgrep -f '[v]ite/bin/vite.js'`) & use the one that's running — it serves
    the same files. Start one only when none is, say so, & stop it (`ddev vite-stop`) when
    done, so it isn't left in the developer's way. If it stops while you're using it, the
    developer stopped it: start it again only if you still need it
  - It only runs in DDEV: `vite.config.mjs` throws without `DDEV_PRIMARY_URL`, which
    `origin`, `allowedHosts` & `hmr` are built from. There's no host-run fallback
  - Toggle via `ENVIRONMENT` or `CRAFT_ENVIRONMENT` env vars (see `config/vite.php`)
- **Compile check**: `ddev yarn build:check` — use this to verify JS/CSS compiles. Builds to
  `node_modules/.build-check` (gitignored, and ignored by the dev server's watcher), so
  it's safe to run while the dev server is running. A green build only proves it bundles —
  the browser is still the real check
- **Preview a production build**: `ddev yarn preview` — static server over `public/build` at
  `https://{local host}:4173/build/` (DDEV's router serves it over https), mirroring the
  production paths — `base` keys off `isPreview` as well as `command`, since preview
  otherwise runs as `serve` and would inherit the dev base
- **Production build**: `ddev yarn build` — production/deploy only. Never run it to verify a
  change: it empties and rewrites `public/build`, clobbering the manifest a running dev
  server relies on
- **Linting**:
  - JS: `ddev yarn lint:js` or `ddev yarn lint:js:fix` (`eslint.config.mjs`)
  - CSS: `ddev yarn lint:css` or `ddev yarn lint:css:fix` (`stylelint.config.mjs`)
  - Twig: `ddev composer lint:twig` (twigcs, config in `.twig_cs.php` — a custom
    ruleset, with a no-RegEngine variant for files where alignment spacing is intentional)
  - YAML (project config): `ddev composer lint:yaml`
- **Security audits**:
  - Moderate: `yarn audit:moderate`
  - High: `yarn audit:high`
- **Upgrading packages**: `yarn up:bypass <package>` — runs `yarn up -R` with
  `YARN_NPM_MINIMAL_AGE_GATE=0`, bypassing the 7 day `npmMinimalAgeGate` in `.yarnrc.yml`
  that otherwise skips just-published versions. Match every package with `'**'`, not
  `'*'` — `*` doesn't cross the `/` in scoped names, so it misses `@tailwindcss/*` etc.

### PHP

- **Static analysis**: `ddev composer static` (PHPStan, config in `phpstan.neon.dist`)
- **Code style**: `ddev composer cs:fix` (PHP CS Fixer, config in `php_cs.dist`)
- **Automated refactoring**: `ddev composer rector` (dry-run) / `ddev composer rector:fix` (applies changes) — Rector, config in `rector.php`

### Full checks

- **Quick check** (no fixes): `bin/check` — `composer validate`, `composer normalize` (dry run), PHPStan, ESLint,
  Stylelint, YAML lint, Twig lint, then the security checks (`symfony security:check`,
  `composer audit`, `yarn audit:high`, and `yarn audit:moderate` — which
  warns but never fails the check). The security checks all run even when one fails, so one
  advisory doesn't hide the others; the check fails after them (`step_continue` &
  `fail_if_steps_failed` in `bin/_output.sh`)
- **Full check** (runs Composer Normalize, Rector and PHP CS Fixer to fix code first, then `bin/check`): `bin/check_full`
  - Run `bin/check_full` before opening a PR
  - Both run everything in DDEV, so they don't depend on the host's Node or PHP. They use
    `ddev exec`, not `ddev composer`/`yarn` (which sync Mutagen on every call, 3–6s each),
    and run one `ddev mutagen sync` up front instead

### Craft CMS

- **Run console**: `./craft` (executable) or `ddev craft` (built into DDEV's `craftcms` type)
- **Clear caches**: `ddev craft clear-caches/all`
- **Apply migrations**: `ddev craft up`
- **Craft MCP**: `.mcp.json` registers a `craft-cms` MCP server — Craft's own stdio server
  (`craft mcp/serve`, new in 5.12) run through `ddev exec` as `admin@xmmedia.com`. It acts
  with that user's full permissions, including project config and plugin changes while
  `allowAdminChanges` is on, so treat its write tools like the CP. Restart it after changing
  fields, sections or permissions outside it
  - The user must exist and be active, or the server refuses to start ("not permitted to
    use Craft MCP"). If a project's admin has a different email, change `--user` in
    `.mcp.json` (it takes an email, username or user ID)
  - DDEV must be running — the server is a `ddev exec` command, so with DDEV stopped it
    just fails to connect
  - Schema changes (`configuration.*`, `project-config.*`) write `config/project/*.yaml`
    like the CP does — commit them. Content (entries, assets, the singles) only goes into
    the local database: it isn't committed and never reaches staging or production
- **Craft MCP on staging & production**: Craft's authenticated HTTP server, at
  `<site URL>/admin/mcp/auth`. Off in the starter: enable it under Settings → MCP when a
  project wants it, and uncomment the "Claude Code & other local clients" redirects in
  `config/oauth.php` with it. Settings → MCP is project config (`mcp.enabled` in
  `project.yaml`), so it's then on in every environment, local included. Connect with
  `claude mcp add -s local --transport http craft-cms-<environment> <url>`
  - The first connection opens a browser to sign in to Craft and approve the client
    (`/mcp` in Claude Code to re-authenticate). It acts as whoever signs in, with their
    permissions. The consent screen picks the access level: read only (the default), write,
    or full access (admins only). Tokens refresh for 30 days of disuse; the OAuth clients &
    tokens are in the database, so a database import means signing in again
  - Tokens are signed with `storage/oauth-private.key` & `oauth-public.key` (git-ignored).
    Generate them once per server with `craft oauth/generate-keys`, which writes them to the
    shared `storage/`. Without them the OAuth flow fails
  - Clients may only register redirects listed in `redirectDomains` in `config/oauth.php`.
    Keep it empty while MCP is off: Craft accepts client registrations whether or not the
    server is enabled

### Local Development (DDEV)

- **Start**: `ddev start`; `ddev describe` for the URLs (including phpMyAdmin, also
  `ddev phpmyadmin`). `ddev restart` applies changes to `.ddev/` (config, `web-build/`)
- **Database**: `db:3306`, user/password/database all `db`. The `craftcms` type writes these
  & `PRIMARY_SITE_URL` to `.ddev/.env.web` (git-ignored) as real env vars on start — keep them
  out of `.env`, which the bootstrap lets override env vars
- **Import a database**: `ddev import-db --file=<file.sql[.gz]>` — replaces the database.
  Export with `ddev export-db`, snapshot with `ddev snapshot`
- **Uploads**: `public/assets` is an `upload_dirs` entry, so it's kept out of the Mutagen sync
- **Xdebug**: `ddev xdebug on` / `ddev xdebug off` — off by default: with it on, every
  request & command tries to connect to the IDE
- **Startup warnings**: DDEV warns about every custom file in `.ddev/` on start unless it has a
  `#ddev-silent-no-warn` comment — add one to new ones (`config.local.yaml`, & the git-ignored
  `.env.web` the `craftcms` type writes, which keeps the line once added)
- **Local-only overrides** go in the git-ignored `.ddev/config.local.yaml` — e.g.
  `router_http_port: "8080"` / `router_https_port: "8443"` while Lando's proxy holds 80/443.
  The site URL then includes the port, which everything derived from `PRIMARY_SITE_URL` /
  `DDEV_PRIMARY_URL` picks up
- **Moving a project from Lando**: `/xm:lando-to-ddev`. Run it after pulling a project's switch to DDEV too: it moves your local databases from Lando into DDEV

## Architecture Overview

### Technology Stack

**Backend:** Craft CMS 5, Twig, four custom Yii2 modules. Plugins the starter ships (a
project may have added more — check `composer.json`): Contact Form (+ Honeypot, +
Extensions), CKEditor, SEO (Ether), Field Manager (Verbb), Asset Usage (born05), oEmbed,
Vite (nystudio107).

**Frontend:** Vue 3, Vite, Tailwind CSS 4, ESLint + Stylelint. No PostCSS pipeline —
Tailwind 4's Lightning CSS handles nesting and prefixing.

**Browser support floor**:
- Set by Vite's default `build.target` (`baseline-widely-available`) and Tailwind 4's own
  hard-coded Lightning CSS targets. They currently agree: **Chrome 111+, Edge 111+,
  Firefox 114+, Safari/iOS 16.4+**
- **Neither reads browserslist** — a `.browserslistrc` here would be inert and would drift
  out of sync silently, so there deliberately isn't one
- Upgrading Vite or Tailwind can move the floor on its own — check their release notes.
  The current values live in `vite`'s `ESBUILD_BASELINE_WIDELY_AVAILABLE_TARGET` and
  `@tailwindcss/node`'s `targets`

### Project Structure

```
/config                 # Craft CMS configuration
  /project              # Project Config (YAML) - version controlled Craft settings
  /ckeditor             # CKEditor config (default.js)
  /rebrand              # Craft admin logo customizations
  app.php               # App/module registration
  general.php           # General Craft settings
  custom.php            # Custom settings (formNames, gaTrackingId)
  oauth.php             # OAuth settings (MCP over HTTP) — no client redirects allowed by default
  vite.php              # Vite integration config
  routes.php            # Custom URL routes

/modules                # Custom Yii2 modules (PSR-4: modules\)
  /contactformmodule    # Contact form customization + queued send job
  /xmmodule             # XM Media functionality + Twig extension
  /imagemodule          # Image rendering Twig extension
  /seomodule            # Sitemap filtering

/templates              # Twig templates
  _layout.twig          # Base layout
  _page.twig            # Page template wrapper
  _home.twig            # Home page template
  404.twig, error.twig  # Error templates
  /_emails              # Email templates (contact form notification)
  /_includes            # Reusable template partials
    _blocks.twig        # Matrix block dispatcher
    _meta.twig          # <meta>, Open Graph & Twitter tags
    _schema.twig        # schema.org JSON-LD
    _bg_style_block.twig # bg_style_block() macro — image-set() backgrounds
    _social_media.twig, _favicons.twig, _form_messages.twig
    /blocks             # Block-specific partials (accordion, banner, etc.)
  /services             # Scaffolding — build out or delete (@todo-craft)

/public                 # Web root
  /build                # Compiled assets (generated by Vite)
  /assets               # Craft-managed assets (symlinked in prod)
  /js/src               # Source JavaScript
    public.js           # Main public entry point
    editor.js           # CKEditor customizations
    /common             # Shared JS (ajax_form.js, lib.js, menu.js)
  /css                  # Source CSS
    public.css          # Main entry, imports the partials
    editor.css          # CKEditor styles
    /partials           # Base/config/component styles
    /blocks             # Block-specific styles
  /images               # Static images

/bin                    # check / check_full and the provisioning scripts

/docs/reference         # Detail on individual features, linked from this file

/storage                # Craft runtime files (logs, cache, sessions)
```

### Custom Modules

The application bootstraps four custom Yii2 modules in `config/app.php`. After editing
one, `ddev craft clear-caches/all`.

1. **ContactFormModule** (`modules/contactformmodule/ContactFormModule.php`):
   - Sets from address to default mailer from
   - Adds custom validation for name, email, and message fields
   - Modifies subject line format
   - Queues the emails rather than sending them inline — see **Queued contact form
     emails** below
   - Checks submissions with Akismet (`SpamCheck.php`) — see **Contact form spam
     checks** below

2. **XmModule** (`modules/xmmodule/XmModule.php`):
   - Twig extension (`twigextensions/XmTwigExtension.php`):
     - functions — `blockWidth()`, `blockId()`, `linkUrl()`, `menu()`, `submenu()`
     - filters — `heading_striptags`, `phone_strip`, `address_format`
   - Validates the shared `elementId` field on save, and shows the block's link under it
     in the CP — see **Block element IDs** below
   - `forceLowercaseFilenames()` — lowercases asset filenames and extensions on upload,
     rename, move and replace, while the asset *title* keeps its original casing (the cased
     name is carried between the two events it hooks)
   - `allowMediaEmbedUrls()` — CKEditor fields use Craft's default HTML Purifier options
     (there's deliberately no `config/htmlpurifier/`, which would replace them wholesale);
     this only widens `URI.SafeIframeRegexp` so a YouTube/Vimeo page URL pasted into Media
     embed isn't stripped from `<oembed url>`. The same regex is the iframe `src`
     allowlist, so those page URLs are allowed as iframes too (only admins have source
     editing to add one). Only set `URI.*` options in that event — an `HTML.*`/`CSS.*`
     one resets the definition and drops CKEditor's additions

3. **ImageModule** (`modules/imagemodule/ImageModule.php`):
   - Twig extension (`twigextensions/ImageTwigExtension.php`) — `image(asset, transform,
     attributes)` and `imageOrSvg()` functions for rendering images/SVGs

4. **SeoModule** (`modules/seomodule/SeoModule.php`):
   - Keeps entries flagged "Hide from Search Engines" out of the sitemap — see
     **Page SEO** below
   - Adds Craft MCP tools for the SEO plugin's redirects (`seo_redirects_list`, `_create`,
     `_update`, `_delete`), gated on its `manageRedirects` permission. Redirects are in the
     database, so they're mainly for staging & production — see
     `docs/reference/seo-redirects-mcp.md`

### Frontend Build System

**Vite through Apache's proxy**:
- In dev, Apache proxies `/vite-dev/` to the dev server in the same container
  (`.ddev/web-build/apache-vite.conf`, copied into the image by `.ddev/web-build/Dockerfile`,
  so a change needs `ddev restart`), so dev assets are same-origin with the site. `base` in
  `vite.config.mjs` and `devServerPublic` in `config/vite.php` both have to match that path
- **Why**: SVG `<use href>` cannot cross origins — there is no CORS opt-in for it. That's
  what previously forced the svgxuse polyfill in dev; with the proxy the icon sprite
  resolves natively and the polyfill is gone. Scripts and CSS were never the problem
- The proxy conf must live at server level, not in a vhost: `ProxyPass` is inherited by
  vhosts, but **mod_rewrite directives are not** — a `RewriteRule … [P]` for the websocket
  silently never fires from `conf-enabled`. Use `upgrade=websocket` on `ProxyPass` instead
- `ProxyPreserveHost On` means Vite sees the site's host, so it must be in `allowedHosts`
  — Vite rejects HMR websocket upgrades from unknown hosts with a bare `400`, which looks
  like a proxy bug but isn't
- `server.origin`, `allowedHosts` and `server.hmr` come from DDEV's `DDEV_PRIMARY_URL`, which
  includes the router's port when it isn't 443; the HMR socket is `wss` on that port, because
  it rides the proxied path rather than the Vite port. The Vite port isn't exposed
- **Ports**: Vite's defaults, 5173 (dev) & 4173 (preview), the same in every project — the dev
  port is only reached inside the container, and DDEV's router routes the preview port by
  hostname. `vite.config.mjs` sets them explicitly (with `strictPort`),
  as `.ddev/web-build/apache-vite.conf` & `web_extra_exposed_ports` in `.ddev/config.yaml` rely
  on them
- **A `503` on any `/vite-dev/…` URL means the dev server isn't running** — Apache has
  nothing to proxy to. Start it with `ddev vite`

**Vite Configuration** (`vite.config.mjs`):
- Three entry points (`rolldownOptions` — Vite 8/Rolldown): `public.js` imports `public.css`
  and `images/icons-public.svg` then calls `initMenu()`/`initAjaxForms()`; `editor.js` is
  the CKEditor bundle; `pattern_library.js` is registered by the pattern library block only
- Builds to `public/build` in manifest mode (for the Craft Vite plugin), no inlined assets
- Vue 3 + `@vitejs/plugin-vue` are installed; the starter mounts nothing — components and a
  `createApp()` call in an entry file get added per project

**AJAX forms** (`public/js/src/common/ajax_form.js`):
- Progressively enhances forms, posting via `fetch()` and rendering the response into
  `.js-form-messages` (see `_includes/_form_messages.twig`)
- Reads the `action` attribute directly — Craft's `actionInput()` hidden field shadows
  `form.action`. Success/failure copy comes from `data-success-message` /
  `data-fail-message`. Field errors are inserted as text; only CMS-authored or
  Craft-verified messages are set as HTML

**Skip link**: "Skip to main content" is the first link in `_layout.twig`, hidden until
focused, and goes to `<main id="main">`. To skip past something at the top of every page
(e.g. a hero), override the `skip_link_target` block with another element's `#id`, and give
that element `tabindex="-1"` so the focus moves too.

**Mobile menu**:
- A `<dialog>` in `_layout.twig`, opened/closed via invoker commands (`command`/`commandfor`) — no JS needed
- `public/js/src/common/menu.js` adds a fallback for browsers without invoker support, and closes the dialog on link clicks and at the `md` breakpoint

**CSS Processing**:
- Tailwind CSS 4 (via `@tailwindcss/vite` plugin)
- Source maps enabled in dev mode

### Deployment

**GitLab CI/CD** (`.gitlab-ci.yml`):
- CI narrows `supportedArchitectures` back to the runner's own platform
  (`yarn config set --json supportedArchitectures …` in `before_script`) so only its native
  binaries install. `--immutable` is unaffected — the lockfile records every platform variant
  regardless
- **Static stage**: security checks (Symfony, Composer, yarn), `composer normalize --dry-run`,
  then linting — JS, CSS,
  Twig and project config YAML. PHPStan is *not* run in CI; it only runs via `bin/check`
- **Deploy stages**: Staging and Production, both `when: manual`. Staging can be deployed
  from any branch; Production only from the default branch (`$CI_DEFAULT_BRANCH`)
- Deploy jobs rsync to a timestamped release, symlink the shared folders into it, flip
  `current`, then `craft up` + clear caches, keeping the 2 most recent
  releases. The job fails if the site doesn't return 200 afterwards. Read `.gitlab-ci.yml`
  for the exact steps
- **The queue**: after flipping `current`, `bin/stop_queue_runners` sends `SIGTERM` to queue
  runners still on an older release, so they stop running old code (each finishes its current
  job & exits; needs `pcntl`). The cron starts the next one from the new release. The deploy
  waits up to a minute for them before removing old releases, as a runner writing into one
  makes `rm` fail. Both steps only warn on failure; the removal still fails the deploy

**Shared Directories** (persist across deploys):
- `storage/` - logs, cache, sessions, rebrand assets
- `public/assets/` - user-uploaded content

**Provisioning Scripts** — run once when a project's server is set up, never against the
starter (the starter's README has the runbook):
- `bin/provision_site` — orchestrates provisioning a new site on an InterWorx server
- `bin/setup_gitlab_ci_vars` — sets the GitLab CI/CD variables for one scope
- `bin/setup_server.sh` — creates the release/shared structure; runs on the server

Never run these — they're interactive and make changes to servers, 1Password and GitLab.
`provision_site` and `setup_gitlab_ci_vars` share the same structure, helpers and
output style; keep them in sync when editing either one.

### Content Management

**Craft Project Config**:
- All schema/settings version-controlled in `config/project/*.yaml`
- Changes propagated via `./craft up` (applies project config)
- Includes: fields, entry types, sections, volumes, image transforms, sites/site groups,
  users, addresses and GraphQL schemas. The starter has **no category groups and no global
  sets** — content that would once have been a global is a single (see **Singles as globals**)
- Fields are shared and reused across entry types, with the handle overridden per field
  layout where a block needs a different name (e.g. the `menuLink` field is `mainMenuButton`
  on the Menu entry type). Check `config/project/entryTypes/*.yaml` for the effective handle
  rather than assuming the field handle

**CKEditor Fields**:
- Reuse the existing `textBlock` or `textBlockSimple` fields (`config/project/fields/`) instead of creating a new CKEditor field
  - `textBlock` — full toolbar (headings, alignment, images, embeds, etc.)
  - `textBlockSimple` — minimal toolbar (bold, italic, link, super/subscript only)
- Only create a new CKEditor field if neither existing config fits the use case

**Notable `general.php` settings** (things that change how templates behave):
- `preloadSingles()` — singles are preloaded so they act like the old globals
- `enableTwigSandbox()`, `enableGql(false)`, `sendPoweredByHeader(false)`
- `runQueueAutomatically()` is on only when `DEV_MODE` — prod/staging need the
  queue cron (`bin/provision_site`: every 5 minutes on production, 15 on staging)
- `transformSvgs(false)`, `upscaleImages(false)`, `maxUploadFileSize('50M')`

**Entry Types and Sections**:
- Organized in `config/project/sections/` and `config/project/entryTypes/`
- The starter ships with (a project will have added to this — check
  `config/project/sections/`, or the Craft MCP):
  - `pages` — structure, entry type `pageBlocks`, `{parent.uri}/{slug}` → `_page.twig`
  - `homepage` — single, also `pageBlocks` → `_home.twig`
  - `siteInformation`, `socialMedia`, `menus` — URL-less singles (see below)
- `templates/services/` is scaffolding for a `services` section the starter's project
  config doesn't define, so in a project confirm it was built out before relying on it
  (@todo-craft — otherwise delete)

**Singles as globals** — `preloadSingles()` makes these available in every template by
section handle, no query needed:
- `siteInformation` — `companyName`, address, phone numbers, email (`_layout.twig`,
  `_includes/_meta.twig`)
- `socialMedia` — Matrix of platform + profile URL (`_includes/_social_media.twig`)
- `menus` — `menuHeader` / `menuFooter` Matrixes plus `mainMenuButton` /
  `mainMenuButtonLabel`; `menu()` renders the Matrixes (see **Menus** below)

**Menus**:
- `menu(menus.menuHeader.all())` returns `{ url, label, ariaCurrent }` per item, dropping
  items whose link has no URL (via `linkUrl()`). `_layout.twig` renders the desktop nav and
  the mobile dialog from `menuHeader`, and the footer nav from `menuFooter` (without
  `aria-current`). Anything else a project needs from the item (the linked
  element, a class) gets added to `menu()`'s array
- `ariaCurrent` goes straight into the attribute:
  `{% if menuItem.ariaCurrent %} aria-current="{{ menuItem.ariaCurrent }}"{% endif %}`.
  It's `page` on the linked entry's own page, `true` on its descendants (so a section
  stays marked on its sub-pages), otherwise null. Style with `[aria-current]` to cover both
- Matched by element, not URL: the link's element against the request's matched element
  (canonical, so live preview drafts match), with `isAncestorOf()` for sub-pages. So
  **custom URL links are never marked current** — link to the entry instead. Nothing is
  marked on a 4xx/5xx response, even when an element was matched
- `submenu(pages)` returns `{ id, title, url }` per entry (`menuLabel` falling back to
  the title), for a section sub-nav built from a structure; the starter doesn't call it

**Blocks**:
- Pages are built from a `blocks` Matrix field; `templates/_includes/_blocks.twig` loops
  the entries and `{% switch block.type.handle %}` includes the matching
  `_includes/blocks/_*.twig` partial. Adding a block type means: entry type in project
  config, a partial, and a `case` in `_blocks.twig` — a missing case renders an HTML
  comment (plus a visible notice in devMode)
- `_blocks.twig` also handles layout wrapping: `wrappedBlocks` are grouped into a
  `.blocks-wrap` div, `sectionStart`/`sectionEnd` open and close a `<section>`, and
  `notWithinSection` blocks force the section closed first. Width within the wrap comes
  from `blockWidth(block)` (a 12-column `col-span-*` class)
- `patternLibrary` renders `_pattern_library.twig` — a living style reference (headings,
  buttons, forms, colour swatches, icons, etc.). Add new shared component styles there so
  they're visible in one place
- Show an interaction state in the pattern library with `data-pl-state="hover"` (or
  `focus-visible`, `active`, `focus`, `focus-within`) — never a state class in the CSS.
  `pattern_library.js`, loaded only by the pattern library block, copies every rule using those
  pseudo-classes with the attribute in their place, inserted after the original so it
  cascades the same. Put it on the element the pseudo-class is on (the `input` for
  `input:hover ~ label`) and add `tabindex="-1"` so it's skipped when tabbing
- An entry with an empty `blocks` field renders `_page_placeholder.twig` ("Content coming
  soon"). Set `includePlaceholder = false` before including `_blocks.twig` to suppress it
- Background images on `hero`/`banner` come from the `bg_style_block()` macro in
  `_includes/_bg_style_block.twig` — it emits a `{% css %}` rule with an `image-set()`
  srcset keyed to a per-block unique class, falling back to a single URL for SVGs

**Block element IDs**:
- Nearly every block has the shared `elementId` field, used for `#anchor` links
- Never write the attribute by hand — use `blockId(block)`, which returns the escaped
  ` id="…"` (leading space included) or an empty string:
  `<div class="{{ classes }}"{{ blockId(block) }}>`. `_heading.twig` is the exception:
  it passes `block.elementId` into Craft's built-in `heading()` function, which drops a
  null attribute itself
- Form blocks fall back to a generated ID so the post-submit scroll target always exists:
  `{% set formId = block.elementId ?? ('form--' ~ block.id) %}`
- `XmModule::validateElementIds()` rejects values that aren't a valid HTML `id` at save
  time — stricter than the spec (must start with a letter, then only letters, numbers,
  hyphens, underscores) so the value always works in a URL fragment and a CSS selector
  unescaped. Applied to any entry whose layout has the field, so new block types are
  covered automatically
- `XmModule::previewElementIdUrls()` shows the block's link (page URL + `#id`) under the
  field, with Craft's copy button, once the ID is valid. It updates as the editor types
  (`assetbundles/elementidpreview/`). The URL is the live page's; an unsaved page shows
  only `#id`. The validation and the preview share `ELEMENT_ID_PATTERN`

**Link fields**:
- Render a Link field with `linkUrl()` (`XmTwigExtension`), set once and checked, not the link
  itself: `{% set buttonUrl = linkUrl(block.heroButton) %}{% if buttonUrl %}<a href="{{ buttonUrl }}">`
- It returns `getUrl(false)`, so `''` for a link to a deleted, disabled, pending or expired
  entry. A null link (an optional field left empty, or an entry type without the field)
  gives `''` too, so no `?? false` is needed
- Live preview registers the previewed element as a placeholder, which element queries — link
  fields included — return in place of its entry. `getUrl(false)` drops a saved draft, so
  links to the previewed page would vanish; `linkUrl()` keeps them when the linked element
  is the placeholder (Craft's `previewing` flag) and its entry is live
- Phone links go through `phone_strip`, so they're E.164 (`tel:+14035555555`) however the
  editor typed them. Numbers it can't make E.164 — short codes, local numbers, pauses or
  extensions (`,` `;`) — are left as entered
- Why not the link itself: a link to a deleted entry stays a truthy `LinkData` with an empty
  URL — "required" is only checked on the owner's next save — so `{% if block.link %}`
  passes and renders `href=""`. `.url` (`getUrl()` with `$anyStatus = true`) also returns the
  URL of a disabled, pending or expired entry, and `.value` drops the URL suffix advanced field
- Fields limited to url/email/tel (phone, email, directions, social) have no target to lose,
  so `.url` and a check on the link are fine — with `| phone_strip` on the phone ones
- Phone numbers typed into CKEditor content can't be fixed up this way — enter them as
  `tel:+1…`

**Queued contact form emails**:
- Contact form emails go through the queue (`modules/contactformmodule/jobs/SendEmail.php`)
  so a mail transport outage retries instead of silently dropping the message. Without
  it the email is lost: `craft\contactform\Mailer::send()` ignores the mailer's return
  value and always reports success to the visitor
- `ContactFormModule` flags the request on the Contact Form plugin's `EVENT_BEFORE_SEND`,
  then intercepts `craft\mail\Mailer::EVENT_BEFORE_SEND` — pushing the job and setting
  `$e->isValid = false` to cancel the inline send. Hooking the Craft mailer (rather than
  the plugin's own send) means the message is already final, including the notification
  template rendered by the Contact Form Extensions plugin
- The job stores the message as plain values rather than a serialised Symfony email, with
  attachment contents inlined — the uploaded temp file is gone by the time it runs.
  Embedded parts are spotted by their `inline` disposition, not `hasContentId()`: Symfony
  doesn't assign the content ID until send time
- Retries every `TTR` (5 min) for `MAX_ATTEMPTS` (10) tries, then the job is marked failed
  and shows in Utilities → Queue Manager. The retry delay *is* the TTR — the queue only
  re-reserves a job once its reservation times out
- Depends on the queue actually running: `runQueueAutomatically` is off outside dev, so
  prod/staging need the queue cron. If it stops, nothing sends. Submissions
  themselves aren't lost either way — Contact Form Extensions saves them to the DB
  (`enableDatabase`) before the send is attempted

**Contact form spam checks**:
- `SpamCheck::check()` runs every submission through Akismet (`automattic/akismet-sdk`)
  on the Contact Form `EVENT_BEFORE_SEND`. Spam is flagged `isSpam`: Contact Form
  Extensions saves it with the red "Spam" status (`enableSaveSpam`) and doesn't email it.
  The Honeypot plugin flags its own spam the same way
- Needs `AKISMET_API_KEY`; without it nothing is checked. In devMode requests go in test
  mode (`is_test`), so they don't train Akismet
- Fails open: if the check fails for any reason, including Akismet erroring or not
  answering (3s timeout), the submission goes through and the error is logged
- The result is recorded on the submission under the `Spam check` message key, so it
  shows on the submission in the CP — the verdict, whatever else Akismet returned
  (GUID, recheck, debug help, alerts), the honeypot result, and the IP, user agent and
  referrer. Use it to work out why a message was marked spam. It's kept out of the CP
  list preview and the notification email (`'Spam check'` is repeated in its `excluded`
  list — keep the two in sync)
- What's sent:
  - the content is `body` plus every other text field the visitor filled in (`Phone`,
    `Organization`…), so spam can't hide in a field Akismet doesn't see. The hidden
    `Page Name` and `Page URL` aren't content (`SpamCheck::NOT_CONTENT_KEYS`)
  - the IP is `getRemoteIP()` (`REMOTE_ADDR`), not `getUserIP()`: Craft trusts
    `X-Forwarded-For` & co from any host by default, so a bot could choose the IP Akismet
    scores. Our servers run Apache `mod_remoteip`, which sets `REMOTE_ADDR` to the
    visitor's IP when the request comes through a proxy it trusts, so this is right
    behind a proxy too
  - an email PHP won't validate (e.g. `x@1.2.3.4`, which Craft accepts) is left out
    rather than failing the check, and noted on the submission
  - only a short allowlist of HTTP headers from `$_SERVER` (`SpamCheck::SENT_HEADERS`):
    it also holds the `.env` values, and a proxy can add credential headers
  - the form's `Page URL` as the permalink, only when it's on this site
- Local tests come back as spam even for a normal message — a headless or dev browser,
  a Docker IP and an example.com address all count against it. To test, use the docs'
  `akismet-guaranteed-spam` as the name
- Not built: rechecking when Akismet sends `X-akismet-recheck-after` (the result is only
  recorded), and reporting missed spam / false positives back with submit-spam/submit-ham

**Page SEO / hiding a page from search engines**:
- Page meta comes from the `seo` Matrix field, *not* the Ether SEO plugin's own field
  type — so the plugin's per-entry noindex option (`SitemapService::core()`) is inert
  here. The plugin is only used for the sitemap, robots.txt and redirects
- The `seo` field is on the `pageBlocks` entry type only (Pages + Homepage); `_page.twig`
  guards with `entry.seo is not null`, so entry types without it get no meta block.
  `seoOptional` is the same Matrix without Page Title required, for entry types where it
  shouldn't be mandatory (unused in the starter)
- Two lightswitches feed the `robots` tag built in `_page.twig`: `seoNofollow`, and
  `seoNoindex`, which also drops the page from the sitemap via `SeoModule::filterSitemap()`.
  Don't reimplement that as a URL rule — the plugin registers `sitemap.xml` on
  `EVENT_REGISTER_SITE_URL_RULES` and will silently overwrite a config route under the
  same key
- Which sections appear in the sitemap lives in the `seo_sitemap` DB table, not project
  config — set per environment in Settings → SEO → Sitemap

**Structured data (schema.org)**:
- `_includes/_schema.twig` outputs an `Organization` and `WebSite` as JSON-LD. Included by
  `_page.twig`; templates extending `_layout.twig` include it themselves, like `_meta.twig`
- Add nodes via `nodes` (or `schemaNodes` under `_page.twig`), linking to the shared ones by
  `@id` (`siteUrl ~ '#organization'`, `siteUrl ~ '#website'`):
  ```twig
  {% include '_includes/_schema.twig' with {
      nodes: [{
          '@type': 'Article',
          '@id': entry.url ~ '#article',
          headline: entry.title,
          image: image ? siteUrl(image.getUrl('ogImage', true)) : null,
          datePublished: entry.postDate | atom,
          publisher: { '@id': siteUrl ~ '#organization' },
          isPartOf: { '@id': siteUrl ~ '#website' },
      }],
  } only %}
  ```
  Image URLs: pass `true` to `getUrl()` so the transform is generated rather than returning
  the transform action URL, and wrap in `siteUrl()` as the volume URL may be relative
- `logo` is `public/images/logo-schema.png` (the logo trimmed to its edges, for Google's logo
  display); `image` is the `logo-og.png` share image
- Only mark up visible content. Add types (`Event`, `Product`, …) per project as needed

## Development Workflow

1. **Template changes**: edit files in `templates/`; Craft picks them up without a cache clear
2. **JS/CSS changes**: `ddev vite` for HMR; verify with `ddev yarn build:check` (see
   **Frontend** above)
3. **Fields, sections & entry types**:
   - Make the change in the Craft admin or through the Craft MCP
   - Project config auto-saves to `config/project/`; commit the YAML
   - Other environments apply it with `ddev craft up` (the deploy runs it too)
4. **PHP module changes**: edit `modules/`, then `ddev craft clear-caches/all`

## Code Style and Patterns

**Comments** (all languages):
- Don't add comments explaining a change or restating what the code does. Comments are for
  future development, not a place to reiterate conversation points — explain the reasoning
  in the response instead
- Comment only when the change isn't obvious from the code itself
- Keep comments clear and succinct

**PHP**:
- PSR-4 autoloading for modules
- PHPStan config available (`phpstan.neon.dist`)
- Declare strict types in all files

**JavaScript**:
- ESLint config in `eslint.config.mjs` (Flat Config format)
- Vue 3 style guide conventions

**CSS**:
- Tailwind utility-first approach
- Group related CSS properties together
- Stylelint with Tailwind config (`stylelint.config.mjs`)
- Prefer CSS animations over JavaScript-driven animations when possible
- Property order:
  1. Visually obstructive — `display: none`, `visibility: hidden`
  2. Visibility — `visibility`, `overflow`, `opacity`
  3. Positioning — `position`, `float`, `z-index`, `clear`
  4. Box Model — constraining props first (`display`, `max-width`), then structural (`top`, `width`, `margin`, `padding`); width before height / x before y
  5. Element-specific — `list-style`, `border-collapse`, `resize`
  6. Aesthetic display (greatest → least impact) — `filter`, `background`, `border`, `transform`, `box-shadow`
  7. Font — structural (`font-size`, `line-height`, `font-weight`, `font-family`), then aesthetic (`text-align`, `text-transform`), then visual (`color`, `text-shadow`, `letter-spacing`)
  8. UI-bound — `animation`, `transition`
  9. Browser-specific hacks
  10. `!important` declarations
  11. Deprecated / candidates for removal

**Twig**:
- Consistent naming: partials prefixed with `_`
- Layout inheritance via `_layout.twig`
- Page wrapper pattern via `_page.twig`
- **`entry.someField is defined` is always true**, whether the entry type has that field or
  not. Craft returns `null` for a field it doesn't have, so test `is not null` instead —
  `entry.someField is not null`. Getting this wrong 500s the page rather than skipping the
  block, and only on entry types missing the field, so it hides until a new section is
  added. `_page.twig` shows the safe form

## Environment Configuration

- **Environment file**: `.env` (not in git). `.env.example` is the server template;
  `.env.example-local` the local/DDEV one
- **Environment detection**:
  - `ENVIRONMENT` or `CRAFT_ENVIRONMENT` env var
  - Controls Vite dev server usage, error display, etc.
- **Multi-environment config**: Use `App::env()` in config files

## Important Notes

- **Keep this file to what applies everywhere** (it's loaded into every agent's context, with a limit). A feature's
  detail (a module, an integration, a complex block) goes in its doc in `docs/reference/`, with a short summary & the
  doc's path here. When changing a feature, update its doc.
- **Craft License**: Stored in `config/license.key` (not in git on staging/prod)
- **Rebrand Assets**: Craft admin logo customizations in `config/rebrand/`, deployed to `storage/rebrand/`
- **Session Storage**: Custom path in `storage/sessions/` (configured in `config/app.php`)
- **SVG Processing**: SVGO config in `svgo.config.cjs`

## Updating PHP Version

When updating PHP (currently 8.5):
1. Update `composer.json` require version
2. Update in:
   - `.ddev/config.yaml` – `php_version`
   - `bin/setup_server.sh` – 4 places
   - `.gitlab-ci.yml` – 2 places (default image, `SERVER_PHP_PATH`)
   - `php_cs.dist` – update the `@PHP8x5Migration` rule to match
3. Run `ddev restart`
4. Update `composer.lock` via `ddev composer update`
5. Update the version in this file (and `README.md`, in the starter)
