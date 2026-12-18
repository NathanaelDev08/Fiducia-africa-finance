# Advanced ERP specification

## Requirements

- REQ-201: Sales quotations support validity, approval, digital signature, full or partial conversion and traceable conversion history.
- REQ-202: Credit notes support partial amounts, bank or cash refunds, and overdue-refund alerts.
- REQ-203: Bank reconciliation supports CSV, OFX and QIF imports, with amount/date/reference match scores.
- REQ-204: Treasury forecasts provide 30, 60 and 90 day projections from receivables, payables, payroll and tax.
- REQ-205: Recurring invoices support monthly, quarterly and yearly generation, reminders and tracking.
- REQ-206: Notification center exposes actionable module alerts and configurable email/WhatsApp channels.
- REQ-207: Financial attachments cover invoice, purchase, payment, contract and delivery document types with mandatory upload policies.
- REQ-208: Audit history includes before/after properties and CSV export.
- REQ-209: Approval rules support amount, department and document type thresholds plus temporary delegation.
- REP-210: Commercial mobile mode supports rapid cash receipt, barcode lookup, signature capture and offline synchronization.

## Acceptance criteria

- Partial quotation conversion creates only the requested quantities and leaves the remaining quote open.
- Partial credit and refund operations cannot exceed the credit amount.
- OFX and QIF imports create company-scoped statement lines and ranked suggestions.
- Treasury forecasts expose three horizons and warning alerts.
- Recurring invoices use one idempotent generation key per source period.
- Notification preferences control email and WhatsApp delivery.
- Attachment uploads remain private and company-scoped.
- Audit export contains actor, subject, event and before/after properties.
- Approval rules evaluate by amount, department and entity type.
- Offline batches are accepted once and synchronized transactionally.
