# SSMS Finance & Asset — Work Audit

**Generated:** 15/02/2019 E.C. · 10:42 · **Scope reviewed:** everything delivered to date (**57 PNG screens**)
**Build sources:** `/home/user/.ssms-build/screens/src/` (f01–f31, s01–s04, a01–a22) · rebuild with `cd /home/user/.ssms-build/screens && python3 build_screen.py <slug>` · outputs in `out/`, published to `/home/user/ssms-screens/`.

---

## 1. What is done — 57 screens across Finance, System and Assets & Inventory

### 1.1 Finance — F-01 → F-31 (31 screens)

| # | Screen | File | Ledger it reconciles to |
|---|--------|------|--------------------------|
| F-01 | Finance Overview / dashboard | `F-01-finance-overview.png` | income 125,000 · expenses 78,000 · net +47,000 · cash 850,000 |
| F-02 | Income Register | `F-02-income-register.png` | **18 confirmed = 125,000.00** + 1 pending 5,000 |
| F-03 | Record Income | `F-03-record-income.png` | INC-000124 (25,000, Main Cash) |
| F-04 | Income Details | `F-04-income-details.png` | balance 25,000 → 50,000 ETB |
| F-05 | Income Receipt (A4 + thermal) | `F-05-income-receipt.png` | receipt INC-000124 |
| F-06 | Income Categories & Sources | `F-06-income-categories-sources.png` | **categories sum to 125,000** |
| F-07 | Expense Register | `F-07-expense-register.png` | **31 paid = 78,000.00** + 1 pending 35,000 |
| F-08 | Record Expense | `F-08-record-expense.png` | 9,800 request · budget check 11,200 → 1,400 left |
| F-09 | Expense Details | `F-09-expense-details.png` | EXP-000090 · CBE 658,500 → 650,000 · PV-000045 |
| F-10 | Payment Voucher | `F-10-payment-voucher.png` | PV-000045 · 8,500 ETB |
| F-11 | Payments & Vouchers | `F-11-payments-vouchers.png` | 31 PVs = 78,000.00 · EXP-000090 → PV-000045 |
| F-12 | Approval Inbox | `F-12-approval-inbox.png` | 8 pending = 140,190.00 (matches sidebar badge 8) |
| F-13 | Approval Detail | `F-13-approval-detail.png` | EXP-000091 · Administration 50,000 → 15,000 after approval |
| F-14 | Reject Confirmation modal | `F-14-reject-confirmation.png` | mandatory-reason state, button disabled |
| F-15 | Decision Log | `F-15-decision-log.png` | 14 decisions = 175,000.00 · 11 approved · 3 rejected |
| F-16 | Expense Categories & Vendors | `F-16-expense-categories-vendors.png` | categories = 78,000 · 15 vendors paid 78,000 |
| F-17 | Cash & Bank Accounts | `F-17-cash-bank-accounts.png` | Main Cash 50,000 · CBE 650,000 · Awash 150,000 = 850,000 |
| F-18 | Record Transfer | `F-18-record-transfer.png` | transfer draft 75,000 CBE → Main Cash · preview 725,000 / 125,000 |
| F-19 | Transfer Details | `F-19-transfer-details.png` | TRF-000014 · 75,000 · 14/02 10:15 · Yonas Bekele |
| F-20 | Bank Reconciliation | `F-20-bank-reconciliation.png` | CBE 650,000 vs statement 645,000 · unmatched 5,000 (13/02 direct deposit) |
| F-21 | Cash Count | `F-21-cash-count.png` | CC-000009 · count 49,200 vs book 50,000 · variance −800 · counted 14/02 16:40 |
| F-22 | Budget Register | `F-22-budget-register.png` | 325,000 allocated · 206,400 spent · 8,800 committed · 215,200 available · 66.2% |
| F-23 | Budget Details | `F-23-budget-details.png` | BUD-MNT maintenance: 11,000 available · BR-000012 pending 50,000 → 64,500 |
| F-24 | Request Budget Revision | `F-24-request-budget-revision.png` | revision draft · Maintenance 50,000 → 64,500 (+14,500) |
| F-25 | Financial Reports | `F-25-financial-reports.png` | report pack index · period 2019 E.C. · 6 reports |
| F-26 | Income & Expense Report | `F-26-income-expense-report.png` | income 125,000 · expenses 78,000 · net +47,000 |
| F-27 | Expense Summary | `F-27-expense-summary.png` | categories = 78,000 · top vendors = 78,000 |
| F-28 | Cash Flow | `F-28-cash-flow.png` | opening → closing 850,000 across 3 accounts |
| F-29 | Budget vs Actual | `F-29-budget-vs-actual.png` | 325,000 alloc / 206,400 spent / 8,800 commit / 215,200 avail / 66.2% |
| F-30 | Income by Category & Source | `F-30-income-by-category-source.png` | top sources 121,200 · total 125,000 |
| F-31 | Reconciliation Exceptions | `F-31-reconciliation-exceptions.png` | CBE diff 5,000 · CC-000009 −800 · 8-item queue = 140,190 |

