# Approval workflows

Every workflow below is taken from the code (`app/Domain/*/Actions`). Each step runs inside one database transaction that locks the rows it changes: either everything in a step happens, or nothing does. Bell messages are sent only after the transaction commits, so a failed step never announces anything. "Who" means "who the policy allows by default" — see `roles-and-permissions.md`.

Common to all money workflows:
- **One approval, by the Admin** (decided 2026-12-28; before that two people were needed). The Admin (role `super_admin`) sees everything waiting on **Approvals** and one decision finishes it. The Admin may also decide what they entered, approved or paid themselves: the record is then marked `self_decided` / `self_reversed`, History says so, and the database refuses an unmarked one.
- **Anyone else the Admin allows** (Administration › Role permissions, e.g. to cover an absence) still never approves what they entered or reverses what they approved. The rules live in `ApprovalAuthority`.
- **Approved = recorded in the books.** Approving posts the journal voucher in the same transaction. There is no separate "posting" step that could fail afterwards.
- **Nothing is deleted.** Mistakes are corrected by rejection (before approval) or reversal (after approval), with a reason.
- **History.** Every record page has a **History** box: who entered it, who approved/rejected/reversed it and when, and — while it waits — the names of the people who can act now.
- **Double approval is impossible.** The record row is locked and its status re-checked; a second person acting at the same moment sees "already approved — refresh".

---

## 1. Payment (money received)

```mermaid
flowchart LR
    A[Cashier records payment<br/>or member reports bKash/Nagad] -->|bell to approvers| P(Pending — waiting for approval)
    P -->|Recorder cancels| C[Withdrawn]
    P -->|Admin rejects with reason| R[Rejected<br/>nothing posted]
    P -->|Admin approves| AP[Approved<br/>receipt voucher posted,<br/>dues settled oldest first,<br/>surplus to advance]
    AP -->|Admin reverses with reason| RV[Reversed<br/>mirror voucher, dues reopened]
    R -->|SMS + portal bell to member| M1((Member))
    RV -->|SMS + portal bell to member| M1
    AP -->|receipt SMS + portal bell| M1
```

| | |
|---|---|
| Starts | Cashier/accountant/president on **Collections › Collect payment**, or the member on the portal / app (bKash or Nagad with TrxID) |
| Checks before saving | amount > 0, valid TrxID for bKash/Nagad and not used before, date not in future, member can pay; one idempotency key per submission (a double-click returns the same payment) |
| Approves | the Admin; or anyone the Admin gave "approve payments", except the recorder |
| On approval | RV voucher Dr Cash/Bank/bKash/Nagad, Cr savings 2101 / service 4111 / registration 4101 / late fee 4121; extra goes to advance 2111. Under the "lock prepaid months" policy, future months are created and paid at today's rate |
| On rejection | status only; nothing posted. Recorder gets a bell; the member gets an SMS and portal message with the reason |
| Reversal | needs "reverse payments", not the approver; reason required; posts a mirror voucher, undoes allocations and any advance applications that used this money |
| Where to track | Staff: Payments list and page (History). Member: portal **Receipts** / app payments, with the reason if rejected |
| Notifications | new → people who can approve; approved/rejected → recorder; reversed → recorder and approver; member → portal bell always, SMS on rejected/reversed (receipt SMS on approval) |

## 2. Dues, late fees and advance (automatic)

```mermaid
flowchart LR
    S[Scheduler 1st of month 00:30<br/>or accountant: Generate dues] --> G[Dues created<br/>one deposit + one service charge per share lot]
    G --> AA[Advance applied<br/>oldest due first]
    AA --> SMS[Dues SMS to members who still owe]
    D[Daily 01:00] --> LF[Late fees added<br/>after due day + grace days]
    LF --> AA
```

- Dues are generated month by month, never skipping a month, at most one month ahead. Each due copies the rate it was built from, so later rate changes never alter it.
- Nothing is posted when dues are created; income is recorded when a due is paid.
- Generating the same month twice creates nothing new (unique key per member, month and type).
- Late-fee waiver: the Admin, open unpaid late fee only, reason required.

## 3. Rate plan (prices)

```mermaid
flowchart LR
    D[Draft<br/>secretary/accountant/Admin] -->|Submit| P(Waiting for approval)
    P -->|Admin approves| A[Approved — applies from its month]
    P -->|Admin sends back with comment| D
    D -->|Admin cancels| X[Cancelled]
    A -->|replaced by a newer approved plan for the same month, if unused| S[Superseded]
```

- One approval by the Admin. If configured, a passed resolution must be linked. A plan that already had one of the two old signatures keeps it and needs only the Admin.
- A plan may only start in a month that has no dues yet. **Retroactive corrections are switched off** until designed properly (decided 2026-10-11).
- On approval: under the "difference" registration-fee policy, top-up registration dues are created for existing shares.
- Notifications: submitted → the Admin; approved/sent back → drafter.

## 4. Member self-registration

```mermaid
flowchart LR
    I[Secretary invites mobile number] --> F[Applicant fills the form<br/>app or portal]
    F -->|Submit| S1(Waiting for the Admin)
    S1 -->|approve: shares + start month| M[Member created<br/>member no., shares, registration fee due]
    S1 -->|send back with reason| RT[Returned for correction]
    RT -->|applicant corrects and resubmits| S1
    S1 -->|reject with reason| RJ[Rejected — sign-in blocked]
```

