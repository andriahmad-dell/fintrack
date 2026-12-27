# Financial rules and rounding

- Currency is Indonesian rupiah (IDR). Storage and arithmetic use whole-rupiah
  strings/DECIMAL(20,0), never floating-point arithmetic.
- Zakat percentage calculations round a discarded digit of 5 or greater away
  from zero to the nearest whole rupiah.
- Consumption records are analytic detail and never add a second cash movement.
  A record links to at most one expense transaction or paid bill settlement.
- Usage quantity and unit are optional and are validated together. Comparisons
  use identical validated units within the same category only; no conversion
  is performed and no cross-unit total is invented.
- Transfers, card payments, void transactions, plans, forecasts, and snapshots
  are excluded or distinguished according to the report basis.
- Linked bills, rentals, goals, and consumption must not count the underlying
  cash movement twice.