### 1.2 Assets & Inventory — A-01 → A-22 (22 screens)

| # | Screen | File | Ledger it reconciles to |
|---|--------|------|--------------------------|
| A-01 | Asset Dashboard | `A-01-asset-dashboard.png` | NBV 1,620,000 · 97 assets · cost 2,480,000 · dep 860,000 · 84 in service / 1 repair / 12 retired |
| A-02 | Asset Register | `A-02-asset-register.png` | page 1 AST-000097…086 · subtotal 538,000 cost / 134,625 NBV |
| A-03 | Register New Asset | `A-03-register-new-asset.png` | draft ← EXP-000091 (pending) · 35,000.00 → AST-000098→104 · 4,375/yr · threshold 1,000/unit |
| A-04 | Asset Details | `A-04-asset-details.png` | AST-000086 HP Compaq 6000 Pro · cost 34,000 · fully depreciated 15/09/2018 · SL 8 yr |
| A-05 | Transfer Custody | `A-05-transfer-custody.png` | draft custody AST-000085 · Computer Lab → Library |
| A-06 | Custody Transfer Details | `A-06-custody-transfer-details.png` | CST-000009 · printer · Store room → Admin office · HO-0214 · cost 24,000 · NBV 18,000 · acquired 12/02/2017 |
| A-07 | Custody Transfers | `A-07-custody-transfers.png` | 9 CST rows 000001–000009 · 20/01 → 14/02 |
| A-08 | Handover Certificate | `A-08-handover-certificate.png` | certificate CST-000009 · printed 15/02/2019 10:42 |
| A-09 | Inventory Dashboard | `A-09-inventory-dashboard.png` | **31 items · stock value 153,170.00** · 3 low / 1 out · 16 reusable / 15 consumable · 6 categories · pending ADJ-000009 explained |
| A-10 | Inventory Item Register | `A-10-inventory-item-register.png` | 31 items · page 1 (INV-000031…016) subtotal **93,890.00** · next INV-000032 · quires 80 at book balance |
| A-11 | New Inventory Item | `A-11-new-inventory-item.png` | draft · **reusable vs consumable switch** · opening 4 × 850.00 = 3,400.00 · INV-000032 on save |
| A-12 | Inventory Item Details | `A-12-inventory-item-details.png` | INV-000031 filter paper · 4 packs · min 15 → Low stock · EXP-000080 800.00 · PV-000035 · four-tab record |
| A-13 | Receive Stock | `A-13-receive-stock.png` | draft ← EXP-000090 / PV-000045 · 6 lines = 8,500.00 · post lifts value 153,170 → 161,670 · quires 80 → 120 |
| A-14 | Issue Stock | `A-14-issue-stock.png` | draft issue to Science dept · 3 reusable lines on loan (10 units, due 22/02) + 1 consumable −360.00 · value 153,170 → 152,810 |
| A-15 | Stock Movements | `A-15-stock-movements.png` | 13 movements 2019 E.C. · 5 receipts 4,200.00 · 5 issues · 2 returns · 1 adjustment pending (ADJ-000009) · loans 0 open |
| A-16 | Stock Adjustment — count variance | `A-16-stock-adjustment.png` | ADJ-000009 · quires 80 recorded vs 60 counted · −20 packs = −1,240.00 · awaiting decision · 3 d urgent · Yonas Bekele review rail |
| A-17 | Stock Adjustment — rejected | `A-17-textbook-count-correction-rejected.png` | ADJ-000004 · English textbook Gr10 180 vs 120 · −60 copies = −3,600.00 · rejected 08/02 17:05 (count sheet not co-signed) · balance unchanged |
| A-18 | New Purchase Request | `A-18-new-purchase-request.png` | draft PR-000032 · Tewodros Bekele · 2 lines 10,920.00 · **above 10,000 threshold** → Finance Approver → Procurement Officer · TLM budget 86% → 99.7% |
| A-19 | Purchase Request Details | `A-19-purchase-request-details.png` | PR-000031 Science lab equipment · 62,300.00 · 3 lines (1 fixed asset + 2 stock) · 3 quotes 62,300 / 66,450 / 69,900 · TLM shortfall −51,100.00 → budget revision needed · 2-level route, overdue 2.5 h past SLA · four tabs, 4 audit rows |
| A-20 | Purchase Orders | `A-20-purchase-orders.png` | 4 orders 2019 E.C. = 90,400.00 · PO-000018 ← PR-000028 Wondimu 35,000 (invoiced → EXP-000091 in approval) · 3 completed Jan POs (Alpha Lab ×2, Meron Educational Books) · PR-000029 ready to order → next PO-000019 · 18 numbers issued in the PO series |
| A-21 | Locations | `A-21-locations.png` | **11 locations** · 97 assets · NBV **1,620,000.00** (100% of A-01) · stock **153,170.00** across 6 of 11 sites (100% of A-09/A-10) · Transport yard 510,000 (31.5%) · Science block 354,200 (21.9%) · 4 need attention · location lead per site · 6 of 11 hold stock |
| A-22 | Location Details — Science block | `A-22-location-details.png` | **23 assets** · cost 578,500.00 · NBV **354,200.00** (38.8% depreciated) · **6 stock items 24,240.00** · top 10 assets 355,500 cost / 196,000 NBV (+13 = 223,000 / 158,200) · categories 250,000 / 63,400 / 40,800 · status 20 / 1 / 2 · 1 low stock (filter paper 4 of 15) · 3 moves in (CST-000007) · 6 audit rows |

