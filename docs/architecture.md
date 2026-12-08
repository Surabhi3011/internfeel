# InternFeel architecture

**Status:** approved for build, 25 October 2026
**Owners:** Surabhi Gupta, Arjit Raj
**Related:** [plan.md](plan.md) (scope, schedule, decisions) · [development.md](development.md) (how to build, test and deploy)

InternFeel is a fresh WordPress 7.1 site on PHP 8.5, hosted on the existing VaporHost cPanel plan. All custom behaviour lives in two pieces of code kept in GitHub: a custom theme for every page visitors and students see, and one plugin, `internfeel-core`, for accounts, submissions, verification, invites, badges, certificates and moderation. Nothing from the old WordPress install is reused except its exported content.

---

## 1. Why WordPress on VaporHost

| Option considered | Outcome |
| --- | --- |
| Next.js + Supabase on Vercel | Rejected: Vercel's free plan forbids sites that show ads, and it adds three new services to run. |
| Next.js on Cloudflare Workers | Rejected: the team prefers to stay on the hosting already paid for. |
| Node.js on VaporHost | Not possible: the cPanel plan has no "Setup Node.js App". |
| **Fresh WordPress on VaporHost** | **Chosen.** PHP 8.5 is available and fully supported by WordPress 7.1. Users, roles, comments, the admin panel, media and SEO come built in. |

The cost of this choice is that security becomes our job, which is covered in section 9.

---

## 2. System overview

```mermaid
flowchart LR
  V[Visitors] --> T
  S[Students] --> T
  A[Admins] --> WA

  subgraph VH[VaporHost cPanel · LiteSpeed · PHP 8.5]
    T[Custom theme<br/>public pages + student dashboard]
    P[internfeel-core plugin]
    WA[wp-admin<br/>review, verify, content]
    DB[(MySQL)]
    PF[/Private proof folder<br/>outside public_html/]
    UP[/wp-content/uploads/]
    T --> P
    WA --> P
    P --> DB
    P --> PF
    P --> UP
  end

  GH[GitHub<br/>Surabhi3011/internfeel] -- cPanel Git pull + deploy --> VH
  P -- password reset only --> MAIL[cPanel mail]
  T -- sign-in --> GG[Google OAuth]
  T -- ads, analytics --> GA[AdSense, GA4]
  T -. spam checks, after launch .-> CF[Cloudflare Turnstile]
  DNS[GoDaddy domain] --> VH
```

- **Students never open wp-admin.** Their dashboard is a page in the theme, backed by the plugin's REST endpoints.
- **Admins** (Surabhi and Arjit) use wp-admin for moderation, verification, listicles and content.
- **Every outside service is on a free plan:** Google sign-in, AdSense and GA4. A CAPTCHA (Cloudflare Turnstile) is deferred until after launch.
- **No notification emails.** Every update (review outcomes, verification, comments, invites) appears as a notification on the student's dashboard. The site sends one email only: WordPress's password-reset link, through the hosting's own mail.

---

## 3. Components

### 3.1 Custom theme: `wp-content/themes/internfeel`

A classic PHP theme with hand-written templates and no page builder. Design brief: keep the current logo and teal, and make it modern, clean and minimal.

| Template | Purpose |
| --- | --- |
| `front-page.php` | Home: hero search, filters, trust strip, listicle rows, how it works, invite banner |
| `single.php` | Experience page: key-facts box, story, ratings, referral credit, share buttons, comments, ad slots |
| `archive.php`, `search.php` | Filtered and searched results, with filters reflected in the URL |
| `taxonomy-if_master.php` | Organisation and programme hub pages |
| `single-if_list.php`, `archive-if_list.php` | Blog (the listicles until 11 November 2026) |
| `page-dashboard.php` | Student dashboard with tabs: My experiences, Comments, Invites, Profile |
| `page-signup.php`, `page-login.php` | Email-and-password sign-up and sign-in, Google button, forgotten-password link |
| `page-submit.php` | Four-step submission form |
| `page-join.php` | Invite landing page; sets the referral cookie |
| `page-verify.php` | Public certificate check |
| `header.php`, `footer.php` | Header and footer as specified in plan.md |
| `inc/ads.php` | Fixed AdSense slots and their rules |

Front-end JavaScript is plain ES modules with no build step. CSS uses custom properties for the design tokens (teal, neutrals, type scale, spacing).

### 3.2 Plugin: `wp-content/plugins/internfeel-core`

| Module | Responsibility |
| --- | --- |
| `Content` | Relabels posts as Experiences; registers the `if_master` taxonomy, the `if_list` post type and the `rejected` and `removed` statuses |
| `Fields` | Registers and validates every experience meta field; exposes the public ones to REST |
| `Auth` | Email-and-password sign-up and sign-in on theme pages, password reset, the student role, wp-admin lock-out, profile fields, under-18 flag |
| `Submit` | Submission and edit-once handling, drafts with autosave, server-side validation |
| `Verify` | Proof upload into private storage, a permission-checked download, admin decisions |
| `Invites` | Invite credits, single-use codes, the `/join` cookie, referral attribution |
| `Badges` | `verified_count` and badge rendering |
| `Certificates` | PDF generation (Dompdf), certificate numbers, QR verify page, revocation |
| `Views` | View counter endpoint and per-day cookie |
| `Comments` | Edit-once rule, reports, flagging |
| `Moderation` | Review queue screens, the moderation log table, the 24-hour SLA highlight |
| `Notify` | Dashboard notifications (the bell in the header and the dashboard list); no notification emails |
| `Import` | One-time importer for the exported legacy content |
| `Ambassadors` | The Campus Ambassador Program: seasons, ambassador links and attribution, applications, tiers and ambassador certificates, the ambassador dashboard, leaderboard and Wall of Fame, rewards and the wp-admin Ambassadors menu (section 5.9) |
| `Hardening` | Disables XML-RPC, closes the users REST route, disables file editing, adds security headers |

