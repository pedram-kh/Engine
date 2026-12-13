# PL-9 plan: AI help in the production line

**Date:** 2026-12-13. **Branch:** `pl`, tip `e1f57f00`. **Status:** DRAFT, no question ruled yet. No code was written, no provider was called.
**Inputs:** the reviewer's brief of 2026-12-13, `pl-9-inventory.md` (citations live there).
**PROD-DATA RISK: LOW.** No existing row is written or changed. Three new tables, empty at deploy. Three existing PL tables get a wider rule on one
column (`origin` may also be `ai`); they exist on staging, not on production. Migrations are schema only, `lock_timeout` first, rehearsed up, down,
up on PostgreSQL 16, 17 and 18. No data command.
**Flag:** one new flag, `ai_enabled`, off at deploy. Flipped only by Pedram.

---

## 1. What is built

A person on a strategy or script page can press a button and get a **draft**. The draft stands in its own box, marked as an AI draft. The person
edits it, accepts it or throws it away. Only then does the text go where a typed text would go, through the same door and under the same rules.

Drafts for: USPs, the messaging matrix, concepts, scripts, and the translation of scripts. Plus a subtitle check, in a smaller form (§11).

**Not built:** drafts of personas (the design has no button for it), anything in the client portal or the creator's app, automatic runs of any
kind, a chat, reading videos.

Everything keeps working by hand. With the flag off there is no button, no request and no cost.

---

## 2. The provider

### 2.1 Comparison

Read on 2026-12-13 on the providers' own pages (§17), unless marked. **Said openly: I am Claude, a model made by Anthropic, and one of the options
is Claude.** The reviewer should weigh the recommendation with that in mind. The table gives what each page says.

|                                         | Claude through Amazon Bedrock                                                                                | OpenAI, direct                                                           | Mistral, direct                                                                    | DeepL                                              |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------- | -------------------------------------------------- |
| Can do all five features                | Yes                                                                                                          | Yes                                                                      | Yes                                                                                | **Only translation**                               |
| Where data is processed                 | With the EU route, called from Frankfurt or Ireland: only Frankfurt, Stockholm, Milan, Spain, Ireland, Paris | In Europe, for customers OpenAI finds eligible; through their sales team | EU and EFTA with the EU address; some data may be handled elsewhere                | "DeepL has the right to determine the location"    |
| Kept                                    | Can be set to keep nothing. Only their largest models require 30 days; we would not use those                | Up to 30 days for abuse checks; keeping nothing needs approval           | Keeping nothing on request, with reasons, approved one by one                      | Temporarily; up to 72 hours "in exceptional cases" |
| Used for training                       | No; not shared with the maker of the model                                                                   | No, unless we opt in                                                     | **Their pages disagree:** one says never, the help page shows a switch to turn off | No, on paid plans                                  |
| Price per million tokens in / out (USD) | Sonnet 5.5: 2.00 / 10.00, plus 10% for the EU route                                                          | GPT-6.2 Sol: 2.00 / 10.00, plus 10% for Europe                           | Large 4: 0.70 / 2.10, plus 10% for the EU address                                  | Not readable on their pages                        |
| Contract                                | The AWS agreement we already need for hosting; billed on the AWS bill                                        | A new processor, a new agreement, eligibility first                      | A new processor, a new agreement                                                   | A new processor, a new agreement                   |
| Quality in our 24 languages             | Published scores cover only Spanish, Portuguese, Italian, French and German of ours                          | Not read                                                                 | Not read                                                                           | Their language page could not be read              |

### 2.2 Recommendation

**Claude (Sonnet 5.5) through Amazon Bedrock, with the EU route.** Reasons, in order:

1. The data stays with AWS, where all our data already is, and in the EU. No new company gets it: AWS states that inputs and outputs are not shared
   with the maker of the model.
2. It can be set to keep nothing, by us. The setting is made per AWS region, by a command, not on a screen.
3. The library is already in our product. No new package.
4. Amazon Bedrock also offers models of other makers, so a later change may need no new company. Which of them run inside the EU: not checked.

