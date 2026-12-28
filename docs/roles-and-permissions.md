# Roles and permissions

This describes who can do what in Somobay Somiti **as the code enforces it** (checked December 2026). Every rule here is checked on the server, inside the action that does the work, not just by hiding a button.

## How access works, in one paragraph

Each staff person has one or more **roles**. Each role holds **permissions** (tick-boxes). The Admin can change which role holds which permission on **Administration › Role permissions**; every change is logged and the president and Admins get a bell message. Some rules are **never** tick-boxes and stay fixed in code: the second-person rules, who signs a rate plan and a year-end, the president's approval for large amounts, user management, and the read-only auditor.

There is **one somiti per installation**. There is no multi-organisation data split, so "one somiti cannot see another's data" is guaranteed by separate installations.

## The roles

| Role | Bangla | What they are for |
|---|---|---|
| Admin (`super_admin`) | অ্যাডমিন | Runs everything: approves, rejects and reverses every request alone, adds members, staff accounts, role permissions, backups. Holds every permission; cannot change their own roles. |
| President | সভাপতি | Sees everything financial; records money, invites members, runs meetings, prepares the year-end. Approves only what the Admin allows. |
| Secretary | সম্পাদক | Invites and edits members, meetings, resolutions, exit requests; drafts rate plans; edits SMS texts. |
| Cashier | ক্যাশিয়ার | Records money received and spent (maker). Cannot approve. |
| Accountant | হিসাবরক্ষক | Records money, writes vouchers, reconciliation, dues, locks months, pays approved exits, prepares the year-end, reports. |
| Auditor | নিরীক্ষক | Sees everything including the audit log; can run the books self-check; can never change anything. |
| Member | সদস্য | Uses only the member portal / app: own dues, payments, statement; reports own bKash/Nagad payments. |

A person may hold several roles. The rules below still apply person by person (for example, someone who is both Admin and cashier acts as the Admin).

## Rules fixed in code (cannot be changed on the permissions page)

| Rule | Where it is enforced |
|---|---|
| Only the Admin may approve, post or reverse something they entered, approved or paid themselves, and the record is marked | `ApprovalAuthority`, `*_checker_differs` / `*_reverser_differs` CHECKs, `journal_drafts_poster_differs` trigger |
| Anyone else with an approval permission never decides their own entry | `ApprovalAuthority` (used by every policy) + the same database rules |
| Expenses at or above `SOMITI_EXPENSE_PRESIDENT_THRESHOLD_POISHA` (default ৳10,000) are approved only by the Admin | `ExpensePolicy::approve` |
| Advance refunds at or above `SOMITI_REFUND_PRESIDENT_THRESHOLD_POISHA` (default ৳5,000) are made only by the Admin | `RefundAdvance` |
| Nobody decides their own registration | `MemberApplicationPolicy::decide` |
| The Admin keeps every permission | `UpdateRolePermissions` |
| The auditor is read-only | `Permission::isLockedFor` |
| Only the Admin manages staff accounts; nobody changes their own roles; one active Admin always remains | `UserPolicy`, `StaffUserRules` |
| Only the Admin changes role permissions | `manageRolePermissions` gate |
| Only the Admin runs backups and restores | `manageBackups` gate |

## Default role → permission matrix

✓ = given by default (the Admin can change any box that is not locked; "—" = locked, never allowed). * = an approval: starts with the Admin alone.

