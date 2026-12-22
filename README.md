<div align="center">

# 📊 Meta Ads Analytics Dashboard

### See which creatives earn their budget.

**Meta ads analytics in core PHP + MySQL** — import Ads Manager CSV exports
and explore campaigns, ad sets and ads with placement / age / gender / device
breakdowns, creative-fatigue flags, budget pacing and client-ready reports.
Self-hosted, and it can never change your ad spend.

[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](#-installation)
[![MySQL 8](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](#-installation)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Try%20it%20now-2ea44f)](https://shubhamgautambagde.github.io/meta-ads-analytics-dashboard/demo/)
[![Self-hosted](https://img.shields.io/badge/Self--hosted-Your%20server%2C%20your%20data-1f6feb)](#-installation)

</div>

---

## 🚀 Live Demo

### 👉 [**Try the Meta Ads Analytics interactive demo**](https://shubhamgautambagde.github.io/meta-ads-analytics-dashboard/demo/)

This is a **working interactive demo — try the tools in your browser**. Filter
by objective, search and sort sample campaigns, change the date range
(7/14/28 days), expand the campaign → ad set → ad hierarchy, switch the chart
metric, explore placement / age / gender / device breakdowns, save views in
your browser, and export CSV or JSON. Nothing is sent to a server.

> **Sample data only.** Every campaign, creative and rupee figure in the demo
> is fictional and labelled as such — it is not your ad account and cannot
> change spend. Real data needs the Meta Marketing API with a Meta app, App
> Review for read-only ads scopes and OAuth, or an Ads Manager CSV export
> imported into the full PHP/MySQL app, which is the working data path today.
> The demo is a static page; the full app needs your own PHP hosting and does
> not run on GitHub Pages. Source:
> [github.com/shubhamgautambagde/meta-ads-analytics-dashboard](https://github.com/shubhamgautambagde/meta-ads-analytics-dashboard)

> Independent tool, not affiliated with or endorsed by Meta, and uses no Meta
> logos. "Meta", "Facebook" and "Instagram" are trademarks of their owner.

---

## ✨ Features

Everything below is implemented in the code in this repository — no roadmap
items dressed up as features.

### 📥 CSV import (the working data path)
- Tolerant of Ads Manager exports: header aliases (Day / Reporting starts,
  Amount spent (INR), Link clicks, Results, Purchase conversion value,
  Placement, Age, Gender, Impression device…), commas, currency symbols,
  several date formats, fractional conversions
- File upload (≤5 MB, .csv) or paste; per-row error report
- **Re-import replaces the same slice — never double-counts.** Totals never
  sum total rows with their breakdown slices (non-overlapping aggregation)
- Manual daily entry (total rows or breakdown slices)

### 📊 Dashboard & pacing
- Spend / impressions / reach (est.) / clicks / CTR / CPC / CPM /
  conversions / CPA / conversion value / ROAS / frequency (est.)
- Daily spend + CTR inline-SVG charts; funnel (impressions → clicks →
  conversions)
- Budget pacing with month-end projection; period comparison vs the previous
  equal-length period
- Findings & recommendations rules; **creative-fatigue flags** (frequency ≥
  threshold, default 3, **and** CTR down ≥20% second half vs first)

### 🗂 Hierarchy, breakdowns & reports
- Campaign / ad set / ad hierarchy tables; creative performance comparison
- Placement / age / gender / device breakdowns with bar visuals
- Client reports (saved period summaries, print/PDF via browser) + CSV export
- Exact money math: spend/value stored as integer minor units, conversions as
  integer milli-units; uncomputable metrics show "—", never a fake zero
- Ad account records (currency, timezone, monthly budget, status)

### 👥 Roles, admin & security
- Register/login/logout; admin / manager / viewer roles (viewer read-only);
  per-account ownership checks (admin sees all)
- `password_hash`, session regeneration, HttpOnly + SameSite cookies, CSRF on
  every POST, login/register rate limits, output escaping
- Admin: user roles/active/password reset, audit log, app settings

---

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.3+ (no framework, no Composer), PDO prepared statements |
| Database | MySQL 8 in production (InnoDB/utf8mb4); labelled SQLite demo fallback |
| Frontend | Vanilla CSS/JS, inline SVG charts |
| Hosting | Any PHP shared hosting / cPanel; optional cron pacing summary |

---

## 💰 Pricing (sample)

Sample tiers shipped in the app for the owner to replace — **no payment gateway
is connected and nothing is charged online**.

| Plan | Price | Includes (sample) |
|---|---|---|
| Starter | ₹999/month | 1 ad account · CSV import · 90-day history |
| Agency | ₹2,999/month | 10 ad accounts · breakdowns · client reports |
| Scale | ₹7,999/month | Unlimited accounts · seats · priority support (sample) |

---

## 📦 Installation

### Quick demo (no MySQL needed)

```bash
php -S localhost:8228 -t public
# open http://localhost:8228
```

With no `config.php`, a bannered **SQLite demo** runs with seeded SAMPLE data
(fictional accounts, 28 days, placement/age/gender/device slices, one
fatiguing creative). Demo logins (change/remove in production):
`admin@demo.local / Admin@123`, `manager@demo.local / Manager@123`,
`viewer@demo.local / Viewer@123`.

### Production (cPanel / shared hosting)

1. Create a MySQL 8 database + least-privilege user; point the web root at
   `public/` (the root `.htaccess` rewrites into `public/` as a fallback,
   leaving `demo/` untouched).
2. Open `public/install.php` once (checks PHP/extensions, imports
   `database/schema.sql`, creates the first admin, writes `config.php` in the
   project root), then **delete `public/install.php`**. Or copy
   `config.example.php` → `config.php`, import the schema manually, and insert
   an admin with a `password_hash()`.
3. Serve over HTTPS. Back up the database + `config.php`; restore = re-import
   SQL and restore config. Cron (optional): `php scripts/cron.php` prints a
   pacing summary (email not connected).

Never commit a real `config.php` — it is covered by `.gitignore`.

### Tests

```bash
php tests/run_tests.php        # unit tests (temp SQLite)
php -l app/lib.php && php -l public/index.php
```

---

## 🧪 Demo vs Full App — Honest Limits

| Capability | Browser demo | Full app |
|---|---|---|
| Sample dashboard & breakdowns | ✅ Fictional, labelled | ✅ SQLite demo mode, labelled |
| CSV import of real exports | ❌ | ✅ The working data path |
| Meta Marketing API / OAuth sync | ❌ | ❌ Not connected — needs a Meta app, App Review for read-only ads scopes, OAuth + encrypted token storage; UI shows a disabled, labelled state |
| Changing ad spend | ❌ | ❌ Never — analytics only |
| Payments | ❌ Sample pricing | ❌ Not connected |
| Email alerts / password reset | ❌ | ❌ Findings in-app; resets admin-assisted |
| Multi-user, roles, client reports | ❌ Saved views in localStorage only | ✅ |

Attribution window and estimated metrics (reach/frequency) are whatever the
export contained; the tool displays them as imported and never re-attributes.
Privacy/Terms pages are placeholders for owner/legal review.

---

## 📁 Project Structure

```
public/index.php      Front controller + all pages/routes (?page=...)
public/install.php    Installer (delete after use)
public/assets/        CSS/JS (vanilla)
app/lib.php           DB, exact-money metrics, CSV parser, aggregation,
                      fatigue/pacing rules, SVG charts, demo seed
database/schema.sql   MySQL schema (InnoDB/utf8mb4, integer minor-unit money)
scripts/cron.php      Optional CLI cron (pacing summary)
config.example.php    Copy to config.php (never commit real credentials)
demo/index.html       Static interactive demo (GitHub Pages, sample data)
tests/run_tests.php   Test suite
storage/              Runtime/demo data (git-ignored)
```

Data model: `users`, `ad_accounts`, `campaigns`, `ad_sets`, `ads`,
`metric_snapshots` (unique per account/campaign/ad set/ad/date/breakdown
slice), `reports`, `audit_logs`, `rate_limits`, `settings`.

---

## 🔐 Security

- Passwords hashed with `password_hash`; session regeneration; HttpOnly +
  SameSite cookies
- CSRF on every POST; output escaping; per-account ownership/IDOR checks;
  viewer role is read-only
- Login/register rate limits; audit log for admin actions
- Secrets live only in `config.php` (project root, outside `public/`,
  git-ignored) — the repo ships placeholders only
- Demo logins and sample data are fictional and clearly labelled; remove or
  change them before production use

---

## 🗺 Roadmap

- [ ] Meta Marketing API read-only sync (Meta app + App Review + OAuth)
- [ ] Email delivery for findings and password reset
- [ ] Payment gateway for the sample pricing tiers
- [ ] Scheduled client-report exports (CSV/PDF)
- [ ] Creative thumbnail library from imported asset names

---

<div align="center">

Built by **Shubham Bagde** · Self-hosted PHP + MySQL · Your server, your data

</div>
