# Quick User Manual

Sign in with your e-mail and password. On first sign-in you must set your own password. If you forget it, use **Forgot password?** on the sign-in page.

The left menu shows only what your role can use. Every action is recorded in the activity log.

You get an e-mail when something needs your decision or your request changes: submitted (to the PM), PM-approved (to the Overall Manager), fully approved (to the storekeeper and requester), rejected, and issued. Each e-mail has a button that opens the request.

On request and receipt forms, use **+ Add line** if you need more rows.


## Statistics cards
- The cards at the top of a list filter it: select *Overdue*, *Awaiting approval* and so on to see only those. The
  selected card is highlighted; select it again (×) to show everything again. The first card always shows everything.
- On a document page the cards open the matching tab (for example *Payments* on an invoice).

## Everyone: how materials leave the store
**Staff → Project Manager → Overall Manager → Storekeeper → you confirm receipt.**
Stock is only deducted when the storekeeper issues. Approval reserves nothing.

## Staff / site personnel
- **Expense claims → New claim**: when you pay for something on site, claim it with the receipt photo. Your PM approves it and the accountant pays you.
1. **New request**: choose your project (only projects you are assigned to appear), describe the purpose, and add items and quantities. Click **Submit for approval**, or **Save draft** to finish later.
2. Follow progress under **Requests**. The badge shows who it is waiting on.
3. If a request is **rejected**, read the reason, click **Revise & resubmit**, correct it and submit again. It becomes a new version and must be approved again.
4. When materials are issued, open the voucher and click **Confirm materials received**. Note any shortage in *Remarks*.

### Site reports (daily, weekly, monthly)
1. Open **Site reports → New report** (in the app: More → Site reports, or the button on Home). Choose the site, *Daily* and the day.
2. Each material on the site is listed with what should be there. Enter what was **used**. **Counted left** is calculated from it. If you counted a different quantity, type it over the calculated one and write why in the note.
3. Write the work done, successes, challenges and the plan. Add a **photo of the balance left or of the materials used**.
4. **Submit report** sends it to your project manager. If it comes back, read the comment, correct it and submit again.

The team shares one report per day, so a colleague can finish what you started. For a **weekly** or **monthly** report the text, materials, balance and photos are filled in from the daily reports: check, shorten, submit. With no signal the app keeps a new report with its photos and sends it later.
"Balance" is material issued to the site and not yet used or returned. Stock in a site store is on the Stock page.

## Project Manager
- **Site reports** to review are counted in the menu. *Accept* one, or *Return* it with a comment. **Send to Overall Manager** passes it on with your own summary; the PDF has the materials table and photos.
- **Budget, BOQ & milestones** (button on your project): enter the budget per cost code, the BOQ lines and milestones. The table shows, per cost code, the budget, actual cost, committed cost (open purchase orders and approved claims) and the variance. Amber means 90 % or more is used or committed; red means over budget.
- When staff raise a material request they can link each line to a BOQ line, so consumption is reported per BOQ line.
- **Expense claims** from your team wait for your approval. You cannot approve your own claim; it goes to the Overall Manager.
- **Approvals** lists requests on *your* projects that are waiting for you.
- Open a request. You may **reduce** quantities (never increase them), then **Approve** or **Reject**. Rejecting requires a reason.
- You cannot approve a request you raised yourself. The Owner/Admin reviews those.
- Project pages show budget, materials issued and cash expenses for projects you manage.

