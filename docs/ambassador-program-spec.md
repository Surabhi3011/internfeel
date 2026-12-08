# InternFeel Campus Ambassador Program — Build Spec

Received 8 December 2026. Decisions that differ from this spec (emails, credit event, admin location and others) are in [plan.md](plan.md), section 4, and the as-built design is in [architecture.md](architecture.md), section 5.9.

## Instructions for Claude Code

Build the Campus Ambassador Program into the existing internfeel.com codebase, using this doc as the full spec.

- **Inspect the codebase first.** Find the existing auth, user profiles, experience submission and moderation flow, the referral link system, certificate generation, email sending and admin panel. Reuse them; do not build parallel versions.
- **Match the existing stack and design system** (framework, database, styling, components). Do not add new frameworks unless a feature cannot be built otherwise.
- **Extend, don't replace.** The ambassador referral link is a new link type alongside the existing user referral links. Ambassador credit hooks into the existing experience approval event.
- **Ask before** changing the database schema of existing tables, or if anything in this spec conflicts with how the site already works.
- **Zero-cost constraint.** The program has no budget. Do not add paid services; use what the site already uses (or free tiers).
- Work in the order given in the final section, and check each acceptance criterion before moving on.

## Program overview

The InternFeel Campus Ambassador Program recruits college students to bring verified internship experiences onto internfeel.com, in exchange for zero-cost, career-focused rewards.

**What InternFeel is:** a platform where students share their internship experiences. Every experience and comment is manually verified before publishing. Every experience needs proof, which is manually inspected. Users can post anonymously, which is a core promise of the platform. Every user already gets a unique referral link and a certificate when an experience is approved.

**Goals of the program**

- Grow the number of **approved** internship experiences across many colleges.
- Get InternFeel known on campuses through trusted student voices, not ads.
- Build a pipeline of top student contributors who can become InternFeel interns and help run future seasons.

**Success metrics per season**

- Approved experiences attributed to ambassadors
- Number of colleges with at least one active ambassador
- Share of ambassadors reaching Bronze or higher
- Approval rate of ambassador-referred submissions (a quality signal)

**Constraints:** zero budget, no company or recruiter partnerships, and manual review by the founder (with interns over time).

## Program rules

The program runs in fixed seasons timed just after internship periods. Only approved experiences count toward tiers.

**Seasons** (dates are admin-configurable, not hard-coded)

| Season | Applications open | Season runs | Why this timing |
| --- | --- | --- | --- |
| Season 1 | 1–14 Jan 2027 | 15 Jan – 31 Mar 2027 | After winter internships |
| Season 2 | 15–31 Jul 2027 | 1 Aug – 31 Oct 2027 | After summer internships |

Each season has a status: `draft`, `applications_open`, `active`, `review` (2 weeks after end, for pending approvals and rewards), `closed`.

**Eligibility**

- Currently enrolled in a college or university in India (any year, any stream).
- Has an InternFeel account with a verified email.
- One ambassador per application; a college can have multiple ambassadors.
- Selection is by application review (admin approves or rejects).

**What counts toward tiers**

- An experience counts only when it is **approved** by moderation, and only if it was submitted through the ambassador's referral link during the active season.
- Experiences can come from anyone the ambassador refers: their batch, seniors, or recent alumni. The contributor does not need to be from the same college.
- Rejected or pending experiences do not count. An experience approved during the review window still counts if it was submitted during the season.
- Signups without an approved experience do not count toward tiers, but are tracked as a metric.
- An ambassador's own experience does not count toward their tier (they still get the normal contributor certificate).
- Each experience can be credited to only one ambassador.

**Disqualification**

- Forged or edited proof, fake accounts, or posting on someone else's behalf → removal from the program, tier credit revoked, certificate invalidated.
- Spamming groups, misrepresenting InternFeel, or pressuring people to reveal what they wrote anonymously → warning, then removal.

**Caps on founder time** (configurable)

- Up to 10 LinkedIn recommendations per season (Gold and above, in rank order).
- Up to 5 one-to-one Campus Lead sessions per season.
- Up to 3 InternFeel internship offers per season.

## Tiers and rewards

There are three count-based tiers plus two rank-based honours. Every reward costs no money. Tier thresholds must be admin-configurable per season.

