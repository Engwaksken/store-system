# Changelog

## App: its own signing key (23 Dec 2026)
Release builds use the key in `mobile/android/key.properties` (not in Git). Phones with an older build must uninstall it
once: Android does not update an app across keys.

## App: starts from the Archways server (23 Dec 2026)
Rebuild the app. It now starts from `https://archwaysholdings.com/api/v1` instead of store.kemmytech.com, so it follows
the address set there in Settings > Mobile app. Everyone signs in again once.

## Clearer screens (23 Dec 2026)
No migration. Rebuild the app. Looks only.
- Material requests: a progress line from draft to issued, on the web and in the app; a rejection is marked in red.
- Lists on a phone (web): the filters fold behind a *Filters* button that says how many are on; none run off the screen.
- Stock & items: the CSV import panel moved below the list, so the items come sooner.
- Item boxes start with "Select item"; *Reports* in the menu opens directly; projects say "no end date".
- App: the hint under *Counted left* is no longer cut off.

## Books check: the alert says what is wrong (23 Dec 2026)
No migration.
- When the nightly `cms:reconcile` finds differences, the e-mail and System health name the failed checks and the records
  (store and item, voucher, purchase order, invoice, claim) instead of only "failed with exit code 1".

## Site reports: what is left is calculated (23 Dec 2026)
No migration. Rebuild the app.
- Daily report, web and app: *Counted left* fills in (on site - used) as soon as *Used* is entered. Type over it when
  you counted a different quantity; only a typed figure is recorded as a physical count.

## A fresher look on the web and in the app (22 Dec 2026)
No migration. Rebuild the app. Looks only: rules, permissions, figures and forms work as before, and everything follows
the colours in Settings > Appearance.
- Every page: figures on separate tiles, shaded table headings, clearer badges, buttons, menu and empty lists. With
  very large text on a phone the tiles go one to a row and the top and bottom bars no longer overlap.
- Sign-in page and dashboard greeting: the brand colour with a building-site drawing.
- Site reports: a progress line (draft, submitted, accepted, sent; a returned report is marked in red), the written
  parts side by side, and a bar per material for used, left and missing in the count. It moves while you type.
- Photos, also on receipts and issues: a gallery that opens full screen (arrows, swipe). Photo fields show small
  pictures of the chosen files, and one can be removed before sending.
- App: the same progress line, material bars and photo gallery (swipe and pinch to zoom), and pictures instead of
  file names on the site report form.
- Site report PDF: progress boxes, material bars and framed photos.

## Site reports: daily, weekly and monthly (22 Dec 2026)
**Migration needed** (`site_reports`, `site_report_lines`). Rebuild the app.
- The team assigned to a site writes one shared report per day, week (Monday to Sunday) or month: work done, successes,
  challenges, plan, workers, weather, photos and, on a daily report, the materials used.
- Balance per material = balance before + issued to the site - returned to store - used. The team may also count what is
  left; a count becomes the balance from that day on and the difference is shown. More used than was on site, or a
  count that differs, needs a note. A daily report with materials needs a photo of the balance or of the materials used.
- Weekly and monthly reports are added up from the submitted daily ones: text prefilled, materials, balance and photos.
- Submit -> the project manager accepts, or returns it with a comment -> sends it to the Overall Manager with an optional
  summary. The manager's own report needs no review; with no active manager the Overall Manager reviews.
- Web page and PDF (with the photos), app screens (also written with no signal, photos included), notifications, a count
  in the menu, "My work" and the app's home screen.
- Reports never change store stock, and show quantities only, no prices.

