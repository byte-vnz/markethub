# Quick Reference Guide

Market Stall Management and Monitoring System  
City Government of San Pedro, Laguna  
Version 1.18 | Updated 22 December 2026 | Prepared for LGU review

## Start and finish safely

1. Open the authorized application address supplied by MIS.
2. Sign in with your email address and private password. Use the email assigned to your account.
3. Check the signed-in name and role. Missing menus usually indicate a permission restriction.
4. Save or cancel unfinished work, then select **Sign out** in the sidebar footer. Confirm the login page appears.

There is no self-service profile, change-password or password-recovery screen. Ask the authorized account administrator for assistance. Never share passwords or put them in a support screenshot.

On a narrow screen, open **Menu** and press Escape to return to it after closing. If the drawer controls are unavailable, use the navigation groups and **Sign out** above the page content. For a wide table, Tab into its named area and use the Left and Right arrow keys to see more columns.

## Select the responsible officer

| Task | Seeded roles allowed |
| --- | --- |
| Maintain markets, sections and rate or rental-policy drafts | Super Administrator; Market Administrator |
| Approve or retire a rate or policy revision | Super Administrator |
| Maintain stalls, tenants and businesses | Super Administrator; Market Administrator; Market Staff |
| Assign, transfer, renew or end occupancy | Super Administrator; Market Administrator |
| Generate and post rental bills | Super Administrator; Market Administrator |
| Record and post payment references | Super Administrator; Authorized Collection Officer |
| Reverse payments, adjust bills and confirm reconciliation | Super Administrator; Treasury/Accounting Officer |
| View saved lease records | Super Administrator; Market Administrator; Market Staff |
| Generate/download/print contract; upload signed copy | Super Administrator; Market Administrator |
| Approve, issue or void an existing formal contract | Super Administrator |
| Accounts, role assignment and system settings | Super Administrator |
| Dashboard and permitted summaries | All six roles, including LGU Management Viewer |

Role grants do not override record-state checks, approval requirements or LGU authority. Read the complete permission matrix in Chapter 3 of the manual.

## Configure before daily operations

1. In **Management → Markets**, register the active market. Use **Settings → Market Sections** and **Stall Categories** for physical inventory.
2. In **Management → Stall Management**, register a unique stall code within its market, section, classification, verified area and **Inner** or **Outer** location. Existing unclassified stalls need verified classification before new assessment.
3. In **Settings → Business Categories**, review the rate history. The 21 seeded categories start with undated draft rates. An authorized approver reviews the current minimum, maximum, effective dates and official reference before approval. Reopen and review again if an edit made the approval screen stale.
4. In **Settings → Rental Policies**, verify effective approvals for monthly calculations and additional occupancy. The monthly policy's Calendar or Fixed days option determines the monthly day multiplier. For optional separate fixed-day periods, MIS follows the fixed-day rollout runbook.
5. In **Settings → Users and Roles**, assign authorized staff roles. Ask MIS to verify the configured private v04 source and any applicable policy references for existing legal records.

## Register a tenant and assign a stall

1. Search **Management → Tenant Management** by name, business, stall or account number before creating a record.
2. In **Register tenant**, complete **Personal**, **Identification**, **Businesses**, **Stall selections**, **Rental preview**, **Helpers** and **Review**. Preserve leading zeroes in account numbers and use verified identity/ID details.
3. Add the business and active category under the tenant. Enter verified permitted goods or services, permit details and registration details if available. The tenant reference is read-only and generated on saving as `SPPMYYYY-MM-DD-####` using the Manila date.
4. Choose each available stall and linked business. If the category has several tagged rates, choose the intended rate. The occupancy start defaults to today. End date and agreement reference are optional.
5. Review the preview. Inner uses the tagged category minimum and Outer the maximum. The server multiplies that rate by verified area. When a sole effective monthly policy is unavailable, the configured interval applies, usually seven days. If interval entry is enabled, staff can select 1 to 366 days and record daily CUSA separately.
6. Add up to two helpers per selected stall. Select **Save Registration** once. The new account is immediately Active. An assignment officer can assign stalls during registration or afterward through **Stall Assignments → Assign Stall**.
7. Review the saved assignment, **Rental Information** and authorized helper records. Check occupied status on the map.

The status appears beside the tenant reference. Administrators can use **Deactivate account** or select **Inactive** and **Reactivate account**. Existing occupancy, leases and financial obligations stay in place. If a saved government ID is unreadable, give MIS the tenant reference before replacing it.

Before the first monthly lease draft, changed business name, trade, goods or category needs **Review and Update Assignment Details**. Compare old/current fields and rent, give a reason and confirm. Reload the comparison if stall details change. Reference-only edits do not trigger reassessment. A saved bill, override or contract may require an authorized correction or renewal instead. Existing assessments and issued documents remain in history.

For an existing tenant, open **Assigned Stalls → Assign additional stalls**, select the business and one or more stalls, review each preview and choose **Save assignments**. Open the stall’s own Billing history or Payment history to review its records.

## Manage sections and rental overrides

