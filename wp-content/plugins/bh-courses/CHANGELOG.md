# Changelog — BH Courses

Newest first. Recent releases have their own line; older ones are summarized. The full detail of each change is in git.

0.38.30 - Student Progress: "Last activity" and the "quiet for a while" flag (and its reminder) no longer run a few hours off.

0.38.29 - Sales Page: "Buy it as a gift" under the buy buttons, for visitors and for students who already have the course. It was only on the course's own page, which the Sales Page doesn't link to.

0.38.28 - Erase Personal Data now also removes course reviews, enrollments and completions; reviews are in the export too.

0.38.27 - Phones: a second tap closes a testimonial again and the row moves on. The tap also moved the focus to the box, which reopened it (found in Safari's engine at iPhone size).
  Also: "Start the course" in the order confirmed window is a green button; it showed as a plain underlined link.
0.38.26 - Continue skips lessons already finished. Rewatching part of a video after finishing the course left the button on "Continue" instead of "Review course", and mid-course it led back to a finished lesson. 2 new tests.
0.38.25 - After paying for a course, a window over My Courses confirms the order (order number, course, total), says the receipt was emailed and, for an account made at checkout, that a set-password email was sent too, with a Start the course button. Wording in words.php (thanks.*).
0.38.24 - Phones: tapping a testimonial opens it again. The row stops the moment a finger touches it, lifting opens that testimonial, and a second tap or a tap elsewhere closes it. Mouse hover on computers is unchanged.
0.38.23 - Safari (and DuckDuckGo on Macs): the Sales Page testimonials no longer race across and then leave a long empty gap on some computers. The row is now moved by the page itself each frame instead of a CSS animation (same speed setting, same pause on hover or tap), and each box has a fixed width.
0.38.20 - The cart panel shows the course's cart picture from Customize (not the store's product image, which is the logo).
0.38.19 - The Sales Page cart panel is now the real WooCommerce cart: Add to Cart puts the course in the cart and the panel shows what's really there, with Remove, and plus/minus for anything sold in more than one (future merch; a course stays at one). Check Out goes to the checkout with the cart as it is. Without WooCommerce or JavaScript the old buy link still works.
0.38.17 - The course card says "Continue" as soon as someone has watched part of any video, and Continue (also in the bottom bar) goes back to the lesson they were last watching. Getting a course no longer sends a second "You're in" email (the store's welcome email covers it); it stays in the site's notifications. 2 new tests.
0.38.16 - The footer on the Sales Page, course, lesson, Downloads, account and checkout pages shows support@ and feedback@; clicking one opens the Support box (words.php, footer.*).

0.38.12 - Course feedback is also emailed to support@billyhume.net (words.php, admin.feedback.email_to), and replying writes to the student. Site notifications are unchanged. 1 new test.

0.38.11 - Sales Page video: starts silent from the beginning on every visit, plays once, and has a "Play with sound" button (top right) that starts it over with sound and fades away. When it ends, a still card with the course logo covers the player's controls until you hover. Lessons keep their sound (Bunny carries "muted" from one video to the next).

0.38.5 - Lesson editor: chapter and overlay times are typed as minutes:seconds (7:28, or just 728) instead of total seconds, and "Pick in video" opens the Bunny video in a window to stop at the spot and use its time. The preview inside the editor plays again (Bunny was refusing it with a 403) and shows banners at their times. Overlays on Bunny videos show again after rewinding (they came up only once, and never after resuming past them). An overlay's text box grows with its text and can be dragged taller. An overlay with no text, or past the end of the video, now says so. Banners fit their text (with much less padding), can sit in any of nine spots and have a widest-allowed width, with a live preview on the video. 1 new test.

0.37.0 - Sales Page: the course text wraps around the video (or course picture) instead of staying in a left column; phones still show it full width on top. Customize → Sales Page → the course: Choose video opens a searchable list of the Bunny library (videos used in lessons are marked), or paste an ID, link or embed code; new Video size and Video shape choices (4:3 by default, or widescreen). 2 new tests.

0.36.0 - Courses and lessons in Match a Local export: lesson order, steps, downloads, course page and picture come over with their ids matched to the live site. The store link and instructor stay as live has them, and a price of 0 never replaces live's price; a real new price updates the store product too.

0.35.3 - Sales page settings brought over from a Local export find each course by its name, so links to the right course survive the move.

0.35.2 - Test fix: running the tests no longer marks the one-time "typed price becomes the course price" step as done, which left a course without its price if the tests ran first. No change on the site.

0.35.1 - Updating keeps a course on sale: a price typed in the Sales Page box in Customize (e.g. "$100.00") becomes the course's own price, once, when the course has none, and its store product is made. Checked on a copy of Billy's site. 2 new tests.

0.35.0 - One price, two places: the course price on the course edit screen and in Customize → Sales Page are the same setting, and changing either updates the store product. The Sales Page shows the launch offer (old price struck through, offers left). Buy buttons use their own link, so refreshing checkout no longer adds the course twice or blocks Place Order. Someone who already owns a course sees "Go to the course" instead of Buy Now. A failed quiz no longer ticks its step off on the page. The sidebar watch bar now moves as a single-video lesson plays, and the progress percent (sidebar and the "Continue" link in the bottom bar) updates as steps are done. 2 new tests.

0.34.0 - Sales Page buying works: Buy Now, Check Out, Pay with PayPal and More payment options now go to checkout with the course already in the cart (they landed on an empty cart). The price shows the course's real price unless one is typed in Customize. Free and supporter-only courses show "Go to the course" instead of a cart. The cart panel's quantity buttons are gone (a course is one per account). A PayPal payment link is used only while a course has no price, since it makes no order and can't open the course. 7 new tests for videos ticking themselves off at 95% and Resource steps shown under videos.

0.33.3 - Copy settings between sites: Sales Page course boxes (contents, description, purchase text, testimonials, pictures) are filed by course web address instead of this site's course number, so they land on the right course on another site. A box for a missing course, or from an older file, is skipped with a note. 4 new tests.

0.33.2 - Test fix: the words.php key check no longer flags the start of a numbered key (sales.faq1_q, sales.feature1_title) as missing. No change on the site.

0.33.1 - Wording: the locked-lesson message and the Sales Page's One-time Purchase and Lifetime Access text no longer promise "yours to keep"; access is for as long as the course is offered, matching the Terms.

0.33.0 - Sales Page: an "About Billy" bio box under the FAQ, with a round photo, the bio text and link buttons (Customize → Sales Page → About Billy). Copied between sites with the rest of the Sales Page, photo included.

0.32.9 - Course page and paywall show bh-monetization-woo's "Buy it as a gift" box under the Buy button (through the `bhm_gift_form` filter). Sales Page FAQ answers 1 and 3 match the Terms: no "own it forever"; lifetime access means for as long as the course is offered, with 60 days' notice before it's retired. FAQ answer 7 (refunds) no longer says "no questions asked".

0.32.8 - Lesson video blocks now list bunny_guid and r2_key, so rebuilding a lesson's content (Debug Tools repair, Studio save) no longer drops which Bunny/R2 video it plays.

0.32.7 - Copy settings between sites now also copies course and lesson TEXT (course titles, descriptions, Sales/Details text fields; lesson titles, excerpts and the text inside steps), matched by slug. Files, pictures and videos are never touched; a lesson whose steps differ between the sites keeps its own step text and is listed. Undo puts it all back.

0.32.6 - Downloads page: the top link reads "← Low End Theory Home" and, when you came from a lesson, "← Back To Lesson" sits under it; both a size bigger. Lessons: a download under a video reads "Additional content – {name}", smaller, non-bold and dimmer (no type/size line) so it doesn't look like the video title.

0.32.5 - Downloads page and zip: a lesson's download step whose file is also in the course Downloads box is listed once, not twice.

0.32.4 - Lessons: a PDF shown under a video gets a View button that opens it over the lesson in the browser's PDF viewer (phones open it in a new tab), with a smaller Download link beside it. The Downloads page is unchanged.

0.32.3 - Lessons: a Resource (download) step placed right after a video now shows under that video instead of as its own step, so it never holds up finishing the lesson. (Progress and step numbers use the steps as students see them.)

0.32.2 - Lessons sidebar: opening a lesson scrolls the lesson list (not the page) so the current lesson sits in the middle, instead of the list jumping back to the top.

0.32.1 - Lessons sidebar: finished lessons are a little brighter than unwatched ones (new Customize slider "Finished lesson brightness", default 6%), still below the current lesson.

0.32.0 - Lessons sidebar: a small bar under each started, unfinished lesson shows roughly how much of its video has been watched (furthest point reached). Lesson videos with no watch threshold now report progress about every 5% and tick themselves off at 95% (BHC_Progress::AUTO_COMPLETE_PERCENT). Resuming a video starts 5 seconds before where it was left (My Notes times stay exact).

0.31.10 - Course page Send feedback box: friendlier line under the heading.

0.31.9 - Sales Page FAQ: opening a question closes the one that was open (one answer at a time).

0.31.8 - Course page: the Downloads button moved from above the Lessons heading to below the lessons list.

0.31.7 - Course page: half the space above and below the course logo (box padding 36px to 18px, gap under it 12px to 6px).

0.31.6 - My Courses card uses the new course-logo-low-end-theory-card.png (Billy's 16:9-ish logo), edge to edge with no extra padding.

0.31.5 - Account → My Courses: the course card shows the course logo instead of the photo (course-logo-<slug>-card.png if there is one, else the main logo; no title under it) and no Downloads link.

0.31.4 - Account → My Notes is more compact: each note is one line (time code, note, date) with tighter spacing; on phones the time and date sit above the note.

0.31.3 - Course edit → Downloads box: each file's name and "Shows with" fields have visible labels and stack on their own lines when the box is narrow (side column).

0.31.2 - Course description picture captions (editor's Caption field) show small and centred under the picture, wrap with it when aligned, and enlarge the picture when clicked.

0.31.1 - Course description pictures follow the editor's Align left/right/center (text wraps around them on computers; stacked full width on phones). Alignment is carried in data-bhc-align so it survives Etch on the live site.

0.31.0 - Course page: a picture in the description that links to its full-size file opens enlarged over the page (click/tap anywhere, ✕ or Esc closes). Thumbnail gets a border that lights up on hover.

0.30.3 - Lesson notes: Save button has a 2px lighter border (styled by data selector so it holds on the live site, where Etch blanks classes).

0.30.2 - Lesson page: no "Step 1 of 1" counter or lone step dot when a lesson has a single step (they still show for lessons with several steps).

0.30.1 - Course page: no "12 lessons" / duration note ("Forever") under the logo; the star rating still shows once there are reviews.

0.30.0 - Course edit screen: the description editor gets the Font, Size (relative) and Line spacing menus from the Customize text boxes (new BHC_Course_Editor; only that box, not lessons/pages/posts). The course page and Sales Page load the fonts the description uses.

0.29.1 - Sales Page "What's in it?" box: 2px lighter border, turning the Buy Now color on hover, so it reads as clickable.

0.29.0 - Sales Page: Page width slider (Customize -> Sales Page -> Course boxes, 1000-1600px, default 1600). Course title and Buy Now centred over the text column at any width. The top bar and footer follow it on the Sales Page only (body class bhc-sales-page-body); lesson pages stay 1200px. The course-site footer (copyright and links) now actually shows: it is marked data-bh-keep so core no longer hides it with the theme footer.

0.28.1 - Sales Page "What's in it?": each chapter's description opens and closes on its own (click the title; one open at a time) instead of all showing at once.

0.28.0 - Sales Page loads the fonts picked with the text boxes' new Font menu (only those used; all of them while editing in Customize).

0.27.1 - Lesson page: the "← Course Home" link is 17px (1 bigger than the sidebar's Lessons heading, which is unchanged). My Notes course logo 216px wide (was 240).

0.27.0 - Course page: a course with a logo shows it at the top instead of the cover photo and title (the photo stays saved as the featured image). The difficulty tag (e.g. "Advanced") no longer shows on the course page or course cards; the setting is still on the course edit screen.

0.26.2 - Billy's corrected bar logo (V2, 907x211) replaces course-logo-low-end-theory-nav.png.

0.26.1 - Billy's bar version of the Low End Theory logo (no tagline) ships as course-logo-low-end-theory-nav.png; used in the top bar and as the course heading on My Notes, now 240px wide (was 320).

0.26.0 - The course logo shows in the top bar on the course's lessons and its Downloads page, linking to the course (not on the Sales Page or course page). On Account -> My Notes it replaces each course's name above its notes instead. A bar-only version can be added as assets/img/course-logo-<slug>-nav.png; until then the main logo is used.

0.25.0 - Sales Page course boxes can show a logo instead of the title text: Billy's Low End Theory logo ships as assets/img/course-logo-low-end-theory.png (any course with a course-logo-<slug>.png gets one), replaceable per course with Customize -> Title logo; width slider under Course boxes. The logo's alt text is the course name, so the heading still reads as text. Title logos are included in Copy settings between sites.

0.24.4 - Jump-to links land 24px below the top (beats Automatic.css's [id] scroll offset).

0.24.3 - Each Sales Page course box has a jump-to address (/courses/#<course-slug>, e.g. #low-end-theory), shown in its Customize section, for short course domains to redirect to.

0.24.2 - "See all my notes" button sized like Next Lesson: fits its text, same padding and height.

0.24.1 - My Notes tab uses a pencil icon; the lesson's "See all my notes" link is a solid green button like the sidebar's Downloads.

0.24.0 - Account page "My Notes" tab: every note the student has written, grouped by course and lesson (course order), each with its date; a bookmarked note's time opens the lesson at that moment (?bhc_seek=step-seconds, used as the resume point). The lesson notes box links to it ("See all my notes"), and the tab has Download as PDF (FPDF, the student's own notes only, nonce-checked).

0.23.1 - FAQ answers in white, bold.

0.23.0 - Sales Page FAQ under all the course boxes: a ? in a circle beside each question, click to open the answer (native <details>). Billy's nine questions ship in words.php as the default; Customize -> Sales Page -> FAQ edits, reorders, adds or removes them with live preview. Included in Copy settings between sites.

0.22.6 - Testimonial boxes back to three lines, with the name right under the text: Automatic.css's flex column and caption margin on a <figure> with a <blockquote> removed.

0.22.5 - Testimonial boxes show one line (two fewer) and always have a darker green border (new border color picker); hover lightens it.

0.22.4 - Opened testimonial no longer shows an empty white block (Automatic.css styles a <blockquote> outside a <figure>; reset inside the pop-up).

0.22.3 - Opened testimonial lies over its box at the same width with the bottoms lined up (grows upward); testimonial box background and text colors in Customize -> Course boxes.

0.22.2 - Testimonials no longer stretch the course box past the page (grid items min-width 0), and the drift loops without a hitch (spacing as each box's margin, so two runs are exactly half the track).

0.22.1 - The testimonial pop-up opens above the box unless the window has no room there.

0.22.0 - Sales Page testimonials at the end of each course box: boxes drift slowly across in an endless loop (repeated so it never jumps), showing the first lines; hover, keyboard focus or a tap pauses the row and shows the whole testimonial. Edited per course in Customize as a list (name, who they are, text) with live preview; drift speed slider under Course boxes. No drift with reduced motion (the row scrolls instead). Included in Copy settings between sites.

0.21.2 - The Sales Page settings (and its logo, purchase, cart and icon pictures) are included in Debug Tools -> Copy settings between sites.

0.21.1 - Billy's own icons (One-time Purchase, Lifetime Access, Money-Back Guarantee) ship in the plugin as the default three icons, replacing the placeholder SVGs.

0.21.0 - Sales Page: three icons under the purchase area (One-time Purchase, Lifetime Access, 7-Day Money-Back Guarantee), each with an uploadable icon (built-in SVG until then), title and short text; side by side, stacked on phones. Editable per course in Customize, plus an icon size slider under Course boxes.

0.20.5 - Sales Page "Already purchased? Log in here" opens the styled Account login (then back to the course) instead of wp-login.php, so its "Forgot your password?" leads to the styled reset page.

0.20.4 - Cart panel quantity stepper (1 to 10): the line price and estimated total multiply the typed price by the quantity (ready for physical products). The real cart quantity comes with the WooCommerce product.

0.20.3 - Cart panel: "Taxes, discounts and shipping calculated at checkout." under the estimated total (`cart.note`).

0.20.2 - Sales Page purchase heading 29px, weight 800.

0.20.1 - Sales Page purchase buttons stacked: Add to Cart, Pay with PayPal under it, More payment options under that.

0.20.0 - Sales Page purchase area under each course: picture, heading, price (own color and size), rich text, Add to Cart (opens a right-side cart panel: picture, Qty 1, price, estimated total, Check Out), Pay with PayPal (opens a PayPal link in a small window, or checkout), More payment options and an "Already purchased? Log in here" line. All editable in the course's Customize section; no real cart until the WooCommerce product exists.

0.19.3 - Sales Page: table of contents descriptions 16px; Buy Now text 18px in a shorter button of the same width.

0.19.2 - Sales Page: table of contents without list numbers, and opened it spans the whole course box; Buy Now centred under the title with its own button and text colors; adjustable accent glow around each course box.

0.19.1 - Sales Page in Customize: typing in the description, table of contents, Buy Now link or copyright line updates the preview in place instead of reloading it on every keystroke (`sales-preview.ts`).

0.19.0 - The /courses page is now the Sales Page (`BHC_Sales_Page`): every course in its own framed box with title, Buy Now, description, an expandable table of contents and an autoplaying Bunny trailer (4:3). Customize -> Sales Page edits it: top bar logo and the Contests link, course box look, each course's trailer, Buy Now link, description and contents, and a footer (copyright, refund, privacy and terms pages) shown on every course-site page.

0.18.11 - The lesson sidebar's Downloads button matches the course page: solid accent (green), full width, keeping its arrow.

0.18.10 - Course page: the progress bar sits under the "Lessons" heading (21px, a point above the other section headings); the Downloads button is a solid accent (green) button without the arrow (`render_link()` takes `$arrow`).

0.18.9 - Course page: no "All courses" back link and no Continue button in the header; Downloads now sits under the description, above the progress bar, and the lesson list has a "Lessons" heading (`course.lessons_heading`).

0.18.8 - The current lesson's row is brighter than the others (new "Current lesson brightness" slider under Customize -> Lesson page -> Lesson list), and stays at full brightness when that lesson is already finished.

0.18.7 - My Notes: separate "Saved notes text size" slider (the old one now sizes only the writing box); the green time code is 1px smaller and sits on its own line with the note text under it.

0.18.6 - My Notes instructions are one piece of wording (`notes.instructions`, replacing `notes.private` and `notes.bookmark_hint`), shown on every lesson, with Billy's three-line text as the default. One Instructions box in Customize.

0.18.5 - My Notes instructions keep line breaks typed in Customize (Enter starts a new line).

0.18.4 - Wide screens (1200px+, notes beside the lesson): the strip with the "← Course Home" link widens with the lesson layout, so the link stays centred over the sidebar.

0.18.3 - Lesson sidebar: the "Lessons" label is 16px and indented 12px; on wider screens the "← Course Home" link is centred over the sidebar.

0.18.2 - Lesson pages: the link above the sidebar reads "← <course> Home", and the duplicate course-name link inside the sidebar is now a plain "Lessons" label (new words `lesson.back_to_course`, `lesson.sidebar_heading`).

0.18.1 - The "Lesson row text size" slider now changes the lesson titles in the lesson sidebar (the course page list's fixed 15px was overriding it).

0.18.0 - Customize has a "Lesson page" panel: Lesson list, Video & captions, My Notes and Progress bar, each saying what it changes. My Notes gets heading, instructions and note text sizes, corner rounding and padding, plus its wording (heading, instructions, writing-box hint, bookmark label, Save button). The notes instructions and bookmark label are wrapped in data-* spans for the live preview.

0.17.4 - The lesson sidebar's Downloads link is an outlined accent button with room around it (it showed in the browser's default blue, against the sidebar's edge).

0.17.3 - The course list's Access column shows every way in: the tier or benefit gate and the one-time purchase price (paid courses showed "Open").

0.17.2 - Wording is now a BH_Props provider: changes made with `wp bh set` (or the future admin screen) apply on top of words.php.

0.17.1 - Admin-screen wording (course, lesson and progress screens, sessions, Bunny tools) moved into `words.php`; output unchanged. Only non-admin words are sent to the browser. PHPStan fixes, shorter comments, CSS formatting and a condensed changelog.

0.17.0 - Every button label, heading and message students see moved into `words.php` (about 210 entries, grouped by screen), read through `BHC_Words` in PHP and `bhcWord()` in the browser. Wording unchanged. A test fails if a key is missing.

0.16.57 - Fix: course progress could read over 100% after lessons were shortened; boxes use `<div>` so the live theme's section padding doesn't apply.
0.16.56 - Clear message when a lesson page was left open too long; confirm before deleting a note; guest receipt guidance.
0.16.55 - Security: a course sold by price alone was open to any logged-in account. Downloads overhaul, video hardening, layout balance.
0.16.50 - Student walkthroughs round 2: notes sidebar, no dead ends, clearer access messages, accessible video overlays.
0.16.40–0.16.46 - Billy's "Low End Theory" requirements: sales pages, downloads per course and lesson, private notes with video bookmarks, resume where you left off, credits, private feedback, gift access and launch coupons through WooCommerce.
0.16.29–0.16.39 - Course card, lesson sidebar and lesson sizes are editable live in the Design Suite; inline editor CSS moved into files.
0.16.11–0.16.28 - Lesson video sizing, Bunny Stream player wiring (chapters, overlays, watch progress), survives the live theme stripping classes and the host page cache, list and progress styling.
0.16.0–0.16.10 - Lesson authoring cleanup: settings in the editor sidebar, an always-visible "+ Add a step" button, video source picker in plain view; front-end motion and interaction states.

## Earlier history, in brief

- 0.12–0.15: lesson-editor design pass; private video sources (signed R2, Bunny Stream) with in-editor upload; catalog rendered through the theme; watch-gate restyle.
- 0.9–0.11: YouTube-style video chapters on the seek bar, in-video question overlays, and watch-progress completion, working for uploads, YouTube, Vimeo and Bunny.
- 0.5–0.8: annotation completion tracking, course-authoring UX pass, block API fixes.
- 0.4.66–0.4.86: one-time course purchase (Billy's request), 1:1 session booking, Cloudflare Stream video steps, SEO fixes, TypeScript conversion, PHPStan level 6 clean, dead-code sweep, a fuller demo course seed.
- 0.4.25–0.4.38: course duplication as a template, schema.org data, Metrics widgets, callout / checklist / chord chart / audio A-B step types, course hero pages, cross-course mastery and achievements.
- 0.3–0.4.15: lessons built from blocks; quiz answer storage; certificates; real video progress tracking; shortcode-to-block conversion.
- Before 0.3: courses of ordered multistep lessons (text, image, quiz) with per-student progress and drip release.
