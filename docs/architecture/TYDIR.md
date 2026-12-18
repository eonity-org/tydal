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

## Connecting an install

1. **Run TYDIR** beside TYDAL. Build its image (`docker build -t tydir .` in TYDIR's repository) and give it a database on this stack's MySQL:

   ```sh
   docker compose exec mysql mysql -uroot -psecret -e "CREATE DATABASE tydir CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER 'tydir'@'%' IDENTIFIED BY '<a password>'; GRANT ALL ON tydir.* TO 'tydir'@'%';"
   ```

   Write `tydir.env` from TYDIR's `backend/.env.example`. Set `DB_HOST=mysql`, the database and password above, `TYDIR_URL` (where people reach TYDIR), `TYDIR_TYDAL_ENTER_URL=https://<tydal>/enter` and `TYDIR_TYDAL_EVENTS_URL=http://app/api/v1/tydir/events`. Then:

   ```sh
   docker compose -f docker-compose.yml -f docker-compose.tydir.yml up -d
   docker compose -f docker-compose.yml -f docker-compose.tydir.yml exec tydir php artisan tydir:entry-key --show   # into tydir.env, then up -d again
   ```

2. **Move the people and organizations** TYDAL already has, keeping their ids and passwords:

   ```sh
   docker compose exec app php artisan tydir:export /tmp/tydal-people.json
   docker compose cp app:/tmp/tydal-people.json ./tydal-people.json
   docker compose -f docker-compose.yml -f docker-compose.tydir.yml cp ./tydal-people.json tydir:/tmp/tydal-people.json
   docker compose -f docker-compose.yml -f docker-compose.tydir.yml exec tydir php artisan tydal:import /tmp/tydal-people.json --dry-run
   docker compose -f docker-compose.yml -f docker-compose.tydir.yml exec tydir php artisan tydal:import /tmp/tydal-people.json
   ```

   The file holds password hashes: delete every copy afterwards. Each imported organization uses TYDAL in TYDIR. The import can run again; conflicts are listed, not merged.

3. **Point TYDAL at TYDIR** in `backend/.env`:

   | Setting | What |
   |---|---|
   | `TYDIR_URL` | TYDIR's public address (the tokens' issuer) |
   | `TYDIR_INTERNAL_URL` | Where this server reaches TYDIR, when not at the public address (`http://tydir` with the compose file above) |
   | `TYDAL_FRONTEND_URL` | TYDAL's screens, where an entry lands |

   | `TYDIR_SERVICE_CREDENTIAL` | TYDAL's credential for TYDIR's service API (`php artisan tydir:service-client tydal` in TYDIR), used to invite curators (`exhibitions:create --curator`) |

   And in the screens' environment, `VITE_TYDIR_URL` = TYDIR's public address: the sign-in page's **Sign in with your Eonity account**, and the links to TYDIR's Members, Platform Administration and **Your Eonity account**.
