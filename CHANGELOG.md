# Changelog

All notable changes to TYDAL are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.0.0/); this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.2] — 2027-01-02

A security release: update every installation, and follow **Upgrading** below,
which has steps to run once.

### Security

- **A resource's files open only for whoever may see the resource.** They were
  served straight from a public folder: anyone with a file's address could open
  it. `GET /storage/…` is now a route that takes the screens' session cookie or
  an API token and applies the same rule as the resource; in the trash, only for
  whoever could restore it. Addresses don't change, and vaults keep their own.
- **A private delivery vault asks for a key at `/vault/{hash}` too**, as its
  screen says and the other addresses did. Links already shared from one stop
  opening without a key: make the vault public, or share signed links.
- **Deleting a resource for good removes its text from the search**, and so does
  removing one of its files. AITY answers only from live resources, never from
  archived ones or those in the trash.
- **Tags made by AITY go with the last resource that had them** when it is
  deleted for good: their descriptions are written from its text. Tags people
  made stay.
- **A resource's answer carries only what its reader needs.** No longer in it:
  the search vector, where the server keeps each file, the resource's copy of
  its document's raw metadata, and the log of the AITY batches it was in. Each
  file's extracted metadata stays whole. Platform administrators still get the
  stored record, and only they see the **Debug** tab.
- **Package updates** for published advisories: `egulias/email-validator`,
  `league/commonmark`, `nette/utils`, `predis/predis` and `nesbot/carbon`.

### Added

- **Previews of Word, Excel, PowerPoint and video files**, made by the queue
  worker: documents through a Gotenberg service (`DOCUMENT_CONVERTER_URL`;
  without it they have none, as before), videos with ffmpeg. In a vault, the
  preview of a document or video is its picture, not the file.
- **A Word, Excel or PowerPoint file opens with its preview picture and a
  Download button**, instead of an empty panel; every file's window has a download
  button in its bar.
- `@tydal/org-mcp` shows pictures itself: `read_image`, as the caller.

### Changed

- **Editors edit every resource of the organization**, and still delete only
  their own. Nobody is offered an edit that the server would refuse.

### Fixed

- PDF previews are also made with Ghostscript, and the log warns when no tool
  can make one. PDFs show their preview in the trash, Archived and the basket.
- AITY's answers list the documents they name in short.
- The search knows at once the workspace of what a vault has just taken in.
- Two vaults with the same name can both publish a selection; the second failed.
- A vault's address of a photograph in the trash answers 404 instead of failing.
- The collection type field shows only the type's name.

### Upgrading

No migrations. Reinstall the packages (`composer install`, `npm ci`), rebuild the
frontend, refresh Laravel's configuration and route caches and restart the queue
workers. Then:

1. **Delete the link `backend/public/storage`** (`install.sh` does it). While it
   exists, the web server gives out the files before TYDAL is asked.
2. Check that the screens and the API share a host (ports may differ) and that
   `AUTH_COOKIE` (`backend/.env`) equals `VITE_AUTH_COOKIE` (`frontend/.env`);
   both are `JWT` by default. Otherwise no picture opens in the screens. A
   `shared` installation (`configure.sh --infra=shared`) uses `tydal_NAME_jwt`.
3. `php artisan search:reconcile --fix`, once: removes the text left in the search
   by resources deleted before.
4. `php artisan tags:prune`, once: removes AITY's tags that no resource has
   (`--dry-run` only lists them).
5. Optionally, `php artisan previews:render`: makes the previews missing from
   before.

`@tydal/org-mcp` goes to `1.2.0` (`read_image`); `@tydal/client` and
`@tydal/vault-mcp` keep their versions.

## [1.5.1] — 2026-12-23

A security release: update every installation.

### Security

- **Sign-up is closed by default.** `POST /register` answers 403 unless the
  installation sets `TYDAL_ALLOW_REGISTRATION=true`, and a new account never
  joins an organization by itself: a request with an `organization_id` is
  refused.
- **Roles come from the organization acted on.** Editing or deleting an
  organization, managing its members and the roles one may hand out now follow
  the person's role in that organization, not in the one they are working in.
- **Only an owner can demote or remove another owner** (or a platform
  administrator); an organization's administrators could.
- `is_superadmin` and `is_active` are no longer mass-assignable.
- **Each rate limit keeps its own count.** The limited routes shared one count
  per address, so use of one could exhaust another.
- **Package updates** for published advisories, in the server's and the
  JavaScript packages (among them Laravel, Symfony, Guzzle, React Router and the
  MCP SDK).

### Upgrading

No migrations. Reinstall the packages (`composer install`, `npm ci`), rebuild
the frontend and refresh Laravel's configuration and route caches. If people
create their own accounts in your installation, set
`TYDAL_ALLOW_REGISTRATION=true` in `backend/.env`; otherwise make accounts with
`php artisan user:create` or in the platform's users page. `@tydal/client`,
`@tydal/org-mcp` and `@tydal/vault-mcp` keep their versions.

## [1.5.0] — 2026-10-08 

### Added

- **AITY suggestions at the vault write boundary.** A gallery `ingest` with
  `suggest: true` runs AITY on the stored photograph — opt-in per photograph,
  because the consumer may hold the photographer's consent for some and not
  others. AITY only proposes; what the consumer sent is never changed, and
  AITY failing never fails the ingest. `GET …/w/suggestions?resources=…`
  returns the proposed title and description per ingested resource (`off`,
  `pending`, `done`, `failed`) to a key that may `update`; reading never
  starts AITY.
  `@tydal/client` gets `suggestions(resources)`. See
  `docs/architecture/VAULT_WRITE_METHODS.md` §3.

