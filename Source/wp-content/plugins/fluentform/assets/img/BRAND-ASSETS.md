# Third-party brand marks

`resources/img/payment/` and `resources/img/card-brand/` contain payment-gateway
and card-brand logos. They identify which provider processed a payment; that is
nominative use, not endorsement.

## Provenance

| File | Source | Licence |
|---|---|---|
| `payment/{square,razorpay,paddle}.svg` | [Simple Icons](https://simpleicons.org) v16.28.0 | CC0-1.0 (the SVG data) |
| `card-brand/{discover,jcb}.svg` | Simple Icons v16.28.0 | CC0-1.0 (the SVG data) |
| everything else (`stripe.png`, `visa.jpg`, …) | predates this note | unrecorded |

Simple Icons releases the **path data** under CC0-1.0. The marks themselves stay
the trademarks of their owners, so:

- use them only to label the gateway or card that took a payment;
- do not restyle a mark into something that could read as a different brand;
- if an owner objects, drop the file and let the UI fall back to the text label,
  which it already does for any provider with no mark.

Each file is tinted with the brand's own hex from the Simple Icons dataset. The
one exception is **Paddle**: its brand yellow `#FDDD35` is illegible on the white
card, so the mark is set in the design system's ink `#0E121B`, matching how
Paddle sets its own wordmark on light backgrounds.

## Adding one

Drop the file here (Mix copies `resources/img` to `assets/img`), then register
it — no core change needed:

```php
add_filter('fluentform/payment_method_icons', function ($icons) {
    $icons['mygateway'] = fluentformMix('img/payment/mygateway.svg');
    return $icons;
});
// card brands: fluentform/card_brand_icons
```

A provider with no entry renders its name as text, which is a supported state,
not a broken one.