## Times in Kampala time; bigger logo on PDFs (21 Dec 2026)
No migration. Optional `.env`: `APP_DISPLAY_TIMEZONE` (default `Africa/Kampala`).
- Pages, PDFs and Excel / CSV exports showed times in UTC, 3 hours behind Kampala (a PDF made at 14:22 said 11:22).
  Times are still stored in UTC; `local_time()` shows them in the display timezone everywhere a time of day is
  printed: vouchers, requests, approvals, transfers, claims, counts, activity log, report footers and exports.
  The app was already right (it converts to the phone's time). The audit hash chain is unchanged.
- The company logo on PDFs is larger (60 px high, up to 220 px wide).

## Web: Reports page in tabs (21 Dec 2026)
No migration.
- /reports shows one tab per group (Stock, Procurement & approvals, Project finance, Insights) with the number of
  reports in each, instead of one long page. The last tab opened is remembered, and a link such as /reports#finance
  opens that tab. Groups the person cannot open have no tab.

## App: branded report PDFs open inside the app, with Save and Share (21 Dec 2026)
No server change. App: new package `pdfx` (rebuild the app).
- *View PDF* on a report shows the server's branded PDF (logo, company details, footer) in the app's own viewer:
  pinch to zoom, scroll the pages, page count at the bottom.
- *Save* opens Android's save dialog (Downloads, Drive...), so no storage permission is needed; *Share* sends it to
  WhatsApp, email and so on. Excel still opens in the phone's spreadsheet app.

## Every report on the phone, with filters and Share PDF (21 Dec 2026)
No migration. App: new package `share_plus` (rebuild the app).
- All 13 reports are now defined once in `App\Reports` (stock summary, movement ledger, pending approvals, open
  commitments, project cost, cost codes, BOQ, issued, expenses, wastage, stock losses, supplier scorecard, reorder).
  The web pages, their Excel / PDF / CSV and the app read the same definition, so the figures always agree. The web
  pages are unchanged.
- App: *Detailed reports* lists every report the person may open, each with its own filters (project, store, period),
  headline figures, chart and row cards. A card opens its item, request, purchase order or claim in the app.
  *Share PDF* sends the report to WhatsApp, email or Drive through the phone's share sheet.
- `GET /reports/{key}` adds `links` and the `stores` / `periods` filter choices; see docs/API.md.
- Relation types on stock movements, requests and items; 35 stale static-analysis baseline entries removed.

## Web reports: charts, links to records, cards on a phone (21 Dec 2026)
No migration.
- A chart above the table where it helps (`App\Reports\RankedChart`, one series, highest first, top 10 with the rest
  counted below): net material cost by project, cash expenses by category, budget used per cost code, most used BOQ
  lines, open commitments by project, most used against the BOQ (wastage), biggest losses (with stock value), and
  on-time delivery lowest first (supplier scorecard). Flags (over budget, poor...) are labelled badges. The stock
  summary, movement ledger, pending approvals and reorder suggestions have no chart: their stat cards already say it,
  and quantities of different items do not add up.
- The name in each row opens its record when the person may open it: items, requests, purchase orders, claims and
  suppliers. Links are screen only; Excel, PDF and CSV are unchanged.
- On a phone, report rows show as cards (the name as the card title); *Show as table* brings back the scrolling table
  and is remembered.

## Reports defined once for web and app; Project budget vs cost on the phone (21 Dec 2026)
No migration. Needs the new app build for the phone part.
- Reports can now be defined once (`App\Reports\Report`): rows, totals, headline figures, a chart for the app and a
  richer one for the web. The web page, its Excel / PDF / CSV (`App\Reports\ReportExport`) and the new API
  (`/api/v1/reports/catalog`, `/reports/{key}`, `/reports/{key}/export`) all run the same definition. Project budget vs
  cost is the first; the other twelve still use ReportController and move over next.
- Web: *Project budget vs cost* shows the *Budget used per project* chart above the table.
- App: *Reports → Detailed reports* lists the full reports the person may open. A report shows its figures, one chart,
  each row as a card (first 20, then *Show all*), the totals and the note; filter by project; open the PDF or Excel,
  or the full report on the web. The last version viewed stays available with no signal.

## Clear old activity log entries; mark several errors fixed (21 Dec 2026)
No migration.
- *Activity log → Clear old entries* (Owner/Admin): removes every entry older than 1, 3, 6, 12 or 24 months, oldest
  first. The hash of the last removed entry becomes the chain's starting point and is recorded in a chained
  `audit.pruned` entry, so `cms:verify-audit` keeps passing and still reports entries removed any other way.
- *System health → Unexpected errors*: tick several and *Mark fixed* together.

## Owner/Admin: delete several records at once (21 Dec 2026)
No migration.
- Tick-and-delete added to *Expenses*, *Supplier invoices* and *Equipment*, and a *Delete* button on *Purchase orders*
  and *Users* (alongside the lists that had it: requests, requisitions, claims, counts, projects, stores, suppliers,
  items, cost codes, feedback, notifications). Owner/Admin only (`delete-records`).
- Each ticked record is checked on its own and skipped with the reason when something still depends on it
  (`App\Services\RecordDeletion`). Deleting an unpaid invoice puts its quantities back as not invoiced on the order.
  A user is deleted only if they have no activity in the audit log, so the tamper-evident chain stays intact.
- Cancelled material requests with no approval history can now be deleted, like drafts.
- Posted stock documents, approvals, payments and the activity log stay append-only.
- Request status is typed as the `RequestStatus` enum for static analysis (29 stale PHPStan baseline entries removed).

## Clickable statistics cards (21 Dec 2026)
No migration.
- On list pages each card filters the list to what it counts (e.g. *Awaiting approval*, *Overdue*, *Without proof*); the
  card then shows as selected and selecting it again removes that filter (other filters stay). The first card shows
  everything. A card's filter stays on while other filters change.
- On detail pages the cards open the matching tab (*Lines*, *Payments*, *Returns*...) or the related list; on Settings,
  Notifications and Integrations they open the section concerned. Cards only link to pages the person may open.
- New filters behind the cards: request status groups (awaiting approval, ready to issue), open / overdue invoices,
  open purchase orders, resolved-or-closed feedback, expenses without proof, unacknowledged vouchers, active items,
  store status / type / "mine", suppliers with POs, users who get SMS / WhatsApp, approvals by stage, and a
  *Last 7 days* period on every list.

## Dashboard charts (21 Dec 2026)
No migration.
- **Budget used per project** (dashboard, *Budget vs cost*): one bar per project with actual and committed cost as a
  share of its own budget, a dashed budget line at 100%, highest first; *Near* / *Over budget* labels. The axis stops at
  150% so one overrun does not squash the rest. Projects with no budget stay in the table only.
- **Monthly spending** tab: the last 12 months, materials issued (less returns) and expenses stacked, with *Show
  figures* for the exact amounts. Includes finished projects, so past months do not change.
- Both are plain HTML/CSS (no chart library): they print, work on phones, and show figures on hover and keyboard focus.
  Seen by the same people as *Budget vs cost* (finance reports, per project).

## Accounting setup guide (21 Dec 2026)
No migration.
- *Integrations > Accounting* now shows a **setup checklist** (7 steps, ticked off from what is saved, with the next step
  highlighted) and a **How to set it up** guide for the chosen package: QuickBooks Online, Sage or Tally, including this
  site's exact redirect URI. A Tally connection counts as tested only after *Test connection* or *Load accounts*
  succeeds; changing the Tally address clears it.

## Improvements: two-step sign-in, equipment, photo proof, offline app, accounting and more (20 Dec 2026)
Run `php artisan migrate --force` (seven new migrations, `2026_12_20_000100` to `_000800`) and deploy the server
before releasing the new app. Every change below is written to the activity log.
- **Two-step sign-in**: authenticator-app codes (with recovery codes) on the web and in the app. The Owner/Admin chooses
  under *Settings > Security* which roles must use it.
- **Units of measure**: give an item extra units (truck = 10 tonnes, bundle = 50 pieces). Requests, receipts and purchase
  orders can be entered in any of them; stock is always kept in the base unit, and the entered unit is shown on the line.
- **Barcodes**: scan a product barcode or the SKU (web camera or the app) to find an item; print Code 128 / QR labels.
- **Tools and equipment**: register tools and machines, check them out to a person and project, check in with condition,
  send for repair, report lost / found, retire. Overdue returns are reminded daily (07:15). Labels and scanning, web and app.
- **Photo proof**: delivery-note photos on receipts and handover photos on issue vouchers. *Settings > Security* can make
  the delivery-note photo required.
- **Insights reports** (*Reports > Insights*): material wastage against the BOQ, stock losses, a supplier scorecard
  (on-time, short deliveries, price changes) and reorder suggestions.
- **SMS and WhatsApp alerts** (*Integrations*): Africa's Talking for SMS and the WhatsApp Cloud API. Each person opts in
  under their notification settings; every message is logged.
- **Accounting** (*Integrations > Accounting*): send matched supplier invoices, supplier payments and cash expenses to
  QuickBooks Online, Sage Accounting or TallyPrime, every 15 minutes or on demand, with a sync log and retry.
- **System health** (*Owner/Admin*): database, storage, cache, scheduler, backup age and disk space; unexpected errors
  are listed and e-mailed (at most hourly per error). `GET /health` for an uptime monitor.
- **Backups** now include every uploaded file (claim receipts, invoice scans, photos, logo), not only expense proofs.
- **Offline app**: issues, returns, receipts and transfers made with no signal are saved on the phone and sent when the
  signal is back, never twice. Screens opened before still show with no signal.
- **CI**: tests, static analysis (Larastan), code style and `composer audit` run on every push.
- Tests: 310 server, 140 app.

## Admins can change the mobile app's API address (13 Dec 2026)
- **Settings > Mobile app** has a new field, "App API address". Use it to move the app to a new server without
  releasing a new build. Leave it empty to keep apps on the address they already use.
- `GET /branding` now also sends `api_base_url` (null when not set). When the address changes, the app first checks
  that `<new address>/branding` answers. It then saves the address and uses it from the next time it is opened. A
  mistyped address is ignored, so apps keep working. Keep the old server running until everyone has moved.
- Changes are written to the activity log. No database changes. Deploy the server first; older apps ignore the field.
- Tests: 2 server (`BrandingSettingsTest`), 4 app (`api_url_test`).

## Mobile: purchasing, transfers and stock counts in "Waiting for you" (13 Dec 2026)
- Home in the app now also lists purchase requisitions and orders to approve, stock counts to approve, and transfers and
  purchase orders to receive, with the same counts as the web dashboard (`WorkQueue`, shared by both). Tapping a row opens
  the list already filtered.
- Approving stock counts and recording a delivery on a purchase order are done on the website: the app says so and opens
  the page in the browser.
- API: five new dashboard card keys, sent only when something is waiting, and `GET /purchase-orders?status=receivable`.
  Deploy the server before releasing the app. No database changes.

## New look for the mobile app (13 Dec 2026)
- **Home** starts with "Waiting for you": one row per kind of work (requests to approve or issue, claims to approve or
  pay), or "You are all caught up". Shortcuts moved to the top; all other figures share one card, with zeros in grey.
- **Lists**: status badges line up on the right, request cards show the project and requester without opening, and the
  main button (New request, New claim...) no longer covers the page numbers.
- New sign-in page, icon tiles on More and Store, friendlier empty lists, and the same badge colours as the web. Counters
  use the accent colour; red is kept for problems.
- The colours from Settings > Appearance stay readable when a pale one is chosen. Buttons keep the system primary colour.
- Large phone text: figures, filter chips and menu labels are no longer cut off.
- Fixed: the selected tab name on Issue materials and Purchasing was invisible (navy on navy).
- No API changes. Tests: 6 new (`dashboard_reports_profile_test`, `brand_colors_test`).

## New look for the web app (13 Dec 2026)
- **Phones**: tables are shown as stacked, labelled rows, so quantities, status and buttons are visible without scrolling
  sideways (reports stay tables, with the first column fixed). A bar at the bottom opens Home, Requests, Approvals (or
  Issues), Stock and the menu, within each person's permissions. Dialogs open from the bottom with their buttons in view.
- **Filters on phones**: search on its own line and the other filters, dates and CSV / PDF in one row that swipes
  sideways. Still no Apply, Reset or Filters button.
- **Dashboard** starts with "Waiting for you": one list of everything that needs your action. Zeros are grey;
  storekeepers open on "Ready to issue".
- Calmer pages: one statistics strip instead of separate cards, clearer headings, links back to the list on detail pages,
  an icon on empty lists, and a new sign-in, forgot-password and reset-password layout.
- Project status reads "Active", "On hold"... with the same colours as reports.
- Settings > Appearance: text and links stay readable when a pale colour is chosen, also in the preview.
- Fixed: "Select all" on Stock & items stopped working after the automatic refresh; template code was showing in the
  introduction of Catalog setup.
- Tests: `WebDesignTest` (7).

## Filters apply by themselves (13 Dec 2026)
- List pages and reports update as you type, select, tick or pick a date; the Apply and Reset buttons are gone (CSV / PDF
  stay). To clear a filter choose "All" or empty the search box. Only the results change, so typing is not interrupted,
  and the address bar keeps the filters for reload and sharing.
- Tests: `ListPagesTest` (+1).

## Multiple selection on list pages (20 Nov 2026)
- Tick rows (or "select all on this page") and act on them together, shown only to people allowed to act; every row is
  re-checked on the server and rows that cannot be changed are skipped with the reason:
  - **Projects** (Admin / Overall Manager), **suppliers** (Admin / Procurement), **cost codes** (Admin / Accountant),
    **stores** (Admin; never the main store): delete only records never used. Anything with requests, stock history,
    money, purchasing, plans or documents is kept; deactivate or close those instead.
  - **Purchase requisitions**: Delete added next to Approve / Reject / Cancel, for draft, rejected or cancelled
    requisitions without quotes or orders (requester or Admin).
  - **Stock counts**: delete drafts (the counter or Admin). **Feedback**: delete (Admin). **Notifications**: delete
    your own.
  - **Users**: Activate / Deactivate (Admin). Accounts are never deleted; you cannot deactivate yourself or the last
    active Owner/Admin; deactivating signs the mobile app out.
- Posted documents (issue vouchers, receipts, returns, transfers, supplier invoices, expenses, purchase orders) and the
  audit log stay undeletable by design; orders, requests and claims keep their existing bulk cancel / decide actions.
- Tests: `BulkSelectionTest` (9).

## Partial issues show the remaining balance (20 Nov 2026)
- When more is asked for than the store holds, the storekeeper's issue now goes ahead with what is in stock (web and
  mobile) instead of being refused; the rest stays outstanding on the request. Refused only when none of it is in stock
  ("Request restock only" is offered) or above the approved balance.
