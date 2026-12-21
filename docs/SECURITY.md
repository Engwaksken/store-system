# Security & Controls

This lists every control the application enforces and where it is tested. Run `php artisan test` to re-prove them.

## Access control
| Control | How | Evidence |
|---|---|---|
| Authentication | Session login, rate-limited; password reset by e-mail token; forced change after admin reset; no self-registration; deactivated users are logged out on their next request. | `AccessControlTest` |
| Biometric sign-in | Web: passkeys (WebAuthn): user verification required, origin and RP-id checked, one-time challenges in the session (5 min), signature counter checked; adding one needs the current password. Mobile: per-phone device key, stored hashed (SHA-256) on the server and in the phone keystore behind the device biometrics; rate-limited; revoked on password change / reset and when another person signs in on the phone; deactivated users are refused. | `BiometricSignInTest` |
| Authorization on every route | Gates/policies (`AppServiceProvider`, `app/Policies`) checked in every controller action, re-checked in the service layer for stock, approvals and money. | `AccessControlTest`, `AuditorAccessTest` (all ~70 mutating routes) |
| Row-level scoping | `visibleTo` scopes on projects, requests, expenses, claims, requisitions, POs, transfers; PM reports/exports limited to managed projects. | `test_project_visibility_is_role_scoped`, `test_exports_obey_row_level_permissions` |
| Store scoping | Storekeepers move stock only in assigned stores (`Store::assertOperable` inside every stock service). | `MultiStoreStockTest` |
| Read-only auditor | `auditor` role: every report, register and the audit log; no create/approve/post anywhere. | `AuditorAccessTest` |
| Admin is not a silent approver | Owner/Admin approves material requests only as the documented PM substitute (D2); cannot approve own PR/PO/claim/count; all admin actions are logged. | `ApprovalWorkflowTest`, `ProcurementTest`, `ProjectControlsTest` |

## Separation of duties (server-checked)
Requester ≠ PM approver ≠ Overall approver; storekeeper issues but never approves; transfer dispatcher ≠ receiver; stock counter ≠ count approver; PR requester ≠ approver; PO creator ≠ approver (owner threshold above a set value); invoice recorder ≠ exception approver; claimant ≠ claim approver. See `docs/ROLE_PERMISSION_MATRIX.md`.

## Integrity
| Control | How |
|---|---|
| No negative stock, no over-issue | Row locks (`lockForUpdate`) on request, lines, items and per-store balances in a fixed order; re-validation inside the transaction. Proven with 8 parallel processes on MariaDB (`docs/UAT_EVIDENCE.md`). |
| No double posting | One-time idempotency keys on receipts, GRNs, issues, transfers, returns and supplier payments; unique supplier invoice numbers per supplier; a claim can be paid once (unique `expenses.expense_claim_id`). |
| Stale approvals | Purchase orders carry `lock_version`; an approval from an out-of-date screen is refused. |
| Append-only ledger | `stock_movements`, vouchers, receipts, returns, adjustments, approvals and payments refuse update/delete at model level; corrections are new documents. |
| Tamper-evident audit log | Each `activity_logs` row stores `prev_hash` and `hash = HMAC-SHA256(prev_hash ‖ content, APP_KEY)`; writers serialize on `audit_chain_heads`. `php artisan cms:verify-audit` (scheduled daily 02:30) reports the first edited/deleted row. Keep `APP_KEY` secret and backed up separately: without it the chain cannot be verified, and with it an attacker with DB access could forge rows. The Owner/Admin can clear entries older than 1–24 months (*Activity log → Clear old entries*, `App\Services\AuditPrune`): only the oldest run goes, the last removed hash becomes the anchor (`app_settings.audit_anchor_hash`) and is recorded in a chained `audit.pruned` entry; the check starts from the anchor and fails if it does not match the newest `audit.pruned` entry. |
| Money and quantities | DECIMAL columns and bcmath only; no floating-point arithmetic in postings. |

## Web hardening
- `SecurityHeaders` middleware: CSP (same-origin only), `X-Frame-Options: SAMEORIGIN`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS; authenticated pages are `Cache-Control: no-store`.
- CSRF on every form (Laravel default). Per-user limit of 300 requests/minute; tighter limits on login, password reset and posting routes.
- Uploads (expense proofs, claim receipts, supplier invoice scans) go to the private disk and are served only after an authorization check; type and size are validated.
- CSV exports neutralise spreadsheet formula injection; XLSX exports write text as inline strings (never formulas).
- PDF rendering (dompdf) has remote resources and PHP disabled.

## Not built (by agreement)
- No bank integration and no public API (the mobile API needs a signed-in token).

## Two-step sign-in
- TOTP (RFC 6238) with an authenticator app, plus one-time recovery codes; secrets are encrypted with `APP_KEY`.
  *Settings > Security* chooses which roles must use it; they set it up at their next sign-in (web and app).

## Integrations
- SMS (Africa's Talking), WhatsApp Cloud API and accounting (QuickBooks Online, Sage, Tally) keys and OAuth tokens are
  stored encrypted and never shown again after saving. Only the Owner/Admin can see or change *Integrations*.
- QuickBooks and Sage sign-in uses OAuth 2.0 with a one-time `state` checked on return. Data flows one way, out of the
  store system; nothing is read back except the chart of accounts. Tally is reached on the office network only.
- Messages carry no amounts or personal data beyond the alert text; every send is logged (`message_logs`).

## Mobile offline data
- Documents recorded with no signal and the last data of screens already opened are kept in the app's private folder.
  Saved screens are wiped at sign-out; unsent documents stay for the same account and are sent once (idempotency key).

## Operations
- Daily encrypted-at-rest backups depend on the host; `cms:backup` produces the dump (see `docs/DEPLOYMENT.md` §5–6 for the restore drill).
- `GET /health` is public but shows only pass/fail per check; details are on *System health* (Owner/Admin).
- Unexpected errors are grouped on *System health* and e-mailed at most hourly per error (`CMS_ERROR_ALERT_EMAIL`).
- Never commit `.env`; rotate `APP_KEY` only with a plan (it invalidates sessions and the audit-chain verification of older rows).
