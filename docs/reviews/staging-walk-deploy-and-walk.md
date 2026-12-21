# Staging walk build: the message for Mohammad, the walk list, the list for phone build 8

Written 2026-12-21, before the push. **Nothing here has been pushed or deployed.** The commit in the message is filled in after the push, once its CI run is green.

## 1. The message for Mohammad (staging only)

> Hi Mohammad, a staging deploy, please. Staging only, not production.
>
> **Commit:** branch `pl` at `<COMMIT, filled in after CI is green>`. Please deploy exactly this commit.
>
> **What:** the API and all three web apps (platform, admin, portal), all from this commit. The API last ran `f6bed6ca`, the web apps `d21b27a7`. This deploy also carries three small fixes that were pushed earlier and never deployed (up to `e2a44d96`): the Accept box on a wave campaign, the Progress pop-up, and the order of the board's cards.
>
> **Order:**
>
> 1. Take a database snapshot.
> 2. Run the four migrations BEFORE the new API code serves requests. They only add empty columns and one new table; no row is changed. The current API code keeps working with them.
>    - `2026_12_21_101100_add_concept_to_wave_scripts_table`
>    - `2026_12_21_101200_create_client_reply_reads_table`
>    - `2026_12_21_101300_add_refilm_note_to_footage_clips_table`
>    - `2026_12_21_101400_add_hold_to_editing_jobs_table`
> 3. Deploy the API and restart the queue workers, so that they load the new code.
> 4. Deploy the three web apps straight after the API. Please do not leave the old platform app with the new API: with it, nobody can release an editing job.
> 5. Run `php artisan portal:check-storage-origin` on the API server, after the portal is live. It changes nothing. It must end with "OK: the portal allows the storage origin for uploads, pictures and video." If it says "NOT OK", please send me its lines and do not change anything yet.
>
> **New settings:** none. **New feature flags:** none. **New workers or scheduled jobs:** none. Please leave the storage address style as you set it.
>
> **Please never run a `walk:` command or a walk seeder on staging.**
>
> **Please send back:** the commit each of the four was built from; the output of `migrate`; that the workers were restarted; the lines of `portal:check-storage-origin`; the name of the snapshot.

**After his answer (for the implementing agent):** an entry under STAGING in `../runbooks/deploy-log.md` and its "WHERE WE ARE" table; the four migrations are frozen from then on.

## 2. The walk list for Pedram, in the order of a real wave

Use one new wave from start to end. Each line: where to go, what you should see.

**Brand and questionnaire**

1. **B6** Agency, brand, Questionnaire answers, open a client comment: both Send buttons are green and you can read them.
2. **C1** Answer that comment. On the client's Home: a card "<Agency> replied to your comment", and "New reply" on the questionnaire card. Open goes to that very question; back on Home both are gone.
3. **Language label** Client portal on a phone: the word "Language" above the box is whole.

**Strategy**

4. **B12** Persona window, an emotional driver with a long text: the field grows, nothing is cut.
5. **B7** Concept, open a portrait picture: the whole picture is in the window, no scrolling. The same as the client, on a phone too.
6. **B4** Client approves USPs, Personas or Messaging matrix: the step gets a tick and "Approved", on the wave page and on Home. Undo takes it away.
7. **C2** Change one field of a sent concept and send it again. The client sees "Updated by <Agency> on <date>" and "Updated" beside that field only.

**Creators and scripts**

8. **Concept link, agency** Scripts step, Add script: you must pick a concept; those of the creator's persona come first. In a market without a concept you read "Add a concept first", and no step is locked.
9. **B2** The script's Brief: beside "Persona" stands the persona's code, not the creator's.
10. **Concept link, in the Brief** A box "Concept" with title, status, a link, angle, hook and primary message. "Change" is there only while the script is a Draft.
11. **C3** AI, the ask box: no amounts. Settings, as agency admin: "Used this month" stands there.
12. **Concept link, sending** Send a script whose concept the client never got: a warning "The client has not seen this concept yet", and you can still send. The client sees no concept line. Send the concept too: the client sees "Concept: <title>", and it opens the concept.

