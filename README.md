# Market MVP

Simple supermarket management starter built with PHP, MySQL, HTML, CSS, and JavaScript.

## Features

- Authentication with admin, cashier, and storekeeper roles
- Product and category management
- Inventory stock in and stock out logging
- Customer and staff management
- POS cart with barcode lookup, payment, and receipt printing
- Sales history and basic reports
- Online storefront with customer accounts, cart, checkout, and order history
- Admin online order queue linked to shared inventory

## Setup

1. Create or import the database from `database/schema.sql`.
   - If your database already existed before the storefront was added, also run `database/migrations/20260513_storefront.sql`.
2. Confirm database credentials in `includes/config.php`.
3. Serve the project through XAMPP at `http://localhost/market`.
4. Log in with:
   - `admin@market.test` / `admin123`
   - `cashier@market.test` / `cashier123`
   - `store@market.test` / `store123`
5. Customer shopping starts at `http://localhost/market/shop/`.

## Structure

- `admin/` admin-only pages
- `cashier/` cashier POS interface
- `inventory/` stock management
- `shop/` public customer storefront
- `api/` JSON endpoints for POS actions
- `includes/` shared PHP helpers
- `assets/` CSS and JavaScript
- `receipts/` printable receipt output
