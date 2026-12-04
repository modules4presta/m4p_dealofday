# Deal of the Day for PrestaShop 8 & 9

**A home page promotions section led by one product with a countdown to the order cut-off – a reason to order today, not tomorrow.**

> **Meta description (155 chars):** PrestaShop deal of the day: one product with a countdown to the order cut-off, a meter of today's orders and the other promotions. Free, MIT.

---

## Why a deal of the day matters for your store

Business customers order on a rhythm: before the cut-off for tomorrow's delivery. A single product on
offer until that hour, with the time left and the quantity already ordered, gives a reason to add it to
today's order – and puts the other promotions right next to it.

- **One offer, one deadline** – the countdown runs to the hour orders are accepted for the next delivery
- **Proof that it moves** – a bar shows how much of the quantity on offer was ordered today
- **The rest of the promotions** – discounted products next to the deal, in the theme's own product card

## What the module does

The module adds a section to `displayHome` with its settings on the module configuration page. The deal
product is any product with a current discount (a specific price); the section shows the price and the discount from the catalogue, so nothing is
entered twice. The lowest price from the 30 days before the discount comes from a price history module
(e.g. m4p_pricehistory) through the `displayProductPriceBlock` hook.

### Key features

- **Countdown to the cut-off** – counted from the seconds rendered by the server, so a wrong clock on the visitor's device does not change it; after the cut-off the card shows tomorrow's deal with its start hour and no cart button, and switches back at that hour without a reload
- **Ordered today** – the quantity of the product in today's orders of the shop (cancelled and failed orders left out) against the quantity on offer
- **Theme's cart** – quantity and "Add" post the standard cart form, so the theme's cart modal and counters react as everywhere else; with a theme that has `components/qty-input.tpl` (Hummingbird-based themes) its quantity field is used
- **Theme's product card** – the other promotions use `catalog/_partials/miniatures/product.tpl` of the active theme
- **Prices for logged-in customers** – optional; visitors who are not logged in see a link to log in
- **Daily rotation** – a list of deal products, one per day in a loop; a product without a current discount is skipped for the next one
- **Other promotions to choose** – discounted products, a category or a hand-picked list
- **Safe fallback** – without any deal product on discount the card is not shown and the section lists the other promotions

### Discount ends, uninstalling

The module never changes prices: when the discount of the deal product ends, the card moves on to the next
product of the list, and without one the section shows only the other promotions. Uninstalling deletes the
module settings; discounts and products stay in the catalogue.

## Compatibility

| | |
|---|---|
| PrestaShop | 8.0 – 9.x |
| PHP | 7.4+ |
| Requirements | none; with M4P Core 1.29.0 or newer installed, the end date of an offer follows the date format of the shop language (optional) |
| Multistore | Settings are saved in the shop context of the back office; orders are counted per shop |
| Themes | Works with any theme – a template and a base layout ship in the module; style the `.m4p-deal__*` classes to match the theme |

The module performs no core overrides and adds no database tables; its settings are rows in
`configuration` named `M4P_DOD_*`.

## Installation

1. Upload and install the module from **Modules → Module Manager**.
2. Give the deal product a discount in **Catalog → Products → Pricing → Specific prices**.
3. Open **Configure**, choose the deal products by name or reference, the cut-off hour and the quantity on offer.
4. In **Design → Positions → displayHome** place the module where the section belongs.

## Configuration options

| Section | Fields |
|---|---|
| **Section** | Title, label and address of the link next to the title (empty label: no link; empty address: the promotions page), prices for logged-in customers only. |
| **Deal of the day** | Products in rotation (search by name or reference; the first is the deal today, the next one tomorrow, in a loop – the page shows today's and tomorrow's product; no product: no deal card), orders until (the countdown end, e.g. 14:00), next deal from (the hour the card opens again, e.g. 6:00), badges until and after the cut-off, quantity on offer today (0: no bar), unit of the quantity, features shown as the packaging and the price unit. |
| **Other promotions** | Number of products next to the deal (0: only the deal card), products shown: with a current discount, from a category (in the category's order) or chosen products. |

## Frequently asked questions

**Where do the price and the discount come from?**
From the product's specific price in the catalogue. The module does not change prices.

**What happens after the cut-off?**
The card turns into tomorrow's deal – the next product on the list – with the start hour, the price and the
product link, without the bar and the cart button. It opens again at the next-deal hour. The product itself keeps its discount on its own page; end
the specific price when the offer should stop.

**Which orders count towards the bar?**
Orders of the shop placed since midnight, without cancelled and failed ones.

---

**Keywords:** PrestaShop deal of the day, countdown timer, daily offer, flash sale, B2B order cut-off, PrestaShop promotions module

## License

MIT – see [LICENSE](LICENSE). Free to use commercially, fork and modify; keep the copyright notice.

## Contributing

Bug reports and pull requests are welcome – see [CONTRIBUTING.md](CONTRIBUTING.md). For security
issues, follow [SECURITY.md](SECURITY.md) instead of opening a public issue.

---

Built by [Nice Code](https://nice-code.com/pl/produkty/sklep-b2b-prestashop) – we build and maintain PrestaShop stores.

© Nice Code sp. z o.o. (Modules4Presta) – released under the MIT license.