- The voucher (screen, print, PDF and mobile) shows Approved, Issued now and **Balance remaining** per item, with a
  "Partial issue" note; the confirmation message lists the remaining balance; the request page shows "Partly issued"
  with the balance to issue.
- API: voucher lines carry `approved_qty` and `balance_qty`.
- Tests: `PartialIssueBalanceTest` (4), Flutter `store_ops_test` (+1); two issuance tests updated to the new rule.

## Roles and permissions revised (20 Nov 2026)
- **Storekeepers see and issue only for their assigned projects**: projects ticked on their user record or on the
  project's team list, plus the project of any site store they run. Applies to the projects list, requests, the issue
  queue (web, mobile, dashboard counts), vouchers, "ready to issue" e-mails and reminders, and is re-checked when
  issuing. Vouchers issued from their stores stay visible.
  Migration `assign_storekeepers_to_projects` ticks existing storekeepers (with no assignments) on every project, so
  nothing changes on deploy; untick the projects they do not serve.
- **Project team list** now includes storekeepers, and saving a project no longer drops members the form does not show
  (e.g. an accountant ticked on their user record).
- **Catalog setup**: storekeepers and Procurement Officers add and edit items (and import items); categories, units and
  deleting items are for the Owner/Admin only (new `manage-items` gate; `manage-catalog` is Admin only).