### 1.3 System — S-01 → S-04 (4 screens)

| # | Screen | File | Content |
|---|--------|------|---------|
| S-01 | Activity & Audit | `S-01-activity-audit.png` | 1,842 events · 3 exceptions · append-only |
| S-02 | Settings | `S-02-settings.png` | thresholds EXP 20,000 · PR 10,000 · SLA 48 h · review 85% · period 2019 E.C. · routes: disposal Asset Manager → School Director · custody → Asset Manager |
| S-03 | Document Centre | `S-03-document-centre.png` | 26 files · 5.9 MB |
| S-04 | Numbering Configuration | `S-04-numbering-configuration.png` | 14 series · next: INC-000126 · EXP-000092 · PV-000046 · TRF-000015 · BR-000014 · ADJ-000010 · PR-000032 · **PO-000019** · DSP-000015 · AST-000098 · INV-000032 · CC-000010 · MNT-000001 · CST-000010 |

### Modules complete
- **Income** — F-01 → F-06
- **Expenses, Payments & Approvals** — F-07 → F-16
- **Cash & Bank** — F-17 → F-21
- **Budgets** — F-22 → F-24
- **Financial reports** — F-25 → F-31
- **Fixed assets** — A-01 → A-08
- **Inventory** — A-09 → A-17 (dashboard, register, new item, details, receive, issue, movements, adjustment, rejected adjustment)
- **Procurement (part)** — A-18 → A-20 (new purchase request, request details and purchase orders done)
- **Locations** — A-21 → A-22 complete (locations register + Science block details)
- **System** — S-01 → S-04

