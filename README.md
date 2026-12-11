# Slotbook — online booking for barbershops and salons

A self-hosted appointment booking system for small service businesses: customers pick a barber, a service and a free time slot; staff manage everything from an admin panel. Plain PHP + MySQL, no framework, so it runs on any shared hosting.

## Features

- **Customer side:** pick a barber, service and slot; booking code; view, cancel or add the booking to a calendar (`.ics`).
- **Slot engine:** free slots are calculated from working hours, service duration, breaks and days off (`inc/booking_core.php`, `api/slots.php`).
- **No double bookings:** a slot is reserved inside a database transaction with row locks.
- **Admin panel:** daily schedule, appointments, barbers, services, days off, reports, feedback and settings.
- **Roles:** `admin` sees everything; `barber` sees only their own schedule and clients.
- **White-label:** name, address, phone, Instagram, map link, brand colour, currency and booking rules are set in **Settings**, no code changes.
- **Installer:** `install.php` creates the database and tables and writes `config.php`, then locks itself.

## Security

- Passwords hashed with `password_hash`; CSRF tokens on every form.
- Honeypot field, per-session limits and a maximum number of active bookings per phone number.
- `inc/` and `uploads/` are protected with `.htaccess`.

## Tech stack

PHP 7.4+ (8.x recommended) · MySQL 5.7+ / MariaDB 10.3+ · vanilla JavaScript · CSS

## Getting started

1. Copy the folder to your web server (for example `htdocs/slotbook`).
2. Open `http://localhost/slotbook/`; you are redirected to the installer.
3. Enter the database details, the business name and an admin password, then press **Install**.
4. Sign in at `/admin/`.

### Demo account

| | |
|---|---|
| Username | `demo` |
| Password | `demo-password` |

The installer creates it when **"Create demo account"** is ticked (the default), and the sign-in page shows it with a one-click **"Sign in as demo"** button. It disappears from the sign-in page as soon as the demo account is deleted or its password changed. Untick the box for a real installation.

To reinstall, delete `config.php`.

## Project structure

| Path | Purpose |
|---|---|
| `index.php` | Customer booking page |
| `booking.php` | View, cancel or add a booking to a calendar |
| `book.php` | Accepts a booking |
| `api/slots.php` | Free days and slots (JSON) |
| `admin/` | Admin panel |
| `inc/` | Core functions (not web-accessible) |
| `schema.sql` | Database schema |

## License

[GNU AGPL-3.0](LICENSE). You may use and modify it, but if you run a modified version as a service, you must publish your changes under the same license.
