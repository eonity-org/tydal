# 🛠️ TYDAL CLI Guide

Every custom artisan command, what it's for, and the operational recipes that
string them together. All commands run from `backend/`:
`php artisan <command>`. On the docker application tier run them inside the
app container: `docker exec -w /var/www/html tydal_app php artisan <command>`
(the `-w` matters; without it you get `Could not open input file: artisan`).
`tydal_app` is the default container name; an installation configured with
`configure.sh … --infra=shared --name=NAME` uses `tydal_NAME_app` (see
[DEPLOYMENT.md](../DEPLOYMENT.md#several-installations-on-one-server)), and
`docker compose exec -w /var/www/html app php artisan <command>` works for both.
Commands that check integrity exit **non-zero on findings**, so they slot into
CI as-is. For a one-line-per-command cheat sheet with both forms and
preconditions, see [QUICK_REFERENCE.md](../QUICK_REFERENCE.md); for the shell
scripts that wrap these, see [tools/README.md](../tools/README.md).

## Search index lifecycle

### `search:setup-indices`

Create or update the Elasticsearch indexes (resource + companion `_chunks`
index per `search_indexes` row). Mappings are **fully derived from the
collection schemes** ([SCHEMA_FIELDS.md](architecture/SCHEMA_FIELDS.md)) — idempotent:
existing indexes receive additive `putMapping`, new ones are created.

```
php artisan search:setup-indices                # create/update all
php artisan search:setup-indices --index=NAME   # one index
php artisan search:setup-indices --recreate     # drop + recreate
```

An index's mapping is the **union of every scheme whose collections live in
it** — see [`search:indexes`](#searchindexes) below. If two of those schemes
declare the same field incompatibly, the command **refuses that index** (and
exits non-zero) rather than picking one; resolve it with `search:indexes
--check`.

⚠️ ES cannot change an existing field's **type** — after changing a field's
`es_type`, use `--recreate`, then `search:reindex`. Adding new fields never
needs it. `--recreate` drops the companion `_chunks` index too, so chunk
vectors have to be rebuilt afterwards (`search:reconcile --fix` or
`search:embed`, with a queue worker running).

Every name it creates or drops is the **physical** name, under this
installation's [`ELASTICSEARCH_INDEX_PREFIX`](#index-prefix-elasticsearch_index_prefix)
(`search_indexes.index_name` stays the logical, unprefixed name). `--recreate`
therefore only ever drops this installation's indices.

#### Upgrading: `tika_metadata` no longer indexed (#13)

Resource indices used to map Tika's raw file metadata (`tika_metadata`)
dynamically. The first file fixed each key's type for the whole index
(`mapper [tika_metadata.xmpMM:History:When] cannot be changed from type [text]
to [date]`) and varied XMP pushed the index past the 1000-field limit, so
resource documents were rejected and went missing from search. The mapping is
now `{"type": "object", "enabled": false}`: kept in `_source`, never indexed
(nothing searched on it). A mapping can't be changed in place, so an existing
index keeps the old one until it is rebuilt. Plain `search:setup-indices`
leaves `tika_metadata` out of its update on such an index (and logs a warning)
instead of failing. To apply the fix:

```
php artisan search:setup-indices --recreate   # this installation's (prefixed) indices only
php artisan search:reindex
php artisan search:reconcile --fix            # re-embeds the dropped _chunks (queue worker) — re-run to confirm
```

If you're also adopting an index prefix, do that instead: it builds fresh
indices with the new mapping, so the `--recreate` isn't needed (see below).

### Index prefix (`ELASTICSEARCH_INDEX_PREFIX`)

Every physical index name goes through one prefix: collection indices
(`{prefix}<index_name>`), their chunks (`{prefix}<index_name>_chunks`) and
vault indices (`{prefix}vault_<uuid>`). Two installations pointed at the same
cluster (production and staging, several tenants on one Elastic Cloud
deployment) must use different prefixes. Otherwise they share indices, and
one installation's `search:wipe-indices`, `--recreate` or `reconcile --fix`
deletes the other's data.

- Empty (the default) keeps the legacy unprefixed names.
- Lowercase letters, digits, `_`, `-`, `.`, starting with a letter or digit.
  A prefix starting with `tydal_` or `vault_` is refused, because an
  unprefixed installation's wipe pattern (`tydal_*,vault_*`) would match it.
- Don't pick prefixes where one starts with another installation's
  `{prefix}tydal_` (e.g. `prod_` and `prod_tydal_x_`).
- Tests (`phpunit.xml`) force `test_`.

**Moving an existing installation to a prefix.** The new indices start empty
and are rebuilt from MySQL. Search is incomplete until the reindex finishes.

```
# 1. backend/.env
ELASTICSEARCH_INDEX_PREFIX=prod_
php artisan config:cache          # production (cached config)
php artisan queue:restart         # workers pick up the new prefix

# 2. build and fill the prefixed indices
php artisan search:setup-indices
php artisan search:reindex
php artisan search:reindex --vault=all
php artisan search:reconcile --fix   # chunk vectors + metadata chunks (queue worker); re-run until clean

# 3. remove the old unprefixed indices BY HAND, by exact name
curl 'localhost:9200/_cat/indices/tydal_*,vault_*?v'
curl -X DELETE 'localhost:9200/tydal_multimedia,tydal_multimedia_chunks,vault_0198…'
```

Step 2 re-embeds every chunk, which calls the embedding provider. To skip
that, copy the old chunk indices with Elasticsearch's `_reindex` API
(`{"source": {"index": "tydal_multimedia_chunks"}, "dest": {"index":
"prod_tydal_multimedia_chunks"}}`) after `search:setup-indices` and before
deleting them. Step 3 is manual on purpose: don't use `search:wipe-indices`
for it (it now targets `prod_tydal_*,prod_vault_*`), and on a shared cluster,
check each name belongs to this installation before deleting it.

You rarely need to run this by hand for a *new* collection: `CollectionService::createCollection`
(used by both the admin UI and the seeders) already provisions the collection's
index — and its `_chunks` companion — the moment it's created, deriving the
mapping from whatever schemes already use that index. A scheme nobody has
created a collection for gets no index at all, so a fresh install only builds
what it actually seeded a collection for; run this command yourself for the
cases that path doesn't cover — bulk rebuilds, mapping changes on an existing
index, or a collection created by hand straight in the database.

### `search:indexes`

Inspect what actually lives in each index: its collections, the schemes behind
them, and the field vocabulary they merge into.

```
php artisan search:indexes                     # every index
php artisan search:indexes --index=NAME        # one, in detail
php artisan search:indexes --check             # problems only, exit 1 on conflicts
php artisan search:indexes --check --strict    # divergences fail too
```

```
kit_image_lab (Image Lab Index · global · 2 collection(s))
  collection image-lab-figures (#7) → kit_image_lab_source
  collection image-lab-output  (#8) → kit_image_lab_output
  vocabulary (5 term(s)):
    kind         keyword        facet     kit_image_lab_source
    license      keyword        facet ×2  kit_image_lab_source, kit_image_lab_output
    attribution  text+keyword         ×2  kit_image_lab_source, kit_image_lab_output
  ✓ no conflicts
```

**Why this exists.** An ES index holds exactly one mapping: a field path binds
to one type for every document in it. Several collections — and so several
schemes — routinely share an index, which makes the index a **contract**: a
field name means one thing there, and every scheme on it either agrees or
doesn't belong. Nothing made that visible before; the admin UI lists indexes
but only edits their visibility.

Two kinds of disagreement, reported separately:

| | Meaning | Effect |
|---|---|---|
| **conflict** (`✗`) | same field, incompatible `es_type`/`es_fields` | ES cannot represent both. `search:setup-indices` refuses the index; `--check` exits 1 |
| **divergence** (`~`) | same field and type, different `is_facet`, label, or option list | ES is fine; the consumers that dedupe by field name resolve it by scheme order. Warning only, unless `--strict` |

Fix a conflict by renaming one field, or by giving one scheme its own index —
mark a `SearchIndex` `restricted` and pivot it to the organization, then
repoint the collections (`index_id`). `CollectionService::defaultIndexIdFor()`
already prefers an organization's own index over a shared one, which is how
"give the big customer their own index" works without making per-organization
indexes the rule.

> The **vault** index is built separately (`buildVaultMappings`): it already
> unions across every scheme a vault projects, and types fields from the slot
> vocabulary rather than from `es_type`. `search:indexes` covers collection
> indexes only.

### `search:reindex`

Rebuild ES documents from MySQL (ES is a rebuildable cache — this is the
sledgehammer; prefer `search:reconcile` for targeted repair).

```
php artisan search:reindex                   # everything
php artisan search:reindex --collection=1    # one collection
php artisan search:reindex --vault=expo      # recompose one vault's projected index (uuid|slug|all)
```

Per-vault projected indexes (`vault_{uuid}`, Epic 3.2) normally rebuild
themselves — overlay, purpose, and scheme changes queue `RebuildVaultIndex`
automatically (needs a queue worker). `--vault=` is the manual/synchronous
form.

### `search:reconcile`

Detect (and optionally repair) MySQL ↔ ES drift per index — the surgical
alternative to a full reindex. Three drift classes: **missing** (a `live`
resource without a document), **stale** (`updated_at` mismatch), **orphaned**
(document whose resource is gone or no longer `live`).

```
php artisan search:reconcile                  # report only, exit 1 on drift
php artisan search:reconcile --fix            # reindex missing/stale, purge orphans
php artisan search:reconcile --collection=1   # scope to one collection
```

It lists and purges only this installation's physical (prefixed) indices. With
an empty prefix on a cluster shared with another unprefixed installation, the
other installation's documents look orphaned and `--fix` would delete them.
Set a prefix first.

### `search:embed`

Dispatch `EmbedFileChunks` jobs for files that have extracted text — backfill
chunk vectors after enabling embeddings or changing the embedding model.

```
php artisan search:embed                    # all eligible files
php artisan search:embed --collection=1     # one collection
php artisan search:embed --file=UUID        # one file
```

Requires a running queue worker (`php artisan queue:work --timeout=360`).
Each completed job also refreshes the resource-level mean embedding
([RESOURCE_MODEL.md](architecture/RESOURCE_MODEL.md)).

### `search:wipe-indices`

**DEV ONLY.** Deletes every `{prefix}tydal_*`/`{prefix}vault_*` Elasticsearch
index outright, where `{prefix}` is [`ELASTICSEARCH_INDEX_PREFIX`](#index-prefix-elasticsearch_index_prefix).
With a prefix, only this installation's indices match. With the default empty
prefix the pattern is `tydal_*,vault_*`, which also matches **any other
unprefixed installation on the same cluster**, and the command warns. It never
matches a prefixed installation (a prefix can't start with `tydal_`/`vault_`).
Never run it, or `first_install.sh`, against a cluster another unprefixed
installation uses. (A shared-infrastructure installation, `configure.sh
--infra=shared --name=NAME`, always has the prefix `NAME_`.)

Exists because `migrate:fresh` only touches MySQL — Elasticsearch is a
separate service with no hook into Laravel's migrator, so an index for a
scheme/vault that isn't recreated by whatever runs *after* a `migrate:fresh`
(e.g. `tools/deploy/first_install.sh` re-provisions only the starter
collection(s) you pick) survives, orphaned, still pointing at MySQL rows that
no longer exist. `first_install.sh` calls this first, unconditionally, so its
"reset" is actually complete.

```
php artisan search:wipe-indices --force   # no prompt (dev env never prompts anyway)
```

## Integrity checks (CI-able)

### `schema:validate`

Validate every collection scheme's `fields` array against the field contract
([SCHEMA_FIELDS.md](architecture/SCHEMA_FIELDS.md)): name format/uniqueness, known types,
`type`/`es_type` compatibility, facet aggregatability, validator coherence,
`select` option lists, `accepted_mimetypes` patterns.

```
php artisan schema:validate                   # all schemes, exit 1 on violations
php artisan schema:validate --scheme=multimedia
```

### `resources:audit-roles`

Audit the resource composition invariants
([RESOURCE_MODEL.md](architecture/RESOURCE_MODEL.md)): single active canonical, no
component beside a canonical, canonical carries no relation, single snapshot
flag; reports metadata-only resources and files stranded on soft-deleted
resources.

```
php artisan resources:audit-roles         # report only, exit 1 on violations
php artisan resources:audit-roles --fix   # newest canonical wins, peers demote, relations cleared
```

### `vault:validate-policy`

Validate every vault's `exposure_policy` against the capability vocabulary
([VAULT_SYSTEM.md](architecture/VAULT_SYSTEM.md) §6.3). The API rejects unknown keys on
write, but rows created before that validation existed — or edited straight in
SQL — can still carry a misspelt key, which reads as "silently on the preset"
rather than as an error.

Two severities: **errors** (`-`) fail the run, **notices** (`~`) report a
deliberate widening and do not.

```
php artisan vault:validate-policy                  # all vaults, exit 1 on violations
php artisan vault:validate-policy --vault=figures  # one vault (id, hash or slug)
php artisan vault:validate-policy --quiet-notices  # errors only, for a terse CI log
```

Errors: unknown capability keys, wrong value types, an `ingest` target that
does not exist or belongs to another organization, and an `ai` vault that
accepts `ingest` with no target configured at all. Notices: an `ai` vault with
`allow_binary` on (the transforming-consumer recipe), a non-AI vault answering
`/ask`, and `write_methods` widened past the purpose vocabulary.

### `vault:reslug-files`

Rewrite the human slugs of vault **file** links with the current rule
([VAULT_SYSTEM.md](architecture/VAULT_SYSTEM.md) §4.3): a 3-character code per
file and vault by default (`/v/acme/expo/album/k7q`), or the filename's slug when
`TYDAL_EXPORT_VISIBLE_FILENAMES=true`. File slugs used to come from the uploaded
filename, and a slug is stored when its link is first minted, so links minted
before the change still publish filenames in their `/v/` address — camera
serials, dates, the names of people photographed. Run it once after upgrading,
and again after switching the setting.

```
php artisan vault:reslug-files --dry-run          # list old → new, write nothing
php artisan vault:reslug-files                    # all vaults
php artisan vault:reslug-files --vault=figures    # one vault (id, hash or slug)
```

Hash addresses (`/h/…`) don't change; old `/v/…/{file}` paths stop resolving,
so anything that stored them (a FullFrame exhibition, a bookmark) should use the
new path or the hash. Idempotent: a second run reports nothing to change.

## Resource graph (Epic 4.3)

### `graph:rebuild`

Rebuild the auto-asserted layers of the resource relation graph. Each origin
is its own rebuild domain — `tags` (co-occurrence: resources sharing ≥
`--min-shared` active tags, weight = Jaccard of their tag sets) and
`semantic` (embedding k-NN over the resource mean embeddings, pairs scoring ≥
`--min-score`). Curator (`manual`) edges are never touched.

```
php artisan graph:rebuild                       # both layers, every org
php artisan graph:rebuild --org=acme --tags     # one org, tag edges only
php artisan graph:rebuild --semantic --k=8 --min-score=0.8
```

### `graph:clusters`

Read-only view of the graph's connected components (union-find over
`related` edges, all origins) — the raw material Epic 4.5 materializes into
auto-named cluster vaults. Run `graph:rebuild` first.

```
php artisan graph:clusters --org=acme           # human-readable
php artisan graph:clusters --json               # machine-readable
```

### `graph:materialize`

Materialize the clusters as **auto-created vaults** (Epic 4.5): one
`purpose=mixed`, `generated_from='clusters'` vault per cluster, projected
through a dedicated system workspace. Member-overlap matching keeps a
cluster vault's slug and hash stable across runs while its LLM-generated
human name refreshes; stale cluster vaults are retired. Curator vaults are
never touched. Same operation over HTTP:
`POST /api/v1/platform/vaults/clusters/rebuild` (superadmin).

```
php artisan graph:materialize --org=acme
php artisan graph:materialize --min-size=3      # ignore tiny clusters
```

## Users and organizations

TYDAL has no accounts of its own: people, organizations and roles are made and
changed in TYDIR, the Eonity account directory, and reach TYDAL by its entry
token and its events (`docs/architecture/TYDIR.md`). Use TYDIR's
`user:create` and `org:create`, its screens, or its invitations.

### `tydir:export`

```bash
php artisan tydir:export /tmp/tydal-people.json
```

Writes this install's people, organizations and memberships, with their ids and
password hashes, for TYDIR's `php artisan tydal:import` (an install that had
people before TYDIR moves them once). The file is readable by its owner only;
delete every copy once imported.

## MCP access

### `mcp:token`

Issue a scoped Sanctum token on a dedicated machine user for the **org-wide**
MCP server (`org-mcp/`). Re-issuing with the same `--name` revokes the previous
token.

```
php artisan mcp:token                                      # defaults: editor, read+ask
php artisan mcp:token --org=acme --role=viewer \
    --abilities=read --name=claude-desktop --days=90
```

Options: `--email=` machine user (created if missing) · `--org=` slug or UUID
· `--role=` viewer|editor|admin — a new machine user defaults to editor; an
existing one keeps its role unless `--role` is given, which then changes it ·
`--abilities=` read,ask,write · `--name=`
identifies the token (re-issuing with the same name revokes the old one —
name it after the client/machine, e.g. `claude-desktop`, so you can rotate it
later without accumulating orphaned tokens) · `--days=` lifetime (default: no
expiry).

**Which role an agent needs.** An editor may only change resources it owns, so
an agent that only adds its own uploads works as editor; an agent that edits
the organization's existing resources (titles, descriptions, fields of photos a
curator uploaded) needs `--role=admin` together with `--abilities=read,write`.

The **vault** MCP server (`vault-mcp/`) does not use tokens — published
vaults connect keyless; private vaults use a **vault key** minted via
`POST /api/v1/platform/vaults/{id}/keys` (see
[VAULT_SYSTEM.md](architecture/VAULT_SYSTEM.md) §7). A key carries an `abilities` set —
`["read"]` (the consumer surface) or, for a vault whose purpose exposes write
methods, `["w:activate", …]` / `["w:ingest"]` (the write boundary, [VAULT_WRITE_METHODS.md](architecture/VAULT_WRITE_METHODS.md)).
Set `TYDAL_VAULT_WRITE_KEY` on the vault-MCP connection and the purpose's write
ops (`ingest` on an `ai` vault) appear as tools — read-only otherwise.
There is no CLI for vault keys — they are minted in the admin UI or via that endpoint.

## Photo exhibitions (FullFrame)

Prepare TYDAL to serve photo exhibitions to a gallery client such as
[FullFrame](https://github.com/eonity-org/fullframe), with nothing to configure
by hand. Opt-in: the installer stays generic.

`tools/clients/fullframe.sh setup|create …` runs these two commands with the
same options on either tier (it finds where artisan runs), so it's the
easiest way in. See [tools/README.md](../tools/README.md#clients--the-border).

### `exhibitions:setup`

Once per organization; safe to re-run.

```bash
php artisan exhibitions:setup --org=lucila                          # own index: tydal_photo_exhibition
php artisan exhibitions:setup --org=lucila --index=tydal_multimedia # share an existing index
php artisan exhibitions:setup --org=lucila --language=es            # collection language (asked if omitted)
```

Creates (or updates) the `photo_exhibition` scheme — title, author (credit),
year, technique and dimensions (details), description — its index, and the
organization's **Photos** collection. An organization that already has a
collection on the scheme keeps it; the index only ever gains fields (no
rebuild). `--collection=Name` renames the collection it creates.

`--language` is the language the photographs' texts are written in, as an ISO
code (`en`, `es`, `ca`, `pt-BR`…). When it's omitted, an interactive run asks
while creating the collection; a non-interactive one uses `en`. On a re-run,
`--language` corrects an existing collection. Without it, a re-run never
asks and never changes the language. The hint printed at the end names
`tools/clients/fullframe.sh create` when you came through the wrapper.

### `exhibitions:create`

Once per exhibition.

```bash
php artisan exhibitions:create --org=lucila --name="Semana 42" [--slug=semana-42] \
  [--curator=ana@example.org [--role=editor]]
```

Creates the exhibition's workspace and a **private gallery vault** that shows
it, with that workspace + Photos as its ingest target (curator uploads land
there), and mints a read key and a write key (`w:activate/open/close` to
publish, `w:ingest/update/withdraw` for uploads). Prints the shared vault URL
and both keys — paste them into FullFrame's *Connect an exhibition*. The keys
are shown only once. Refuses a slug already used by a vault in the organization.

`--curator` gives someone the studio: TYDIR invites them to the organization
with `--role` (`editor`, the default, manages exhibitions; `viewer` gets a
read-only studio; `admin` also administers the organization), on behalf of
its owner. They make their Eonity account from TYDIR's email and sign into
FullFrame's studio with it. Someone already a member keeps their role (change it
in TYDIR); ownership is never granted. It needs `TYDIR_SERVICE_CREDENTIAL`
(TYDIR's `tydir:service-client tydal`); without it the exhibition is made and
the command says to invite the curator from TYDIR.

## Housekeeping (scheduled — see `bootstrap/app.php`)

| Command | Schedule | Purpose |
|---|---|---|
| `resource:prune` | daily 03:00 | permanently delete abandoned drafts (`--draft-hours=24`) and expired soft-deletes (`--deleted-days=30`); `--dry-run` supported |
| `files:purge-uncommitted` | daily 03:30 | hard-delete files left by crashed edit sessions (`--older-than=24` hours) |
| `resources:purge-drafts` | hourly | hard-delete abandoned create-mode drafts (`--older-than=1` hour) |
| `aity:purge-batches` | daily 04:00 | delete AiTy Review batches reviewed or finished more than `AITY_BATCH_RETENTION_DAYS` (30) days ago — the batch workspace only, never its resources (`--days=N`, `0` disables; `--dry-run`) |
| `aity:purge-stale` | manual | mark stale AITY file states failed and purge matching Redis jobs (`--hours=24 --queue=default --dry-run`) |

The scheduler needs `php artisan schedule:work` (dev) or a system cron
running `php artisan schedule:run` every minute (prod, see
[DEPLOYMENT.md](../DEPLOYMENT.md#scheduler-cron)). In dev, `start.sh` takes
care of it and prints a notice saying where the daemon runs. On the docker tier
that's the `tydal_scheduler` compose service (`tydal_NAME_scheduler` on a
shared-infrastructure installation), toggled with app/queue by
`configure.sh`. On the host tier it's a background `schedule:work` that stops
with Ctrl-C. Check what's scheduled with `php artisan schedule:list`.

### `aity:purge-batches`

Every Auto upload opens an AiTy Review batch, so the AiTy Review page grows by
one row per upload. This command deletes the old ones:

```bash
php artisan aity:purge-batches             # retention from AITY_BATCH_RETENTION_DAYS (default 30)
php artisan aity:purge-batches --days=7    # override the retention for this run
php artisan aity:purge-batches --dry-run   # list what would go, delete nothing
```

A batch is deleted when it was **reviewed** (opened with *Review* on the AiTy
Review page) or its **auto-approve job ended** (done or failed), and that
happened more than N days ago — counted from the review date, or from the
batch's last change when it was never opened. Batches whose job is still
waiting or running, or whose resources are still being analysed, are kept, and
so is any batch nobody has reviewed yet in manual mode.

AiTy Review batches are deleted automatically 30 days after they were reviewed
or finished (an administrator can change the period); only the batch goes, the
resources stay in the library and in every other workspace.

Deleting a batch goes through the same path as its Delete button
(`WorkspaceService::deleteWorkspace`): the membership rows are detached and the
members reindexed. `AITY_BATCH_RETENTION_DAYS=0` (or `--days=0`) turns the
cleanup off.

## Debug helpers

```
php artisan debug:collection {slug}      # collection info
php artisan debug:db {table?}            # table contents
php artisan debug:mappings {slug}        # scheme fields vs live ES mapping for a collection
php artisan schema:starter-options       # list is_system schemes as name|display_name|description
```

`schema:starter-options` is read-only — it lists nothing but what
`CollectionSchemaSeeder` already seeded. `tools/deploy/first_install.sh` reads
it to build its "which starter collection(s)" menu, so a new `is_system`
scheme becomes selectable there without editing the shell script. It does not
create anything itself — that's `db:seed --class=MinimalSeeder` (with
`TYDAL_INITIAL_COLLECTIONS=name[,name...]`), which also provisions each new
collection's ES index automatically (see [`search:setup-indices`](#searchsetup-indices)
above) — no separate index-build step needed. It's safe to re-run any time to
add another starter collection later without touching what's already there.

Starter collections are **optional** — `TYDAL_INITIAL_COLLECTIONS` unset/empty
creates none. `MinimalSeeder` always creates the usable baseline regardless
(superadmin, organization, default workspace); `CollectionSchemaSeeder` always
seeds the system collection schemes (schema metadata — no ES index is
physically built until a collection uses it). TYDAL is fully usable with just
that baseline and zero collections; `first_install.sh` defaults to none too
(prompt defaults to "0) None", `-f`/non-interactive skips collection creation
entirely) unless you pass `--collections=...`.

## Recipes

**First-time search setup**
```
php artisan search:setup-indices
php artisan search:reindex
php artisan queue:work --timeout=360     # keep running — ES indexing is async
```

**After editing a scheme's fields**
```
php artisan schema:validate
php artisan search:setup-indices             # additive change
# — or, if a field's es_type changed —
php artisan search:setup-indices --recreate
php artisan search:reindex
```

**Search results look wrong / out of date**
```
php artisan search:reconcile           # diagnose
php artisan search:reconcile --fix     # repair
```

**Enable embeddings on existing content**
```
php artisan search:embed               # with a queue worker running
```

**CI integrity gate**
```
php artisan schema:validate \
  && php artisan search:indexes --check \
  && php artisan resources:audit-roles \
  && php artisan vault:validate-policy
```
`schema:validate` checks each scheme in isolation; `search:indexes --check` is
the cross-scheme axis that only exists once an index is shared.
