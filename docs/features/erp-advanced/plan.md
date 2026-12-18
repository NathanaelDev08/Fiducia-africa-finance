# Implementation plan

## Summary

Add the remaining high-value ERP capabilities using the existing Laravel, Inertia and PostgreSQL architecture.

## Implementation steps

### Phase 1: Data foundations

- Add advanced ERP tables for quotations, credit refunds, notifications, forecasts, approval rules, signatures and offline batches.
- Add partial-conversion and delegation fields.

### Phase 2: Business services

- Implement partial quotations and credit refund calculations.
- Extend bank imports to OFX/QIF.
- Implement treasury forecasting and approval rule evaluation.
- Implement mobile/offline barcode and receipt synchronization.

### Phase 3: API and UI

- Expose advanced ERP endpoints and an enterprise operations page.
- Add CSV audit export and notification preferences.
- Add attachment policy metadata.

### Phase 4: Validation

- Add focused tests for partial credit/refunds, partial quotation conversion, approval thresholds, forecasting and idempotent offline sync.
- Run complete PHPUnit suite and frontend build.

## Tasks

- [ ] T201 [Cross-cutting] [Plan:1.1] Create advanced ERP migration.
- [ ] T202 [US1] [Plan:2.1] Implement partial quotation conversion and signatures.
- [ ] T203 [US2] [Plan:2.2] Implement partial credit and refund endpoints.
- [ ] T204 [US3] [Plan:2.3] Add OFX/QIF bank statement parsers.
- [ ] T205 [US4] [Plan:2.4] Add treasury forecast service.
- [ ] T206 [US5] [Plan:2.5] Complete recurring invoice notifications and tracking.
- [ ] T207 [US6] [Plan:3.1] Add notification preference channels.
- [ ] T208 [US7] [Plan:3.2] Extend attachment entity types and mandatory policies.
- [ ] T209 [US8] [Plan:3.3] Add audit CSV export.
- [ ] T210 [US9] [Plan:3.4] Add approval rules and delegations.
- [ ] T211 [US10] [Plan:3.5] Add mobile/offline synchronization endpoints.
- [ ] T212 [Cross-cutting] [Plan:4.1] Add tests and run verification.

## Requirement mapping

| REQ ID | Description | Plan Items |
|--------|-------------|------------|
| REQ-201 | Quotations/signatures/partial conversion | 2.1 |
| REQ-202 | Credit refunds | 2.2 |
| REQ-203 | OFX/QIF reconciliation | 2.3 |
| REQ-204 | Treasury forecasts | 2.4 |
| REQ-205 | Recurring invoices | 2.5 |
| REQ-206 | Notification channels | 3.1 |
| REQ-207 | Attachments | 3.2 |
| REQ-208 | Audit export | 3.3 |
| REQ-209 | Approval rules | 3.4 |
| REP-210 | Mobile/offline | 3.5 |