Mistral is clearly cheaper, and at our size the difference is a few dollars per wave (§3). Price should not decide; quality in the languages should,
and nobody publishes that for our languages. So: **a small trial before chunk 2** (§14, Q12).

**Anthropic's own service is out:** their page offers only "global" and "US" for processing.

**The global route of Bedrock is out as well:** it is cheaper, without the 10%, and may process anywhere in the world. The EU route is fixed in the code, not a
setting, and a test pins it.

### 2.3 Not verified

- The exact price on the Bedrock page: its tables could not be read. The figures are Anthropic's list prices plus the 10% named on their page.
- Whether our AWS account gets Sonnet 5.5: AWS may set conditions per model; the colleague sees it in the AWS console. If not, the model before it,
  Sonnet 5, has the same list price and the same EU route.
- That "keep nothing" works for Sonnet 5.5 by name. The page lists which models require keeping, and Sonnet 5.5 is not on the list. It fails on the
  safe side: with "keep nothing" set, AWS blocks a model that would have to keep data.
- Which AWS region staging and production run in, and the date the AWS agreement was accepted (our register says "not recorded").
- Quality in any of our languages, the time a run takes, and how often a model refuses.
- Nothing here is legal advice. Jordan reads the contract side (Q6).

### 2.4 One interface

One contract in our code, `AiProvider`, with three versions: **fake** (the default, and the only one in tests), **bedrock**, and **off**. The real
one lives in one folder, and a test fails if any other file names it. The model's name is a setting.

The key: an AWS access that can do one thing, call this model through the EU route. One for staging, another for production, kept in the server's
settings, never in the repository, a document, a log or the chat. It is made by the colleague.

---

## 3. What it costs

**These are estimates from assumed text sizes; no run was made.** USD, with the 10% for the EU route.

| One run                      | Sonnet 5.5 | Opus 5.5 (the larger model) |
| ---------------------------- | ---------- | --------------------------- |
| USPs, from the answers       | 0.05       | 0.10                        |
| USPs, with a brief file      | 0.13       | 0.26                        |
| Matrix, one market           | 0.08       | 0.16                        |
| Concepts, one market         | 0.15       | 0.30                        |
| One script                   | 0.08       | 0.16                        |
| One script into one language | 0.04       | 0.08                        |

| One wave                                       | Each thing once | Each thing three times | With Opus 5.5 |
| ---------------------------------------------- | --------------- | ---------------------- | ------------- |
| Small: 1 market, 6 scripts, 1 language         | 1.10            | 3.30                   | 2.20 to 6.50  |
| Middle: 2 markets, 12 scripts, 1 language      | 2.00            | 6.10                   | 4.10 to 12.20 |
| Large: 4 markets, 40 scripts, 2 languages each | 7.60            | 22.70                  | 15 to 45      |

**In plain words: a wave costs about 1 to 8 dollars, and up to about 23 if people ask for everything three times.** Scripts and translations are most
of it. The reader should allow for an error of two times in either direction until real runs are counted.

Assumed tokens (pieces of words, what is billed) in / out per run: USPs 8,000 / 3,000 (with a file 38,000 / 4,000); matrix 6,000 / 6,000; concepts 8,000 / 12,000; script
6,000 / 6,000; translation 4,000 / 3,000. "Out" includes the model's own thinking, which is billed.

---

## 4. The limit

Three walls, so that a mistake in one does not become a bill:

1. **Per run:** 0.50 USD at most. The run is given a maximum length; what cannot fit is refused before it starts.
2. **Per agency and month: 50 USD** (Q2). That is two large waves with everything asked three times, or about eight middle ones.
3. **For the whole platform and month: 250 USD.** The flag switches AI on for every agency at once, so there must be one roof.

Independent of our code, the colleague sets a budget alarm in AWS.

**How it counts.** Before a run starts, its highest possible cost is set aside under a lock. Two people pressing at the same second cannot pass the
limit together. When the run ends, the real cost replaces it. A failed run does not count against the agency; it counts against the platform's roof,
because the provider may still bill it.

