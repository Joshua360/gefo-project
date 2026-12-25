<?php

/*
| Approvals (F04, step 9; build plan D19). Anything the public would see waits
| for an OFP approver first.
*/

return [
    // UJ6, the four-eyes rule: nobody approves what they sent. Set
    // GEF_APPROVALS_FOUR_EYES=false only while the OFP has a single approver.
    // The rule still applies whenever two or more approvers are active, and
    // every self-approval is labelled in the audit log.
    'four_eyes' => env('GEF_APPROVALS_FOUR_EYES', true),
];
