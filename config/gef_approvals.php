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

    // Step 9d, until the OFP confirms: an item waiting this many working days
    // for an approver is overdue. The inbox marks it and the digest lists it.
    'overdue_after_working_days' => 5,

    // The approvers' email digest, each working day when items wait, in
    // Nairobi time. The scheduler sends it; see README.DOCKER.md.
    'digest_at' => '07:00',

    // Days that aren't working days besides Saturdays and Sundays, separated
    // by commas: "12-25" for every year, "2027-03-26" for one year only.
    // Kenya's public holidays aren't built in, because some move each year.
    'holidays' => env('GEF_APPROVALS_HOLIDAYS', ''),
];
