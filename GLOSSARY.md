# Glossary

Canonical domain language for **Atelier Webstore**. Use these exact terms in GitHub Issues, ADRs, code identifiers, REST payloads, and tests.

## Terms

- **Piece** (`ws_product`): A curated editorial garment or accessory offered in the boutique catalog, carrying bilingual (`EN` / `RU`) titles, textile notes, and taxonomy classifications (*Category*, *Season*, *Material*).
- **Variant**: A concrete purchasable SKU of a *Piece* defined by *Colorway* and size, holding integer **kopeck** price, compare-at price, and available stock count.
- **Colorway Plate**: The synchronized set of three studio photographs (`front`, `detail`, `tailoring`) depicting a specific *Colorway* of a *Piece*.
- **Bag** (*Cart*): A shopper's active selection of *Variants* and quantities prior to checkout.
- **Saved Pieces** (*Wishlist*): A shopper's curated shortlist of *Pieces* saved across visits and convertible into the *Bag*.
- **Reservation**: A temporary atomic hold placed on *Variant* stock when checkout begins (`awaiting_payment`), automatically released if unpaid after the expiry window.
- **Order**: An immutable purchase record identified by a human-readable `order_number` and protected for guest lookup by an `access_token` (or anti-enumeration email verification).
- **Payment Link**: A Tochka Bank Acquiring v1.0 checkout session (`CARD` or `SBP`) generated with itemized 54-FZ receipt lines matching the *Order* kopeck total.
- **54-FZ Fiscal Receipt**: The statutory Russian electronic receipt recording itemized lines, VAT/taxation mode, kopeck-exact discounts, payment method, and Tochka `operationId` upon `paid` settlement.
- **Transactional Outbox**: The durable record of outbound customer notifications (order confirmation and *54-FZ Fiscal Receipt* emails) persisted independently of external MTA availability.