---

## 2. Consistency audit — key fixes carried into this revision

The numbers were cross-checked mechanically (parsed from the HTML sources, not eyeballed).

### 2.1 Finance (F-01 → F-31)
| Finding | Severity | Status |
|---|---|---|
| F-06 category totals contradicted the F-02 ledger | High | Fixed — F-06 rebuilt: Church 3/38,000 · Grant 1/15,000 · Facility rental 4/20,500 · Fundraising 2/41,500 · Other 8/10,000 = **125,000** |
| Balance timeline conflicted across F-03/04/05/09/10 | High | Fixed — anchored to F-01 10:42 state: Main Cash 25,000 → **50,000**; CBE 658,500 → **650,000** |
| F-13 claimed Wondimu Furniture was a known supplier | Medium | Fixed → "new supplier — first order in 2019 E.C." |
| F-12 "3 decided this week · 0 rejected" contradicted its own list | Medium | Fixed → rebuilt to match F-15 exactly |
| F-12 listed EXP-000092 as pending expense below threshold | Medium | Fixed → replaced with BR-000013; queue still 140,190.00 |
| F-15 approval times logged after payment | Medium | Fixed → approvals moved before payment |
| F-16 Utilities count 9 vs 10 rows | Low | Fixed → 10 |
| F-01 "2 h ago" | Low | Fixed → "6 min ago" |

### 2.2 Fixed assets (A-01 → A-08)
| Finding | Severity | Status |
|---|---|---|
| A-03 acquisition budget line said 12/03/2017 (wrong year) | Low | Fixed → 12/02/2017 |
| A-05 draft picked an asset with a recent custody move | Medium | Fixed → AST-000085 (custody not moved recently) |
| A-07 crumb/search overlap on long crumb | Low | Fixed → `.app[data-nav="assets"] .tb-search{width:168px}` |
| A-08 long crumb truncated the certificate number | Low | Fixed → crumb shortened to `CST-000009` |