| Tier | How to reach it | Rewards (cumulative) | Granted |
| --- | --- | --- | --- |
| Bronze Ambassador | 5 approved experiences | Ambassador certificate with QR verification link; "Verified Ambassador" badge on InternFeel profile | Automatically on reaching threshold |
| Silver Ambassador | 15 approved experiences | + name on public Ambassador Wall of Fame; access to monthly ambassador-only live sessions | Automatically |
| Gold Ambassador | 30 approved experiences | + LinkedIn recommendation from the founder (capped); featured spotlight post on InternFeel LinkedIn/Instagram | Automatically flagged; admin fulfils |
| Campus Lead | Rank 1 at their college at season end, minimum 30 | + 1:1 career/resume session with the founder (capped); guaranteed Senior Ambassador spot next season | Admin confirms at season end |
| InternFeel Intern | Top 1–3 nationally at season end | + 6–8 week internship at InternFeel (content, community or outreach) with internship certificate and recommendation letter | Admin offers manually |

**Season extras** (admin-awarded, monthly or per season)

- **Ambassador of the Month:** spotlight post and highlight on the Wall of Fame.
- **Best Experience of the Month:** the most useful ambassador-referred experience is featured on the homepage, crediting the ambassador (and the contributor by name only if they did not post anonymously).
- **Top College of the Season:** a public post naming the college and its ambassadors.

**Tie-breakers** for rank-based honours: (1) more approved experiences, (2) higher approval rate, (3) earlier time of reaching the count.

**Certificates** show the ambassador's name, college, tier, season name and dates, a unique certificate ID, and a QR code linking to a public verification page. Each new tier issues a new certificate that replaces the previous one for that season.

## Pages and features to build

Build six public or ambassador-facing pages and one admin section. Suggested routes; adapt to the site's routing conventions.

| Page | Route | Who sees it | Purpose |
| --- | --- | --- | --- |
| Program landing page | `/ambassadors` | Everyone | Explains the program, tiers, rules; CTA to apply. Shows "Applications open / closed" based on season status |
| Application form | `/ambassadors/apply` | Logged-in users (prompt login/signup first) | Collects application; one application per user per season |
| Ambassador dashboard | `/ambassadors/dashboard` | Approved ambassadors only | Progress, referral link, share kit, stats, certificates |
| Leaderboard | `/ambassadors/leaderboard` | Everyone | Current season ranking, by ambassador and by college |
| Wall of Fame | `/ambassadors/wall-of-fame` | Everyone | Silver and above, Campus Leads, Ambassadors of the Month, past seasons |
| Certificate verification | `/verify/{certificate_id}` | Everyone | Confirms a certificate is genuine (name, tier, season, issue date, valid or revoked) |
| Admin: Ambassadors | `/admin/ambassadors` | Admin only | Seasons, applications, ambassadors, rewards queue, exports |

**Ambassador dashboard contents**

- Current tier, approved count, and a progress bar to the next tier ("7 of 15 to Silver").
- Breakdown: link clicks, signups, experiences submitted, pending, approved, rejected.
- A list of referred submissions with status only (date, status, rejection reason category). Never show the contributor's identity, experience text or proof. Show anonymous submissions as "Anonymous contributor".
- Personal ambassador referral link with copy button and QR code download.
- Share kit: ready-made messages (WhatsApp, LinkedIn, Instagram) with the link pre-filled, plus the guidelines.
- Rank in the season and rank within their college.
- Certificates earned (download PDF, copy verification link).
- Season dates and a countdown to season end.

**Profile badge:** Bronze and above shows a "Verified Ambassador – Season N" badge on the ambassador's public InternFeel profile, linking to their certificate verification page.

**Leaderboard privacy:** show the ambassador's display name, college and approved count. Allow ambassadors to opt out of the public leaderboard in dashboard settings (they still count internally).

## Program landing page copy

Use this copy on `/ambassadors`, in this section order. Keep the site's existing tone and visual style.

**1. Hero**

- Headline: Become an InternFeel Campus Ambassador
- Subheadline: Help students on your campus share real internship experiences, so the next batch knows what they're walking into. Earn certificates, recognition and a shot at an internship with InternFeel.
- Primary button: Apply for Season 1
- Secondary button: See how it works
- Status line under buttons: Applications open 1–14 Jan 2027 (or "Applications closed – get notified for the next season" with an email capture)

**2. Why it matters**

Most students pick internships blind. Stipend, work, mentorship, culture: the real answers live in seniors' heads. InternFeel puts them in one place, verified and with an option to stay anonymous. As an ambassador, you help build that for your campus.

**3. What you do**