- **Purchase requisitions**: storekeepers see requisitions delivering to their stores (including automatic restocks),
  and raise requisitions only for those stores.
- **Procurement Officers see every project**, so they can raise requisitions for any project.
- Tests: `RolePermissionsTest` (8); fixture storekeeper is now on the test project's team.

## Fingerprint / face sign-in on the web and mobile (20 Nov 2026)
- **Web: passkeys.** "Sign in with fingerprint or face" on the sign-in page (Windows Hello, Touch ID, Android and iPhone
  screen lock, or a security key). Added from the new **Sign-in & security** page (top bar, formerly "Password") after
  entering the current password; listed there with last use and a Remove button. WebAuthn with user verification
  required, ES256 / RS256, no attestation; verified in `App\Support\WebAuthn` (no new Composer packages).
  Configure `PASSKEY_RP_ID` / `PASSKEY_ORIGINS` when the site is not reached at `APP_URL`; passkeys need https.
- **Mobile: biometric sign-in.** The Edit profile switch (formerly unlock only) now also signs you back in after
  signing out: the phone keeps a device key in its keystore and releases it after the fingerprint / face / phone PIN.
  The app still locks when it opens and after 30 seconds in the background. Turned off when another person signs in on
  the phone or when the server rejects the key.
  API: `POST /auth/biometric-login`, `POST /me/biometric-key`, `POST /auth/biometric-key/revoke`;
  `POST /auth/change-password` takes `keep_biometric_key`.