### Upgrading

No migrations and no new configuration. Suggestions run on the existing AITY
pipeline, so they need what AITY already needs: a configured LLM driver and a
queue worker. `@tydal/client` goes to `1.7.0` (`suggestions`);
`@tydal/org-mcp` and `@tydal/vault-mcp` keep their versions.

## [1.4.1] — 2026-10-06

### Added

- **`tools/deploy/server/`**: the files of a working server setup, ready to
  copy — one infrastructure compose (MySQL, Elasticsearch, Redis with a
  password, Tika; ports on `127.0.0.1`, data on a data disk) and, per
  installation, a compose file, a `make-env.sh` that writes the production
  `backend/.env` and creates the database, and an nginx site. With
  `ELASTICSEARCH_INDEX_PREFIX` and the per-installation Redis, cookie and
  database names, several installations share one server. DEPLOYMENT.md:
  "On a server, by hand".

### Changed

- **FullFrame, one word.** The photo-exhibition product is FullFrame
  everywhere: the docs, the help of `exhibitions:setup` / `exhibitions:create`
  and the lines they print ("Paste into FullFrame → …", which FullFrame's
  user guide quotes), comments and seeders. The CLI guide's section anchor is
  now `#photo-exhibitions-fullframe`.

### Upgrading

Nothing to do: documentation, example files and printed text only — no
migrations, no configuration, and `@tydal/client`, `@tydal/org-mcp` and
`@tydal/vault-mcp` keep their versions.

## [1.4.0] — 2026-10-06

### Added

