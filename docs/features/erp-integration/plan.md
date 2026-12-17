# Implementation plan

## Summary

This batch implements the highest-risk shared ERP flows: transactional posting, idempotency, stock line references, approval states and audit history. It also closes cash sessions safely and exposes integration metadata for existing screens.

## Technical context

- Laravel/Eloquent and Inertia/React
- PostgreSQL production and SQLite test/preview databases
- Existing source documents: SalesInvoice, PurchaseInvoice, CustomerPayment, SupplierPayment, PayrollPayment and JournalEntry
- Existing operational targets: stock_movements and cash_transactions

## Implementation steps

### Step 1: Data foundations

Add stock_item_id and warehouse_id fields to invoice items, approval/status metadata to business documents, and an append-only document activity table.

### Step 2: Transaction-safe integration service

Wrap accounting, stock and cash side effects in database transactions. Lock the source document and validate accounting entry/source uniqueness before side effects.

### Step 3: Backward-compatible stock mapping

Prefer stock_item_id; fall back to exact code/name matching for legacy invoice lines.

### Step 4: Approval workflow

Define draft -> pending -> validated -> posted and cancelled transitions. Record actor and timestamp for every transition.

### Step 5: Cash session controls

Add closing_balance snapshots and reconciliation fields. Reject closure unless opening + transactions equals closing.

### Step 6: Validation

Add integration tests for duplicate posting, insufficient stock, cash idempotency, source links and permission guards.

## Task breakdown

- [ ] T001 [Cross-cutting] [Plan:1.1] Add ERP integration migrations for stock item references, document activities and cash reconciliation fields.
- [ ] T002 [Cross-cutting] [Plan:1.1] Add indexes and unique effective constraints for source references.
- [ ] T003 [P] [US1] [Plan:2.1] Update sales and purchase invoice item models with stockItem/warehouse relationships.
- [ ] T004 [P] [US1] [Plan:2.1] Update sales and purchase item validation to accept stock_item_id.
- [ ] T005 [US1] [Plan:2.1] Refactor SalesAccountingService and PurchasingAccountingService into DB transactions with idempotent source locking.
- [ ] T006 [US2] [Plan:3.1] Refactor ModuleIntegrationService to prefer stock_item_id and preserve exact-name fallback.
- [ ] T007 [US2] [Plan:3.1] Reverse stock movements and accounting references on cancellation/credit notes.
- [ ] T008 [US3] [Plan:4.1] Add document status transition and approval models/services.
- [ ] T009 [US3] [Plan:4.1] Add document activity routes and audit persistence.
- [ ] T010 [US4] [Plan:5.1] Add cash session close/reconciliation endpoints and UI.
- [ ] T011 [US1,US2,US3,US4] [Plan:6.1] Add integration tests covering happy paths, rollback, duplicate actions and insufficient stock.
- [ ] T012 [Plan:6.1] Run module tests and the frontend production build.

## Requirement mapping

| REQ ID | Description | Plan Items | Implementation Evidence |
|--------|-------------|------------|------------------------|
| REQ-001 | Stock line references | 1.1,3.1 | invoice item foreign keys and models |
| REQ-002 | Transactional posting | 2.1 | accounting and integration service transactions |
| REQ-003 | Idempotent validation | 2.1 | source locks and unique indexes |
| REQ-004 | Cash payment integration | 2.1,5.1 | ModuleIntegrationService and cash reconciliation |
| REQ-005 | Document workflows | 4.1 | status transition service |
| REQ-006 | Approvals | 4.1 | approval routes/controllers |
| REQ-007 | Audit history | 4.1 | document activity table |
| REQ-008 | Cash closure | 5.1 | reconciliation fields and close endpoint |
| REQ-009 | Shared company data | 2.1,3.1 | company-scoped models and services |
| REQ-010 | Backward compatibility | 3.1 | exact-name fallback |
