# Rent Direct

A student rental marketplace for the Federal University of Technology, Akure (FUTA). Landlords list vacant homes, students find them, and the two deal directly with no agent between them. Every landlord and student is checked by an administrator before they can use the parts of the site that need trust.

## How it works

There are three roles, chosen when someone registers (administrators are made by command, never through the sign-up form).

| Role | What they do |
|---|---|
| **Student** | Browses homes, saves alerts, messages landlords, agrees deals, reviews landlords |
| **Landlord** | Submits identity documents, lists homes, answers students, agrees deals |
| **Administrator** | Reviews the documents that students and landlords submit |

### Verification

- A student registers with a matric number (like `CVE/21/1234`) and a photo or PDF of their student ID.
- A landlord registers, then submits their NIN (11 digits), a property document and proof of ownership on the Verification page.
- Documents are JPG, PNG or PDF, up to 5 MB. They are stored on the private disk and served only through a controller that checks who is asking.
- An administrator approves or rejects each submission at `/admin/verifications`, giving a reason when rejecting.
- Until approved, a landlord's homes are hidden from the public and a student cannot message anyone.

### Finding a home

- `/homes` lists vacant homes from verified landlords, 12 to a page, with filters for area, home type, maximum yearly rent and distance from campus, plus sorting by newest, lowest rent or closest.
- A Leaflet map shows the same filtered homes. The distance is a straight line from the campus point set in `config/rentdirect.php`.
- A home page shows photos, the landlord's verified badge and their reviews.

### Listing a home

Landlords manage homes at `/landlord/listings`. A listing has a title, description, type, area, address, yearly rent in naira, up to 8 photos (4 MB each) and a pin on the map. The pin must fall inside Akure, using the bounds in `config/rentdirect.php`. A listing is either `available` or `rented`.

### Talking and agreeing

1. A verified student messages the landlord from the home page. This starts a conversation, rate-limited to 20 messages a minute.
2. Either side can propose a deal: yearly rent, move-in date, length in months and written terms. Only one proposal can wait for a reply at a time.
3. The other side accepts or declines it, and the proposer can withdraw it.
4. Accepting a deal marks the home as rented, in a transaction that locks the listing so two students can never both win the same home. Any other open proposals on that home are declined and those students are told.
5. After a deal is agreed, the student can rate the landlord from 1 to 5. Ratings show on the landlord's homes and cards.

### Vacancy alerts

Students save up to 10 searches (area, type, maximum rent, maximum distance) at `/alerts`. When a landlord announces a vacancy, which can happen at most once a day per listing, a queued job notifies each verified student whose saved search matches.

## Tech stack

- PHP 8.5, Laravel 13
- Livewire 4 with single-file components, and Flux UI (free edition)
- Tailwind CSS 4, built with Vite (`vite-plus`)
- Leaflet for the map
- Laravel Fortify for login, email verification, two-factor authentication and passkeys
- SQLite for the database, sessions, cache and queue
- Pest for tests, Pint for formatting, Larastan for static analysis

## Project layout

| Path | Contents |
|---|---|
| `app/Actions` | Business actions: `SubmitVerification`, `ReviewVerification`, `ProposeDeal`, `AcceptDeal`, and Fortify's `CreateNewUser` |
| `app/Models` | `User`, `Verification`, `Listing`, `ListingPhoto`, `Conversation`, `Message`, `Deal`, `Review`, `SavedSearch` |
| `app/Enums` | Roles, statuses, listing types and areas |
| `app/Policies` | Who may view, create or change listings, conversations, deals and verifications |
| `app/Jobs`, `app/Notifications` | Vacancy alerts, deal updates and verification results |
| `resources/views/pages` | Livewire page components, one file per page |
| `config/rentdirect.php` | Campus location, map bounds, photo limit, saved-search limit |
| `assets/` | Source photos for demo homes, with licences in `assets/credits.json` |
| `database/seeders` | Demo accounts and 33 demo homes |
| `Dockerfile`, `fly.toml`, `fly-start.sh` | Deployment to Fly.io |

## Running it locally

You need PHP 8.5, Composer and Node 22 or newer.

```bash
composer setup              # installs dependencies, creates .env and the key, migrates, builds assets
php artisan storage:link    # makes uploaded photos reachable from the browser
php artisan db:seed         # optional: demo accounts and homes
composer run dev            # web server, queue listener, log viewer and Vite
```

Open <http://localhost:8000>.

### Demo accounts

Seeding creates these accounts locally. Every password is `password`.

| Email | Role |
|---|---|
| `admin@example.com` | Administrator |
| `landlord@example.com` | Landlord (verified, owns the 33 demo homes) |
| `student@example.com`, `student2@example.com`, `student3@example.com` | Students (verified) |

Running the seeder again only adds what is missing.

### Making an administrator

Register the account first, then:

```bash
php artisan app:make-admin someone@example.com
```

The command refuses an account that already owns listings.

### Email

Locally, `MAIL_MAILER=log` writes emails (verification links, password resets) to `storage/logs/laravel.log`. Set the `MAIL_*` values in `.env` to send real mail.

## Tests and code quality

```bash
php artisan test --compact       # the test suite
vendor/bin/pint                  # fix code style
composer test                    # style check, static analysis and tests, as CI runs it
```

CI runs `composer ci:check` on every push to `main` and every pull request (`.github/workflows/tests.yml`).

## Deploying to Fly.io

The app runs as one Machine in London with a 1 GB volume mounted at `/persist`. The volume holds the SQLite database and every uploaded file, including the private verification documents. Because SQLite and uploads live on one volume, the app cannot run on more than one Machine.

Inside the container, `fly-start.sh` migrates the database, caches configuration, starts a queue worker and serves the site with FrankenPHP on port 8080. The Machine stops when idle and starts on the next request.

First deploy, using [flyctl](https://fly.io/docs/flyctl/install/):

```bash
fly apps create rent-direct --org personal
fly volumes create rent_direct_data --app rent-direct --region lhr --size 1 --yes
fly secrets set "APP_KEY=$(php artisan key:generate --show)" --app rent-direct --stage
fly deploy --ha=false
```

Later deploys only need `fly deploy --ha=false`. If `rent-direct` is taken, pick another name and change `app` and `APP_URL` in `fly.toml`.

### Seeding production

The seeder works in production but behaves differently. Each new account gets a random password, printed once and never stored in the clear, so save it when it appears. Run it as the web server's user so uploaded files stay writable:

```bash
fly ssh console --app rent-direct -C "/usr/bin/setpriv --reuid=www-data --regid=www-data --init-groups /usr/local/bin/php /app/artisan db:seed --force"
```

If someone has already registered one of the demo email addresses, the seeder stops instead of using their account. The demo homes are labelled as demos in their descriptions, but they appear on the public site, so remove them before real students rely on it.

### Before real users arrive

- **Email is not delivered.** `fly.toml` sets `MAIL_MAILER=log`, so verification and password-reset emails go nowhere. Configure a real mail provider with `fly secrets set` before opening sign-ups.
- **Back up the volume.** Fly takes daily snapshots, but the database and the documents share one volume.
- **Running a command on the live app** is done with `fly ssh console --app rent-direct -C "..."`.