## Overall Manager
- **Approvals** lists requests that the PM has approved.
- Give the final decision. You may reduce quantities further (never above the PM's figure).
- You cannot decide on a request you approved at PM level.
- **Purchase requisitions / purchase orders** awaiting your decision are counted next to *Purchase requisitions* in the menu. You cannot approve your own requisition or a PO you raised.
- **Supplier invoices** with a *Match exception* need your review: approve with a reason only when the difference is agreed.
- **Stock counts** submitted by storekeepers wait for your approval. Check the reasons for each difference, then approve (posts the differences to stock) or reject with a comment.
- You can create and edit projects and assign staff, and view all reports and the activity log.

## Storekeeper
- **Purchase orders**: when goods arrive for an approved PO delivered to your store, open the PO and click **Receive goods (GRN)**. Enter what actually arrived; you cannot receive more than is still on order. The GRN updates stock at the PO price.
- You can raise **Purchase requisitions** when stock runs low.
- **Issues & vouchers → Ready to issue** lists fully approved requests.
- Click **Issue**. Each line is capped at the smaller of *outstanding approved quantity* and *on-hand stock*, and you can issue less (a partial issue). Enter the name of the person collecting, then confirm.
- **Print voucher** and get it signed. Any remainder stays outstanding until you issue it later.
- **Receipts → Purchase receipt** records deliveries from suppliers (quantity and unit cost).
- **Opening balances** is used once per item at go-live. For many items, click *Download the template*, fill in qty and unit_cost in Excel, save as CSV and upload it. If any row is wrong, nothing is imported and the errors are listed. **Adjustment** is for counted differences or damage, and needs a reason. Stock can never go below zero.
- Rows highlighted on *Stock & items* are at or below the minimum level, so reorder those.

### Several stores (central + site stores)
- You can only receive, issue, transfer, count or adjust in the stores you are assigned to (ask the admin). Every form has a **Store** selector; on-hand figures shown are for that store.
- **Transfers → New transfer**: pick the source store, the destination and the quantities, then dispatch. The stock leaves your store immediately and shows *In transit*.
- At the destination, a **different** storekeeper opens the transfer (the *Transfers* menu shows a count of transfers waiting for you), counts what arrived and confirms. If less arrived, type the reason; the difference is written off. The dispatcher can cancel a transfer only while it is still in transit.
- **Return to store**: open the issue voucher and click *Return to store* when unused material comes back. You cannot return more than is still out on the voucher. The project is credited at the voucher cost.
- **Stock counts → New count** creates a count sheet with the book quantities frozen. Enter what you physically count (0 if none), give a reason for every difference, save, and **Submit for approval**. Nothing changes in stock until the Owner/Admin or Overall Manager approves; then each difference is posted as an adjustment.

## Accountant: claims and cost codes
- Approved **Expense claims** are counted next to the menu item. Record the payment on the claim; this creates the project expense once.
- **Cost codes** are maintained by you or the Owner/Admin.

## Procurement Officer
- For project purchase orders, choose the **cost code** so the order shows as a commitment against that budget line.
- **Purchase requisitions** shows requests to buy. Once a requisition is *approved*, record each supplier's quotation on it (one per supplier) and **Select** the winner. If it is not the lowest, type why.
- Click **Raise purchase order**: supplier, prices and quantities come from the selected quote. Saving sends the PO for approval. You cannot approve your own PO; above the owner threshold only the Owner/Admin can.
- **Print PO** gives a branded order with signature blocks for the supplier.
- **Cancel** a PO only before anything is delivered. If a supplier will never deliver the balance, **Close** the PO instead.
- **Suppliers**: keep contacts, TIN and payment terms up to date.

## Accountant
- **Supplier invoices**: open the PO and click *Record supplier invoice*. Enter the invoice exactly as printed and attach the scan. If the price differs from the PO, or it bills more than has been received, it is flagged as a *Match exception*; ask the Overall Manager or Owner to review it. You can record payments only on matched or approved invoices, and never more than the balance.
- **Expenses → Record expense** is for cash paid directly for a project: labour, transport, hire, direct site purchases. Attach the receipt photo or PDF.
- **Do not** record materials bought into the store as an expense. They are a stock receipt, and become project cost when issued.
- Reports: *Cash expenses by project*, *Materials issued by project*, *Project budget vs cost*. Each can be printed or exported to CSV.

## Owner / Admin
- **Users**: add people, set role, deactivate leavers, or reset a password (the user must then change it).
- **Settings**: company details and logo shown on vouchers and PDFs, the purchase-order owner threshold, and expense categories.
- **Imports**: *Stock & items → Import items* (CSV of new catalogue items) and *project → Budget, BOQ & milestones → Import BOQ*. Download the template first; if any row is wrong nothing is imported.
- **Stores**: add site stores (linked to their project) and tick which storekeepers may operate each store.
- **Activity log**: who did what and when. *Clear old entries* removes everything older than 1, 3, 6, 12 or 24 months
  (download it to Excel first if you need a copy); the integrity check keeps working and the clearing is itself logged.
  Single entries cannot be picked out and deleted: that would break the integrity check.
- **Delete several at once**: tick rows (or the box in the heading for the whole page) on a list and press *Delete*
  in the bar that appears. Each record is checked on its own: what can be deleted is deleted, and the rest are listed
  with the reason. Only records nothing depends on can go: drafts and cancelled requests or requisitions, rejected or
  cancelled orders with nothing received or invoiced, unpaid supplier invoices (the order goes back to not invoiced),
  expenses not from a paid claim, equipment never checked out, unused projects, stores, suppliers, items and cost codes,
  and user accounts that never did anything. Anything with photos or already sent to the accounting package is kept.
  Issued vouchers, receipts, returns, transfers, adjustments, payments and the activity log are never deleted:
  correct them with a new document (a return, an adjustment) and deactivate people or items you no longer use.
- **Settings > Security**: which roles must use two-step sign-in, and whether a delivery-note photo is required on receipts.
- **Integrations**: SMS / WhatsApp alerts and the accounting package (QuickBooks, Sage or Tally). See `docs/DEPLOYMENT.md` §11.
  The accounting tab starts with a setup checklist and step-by-step instructions for the chosen package.
  The accounting tab shows every document sent, with the package's own error if one failed, and a *Retry* button.
- **System health**: whether backups, scheduled jobs and the server are working, and any unexpected errors.
  *Mark fixed* once dealt with (tick several to mark them fixed together); it comes back only if it happens again.
- The dashboard shows work waiting, low stock, and each project's budget against cost.
  *Budget vs cost* starts with a chart of how much of each project's budget is used or committed, and *Monthly
  spending* charts the last 12 months. Point at (or tab to) a bar for its figures; *Show figures* lists them all.

## Tools and equipment
- *Equipment* lists every tool and machine with its status (available, checked out, in maintenance, lost, retired).
- **Check out** to a person and project with a due date; **check in** with its condition (good, fair, poor, damaged). Overdue items are reminded
  every morning. Scan the label (or the app's *Scan*) to open an item straight away. Print labels from the list.

## Photo proof, barcodes and units
- Add the delivery-note photo when recording a receipt, and a handover photo on an issue voucher. Photos cannot be
  deleted; they are part of the record.
- Scan an item's barcode or label to find it, on the web (camera) or in the app.
- Items can have extra units (truck, bundle...). Enter the quantity in the unit on the delivery note; the system converts
  it to the stock unit and shows both.

## Using the app with no signal
- Issues, returns, receipts and transfers made with no signal are saved on the phone ("saved on this phone") and sent
  automatically when the signal is back. A strip at the top shows how many are waiting; tap it to see them or *Send now*.
- If the server refuses one (for example the stock was issued by someone else meanwhile), it shows the reason: send it
  again after fixing, or discard it and record it again. Do not sign out with documents waiting: they are sent only
  when the same person signs in again.
- Screens you opened before still show their last data, marked "No connection: showing saved data".

## Notifications
- Besides e-mail, push and in-app alerts, you can get **SMS** or **WhatsApp** messages if the Owner/Admin has set them
  up: add your phone number and tick them under *Notification settings*.
- The bell (🔔) at the top shows alerts for you: approvals waiting, goods to receive, claims to pay, rejections, reminders and budget alerts. Click one to open the document; it is then marked read. The same alerts are e-mailed if the company enabled e-mail.
- Anything waiting more than 2 days is reminded every weekday morning; after 5 days the Owner/Admin is told as well.

## Install the app on your phone (until it is in the Play Store / App Store)
The website can be installed like an app. It opens full screen with the company icon (the favicon from **Settings → Branding**, the same mark as the Android/iPhone app) and needs an internet connection.
- **Android (Chrome, Edge, Samsung Internet):** open the site and tap **Install** on the banner at the bottom, or browser menu **⋮ → Install app / Add to Home screen**.
- **iPhone / iPad (Safari):** open the site, tap **Share** (square with an arrow), then **Add to Home Screen → Add**. Push notifications on iPhone work only from the installed icon (iOS 16.4 or later).
- **Computer (Chrome / Edge):** click the install icon at the right of the address bar.
- Tap **Not now** to hide the banner for 14 days. After the admin uploads a new favicon, remove and re-add the icon to see it on the home screen.

## Auditor
- You can open every register, report and the activity log, and export them (Excel, PDF, CSV). You cannot change anything.
- **Activity log → Excel** exports the full trail with each row's hash. The system checks the trail every night; ask the Owner/Admin for the latest `cms:verify-audit` result.

## Reports (print, Excel, PDF or CSV)
The Reports page has a tab for each group: *Stock*, *Procurement & approvals*, *Project finance* and *Insights*. It
reopens on the tab you used last.
Most reports start with a chart of the biggest figures (point at or tab to a bar for its details); every figure is
also in the table. Select a name in the table to open that item, request, order, claim or supplier. On a phone the
rows show as cards; *Show as table* switches to the full table, and the choice is remembered.
On the phone, *Reports → Detailed reports* opens every report you may open on the website, with the same figures:
choose a project, store or period at the top, then read the headline figures, the chart and one card per row, with a
*Total* at the end. Tap a card to open that item, request, purchase order or claim. *View PDF* shows the same branded
PDF as the website (your logo and company details from Settings) inside the app: pinch to zoom, and use *Save* to keep
a copy (choose Downloads or Drive) or *Share* to send it. The menu also has *Share PDF*, *Open in Excel* and the full
report on the website.
- **Insights**: *Material wastage* (used against the BOQ, flagged when over), *Stock losses* (adjustments and count
  differences by item and store), *Supplier scorecard* (on-time and complete deliveries, price changes) and
  *Reorder suggestions* (from recent usage and lead time).
| Report | Shows |
|---|---|
| Stock summary | On hand, minimum level, average cost and value per item |
| Stock movement ledger | Every receipt, issue and adjustment with running balance |
| Pending approvals & issues | Who each request is waiting on and for how many days |
| Materials issued by project | Quantity and value consumed per project and item |
| Cash expenses by project | Totals by expense category |
| Project budget vs cost | Budget, materials issued, cash expenses, total, remaining |
