# Changelog — BH Tickets

Newest first, one short entry per release. The full detail of each change is in git.

1.2.0 - Support tickets from the account page now email the same address as the Support box, with the customer's whole message, whoever wrote it. Replying to that email writes straight to the customer. When you answer on the ticket, the customer's email contains your answer instead of "take a look". A customer's reply is never missed because nobody was assigned. Our replies are readable on the account page (they were pale text on a pale box), and blank lines in messages show. New tests.

1.1.3 - Export/Erase Personal Data (wp-admin > Tools) now covers support tickets and their messages.

1.1.2 - Wording is now a BH_Props provider: changes made with `wp bh set` (or the future admin screen) apply on top of words.php.

1.1.1 - Admin-screen wording moved into `words.php`; output unchanged. Shorter comments.

1.1.0 - Support form and Support tab wording moved into `words.php` (`BHT_Words`), including ticket status names. Core now lists the plugin itself.

1.0.6 - The `[bht_support]` wrapper is a `<div>`, so the live theme's section padding doesn't apply to it.
1.0.5 - The Support form got its own stylesheet on the site's color tokens.
1.0.4 - New `[bht_support]` shortcode: the contact form for a Support page; guests' messages notify staff, members' become tickets.
1.0.3 - Fixed a long-failing Test Runner test for `for_user()`.
1.0.2 - Staff replies now reach the person (notification + email), closing a gap where tickets were one-way.
1.0.1 - Native PHP types across all files (PHPStan level 6 clean).
1.0.0 - First release: tickets opened from the account page, staff triage in wp-admin.