**The brief**

13. **B3** Creators step, "Dates for creators", on a wave whose go-live is close: the fields are empty with "Your usual dates have passed for this go-live. Choose new ones." Type a past date: it is marked at once.
14. **C4** Script page, once creator and script are approved: "Ready to send to the creator" and "Send brief to <name>".
15. **C5** For an applicant you have not told yet, that window says it in one sentence: the brief tells them they are confirmed and sends the scripts.
16. **C6** Campaign board: the card says "Brief sent", later "Brief acknowledged".

**The creator (in a browser; the phone app needs build 8, see part 3)**

17. **Concept link, creator** The brief shows "The idea" with title, angle and how it looks; nothing else of the concept.
18. **B11** Press "I have read it". The agency's bell says "<Name> has read the brief." and opens that creator's card.
19. **B8** Creator's calendar: the last blocked day is the upload-by day. The phone app (build 7) shows the same.
20. **C7** Submit footage: first a question "Submit N clips?", then a screen "Footage submitted".

**Footage**

21. **C8** Script page after the footage came in: a button "Review footage".
22. **B10** Keep the creator's page open and ask for one new take as the agency: the creator's page changes by itself. Pulling it down refreshes it too.
23. **C9** After the new take: "Re-filmed", "You asked: <your note>", and the earlier clip under it, which plays.

**Editing**

24. **Held jobs, 1** Approve all footage. Sign in as an editor: the job is NOT in the open pool and there is no bell.
25. **C10** Script page and creator card say "Waiting for release", with "Open Editing".
26. **Held jobs, 2** The Editing page starts with "Waiting for release". With empty editing settings, "Release to the pool" warns first and lets you fill them in or go on.
27. **Held jobs, 3** Release: the editor now has the job in the pool, and a bell. Assign works from the same place and gives the job straight to that editor. Script page and card then say "In the open pool" or "With <editor>". Jobs that were in the pool before the deploy are still there.
28. **Label** Editing settings: "Edits due (days before go-live)" is whole.
29. **C11** Editor: "Claim job" in the list and on the job; the hidden clips say "Claim the job to see the clips".
30. **B13** Editor's job page and upload page: one pair of quote marks around each text.

**Ads to the client**

31. **B9** Deliverables, before a script has all its ads approved: "Send to client" is off, with the reason under it.
32. **C13** Deliverables has two parts in two colours, "1. From the editor" and "2. To the client". The review pages are titled "Editor review" and "Client review".
33. **B5** Client opens an ad: it plays. (The new message for a blocked video cannot be seen while all is well. Mohammad's check covers it.)
34. **C14** Client comments on an ad, you answer: a card on the client's Home, and on the ad "1 comment · <Agency> replied" with a dot, which goes once it was opened.
35. **C12** Board card, detail: four parts, Brief with its three dates, Footage, Ads from the editor, Ads with the client. On the card: "Creator: approved by client", "Ads: approved by agency".
36. **C15** Client approves every ad: a green line "All N ads approved by the client on <date>" on Deliverables and on the wave page. The client's Home has the line and the download button.

**The three small fixes from before**

37. On a wave campaign, Accept asks for no fee; the Progress pop-up stays open while the mouse is on its way to it; a card you move on the board stays where you put it.

## 3. What reaches creators' phones only with build 8

Build 7 carries its own copy of the pages. Until build 8, a creator in the phone app keeps the old pages; nothing breaks. **Nothing is prepared or uploaded for TestFlight.**

- **B10** the open footage page follows the agency by itself; pull down to refresh.
- **C7** the question before Submit, and the screen "Footage submitted".
- **"The idea"** at the top of each script in the brief.
- From the three small fixes: a wave job shows no fee line on the creator's list and detail.

On the phone at once, without build 8, because it comes from the server: **B8**, the calendar's last day (build 7 draws from the start and end the server sends, and those are now right; checked with build 7's own calendar code, not on a phone), the notices, the dates of a brief, and which clip has to be filmed again.