- Phones with fingerprint sign-in are listed (and removable) on the web Sign-in & security page. Changing or resetting
  the password turns it off on every other phone.
- Migration: `passkeys`, `device_sign_in_keys`.
- Tests: `BiometricSignInTest` (7), Flutter `profile_security_test` (rewritten, 8).

## Feedback round 2: restock tracking, issue statistics, profile photo, biometric unlock (19 Nov 2026)
- **Requesters track restocking**: the request page (web and mobile) shows each restock requisition with a plain-language
  step (waiting for approval, approved, ordered, delivered). Stock-shortage wording is now shown only to the
  storekeeper, Overall Manager and Owner/Admin. Requesters are notified when a restock is raised and decided.
- **Issue statistics** on the web and mobile dashboards: issue vouchers this month, items issued this month, vouchers
  not acknowledged (scoped to what each user may see).
- **Profile photo** (mobile, Edit profile): take or choose a photo, or remove it; shown on More and Profile.
  Migration `users.avatar_path`, `POST/DELETE /me/avatar`.
- **Biometric unlock** (mobile, Edit profile): fingerprint / face / phone PIN when the app opens and after 30 seconds
  in the background; turned off on sign-out. Android uses FlutterFragmentActivity and AppCompat launch themes.
- Mobile: About screen removed.
- Restock steps are skipped (logged) on a server where the restock migration has not run, instead of failing.
- Tests: `RestockTrackingAndProfileTest` (3), Flutter `profile_security_test` (4).