1. Get your personal ambassador link.
2. Share it with students, seniors and recent alumni who've done internships.
3. They post their experience (anonymously if they want) with proof.
4. Every experience our team approves counts toward your tier.

**4. What you get** (render the tier table from the Tiers section as cards, one per tier, Bronze → InternFeel Intern)

**5. Why students trust InternFeel**

- Every experience is manually reviewed with proof before it goes live.
- Contributors can post anonymously. Not even you, as ambassador, can see who wrote what.
- Proof documents are used only for verification. Link this line to the privacy policy.

**6. Who can apply**

Any student currently enrolled in a college in India, any year, any stream. You don't need to have done an internship yourself.

**7. Season timeline** (a simple horizontal timeline: applications → season → review → results)

**8. Leaderboard preview** (top 5 ambassadors and top 5 colleges, link to the full leaderboard; hide during `applications_open` when empty)

**9. FAQ** (from the Terms and FAQ section, as an accordion)

**10. Final CTA**

- Headline: Put your campus on the map
- Button: Apply now

## Application form

The form at `/ambassadors/apply` has 15 fields and should take under 5 minutes. Prefill name and email from the logged-in account.

| # | Field | Type | Required | Notes |
| --- | --- | --- | --- | --- |
| 1 | Full name | Text | Yes | Prefilled; used on certificates |
| 2 | Email | Email | Yes | Prefilled, read-only |
| 3 | WhatsApp number | Phone (+91) | Yes | For the ambassador group; never shown publicly |
| 4 | College name | Searchable select + "Other" | Yes | Reuse the site's college list if one exists; store a normalized college ID |
| 5 | City | Text | Yes |  |
| 6 | Course / degree | Text | Yes | e.g. B.Tech CSE, BBA, M.Sc |
| 7 | Current year of study | Select: 1st–5th, PG 1st, PG 2nd | Yes |  |
| 8 | Expected graduation year | Select | Yes |  |
| 9 | LinkedIn profile URL | URL | Yes | Needed for recommendations and spotlights |
| 10 | Instagram handle | Text | No |  |
| 11 | Have you done an internship? | Yes / No | Yes | Not a filter, only context |
| 12 | How many students, seniors or alumni with internship experience can you reach this season? | Select: 0–10, 11–30, 31–60, 60+ | Yes |  |
| 13 | Why do you want to be an InternFeel ambassador? | Long text, 50–500 characters | Yes |  |
| 14 | How will you reach people? (e.g. class groups, clubs, placement cell, seniors) | Long text, max 500 characters | Yes |  |
| 15 | Agreement | Checkbox | Yes | "I have read the Ambassador Guidelines and Terms, and I won't submit or encourage fake experiences or proof." Link both |

**Behaviour**

- Only accept applications while the season status is `applications_open`; otherwise show the closed message and an email capture for next season.
- One application per user per season. After submitting, show a confirmation screen and send the "Application received" email.
- Users who were Campus Leads last season skip review (auto-approved) and are labelled Senior Ambassador.

## Data model

Add five new tables and extend two existing ones. Names are suggestions; follow the codebase's conventions.

**New tables**

| Table | Key fields |
| --- | --- |
| `ambassador_seasons` | id, name ("Season 1"), slug, applications\_open\_at, applications\_close\_at, starts\_at, ends\_at, review\_ends\_at, status (draft / applications\_open / active / review / closed), tier\_thresholds (JSON: bronze 5, silver 15, gold 30), caps (JSON: recommendations 10, sessions 5, internships 3) |
| `ambassador_applications` | id, user\_id, season\_id, all form fields, college\_id, status (pending / approved / rejected / waitlisted), admin\_note, reviewed\_by, reviewed\_at, created\_at. Unique on (user\_id, season\_id) |
| `ambassadors` | id, user\_id, season\_id, application\_id, college\_id, referral\_code (unique), status (active / removed), is\_senior, leaderboard\_opt\_out, current\_tier (none / bronze / silver / gold), approved\_count (cached), created\_at |
| `ambassador_tier_events` | id, ambassador\_id, tier, reached\_at, certificate\_id |
| `ambassador_rewards` | id, ambassador\_id, season\_id, reward\_type (certificate, badge, wall\_of\_fame, live\_sessions, linkedin\_recommendation, spotlight\_post, campus\_lead, career\_session, intern\_offer, ambassador\_of\_month, best\_experience, top\_college), status (pending / fulfilled / skipped), note, fulfilled\_at |

