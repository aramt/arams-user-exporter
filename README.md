# Aram's User Exporter

A small WordPress plugin to export users, and WooCommerce orders, to a CSV file. You pick which ones and which fields. It works with or without WooCommerce. When WooCommerce is active, you also get billing and shipping addresses and order stats.

## Features

- **Pick the users**
  - Everyone.
  - Users matching filters: role(s), registration date range, name or email search, and "has placed at least one order" (WooCommerce).
  - Users you tick on the normal **Users** screen. Choose **Export to CSV** from *Bulk actions*.
- **Preview** shows how many users match, and the first 20, before you download.
- **Pick the fields**, in groups, with All / None links:
  - Account: ID, username, email, first and last name, display name, nickname, roles, registered date, website
  - Billing and Shipping address fields (WooCommerce)
  - Orders: order count, total spent, last order date (WooCommerce, works with HPOS)
  - Other user fields: custom profile fields found on your site. WordPress and plugin internals are left out, and so is anything that looks secret (passwords, tokens, keys, sessions, carts, screen settings).
- **Remembers** your last field choice.
- **Excel-friendly CSV**:
  - UTF-8 with a byte order mark, so accents show correctly.
  - Cells that could run as spreadsheet formulas are escaped (CSV injection). Numbers and phone numbers are left alone.
- **Handles large sites**: users are read in batches of 500 and streamed to the file.

## Orders export (WooCommerce)

**WooCommerce → Export orders** gives one CSV row per order.

- **Pick the orders** by date range, status (Processing and Completed, the paid orders, are ticked by default) and customer type (account roles, or Guest). **Preview** shows the count and the first 20.
- **Pick the fields**:
  - Order: number, order date, paid date, status, payment method, coupons
  - Customer: name, company, email, phone, customer type, user ID
  - Products: SKUs and product names with quantities, all in one cell (e.g. `ABC-60 × 2, ABC-300 × 1`), and the item count
  - Amounts: product subtotal, discount, shipping, tax on products, tax on shipping, sales tax, order total, refunded
  - Sales tax by rate: one column per tax rate the shop has charged (e.g. state and county), handy for tax reconciliation
  - Shipping and billing address. Orders with no shipping address show the billing address under Shipping, as WooCommerce does for tax.
- One row per order means the money columns add up correctly in a spreadsheet.
- "Customer type" is the account's roles at export time, not when the order was placed.
- Needs the `edit_shop_orders` capability (admins and shop managers); filter `aue_orders_capability` to change it.

## Install

1. Download `arams-user-exporter.zip` from the [latest release](https://github.com/aramt/arams-user-exporter/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip, and activate it.
3. Go to **Users → Export to CSV**.

Requires WordPress 6.0+ and PHP 7.4+.

## Updates

The plugin updates itself from this repo's GitHub releases. When a newer release is published, **Plugins** shows the usual "update available" notice and you can update with one click. It checks every 6 hours, and **Dashboard → Updates → Check again** checks straight away.

To publish an update:

1. Bump the version in the plugin header and `AUE_VERSION` in `arams-user-exporter.php`, then push.
2. Build the zip: `git archive --format=zip --prefix=arams-user-exporter/ -o arams-user-exporter.zip HEAD`
3. Create a GitHub release tagged `vX.Y.Z` and attach `arams-user-exporter.zip`. The release notes become the changelog in WordPress's "View details" popup.

## Who can export

Anyone with the `list_users` capability (administrators, and WooCommerce shop managers). To change that:

```php
add_filter('aue_capability', fn() => 'manage_options');
```

## Filters for developers

| Filter | What it changes |
| --- | --- |
| `aue_capability` | Capability needed to export (default `list_users`) |
| `aue_field_groups` | The field groups and fields offered |
| `aue_other_meta_keys` | Which extra user meta keys appear under "Other user fields" |
| `aue_field_value` | A single cell's value: `($value, WP_User $user, $field)` |
| `aue_user_query_args` | The `WP_User_Query` arguments: `($args, $request)` |
| `aue_filename` | The download's file name |
| `aue_orders_capability` | Capability needed to export orders (default `edit_shop_orders`) |
| `aue_order_field_groups` | The order field groups and fields offered |
| `aue_order_field_value` | A single order cell: `($value, WC_Order $order, $field)` |
| `aue_order_query_args` | The `wc_get_orders()` arguments: `($args, $request)` |
| `aue_orders_filename` | The orders download's file name |

## Privacy

The CSV contains personal data. Store it somewhere safe, share it only with people who need it, and delete it when you're done.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