## User feedback round: restocking, catalogue fixes, stock prices, store operations on mobile (18 Nov 2026)
- **Short issues go to restocking**: the storekeeper issues what is in stock; the balance stays outstanding and a restock
  purchase requisition (quantity = larger of the balance not in stock and the minimum stock level) is submitted to the
  Overall Manager / Owner automatically. "Request restock only" when nothing can be issued. Linked both ways (request
  page and requisition page). New `RestockService`, migration `purchase_requisitions.material_request_id`.
- **Stock prices only for Owner/Admin and Overall Manager** (`view-stock-value`): item cost, stock value, voucher,
  receipt, return and ledger unit costs are hidden from other roles (web, PDFs and API). Procurement and finance
  documents (POs, invoices, claims) are unchanged.
- **Catalog setup**: deleting a category or unit that items still use now asks which one to move the items to, instead
  of a disabled button.
- **Stock & items**: tick rows and delete in bulk (items with stock history or used on documents are skipped and listed);
  quantities refresh automatically every minute (paused while rows are ticked, a dialog is open or you are typing).
- **Forms in dialogs**: clicking outside no longer closes them (Cancel, X or Esc still do).
- **Stock movement ledger** 500 fixed: lighter query, null-safe rows, the latest 1,000 rows on screen (5,000 in
  Excel/CSV, 500 in PDF) with a note when cut.
- **New material request**: the item list is split into "Available in store" and "Out of stock".
- **Mobile API + Flutter**: Store menu with issuing (queue, issue form with shortfall/restock, vouchers, acknowledge),
  returns, stock receipts and adjustments, transfers (dispatch, receive, cancel) and purchasing (requisitions incl.
  restock, purchase orders, approve/reject). Item picker filters Available / Out of stock. Notifications open vouchers,
  transfers, requisitions and orders. Fake backend supports all of it.
