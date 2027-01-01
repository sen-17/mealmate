<div align="center">

# MealMate

Subscription-based daily catering management and ordering platform for students and workers.

![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=flat-square&logo=php&logoColor=white)
![MySQL/MariaDB](https://img.shields.io/badge/Database-MySQL%20%2F%20MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap&logoColor=white)

</div>

MealMate is a PHP MVC web application for customers and administrators. It brings together subscription catering tasks that are commonly handled manually over chat, including daily slot quota tracking, bank transfer proof verification, recurring delivery scheduling, and transaction reporting.

## Table of Contents

- [Features](#features)
- [Tech Stack](#tech-stack)
- [Prerequisites](#prerequisites)
- [Installation](#installation)
- [Demo Accounts](#demo-accounts)
- [Project Structure](#project-structure)
- [Database Schema](#database-schema)
- [Order Status Flow](#order-status-flow)
- [Business & Reporting Rules](#business--reporting-rules)
- [Limitations](#limitations)
- [Development Team](#development-team)

## Features

### Customer
- Browse home, about, and FAQ pages.
- View daily and weekly menu schedules (`Pagi`, `Siang`, `Malam`), menu details, average ratings, and the latest customer reviews per menu (up to 20).
- Browse subscription packages with nearest available slot quota summaries.
- Register, log in, log out, change password, and reset password via email (single-use token, expires in 15 minutes).
- Place subscription orders with package, delivery slot, start date, delivery address, and optional notes.
- View order history and order details, cancel `Belum Dibayar` orders, and upload (or re-upload if `Ditolak`) payment proof.
- Submit ratings (1 to 5) and comments for menus on `Selesai` orders.
- Manage account profile details.

### Admin
- Dashboard with period filters (`12w`, `4w`, `month`, `all`, or custom date range), weekly sales trend chart, best-selling package, latest reviews feed, and pending verification list.
- Manage menu catalog, daily menu schedules, and subscription packages.
- Verify (approve or reject with reason) customer payment proofs.
- View order details, mark `Aktif` orders as `Selesai`, and cancel `Aktif` orders. A confirmation dialog reminds the admin that refunds are handled manually outside the system, and `payments` records are preserved.
- View daily delivery lists filtered by date, slot, and search query.
- View customer records and delete customers with no protected orders.
- **Review Monitoring:** view, search, filter by rating, sort, and paginate customer reviews. This view is read-only, so admins cannot edit or delete reviews.
- Cross-entity admin search (`admin-search`).
- Transaction reports with period, status, package, search, and sort filters, plus CSV (`.csv`) and Excel (`.xlsx`) export.
- Configure admin account details, active bank account, and per-slot portion quotas (`Pagi`, `Siang`, `Malam`).

## Tech Stack

- **Backend:** PHP 8.4+ with procedural MVC. `app/config/database.php` uses `Pdo\Mysql::ATTR_INIT_COMMAND`.
- **Database:** MySQL / MariaDB (PDO prepared statements)
- **Frontend:** HTML5, CSS3, JavaScript, Bootstrap 5.3 & Bootstrap Icons (bundled locally in `public/assets/`)
- **Email:** Brevo Transactional Email API via PHP `curl` (used only for password reset)
- **Excel Export:** Native PHP `ZipArchive` (`zip` extension, no external libraries)

## Prerequisites

- PHP **8.4+** with extensions: `pdo_mysql`, `mbstring`, `fileinfo`, `curl` (for password reset emails), and `zip` (for `.xlsx` export).
- MySQL or MariaDB server running locally or remotely.
- A Brevo API key and verified sender email (optional, only required for password reset emails).

## Installation

1. **Clone the repository**
   ```bash
   git clone <repository-url>
   cd mealmate
   ```

2. **Configure database and email credentials**
   Copy the example configuration file (ignored by `.gitignore` once copied):
   ```bash
   cp app/config/credential.example.php app/config/credentials.php
   ```
   Update `app/config/credentials.php`:
   ```php
   <?php

   return [
       'host' => '127.0.0.1',
       'port' => '3306',
       'dbname' => 'mealmate',
       'user' => 'root',
       'pass' => '',
       'charset' => 'utf8mb4',
       'brevo_api_key' => '<your-brevo-api-key>',
       'mail_from_email' => '<verified-sender-email>',
       'mail_from_name' => 'MealMate Catering',
       'app_url' => 'http://localhost:8000',
   ];
   ```
   Leave `brevo_api_key` and `mail_from_email` empty if you do not need password reset emails locally.

3. **Set up the database**
   This CLI-only script creates the database, applies `database/schema.sql`, runs column/index migrations, and backfills order snapshots:
   ```bash
   # Create database and tables only
   php database/setup_database.php

   # Create database, tables, and load demo data (includes 14 days of menus from Monday of the current week)
   php database/setup_database.php --demo

   # Truncate all tables and re-seed demo data
   php database/setup_database.php --reset --demo
   ```

4. **Start the local development server**
   Point the document root to `public/`:
   ```bash
   PHP_CLI_SERVER_WORKERS=4 php -S localhost:8000 -t public
   ```
   Open `http://localhost:8000` in your browser.

## Demo Accounts

Created by `database/seed.sql` when running `setup_database.php --demo`. Demo passwords are listed in the comment header of `database/seed.sql`.

| Role | Email | Password |
| :--- | :--- | :--- |
| Admin | `admin@mealmate.id` | `<see database/seed.sql>` |
| Customer | `angga@mealmate.id` | `<see database/seed.sql>` |
| Customer | `budi@mealmate.id` | `<see database/seed.sql>` |
| Customer | `dewi@mealmate.id` | `<see database/seed.sql>` |

## Project Structure

```text
mealmate/
├── app/
│   ├── config/       # PDO connection and credential.example.php
│   ├── controllers/  # Request handlers per route
│   ├── helpers/      # auth (session/CSRF/role), flash, view, upload, mailer
│   ├── models/       # Database queries (PDO prepared statements)
│   └── views/        # Templates (customer, admin, auth, layouts)
├── database/
│   ├── schema.sql          # Database schema (9 tables)
│   ├── seed.sql            # Idempotent demo seed data
│   └── setup_database.php  # CLI setup and migration script
├── public/           # Web server document root
│   ├── assets/       # Local CSS, JS, images, Bootstrap Icons fonts, SVG
│   └── index.php     # Front controller, routing (?page=...), global CSRF check for POST
└── README.md
```

## Database Schema

MealMate uses 9 tables: `users`, `menus`, `packages`, `daily_menus`, `orders`, `payments`, `reviews`, `bank_accounts`, and `settings`.

```mermaid
erDiagram
    users ||--o{ orders : "places"
    packages ||--o{ orders : "chooses"
    orders ||--o| payments : "generates"
    orders ||--o{ reviews : "receives"
    menus ||--o{ reviews : "rates"
    menus ||--o{ daily_menus : "scheduled_in"

    users {
        int user_id PK
        string name
        string email UK
        string password
        string phone_number
        text address
        enum role
        string reset_token
        datetime reset_expires_at
    }
    packages {
        int package_id PK
        string package_name
        text description
        int price
        string image
        int duration_days
        enum applicable_days
    }
    orders {
        int order_id PK
        int user_id FK
        int package_id FK
        date start_date
        date end_date "derived"
        enum applicable_days
        enum slot
        text delivery_address
        text notes
        int total_price
        enum status
        datetime created_at
    }
    payments {
        int payment_id PK
        int order_id FK
        string payment_proof
        enum status
        text rejection_reason
    }
    reviews {
        int review_id PK
        int order_id FK
        int menu_id FK
        tinyint rating
        text comment
        datetime created_at
    }
    menus {
        int menu_id PK
        string menu_name
        text description
        string image
    }
    daily_menus {
        int daily_menu_id PK
        int menu_id FK
        date date
        enum slot
    }
    bank_accounts {
        int bank_id PK
        string bank_name
        string account_number
        string account_holder
        string branch
        tinyint is_active
    }
    settings {
        string setting_key PK
        string setting_value
    }
```

Key unique constraints: `users(email)`, `daily_menus(date, slot)`, and `reviews(order_id, menu_id)`.

## Order Status Flow

```mermaid
stateDiagram-v2
    [*] --> Belum_Dibayar : Customer checkout
    Belum_Dibayar : Belum Dibayar
    Menunggu_Verifikasi : Menunggu Verifikasi
    Aktif : Aktif
    Selesai : Selesai
    Dibatalkan : Dibatalkan
    Ditolak : Ditolak

    Belum_Dibayar --> Menunggu_Verifikasi : Upload payment proof
    Belum_Dibayar --> Dibatalkan : Customer cancels / payment deadline expires
    Menunggu_Verifikasi --> Aktif : Admin approves payment (Valid)
    Menunggu_Verifikasi --> Ditolak : Admin rejects payment (Tidak Valid)
    Ditolak --> Menunggu_Verifikasi : Re-upload proof (< start_date & quota available)
    Aktif --> Selesai : Admin marks completed / auto-completed after end_date
    Aktif --> Dibatalkan : Admin cancels order
```

## Business & Reporting Rules

- **Slot Capacity:** Default `50` portions per slot (`Pagi`, `Siang`, `Malam`), configurable by admin between `1` and `10000` in `settings`. Orders with status `Belum Dibayar`, `Menunggu Verifikasi`, and `Aktif` lock slot capacity.
- **Unpaid Order Limit:** Maximum **3** `Belum Dibayar` orders per customer (`MAX_UNPAID_ORDERS_PER_USER`).
- **Payment Deadline:** Earlier of **24 hours after `created_at`** or **`00:00:00` on `start_date` minus 1 second** (`calculateOrderPaymentDeadline()`). Expired `Belum Dibayar` orders are automatically set to `Dibatalkan` by `autoCancelExpiredUnpaidOrders()`.
- **Auto-Completion:** `Aktif` orders past their `end_date` are automatically set to `Selesai` by `autoCompleteExpiredOrders()`.
- **Reviews:** Allowed only for `Selesai` orders, with at most one review per `(order_id, menu_id)`.
- **Reporting Rules:** Revenue metrics across the dashboard, weekly trend chart, transaction report KPIs, and CSV/XLSX exports **only count orders with status `Aktif` or `Selesai`** (`status IN ('Aktif', 'Selesai')`). All other statuses, including `Belum Dibayar` and `Menunggu Verifikasi`, are excluded from revenue. Total order/transaction counts include all statuses so cancelled orders remain visible in history and success-rate calculations.

## Limitations

- Refunds for `Aktif` orders cancelled by an admin are handled manually outside the system.
- Cancellation reasons (by admin or customer) are not recorded in the database.
- There is no payment gateway integration. Payment verification is performed manually from uploaded transfer proofs.
- Menu detail modals display up to the 20 latest reviews per menu without pagination or rating filters.
- Admins can monitor (view/search/filter/sort) customer reviews but cannot edit or delete them.

## Development Team

Software Engineering Technology (TRPL), Politeknik Negeri Batam:

- Jasson
- Ayla Azura
- Ammar Atha Irfansyah
- Shinaya Karnain
- Cantika Wulandari
- Muhammad Raihan Husseini