### 3.3 Free third-party plugins (kept to a minimum)

| Plugin | Purpose |
| --- | --- |
| LiteSpeed Cache | Page and object caching, image optimisation (WebP/AVIF) |
| Wordfence | Firewall, malware scan, login protection |
| Yoast SEO | Titles, meta descriptions, sitemaps, schema |
| Nextend Social Login | "Sign in with Google" |
| CookieYes | Cookie consent; a Google-certified consent platform, needed for AdSense in the EEA and UK |
| Simple Cloudflare Turnstile | **After launch.** Spam checks on sign-up, submission and comment forms. Until then, the plugin's rate limits and a hidden honeypot field stop simple bots |
| UpdraftPlus | Daily database and weekly files backups to Google Drive |

---

## 4. Data model

The approved design has five parts. Four map onto WordPress's own tables; only the moderation log is a custom table.

```mermaid
erDiagram
  wp_users ||--o{ wp_posts : "authors (experiences)"
  wp_users ||--o{ wp_usermeta : has
  wp_posts ||--o{ wp_postmeta : has
  wp_posts ||--o{ wp_comments : has
  wp_comments ||--o{ wp_commentmeta : has
  wp_posts }o--o{ wp_terms : "if_master (org, programme, field)"
  wp_users ||--o{ wp_if_moderation_log : "acts or reports"
```

### 4.1 users: WordPress users and user meta

| Role | Who | Access |
| --- | --- | --- |
| `administrator` | surabhigupta, arjitraj | wp-admin and the moderation module; Admin link in the header |
| `if_student` | Everyone who signs up | Front end only; redirected away from wp-admin; no admin bar |
| `if_archive` | One system user, "InternFeel Archive" | Owns migrated experiences until claimed |

User meta, all prefixed `_if_`:

| Key | Type | Notes |
| --- | --- | --- |
| `_if_college`, `_if_course`, `_if_graduation_year` | string, string, int | Asked at first sign-in |
| `_if_linkedin_url`, `_if_avatar_id` | string, int | Optional |
| `_if_is_under_18` | bool | Asked at first sign-in; drives non-personalised ads and the 2027 parental-consent step |
| `_if_referral_code` | string | Unique per student |
| `_if_referred_by_user_id`, `_if_referred_at` | int, datetime | Set once at sign-up from the invite cookie |
| `_if_invite_credits` | int | Never below 0 |
| `_if_invite_codes` | JSON array | Entries `{code, sent_to, sent_at, used_by, used_at}`; each code is single use and never expires |
| `_if_invites_joined` | int | Counter |
| `_if_verified_count` | int | Counter; drives badges |
| `_if_notifications` | JSON array | Latest 100 entries `{type, message, link, created_at, read}`; drives the header bell and the dashboard list |

### 4.2 master_list: the `if_master` taxonomy

One hierarchical taxonomy is the single source for every dropdown, filter and hub page. Organisations are top-level terms, programmes are their child terms, and fields of study are top-level terms with `kind = field`.

| Term meta | Values |
| --- | --- |
| `_if_kind` | `organisation`, `programme` or `field` |
| `_if_org_type` | company, institute, government or NGO (organisations only) |
| `_if_city`, `_if_country` | Location (organisations) |
| `_if_recurring` | bool (programmes held every year) |
| `_if_active` | bool; terms in use are deactivated, never deleted |

Only admins create terms. Students choose from the list, or type a new organisation that goes to the review queue as a suggestion.

### 4.3 experiences: the built-in post type, relabelled

Experiences use WordPress's built-in **post** type, relabelled "Experiences" in wp-admin. A custom post type was considered and rejected: the old site's URLs are `/post-slug/` at the root, and only the built-in post type keeps those permalinks natively, without redirects or rewrite tricks. That matches the decision not to build redirects.

| Native field | Use |
| --- | --- |
| `post_title`, `post_name` (slug), `post_author`, `post_date` | As normal; migrated posts keep their original slug and date |
| `post_content` | The story as HTML. For new submissions it is generated from the standard Q&A answers; migrated posts keep their cleaned original HTML. |
| `post_excerpt` | A one-line summary for cards |
| `post_status` | `draft`, `pending` (in review), `publish`, `rejected` (custom), `removed` (custom) |
| Featured image | Photo shown on cards and the share image |

Post meta (prefix `_if_`; the leading underscore hides it from the custom-fields box):

| Group | Keys |
| --- | --- |
| Where and what | `organisation_term`, `programme_term`, `field_term` (if_master term IDs), `type` (research, industry, government, NGO, virtual), `mode` (on-site, remote, hybrid), `city`, `country`, `start_month` (YYYY-MM), `duration_weeks` |
| Money | `paid` (required; stored as "1" paid or "0" unpaid, empty until answered), `stipend_amount_inr` (optional, monthly), `selection_difficulty` (1–5) |
| Story | `story` (JSON keyed by the standard questions), `advice` |
| Ratings (required) | `rating_overall`, `rating_learning`, `rating_mentorship`, `rating_culture` (1–5) |
| Identity | `is_anonymous` (hides name, photo and LinkedIn only) |
| Referral | `referrer_user_id` (set once at submission), `invite_code` |
| Counters | `view_count`, `report_count`, `flagged` |
| Verification (private) | `proof_files` (JSON list of private file names), `verification_status` (not_submitted, pending, verified, rejected), `verified_by`, `verified_at`, `verification_note` |
| Certificate | `certificate_no`, `certificate_issued_at`, `certificate_revoked_at` |
| Moderation (private) | `moderation_note` (the admin's reason when changes are requested or the experience is rejected), `submitted_at` (latest submission, for the 24-hour highlight), `verified_counted` (set once the experience has counted towards the author's `verified_count`) |
| Editing | `edit_count` (max 1 after publishing) |
| Suggestions (private) | `organisation_suggestion`, `programme_suggestion`, `field_suggestion`: names a student typed that are not on the master list yet; an admin adds or matches them |
| Legacy | `legacy_wp_id`, `legacy_student_name`, `legacy_published_year`, `import_kind` (experience or article) |

