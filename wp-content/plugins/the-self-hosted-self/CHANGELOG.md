# Changelog — Site Core (the-self-hosted-self)

Newest first. Recent releases have their own line; older ones are summarized. The full detail of each change is in git.

3.34.2 - Times are right in the error log ("5 hours ago" for something that just happened) and in the notifications list. Stored times use three different clocks and some were compared with the wrong one; the new `OUS_Clock` converts them, and other plugins use it too. 4 new tests.

3.34.1 - Security: a new password (changed on the Profile page, reset by email or set by staff) now cancels an email-change link that hasn't been clicked yet. Before, someone who knew the old password could still move the account to their own address for 48 hours. Fix: "Email confirmed" and the welcome message after signing up never appeared, because they ran before the pop-up script had loaded. 2 new tests.

3.34.0 - Account → Profile: members can change their screen name, their username and email under "Sign-in details", and their password under "Change password" (changing the email or password asks for the current password, and that box only appears once the email is changed; a new email takes over once its link is clicked). Works for accounts made at checkout and by gift. These sit below the sign-in boxes, with a note that avatar, banner, bio and social names (Discord, Twitch, YouTube and now Instagram) are for upcoming contests. Banner and Bio each have a "Hide from other people" checkbox. "Real name" is gone from this page: the contest entry form asks for it itself, and what people already entered is kept. A username can no longer be someone else's email address. Wording in words.php (account.*).

3.33.1 - Export/Erase Personal Data now covers the activity log; erasing also clears notifications.

3.33.0 - Saved pages (WP Super Cache) are cleared automatically after a plugin update or a change to the Sales Page, colors, wording or Etch styles, so visitors see it straight away.

3.32.9 - Code checker (PHPStan) warnings about the Support link in the top bar cleared; nothing changes on the site.

3.32.8 - The site's own emails (course notices, the Support box) come from "Billy Hume" at support@billyhume.net instead of "WordPress". WooCommerce's emails already set their own sender and are unchanged (words.php: mail.from_name, mail.from_email). 1 new test.
3.32.7 - "Run due jobs now" in Debug Tools runs the waiting background jobs straight away. It only looked in the backup job list, which is empty when Action Scheduler is in use, so it did nothing; that is also why GitHub Updates' "Check now" still showed no new version on live. 1 new test.

3.32.6 - Visitors' pages can be cached again: the pop-up message cookie (bhcore_toast_sid) was set on every page for anyone not logged in, and the host's page cache skips any page that sets a cookie, so every visit hit PHP and the database. It's now set only when a message is actually queued. 2 new tests.

3.32.5 - Running the tests no longer notifies or emails real people. On live, the Support messages test ticket sent the admins a "New support ticket: Suite: cannot access course" notification and email on every run. While tests run, only made-up test accounts get notifications and no email leaves the site. 2 new tests.

3.32.4 - GitHub Updates' "Check now" works on the live site: the Job Queue's "Run due jobs now" is no longer blocked there, so the check actually runs and new versions show up. 1 new test.

3.32.3 - The error log saves a repeated WordPress warning once an hour instead of on every page load. On live a WooCommerce add-on raised 8 warnings per request, each one a database write. 1 new test.

3.32.2 - Match a Local export drops an old host staging folder from addresses (/staging/9240/...), which had broken the Optima heading font on live. One test now accepts how newer WordPress strips scripts.