- One decision by the Admin finishes it, also for registrations submitted under the old approval order; earlier decisions stay in the history.
- Nobody decides their own registration.
- Notifications: submitted → the Admin (bell with link); returned → applicant SMS + portal bell; rejected → SMS; approved → welcome SMS + portal bell.
- If no Admin account is active, the History box says so ("nobody can approve this right now").

## 5. Expense

```mermaid
flowchart LR
    A[Cashier records expense] -->|bell to approvers| P(Waiting for approval)
    P -->|recorder cancels| C[Withdrawn]
    P -->|Admin rejects with reason| R[Rejected]
    P -->|Admin approves| AP[Approved<br/>payment voucher posted]
    AP -->|Admin reverses| RV[Reversed]
```

- Approval checks the paying account holds enough money ("insufficient funds" otherwise).
- Expenses at or above the large-expense limit (default ৳10,000) are approved only by the Admin, even if another role may approve expenses.
- Notifications: new → approvers; approved/rejected → recorder; reversed → recorder and approver.

## 6. Fund transfer (between cash, bank, bKash, Nagad)

Same shape as an expense: record → approve (contra voucher, any charge to 5104) or reject → reverse. The source must hold the amount plus charge; a reversal needs the destination to still hold it.

## 7. Manual voucher (journal draft)

```mermaid
flowchart LR
    D[Accountant prepares draft<br/>may be unbalanced] -->|bell to the Admin| W(Waiting to be checked and posted)
    W -->|someone edits| W
    W -->|Admin posts| P[Posted voucher<br/>numbered, immutable]
    W -->|deleted before posting| X[Deleted draft]
    P -->|journals.reverse, with reason| RV[Reversal voucher]
```

- Posting checks balance, open period, open fiscal year, account rules; register accounts (advances 2111, dividends 2201, exits 2301, investments 13xx) cannot be used in a manual voucher.
- Someone other than the Admin who is allowed to post never posts what they prepared or last edited.

## 8. Investment

record → approve (the Admin; resolution if configured; payment voucher to 13xx) or reject → while active: add investment (top-up: record → the Admin approves or rejects, or the recorder cancels; payment voucher to 13xx), record income, write down, close. A pending top-up cannot be approved once the investment is closed and blocks year-end preparation. **Reverse** (the Admin, with a reason): only while active and before any income, write-down or sale; top-ups first.

## 9. Member exit

```mermaid
flowchart LR
    R[Secretary requests exit<br/>month + reason + fee] -->|bell to approvers| P(Requested)
    P -->|cancel| C[Cancelled]
    P -->|Admin approves after the exit month ends| A[Approved<br/>dues after exit released, savings moved,<br/>what is owed settled, shares ended,<br/>settlement to 2301]
    A -->|bell to payers| W(Waiting for payout)
    W -->|accountant/president pays| PD[Paid out]
    PD -->|Admin reverses the payout| W
```

- Approval refuses while the member has payments waiting for approval, owes more than they hold, or has a share change planned after the exit month.
- **A payout made by mistake can be reversed** (by the Admin, with a reason): a mirror voucher returns the money to 2301 and the exit waits to be paid again. The settlement is not touched; the original payout and the reversal stay on record. An approval made by mistake cannot be undone yet (known gap).
- **Approving an exit ends all the member's shares from the next month; an exited member gets no dividend for that fiscal year or later** (decided 2026-10-11).

## 10. Year-end and dividends

```mermaid
flowchart LR
    W[Accountant runs the closing wizard<br/>all months but the last locked] --> D(Draft — waiting for approval)
    D -->|Admin approves| P[Posted<br/>closing + appropriation vouchers,<br/>dividend lines, year closed, next year opened]
    D -->|books changed since preparing| ST[Refused: prepare again]
    P --> S[Dividends paid in cash or credited to savings]
```

- Recalculates on approval; if the books changed, approval is refused ("prepare it again").
- Dividends are shared by share-months with the largest-remainder method; members whose exit is approved are left out.

## 11. Meetings and resolutions

Meeting: draft/scheduled → held (attendance and quorum snapshot) or cancelled. Resolution: proposed → passed/rejected (only at a held meeting with quorum) or withdrawn. Resolutions can be required before approving rate plans, investments, year-ends and exits (`SOMITI_REQUIRE_RESOLUTION_FOR`).

## 12. Bank statement import

Import a CSV (same file twice is refused) → lines matched automatically to book entries → staff match, unmatch or ignore the rest. Reconciliation never changes the books.

## 13. Fiscal years and periods

Open the next fiscal year (no gaps; 12 monthly periods). Lock months as they are finished; a locked month accepts no postings. A year with income or expenses is closed only through the year-end.

---

## What happens when something goes wrong

| Situation | What the user sees | What happened |
|---|---|---|
| Someone else acted first | "This payment is already approved — someone has already dealt with it. Refresh…" | nothing saved |
| Two people at the same moment | "Someone else was changing the same record… nothing was saved. Refresh…" + reference | nothing saved |
| Permission removed meanwhile | "You do not have permission… Nothing was saved…" | nothing saved |
| Database safety rule refused | "The books refused this change, so nothing was saved…" + reference | nothing saved; logged |
| Unexpected server error | panel: "Refresh the page and check whether your change was saved before trying again" | logged with reference |

See `error-resolution-guide.md` for every message.
