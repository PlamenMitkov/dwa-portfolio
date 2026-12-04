# DWA Supplier API

A portfolio slice of a distributed food-delivery coursework project, implemented in plain PHP. The executable service is the supplier/order node: it accepts REST-style JSON requests, stores complete orders atomically, and optionally dispatches grouped line items to restaurant partner APIs.

> **Scope:** This repository contains a working supplier node only. Restaurant and Texas Hold'em coursework nodes are not included, so a complete multi-node production demonstration is intentionally out of scope.

## Portfolio highlights

- `GET /orders` and `GET /orders/{search}` expose order history with line items.
- `POST /orders` validates quantities, persists the order and products in one transaction, and rolls back the full write on failure.
- Orders containing multiple restaurant codes receive the sample 10% combined-delivery discount.
- MySQL/MariaDB is supported through `mysqli`; SQLite is available for a zero-setup local demo.
- Environment-based configuration keeps database credentials out of source control.
- Partner notifications are grouped by restaurant and sent as best-effort HTTP POST requests after the local transaction commits.
- The same endpoint runs under Apache rewrite rules or PHP's built-in development server.

```mermaid
flowchart LR
    Client[Client or portfolio demo] -->|JSON REST request| API[Supplier API]
    API --> Orders[Order management]
    Orders --> MySQL[(MySQL / MariaDB)]
    Orders -. auto fallback .-> SQLite[(SQLite)]
    Orders -->|Grouped POST after commit| Partners[Restaurant partner nodes]
```

## Quick start without XAMPP

Requirements: PHP 8.1+ with `pdo_sqlite`. The `php` command must be available on `PATH`. No Apache, MySQL server, Composer installation, or XAMPP instance is required for this path.

From PowerShell in the repository root:

```powershell
$env:DWA_DB_DRIVER = "sqlite"
$env:DWA_SQLITE_PATH = "$env:TEMP\dwa-supplier-demo.sqlite"
$env:DWA_SYNC_PARTNERS = "false"
php -S 127.0.0.1:8080 myAPI.php
```

From another terminal:

```powershell
curl.exe -s http://127.0.0.1:8080/orders
curl.exe -s -X POST http://127.0.0.1:8080/orders `
  -H "Content-Type: application/json" `
  --data-binary "@examples\order.json"
```

`DWA_SYNC_PARTNERS=false` keeps the demo self-contained because the three sample partner URLs belong to separately deployed restaurant nodes.

## API

| Method | Path | Result |
|---|---|---|
| `GET` | `/orders` | All supplier orders with nested line items |
| `GET` | `/orders/{search}` | Search by supplier order ID, restaurant order ID, client, date, or product |
| `POST` | `/orders` | Store an order and return its supplier ID, discount flag, and partner-sync results |
| `OPTIONS` | any path | CORS preflight response |

Client validation failures and database write failures return HTTP 400. Unsupported routes return HTTP 404. Missing database configuration returns HTTP 503 with a non-sensitive message; details stay in the server log.

## Configuration

All database values are read from environment variables. The defaults are suitable for a local development machine, not a deployed credential policy.

| Variable | Default | Purpose |
|---|---:|---|
| `DWA_DB_DRIVER` | `auto` | `auto`, `mysql`, or `sqlite` |
| `DWA_SQLITE_PATH` | local `supplier.sqlite` | Location of the SQLite demo database |
| `DWA_DB_HOST` | `127.0.0.1` | MySQL/MariaDB host |
| `DWA_DB_NAME` | `supplier` | MySQL/MariaDB database |
| `DWA_DB_USER` | `root` | Database user |
| `DWA_DB_PASSWORD` | empty | Database password; set only in the runtime environment |
| `DWA_DELIVERY_API` | empty | Reserved downstream delivery-service URL |
| `DWA_SYNC_PARTNERS` | `true` | Disable to run the supplier without restaurant nodes |

`auto` attempts MySQL first and falls back to SQLite. Use `mysql` when a silent fallback would be undesirable. `supplier.sql` provides the optional MySQL/MariaDB schema with neutral demo records.

## Run the checks

The standalone test uses a temporary SQLite database, verifies the multi-restaurant discount and search behavior, forces a second-line insert failure, and confirms no partial order remains.

```powershell
php tests\supplier_smoke.php
php -l config.php
php -l myAPI.php
php -l modules\APIwrapper.php
php -l modules\management.php
php -l tests\supplier_smoke.php
```

## Repository layout

```text
.
|-- examples/order.json        # Safe, neutral POST payload
|-- modules/
|   |-- APIwrapper.php         # HTTP routing and JSON responses
|   `-- management.php         # Persistence and partner workflow
|-- tests/supplier_smoke.php  # Standalone SQLite/transaction checks
|-- config.php                 # Environment-only runtime configuration
|-- myAPI.php                  # REST entry point
|-- supplier.sql               # Optional MySQL/MariaDB schema
`-- .htaccess                  # Apache routing alternative
```

## Engineering limitations

This academic portfolio project deliberately remains compact:

- Partner delivery is best-effort rather than an outbox-backed workflow with retries.
- Authentication, authorization, idempotency keys, migrations, rate limits, and production observability are not implemented.
- Client-supplied prices are trusted for this coursework scenario; production use would calculate prices from a server-owned catalog.
- The SQLite file is runtime state and is excluded from version control.
- A full distributed demonstration requires the restaurant nodes that are outside this curated repository.