**Certificates:** if the site already has a certificates table, extend it with certificate\_type (`contributor` / `ambassador`), tier, season\_id, revoked (bool) and revoked\_reason. Otherwise create `certificates` with id (public, non-guessable, e.g. `IF-AMB-S1-7K3Q9X`), user\_id, type, tier, season\_id, issued\_at, revoked, pdf\_url.

**Extend existing tables**

- **Referral or link-click tracking:** add `ambassador_id` (nullable) so a click or signup can be attributed to an ambassador link, separate from normal user referrals.
- **Experiences:** add `referred_by_ambassador_id` (nullable) and `referred_at`. Set at submission time; never changed after approval.

## Referral, attribution and tier logic

An ambassador earns credit only when an experience submitted through their link is approved by moderation during the season.

**Ambassador link**

- Format: `internfeel.com/r/a/{referral_code}`, or the site's existing referral URL pattern with a distinct ambassador prefix. The code is short, unique and readable, e.g. `iitb-7k3q`.
- Visiting the link stores the ambassador code in a first-party cookie and local storage for 30 days, logs a click, then redirects to the "Share your experience" page with the signup prompt.

**Attribution flow**

1. Visitor clicks an ambassador link → click logged, code stored.
2. Visitor signs up or logs in → if they are a new user, store the ambassador as their signup referrer.
3. User submits an experience → if an ambassador code is stored (or the user was signed up by an ambassador), set `referred_by_ambassador_id` on the experience.
4. Moderator approves the experience → increment that ambassador's approved count, then run the tier check.
5. Moderator rejects → no credit; the ambassador's dashboard shows the rejection reason category only.

**Attribution rules**

- Last ambassador link clicked wins, within the 30-day window.
- An ambassador's own link never credits themselves (match on user ID).
- An experience submitted outside the active season (before start or after end) gets no ambassador credit. Approval can happen during the review window.
- If an approved experience is later removed for fraud, decrement the count and re-run the tier check. If that drops the ambassador below a tier, revoke that tier's certificate and notify admin.
- Existing user referral links keep working unchanged. If both a user referral and an ambassador code exist, the experience is credited to the ambassador for program purposes; the user referral still records as it does today.

**Tier check** (run on every approval and every revocation)

1. Read the approved count for the ambassador in the current season.
2. Compare with the season's thresholds (bronze 5, silver 15, gold 30).
3. For each newly reached tier: create a tier event, generate the certificate, update the profile badge, create the reward rows, send the tier-up email.
4. Gold also creates `pending` reward rows for the LinkedIn recommendation and the spotlight post for admin to fulfil. If the cap is reached, mark extra ones `skipped` with a note.

**Season end job** (run when status moves to `review`, re-run at `closed`)

- Freeze the leaderboard snapshot.
- Compute Campus Lead per college (rank 1, minimum 30 approved, tie-breakers apply) and the top 3 nationally. Create `pending` reward rows for admin to confirm.
- Compute Top College of the Season (highest total approved across its ambassadors).

## Admin workflow

The admin section at `/admin/ambassadors` has five tabs so the founder can run a season in a few minutes a day.

**1. Seasons**

- Create and edit seasons: dates, thresholds, caps.
- Change season status with a confirmation step (moving to `review` triggers the season end job).

**2. Applications**

- Table: name, college, year, reach estimate, applied date, status. Filters by status and college.
- Detail view showing all answers, with Approve, Reject, Waitlist and an optional note.
- Bulk approve and bulk reject.
- Approving creates the ambassador record, generates the referral code, and sends the welcome email.

**3. Ambassadors**

- Table: name, college, tier, approved, pending, rejected, approval rate, last activity date.
- Flag ambassadors with an approval rate below 50% (with at least 5 submissions). This is a fraud signal for review.
- Actions: remove from program (with reason), revoke a certificate, add a manual note.
- Export to CSV.

**4. Rewards queue**

- All `pending` reward rows: LinkedIn recommendations, spotlight posts, Campus Lead confirmations, career sessions, internship offers, monthly awards.
- Mark each as fulfilled or skipped, with a note. Show remaining cap counts at the top ("Recommendations: 4 of 10 used").
- Buttons to award Ambassador of the Month and Best Experience of the Month (pick from a list).

**5. Overview**

- Season stats: active ambassadors, colleges covered, clicks, signups, submissions, approved, approval rate, ambassadors per tier.
- A daily approved-experiences chart for the season.

