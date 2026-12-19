# TYDAL and TYDIR

TYDIR is the Eonity account directory: people, organizations and their roles, for TYDAL and TYKERF. TYDAL always uses it and has no accounts of its own: people sign in once, at TYDIR, and **Open TYDAL** brings them into the organization they chose, with their role there. People, organizations, roles, invitations and products are managed in TYDIR; TYDAL's screens link there.

TYDIR's own guides: `docs/products.md` (the entry token, the events, the service API) and `docs/admin-guide.md` (running it), in TYDIR's repository.

## How TYDAL uses it

| | What happens |
|---|---|
| **Entering** | TYDIR posts its entry token to `POST /enter`. TYDAL checks it (Ed25519 signature with the key from TYDIR's `/.well-known/jwks.json`, issuer `TYDIR_URL`, audience `tydal`, 60 seconds, used once), brings its copies of the person and the organization up to date, sets their role, and sends the browser to its screens at `/enter?code=…`. The screens trade that one-time code (60 seconds) for TYDAL's own session token (`POST /api/v1/auth/enter`) |
| **Copies** | TYDAL keeps its `users`, `organizations` and memberships, because collections, workspaces and vaults point at them, but under **TYDIR's ids**. A new organization gets its default workspace, as any other. TYDAL has no `client` role, so a TYDIR client reads here as a viewer. A TYDIR platform administrator is one here too |
| **Events** | TYDIR posts signed events to `POST /api/v1/tydir/events`. TYDAL checks the signature (`Tydir-Signature`, same keys, at most 5 minutes old) and handles each event once: roles, members leaving or paused (their sessions end), renames, organizations or the product paused or turned off (the organization closes; its data stays), people updated, signed out everywhere, deactivated or deleted |
| **Conflicts** | An email or an organization address that exists here under **another** id (an install that hasn't moved yet) is refused with an explanation, never merged |

TYDAL has no read-only mode yet, so a paused product closes the organization here. It doesn't keep paused memberships either: a paused member leaves, and their role comes back with their next entry once resumed.

## What TYDAL keeps, and what it doesn't

TYDAL keeps **copies of the data**, not of TYDIR's code: the least it needs, because its own records point at people and organizations (who owns a resource, which organization a collection belongs to, the role checked before an edit).

| Copy | Fields |
|---|---|
| A person | name, email, platform administrator or not |
| An organization | name, address |
| A membership | the person's role in that organization |

Every copy has TYDIR's id. TYDAL never decides any of it: it writes down what TYDIR tells it and reads it back.

The code that keeps the copies in step is in `backend/app/Support/Tydir`, and that's all of it:

| Code | What it does |
|---|---|
| `TydirVerifier`, `TydirKeys` | Checks the entry token and the events' signatures with TYDIR's public keys |
| `TydirDirectory` | Creates and updates the copies when someone enters or an event arrives. A new organization gets its default workspace, owned by the first person to arrive: TYDAL's own space for its content, not account management |
| `TydirApi` | Calls TYDIR's service API, with TYDAL's credential: inviting curators for FullFrame (`exhibitions:create --curator`) |

None of TYDIR's own logic is here: no sign-in, passwords, invitations, organization management, or rules on who may give whom which role. Those are TYDIR's alone.

The one account TYDAL still makes itself is the machine account `php artisan mcp:token` creates for AI tools (MCP). It's a service account, not a person, and TYDIR has no machine accounts.

## Installing TYDAL with TYDIR

The install scripts set TYDIR up with TYDAL, through `tools/deploy/tydir.sh`:

| Script | What it does for TYDIR |
|---|---|
| `install.sh`, `configure.sh` | `tydir.sh configure`: builds the TYDIR image when there is none (from a TYDIR checkout: `TYDIR_SRC`, default `../../TYDIR/tydir`; or `TYDIR_IMAGE`, default `tydir:latest`), writes `tydir.env` (its keys made once and kept; never committed) and points `backend/.env` and `frontend/.env` at it |
| `start.sh` | starts TYDIR's three containers with TYDAL's (`docker-compose.tydir.yml`) and makes its database on this stack's MySQL (`tydir.sh provision`) |
| `first_install.sh` | after seeding TYDAL's superadmin and organization, `tydir.sh seed` moves them into TYDIR with the same ids and password, and gives TYDAL its service credential. Sign in at TYDIR's address, then **Open TYDAL** |

TYDIR answers at `http://localhost:<TYDAL's port + 50>` (`TYDAL_TYDIR_PORT`), or at `TYDIR_PUBLIC_URL` (root `.env`) for an install people reach elsewhere. Root `.env` settings: `TYDIR_IMAGE`, `TYDIR_SRC`, `TYDIR_PUBLIC_URL`, `TYDAL_TYDIR_PORT`.

## Moving an install that already has people

`first_install.sh` starts from nothing. An install with people and organizations keeps them: after `install.sh` and `start.sh`, move them into TYDIR with their ids and passwords:

```sh
docker compose exec app php artisan tydir:export /tmp/tydal-people.json
docker compose cp app:/tmp/tydal-people.json ./tydal-people.json
docker compose -f docker-compose.yml -f docker-compose.tydir.yml cp ./tydal-people.json tydir:/tmp/tydal-people.json
docker compose -f docker-compose.yml -f docker-compose.tydir.yml exec tydir php artisan tydal:import /tmp/tydal-people.json --keep-reserved --dry-run
docker compose -f docker-compose.yml -f docker-compose.tydir.yml exec tydir php artisan tydal:import /tmp/tydal-people.json --keep-reserved
docker compose -f docker-compose.yml -f docker-compose.tydir.yml exec tydir php artisan tydir:service-client tydal   # into backend/.env as TYDIR_SERVICE_CREDENTIAL
```

The file holds password hashes: delete every copy afterwards. Each imported organization uses TYDAL in TYDIR. The import can run again; conflicts are listed, not merged. `--keep-reserved` keeps addresses TYDIR reserves for Eonity's own hosts (such as `tydal`); leave it out on the SaaS.

## Settings

TYDAL's `backend/.env` (`tydir.sh configure` writes the first three):

| Setting | What |
|---|---|
| `TYDIR_URL` | TYDIR's public address (the tokens' issuer) |
| `TYDIR_INTERNAL_URL` | Where this server reaches TYDIR, when not at the public address (its container, inside Docker) |
| `TYDAL_FRONTEND_URL` | TYDAL's screens, where an entry lands |
| `TYDIR_SERVICE_CREDENTIAL` | TYDAL's credential for TYDIR's service API (`php artisan tydir:service-client tydal` in TYDIR), used to invite curators (`exhibitions:create --curator`) |

And in the screens' environment, `VITE_TYDIR_URL` = TYDIR's public address: the sign-in page's **Sign in with your Eonity account**, and the links to TYDIR's Members, Platform Administration and **Your Eonity account**. When TYDAL's screens are on another address than its API (as in development), TYDIR's `TYDIR_FORM_TARGETS` lists them, so the browser may follow the entry there (`tydir.sh configure` sets it).
