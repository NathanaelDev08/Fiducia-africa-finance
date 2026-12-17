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

## Acceptance criteria

- Posting the same invoice twice returns an idempotent result and never doubles stock or journal lines.
- Stock-insufficient sales are rejected before accounting is posted.
- Cash transactions are sourced from exactly one customer or supplier payment.
- An approved document cannot be modified or posted outside its validation state.
- Cancelled invoices reverse or roll back their operational and accounting effects.
- PHPUnit integration tests cover sales, purchases, stock, cash and accounting references.
