# Moving your work from your computer (Local) to the live site

A guide for Billy. "Local" is the copy of the site on your computer (the Local app, at billyhume.local). "Live" is billyhume.net.

## The one rule

**Never replace the live site with your local copy.** That includes Local's Export zip, a migration plugin (All-in-One WP Migration, Duplicator, …), and uploading a database in Bluehost.

The live site holds things your computer doesn't: everyone's accounts, orders, payments, course progress, contest entries and votes. Replacing it puts back your computer's older copy, and anything that happened on live since is gone for good.

Instead, move **only the part you changed**, using the right route below.

## Which route for what

| What you changed | How it gets to live |
|---|---|
| **Code** (anything in the plugin folders, done with Claude) | **GitHub**: commit, push `dev`, then Update now on live. See "Code" below. |
| **Wording** (button labels, messages) | **Copy settings between sites** |
| **Design Suite** (colors, fonts, sizes, corner rounding, logo) | **Copy settings between sites** |
| **Sales Page course boxes** (price box text, pictures, testimonials, FAQ) | **Copy settings between sites** |
| **Text of courses and lessons that already exist on live** | **Copy settings between sites** |
| **Automatic.css settings** | Automatic.css's own **Export/Import**. See below. |
| **A new course or lesson, new steps, videos, downloads** | **Build it on live** in wp-admin → Courses. See below. |
| **Page layouts made in Etch** (home page, Sales Page layout, header, footer, Etch classes) | **Redo the change on live in Etch.** See below. |

## Before you start: make a backup of live

In Bluehost, make a backup of billyhume.net, or check that today's automatic backup exists. It's rarely needed, but it's your undo button if something goes wrong.

## Code

Code changes travel through GitHub, never by copying files.

1. Ask Claude on your computer to **commit and push dev**.
2. On live: **Site Tools → Debug Tools → GitHub Updates → Check now → Update now**.
3. Purge the cache: black bar at the top → **Caching → Purge All**.

## Copy settings between sites

This covers wording, Design Suite, Sales Page boxes, and the text of courses and lessons.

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

## Automatic.css

1. On your computer: **Automatic CSS** in the left menu → its dashboard → **Export**. Save the file.
2. On live: the same place → **Import** → choose the file.
3. Purge the cache.

## New courses, lessons, videos and downloads

Build these straight on live, in wp-admin → **Courses**, the same way you did on your computer:
- **Videos:** both sites use the same Bunny video library, so pick the same video.
- **Downloads and pictures in steps:** upload them again on live.

Tip: create the course or lesson on live with the **same slug** (web address) as on your computer. Then **Copy settings between sites** can fill in its text for you afterwards.

## Etch page layouts

Etch keeps page layouts, templates, components and its classes in the site's database, and it has no export button. So:
- Make the same change **on live in Etch**, with your computer's version open beside it for reference.
- For big redesigns, it's often easier to design directly on live: Etch only publishes when you save.

## Sending your whole site to AJ (or Claude)

This is the one time to use **Local's Export**: when someone needs your complete local site to look at or fix something.

1. In the Local app, right-click **billyhume** → **Export**.
2. Leave the default options and save the `.zip`.
3. Send it privately, for example by a shared Google Drive or Dropbox link. Never post it publicly. It contains real customer accounts and your video-service keys.

Importing that zip is for another computer running Local, **never** for the live site.

## Quick checklist

- [ ] Backup of live made
- [ ] Code pushed and **Update now** done on live
- [ ] Settings file downloaded on your computer, uploaded on live, skipped list read
- [ ] Automatic.css imported (if changed)
- [ ] New courses/lessons built on live (if any)
- [ ] Etch changes redone on live (if any)
- [ ] Cache purged, home page, Sales Page, a lesson and checkout looked at, on your phone too
- [ ] **Site Tools → Debug Tools → Run all tests** all pass