- **Several installations on one server** (#23): `configure.sh <ai> <host|docker>
  --infra=shared --name=NAME` (also accepted by `install.sh`) makes a checkout
  use another checkout's running MySQL, Elasticsearch, Kibana, Tika and Redis
  instead of starting its own. NAME derives what must differ: database and user
  `tydal_NAME` (test database `tydal_NAME_test`), index prefix `NAME_`, Redis
  prefix `tydal_NAME_` plus its own Redis DB numbers, session cookie, the
  SPA's login-token cookie (`VITE_AUTH_COOKIE`, default `JWT`),
  containers `tydal_NAME_*` (Compose project `tydal_NAME`), and app/Vite ports
  offset by 100·slot (`--slot=N`, else kept from the last run, else the lowest
  free slot; a slot whose ports or Redis DBs another installation uses is
  refused). The infrastructure services carry a Compose profile that
  is empty (always on) by default and switched on only in shared mode; on the
  docker tier the app services join the infrastructure stack's network.
  New `tools/deploy/provision-shared.sh` creates the database, test database
  and user (idempotent, `--dry-run`); `start.sh`, `test.sh`,
  `first_install.sh` (resets only that installation's database, indices and
  Redis keys), `install.sh` and `reindex.sh` follow the configured names via
  `tools/lib/stack.lib.sh`. Container names and host ports in
  `docker-compose.yml` are now variables (`TYDAL_STACK`, `TYDAL_HTTP_PORT`, …)
  whose defaults are the old literals, so `--infra=own` (the default) is
  unchanged. Tests take a per-installation database and index prefix from
  `TYDAL_TEST_DB_DATABASE` / `TYDAL_TEST_INDEX_PREFIX` (`tests/bootstrap.php`).
  DEPLOYMENT.md: "Several installations on one server".
- **`--url=URL` for `configure.sh` / `install.sh`**: the public address of an
  installation (own or shared) — writes `APP_URL`, `SANCTUM_STATEFUL_DOMAINS`
  and the SPA's `VITE_API_BASE_URL`, and keeps it as `TYDAL_PUBLIC_URL` in
  `backend/.env` so a later re-run no longer resets it to `localhost`;
  `--url=` drops it. DEPLOYMENT.md: "The public URL".
- **`configure.sh --check`**, run by `install.sh` before its prompt: validates
  the flags, the slot and, in own mode, that no other checkout holds the
  `tydal_*` container names (it names that checkout's folder) — instead of
  failing halfway through `docker compose up`. `--name=NAME` alone now
  implies `--infra=shared`.
- `install.sh` ends with a summary of what it installed (installation, slot,
  app and Vite URLs, public URL, database and index prefix, container status)
  instead of letting it scroll away; composer and npm run quieter.
- **`ELASTICSEARCH_INDEX_PREFIX`** (#14): a per-installation prefix applied to
  every physical index name — collection indices, their `_chunks`
  companions and `vault_<uuid>` — through one helper,
  `ElasticsearchService::physicalIndexName()`. `search_indexes.index_name`
  stays the logical, unprefixed name. Destructive commands only reach this
  installation's prefix: `search:wipe-indices` deletes
  `{prefix}tydal_*,{prefix}vault_*` (and warns when the prefix is empty),
  `search:setup-indices --recreate` and `search:reconcile --fix` act on the
  prefixed names. A prefix with wildcards, or one starting with `tydal_` /
  `vault_`, is refused. Empty by default, so existing installations are
  unchanged. In every backend env template, [DEPLOYMENT.md](DEPLOYMENT.md)
  and [CLI.md](docs/CLI.md#index-prefix-elasticsearch_index_prefix), with the
  migration recipe for an existing installation. The test suite forces
  `test_`, so it never touches a dev installation's indices.
- **Archived page** (#25): archived resources left every listing, search and
  vault, and no page listed them, so once out of the basket they couldn't be
  found again in the web app. New `GET /api/v1/resources/archived` (MySQL, not
  Elasticsearch) lists the current organization's `state = archived`
  resources with the trash's rule — editors and viewers see their own,
  administrators and owners see all — sorting (date, name, ID) and
  pagination. The SPA's new **Archived** page (`/archived`, linked beside
  *Deleted resources*) is modelled on the trash. Each card has **Set live**
  and **Move to trash** icons; the page has **Set all live** (through
  `POST /resources/bulk/state` in batches of up to 200) and **Delete all**
  (moves them to the trash one by one, after a confirmation). Both report
  skipped resources like the basket and leave them listed, and each control
  shows only with its permission (`resources.update` / `resources.delete`).
  User guide chapters 5 and 7.
- **When a resource was archived** (`resources.archived_at`): stamped when a
  resource moves to `archived` (single update, bulk state, any save — the
  model's `saving` hook, called explicitly by the quiet bulk write), cleared
  when it leaves. Migration `2026_10_06_000000_add_archived_at_to_resources`
  backfills existing archived rows from `updated_at`. `GET /resources/archived`
  sorts by `archived_at` by default (`sort_by` accepts `archived_at`, `name`,
  `id`, and still `updated_at`), and the Archived page's cards read
  "Archived <date>".
- **`aity:purge-batches`**: deletes AiTy Review batches reviewed (opened from
  the AiTy Review page) or whose auto-approve job finished more than
  `AITY_BATCH_RETENTION_DAYS` (default 30; `0` disables) days ago — the batch
  workspace only, through `WorkspaceService::deleteWorkspace`, never its
  resources. Batches still waiting, running or being analysed are kept.
  `--days=N`, `--dry-run`; scheduled daily at 04:00. docs/CLI.md.

- **Required fields at the wizard's first step** (#9). When the collection's
  scheme has required metadata fields, step 1 shows a *Required by this
  collection* panel and Next waits until they're filled; the values go into
  every created resource and pre-fill Review. If every upload fails, the
  Upload step shows the server's reason.

### Changed

- **Editors can use the wizard's Auto option** (#10). Auto opens an AiTy
  Review batch (a workspace of purpose `aity_review`), which needed the
  admin-only `workspaces.create`; editors may now open those batches
  (`resources.create` suffices), while ordinary workspaces stay admin-only.
  The wizard no longer swallows an Auto failure: it stays open with the
  reason and reuses the batch already created on retry.
- **Manage Workspaces leaves AiTy Review batches out.** Every Auto upload
  creates one, and the dialog listed them all under *Managed by the system*;
  they have their own page (AiTy Review). Other system workspaces are still
  listed.
- **Consistent wording** (#8, #12, #22). The resource view's legacy
  Active/Visibility controls are gone and cards say Live / Draft / Archived;
  the delete confirmation no longer says "cannot be undone" (resources go to
  the trash); one short id (the tail of the UUID v7) on cards, trash and
  basket; the vault key help names `ingest` / `update` / `withdraw`; the AiTy
  Review empty state points to the wizard's Auto option; VAULT_SYSTEM.md §3
  matches who creates vaults; categories are documented as API-only.
- `install.sh` / `configure.sh` print the full help when the tiers are
  missing.

- **Only administrators change what a vault shows.** Adding resources to, or
  removing them from, a workspace attached to a vault publishes or unpublishes
  them outside TYDAL, so it now takes the new ability
  `workspaces.manage-vault-resources` (admins and owners, via `workspaces.*`)
  on top of `workspaces.manage-resources`. Enforced in
  `WorkspacePolicy::manageResources`, so it covers the single add/remove
  endpoints (resource editor chips, org-mcp tools) and the basket's
  bulk-attach/detach, which report every id skipped as `vault_connected`.
  Editors keep curating plain workspaces and AiTy Review batches; vault write
  ops are unaffected. `GET /workspaces` now returns `vaults_count`, and the
  basket's Workspace dialog and the resource editor's workspace chips show
  vault-connected workspaces disabled ("Shared through a vault — ask an
  administrator") to users without the ability. The basket's empty Workspace
  list now says how to get one (ask an administrator, or Manage workspaces).

### Fixed

- **Unbounded page size on the trash and Archived listings**:
  `GET /resources/trashed` and `GET /resources/archived` now clamp `limit` to
  1..200, the bulk endpoints' cap.
- **Viewers could run AiTy auto-approve** (#19). `POST /aity/auto-approve`
  and `/aity/auto-approve/stream` ran for any member of the organization;
  both now require `manageResources` on a workspace of the current
  organization (403, or 404 for another organization's), the stream before
  it opens.
- **The wizard's exit could fail silently or leave drafts** (#20, #21). Keep
  and Delete all report per-resource failures with Retry or Leave anyway;
  they wait for the upload in flight ("Finishing uploads…") so a resource
  created after the click isn't left as a draft for the hourly purge. Back →
  Next with the same files retries only the failed rows; a resource whose
  file upload fails is deleted again, so the counts match what exists.
- **Editors were offered Save as workspace in the basket** (#11), which they
  can't do; it now shows only with `workspaces.create`.

- **Resources without a description couldn't be edited** (#24). The built-in
  schemes (multimedia, documents, general) required `description`, but only
  the edit form enforced it, so resources created by the wizard, FullFrame or
  AI ingest, or the API — all without one — couldn't be saved or archived
  from the form. `description` is now optional in those schemes (seeder and a
  migration for existing installations; the 10-character minimum still applies
  when one is given), and the edit form only enforces a scheme-required
  description on new resources or when one was already set.
- **Setting a resource to Draft got it permanently deleted** (#26). The
  basket's State action offered *Draft*, and `PUT /resources/{id}` and
  `/resources/bulk/state` accepted it, but the draft reapers
  (`resources:purge-drafts` hourly, `resource:prune` nightly) hard-delete every
  draft past its TTL, files included. Draft is now creation-only: the basket
  offers Live and Archived, and both endpoints refuse `draft` with a 422.
- **Resources missing from search because of `tika_metadata`** (#13). Tika's
  raw file metadata was mapped dynamically, so the first file fixed each
  key's type for the whole index (`mapper [tika_metadata.xmpMM:History:When]
  cannot be changed from type [text] to [date]`) and varied XMP passed the
  1000-field limit; the resource document was rejected. It is now
  `{"type": "object", "enabled": false}`: kept in `_source`, not indexed.
  Existing indices need `search:setup-indices --recreate`,
  `search:reindex` and `search:reconcile --fix` (see
  [CLI.md](docs/CLI.md#upgrading-tika_metadata-no-longer-indexed-13)); until
  then `search:setup-indices` skips the field instead of failing.
- **Facets on text fields** (#13). Workspace and collection searches
  aggregated and filtered on the analysed `text` field (`metadata.author`),
  which failed with `Fielddata is disabled`, so workspace views fell back to
  the database with no facets. Text facets now use their `.keyword` subfield.

### Upgrading

1. **Migrations**: `php artisan migrate` (two: `description` optional in the
   built-in schemes, and `resources.archived_at`, backfilled).
2. **Search indices** (#13): run `search:setup-indices --recreate`,
   `search:reindex` and `search:reconcile --fix` so `tika_metadata` stops
   being indexed and the rejected resources come back
   ([CLI.md](docs/CLI.md#upgrading-tika_metadata-no-longer-indexed-13)).
3. **Rebuild the frontend** (`npm run build`).
4. **Optional, new env vars** (in every template, with comments):
   `ELASTICSEARCH_INDEX_PREFIX` (empty: unchanged; moving an existing
   installation to a prefix is a reindex, see CLI.md),
   `AITY_BATCH_RETENTION_DAYS` (default 30, `0` disables),
   `TYDAL_PUBLIC_URL` (set by `configure.sh --url`), and the SPA's
   `VITE_AUTH_COOKIE` (default `JWT`).
5. The scheduler now also runs `aity:purge-batches` daily at 04:00; nothing
   to do if `schedule:run` / `schedule:work` is already running.
6. `@tydal/client`, `@tydal/org-mcp` and `@tydal/vault-mcp` keep their
   versions.

## [1.3.0] — 2026-10-05

### Added

- **User guide** in [`docs/user-guide/`](docs/user-guide/README.md), for the
  people who use TYDAL rather than run it: viewers, editors, administrators,
  owners and platform admins. Nine chapters with screenshots: getting started,
  finding resources, the upload wizard and AiTy suggestions, tags, the basket
  and bulk actions, workspaces and vaults, the trash, organization settings
  and platform administration. Its *Known issues* section links to the open
  `bug` issues on GitHub.
- **Agent guide**, [`docs/AGENT_GUIDE.md`](docs/AGENT_GUIDE.md), for AI agents
  that use a TYDAL installation. It covers the three rings (installation;
  organization, with AiTy and `@tydal/org-mcp`; vault, with
  `@tydal/vault-mcp`), which one to use, how to connect, the tools, and rules
  of conduct.
- **[`AGENTS.md`](AGENTS.md)** for AI coding agents working on this
  repository: layout, tier-aware commands, tests, and the codebase's rules.
- **`TRUSTED_PROXIES`** (`backend/config/trustedproxy.php`): the IPs or CIDRs
  of a TLS-terminating proxy to trust, or `*` for the direct peer. Behind a
  host nginx, TYDAL saw plain `http` and built `http://` vault and file links;
  with the proxy trusted, they're `https://`. Empty by default, so
  `artisan serve` and the docker dev tier are unchanged. In every backend env
  template and in [DEPLOYMENT.md](DEPLOYMENT.md).

## [1.2.0] — 2026-10-04

### Added

- **`user:create` and `org:create`.** Create a user (`--email`, optionally
  `--org=SLUG --role=…` or `--superadmin`; the password is asked hidden, or
  generated) and an organization (`--name`, `--slug`, `--owner=EMAIL`; the
  owner must exist, and defaults to the oldest platform admin). See
  [CLI.md](docs/CLI.md), "Users and organizations".
- **A vault reports its language.** `/meta` carries `language`, the ingest
  target collection's language (null for a vault with no ingest target), so a
  product can default to it (Full Frame's exhibition language).
  `@tydal/client` 1.6.0 types it.
- **`vault:reslug-files [--vault=SLUG] [--dry-run]`** brings existing file-link
  slugs to the current rule. Run it after upgrading, or after changing
  `TYDAL_EXPORT_VISIBLE_FILENAMES`.
- **`TYDAL_IMAGE_MAX_BYTES` for `@tydal/vault-mcp`** (default 716800, about
  700 KB). `read_image` always asks for the `ai-prepared` rendition within this
  budget, so a tool result fits Claude Desktop's 1 MB limit.

### Changed

- **Uploaded filenames no longer leave TYDAL.** A vault's file links, the
  public JSON `filename` and download names used to come from the uploaded
  file's name, which can carry private details (a person's name, a date).
  Now a file's slug is a 3-character code derived from the file and the
  vault's salt, and downloads are named after the resource:
  `{resource-slug}-{code}.ext`, `{resource-slug}-{code}-{variant}.ext` for a
  rendition, `{resource-slug}-preview.ext` for a preview. Set
  `TYDAL_EXPORT_VISIBLE_FILENAMES=true` to keep the old behaviour. The
  resource agent view and `@tydal/org-mcp`'s `get_resource` no longer return
  the file `slug`. See [VAULT_SYSTEM.md](docs/architecture/VAULT_SYSTEM.md) §4.3.
- **`mcp:token` keeps an existing member's role.** Re-issuing a token used to
  reset the machine user to `editor`. Now a new member gets `--role` (default
  `editor`), and an existing one keeps their role unless `--role` is given,
  which changes it and says so. Editors may only change resources they own: an
  agent that edits other people's resources needs `--role=admin`.
- **`@tydal/org-mcp`'s `update_resource_metadata` answers briefly**: the
  resource id, the fields updated with their saved values, and `updated_at`,
  instead of the whole resource.
- **`exhibitions:create`** asks for a new curator's password with the same
  hidden, confirmed prompt as `user:create`.
- **Brand.** The SPA's default theme is now **TYDAL**, in the logo's blues
  (primary `#1A5D7D`), with the new logo, the "ty" isotype as favicon, an
  `apple-touch-icon` and a 512 px icon. The tagline is "the typed Digital Asset
  Layer" throughout. SVG versions of the logos are in
  `frontend/src/assets/brand/`.
- `@tydal/vault-mcp` and `@tydal/org-mcp` are now 1.1.0.

### Fixed

- **Vault link hashes could clash across vaults.** A link's hash must be
  unique across the installation, but each vault encodes with its own salt, so
  two vaults could produce the same hash. Creating the link then failed. The
  hash now grows by a character until it's free.

### Upgrading

1. Add `TYDAL_EXPORT_VISIBLE_FILENAMES=false` to `backend/.env` (the
   templates have it, with a comment). Leaving it out means the same.
2. Run `php artisan vault:reslug-files`. **Human file addresses change**: a
   `/v/{org}/{vault}/{resource}/{file}` address shared before the upgrade ends
   in the old filename-based slug and stops resolving. Machine addresses
   (`/h/{vault}/{link}`) and resource addresses are unchanged.
3. MCP clients: add `TYDAL_IMAGE_MAX_BYTES` to the vault MCP's environment only
   if you need a budget other than the default (see `mcp.example.json`).

## [1.1.0] — 2026-09-29

### Added

- **Purpose-agnostic vault write ops `ingest` / `update` / `withdraw`.**
  Every purpose's `ingest` now lands in the vault's ingest target, and
  `gallery` vaults gain all three next to `activate`/`open`/`close` (curator
  uploads for Full Frame). The payload is one flat `metadata` document:
  `name` and `description` go onto the resource, every other key into its
  metadata. `update` and `withdraw` only accept resources that vault's
  `ingest` created; the write-info probe lists them (`ingested`) and reports
  `max_upload_bytes`. See [VAULT_WRITE_METHODS.md](docs/architecture/VAULT_WRITE_METHODS.md) §3.
- **`exhibitions:setup` / `exhibitions:create`**: provision Full Frame photo
  exhibitions. `setup` runs once per organization (photo scheme, index and
  Photos collection); `create` runs once per exhibition (workspace, private
  gallery vault, its read + write keys, and optionally a curator account).
- **`POST /api/v1/auth/identify`**: an identity check for products that use
  TYDAL as their identity provider (Full Frame curators sign in with their
  TYDAL account). No token or session is issued; rate-limited per email and
  per IP.
- **Workspaces chosen by name when creating a vault.** The vault form picks
  the workspaces it reads from (`workspace_ids` on vault create/update), and
  the workspaces dialog manages the same links from the other side.
- **`tools/clients/fullframe.sh setup|create`**: a tier-aware front for
  `exhibitions:setup` / `exhibitions:create`, so provisioning Full Frame
  exhibitions no longer needs `docker exec -w /var/www/html …`.
- **`exhibitions:setup --language=CODE`**: the Photos collection gets the
  language you pick (asked interactively, default `en`), and a re-run with
  the option corrects it. When run through `fullframe.sh`, the closing hint
  suggests `fullframe.sh create` instead of `php artisan exhibitions:create`.
- **`exhibitions:create --curator-password=…`**: a new curator's password
  can be chosen instead of changed later. Interactive runs ask for it
  (hidden, confirmed; empty = generated). It's validated before anything is
  created, and an existing account's password is never overwritten.
- **[Quick reference](QUICK_REFERENCE.md)**: every everyday script and
  artisan command on one line, in docker and native form, with preconditions.
- **[Tools index](tools/README.md)**: what goes in each `tools/` category.
- **The scheduler now runs in dev.** Before, nothing ran `schedule:work`, so
  `resource:prune`, `files:purge-uncommitted` and `resources:purge-drafts` never
  fired. The docker tier gets a `scheduler` compose service (`tydal_scheduler`,
  toggled with app/queue by `configure.sh`). On the host tier `start.sh` runs
  `schedule:work` beside the queue. `start.sh` prints where the daemon runs and
  warns if the container is down. DEPLOYMENT.md gains the production cron entry.

### Changed

- **`ai` vault `ingest` payload.** `name` and `source_hash` now travel inside
  the `metadata` JSON field instead of as top-level form fields, which are no
  longer read. `@tydal/client` ≥ 1.5.0 and `@tydal/vault-mcp` already send the
  new shape; raw multipart callers must update.
- **Login and registration are throttled per IP** (20 and 10 a minute), on top
  of the existing per-email limit on failed logins.
- **`tools/` reorganized by role.** `deploy/` keeps the stack lifecycle.
  `clients/` holds what sits at TYDAL's border (`vault-apps.sh`, formerly
  `deploy/clients.sh`, plus `fullframe.sh`). `dev/` holds seeding and smoke
  (`seed-vault.sh`, `loadtest.sh`), and `lib/` the sourced `tier.lib.sh`. The
  root wrappers `./clients.sh` and `./seed-vault.sh` still work.