- Open **Settings → Market Sections** to maintain each market's sections, color and order. The stall form searches active sections for its selected market.
- For a monthly assignment, open **Tenant Management → tenant → Rental Information** and select a reference month. Automatic uses the initial assessment. Choose **Manual override request** to propose a per-square-meter rate or a daily total for full future months.
- Provide the reason and any required supporting reference. Use **Override history** for decisions. A different authorized officer must approve using policy that covers the entire period. Out-of-range rent and zero rent need their respective explicit policy grants.
- Review applicable rent in the profile or map. Use **Rental Override Report** for the proposal, policy, status and applicable amount by date. **Return to automatic** applies from an eligible future month.

## Generate and retain a lease contract

1. Choose **Generate Lease Contract** from **Management → Lease Contracts**, the tenant profile or the stall assignment register.
2. Load the tenant and select the intended stall assignment if known. Complete lease dates if known. Use **Refresh details** to review the current selection.
3. Read any advisory warnings and select **Generate Contract**. With print access, the resulting unissued PDF opens in a new tab. Use the viewer’s **Print** button after review.
4. Choose **View PDF** or **Download DOCX** in MarketHub to reopen the saved version. If PDF conversion fails, choose **Retry PDF preview**. For an existing formal lease, open its registry record and choose **View PDF** or **Download DOCX**.

## Bill, record, post and monitor

1. In **Transactions → Rental Billing**, choose monthly or fixed-day billing where available. Enter the month or aligned interval start and approved due date, and select assignments of that cycle. A past fixed-day start requires the existing backdate permission in addition to billing generation.
2. For fixed-day bills, start counting at the assignment start and advance by the saved interval. Bill only complete intervals. Review the coverage and base rent payable. CUSA appears separately for reference. Monthly assessed bills retain their existing base rent and CUSA lines. Post each reviewed bill with the appropriate permission.
3. **Transactions → Rental Payments** — Choose the tenant and stall assignment. Enter the actual payment date, Treasury reference, payment type, coverage dates for rent, and amount. Dates outside the registered assignment show a notice and can still be saved. Backdating the actual payment date requires the existing backdate permission.
4. For regular rent linked to a bill, apply the full amount to posted bills for the selected assignment. Leave allocations blank for independent entry. Deposits stay separate from rent collections.
5. Choose **Save Payment** to review the draft or **Save & Add Another** for another line on the same Treasury receipt. Check the receipt total and warnings.
6. Review and post each line if authorized. Use **Payment History** to check the type, coverage and status. Only unreversed posted allocations reduce bill balances.
7. Correct a mistaken draft with **Void draft**; correct a posted payment through authorized reversal and linked replacement. Never overwrite posted amounts or invent an official receipt.

In the fictional November example, an Outer Vegetables stall of 10 sq. m. uses PHP 26.88 per sq. m. per day. The approved 30 calendar days yield PHP 8,064 base rent and PHP 300 CUSA. A PHP 2,000 posted allocation against the PHP 8,364 bill leaves PHP 6,364. The displayed advance and deposit calculation is separate from the posted ledger.

## Reports, closure and escalation

1. Open **Reports → All Reports**, choose a permitted report and apply only filters supported by that report.
2. Review on-screen records before CSV, Excel, PDF or **Print view**. Exports reject more than 5,000 rows; narrow filters rather than assume truncation.
3. Tenant statements need a tenant ID. Use **Business Category Report**, **Rental Assessment Report** or **Lease Contract Registry** for category revisions, assessed terms or contract milestones within your permissions.
4. For renewal, use **Transfer / renew** and select the same stall and an active linked business. Leave the agreement reference blank to generate it. Use a month boundary for an original monthly term or an aligned boundary for an original fixed-day term. A switch from fixed-day to monthly needs both. Review the new assessment.
5. For contract closure, enter the required reason and check that the dialog names **Terminate contract** or **Void contract**, as intended. Contract closure and occupancy ending are separate. Refer a blocked midmonth ending to the authorized office.
6. Preserve audit/history. Secure prints/downloads and sign out.

| Symptom | First action |
| --- | --- |
| Login rejected | Verify email, account active status and password; wait for throttle period if shown. |
| Access denied or missing menu | Confirm the required permission with the account administrator. |
| Cannot save | Check the error summary and follow the link to a field when shown. Correct the values before retrying. Re-enter passwords or protected ID values when required. |
| Contract unavailable | Check access, valid tenant and assignment, and availability of the private DOCX. Missing data is advisory. |
| Download unavailable | Check permissions, file availability/renderer and the browser's download behavior; ask MIS about integrity errors. |
| Session expired | Sign in again, check whether the prior submission saved, and avoid duplicate posting. |
| Incorrect amount or closure within saved bill coverage | Ask the authorized financial officer about the available correction. Preserve posted history. |

Help is available through **Help & Support → User Manual / Quick Reference / System Workflows / FAQs**. Give support the time, page, action and safe record reference. Exclude passwords, tokens and unnecessary personal data. This guide does not certify regulatory compliance or replace approved LGU policies.
