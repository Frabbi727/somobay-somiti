<?php

declare(strict_types=1);

/*
| The "History" of a record: each step that happened, and who is needed next.
*/

return [
    'heading' => 'History',
    'entered' => 'Entered',
    'approved' => 'Approved and recorded in the books',
    'rejected' => 'Rejected',
    'cancelled' => 'Withdrawn by the person who entered it',
    'reversed' => 'Reversed',
    'self_decided' => 'Entered and approved by the same Admin',
    'self_reversed' => 'Approved and reversed by the same Admin',
    'status' => 'Status: :status',
    'waiting_for' => 'Waiting for approval by: :names',
    'waiting_payout' => 'Waiting to be paid out by: :names',
    'nobody_can_act' => 'Waiting — but nobody can approve this right now. Ask the Admin.',
    'exit_requested' => 'Exit requested',
    'exit_approved' => 'Settlement approved',
    'exit_paid' => 'Paid out',
    'cancelled_exit' => 'Exit request cancelled',
    'drafted' => 'Drafted',
    'submitted' => 'Submitted for approval',
    'approval_by' => 'Approval by the :role',
    'returned_by' => 'Sent back by the :role',
    'plan_approved' => 'Approved — applies from :month',
    'plan_cancelled' => 'Cancelled',
    'prepared' => 'Prepared',
    'posted' => 'Posted to the books',
];