3.32.1 - Support box: "Support" in the top bar opens a small form (name, email, what's the problem, Send) over the page instead of the empty supporter tiers page. It emails support@billyhume.net, replies go to the person who wrote, and administrators get a copy in their notifications. Robot trap and 5 messages an hour per visitor. Wording in words.php (support_box.*). 3 new tests.

3.31.1 - Temporary redirects are no longer remembered by browsers (the live host kept them for 8 hours). An account tab opened while logged out, such as Notifications, kept bouncing back after logging in; a second click on Buy Now could have reached checkout without the course in the cart.

3.31.0 - Match a Local export brings courses and lessons too (through a hook other plugins can use), with every file they point at: PDFs, downloads, step pictures and audio, copied in a stream so big files are fine. Undo now also puts back lesson steps. Settings stored in a different order no longer show as Changed, and lists are in number order.

3.30.0 - New: Debug Tools → Match a Local export. Upload the zip from the Local app's Export, see which design settings, Etch styles, components, templates and pages differ, tick the ones to bring over, apply, and Undo if needed. Accounts, orders and progress are never read from the zip, and the zip is deleted afterwards.

3.29.10 - Bottom bar links can carry a key, so a page can update them in place (courses use it to keep the "Continue" percent current).

3.29.9 - Code tidy: type notes in Copy settings between sites and the EU news opt-in (no change in behavior).

3.29.8 - Copy settings between sites: the Design Suite site logo now travels with its picture (it went as a bare number and pointed at the wrong picture or nothing). Pictures that text points at by address, such as one inside a course description, are included in the file and written to the same place on the other site. Sources can swap post numbers for names on the way out and back (export_map / import_map).

3.29.7 - Search tags: when Rank Math is on, pages it already describes (like a course's own page) no longer get a second description, canonical and social-share tags from BH_SEO; the Course/Event/Person schema is still added. Contest and profile pages are unchanged.

3.29.6 - My Courses: the Start / Continue / Review link on each course card is now a button, centered on the card.

3.29.5 - Email opt-in for Europe: sign-up shows an empty "Send me news" box on European time zones; the answer is saved on the account (OUS_MarketingConsent) before the mailing-list sync runs. Other visitors see no box and are added as before.

3.29.4 - Privacy: the "bh_cid" visitor ID cookie is off (and erased from browsers that have it) until a cookie banner exists; the bh_identity_cookie_enabled filter turns it back on.

3.29.3 - Account area: the referral code on the "Refer a Friend" tab is shown as a large boxed code.

3.29.2 - Copy settings between sites: plugins can add data that isn't a single option (export/import/restore callbacks), with notes in the result and Undo support; the intro now mentions course and lesson text.

3.29.1 - Account pages are wider: content area up to 1020px (was 820), whole page up to 1320px (was 1120).

3.29.0 - BHY_Style::editor_size_menu() and editor_line_spacing(): the text-tool size and spacing lists, shared so other editors (bh-courses' course screen) match the Customize text boxes. New editor-menu-labels.js: on unstyled text the Font and Size menus read "Site font" / "Normal" instead of the edit box's own default (Georgia, 12pt).

3.28.1 - Course pages: a footer marked data-bh-keep is no longer hidden with the theme's footer (bh-courses' course-site footer was never showing).

3.28.0 - Customizer text boxes get a Font menu: "Site font" plus the Design Suite's curated Google fonts, shown in the box as you edit. Line spacing gains Snug (1.3). The size menu is relative to the page's text (Small 85% to Huge 200%; Normal undoes it) instead of fixed px, so sized text scales on phones. BHY_Style::editor_font_menu() and fonts_url_for_text() let a page load the fonts its text uses.

3.27.1 - Top bar: whatever fills the extra slot (e.g. a course logo) sits centered in the bar; on phones the links wrap to a row beneath.

3.27.0 - Top bar: a slot after the home link that plugins can fill (bh_eco_nav_extra), with a Course logo height setting (default 40px).

3.26.1 - Account page icons: Lucide pencil for dashicons-edit (bh-courses' My Notes tab), instead of a filled square.

3.26.0 - Debug Tools -> Copy settings between sites (`OUS_Settings_Transfer`, shown without developer mode, allowed on the live site): download the settings kept in the database (wording changes, Design Suite, and anything plugins add through `bh_settings_transfer`) together with the pictures they use, and upload that file on another site. Pictures are added to its Media Library and re-linked; strings are cleaned on import; one Undo restores the previous values.

3.25.0 - WooCommerce's password reset pages (/my-account/lost-password/: ask, email sent, new password) match the Account login: course-site top bar and footer instead of the theme's, a centred card with the site name, "Reset your password" and a "Back to log in" link (`account-reset.css`).

3.24.2 - Line spacing "Tight" is 1.0.

3.24.1 - Customizer text editor: a Formats -> Line spacing menu (Tight 1.0, Normal 1.6, Relaxed 1.9, Double 2.2) for the paragraphs under the cursor or selection.

3.24.0 - New Customizer controls: an editable list (`BHY_Customize_List_Control`: rows with Add / Remove / Move up / Move down, stored as JSON) and a small word processor (`BHY_Customize_Richtext_Control`: WordPress's editor with text sizes and colors). The top bar on standalone pages is a Design Suite component (`eco_nav`: background color, logo height) and takes a logo through the `bh_eco_nav_brand` filter.

3.23.1 - Standalone surfaces (course, lesson, contest and account pages) no longer build the theme's header and footer, which were only hidden by CSS; the footer's social icons cost time on every course page.

3.23.0 - Customizer page areas: a plugin can register an area (`bhy_style_areas`) that gets its own top-level panel, and components can name their `area`, a plain `description` and `words` (BH_Props text properties edited in the same section, previewed live and saved through BH_Props with its checks and audit log). Sliders and fonts can join a component's section (`section`). Opening an area moves the preview to its page; opening a section outlines what it changes. The jump-to-section script moved from an inline PHP string into `customizer-controls.ts`. New `BH_Props::validate()`.

3.22.3 - The Design Suite is a second BH_Props provider (`style`): global colors, fonts, scales and every plugin's component tokens (56 today) can be listed and changed with `wp bh`, REST or Debug Tools, e.g. `wp bh set style:radius 16`. Values stay in the same bhy_style_settings option the Design Suite page and Customizer use, and are checked by type (colors, number limits, font list, on/off). Providers can now keep their own storage (current/write/validate/meta). The Debug Tools inspector is editable: click a property, change it, Save or Back to default; the same checks apply. 8 new tests.

3.22.2 - New BH_Props: a property registry where code files (each words.php) are the defaults and changes are stored as overrides, made only through commands: `wp bh providers|list|get|set|reset|export|import|bake`, the same over REST (bh/v1/props) for a future admin screen, and a read-only inspector in Debug Tools → Properties. Placeholders are checked, HTML is limited to safe inline tags, and every change is audit-logged. Tested end to end with WP-CLI on a lesson page.

3.22.1 - GitHub Updates can read a private repository: paste a read-only fine-grained token in Debug Tools → GitHub Updates (or define BH_GITHUB_TOKEN); without one it works as before. Every admin-screen label and message moved into `words.php` (512 entries, grouped by screen; output unchanged, checked by diffing 32 pages before and after). Browser pages receive only the non-admin words (`for_browser()`). Fixed every PHPStan finding (types and three always-true checks), condensed long comments, expanded one-line CSS blocks so stylelint is clean, and condensed the changelog.

3.22.0 - Rescoped to Billy's site. The admin menu is now **Site Tools**, listing the site's own plugins with status, version and update state. Removed the multi-plugin installer, "Install & Activate Everything", the setup wizard, the cross-plugin banner, the bundled plugin zips and their freshness panel, DMCA notices, the Storybook panel, the feedback reviewer role and the live-streaming steps of Media & CDN Setup. GitHub Updates registers plugins marked `github` (older peers marked `bundled_zip` keep updating). Account-page wording moved into `words.php` (`OUS_Words`).

3.21.55 - User bar labels shrink with an ellipsis instead of wrapping on phones.
3.21.51–3.21.53 - Account page: choose which tab opens first; the wallet chip only shows with money in it; members aren't bounced from front-end form posts.
3.21.47–3.21.50 - Security fix in the codebase-docs snippet endpoint; removed Timber/Twig (390 vendored files); dead-code pass; admin screens share one page layout.
3.21.43–3.21.46 - Large CSS blocks moved out of PHP into stylesheets; sign-up/login hardening; retired unused parts of the element system.
3.21.30–3.21.42 - Design Suite in the Customizer: grouped component tokens, a font extension point, a context-aware color system with contrast audit, click-to-select and right-click picking on the live page, and a visual Custom CSS rule editor.
3.21.0–3.21.29 - Standalone page chrome for course and contest pages; member account hardening; public profile pages hidden; Bunny player sizing.

## Earlier history, in brief

- 3.20: GitHub Updates (install plugin updates from the `dev` branch in wp-admin); account page polish and mobile pass; "logs in but stays on the login page" fix.
- 3.13–3.19: systematic front-end audits; ecosystem pages use the host theme's typeface; block-editor canvas sizing fix.
- 3.10: contrast fixes found by measuring; Streamline Moderne / Googie design direction and font choices; in-context help tooltips; first PHPStan run and dead-code sweep; TypeScript conversion; Cloudflare Stream as an optional video layer.
- 3.4–3.9: role assignment (Instructor, Designer, CRM Manager); Metrics dashboard; share cards; real Action Scheduler for background jobs; the Design Suite library and inspector; Debug Tools logging depth; `/account/` rewrite healing.
- Before 3.4: shared accounts and the account page, design tokens, notifications, jobs, the debug log and Test Runner, and the plugin dashboard.
