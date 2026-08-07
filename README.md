# Smart Rental

Smart Rental is a web-based vehicle rental management platform designed to connect vehicle owners, renters, administrators, and support teams in one system. The project is built around a PHP/MySQL backend with role-based portals for customers, owners, and admins, and it includes booking workflows, payment handling, identity verification, fleet management, and support tools.

## Overview

The application provides a complete end-to-end rental experience:

- A public landing page for browsing the fleet and requesting rentals
- Customer accounts for searching vehicles, booking trips, paying for reservations, and leaving reviews
- Owner accounts for managing vehicles, documents, availability, pricing, messages, and payouts
- An admin console for operating the platform, reviewing bookings, handling insurance and support requests, and monitoring activity

The codebase suggests a platform intended for real-world rental operations rather than a simple demo storefront.

## Core features

### Customer experience
- Public home page and company information pages
- Vehicle browsing and detail pages
- Booking flow with date selection and reservation management
- Payment processing with MOMO and card-based options
- Booking confirmation and QR-based confirmation support
- Review and support submission
- Profile completion and email verification

### Owner portal
- Owner registration, login, and identity verification
- Vehicle submission and management
- Uploading ownership, inspection, and insurance documents
- Managing vehicle availability and booking settings
- Instant-book enablement for eligible vehicles
- Seasonal pricing and blocked-date configuration
- Messaging with customers and review visibility
- Payout and withdrawal workflow support

### Admin portal
- Dashboard and operational summaries
- Fleet and vehicle review tools
- Booking oversight and transaction monitoring
- Insurance policy and claim management
- User and owner review workflows
- Support ticket management and case notes
- Audit trail and admin task tracking
- Reporting and analytics pages
- GPS and live tracking views

### Platform infrastructure
- Secure session handling and CSRF protection
- Maintenance mode support
- Email delivery through SMTP using PHPMailer and Brevo
- Identity verification integration with Didit
- QR code generation for booking confirmation
- Database-backed schema with migrations and seed scripts

## Technology stack

The project is primarily a PHP application with a MySQL database and server-side rendering.

### Backend
- PHP
- MySQL / MariaDB
- PDO database access
- Composer for dependency management

### Key PHP libraries
- PHPMailer for email delivery
- chillerlan/php-qrcode for QR code generation

### Frontend
- PHP templates rendered server-side
- Tailwind CSS via CDN for styling
- HTML, CSS, and JavaScript for interactive UI elements

## Project structure

The repository is organized by role and function:

- root files: main entry points, database bootstrap, seed/reset scripts, and configuration
- customer/: customer-facing pages and flows
- owners/: owner portal pages and APIs
- admin/: administrator dashboard and management tools
- includes/: shared helpers, security, maintenance, notification, and rendering logic
- config/: environment and application configuration
- migrations/: schema updates and data migration scripts
- tests/: basic PHP-based test coverage for financial logic and uploads
- storage/: backups and generated content
- uploads/: uploaded files and documents

## Requirements

To run this project locally, you will need:

- PHP with PDO MySQL support
- Composer
- A MySQL/MariaDB server
- A local web server such as XAMPP, WAMP, or Laragon

The project appears to be intended for deployment in an XAMPP-style environment, with the application root placed under the web server document root.

## Setup instructions

### 1. Install dependencies

From the project root, run:

```bash
composer install
```

This installs the required PHP packages for email and QR code support.

### 2. Configure environment variables

Create a file named `.env` in the project root.

The application reads environment values used by the configuration layer in `config/app.php`. At minimum, the following variables are expected:

```env
DB_HOST=localhost
DB_PORT=3306
DB_NAME=sr_cars
DB_USER=root
DB_PASSWORD=

BREVO_HOST=smtp.example.com
BREVO_PORT=587
BREVO_USERNAME=your@email.com
BREVO_PASSWORD=your-password
BREVO_FROM_EMAIL=your@email.com
BREVO_FROM_NAME=Smart Rental - Owner Portal

DIDIT_PUBLIC_KEY=your-public-key
DIDIT_SECRET_KEY=your-secret-key
DIDIT_BASE_URL=https://verification.didit.me

MOMO_API_USER=your-momo-user
MOMO_API_KEY=your-momo-key
MOMO_SUBSCRIPTION_KEY=your-subscription-key
MOMO_TARGET_ENVIRONMENT=sandbox
```

If these values are missing, the application will fail to bootstrap because the config loader requires them.

### 3. Create the database

Import the schema from `sr.sql` into your MySQL server.

If you want to start from a clean state for development, the repo also includes `reset_db.php`, which drops existing tables and re-imports the schema from `sr.sql`.

### 4. Seed demo data

Run the seed script from the command line:

```bash
php seed.php
```

This creates starter accounts and sample vehicle data for testing.

### 5. Start the application

Serve the project through your local web server and open the app in a browser.

Typical local URL in an XAMPP-style setup:

```text
http://localhost/SR-cars-new/
```

The root entry point redirects to the customer landing page.

## Demo accounts

The seed script creates the following demo users:

- Admin: `admin@smartrental.com` / `Admin123!`
- Owner: `demo.owner@smartrental.com` / `Owner123!`
- Customer: `demo.customer@smartrental.com` / `Customer123!`

You can also run the seed script with the `--set-dev-passwords` option if you want to explicitly enforce those development credentials.

## Database and migration notes

The repository includes:

- `sr.sql` for the primary database schema
- `migrations/` for incremental database changes
- `reset_db.php` for rebuilding the database from scratch
- `seed.php` for loading initial demo accounts and vehicles

## Notes for developers

- The platform uses server-side PHP sessions and CSRF tokens for many forms.
- Maintenance mode can be enabled from system settings and will redirect visitors to the maintenance page.
- Email, identity verification, and payment integrations are environment-driven and should be configured before full use.
- The project includes dedicated folders for customer, owner, and admin flows, making it straightforward to extend each area independently.

## License

This repository does not include a separate license file. Please check with the project owner before reusing or redistributing the codebase.
