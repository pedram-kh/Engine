# The brief, on the creator's phone

Reader: the creator · phone width (390); the app shows the same screen · 5 pictures (a, b, c, d, e), the numbers continuing

**Who uses it.** The creator the brief was sent to; nobody else sees it. The phone app shows the same screen.

**What it is for.** Everything the agency sent for the job: the three dates, the agency's notes and each script with its hooks and lines. The creator presses "I have read it"; only then can she upload footage on the same page.

**How to get there.** From the "Your brief is ready" notification (in the app, by push on the phone, and by e-mail if her settings allow it), or Invitations → the job → "Open your brief".

**In this picture.** Mira has just received the brief for "Oatvane Spring". The chip "Confirmed" at the top is her job, confirmed when she accepted it; she has not pressed "I have read it" yet, so the upload places below are still closed.

**The usual order.** Read the dates and the notes; open each script and read its brief, hooks and lines; press "I have read it". The upload places then open: film, upload a clip for each hook and line (07-08), and press Submit footage.

## Picture a: The dates, the notes and the two buttons

![The brief, on the creator's phone, picture a](05a-creator-brief.png)

1. **Back**: Back to the job (the invitation page). Next: The invitation page opens.
2. **I have read it**: Tells the agency she has read the brief. One tap; it cannot be undone. Next: The button gives way to "You acknowledged this on …" with the date, and the upload places open (07-08). The agency sees "Acknowledged" on her card in the creators step and on the board card.
3. **Decline this job**: Starts turning the job down. Next: A box asks for a reason, then asks once more (07-06). After that she is taken off the job and the agency is told. Who: Only until she has submitted her footage.

## Picture b: One script: its brief and "What you will film"

![The brief, on the creator's phone, picture b](05b-creator-brief.png)

4. **Script 1**: Opens or closes the script: the brief of the video, the hooks to film and the lines to say. The first script is open. Next: The script folds open or shut.

## Picture c: One hook, with its upload place

![The brief, on the creator's phone, picture c](05c-creator-brief.png)

No numbers in this picture: it shows what the page says here.

## Picture d: One line, with its upload places

![The brief, on the creator's phone, picture d](05d-creator-brief.png)

No numbers in this picture: it shows what the page says here.

## Picture e: Extra files and Submit footage

![The brief, on the creator's phone, picture e](05e-creator-brief.png)

5. **Submit footage**: Sends the footage to the agency once every hook and line has a clip. Shut until "I have read it" is pressed and every hook and line has its clip. Next: The footage goes to the agency at once: "Footage submitted. The agency will look at it." Only when a B-roll shot is left empty does a box ask first, "Some B-roll shots are empty" (07-08 says more).

## Not shown in these pictures

- Hooks B and C are left out of this picture: they look the same as Hook A, each with its own upload place.
- Lines 3 to 5 are left out of this picture: they look the same as line 2, each with its upload places.
- Updated: when the agency sends an update, a yellow line says so and the changed scripts carry "Updated".
- Declined: after a decline the page says "You declined this brief." and shows the scripts only.
- Read: after "I have read it" the chip says "Acknowledged", the button gives way to "You acknowledged this on" with the date and time, and each hook and line gets its upload buttons (07-08).
- Refusal: after the footage is submitted, "Decline this job" is gone; a late decline is refused in plain words.
- No brief: an address with no brief behind it says "There is no brief here."

Opened in the run, to check that they still open, and closed again: 3 (of these, 3 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/creators/pages/CreatorBriefPage.vue, components/CreatorBriefScript.vue, CreatorFootageSection.vue, CreatorFootageSlot.vue, CreatorFootageExtras.vue, apps/main/src/modules/strategy/components/WaveCreatorCard.vue (the "Acknowledged" chip, by its string only), CreatorBriefPage.spec.ts (test names; A2 read in full), apps/api/app/Modules/Strategy/Policies/WaveStrategyPolicy.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