**Moderation integration**

- In the existing experience moderation queue, show an "Ambassador referral: {name}" label on referred submissions, so the moderator can watch for patterns (for example, many near-identical proofs from one link).
- Add a "Fraud" rejection reason. Selecting it also flags the referring ambassador for review.

## Emails and notifications

Send these 12 transactional emails through the site's existing email service. Show the same events as in-app notifications on the dashboard where the site supports them.

| # | Trigger | To | Subject | Key content |
| --- | --- | --- | --- | --- |
| 1 | Application submitted | Applicant | We got your InternFeel Ambassador application | Thanks; decision within 5 days; season dates |
| 2 | Application approved | Ambassador | You're an InternFeel Campus Ambassador! | Welcome; referral link; dashboard link; guidelines; WhatsApp group invite link (admin-set per season) |
| 3 | Application rejected | Applicant | About your InternFeel Ambassador application | Kind no; invite to keep sharing experiences and apply next season |
| 4 | Application waitlisted | Applicant | You're on the InternFeel Ambassador waitlist | We'll reach out if a spot opens |
| 5 | Season starts | All ambassadors | Season {N} is live: start sharing | Link, share kit, tier targets, end date |
| 6 | First approved experience | Ambassador | Your first experience is live! | 1 of 5 to Bronze; encouragement |
| 7 | Tier reached | Ambassador | You're now a {Tier} Ambassador | Certificate download, verification link, what's unlocked, next tier target |
| 8 | Referred experience rejected | Ambassador | A referred experience wasn't approved | Reason category only (e.g. proof unclear); no identity details. Batch into a daily digest |
| 9 | Weekly progress (Mondays) | Active ambassadors | Your week on InternFeel | Approved this week, total, rank, gap to next tier, days left |
| 10 | 2 weeks before season end | Active ambassadors | 14 days left in Season {N} | Progress, next-tier gap, push to finish |
| 11 | Season results | All ambassadors | Season {N} results are in | Final tier; certificates; Campus Leads, top college, Wall of Fame link; next season date |
| 12 | Removed from program | Ambassador | Your InternFeel Ambassador status | Reason; certificates revoked if applicable |

All ambassador emails include an unsubscribe link for the weekly and reminder emails (numbers 9 and 10). The others are transactional.

## Ambassador guidelines and share templates

Show the guidelines on the dashboard and as a public page at `/ambassadors/guidelines`. The share templates go into the dashboard share kit with the ambassador's link filled in.

**Do**

- Share your link once in class, club and batch groups, then talk to people one-to-one.
- Reach out to seniors and recent alumni. They have the most internship experiences.
- Tell people they can post anonymously and that proof is used only for verification.
- Help people find acceptable proof (offer letter, completion certificate, stipend email, ID card).
- Ask for honest, detailed experiences, good or bad.

**Don't**

- Post the same message repeatedly in groups or message people who said no.
- Write experiences for others, edit their proof, or ask friends to make anything up.
- Ask anyone what they wrote, or try to find out who posted an anonymous experience.
- Promise rewards to contributors, or claim you work for InternFeel.
- Share your link in placement cell or official college channels without permission.

**Share templates**

WhatsApp (group message, post once):

> Hey everyone! If you've done an internship (even a short or unpaid one), please share your experience on InternFeel. It helps juniors know what the stipend, work and culture are actually like before they apply. You can post anonymously, and every post is verified. Takes about 10 minutes: {link}

WhatsApp (one-to-one to a senior or alum):

> Hi {name}! I'm an InternFeel Campus Ambassador for {college}. You interned at {company} right? Would you share your experience on InternFeel? Juniors would really benefit, and you can post anonymously. You also get a contributor certificate once it's approved: {link}

LinkedIn post:

> I've joined InternFeel as a Campus Ambassador for {college} for Season {N}. Most of us pick internships without knowing what they're really like. InternFeel collects verified internship experiences from students, with an option to stay anonymous. If you've interned anywhere, your experience could help someone choose better. Share yours here: {link} #internships #students #careers

Instagram story text:

> Did an internship? Tell juniors what it was really like. Anonymous option, verified posts. Link below ↓

**Ambassador WhatsApp community:** the admin sets an invite link per season, shown on the dashboard and in the welcome email. Weekly nudges are posted there manually.

## Terms and FAQ

Publish the terms at `/ambassadors/terms` and the FAQ as an accordion on the landing page. Have the terms reviewed before launch; this is not legal advice.

