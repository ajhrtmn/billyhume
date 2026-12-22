# Moving your work from your computer (Local) to the live site

A guide for Billy. "Local" is the copy of the site on your computer (the Local app, at billyhume.local). "Live" is billyhume.net.

## The one rule

**Never replace the live site with your local copy.** That means no migration plugin (All-in-One WP Migration, Duplicator, …), no uploading a database in Bluehost, and no "importing" Local's Export zip over live. (Uploading that zip to **Match a Local export** is different and safe: it only copies what you tick. See below.)

The live site holds things your computer doesn't: everyone's accounts, orders, payments, course progress, contest entries and votes. Replacing it puts back your computer's older copy, and anything that happened on live since is gone for good.

Instead, move **only the part you changed**, using the right route below.

## Which route for what

| What you changed | How it gets to live |
|---|---|
| **Code** (anything in the plugin folders, done with Claude) | **GitHub**: commit, push `dev`, then Update now on live. See "Code" below. |
| **Etch** (page layouts, components, templates, Etch classes and stylesheets) | **Match a Local export** |
| **Design Suite** (colors, fonts, sizes, corner rounding, logo) | **Match a Local export** (or Copy settings between sites) |
| **Automatic.css settings** | **Match a Local export** |
| **Wording** (button labels, messages) | **Match a Local export** (or Copy settings between sites) |
| **Sales Page course boxes** (price box text, pictures, testimonials, FAQ) | **Match a Local export** (or Copy settings between sites) |
| **Courses and lessons**, new or changed: steps, videos, quizzes, downloads and PDFs, lesson order | **Match a Local export** |

## Before you start: make a backup of live

In Bluehost, make a backup of billyhume.net, or check that today's automatic backup exists. It's rarely needed, but it's your undo button if something goes wrong.

## Code

Code changes travel through GitHub, never by copying files.

1. Ask Claude on your computer to **commit and push dev**.
2. On live: **Site Tools → Debug Tools → GitHub Updates → Check now → Update now**.
3. Purge the cache: **Settings → WP Super Cache → Delete Cache**.

## Match a Local export

The easy way to bring your design, Etch, course and lesson work across: one zip, then tick what you want.

**On your computer:** in the Local app, right-click **billyhume** → **Export** → save the `.zip` (default options).

**On the live site (billyhume.net):**
1. Do the **Code** steps first, so live has the same version as your computer.
2. wp-admin → **Site Tools → Debug Tools → Match a Local export**.
3. Choose the zip and click **Upload zip**. It goes up in small pieces, so leave the page open until it finishes (a few minutes for a big site).
4. You get a list of everything it can bring over, each marked **New** (not on live yet), **Changed** (different on live) or **Same**. Tick what you want, or click **Tick everything new or changed**.
5. Click **Bring over what's ticked**. Pictures, PDFs and other files those pages, courses and lessons use are copied too.
6. Purge the cache (**Settings → WP Super Cache → Delete Cache**) and look at the pages.
7. Doesn't look right? Click **Undo last zip** in the same section. It puts back what live had before.

**Good to know:**
- It never reads accounts, orders, payments, course progress or contest entries from the zip, so nothing that happened on live is lost.
- The zip is deleted from live as soon as you apply or click **Delete the upload** (and after a day if you forget), because it holds customer details.
- A new lesson needs its course: if the course isn't on live yet, tick it too (it tells you if you forget).
- Prices: a course's price comes over only if your computer has a real price set on the course. If it's blank there, live keeps its own price, so a course never stops being for sale by accident.
- Who teaches the course and its link to the shop stay as live has them.

## Copy settings between sites

A smaller alternative for wording, Design Suite, Sales Page boxes, and the text of courses and lessons, when you don't want to upload a big zip.

**On your computer (billyhume.local):**
1. wp-admin → **Site Tools → Debug Tools → Copy settings between sites**.
2. Click **Download settings file**. You get one `.json` file, with any pictures it uses included.

**On the live site (billyhume.net):**
1. Do the **Code** steps first, so live has the same version as your computer.
2. wp-admin → **Site Tools → Debug Tools → Copy settings between sites**.
3. Choose the file and click **Upload and apply**.
4. Read the message it shows. It lists what was copied and anything it **skipped**, for example a lesson that doesn't exist on live yet.
5. Purge the cache (**Settings → WP Super Cache → Delete Cache**) and look at the pages.
6. Doesn't look right? Click **Undo last upload** in the same section, straight away.

It only updates courses and lessons that already exist on live, and doesn't copy files. For new ones, or their files, use **Match a Local export**.

## Sending your whole site to AJ (or Claude)

The same Local Export zip is also how to send your complete local site to someone to look at or fix something. Send it privately, for example by a shared Google Drive or Dropbox link. Never post it publicly: it contains real customer accounts and your video-service keys.

## Quick checklist

- [ ] Backup of live made
- [ ] Code pushed and **Update now** done on live
- [ ] Local export uploaded to **Match a Local export** on live, changes ticked and applied
- [ ] Cache purged, home page, Sales Page, a lesson and checkout looked at, on your phone too
- [ ] **Site Tools → Debug Tools → Run all tests** all pass