**Private meta never leaves the server.** `proof_files`, `verification_note` and `verified_by` are registered with `show_in_rest => false`, and the theme never prints them.

### 4.4 comments: native WordPress comments

Threaded one level deep. Comment meta: `_if_edited_at`, `_if_edit_count` (max 1), `_if_report_count`, `_if_flagged`. Migrated comments keep their original author name in the native `comment_author` field.

### 4.5 moderation_log: custom table `{prefix}if_moderation_log`

```sql
CREATE TABLE {prefix}if_moderation_log (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id     BIGINT UNSIGNED NOT NULL,          -- admin, or reporting reader
  target_type  VARCHAR(20)  NOT NULL,             -- experience | comment | user | proof | referral
  target_id    BIGINT UNSIGNED NOT NULL,
  action       VARCHAR(40)  NOT NULL,             -- approve, reject, request_changes, verify, reject_proof,
                                                  -- remove, restore, report, remove_referral, ...
  reason       VARCHAR(255) NULL,
  note         TEXT NULL,
  created_at   DATETIME NOT NULL,
  KEY target (target_type, target_id),
  KEY actor  (actor_id, action)
);
```

It stores every admin decision and every reader report. A reader can report the same item only once, which is checked against this table.

### 4.6 Supporting objects

| Object | Storage |
| --- | --- |
| Blog posts (formerly listicles) | Post type `if_list` (admin only): title, article, excerpt, featured picture, an optional ordered list of experience IDs, a home-page order |
| Certificates | PDF files in the private folder; the record is the experience meta above |
| Sponsored ads (after relaunch) | Tables `if_advertisers`, `if_ad_campaigns`, `if_ad_events`, as specified in plan.md |

---

## 5. Key flows

### 5.1 Experience lifecycle

Publication and verification are two separate tracks, so a story is never held back while proof is checked.

```mermaid
stateDiagram-v2
  direction LR
  state Publication {
    [*] --> draft
    draft --> pending: student submits<br/>(referrer locked)
    pending --> draft: changes requested
    pending --> rejected: admin rejects
    pending --> publish: admin approves
    publish --> pending: student uses one edit<br/>(live version stays up)
    publish --> removed: report upheld
  }
  state Verification {
    [*] --> not_submitted
    not_submitted --> v_pending: proof uploaded
    v_pending --> verified: admin approves
    v_pending --> proof_rejected: proof does not match
    proof_rejected --> v_pending: re-upload
  }
```

What happens on each transition:

| Event | Effects |
| --- | --- |
| Submit | Validate required fields; set `referrer_user_id` once; status becomes `pending`; appears in the admin review queue |
| Approve (publish) | Issue certificate; show referral credit; notify the student and the referrer on their dashboards |
| Published **and** verified (whichever comes second) | `verified_count` +1 on the author (badges); author gets **3 invite credits** |
| One edit after publishing | Saved as a pending revision; the live version stays until an admin approves it; `edit_count` becomes 1 |
| Remove | Certificate revoked; credits already granted are kept; logged |

### 5.2 Sign-in

- **Email and password:** sign-up and sign-in forms on theme pages (`/signup/`, `/login/`), using WordPress's own password handling. There is no email verification step. Both forms are protected by rate limits and a hidden honeypot field; a CAPTCHA (Turnstile) is added after launch.
- **Google:** handled by Nextend Social Login, then the same profile-completion step. Students who joined with Google can add a password later in Profile.
- **First sign-in** asks for name, college, course, graduation year and the under-18 question.
- **Forgotten password:** WordPress's built-in reset email, sent through the hosting's mail. It is the only email the site sends. Admins can also reset a password from wp-admin.
- **Trade-off:** without email verification, someone could sign up with an email they don't own. Rate limits, the honeypot and the review of every experience before publishing keep the impact small.

### 5.3 Invites and referral credit

```mermaid
sequenceDiagram
  participant A as Inviter
  participant S as Site
  participant B as Invitee
  A->>S: Create invite (uses 1 credit)
  S-->>A: Single-use link /join?ref=CODE
  A->>B: Shares link
  B->>S: Opens link
  S-->>B: Cookie if_ref=CODE (30 days)
  B->>S: Signs up
  S->>S: referred_by = A, code marked used, A.invites_joined +1
  B->>S: Submits experience (any, not only the first)
  S->>S: referrer_user_id = A (from cookie, else referred_by)
  S->>S: Admin publishes
  S-->>A: Dashboard notification: your invite led to a published experience
```

- **Credit line on the post:** "Shared through an invite from {referrer name}, {college}". It appears even when the author is anonymous; only the author is hidden.
- **Abuse rules:** self-referral is blocked; sign-ups from the inviter's own IP or device within 24 hours are flagged for review; invites are limited to credits held; an admin can remove a credit, and the removal is logged.
- **As built (day 8):** `InternFeel\Invites\Invites`. Credits arrive on `if_experience_verified` (3 each). `POST invites` spends one credit on an 8-character code, stored in `_if_invite_codes` and indexed as one `_if_invite_code` user meta row per code. `/join/?ref=CODE` (`page-join.php`, never cached) sets the `if_ref` cookie (30 days, HttpOnly, SameSite Lax) only for an unused code, and never for the inviter's own link. On `user_register` (email or Google) the cookie sets `referred_by_user_id` once, marks the code used, adds to `invites_joined` and notifies the inviter. Submissions take the referrer from `referred_by_user_id`, so every one is credited.
- **Abuse rules as built:** the inviter's IP is kept only as a salted hash (`wp_hash`) on each code. A sign-up from the same IP within 24 hours of the invite is flagged (`_if_referral_flagged`, logged as `referral` / `flag`). Admins see these under **Review → Flagged referrals** and keep or remove them. A student's edit screen has **Remove one credit**. Both decisions are logged. Device matching is not built: there is no device fingerprinting, by design, for privacy.
- **Credit line:** a student can tick "Keep my name off invite credits" in Profile (`_if_hide_invite_credit`); their invitees' posts then say "Shared through an InternFeel student invite".

