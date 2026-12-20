# StartWork

A job marketplace that connects **Jobseekers** with **Employers**, managed by an internal **Admin** team. Built with Laravel as a migration of the StartWork website from Squarespace to a native web application.

## Features

**Public / Jobseeker**
- Landing page, job listings (`/loker`) with search and filters, company directory, articles/blog, FAQ, About
- Sign up and sign in with email or Google
- Full profile (education, experience, skills, certificates, photo) and CV upload
- Apply to internal job posts, save jobs, track application status

**Employer**
- Two-step registration (account, then company profile)
- Manage job posts (create, edit, deactivate) and applicants
- Subscription packages and trial, with purchase via payment proof upload

**Internal Admin**
- Dashboard, company, job post and applicant management
- Article CMS (block-based editor, WebP covers)
- Subscription package management and manual transaction verification

**Other**
- Phone numbers validated to the Indonesian format: `08xxxxxxxxxx` (12 digits) or `+628xxxxxxxxxx` (13 digits)
- Expired job posts are closed automatically by the scheduler (every minute)
- Landing page card animations with [Motion](https://motion.dev)
- Security headers (`SecurityHeaders`) and role-based access separation

## Tech Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.3+, Laravel 13 |
| Frontend | Blade, Tailwind CSS 3, Alpine.js, Motion, Vite 8 |
| Database | SQLite (dev/test), MySQL (production) |
| Auth | Laravel sessions, Google OAuth |
| Testing | PHPUnit (`php artisan test`) |

## Local Setup

Requirements: PHP 8.3+, Composer, Node.js 20+.

```bash
git clone https://github.com/Olovrelvino/startwork-web.git
cd startwork-web
composer setup          # install, .env, key, migrate, build assets
php artisan serve       # or: composer dev
```

Set these in `.env` for the related features:

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
MAIL_*                  # SMTP for email verification and password reset
```

## Running Tests

```bash
composer test
```

## Project Structure

```
app/Http/Controllers/{Admin,Employer,Auth}   Controllers per role
app/Http/Middleware                          EnsureAdmin, EnsureEmployer, SecurityHeaders
app/Rules/IndonesianPhone.php                Phone number validation rule
routes/{web,api,auth,console}.php            Pages, internal API, auth, scheduler
resources/{views,js,css}                     Blade views, per-area JS modules, Tailwind
database/migrations                          Database schema
docs/                                        PRD, architecture, database, design
tests/Feature                                Feature tests per area
```

## Deployment (VPS)

Requirements: PHP 8.3 with common extensions, MySQL, Nginx (document root pointing to `public/`), Node 20+.

```bash
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear && php artisan optimize
php artisan queue:restart
```

Required on the server: a cron entry `* * * * * php artisan schedule:run` and a queue worker `php artisan queue:work`. The `public/build` folder is not tracked by git, so always build assets on deploy.

## Documentation

See the [`docs/`](docs) folder: `PRD.md`, `Architecture.md`, `Database.md`, `Design.md` (written in Indonesian).
