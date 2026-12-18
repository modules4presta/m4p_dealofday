# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[semantic versioning](https://semver.org/).

## [1.2.0] - 2026-12-15

### Changed

- New settings page: module header with state tiles (today's deal product, order cut-off, other promotions), Deal of
  the day, Other promotions and Heading and prices tabs, and a save bar that counts changed fields. The product
  lists show each product with its reference and buttons to move it up or down and remove it.
- "Orders until" left empty follows the order cut-off set for the shop in M4P Core (14:00 without it); an upgrade
  turns a cut-off equal to the shop's one into an empty field.

## [1.1.3] - 2026-12-07

### Changed

- An offer without more products in the section takes the whole row, with the photo beside the details.

## [1.1.2] - 2026-12-04

### Changed

- The end date of an offer follows the date format of the shop language when M4P Core 1.29.0 or newer is installed
  ("until 7 Dec" in English, "do 7.12" in Polish); without it the date is shown as day.month. M4P Core is optional.

## [1.1.1] - 2026-11-25

### Changed

- "Add" posts `add` with the form, so the product reaches the cart also when the page script has not run; the button
  carries `data-delay-replay` for themes that load their scripts after the first interaction.
- Under the deal price the lowest price from the 30 days before the discount comes from the `displayProductPriceBlock`
  hook (`after_price`, e.g. m4p_pricehistory), the same as on the product card; the card has no struck-out price.

## [1.1.0] - 2026-11-19

### Added
- A list of deal products chosen by name or reference: the first is the deal today, the next one tomorrow and
  so on in a loop; a product without a current discount is skipped for the next one. The configuration shows
  today's and tomorrow's product. After the cut-off the card shows tomorrow's product and is fetched again
  at the cut-off without a reload.
- Editable badges of the card (until and after the cut-off), the label and address of the link next to the
  title (empty label: no link; empty address: the promotions page).
- Source of the other promotions: products with a current discount, products from a category or chosen
  products, with their number.
- Features shown as the packaging and the price unit, chosen from the shop's features.
- Icons from the theme's sprite (`_partials/icon.tpl`) when the theme has one.

### Changed
- The deal products come from the product list; the upgrade puts a deal product set by ID at the top of it.
- Without the theme's quantity field the module's own field has the theme's shape: height `--control-h-sm`, line
  `--border`, radius `--r-sm` and 32 px buttons; the card corners use `--r-md`.
- The pool meter takes its height from the theme's `--bar-h` (6 px by default).
- The time left is plain text with a clock icon and the time in bold (the theme's `.m4p-countdown`), without a
  framed box; the end of the discount carries the theme's status label (`.m4p-label--warning`).

## [1.0.0] - 2026-11-19

### Added
- Home page promotions section on `displayHome`: a title, a link to all promotions, a deal-of-the-day card
  and the other discounted products rendered with the theme's product card.
- Deal card: open from the next-deal hour to the order cut-off, with a countdown, a bar of the quantity
  ordered today out of the quantity on offer, quantity and "Add" through the theme's cart form; outside
  those hours "Tomorrow's deal" (or the deal of the day before it starts) with the start hour, the price and
  the product link, without the bar and the cart button; in the bar's place the quantity on offer and the
  ordering hours ("Limit 60 kg | orders 6:00–14:00"). The card switches at both hours without a reload.
- Photo, reference, end date of the discount ("until d.m", when the discount has one), name with the
  discount, pack from the "Packaging" feature and price per unit with the old price.
- The other promotions carry the end date of their discount as `m4p_deal_ends` for the theme's product card.
- The card is shown only for an active, visible product with a current discount; otherwise the section
  lists the other promotions.
- Prices and the cart button for logged-in customers only (on by default); visitors see a link to log in.
- Times run from the seconds rendered by the server, so the visitor's clock does not matter.
- English and Polish catalogues.