### 5.3.1 Share previews and hub pages (as built, day 10)

- **Share previews:** `InternFeel\Share\Share` prints Open Graph and Twitter tags. Each experience gets a 1200 × 630 PNG drawn with GD from the brand fonts: the logo, the title (up to three lines) and the organisation and type, never the author. It is made on first view and kept in `uploads/internfeel-share/`, named with a hash of what it shows, so editing the title makes a new one and removes the old. Other pages use one site image. Once Yoast SEO is installed (day 11), Yoast prints the tags and only borrows the experience image.
- **Hub pages:** `/org/{organisation}/` and `/org/{organisation}/{programme}/` (the `if_master` taxonomy, also fields) show key facts: published experiences, average overall rating, the median stipend's band and the most common start months. Then an organisation's programmes, and up to 24 cards. `/org/` lists organisations A to Z with their programmes.

### 5.4 Badges

One badge symbol per verified experience, shown next to the student's name on the dashboard, beside their comments and on their named posts. Above 10, the name shows 10 symbols and the number. Anonymous posts show no badge. Invites never earn badges.

### 5.5 Certificates

- **Issued on publish.** Dompdf renders the template with the student's real name, experience title, organisation, date, certificate number (`IF-YYYY-NNNNN`) and a QR code linking to `/verify/IF-YYYY-NNNNN`. Footer: "Issued by InternFeel".
- **Storage and download:** the PDF is stored in the private folder, and the student downloads it from the dashboard through a permission-checked endpoint.
- **Removal:** if the experience is removed, the verify page shows "revoked".
- **As built (day 6):** numbers come from a per-year counter increased in one SQL statement (`if_certificate_seq_YYYY`), so two approvals never share one. Imported experiences get none (no student account). Removing or trashing a published experience revokes it; republishing reinstates the same number. The PDF is rendered on first download from `templates/certificate.php` with Dompdf, using TTF copies of the brand fonts in the plugin's `assets/fonts/` (Dompdf cannot read WOFF2), and a QR code from `chillerlan/php-qrcode` (needs PHP's GD extension). It is kept in the private `certificates/` folder under a name that includes a hash of what it prints, so a changed name or title produces a fresh file. `GET certificates/{id}` downloads it (author or admin); `GET verify/{number}` and `/verify/{number}/` are public. For anonymous experiences both leave out the title and organisation (plan.md section 4).

### 5.6 View counting

- **Why it runs in JavaScript:** LiteSpeed serves cached pages without running PHP, so the count can't happen in a template. A small script on each experience page calls `POST /wp-json/internfeel/v1/view/{id}`.
- **What the endpoint skips:** bots (by user agent), the author, and repeat visits from a browser that already holds the `if_v_{id}` cookie (one day).
- **How it counts:** an atomic SQL `UPDATE` on `view_count`, so simultaneous visits don't lose counts.
- **Trade-off:** with no per-day history stored, dashboards show total views only.
- **As built (day 12):** `views.js` posts once the page has loaded. Because cached pages carry no REST nonce, the endpoint reads the sign-in cookie directly, only to skip the author. Link previewers (WhatsApp, Facebook), headless browsers and Lighthouse count as bots.

### 5.7 Search and filters

- **One query:** `WP_Query` combining full-text search, `if_master` term filters, and meta filters for type, year, paid or unpaid, stipend band and verified-only.
- **Shareable results:** filters live in the URL query string, so any filtered view can be shared and cached.
- **Live updates:** results refresh through `GET /wp-json/internfeel/v1/experiences` without a page reload.
- **Scale:** fine for a few thousand experiences. Beyond that, add a dedicated search index.
- **As built (day 7):** `InternFeel\Search\Search` cleans the query string (`q`, `field`, `type`, `organisation`, `location`, `year`, `pay` as paid, unpaid or a stipend band, `verified`, `sort`, `page`) and builds the one `WP_Query`. The home page, `/experiences/` and `GET experiences` all use it, so a filtered URL renders the same results with or without JavaScript. Year matches the internship's start month, or the original publication year for migrated posts. Card data (`Search\Cards`) carries only public fields and never the author. The trust-strip counts and the filter menus' choices are cached for 10 minutes and an hour, and cleared whenever an experience is saved.
- **Anonymous comments:** on an anonymous experience, the author's own comments show "Anonymous" everywhere: on the page, in reply links, and in the core comments REST route, which also drops the user ID and avatar.

### 5.8 Moderation