- Tests: `RestockAndCatalogFeedbackTest` (11), `MobileStoreOpsApiTest` (6), Flutter `store_ops_test` (7).

## Installable web app (PWA) for Android and iPhone (18 Nov 2026)
- The web app can be installed on phones and computers until the store apps are published: web manifest with the
  company name and Appearance primary colour, home-screen icons built from the uploaded favicon like the Flutter
  launcher icon (regular, maskable and Apple touch icon), and iOS home-screen meta tags.
- `sw.js` is registered on every page, adds an offline screen (pages themselves are never cached) and uses the new icon
  for push notifications.
- Install banner: **Install** button on Android/desktop Chrome and Edge, Add to Home Screen steps on iPhone/iPad.

## Mobile reports, charts, profile editing and a refreshed look (18 Nov 2026)
- Mobile API: `GET /reports?days=` returns KPIs and chart series (stock status, value or items by category, requests by
  status and over time, most issued items, issued value by project, expense claims by status), each limited to what
  the user may see; `PUT /me` lets users update their own name, e-mail (with current password) and phone (docs/API.md).
- Flutter app, Home: header band with the headline cards, an **Out of stock** list (first five, "See all" opens Stock
  filtered) and an Overview with the stock-status and requests-by-status charts.
- New **Reports** screen (More, and Home quick actions) with a 7 days / 30 days / 90 days / 12 months switch, KPI tiles
  and donut, bar and column charts drawn without extra packages, using a colour-blind-checked palette.
- **Profile**: redesigned page and a new Edit profile screen.
- Items: list rows and the item page now show a stock-state icon, a stock-level bar against the minimum, badges
  (including Out of stock on the item page), fact tiles, and each store's share of the balance.
- Look: tinted page background, cards with soft shadows and borders, white navigation bar, and darker page versus card
  in dark mode, so content stands out.
- Tests: `MobileReportsAndProfileTest` (5), Flutter `reports_profile_test` (3) and
  `dashboard_reports_profile_test` (4).

## Users & feedback on mobile, feedback module (17 Nov 2026)
- **Feedback** (web and mobile): anyone, including read-only auditors, can report a problem, ask a question or suggest
  something, with an optional 1-5 rating. Admins see all feedback (sidebar count of new items), set the status
  (new / in review / resolved / closed) and reply; admins are alerted to new feedback and the sender to replies.
- Mobile API: `/users` (list, options, show, create, update) for admins and `/feedback` endpoints (docs/API.md);
  `/me` exposes `can.manage_users` and `can.manage_feedback`; `/me` and `/branding` include `app_subtitle`.
- User account rules moved into the `UserAccounts` service (app/Services/UserAccounts.php), shared by the web Users
  pages and the API.
- Flutter app: the title everywhere (window/task switcher, splash, sign-in, home, About) is the system name set in
  Settings, with the tagline; new Users screens (admin: search, add, edit role/projects/status, reset password) and
  Feedback screens (send with rating, follow replies; admins reply) under More.
- Tests: `FeedbackTest` (7), Flutter `users_feedback_test` (11).

## Phase 6 – UAT, go-live & handover (13 Nov 2026)
- `cms:reconcile` (scheduled daily): stock ledger = balances per store × item, voucher totals/movements, returns ≤ issued, transfers, PO received/invoiced counters, invoice payments, paid claims.
- `cms:go-live-check`: production configuration, readiness data (admins, overall manager, storekeepers per store, no demo accounts), reconciliation and audit chain.
- Parallel race proof re-run on MariaDB with the multi-store code (6/6), followed by a clean reconciliation and audit-chain check.
- Documents: architecture & ERD (`docs/ARCHITECTURE.md`), UAT traceability for the 14 required scenarios with manual scripts and sign-off sheet, training plan, go-live runbook with data migration, secure handover and warranty (`docs/HANDOVER.md`).
- Tests: `GoLiveTest` (4).

