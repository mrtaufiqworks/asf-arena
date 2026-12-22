# ASF ARENA

Football tournament management system, installable as a PWA.

> **Demo version.** All people, organisations' records and accounts in this repository are fictional. Production keys, uploads and logs are not included. The interface is mainly in Bahasa Melayu.

## Overview

ASF ARENA runs an alumni football tournament end to end: captains register teams and players, admins verify eligibility and payments, marshals record matches on their phones, and the public follows live scores and standings. It is bilingual (Malay and English).

## Screenshots

**Public home page with fixtures and live standings**

![ASF ARENA home page](docs/screenshots/home.jpg)

| Match list | Captain portal |
|---|---|
| ![Match list with filters](docs/screenshots/matches.jpg) | ![Captain dashboard](docs/screenshots/captain-dashboard.jpg) |

## Features

- Captain portal: team and squad registration, payments, attendance, reports
- Marshal match console for line-ups, goals, cards and substitutions, with an offline queue
- Public pages: fixtures, live scores, standings, knockout bracket, top scorers, certificate verification
- Admin tools: group draw, automatic scheduling, discipline, PDF/Excel/CSV reports, audit log
- Security: TOTP multi-factor login, step-up authentication, strict CSP, rate limiting, AES-256-GCM encryption of personal data

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.1+, no framework |
| Database | MySQL 8 / MariaDB 10.6+ |
| Frontend | Server-rendered HTML, CSS, vanilla JavaScript, service worker |
| Private data | Google Sheets and Drive in production, encrypted local storage in the demo |

## Project structure

```
app/         controllers, services, security, integrations, export
database/    schema and migrations
docs/        architecture, API, ERD, manuals, threat model, test report
public/      web root
resources/   views and language files
routes/      routes and middleware
scripts/     CLI tools
tests/       unit, integration, security, end-to-end, performance
```

## Run locally (Windows + XAMPP)

The setup scripts use fixed local paths, so clone into this exact folder:

```bash
git clone <repository-url> C:\xampp\htdocs\zz_asfarena
```

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Run `zz_setup.bat` once. It creates the `zz_asfarena` database and generates 32 fictional teams with about 384 players.
3. Run `zz_start.bat` and open <http://127.0.0.1:8001>.
4. Log in with the details in `local-data/LOGIN-INFO.txt`, which the setup creates.

## Author

Muhammad Taufiq bin Rosdan