- **`tools/deploy/test.sh` no longer resets the dev database.** It used to run
  `migrate:fresh --seed` on `tydal` although Pest runs on `tydal_test`. It now
  creates `tydal_test` if missing, runs the `client`/`org-mcp`/`vault-mcp`
  suites (it pointed at the removed `mcp/` workspace), runs every suite even
  after a failure, and accepts `--backend-only` and `-- PEST_ARGS`.

### Fixed

- **Uploads over 50 MB on the docker tier.** The app image's nginx capped
  every request body at 50 MB, below PHP's limits. Its body limit now matches
  `PHP_POST_MAX_SIZE` (310 MB).
- **`seed-vault.sh`** works against the current API again. Resources are created
  with `state: live`, and the vault with `organization_id`, `state: public` and
  `workspace_ids`. The removed `visibility` / `is_published` fields made every
  resource create fail and the vault come out private.
- **`vault-apps.sh`** shields `org-mcp/` and `vault-mcp/` `node_modules`
  (it listed the removed `mcp/`).

### Removed

- `tools/deploy/populate.sh`, `tools/deploy/query.sh` and `tools/bulk_uploader/`.
  They had broken against the current API: `visibility` instead of the required
  `state`, and calls to the removed `extract`/`autotag` endpoints. The uploader's
  accept/tags logic already lives in `AutoApprovalService`. Use
  `tools/dev/seed-vault.sh` for dev data (see [tools/README.md](tools/README.md#removed)).

## [1.0.0] — 2026-09-23

First public release of TYDAL — a multi-tenant, schema-driven semantic knowledge
system that exposes shared **Resources** through contextual **Vaults** with
tiered AI-interaction surfaces (REST, MCP, embeddings, graph). Internally this is
the "v2" architecture (the CDN delivery layer promoted to the Vault projection
layer); as a shipped product it is version 1.0.0.

### Added

- **Collection creation provisions its own ES index.** `CollectionService::createCollection`
  now calls the same logic as `search:setup-indices` (mapping + `_chunks`
  companion) the moment a collection is created — through the admin UI, or
  the installer seeders — deriving the mapping from whatever schemes already
  use that index. A scheme with no collection gets no index built at all, so
  `first_install.sh` no longer eagerly builds every seeded scheme's index up
  front; picking "Documents" later provisions it then, not before. See
  [CLI Guide](docs/CLI.md#searchsetup-indices).
- **`documents` collection scheme** (Word, PDF, text, images) alongside
  `multimedia` (now video/image/audio only — PDF moved to `documents`).
  `tools/deploy/first_install.sh` (renamed from `cleanup.sh`) asks
  interactively which starter collection(s) to seed once the schema is
  seeded, built from `php artisan schema:starter-options` — a new
  `is_system` scheme becomes selectable there with no script edit. See
  [CLI Guide](docs/CLI.md).
- **The Basket** — one persistent, inspectable multi-select for the dashboard,
  identical in grid and list, surviving paging, filters and scope changes;
  reviewable at `/basket`, with **Save as workspace** to graduate it. Replaces the
  list-only transient selection. See
  [Basket & Bulk Actions](docs/architecture/BASKET_AND_BULK_ACTIONS.md).
- **Bulk actions** — `bulk-attach` / `bulk-detach` workspace membership, bulk
  lifecycle `state`, and additive/subtractive bulk semantic tagging, each capped
  at 200 ids with a partial-success report (`requested` / `applied` / `skipped`)
  and an `indexing: immediate | queued` hint so the UI knows whether its refetch
  will race the reindex.
- **Organization settings** (`/organization`) — member management and
  organization-scoped collection creation for owners/admins, sharing the platform
  panel's chrome via `SettingsShell`.
- **Scheme & index visibility** — `global | restricted` with an organization pivot,
  so one customer can be given a field contract, or a search index, of their own
  without per-organization indexes becoming the rule. Plus scheme **cloning**
  into an organization, a field editor that is live only while a scheme is unused,
  and a per-organization **collection quota**.
- **Permission-aware UI** — `/me` and `/login` now return the resolved permission
  list; controls the role will never grant are hidden, contextual blocks are
  disabled with a reason, and the server 403 remains the backstop.
- Docs: [Roles & Permissions](docs/architecture/ROLES_AND_PERMISSIONS.md),
  [Basket & Bulk Actions](docs/architecture/BASKET_AND_BULK_ACTIONS.md); visibility,
  cloning and editing rules added to
  [Schema Field Contract](docs/architecture/SCHEMA_FIELDS.md).

### Changed

- **Migrations re-consolidated to one baseline.** All migrations since the
  2026-06-01 baseline (vault org scoping, vault keys, resource embeddings,
  per-resource link slugs, schema overlays, per-vault indexing, the resource
  relation graph, vault provenance/grant epoch, the resources/vaults
  state-flag collapse, vault write abilities + audit, scheme/index
  visibility) are folded back into
  `2026_06_01_000000_create_initial_tydal_schema.php`. A fresh install now
  runs one migration instead of fourteen; future schema changes still land
  as normal incremental migrations after it.
- **Authorization resolves through `config/permissions.php` alone.** All five
  policies dropped their hand-written role lists for `can('area.action')`, keeping
  only contextual checks. `App\Support\Permissions` is the one matcher, shared by
  the Gate and the `/me` payload. `App\Enums\OrganizationRole` names the roles;
  `App\Support\SchemaContract` does the same for the field vocabulary, now read by
  both the write endpoint and `schema:validate`.
- A **platform administrator no longer needs to be a member of an organization**
  to work in it: `currentEffectiveRole()` resolves them to the config's
  `superadmin` block, and `CategoryPolicy` / `CollectionPolicy` gained the
  `before()` hook they alone were missing.
- **Administrators may act on resources they did not create.** `ResourcePolicy`
  `update`/`delete` previously required ownership unconditionally, while
  `restore`/`forceDelete` already allowed admin/owner — the two halves now agree.
- Editors no longer create or delete workspaces, nor create collections: both are
  structural acts (a workspace is what a vault projects; a collection pins a
  scheme and an index). Owners are uncapped so ownership can be transferred.
- New collections are given the most specific search index their organization is
  entitled to, instead of `null`.
- Bulk reindexing runs inline at or below 25 resources and queues above it, and
  refreshes the indices it touched — Elasticsearch is near-real-time, so even a
  synchronous write was invisible to the next search for up to a second.

### Fixed

- A scheme field with `storage: column` naming anything other than `name`,
  `description` or `type` had nowhere to be written (mass assignment silently
  dropped it) and never rendered in the resource form — a required field
  could be added to a scheme and simply never show up. `SchemaContract`,
  `schema:validate` and the scheme editor now reject/flag it and disable the
  `column` option for any other field name.
- `POST /organizations` and `POST /auth/register` (with an organization) failed
  with `SQLSTATE[42S22]`: both passed an `id` column `organization_user` does not
  have. Because they were the only writers of `org-admin`, that role could never
  exist — which made `OrganizationPolicy::update` permanently false and left **no
  organization owner able to invite or promote anyone**.
- `POST /collections` never generated a `slug` (`NOT NULL`, no default) and never
  authorized `create`.
- Resource and category creation were not authorized at all — a viewer could
  create both. Now authorized in the FormRequest, before validation.
- `GET /organizations/{id}/users` had no authorization: any authenticated user
  could read any organization's member list.
- `ResourcePolicy::restore` / `forceDelete` omitted the organization check, so an
  administrator of one organization could permanently destroy another's trashed
  resource given its id.
- Deleting a workspace left its members' search documents stale, and left them
  **publicly projected** in that workspace's vaults: the pivots cascade at the
  database level, bypassing Eloquent. `indexResourceIntoVaults` also only ever
  added, never pruning vaults a resource had stopped being reachable in — which
  affected any detach, not only deletion.
- Bulk semantic tagging no longer replaces a resource's whole tag set.
- System workspaces leaked into the catalogue facets; the workspace manager, which
  is designed to show them, never received them.
- Creating, renaming or deleting a workspace did not refresh the dashboard, so
  deleted workspaces kept showing as chips on resource cards.
- `/admin` was auth-only: any signed-in user reaching the URL got the full panel.
- The avatar menu's Profile and Settings entries did nothing; it now shows who you
  are signed in as, and where.
- `org-mcp`'s `sync_tags` tool always created a duplicate tag instead of
  reusing an existing one: it read the `/semantic-tags` list/create responses
  at the wrong envelope paths (expecting a nested key neither endpoint
  returns), so it never found a match and the final sync then sent `null`
  IDs, which the backend correctly rejected. Once any duplicate existed, a
  second bug compounded it — the label→id lookup had no defined tie-break
  when two tags shared a label, so which one a later sync reused was
  non-deterministic across calls. Both fixed; label resolution now always
  prefers the lowest (oldest) id for a given label.

### Removed

- `spatie/laravel-permission` — installed but entirely inert (no `HasRoles`, no
  config, no migrations, its `Gate::before` never registered).
- `CheckOrganizationRole`, `EnsureHasOrganization`, `SetCurrentOrganization` —
  middleware never aliased and never referenced by any route.
- The `org-admin` and `org-member` pivot roles, and `config/permissions.php`'s
  unread `resource_actions` block.

### Vault system — the projection boundary

- **Vault entity** projecting one or more Workspaces, with five purposes:
  `delivery` (the classic CDN behavior, unchanged), `gallery`, `obsidian`,
  `ai`, and `mixed`.
- **Dual addressing grammar** — human `/v/{org}/{vault}/…` and machine
  `/h/{vaultHash}/{linkHash}` — resolving the same (vault, resource, file)
  triple through one tier-gated operation grammar (`meta`, `tags`, `resources`,
  `search`, `embed`, `graph`, `ask`; per-resource `files`, `chunks`, `links`,
  `related`, `preview`).
- **Tiered exposure model** (identity → chunks → binary) gated per purpose, with
  `exposure_policy` overrides (`allow_chunks`, `allow_binary`, `allow_ask`,
  `chunk_roles`, `address_roles`, `rag_min_score`).
- **Boundary integrity** — only vault-scoped opaque link hashes cross the
  boundary; internal resource/file UUIDs never leak. Salt rotation re-randomizes
  every address.
- **Three access forms**: published (open), vault keys (`tvk_…`, SHA-256 at
  rest), and time-limited **signed grants** (`?sig=&exp=`, HMAC over the vault
  salt with an epoch for one-shot revocation). Existence-hiding 404s for
  unpublished vaults.

### Schema-driven indexing

- `collection_schemes.fields` as the single field contract driving dynamic
  forms, ES mappings, facets, validation, and MIME gating. Field names are
  charset-constrained (`^[a-z][a-z0-9_]*$`).
- **Per-vault Elasticsearch indexes** with schema-overlay-resolved presentation
  slots, so a field's meaning and index behavior vary per vault mode.
- Rebuildable-cache philosophy: ES is derived from MySQL; DB fallbacks answer
  keyword search when an index is absent.

### AI layer

- **Embeddings**: per-resource mean vectors and per-chunk vectors (provider-
  pluggable — Jina / Voyage / Ollama), with a synthetic metadata chunk so every
  resource (including images) is present in vector space.
- **Semantic search** (k-NN) over resources and chunks, plus a query-embedding
  compute tool (`/embed`).
- **Knowledge graph**: tag co-occurrence and embedding-similarity edges, vault-
  projected `/related` and `/graph` (cross-vault edges never leak), and
  cluster→auto-vault materialization.
- **Vault ask head** — grounded, citation-bearing Q&A over a vault's own
  projection, with SSE streaming; retrieval walks the same tier-gated grammar as
  any client. Relevance floor is owner-tunable per vault and per organization.
- **Two MCP servers**: the organization-scoped management surface (`@tydal/org-mcp`)
  and the Vault-scoped consumer surface (`@tydal/vault-mcp`), read-only by
  default with supported writes enabled through a write key.

### Experience layer

- **`@tydal/client`** — the framework-agnostic TypeScript SDK for the SPA,
  Vault apps and external integrations. Both MCP adapters use their own HTTP
  wrappers.
- **Three vault renderer apps**, each an independent build over the public vault
  grammar: **gallery** (exhibition wall), **obsidian** (graph + notes), and the
  **AI chat** app (streaming ask).
- React SPA admin surface for organizations, workspaces, collections, resources,
  vaults, keys, and signed-URL minting.

### Resource & media model

- Three file roles (`canonical` / `component` / `supporting`) with defined
  metadata/text/embedding contribution semantics and audit tooling
  (`resources:audit-roles`).
- Text extraction (Tika), chunking, preview/snapshot generation, and AI
  auto-tagging/enrichment through an async queue.

### Operations & tooling

- Artisan lifecycle: `search:setup-indices`, `search:reindex [--vault]`,
  `search:reconcile [--fix]` (resource **and** chunk drift), `search:embed`,
  `schema:validate`, `graph:rebuild`, `mcp:token`.
- Docker-first dev stack with deploy scripts: `start.sh`, `clients.sh`,
  `seed-vault.sh`, `reindex.sh`, `loadtest.sh`.

### Security

- Policy-based authorization with numeric roles; multi-tenant org context
  validated on the `X-Organization-ID` header.
- Scoped API-key abilities (`read` / `ask` / `write`) with a token-management
  privilege guard.
- Global schema/index configuration writes restricted to superadmin; auth cookie
  hardened with `Secure` over HTTPS. (See the security review notes in
  `ROADMAP_MILESTONES.md` §6.1.)

### Performance

- O(1) query budgets on all vault listing endpoints (index, search, related,
  graph) via batched link resolution and eager snapshot loading — pinned by
  regression tests.
- Cached query embeddings (deterministic per model) — one provider round-trip
  per ask instead of two.

### Documentation

- Canonical
  [`ARCHITECTURE_AND_ROADMAP.md`](docs/architecture/ARCHITECTURE_AND_ROADMAP.md),
  [`VAULT_SYSTEM.md`](docs/architecture/VAULT_SYSTEM.md),
  [`SCHEMA_FIELDS.md`](docs/architecture/SCHEMA_FIELDS.md),
  [`MIGRATION_V1_V2.md`](docs/planning/MIGRATION_V1_V2.md), CLI guide, and
  OpenAPI 3.0 spec.

[Unreleased]: https://github.com/eonity-org/tydal/compare/v1.5.2...HEAD
[1.5.2]: https://github.com/eonity-org/tydal/compare/v1.5.1...v1.5.2
[1.5.1]: https://github.com/eonity-org/tydal/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/eonity-org/tydal/compare/v1.4.1...v1.5.0
[1.4.1]: https://github.com/eonity-org/tydal/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/eonity-org/tydal/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/eonity-org/tydal/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/eonity-org/tydal/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/eonity-org/tydal/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/eonity-org/tydal/releases/tag/v1.0.0
