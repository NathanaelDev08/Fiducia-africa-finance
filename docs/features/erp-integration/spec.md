# ERP integration specification

## Requirements

- REQ-001: Sales and purchase invoices must be linked to an existing stock item line when one exists.
- REQ-002: Posting an invoice must atomically create its accounting entry and stock movements or roll back.
- REQ-003: Repeating the same validation action must not duplicate accounting entries or stock movements.
- REQ-004: Cash customer and supplier payments must create a corresponding cash register transaction exactly once.
- REQ-005: Documents must follow draft, pending validation, validated, and posted states.
- REQ-006: Users must be able to approve or reject purchases, payroll and payments according to module permissions.
- REQ-007: Created, submitted, approved, rejected, posted and cancelled actions must be recorded with actor and timestamp.
- REQ-008: Cash sessions must require closing approval and block closure when opening, transactions and closing balance do not reconcile.
- REQ-009: The system must expose stock, cash, sales and treasury data through the existing shared company context.
- REQ-010: The implementation must remain backward-compatible with existing invoice and stock workflows.
- REQ-011: Cancelling a posted invoice must create one balanced, linked reversal entry; it must never delete the original entry.
- REQ-012: A credit note must reference a posted, unpaid source invoice, reverse its accounting direction and restore or remove its original stock layers.
- REQ-013: FIFO valuation must consume dated cost layers in order and preserve warehouse and lot identity on every stock movement.
- REQ-014: Bank matching must use posted entries on the statement account and matching amounts; a statement can close only when all lines match and its balances reconcile.
- REQ-015: Closed cash sessions must reject additions, edits, imports and deletions; users must be able to switch display modes and manage classic-sidebar favorites.
- REQ-016: Feature tests must cover the purchase → stock → sale → accounting → cash flow, reversals, credit notes, and blocked reconciliations.

## Acceptance criteria

- Posting the same invoice twice returns an idempotent result and never doubles stock or journal lines.
- Stock-insufficient sales are rejected before accounting is posted.
- Cash transactions are sourced from exactly one customer or supplier payment.
- An approved document cannot be modified or posted outside its validation state.
- Cancelled invoices reverse or roll back their operational and accounting effects.
- PHPUnit integration tests cover sales, purchases, stock, cash and accounting references.
- Invoice cancellations and credit notes retain the source entry and produce equal, opposite debit/credit totals without duplicate reversals.
- FIFO sales consume the oldest available cost layer; a return restores quantity to the original lot and warehouse.
- Bank reconciliation rejects duplicate, wrong-account, wrong-direction or wrong-amount matches and blocks closing-balance differences.
- A closed cash session is immutable through manual entry, import and deletion endpoints.
- Classic/grid mode switching persists the preferred home view; classic-sidebar favorites share the launcher favorite list.
- End-to-end tests exercise purchase receipt, sale issue, balanced accounting entries and a cash payment.