**Program terms (summary)**

1. The Ambassador role is voluntary and unpaid. It is not employment, and ambassadors do not represent InternFeel in any official or legal capacity.
2. Only experiences approved by InternFeel moderation during the season count. Moderation decisions are final.
3. InternFeel may change thresholds, rewards or season dates. Changes are announced on the program page and do not remove tiers already earned.
4. Founder-time rewards (LinkedIn recommendations, 1:1 sessions, internships) are limited and go to top performers in rank order.
5. Fraud, fake proof, harassment or misuse of the InternFeel name leads to removal and revoked certificates.
6. Contributor anonymity is absolute: ambassadors never get access to who wrote an anonymous experience, its text before publishing, or any proof.
7. Ambassador name, college and count may appear on the public leaderboard and Wall of Fame unless the ambassador opts out.
8. Ambassador data is handled per the InternFeel privacy policy.

**FAQ**

- **Do I need to have done an internship?** No. You help others share theirs.
- **Does it cost anything?** No, never.
- **Is it paid?** No. Rewards are certificates, recognition, a founder recommendation, career sessions and internship opportunities for top performers.
- **Can I bring experiences from people outside my college or batch?** Yes. Seniors, alumni and friends at other colleges all count, as long as they use your link.
- **What counts as an experience?** One internship experience, submitted with proof and approved by our moderation team.
- **Can I see what people wrote?** You can see the status of each experience you referred (pending, approved, not approved). Not who wrote it or what it says.
- **How long does approval take?** Usually within 48 hours.
- **What if someone used my link but it didn't count?** It may be pending, rejected, or submitted outside the season. Your dashboard shows the status. Contact us if something looks wrong.
- **Can my own experience count?** It earns you a contributor certificate, but doesn't count toward your ambassador tier.
- **How is the Campus Lead chosen?** The top ambassador at each college at season end, with at least 30 approved experiences.
- **Can I be an ambassador again next season?** Yes. Apply again; Campus Leads get a guaranteed spot.
- **How do employers verify my certificate?** Each certificate has a QR code and link to a public verification page.
- **Who do I contact?** Email contact@internfeel.com.

## Build order and acceptance criteria

Build in six phases. Each phase must pass its checks before the next starts. Phases 1–4 are the minimum needed to launch Season 1.

1. **Foundations:** data model, season admin, ambassador link and attribution.
   - [ ] Admin can create a season with dates, thresholds and caps, and change its status.
   - [ ] An ambassador link sets the cookie, logs a click and redirects to the share page.
   - [ ] An experience submitted after clicking the link stores `referred_by_ambassador_id`; the ambassador's own submissions never do.
   - [ ] Existing user referral links still work exactly as before.
2. **Applications:** landing page, application form, admin review, approval and rejection emails.
   - [ ] Landing page shows correct copy and open/closed state for the season status.
   - [ ] Logged-out users are asked to log in or sign up before applying; one application per user per season.
   - [ ] Approving an application creates an ambassador with a unique code and sends the welcome email.
3. **Credit and tiers:** approval hook, tier check, certificates, verification page, badge.
   - [ ] Approving a referred experience increments the count once; rejecting does nothing.
   - [ ] Reaching 5, 15 and 30 issues the right certificate, badge and email, exactly once each.
   - [ ] `/verify/{id}` shows valid or revoked correctly; certificate IDs are not guessable.
   - [ ] Fraud removal decrements the count and revokes a tier if the count falls below it.
4. **Ambassador dashboard:** progress, referral list (status only), share kit, certificates.
   - [ ] Dashboard never exposes a contributor's identity, text or proof; anonymous ones show as "Anonymous contributor".
   - [ ] Copy-link, QR download and share templates work on mobile.
5. **Public pages and rewards:** leaderboard, Wall of Fame, rewards queue, season end job.
   - [ ] Leaderboard respects opt-out and shows ambassador and college rankings.
   - [ ] Season end job computes Campus Leads, top 3 and top college with tie-breakers, and creates pending reward rows.
   - [ ] Rewards queue shows remaining caps and blocks fulfilling beyond them.
6. **Engagement:** weekly progress email, season reminder, digests, admin overview stats.
   - [ ] Weekly and reminder emails go only to active ambassadors and honour unsubscribe.

**Across all phases**

- [ ] All new pages are mobile-first and match the site's existing design.
- [ ] Ambassador pages require an active ambassador session; admin pages require admin role.
- [ ] No paid services added.
