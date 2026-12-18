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
| **Text of courses and lessons that already exist on live** | **Copy settings between sites** |
| **A new course or lesson, new steps, videos, downloads** | **Build it on live** in wp-admin → Courses. See below. |

## Before you start: make a backup of live

In Bluehost, make a backup of billyhume.net, or check that today's automatic backup exists. It's rarely needed, but it's your undo button if something goes wrong.

## Code

Code changes travel through GitHub, never by copying files.

1. Ask Claude on your computer to **commit and push dev**.
2. On live: **Site Tools → Debug Tools → GitHub Updates → Check now → Update now**.
3. Purge the cache: black bar at the top → **Caching → Purge All**.

## Match a Local export

The easy way to bring your design and Etch work across: one zip, then tick what you want.

**On your computer:** in the Local app, right-click **billyhume** → **Export** → save the `.zip` (default options).

**On the live site (billyhume.net):**
1. Do the **Code** steps first, so live has the same version as your computer.
2. wp-admin → **Site Tools → Debug Tools → Match a Local export**.
3. Choose the zip and click **Upload zip**. It goes up in small pieces, so leave the page open until it finishes (a few minutes for a big site).
4. You get a list of everything it can bring over, each marked **New** (not on live yet), **Changed** (different on live) or **Same**. Tick what you want, or click **Tick everything new or changed**.
5. Click **Bring over what's ticked**. Pictures those pages use are copied too.
6. Purge the cache (**Caching → Purge All**) and look at the pages.
7. Doesn't look right? Click **Undo last zip** in the same section. It puts back what live had before.

**Good to know:**
- It never reads accounts, orders, payments, course progress or contest entries from the zip, so nothing that happened on live is lost.
- The zip is deleted from live as soon as you apply or click **Delete the upload** (and after a day if you forget), because it holds customer details.
- Courses and lessons aren't in the list: build those on live (below) and use **Copy settings between sites** for their text.

## Copy settings between sites

This covers wording, Design Suite, Sales Page boxes, and the text of courses and lessons. Use it for course and lesson text, or when you only changed wording and don't want to upload a big zip.

**On your computer (billyhume.local):**
1. wp-admin → **Site Tools → Debug Tools → Copy settings between sites**.
2. Click **Download settings file**. You get one `.json` file, with any pictures it uses included.

**On the live site (billyhume.net):**
1. Do the **Code** steps first, so live has the same version as your computer.
2. wp-admin → **Site Tools → Debug Tools → Copy settings between sites**.
3. Choose the file and click **Upload and apply**. It replaces live's wording, design and Sales Page boxes with yours.
4. Read the message it shows. It lists what was copied and anything it **skipped**, for example a lesson that doesn't exist on live yet.
5. Purge the cache (**Caching → Purge All**) and look at the pages.
6. Doesn't look right? Click **Undo last upload** in the same section, straight away. It goes back to how live was before the upload.

**What it won't do:**
- It won't create courses or lessons. It only updates the text of ones that exist on both sites, matched by their web address (slug). Create new ones on live first.
- It won't touch videos, files or pictures inside lesson steps.
- If a lesson's steps differ between the two sites (a step added or removed), it skips that lesson rather than mixing them.

## New courses, lessons, videos and downloads

Build these straight on live, in wp-admin → **Courses**, the same way you did on your computer:
- **Videos:** both sites use the same Bunny video library, so pick the same video.
- **Downloads and pictures in steps:** upload them again on live.

Tip: create the course or lesson on live with the **same slug** (web address) as on your computer. Then **Copy settings between sites** can fill in its text for you afterwards.

## Sending your whole site to AJ (or Claude)

The same Local Export zip is also how to send your complete local site to someone to look at or fix something. Send it privately, for example by a shared Google Drive or Dropbox link. Never post it publicly: it contains real customer accounts and your video-service keys.

## Quick checklist

- [ ] Backup of live made
- [ ] Code pushed and **Update now** done on live
- [ ] Local export uploaded to **Match a Local export** on live, changes ticked and applied
- [ ] Course and lesson text copied with **Copy settings between sites** (if changed)
- [ ] New courses/lessons built on live (if any)
- [ ] Cache purged, home page, Sales Page, a lesson and checkout looked at, on your phone too
- [ ] **Site Tools → Debug Tools → Run all tests** all pass