| Permission | Admin | President | Secretary | Cashier | Accountant | Auditor |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| See members | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| See collections, dues, expenses and transfers | ✓ | ✓ | | ✓ | ✓ | ✓ |
| See accounting (vouchers, accounts, investments, year-end) | ✓ | ✓ | | | ✓ | ✓ |
| See meetings, resolutions and exits | ✓ | ✓ | ✓ | | ✓ | ✓ |
| See rate plans | ✓ | ✓ | ✓ | | ✓ | ✓ |
| See SMS templates and the SMS log | ✓ | | ✓ | | | ✓ |
| See financial reports | ✓ | ✓ | | | ✓ | ✓ |
| See member reports | ✓ | ✓ | ✓ | | ✓ | ✓ |
| See cash reports (defaulters, collections, cash book) | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| See the audit log | ✓ | ✓ | | | | ✓ |
| Invite new members and record their papers | ✓ | ✓ | ✓ | | | — |
| Approve, send back or reject registrations * | ✓ | | | | | — |
| Add members directly * | ✓ | | | | | — |
| Edit members and change shares | ✓ | ✓ | ✓ | | | — |
| Deactivate or reactivate members | ✓ | ✓ | ✓ | | | — |
| Set a member's portal password | ✓ | ✓ | ✓ | | | — |
| Record payments | ✓ | ✓ | | ✓ | ✓ | — |
| Approve or reject payments * | ✓ | | | | | — |
| Reverse payments * | ✓ | | | | | — |
| Generate monthly dues and late fees | ✓ | ✓ | | | ✓ | — |
| Waive dues * | ✓ | | | | | — |
| Refund advance balances * | ✓ | | | | | — |
| Reverse advance refunds * | ✓ | | | | | — |
| Record expenses | ✓ | ✓ | | ✓ | ✓ | — |
| Approve or reject expenses (below the limit) * | ✓ | | | | | — |
| Reverse expenses * | ✓ | | | | | — |
| Record fund transfers | ✓ | ✓ | | ✓ | ✓ | — |
| Approve or reject fund transfers * | ✓ | | | | | — |
| Reverse fund transfers * | ✓ | | | | | — |
| Manage the chart of accounts | ✓ | | | | ✓ | — |
| Write manual vouchers | ✓ | ✓ | | | ✓ | — |
| Post manual vouchers * | ✓ | | | | | — |
| Reverse vouchers * | ✓ | | | | | — |
| Open fiscal years | ✓ | | | | ✓ | — |
| Lock, unlock and close months and years | ✓ | ✓ | | | ✓ | — |
| Import bank/bKash statements | ✓ | ✓ | | | ✓ | — |
| Match statement lines | ✓ | ✓ | | | ✓ | — |
| Run the integrity checks | ✓ | | | | ✓ | ✓ |
| Record investments | ✓ | ✓ | ✓ | | ✓ | — |
| Approve or reject investments * | ✓ | | | | | — |
| Record investment profit * | ✓ | | | | | — |
| Write investments down * | ✓ | | | | | — |
| Close or mature investments * | ✓ | | | | | — |
| Reverse approved investments and added amounts * | ✓ | | | | | — |
| Prepare the year-end | ✓ | ✓ | | | ✓ | — |
| Approve and post the year-end * | ✓ | | | | | — |
| Pay or credit dividends * | ✓ | | | | | — |
| Schedule and run meetings | ✓ | ✓ | ✓ | | | — |
| Propose and decide resolutions | ✓ | ✓ | ✓ | | | — |
| Request or cancel member exits | ✓ | ✓ | ✓ | | | — |
| Approve exit settlements * | ✓ | | | | | — |
| Pay out exit settlements | ✓ | ✓ | | | ✓ | — |
| Reverse exit payouts * | ✓ | | | | | — |
| Draft and submit rate plans | ✓ | | ✓ | | ✓ | — |
| Approve or send back rate plans * | ✓ | | | | | — |
| Link a resolution to a rate plan | ✓ | ✓ | ✓ | | ✓ | — |
| Cancel rate plans * | ✓ | | | | | — |
| Propose changes to financial settings | ✓ | ✓ | ✓ | | ✓ | — |
| Approve or reject financial settings changes * | ✓ | | | | | — |
| Edit SMS templates | ✓ | | ✓ | | | — |
| Edit the society profile (name, registration, logo) | ✓ | ✓ | | | | — |
| Import members and opening balances (go-live) | ✓ | ✓ | | | | — |
| Publish the somiti rules (new version of the terms) | ✓ | ✓ | ✓ | | | — |

Source: `app/Enums/Permission.php` (`defaultRoles()`), `app/Enums/Area.php`.

## Panels

| Panel | Address | Who |
|---|---|---|
| Staff | `/admin` | active users with any staff role |
| Member portal | `/portal` | active or inactive members (not exited), and people completing their registration |
| Member API (mobile app) | `/api/v1/...` | Sanctum tokens; every call is limited to the member's own records |

## Findings from the audit (October 2026)

History: the two-person rules below were replaced on 2026-12-28 by one approval by the Admin.

Fixed on branch `ux-roles-approvals`:
- The super admin could give themselves the president role → now nobody changes their own roles, and role changes alert the president.
- The president could tick approve/reverse permissions for the super admin → now locked.
- Manual vouchers had no second person → now required.
- The approver of a payment, expense or transfer could also reverse it → now refused.
- The accountant who prepared a year-end could also sign it → now refused.
- Registration decisions skipped the policy's staff check → now go through the policy.
- Removing "add members" from the last registration approver would leave registrations stuck → now refused.

Still open (decisions for the committee, see `known-gaps-and-risks.md`): single-person advance refunds below the threshold, late-fee waivers, dividend settlement, exit payout, investment income/closing, resolution outcomes; two report pages use a different area than `Area.php` describes (Cash book, Member statement).