## Phase 5 – Reporting, alerts & security (13 Nov 2026)
- Exports: every report to Excel (.xlsx, built-in writer) and PDF (dompdf), plus print and CSV; PDF issue voucher, purchase order and GRN with company branding and signature blocks. Exports keep row-level scoping.
- Notifications: in-app bell for every hand-off (requests, transfers, counts, requisitions, POs, invoice exceptions, claims) with optional e-mail; daily reminders and escalation; budget variance alerts per project and cost code, once per level.
- New **Auditor** role: read-only access to every register, report and the audit log; all ~70 mutating routes refuse it (tested).
- Tamper-evident activity log (HMAC hash chain), `cms:verify-audit` scheduled daily, audit export to Excel/CSV.
- CSV imports with templates for catalogue items and BOQ lines (all-or-nothing validation).
- Security headers (CSP, frame/nosniff/referrer/permissions, HSTS), `no-store` on authenticated pages, per-user request throttle; decision endpoints authorize before validating.
- Owner dashboard: cross-module work queues, open POs, unpaid/overdue supplier invoices, stock value per store.
- Performance: approval lists use eager-loaded approvals; a test guards that dashboard/approval queries do not grow with pending items.
- Tests: `ReportingAndSecurityTest` (12), `AuditorAccessTest`. Full suite 106 tests on SQLite and MariaDB 10.4.

## Phase 4 – Project controls (13 Nov 2026)
- Cost codes (default set seeded), budgets per cost code, BOQ lines, milestones on a new *Budget, BOQ & milestones* page per project.
- Material request lines can be linked to a BOQ line of the same project; issues and returns roll up to BOQ lines and cost codes.
- Expense claims: submitted by project members, approved by the PM (or Overall Manager/Admin; never the claimant), paid by the accountant into exactly one expense.
- Commitments (approved POs not yet received + approved claims not yet paid) shown beside actuals; variance with warn (≥ 90 %) and over-budget flags on the dashboard, project page and reports.
- New reports: budget by cost code, consumption per BOQ line, open commitments; project budget report now includes committed cost.
- Tests: `ProjectControlsTest` (8). Full suite 93 tests on SQLite and MariaDB 10.4.

## Phase 3 – Procurement (13 Nov 2026)
- New role **Procurement Officer**; suppliers register.
- Purchase requisitions (store restock or project), approved by Owner/Admin or Overall Manager, never the requester.
- Supplier quotations per requisition, with a written reason when the chosen quote is not the lowest.
- Purchase orders: prices locked to the selected quote; approval never by the creator; above a configurable owner threshold only the Owner/Admin; optimistic locking; cancel before receipt, close on short delivery; printable PO.
- Goods received against the PO into its delivery store (no over-receipt, idempotent); stock valued at PO price.
- Supplier invoices with three-way match (PO price, received qty, invoiced qty); exceptions block payment until independently approved; duplicate supplier invoice numbers refused; private scan attachment.
- Supplier payments recorded (no bank transactions), with unpaid / partially paid / paid status.
- Tests: `ProcurementTest` (11). Full suite 85 tests on SQLite and MariaDB 10.4.

## Phase 2 – Multi-store stock control (13 Nov 2026)
- Stores: central store plus project site stores; storekeepers are assigned per store. All existing stock and history moved into store `MAIN` by the migration, and existing storekeepers are assigned to it.
- Receipts, opening balances (once per item per store), adjustments and issues now name a store. Site stores issue only to their own project.
- Transfers are two-step: dispatch (stock leaves the source, *in transit*) → receipt confirmed at the destination by a different person, with mandatory shortfall reasons. In-transit transfers can be cancelled.
- Returns to store against the issue voucher; the project is credited at the voucher cost, and project cost reports show net materials.
- Stock counts: frozen book quantities, variance reasons, approval by Owner/Admin or Overall Manager (never the counter) posts the adjustments.
- Duplicate-post protection (idempotency keys) on receipts, issues, transfers and returns.
- Reports: store filter on stock summary and movement ledger; issued-by-project report shows returns and net cost.
- Tests: `MultiStoreStockTest`, rewritten `StoreTransferRoutesTest`; full suite also passes on MariaDB 10.4.

## Phase 1 – MVP (12 Nov 2026)
See `docs/MVP_SCOPE.md` and `docs/BACKLOG.md` (B-01 … B-26).