- **Queues:** a wp-admin page lists submissions, proofs, edits, reports and organisation suggestions, oldest first. Anything waiting more than 18 hours is highlighted, against the 24-hour promise.
- **Auto-flagging:** an item with 3 reports is hidden from listings until an admin decides.
- **Reports as built (day 9):** `POST report` (signed in, 20 an hour) takes `experience` or `comment`, an ID and a reason. Each reader reports an item once, checked against the moderation log, and nobody can report their own writing. The third report flags the item: a flagged experience drops out of every listing, and a flagged comment is held. **Review → Reports** lists reported items, flagged first, with each reason. **Keep** clears the reports (and re-approves a held comment); **Remove** moves an experience to Removed (its certificate is revoked) or trashes a comment. Both are logged.
- **Comments as built:** `PATCH comments/{id}` lets a comment's author edit it once (`_if_edit_count`, `_if_edited_at`; the comment then shows "edited"). Every approved comment by someone other than the experience's author raises one `new_comment` notification.
- **Listicles as built:** the Listicle edit screen has an "Experiences in this listicle" box. Paste one experience link or ID per line, in order, and set the home page position (0 keeps it off). `/lists/` lists them, and `/lists/{slug}/` shows the cards in order; experiences that aren't published are skipped. Since 11 November 2026 this is the **Blog**: wp-admin shows it as Blog, `/blog/` lists posts with their picture, date and excerpt, and `/blog/{slug}/` shows the article, then the cards if any were added. Old `/lists/` URLs redirect to `/blog/`.
- **As built (day 5):** wp-admin → **Review** has tabs for New submissions, Imported (the migrated posts, kept apart so they don't bury new ones), Proof, Suggestions and Log. Approve, request changes and reject apply to pending experiences; verify and reject proof apply when proof is pending. Requesting changes, rejecting and rejecting proof need a note, which the student sees in their notification. Imported posts have no student, so they can only be approved, rejected or edited. Each decision writes one log row and one notification. Adding a suggestion creates the master-list entry (or matches one with the same name) and links the experience; programmes need their organisation first.
- **Hooks for later modules:** `if_experience_published` (certificates) fires on approval; `if_experience_verified` fires once when an experience is both published and verified, after `verified_count` goes up (badges, invite credits).


### 5.9 Campus Ambassador Program

The program is specified in [ambassador-program-spec.md](ambassador-program-spec.md); plan.md section 4 lists where the build differs from it. Everything lives in `InternFeel\Ambassadors`, in its own tables, and touches the rest of the site only through hooks.

**Data model** (schema step 13; all tables `{prefix}if_`, none existing is altered):

| Table | Holds |
| --- | --- |
| `amb_seasons` | Name, slug, five dates (stored in UTC, entered as dates in the site's time zone), status (`draft`, `applications_open`, `active`, `review`, `closed`), tier thresholds and caps as JSON, the season's WhatsApp invite link |
| `ambassadors` | One row per student per season: college, referral code (unique), status (`active`, `removed`), Senior flag, leaderboard opt-out, current tier, cached approved count, fraud flag, removal reason |
| `amb_events` | Link clicks and sign-ups per ambassador, for the dashboard and overview |
| `amb_colleges` | The college list: active colleges and "Other" suggestions; a merged college points at the one kept |
| `amb_applications` | The 15-field application, one per student per season, with the review decision |
| `amb_tier_events`, `amb_certificates`, `amb_rewards` | Tiers reached, ambassador certificates (random IDs, revocable) and the rewards queue |
| `amb_notify` | Emails left on the closed-season "tell me when applications open" form |

Experience meta: `_if_amb_id` (the ambassador credited, 0 when none) and `_if_amb_at`, set once at the first submission. User meta: `_if_amb_signup_id` and `_if_amb_signup_at`, the ambassador whose link a student signed up through.

**Links and attribution (phase 1).** `/r/a/{code}/` (`Links`) is never cached: it logs a click, keeps the code in the `if_amb` cookie (30 days, HttpOnly, SameSite Lax; the last link clicked replaces earlier ones) and redirects to `/submit/`, which asks visitors who are signed out to log in or sign up. Nothing is counted or kept when an ambassador opens their own link, or for a removed ambassador or a draft or closed season. A sign-up holding the cookie records the ambassador on the new student. `Submit::submit()` fires `if_experience_submitted`; at the first submission the experience takes the ambassador from the author's cookie, else from their sign-up, provided that ambassador is active, is not the author, and their season is Active and between its start and end dates. The result is stored once and never changes, as with the student referrer. Student invites (`/join/?ref=`) are untouched, so an experience can carry both a student referrer and an ambassador. The review queue names the referring ambassador on each submission (`if_review_item_meta`).

**Admin (phase 1).** wp-admin → **Ambassadors** (`Admin`, capability `if_moderate`) has a **Seasons** tab (create and edit seasons; change status with an "I'm sure" tick, logged, firing `if_amb_season_status`) and an **Ambassadors** tab (everyone in a season with their code, clicks, sign-ups and approved count; add a student by email; remove with a reason, logged).

**Pages and applications (phase 2).** `/ambassadors/` and its sub-pages are not WordPress pages: `Pages` adds rewrite rules (schema step 14) and loads the theme's `ambassadors/{page}.php` (`home`, `apply`, `guidelines`, `terms`, and the later `dashboard`, `leaderboard` and `wall-of-fame`; a page the theme lacks is a 404). `apply` and `dashboard` are never cached or indexed.
- The **landing page** uses the spec's copy in its order. The tier cards use the current season's thresholds. Below the buttons it shows "Applications open {dates}"; when applications are not open, it shows a "Notify me" email form instead (`POST ambassadors/notify`, with the same checks as sign-up, stored in `amb_notify`). The current season is the newest one that is open, active or in review, else the newest closed one.
- The **application** (`POST ambassadors/apply`, signed in, 10 an hour) takes the spec's 15 fields, once per student per season, only while the season's status is Applications open.
  - The WhatsApp number must be a 10-digit Indian mobile and is stored as `+91…`.
  - LinkedIn must be a linkedin.com address. "Why" is 50–500 characters.
  - The college is typed with a list of suggestions. A name that matches the list (with or without the city) uses its ID; anything else is added as a suggested college for an admin to add or merge (**Colleges** tab).
  - Last season's confirmed Campus Leads are approved at once as Senior Ambassadors.
- **Email confirmation** (`EmailCheck`): applying needs a confirmed address. `POST ambassadors/email-check` emails a one-time link, at most 3 an hour. The token is stored only as a hash, lasts 24 hours and works once. The confirmed address is kept in `_if_email_verified`, so changing the email needs a new confirmation. On `local` environments (Playground, wp-env) there is no inbox, so the route redirects straight to the link.
- **Review:** the **Applications** tab filters by status and college. Approving, rejecting and waitlisting work one at a time with a note, or in bulk. Approving creates the ambassador and their code; every decision is logged.
- **Notifications** (`Notices`, type `ambassador`) appear on the dashboard: application received, approved (with the link), rejected, waitlisted, and removed.

**Credit, tiers and certificates (phase 3).**
- **Credit** (`Credit`): a referred experience counts when `if_experience_verified` fires, which happens once it is both published and its proof is verified. The ambassador must still be active, and their season must be Active or in Review, so approvals during the review window count. `_if_amb_credited` is set to `1`, and the approved count is recounted from the database rather than incremented. When a counted experience leaves `publish` (removed, rejected, trashed or unpublished), its credit is taken back (`revoked`) and the tier check runs again. If the experience is published again and is still verified, it counts again. The first credit raises a "first experience is live" notification.
- **Tier check** (`Tiers::check`) runs on every credit and every revocation and compares the count with the season's thresholds.
  - A newly reached tier writes one `amb_tier_events` row (unique on ambassador and tier, so it happens exactly once), issues a certificate, adds that tier's reward rows and raises a notification.
  - Rewards per tier: Bronze adds certificate and badge (fulfilled); Silver adds Wall of Fame (fulfilled) and live sessions (pending); Gold adds a LinkedIn recommendation and a spotlight post (pending). A recommendation beyond the season's cap is added as `skipped`.
  - When the count falls below a tier, that tier's certificate is revoked, its pending rewards are skipped, its tier event is deleted (so reaching it again issues a new certificate) and every administrator gets a dashboard notification.
- **Ambassador certificates** (`AmbassadorCertificates`, table `amb_certificates`):
  - IDs are random, `IF-AMB-S{season}-` plus 8 characters from a 31-character alphabet, so they cannot be guessed or enumerated.
  - Each new tier replaces the previous certificate (`replaced_by`). Revoking the current one makes the one it replaced current again.
  - The PDF uses the contributor layout with the program's wording (`templates/ambassador-certificate.php`, rendered through `Pdf::render( $data, $template )`). It is kept in private storage and downloaded through `GET ambassadors/certificates/{id}` (holder or admin, valid only).
  - `/verify/{id}/` recognises the pattern and shows the name, college, tier, season, season dates, issue date and valid or revoked, plus a link to any replacement. It shows nothing about referred experiences.
- **Badge** (`Badge`): "Verified Ambassador – {season}" next to the name, from the newest valid, unreplaced certificate of an active ambassador. It appears on named experiences, comments and the dashboard, links to the verify page, and is never shown for anonymous posts (`if_the_amb_badge()` in the theme).
- **Reason categories:** sending back, rejecting and rejecting proof take a reason category (`Decisions::categories()`: proof unclear, not eligible, incomplete, duplicate, against guidelines, fraud, other), stored in `_if_reason_category`. The queue requires one; REST and older callers default to Other. `if_moderation_reason` fires with the category.
  - **Fraud** flags the referring ambassador.
  - A referred experience's edit screen has an **Ambassador referral** box with **Remove for fraud**. It moves a published experience to Removed, which revokes its contributor certificate and the ambassador's credit, records Fraud and flags the ambassador.
  - Removing an ambassador revokes all their certificates and skips their pending rewards.
- **Admin, Ambassadors tab:** for each ambassador, the tier, clicks, sign-ups, approved, pending, rejected, approval rate, last activity, current certificate (with **Revoke**), an admin note and **Remove**.
  - An ambassador is flagged after a Fraud decision, or when under 50% of at least 5 submissions are approved.
  - **Export to CSV** lists each ambassador with their email and leaves out phone numbers. Cells that start with `=`, `+`, `-` or `@` are quoted.

**Ambassador dashboard (phase 4).** `/ambassadors/dashboard/` is for active ambassadors only. Visitors who are signed out are asked to log in; removed ambassadors see their removal reason; other students see a link to the program page. The page is never cached or indexed. It shows:
- the season and a countdown to its end
- the current tier, "N of M to {next tier}" with a progress bar, and the rank in the season and at the college (`Leaderboard`; tie-breakers: approved, then approval rate, then the earlier `last_credit_at`)
- clicks, sign-ups, submitted, pending, approved and not approved
- the link, with **Copy link** (`assets/js/ambassadors.js`, `data-if-copy-from`) and a QR code as a PNG data URI with **Download** (`ShareKit::qr`)
- the season's WhatsApp community link
- the four share templates with the link and college filled in, each with **Copy**, and a share link for WhatsApp and LinkedIn
- the referred experiences, as date, "Contributor" or "Anonymous contributor", status, and for those not approved the reason category. `Credit::referrals()` returns only those fields, never the author, title, text or proof.
- certificates, with **Download PDF** and **Copy verification link**
- the guidelines
- settings: the leaderboard opt-out (`POST ambassadors/settings`)

The student dashboard links to it for ambassadors.

**Leaderboard, Wall of Fame, rewards and season end (phase 5).**
- **`/ambassadors/leaderboard/`** shows the current season (`?season={slug}` for past ones): ambassadors by display name, college and approved count, and colleges by their ambassadors' total. Opted-out and removed ambassadors are left out, but opted-out ambassadors still count toward their college. The landing page shows the top 5 of each, except while applications are open or when nothing is approved yet.
- **`/ambassadors/wall-of-fame/`** lists each season's Top College, Campus Leads, Ambassadors of the Month, Best Experiences of the Month (linked; the contributor is named only if they did not post anonymously) and Silver and Gold ambassadors, from fulfilled rewards and tiers. It respects the opt-out.
- **Season end** (`SeasonEnd`, on `if_amb_season_status`): moving to Review or Closed freezes the standings in the option `if_amb_snapshot_{season}`, so the public pages stop moving while late approvals still count toward tiers. It then proposes pending rewards:
  - each college's rank 1 with at least the Gold threshold: Campus Lead plus a career session
  - the national top 3: an internship offer
  - the college with the most approved experiences: Top College (ambassador 0, subject = college ID)

  Capped rewards are proposed in rank order and skipped beyond the cap. Running the job again adds nothing twice. Moving back to Active drops the snapshot.
- **Rewards tab:** shows "{used} / {cap}" for recommendations, career sessions and internship offers. Pending rewards can be marked fulfilled or skipped with a note; fulfilling beyond a cap is refused, for example after an admin lowers the cap. Ambassador of the Month and Best Experience of the Month are awarded from a list (an approved, ambassador-referred experience); both are fulfilled at once and raise a notification.

**Engagement and overview (phase 6).** `Engagement` raises the spec's emails 5, 8, 9, 10 and 11 as dashboard notifications (no emails, plan.md section 4).
- Season start goes to every ambassador in the season when it becomes Active; season results go to them when it closes, with their final tier.
- One WP-Cron event, `if_amb_daily`, runs at 09:00 site time. A cPanel cron job triggers it (development.md 5.3). Each run:
  - sends the **rejection digest**: referred experiences rejected since the last run, batched as one notification per ambassador, with reason categories and counts only, never the note (queued in `_if_amb_digest`)
  - on Mondays, sends the **weekly progress** update: approved this week (from `_if_amb_credited_at`), total, rank, the gap to the next tier and the days left
  - from 14 days before the season's end, sends the **reminder**, once per season
- The weekly update and the reminder go only to active ambassadors who keep "Send me the weekly progress update and the end-of-season reminder" ticked in their dashboard settings (`_if_amb_updates_off` when unticked); this stands in for the spec's unsubscribe link. Each notification has an event key, so a re-run never repeats it.
- **Overview tab:** active ambassadors, colleges covered, clicks, sign-ups, submissions, approved, the approval rate, ambassadors per tier, and a bar chart of experiences approved each day of the season, with the same numbers as a table.

**Personal data.** `Privacy` adds the program to WordPress's **Tools → Export Personal Data** (applications, seasons, codes, tiers and certificate IDs) and **Erase Personal Data**. Deleting an account, or erasing it with that tool, deletes the student's applications (WhatsApp, LinkedIn and answers) and unlinks their clicks and sign-ups. It keeps their ambassador rows for the season's totals, but marks them removed and hidden from public pages, and revokes their certificates.


---

## 6. Public interfaces

### 6.1 URLs

| URL | Page |
| --- | --- |
| `/` | Home |
| `/{experience-slug}/` | Experience (the same URLs as the old site) |
| `/experiences/?field=&type=&org=&year=&paid=&stipend=&verified=` | Filtered list |
| `/org/{organisation}/`, `/org/{organisation}/{programme}/` | Hub pages |
| `/blog/{slug}/` | Blog post (`/lists/...` redirects here with a 301) |
| `/signup/`, `/login/`, `/submit/`, `/dashboard/`, `/join/?ref=CODE`, `/verify/{certificate_no}` | Student flows |
| `/r/a/{code}/` | Ambassador link: logs a click, keeps the code for 30 days, then goes to `/submit/` |
| `/ambassadors/`, `/ambassadors/apply/`, `/ambassadors/dashboard/`, `/ambassadors/leaderboard/`, `/ambassadors/wall-of-fame/`, `/ambassadors/guidelines/`, `/ambassadors/terms/` | Campus Ambassador Program pages (section 5.9) |
| `/about/`, `/contact/`, `/privacy-policy/`, `/terms/`, `/content-guidelines/` | Static pages |

### 6.2 REST API (`/wp-json/internfeel/v1/`)

| Method and route | Who | Purpose |
| --- | --- | --- |
| `GET experiences` | Anyone | Filtered listing |
| `POST view/{id}` | Anyone | Count a view |
| `POST auth/signup`, `POST auth/login` | Anyone (rate-limited, honeypot) | Create an account; sign in |
| `GET/POST me`, `GET me/stats` | Student | Profile and dashboard counters |
| `GET me/notifications`, `POST me/notifications/read` | Student | Notification list; mark as read |
| `POST experiences`, `PATCH experiences/{id}` | Student (own) | Draft, submit, one edit |
| `POST experiences/{id}/proof`, `GET proof/{file}` | Author or admin | Upload proof; download it after a permission check |
| `GET certificates/{id}.pdf` | Author | Download certificate |
| `GET verify/{certificate_no}` | Anyone | Certificate status |
| `POST invites`, `GET invites` | Student | Create invite links; list invites |
| `POST report` | Signed-in user | Report an experience or comment |
| `PATCH comments/{id}` | Comment author | One edit |
| `POST moderation/{action}` | Admin | Review actions (wp-admin UI) |

All write routes need a WordPress nonce and a capability check.

---

## 7. Hosting and environments

| Environment | Where | Notes |
| --- | --- | --- |
| Production | `internfeel.com`, `public_html` on VaporHost | LiteSpeed, PHP 8.5, free SSL (AutoSSL) |
| Staging | `staging.internfeel.com`, folder `public_html/staging.internfeel.com` on the same plan | Its own database; password-protected through cPanel Directory Privacy; `noindex` |
| Development | Claude Code workspace and contributors' machines | WordPress Playground CLI or wp-env; see development.md |

- **Domain:** registered at GoDaddy. DNS records sit wherever its nameservers point (GoDaddy, or the VaporHost Zone Editor).
- **DNS** for internfeel.com is managed in the VaporHost cPanel **Zone Editor**.
- **Email:** the public inbox `contact@internfeel.com` is cPanel mail. The only email the site sends, the password reset, goes out from `no-reply@internfeel.com` through cPanel mail, with SPF and DKIM set in cPanel's Email Deliverability.
- **Private storage:** `/home/<cpanel-user>/internfeel-private/{proofs,certificates}`, outside `public_html`, with `0750` folders and `0640` files.
- **Deploys:** cPanel Git Version Control pulls the public repo `Surabhi3011/internfeel` over HTTPS and copies the theme and plugin through `.cpanel.yml` (development.md, section 6). No SSH is needed, and no secrets or private details are ever in the repo.

---

## 8. Third-party services

| Service | Plan | Used for | Limit to watch |
| --- | --- | --- | --- |
| Google Cloud (OAuth) | Free | Sign in with Google | Basic scopes only |
| Google AdSense | Free | Ads in fixed slots | Max 3 units per page |
| Google Analytics 4 | Free | Traffic | Loads only after consent |
| Cloudflare Turnstile | Free, after launch | Spam checks | None at this scale |
| Google Drive (UpdraftPlus) | Free | Backups | 15 GB |
| Razorpay | After relaunch | Sponsored-ad payments | Needs the registered business details |

---

## 9. Security

The old install was probably compromised, so the new site starts clean and stays locked down.

1. **Clean slate.** Fresh WordPress, no files from the old install, new database, new salts, new admin accounts. Once its content is exported, the old install is removed from the hosting account and the cPanel password is changed.
2. **Least privilege.** Students hold only `read` plus custom capabilities for their own content. The plugin checks ownership on every write.
3. **Admin protection.** Wordfence login limits, strong unique passwords, no `admin` username. Two-step sign-in is not used (decided 9 November 2026).
4. **Private files.** Proofs and certificates live outside the web root and are streamed only after a permission check, with `Content-Disposition: attachment`. Uploads accept only PDF, JPG and PNG, up to 5 MB, maximum 3 files, checked by real MIME type.
5. **Hardening, in the plugin and wp-config.** `DISALLOW_FILE_EDIT`, XML-RPC off, `/wp/v2/users` closed to the public, author-enumeration redirects blocked, and security headers set: `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, and a starter Content-Security-Policy.
6. **Input and output.** Everything is sanitised on the way in and escaped on the way out. `$wpdb->prepare` is used for all SQL, and nonces protect every form and REST write.
7. **Rate limits** on sign-up, sign-in, password reset, submissions, comments, reports and invites. A hidden honeypot field catches simple bots on the public forms; Turnstile is added after launch. Passwords use WordPress's own hashing, with a minimum length of 8 characters.
8. **Updates.** Automatic minor and plugin updates, and Wordfence malware scans.
9. **Secrets** live only in `wp-config.php` on the server and are never committed (development.md, section 4).

---

## 10. Privacy and compliance

- **India's Digital Personal Data Protection Act, 2023:** the privacy policy is rewritten for it, and students can download or delete their data from Profile.
- **Students under 18 may join.** The Act's children's-data rules, including verifiable parental consent, apply from **13 May 2027**, so a parental-consent step must ship before then. Until then, under-18 students see non-personalised ads only (`requestNonPersonalizedAds`).
- **Proof files** are deleted 90 days after the verification decision; the decision itself is kept in meta and the log.
- **Account deletion** removes personal fields and proofs. Published experiences stay but become anonymous, unless the student asks for them to be removed too.
- **Consent first:** CookieYes blocks GA4 and AdSense until the visitor consents.

---

## 11. Performance and SEO

- **Performance targets:** Lighthouse mobile 90 or above on home, listing and experience pages, with ads on, and Largest Contentful Paint under 2.5 seconds on 4G.
- **Speed measures:**
  - LiteSpeed page cache; dynamic parts (header account menu, counters, dashboard) loaded through REST.
  - WebP/AVIF images with fixed dimensions, and lazy loading below the fold.
  - No page builder and no jQuery on the front end.
  - The AdSense script loads after the page content, and every ad slot reserves its height so the page doesn't jump.
- **SEO:**
  - The experience title is the H1, with a unique Yoast title and description on every page.
  - Article and Review schema on experience pages.
  - The XML sitemap lists only experiences, hubs, blog posts and static pages.
  - Link previews (og:image): a page's own picture when it has one; otherwise the theme's `assets/img/og-default.png` (1200 × 627), added through Yoast's `wpseo_add_opengraph_additional_images` filter.
  - Dashboard, submit, join and staging pages are `noindex`.

---

### 11.1 Performance pass (day 12)

The theme drops WordPress's emoji script, the block editor's front-end CSS (whole-library and per-block) and theme.json's global styles: the design system's CSS covers everything, and legal pages' simple blocks are styled in `style.css`. Measured in Playground, this took an experience page from 249 KB to 206 KB and the home page from 283 KB to 241 KB. What remains is the brand fonts (64–90 KB, preloaded), the design system's CSS (52 KB) and CookieYes's banner (about 35 KB inline, set by the plugin). Lighthouse mobile scores are to be taken on staging, where LiteSpeed caching and HTTP/2 apply, before launch.

## 12. Decisions log

| Date | Decision | Reason |
| --- | --- | --- |
| 25 Oct 2026 | Rebuild rather than repair | Old install probably compromised; outdated stack; Elementor bloat |
| 25 Oct 2026 | WordPress 7.0 on PHP 8.5 at VaporHost | Hosting already paid for; no Node.js on the plan; WordPress fully supports PHP 8.5 |
| 25 Oct 2026 | Experiences use the built-in post type | Keeps the old `/slug/` URLs with no redirects |
| 25 Oct 2026 | Publication and verification are separate tracks | Stories go live without waiting for proof checks |
| 25 Oct 2026 | View count via JavaScript beacon | Page caching would otherwise skip PHP counters |
| 25 Oct 2026 | No redirect table | Pages rebuilt at the same URLs; check Search Console for old category and tag traffic before launch |
| 25 Oct 2026 | Sponsored ads after relaunch | Pricing to be agreed; keeps the 15-day schedule realistic |
| 25 Oct 2026 | Public GitHub repo | The hosting plan has no SSH access, so cPanel can only pull a public repo; secrets and private details are kept out of it |
| 25 Oct 2026 | No CAPTCHA at launch | Deferred by the team; rate limits and a honeypot cover simple bots until Turnstile is added |
| 25 Oct 2026 | Email-and-password or Google sign-in, no email verification, no notification emails | Updates are shown on the dashboard; no Resend account needed. The password reset is the only email, through cPanel mail |
| 26 Oct 2026 | WordPress 7.1 instead of 7.0 | 7.1.3 is the current release and WordPress.org lists 7.0.x as outdated; a fresh install should start on the supported branch. Replaces the 7.0 version in the 25 Oct platform decision |