**What a person sees.** At 80%: a quiet line beside the button, "Most of this month's AI budget is used". At the limit: the button is off, with "This
month's AI budget is used up. You can keep working by hand. It starts again on 1 January." No amounts are shown to staff. Admins and managers of the
agency see used and limit on the same line. Nothing else on the page changes.

Changing a limit is a setting on the server, made by the colleague. A screen for it is not in this sprint.

---

## 5. Runs and drafts

### 5.1 Where a draft lives

**In its own table, never in the live ones.** The client reads USPs, personas and the matrix live, so a draft stored there would be in front of the
client at once.

| Table             | Holds                                                                                                                                                                                                                                           |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ai_runs`         | Who asked, for what (feature, wave, market, script, language), when, state, provider, model, the number of our instruction text, sizes in and out, cost, duration, a failure code, and **which fields** were sent. Never the text that was sent |
| `ai_drafts`       | One row per proposed thing (one USP, one cell, one concept, one script, one language of a script): the proposed text, its state (proposed, accepted, accepted after editing, thrown away, replaced), who decided and when, and what it became   |
| `ai_usage_months` | Per agency and month, and for the platform: set aside and spent. The row that is locked                                                                                                                                                         |

Cost is stored in millionths of a dollar, because one run costs less than a cent's rounding allows. The house rule is whole cents; this is the one
exception, and the reason is written in the migration.

**What the log does not hold.** The design review wanted "prompt, model, output". The plan stores the model, the number of the instruction text, the
names of the fields sent, and the output as the draft. It does not store the sent text: it would be a second copy of client-written text that has to be
protected and erased (Q8).

### 5.2 On the screen

- A box in violet, as the design draws the agent, with the words "AI draft" and "Nobody sees this until you accept it" (the wording against the
  design's "Catalyst Agent" is Q10).
- **USPs:** the proposed cards under the real ones; each can be edited in place, accepted or thrown away; "Accept all".
- **Matrix:** the proposal is shown in the **empty** cells, in violet. Per cell or all at once.
- **Concepts:** proposed cards beside the real ones.
- **Scripts:** "Generate first script" for a creator with no script; a side-by-side view when there is one.
- **Translation:** a proposal under each empty field of the language, with the English above it.
- A proposal stays until someone decides, also after closing the page. Asking again replaces only proposals nobody has decided.

**Difference from the design:** the design writes AI text straight into the page and tags it; here it waits outside. The design's "Regenerate · keep my
edits" becomes: ask again, get proposals for the cells that are empty or still hold untouched AI text.

### 5.3 What "accept" does

It calls the **same service as typing by hand**. So the same limits, locks, rights, warnings and audit rows apply, and nothing is written twice. All
accepted things of one press are saved together or not at all.

**The walls around approved and hand-made text, checked on the server:**

| Place                         | Rule                                                                                                                       |
| ----------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| USPs                          | Accepting only **adds**. It never changes a USP                                                                            |
| Matrix                        | Only empty cells, or cells with AI text that no person touched. Never a cell a person wrote                                |
| Concepts                      | Only adds                                                                                                                  |
| Scripts                       | Makes a new script, or fills **empty** fields of one that is Draft. In review, with the client, or Approved: refused       |
| Translation                   | Only empty fields, or untouched AI text. Same states as scripts                                                            |
| A section the client approved | **Refused**, with "The client approved this. Change it by hand if you need to." A person can still do it by hand, as today |
| A section the client can see  | Allowed, but the button then says "Accept · the client sees it at once"                                                    |

Accepting a matrix cell adds an angle to the persona, as typing does; if the personas are approved, they will read "changed since approval", as today.
The box says so before accepting.

**The record.** Every draft keeps who accepted it and when; the audit log gets one row for the run and one per decision, with ids and counts only. The
live text carries the mark `ai` (one word for all four places; the older plans had two).

---

## 6. Safety of what goes in and what comes out

Client answers, brief files and anything a person typed are **data**. Someone could write "ignore your instructions and…" into an answer.

- The instructions are ours, fixed in the code and numbered. The data follows in a separate, labelled part, each field by its name. The instructions say
  that nothing in that part is a command.
- **The AI can do nothing.** It gets no tools, no links to open, no access to our system. It receives text and returns text. Everything that happens
  after that is done by a person pressing a button.
- The answer must have an exact form. Our code checks it: right fields, our lengths, only ids that we sent. Links, e-mail addresses and code in the
  answer are removed. An answer that does not fit is thrown away, not repaired by guessing.
- One thing stays: a planted text can still make a draft bad or odd. The person who reads it is the wall. That is why there is no automatic accept.

**What is never sent** is a list in the code, the other way round: each feature has the list of the fields it may send (inventory §4), and anything not
on the list cannot go. Pinned by a test that fills every field of a brand, a wave and a creator with a marker word and looks for the markers in the
request.

Before sending, e-mail addresses and phone numbers in free text are blanked. **Names of people in free text cannot be found reliably; they can go out.**
This has to be said in the privacy text.

**Names and walls stay as they are.** No client person's name to the editor, no internal text to the client. The AI features have no page in the portal,
in the editor's pages or in the creator's app. One old gap is close by: the internal reason of a matrix cell can reach a creator when a persona has no
angle line. The AI's reason is therefore shown with "A creator may read this" (Q11).

---

## 7. When it goes wrong

| What happens                      | What the person sees                                                       | What is saved                 |
| --------------------------------- | -------------------------------------------------------------------------- | ----------------------------- |
| It takes long                     | "Writing a draft…". They can leave; the draft waits here                   | The run                       |
| The provider is down or slow      | One retry by itself, then "The AI service did not answer. Try again later" | The run, failed               |
| It refuses                        | "The AI could not write this one"                                          | The run, refused              |
| The answer does not fit the form  | One retry, then "The AI's answer could not be used"                        | The run, failed. **No draft** |
| Our worker stops in the middle    | After 15 minutes the run is closed as failed                               | The run, failed               |
| Two people press the same button  | The second one gets the run that is already going                          | One run                       |
| USPs changed while it was writing | The draft says "The USPs changed after this was written"                   | The draft                     |

A draft is saved only when the whole answer was checked. A run is never repeated because of a restart: it would be paid twice.

**The runs get their own worker**, as long erasures have. The normal worker does one thing at a time, and a two-minute run would hold up every mail.
This is a change on every server (§16).

The page asks the server every three seconds while a run is going, as the wave copy does. **No bell** in this sprint: the design promises one, one new
kind of bell touches ten files and 24 languages, and a run is expected to take a minute or two (not measured).

---

## 8. Who may press

The people who may write the same text by hand today: **admin, manager and staff** (Q4). Editors, client people and creators: never; for them the
address answers "not found". Rate limit: 20 runs per person and hour, besides the money limit.

---

## 9. Erasure and keeping

- **Draft texts are deleted** 90 days after the decision, or 90 days after they were written if nobody decided. The run stays without any text, 24 months,
  for the cost record. One new daily job does both, and the 15-minute closing of dead runs is a second one.
- **A creator is erased:** drafts of scripts made for them are deleted at once. No run or draft holds their name; the link goes through the script.
- **A client person is deleted:** their contact details were never sent. Text they wrote can live on in a draft for up to 90 days; what was accepted is the
  agency's text, as today.
- **A brand is archived:** its drafts can no longer be opened, and go after the 90 days.
- **An agency member is removed:** their name stays on what they accepted, as on everything else.
- **At the provider:** nothing to erase, if "keep nothing" is set. The deploy checks that it is.
- All three tables and the audit rows are registered in the erasure register; its tests fail otherwise.

---

## 10. The flag

**One flag, `ai_enabled`**, which needs `strategy_enabled` (Q7). Each button also needs the flag of its own page, as the page does. One flag per sprint is
the standing rule. Two things stand apart from it: with no provider set on a server, the flag shows the buttons off with "AI is not set up here"; and the
money limit.

**It is for the whole platform.** On production it would give AI to every agency at once. Since it must not go on before the privacy text is live, that
is a step on the list, not a technical problem.

---

## 11. The subtitle check

**Recommended: in, but smaller, and last.**

|                                              | In the design         | In PL-9                                                                                                                     |
| -------------------------------------------- | --------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| Wording and spelling against the script      | Read from the picture | From a **subtitle file or pasted text** the editor adds to the ad, compared by plain code. No AI, no cost, nothing sent out |
| Timing                                       | Yes                   | No                                                                                                                          |
| Subtitles are really in the picture          | Yes                   | **No. The screen says so**                                                                                                  |
| Format and length                            | Yes                   | Exists already, shown on the same card                                                                                      |
| Sound level, safe zones, end card            | Yes                   | No                                                                                                                          |
| The line for the client, "24/24 lines match" | Yes                   | **No.** We could not stand behind it                                                                                        |

Compared with: what the creator actually said, where that is stored and the footage was approved; otherwise the approved script. A difference never blocks
an upload. The editor can mark it as intended, with a reason the agency sees.

**Why not from the picture now.** It needs still pictures of every ad, the creator's face sent to the provider, and a model that reads Slovak or Greek
subtitles without mistakes. None of that is proven. A check that raises false alarms is worse than none. It can be tried later on ten real ads and then
decided.

**It only makes sense if the editors can hand over a subtitle file.** Most editing programs can export one; whether Pedram's editors work that way is Q9.
If not, chunk 3 is dropped and the check moves to later.

---

## 12. Chunks

**Three chunks, the third small.** Two would also do, if Q9 is answered with no.

| Chunk                                     | What                                                                                 | Size | What Pedram walks                                                                                                                                                                                                                                                                                                 |
| ----------------------------------------- | ------------------------------------------------------------------------------------ | ---- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **PL-9.1 The base, USPs and matrix**      | Provider, runs, limit, worker, flag, drafts and accepting; USP drafts; matrix drafts | L    | First the PL-8X re-check (X1 to X6, XA to XL). Then: a USP draft from the brand's answers, edit one, accept two, throw one away; a matrix draft; a cell he wrote himself stays; an approved section refuses; the client portal shows nothing before accepting; the limit reached; the provider down; the flag off |
| **PL-9.2 Concepts, scripts, translation** | The three kinds of drafts                                                            | L    | Concepts from the matrix; a first script for a creator; translation into two languages; an approved script refuses; English changed after translating; the brief to the creator holds only what was accepted                                                                                                      |
| **PL-9.3 Subtitle check**                 | Text file against script                                                             | S    | An editor adds a file with three mistakes; marks one as intended; the agency sees it; an ad without a file works as before                                                                                                                                                                                        |

Each chunk in two stages, as always: the backend with its tests and a green CI, then the screens, then the walk. The small trial of quality (Q12) sits between
PL-9.1 and PL-9.2.

---

## 13. Tests

**No automated test calls a real provider.** Today nothing in the project would stop one, so the first thing built is a wall: in tests the real version
refuses to start, and a test proves it.

**The machine can test**, with the fake provider: every state and failure in §7; the limit with two runs at the same moment (PostgreSQL); all walls in
§5.3, each with the case where accepting does work; that only listed fields are sent (§6); hostile answers (a link, code, an unknown id, text that is too
long, an order to do something); that the portal, the creator's app and the editor's pages are the same before and after a draft; that nothing is saved on a
failure; roles, walls, erasure; the flag off: no node and no request. Each wall is broken once and seen red.

**The machine cannot test** whether a draft is good, whether the Slovak is natural, or whether a planted text still bends a draft.

**So Pedram reads.** For each of the five features three fixed examples, fifteen in all, with invented brands that look real, one of them with a planted
"ignore your instructions". They are run once against the real provider, only on his word, with invented data only, for less than 2 USD. For each he answers:
would I accept this, with small changes, or not at all. The same fifteen are kept and read again when the model changes.

---

## 14. Open questions

| #   | Question                                                                 | Recommendation                                                                                                                   | Reason                                                                                                                                                |
| --- | ------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| Q1  | Which provider?                                                          | Claude Sonnet 5.5 through Amazon Bedrock, EU route only                                                                          | The data stays with AWS in the EU, keeps nothing, no new company                                                                                      |
| Q2  | The monthly limit?                                                       | 50 USD per agency, 250 USD for the platform, 0.50 USD per run                                                                    | Enough for two large waves with everything asked three times; a mistake stays small                                                                   |
| Q3  | Must a person accept every output?                                       | Yes, always. No "accept automatically", now or as a setting                                                                      | The client sees strategy pages live; a wrong claim about a product is the agency's responsibility                                                     |
| Q4  | Who may press the buttons?                                               | Admin, manager and staff                                                                                                         | The same people may write the text by hand; the limit protects the money                                                                              |
| Q5  | Is the client told that a draft was made with AI?                        | Not on each text. Yes in general: in the privacy text, before the flag goes on                                                   | Once a person accepted it, it is the agency's text. The portal says today "our team uses your answers"; that sentence must stay true                  |
| Q6  | The privacy text: who writes it?                                         | Jordan writes and approves; I give the exact list of fields, places and times. The flag stays off on production until it is live | It is a legal text. The portal has none today and needs a link. Jordan also answers whether the EU's AI law asks for a notice: **not verified by me** |
| Q7  | One flag, or one per feature?                                            | One, `ai_enabled`                                                                                                                | The standing rule; four more switches would help nobody                                                                                               |
| Q8  | Keep the text that was sent, in the log?                                 | No: only which fields, plus sizes and the draft                                                                                  | A second copy of client text to protect and erase. The cost: a bad draft is harder to explain later                                                   |
| Q9  | Can the editors hand over a subtitle file or text with an ad?            | Ask them. Yes: build PL-9.3. No: drop it and decide on the picture later                                                         | Without it there is nothing safe to compare                                                                                                           |
| Q10 | What is it called on the screens?                                        | "AI draft", not the design's "Catalyst Agent"                                                                                    | It says what it is. This departs from the design, so it needs a ruling                                                                                |
| Q11 | The internal reason of a matrix cell can reach a creator. Close the gap? | Yes, in PL-9.1: the script's brief stops using it                                                                                | It is a gap today, by hand as well; with AI more reasons will be written                                                                              |
| Q12 | A small trial of quality before PL-9.2?                                  | Yes: five invented scripts into three languages with a native reader at hand, Claude against Mistral                             | Nobody publishes quality for our languages, and Mistral is cheaper                                                                                    |
| Q13 | May a brief file be sent?                                                | Yes: one PDF, picked by a person each time, with "This file goes to the AI service" beside it. Never chosen by the system        | The design wants it; nobody knows what is inside a file                                                                                               |
| Q14 | Which languages may be translated?                                       | The 23 of the app besides English, and Norwegian. Irish and Maltese with a warning. The other eight of the list later            | For Serbian we do not even store the alphabet; the rest was never looked at                                                                           |
| Q15 | The creator's own words back into English (frame 13)?                    | Later, not in PL-9                                                                                                               | It sends a creator's personal words out, and nothing depends on it                                                                                    |
| Q16 | Visuals, B-roll and setting in the local language (frame 12)?            | Later                                                                                                                            | They exist in one language only; it changes the script, its frozen versions and the creator's app                                                     |

**Before any real key is set anywhere, also for the fifteen examples:** the AWS row in `docs/compliance/dpa-registry.md` must say who accepted the agreement
and when. That is our own rule. It needs Pedram or the colleague.

---

## 15. Documents to change when PL-9 is built

`docs/ACTIVE-PHASE.md` and the Phase 1 and Phase 3 specs (AI was planned for later); `docs/06-INTEGRATIONS.md`; `docs/feature-flags.md`;
`docs/compliance/dpa-registry.md` and the privacy text; `docs/runbooks/production-queue-worker.md` (the third worker); `docs/security/tenancy.md`; the sprint
table ("5" chunks).

---

## 16. FOR THE STAGING DEPLOY

Pedram, 2026-12-13: **staging is deployed after PL-9, not before.** This list runs through PL-9; each PL-9 review repeats it with what was added. Names only, no
values. Staging runs `d710c0cf`; everything since then comes with this deploy.

### From PL-7, PL-8 and PL-8X (read in git, `d710c0cf` to `e1f57f00`)

**Migrations, 19, in order:** `2026_12_08_100200` to `100203`, `2026_12_08_100300`, `100301`, `2026_12_09_100400` to `100403` (PL-7, ten);
`2026_12_09_100500` to `100506` (PL-8, seven); `2026_12_12_100600` (PL-8 walk fixes); `2026_12_13_100700` (PL-8X).

**Settings:** API: `FRONTEND_PORTAL_URL` (existed; now also decides which portal may call), `PORTAL_COOKIE_DOMAIN`, `TRUSTED_PROXIES`. Portal build:
`VITE_API_BASE_URL`, `CATALYST_PORTAL_STORAGE_ORIGIN`.

**Scheduled jobs:** `editing:uploads-sweep`, every 15 minutes.

**Flags:** `member_removal_enabled`, `editing_enabled`, `client_ad_review_enabled`; off at deploy.

**Checks after the deploy:**

- Portal sign-in works (it does not today); steps in `pl-8-plan.md` §2.12.
- The real address of a visitor arrives, not the proxy's.
- The bucket allows the portal's and the platform's address to play videos (reading in parts) and to upload in parts.
- `php artisan migrate:status`: all 19 ran.
- The queue worker and the scheduler run, and were restarted after the deploy.
- The mails of PL-7 and PL-8 arrive in a real mailbox.
- An ad of about 2 GB uploads and plays; Safari once.
- The items of 2026-12-07 that were "not confirmed" in the deploy log.

### Expected from PL-9 (to be made exact by each review)

**Migrations:** three new tables; the wider rule on `origin` for concepts and the two script text tables. PL-9.3: one table for the subtitle text.

**Settings:** `AI_PROVIDER`, `AI_MODEL`, `AI_REGION`, `AI_AWS_KEY_ID`, `AI_AWS_SECRET`, `AI_LIMIT_AGENCY_MONTH`, `AI_LIMIT_PLATFORM_MONTH`,
`AI_LIMIT_RUN`. The names may still change.

**Scheduled jobs:** one daily (old drafts and runs), one every 15 minutes (runs that stopped).

**Workers:** a third one, for the AI queue, in the server's supervisor file.

**Flag:** `ai_enabled`, off.

**At AWS, by the colleague:** access to the model; a key that can only call it through the EU route, different from production's; "keep nothing" set in that region;
the logging of requests left off; a budget alarm.

**Checks after the deploy:** one run with invented data works and its cost is in the log; the key is refused for another model and for the global route; the AI
worker runs and mails are not held up while a draft is written; with the flag off there is no button.

---

## 17. Sources read on 2026-12-13

- Claude on Bedrock, regions and the 10%: https://platform.claude.com/docs/en/build-with-claude/claude-in-amazon-bedrock
- Where the EU route processes, and that the model reads no video or sound: https://docs.aws.amazon.com/bedrock/latest/userguide/model-card-anthropic-claude-sonnet-5-5.html
- Keeping data: https://docs.aws.amazon.com/bedrock/latest/userguide/data-retention.html and https://docs.aws.amazon.com/bedrock/latest/userguide/abuse-detection.html
- Training and sharing (read as a summary of the page): https://aws.amazon.com/bedrock/faqs/
- Claude prices: https://platform.claude.com/docs/en/about-claude/pricing
- Anthropic's own regions: https://platform.claude.com/docs/en/manage-claude/data-residency
- Scores per language: https://platform.claude.com/docs/en/build-with-claude/multilingual-support
- OpenAI (read as summaries): https://developers.openai.com/api/docs/guides/data-residency, https://developers.openai.com/api/docs/guides/your-data, https://developers.openai.com/api/docs/pricing
- Mistral (read as summaries): https://docs.mistral.ai/inference/pricing, https://docs.mistral.ai/inference/regional-inference.md, https://mistral.ai/cloud/inference/, https://help.mistral.ai/en/articles/455207-can-i-opt-out-of-my-input-or-output-data-being-used-for-training
- DeepL (read as summaries; the licence not to its end): https://www.deepl.com/en/pro-license, https://developers.deepl.com/docs/getting-started/about

Not readable: the price tables on https://aws.amazon.com/bedrock/pricing/ and DeepL's table of languages.