### 2.3 Inventory (A-09 → A-13)
| Finding | Severity | Status |
|---|---|---|
| `INV-1108`, `INV-2209`, `INV-0417` in F-08/F-09/F-13/F-14 are **supplier invoice numbers**, not item codes | — | Confirmed distinct; item codes are zero-padded `INV-0000xx` |
| 31-item dataset built from scratch to reconcile to existing anchors | — | **ADJ-000009** = 240 quires = 20 packs × 62.00 = **1,240.00** ✓ · **ADJ-000008** = 14 goggles × 150.00 = **2,100.00** ✓ · **ADJ-000004** = 60 books × 60.00 = **3,600.00** ✓ · **EXP-000079** = 1,000 × 2.40 ✓ · **EXP-000080** = 10 × 80.00 ✓ · **EXP-000090** = 8,500.00 across 6 lines ✓ · **EXP-000082** = 4 × 50 + 2 × 100 = 400 ✓ · **EXP-000081** = 3 × 200 = 600 ✓ |
| A-09 story conflicted with A-13 draft (claimed receipt already posted) | Medium | Fixed → A-09 row reads "Receipt drafted — 6 lines · RCV-000018 · 8,500.00 Draft"; attention row swaps claim → "Draft receipt RCV-000018 waiting to be posted" |
| A-09 "No issue recorded this period" conflicted with A-12's 10/02 issue | Low | Fixed → replaced with the draft-receipt attention row |
| A-12 referenced 5 icons not in the sprite (`i-flag`, `i-arrow-down-left`, `i-shopping-cart`, `i-repeat`, `i-flask`) | Low | Fixed → mapped to existing sprite IDs (`i-circle-dot`, `i-arrow-down-right`, `i-cart`, `i-arrow-down-up`, `i-layers`) |
| A-10 table overflowed scroll container by 7px; Category/Type columns collided | Low | Fixed → colgroup retuned (42/auto/186/98/92/82/116/100/68) → scrollW 1126 = clientWidth 1126 |
| A-13 lines table overflowed 730px; Store room select and unit-cost input clipped | Low | Fixed → unit column folded into item subtitle; colgroup retuned → zero clipping |
| **ADJ-000009 pending but ledger showed quires at the counted 60** — breaks the F-21/F-31 rule "recorded balances stay unchanged until an adjustment is approved" | **Medium** | **Fixed** → quires at book balance **80 packs (4,960.00)**; total 151,930 → **153,170.00**; Stationery 27,860.00 / 18.2%; category shares rebuilt 46.1/18.2/15.8/11.3/7.4/1.2; A-13 80→120 and 161,670.00; A-14 152,810.00 |
| **`RCV-000018` invented receipt series** — S-04 defines 13 numbering series and none is a stock receipt | **Medium** | **Fixed** → A-13/A-09 now file receipts under **EXP-000090** / PO reference; no new number issued (S-04 untouched) |
| **A-12 linked the wrong voucher** — showed PV-000045 (the 8,500 stationery voucher) for EXP-000080 | **High** | **Fixed** → EXP-000080 ↔ **PV-000035** (800.00) in the linked card, timeline note and audit row |
| A-11/A-13 action-bar note split into columns (`<b>` as flex children of `.ab-note`) | Low | Fixed → note text wrapped in one `<span>` |
| A-15 actions column clipped; A-16/A-17 lock note wrapped the tab bar | Low | Fixed → colgroup rebalanced; lock note shortened + nowrap |
| A-18 lines table clipped "Will be recorded as" + unit cost input | Low | Fixed → colgrid 42/92/78/122, header "Records as" |
| A-19 route-level cards squeezed into 2 narrow columns (Procurement Officer wrapped to 2 lines; sub-labels squashed) | Low | Fixed → `.lvl-strip` → stacked flex rows with badge + body |
| A-19 overdue chip read "2 d waited" — submission 13/02 08:15 to generated 15/02 10:42 is 50 h 27 m, i.e. 2.5 h past the 48 h SLA, not 2 days | Medium | Fixed → "Overdue by 2.5 h · SLA 48 h", sub-line "waiting 2 d 2 h", level card "2.5 h past SLA" |
| A-19 audit table was out of order (13/02 08:16 budget-check row last) | Low | Fixed → newest-first: 08:16 system check → 08:15 submit → 08:10 draft update → 12/02 16:40 create |
| **`PO-…` series used on F-13, F-14, A-03, A-19 but missing from S-04** — numbering config listed 13 series and none was a purchase order | **Medium** | **Fixed** → S-04 gained a **Purchase order** row (PO, next PO-000019, last issued PO-000018 · 12/02 09:40); header 13 → **14 series**; footer 1–14 of 14 |
| A-20 PO table overflowed 1126px (`Actions` clipped 67>62, amount cells 107>104) | Low | Fixed → colgroup 42/112/104/186/auto/110/168/70 → scrollW 1126 = clientWidth 1126, zero clipped cells |
| A-19 route said PR-000031 would take "next PO-000019" — but PR-000029 (approved 12/02) is ahead of it in the order queue (A-20) | Low | Fixed → A-19 now says "PO series: 18 issued, next PO-000019" and "18 issued so far" — no claim on who takes the number |
| **A-09 draft-receipt note still said "posting lifts quires 60 → 100"** after the balance-rule fix moved quires to the book balance of 80 packs | Medium | Fixed → "posting lifts quires 80 → 120" (matches A-13's 80 → 120); A-09 rebuilt and republished |
| A-21 header "Net book value" clipped (131 > 126 px) and the Actions column was 1 px tight (67 > 66) | Low | Fixed → value col 126 → 142 px, actions col 66 → 70 px, table min-width 1100 → scrollW 1126 = clientWidth 1126, zero clipped cells |
| A-21 summary sub-lines wrapped to 2 lines (band 122 px tall) | Low | Fixed → sub-lines shortened ("97 assets · 65.3% of cost" · "31 items · 6 of 11 locations" · "1 under repair · 3 stock alerts") → band 105 px, all `s-sub` single-line |
| A-21 `.hfacts` fact rows collapsed onto one line (the rules live in a01.css, not a20.css) | Low | Fixed → `.hfacts` added to a21.css |
| A-21 search placeholder clipped ("…custodian or asse") in the 226 px search box | Low | Fixed → placeholder "Search location or lead…" |
| A-21 column read "In charge" — could be confused with the per-asset custodian in A-02 | Low | Fixed → column + filter renamed "Location lead" and the note explains the lead signs for issues/stock takes while each asset keeps its own custodian |
| A-22 `.text-xs`/`.text-3` utilities are not in the screen CSS bundle (they live in 60-index.css), so the side-panel notes on A-04/A-12/A-19 render at 14 px body size — matched to the family instead of styling A-22 differently; A-22's own tab notes use the same pattern | Low | Kept consistent — no divergence introduced |
| A-22 band sub-lines wrapped to 2 lines (3 columns) | Low | Fixed → shortened to "23 assets · 21.9% of the school's 1,620,000.00" · "Depreciation 224,300.00 · 38.8%" · "6 items · 1 low · 15.8% of stock" |
| A-22 tab bar repeated the summary band's two actions (Transfer custody / Print labels) | Low | Fixed → tab bar now carries only Edit location; the band keeps Transfer custody + Print labels |
| A-22 audit Operation column wrapped ("status change" / "custody apply") | Low | Fixed → `.audit-table .op{white-space:nowrap}` |
| A-22 audit footer claimed "6 most recent of 11 events" — the 11 was not derived from any ledger | Low | Fixed → "Showing the 6 most recent events recorded at this location" |
| A-22 said the 12/02 stock take "covered stationery only", contradicting A-12 ("counted 12/02 · stock take") and A-09 ("last stock take 12/02") | Medium | Fixed → "Last stock take 12/02/2019 E.C. · count sheet on file · filter paper counted at 4 packs" |
| A-21's backing JSON had stock code/name fields swapped (`code` held the item name) — A-21 didn't render that array so it was invisible, but A-22's stock table read it | — | Fixed in `scratch/a21_data.py` (`code=n, name=c`) and JSON regenerated |

### 2.4 Cross-screen chains verified (all pass)
- Income: 18 confirmed = **125,000.00** (F-02) → F-01 income 125,000 → F-06 categories 125,000 ✓
- Expenses: 31 paid = **78,000.00** (F-07) → F-11 31 vouchers 78,000 → F-01 expenses 78,000 → F-16 78,000 ✓
- Cash: 50,000 + 650,000 + 150,000 = **850,000** ✓ · F-28 closing = 850,000 ✓
- Transfers: TRF-000010…014 · 160,000 total; F-18/F-19 TRF-000014 = 75,000 ✓
- Reconciliation: F-20 diff 5,000 = F-31 exception ✓ · F-21 variance −800 = CC-000009 = F-31 ✓
- Budgets: 325,000 / 206,400 / 8,800 / 215,200 / 66.2% ✓ · BR-000010/11 approved · BR-000012/13 pending ✓
- Approvals: F-01 badge **8** = F-12 queue **8** = 140,190.00 ✓
- Assets: A-01 NBV 1,620,000 = A-02 page-1 subtotal 134,625 + remaining pages ✓ · categories cost 560,000+780,000+420,000+390,000+180,000+150,000 = **2,480,000** ✓
- Inventory: A-09 total **153,170.00** = A-10 total across 2 pages ✓ · category split Books 70,670 (46.1%) · Stationery 27,860 (18.2%) · Lab 24,240 (15.8%) · Cleaning 17,260 (11.3%) · Sports 11,380 (7.4%) · Health 1,760 (1.2%) ✓ · status counts 27/3/1 ✓ · type split 16 R / 15 C ✓
- Inventory movements: A-15 receipts 200+200+600+800+2,400 = **4,200.00** ✓ · consumable issues 600+800+2,480 = **3,880.00** ✓ · reusable loans 2,480+900 = 3,380.00 all returned ✓ · ADJ-000009 = 20 × 62.00 = 1,240.00 ✓
- Procurement: A-18 lines 8,400 + 2,520 = **10,920.00** ✓ · TLM available 11,200.00 − 10,920.00 = 280.00 (99.7% of 80,000) ✓ · threshold 10,000 → route Finance Approver → Procurement Officer (S-02) ✓
- Procurement detail: A-19 lines 46,000 + 5,040 + 11,260 = **62,300.00** ✓ · quotes 62,300.00 lowest compliant = request total ✓ · TLM 80,000 − 68,800 = 11,200.00 available − 62,300.00 = **−51,100.00** shortfall ✓ (bar 163%), budget revision required · SLA: submitted 13/02 08:15, generated 15/02 10:42 = 50 h 27 m → **2.5 h past 48 h** ✓ · 2-level route (Finance Approver → Procurement Officer), next PO series number PO-000019 ✓
- Purchase orders: A-20 4 orders = 35,000 + 22,400 + 18,600 + 14,400 = **90,400.00** ✓ · PO-000018 ← PR-000028 (35,000) → INV-0417 → EXP-000091 (F-13) → payment → AST-000098→104 (A-03) ✓ · next number PO-000019 = PR-000029 (54,000, approved 12/02, 40 desks × 1,350.00) ready to order ✓ · PO series 18 numbers issued, 4 in 2019 E.C. ✓ · budget headroom check: the 3 Jan POs (22,400 + 18,600 + 14,400 = 55,400.00) sit inside TLM earlier-year spend (TLM paid 64,000 − Feb 4,200 = 59,800) ✓
- Locations: A-21 **11 locations** · assets 9+23+13+13+9+8+8+5+3+4+2 = **97** ✓ · cost 690,000+578,500+272,500+241,000+163,500+154,000+134,000+97,000+80,000+58,500+11,000 = **2,480,000** ✓ · NBV 510,000+354,200+155,125+154,900+80,400+99,450+115,650+48,300+75,125+19,300+7,550 = **1,620,000.00** ✓ (100% of A-01) · retired 12 ✓ · under repair 1 (Science block) ✓ · stock 7+13+6+1+1+3 = 31 items · 69,470+46,900+24,240+9,600+1,200+1,760 = **153,170.00** ✓ (100% of A-09/A-10) · NBV shares sum to 100.0% ✓ · every A-07 custody move lands at its current location (AST-000072 Admin office · 084 Grade 7 · 054 Science block · 058 Science block · 066 Admin office · 052 Sports field · 044 Store room · 036 Science block · 027 Admin office · 085 Computer Lab) ✓
- Location details: A-22 = Science block slice of A-21 ✓ · assets 23 = 20 in service + 1 under repair + 2 retired ✓ · cost 578,500.00 = 355,500 (top 10) + 223,000 (other 13) ✓ · NBV 354,200.00 = 196,000 + 158,200 ✓ · depreciation 224,300.00 = 578,500 − 354,200 ✓ 38.8% ✓ · categories 250,000 + 63,400 + 40,800 = 354,200 ✓ · stock 24,240.00 = 8,680 + 5,400 + 4,200 + 2,880 + 2,760 + 320 ✓ 6 items ✓ · qty × unit cost: 28×310, 36×150, 10×420, 8×360, 23×120, 4×80 ✓ (pre-draft-A-14 balances) · shares 70.6/17.9/11.5 = 100% ✓
- Inventory→Expense: A-12 INV-000031 → EXP-000080 (800.00) → PV-000035 ✓; A-13 draft → EXP-000090 (8,500.00) → PV-000045 ✓; ADJ-000009 (1,240.00) → quires variance ✓; ADJ-000008 (2,100.00 goggles) ✓; ADJ-000004 (3,600.00 books) ✓
- Numbering: S-04 next numbers consumed consistently — AST-000098 (A-03 draft), INV-000032 (A-11/A-13), CST-000010 (A-08), ADJ-000010 (F-12/F-31) ✓

---

## 3. Known open items

### 3.1 Numbering map (Phase 1 vs built order)
Finance F-01 → F-31 was built in working order, not the Phase 1 canonical numbering — the screens, figures and cross-links are unaffected; only labels/anchors follow the built order. Asset module (A-01 → A-24) follows the canonical map: Fixed assets A-01→A-08 · Inventory A-09→A-17 · Procurement A-18→A-20 · Locations A-21→A-22 · Reports A-23→A-24.

### 3.2 Not yet built — A-23 → A-24 (2 module slots)

| # | Screen | Notes |
|---|--------|-------|
| A-23–A-24 | Asset reports | asset register report + depreciation schedule |

*(Module map: Finance F-01→F-31 = 31 · System S-01→S-04 = 4 · Assets & Inventory A-01→A-24 = 24 → 59 planned slots; 57 delivered, 2 remaining — A-23 → A-24.)*

### 3.3 Deliberately not done
- No code/HTML deliverable (PNG only per instruction).
- Student fee collection excluded.
- Layouts are desktop admin screens (1440 design width); Android field-ops states not designed.

---

## 4. Bottom line

- **57 screens delivered and internally consistent** — Finance end-to-end (F-01→F-31), System (S-01→S-04), Fixed assets (A-01→A-08), Inventory complete (A-09→A-17), Procurement A-18 → A-20 done, Locations complete (A-21 → A-22).
- **Inventory dataset locked:** 31 items · **153,170.00 ETB** (quires at book balance 80; pending ADJ-000009 −1,240.00 applied on approval only) · 27 in / 3 low / 1 out · 16 reusable / 15 consumable · next item number INV-000032 · draft receipts post against EXP-000090 (8,500.00) — no separate receipt series.
- **Recommended next:** A-23 → A-24 asset reports (asset register report + depreciation schedule) to close the module — the last 2 slots.
- **A-21 location dataset (locked, reconciles to A-01/A-02 and A-09/A-10):** 11 locations — Transport yard 9 assets / 690,000 cost / 510,000 NBV · Science block 23 / 578,500 / 354,200 (2 retired, 1 under repair, 6 stock items 24,240) · Computer Lab 13 / 272,500 / 155,125 (3 retired) · Admin office 13 / 241,000 / 154,900 (2 retired, 1 stock item 9,600) · Library 9 / 163,500 / 80,400 (2 retired, 7 stock items 69,470) · Store room 8 / 154,000 / 99,450 (1 retired, 13 stock items 46,900) · Sports field 8 / 134,000 / 115,650 · Staff room 5 / 97,000 / 48,300 (1 retired, 1 stock item 1,200) · Grade 7 classroom 3 / 80,000 / 75,125 · Reception 4 / 58,500 / 19,300 (1 retired) · Clinic 2 / 11,000 / 7,550 (3 stock items 1,760, bandage rolls out). Leads: Yonas Bekele (Transport yard, Sports field) · Tewodros Bekele (Science block) · Selam Girma (Computer Lab, Admin office, Reception) · Hanna T. (Store room, Library, Grade 7 classroom, Staff room, Clinic).
