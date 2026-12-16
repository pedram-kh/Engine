# Uploading the footage, on the phone

Reader: the creator · phone width (390); the app shows the same screen · 4 pictures (a, b, c, d), the numbers continuing

**Who uses it.** The creator the brief was sent to, once she has pressed "I have read it".

**What it is for.** The same brief page (07-05) after "I have read it": the chip at the top reads "Acknowledged", and each hook and each line now has its upload place, a video part and a voice part. One clip per hook and per line is needed; a B-roll shot is optional. She can replace a clip until she submits, then presses Submit footage.

**How to get there.** Her brief → "I have read it". The upload places open at once.

**In this picture.** Mira has just pressed "I have read it" ("You acknowledged this on …") and uploaded her clip for Hook A, "hook-a.mp4" ("Uploaded", with Replace and "Add a note"). Hooks B and C and the lines have no clip yet ("No clip yet"), so Submit footage is shut: "1 of 7 uploaded", "(6 still empty)". The brief and "What you will film" between the script's name and its hooks are as on 07-05: picture a shows only the brief's first lines; the rest is left out here.

**The usual order.** Film each hook and line; upload each clip (or record it in the app); add a note where you said a line differently; keep the page open while it uploads; press Submit footage.

## Picture a: Acknowledged: the upload places are open

![Uploading the footage, on the phone, picture a](08a-creator-footage-upload.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen").

1. **Decline this job**: Still possible until the footage is submitted (07-06). Next: The decline box opens (07-06).
2. **Script 1**: Opens or closes the script, as on 07-05. Next: The script folds open or shut.

## Picture b: A hook with its clip uploaded

![Uploading the footage, on the phone, picture b](08b-creator-footage-upload.png)

3. **Replace**: Picks another video for this hook; the new one takes the old one's place. Until she submits. Next: The phone's video picker opens; the new clip uploads, with how far it is ("Uploading… 40%"), Cancel beside it.
4. **Record**: Films the clip now with the phone's camera instead of picking one. Next: The camera opens; the clip uploads when she keeps it, in place of the one before.
5. **Upload voice**: A voice file instead of, or beside, the video: M4A, MP3 or WAV. Either a video or a voice file counts for the part. Next: The phone's file picker opens; the file uploads as the video does.
6. **Add a note**: A note for the agency on this clip, for example if she said the line differently. Shown once the part has a clip. Next: A field "Note for the agency" opens under it; what she writes is kept by itself ("Saved").

## Picture c: A line with no clip yet: video or voice

![Uploading the footage, on the phone, picture c](08c-creator-footage-upload.png)

7. **Upload clip**: Picks a video from the phone for this line. MP4 or MOV, up to 2 GB. Next: The upload starts at once, with how far it is and Cancel; then the part reads "Uploaded". Keep the page open meanwhile.

## Picture d: Extra files and Submit footage

![Uploading the footage, on the phone, picture d](08d-creator-footage-upload.png)

8. **Add files**: Extra files for the editor: photos, voice notes or video, up to 30 per script. Optional. Next: The phone's file picker opens; each file uploads and is listed, with Remove and a note for the editor.
9. **Submit footage**: Sends the footage to the agency. Shut until every hook and line has a clip ("Add a video or a voice file for every hook and line before you submit (6 still empty)."). Next: The footage goes to the agency at once: "Footage submitted. The agency will look at it." The clips can no longer be replaced, unless the agency asks for a re-film. The agency is told in the app (bell).

## Also on this screen

- **Back (above the title, on the page; not in the strip)**: Back to the job page, as on 07-05.
- **The line's Record and Upload voice**: As on the hook above: film the take now, or upload a voice file instead.

## Not shown in these pictures

- Hooks B and C are left out of this picture: they have no clip yet, and their upload places look like the line's below.
- Lines 3 to 5 are left out of this picture: they look the same as line 2, each with its upload places.
- Some B-roll shots are empty: when a script has B-roll shots and some have no clip, Submit footage asks first, in a box: "Some B-roll shots are empty", "… B-roll shots have no clip yet. You can still submit without them." (with their number), with "Go back" and "Submit anyway". The example's script has no B-roll shot, so the box is not pictured (07-09 was stopped for this).
- An upload that fails says why ("That file is not a video. Choose an MP4 or MOV video.", "That video is over 2 GB. Choose a smaller one.", "The connection dropped. Try again: the upload carries on where it stopped.") with Try again and Choose another.
- Re-film: when the agency asks for a new take (07-11), the clip reads "Re-film requested" with the agency's note, and its button is "Upload new take".
- Approved: when the agency approves all the clips, the page says "Your footage is approved. Thank you."

Opened in the run, to check that they still open, and closed again: 1 (of these, 1 only to the confirm box, then cancelled).

Read from: apps/main/src/modules/creators/components/CreatorFootageSection.vue, CreatorFootageSlot.vue, CreatorFootageExtras.vue, creators/pages/CreatorBriefPage.vue (acknowledge), creators/footage/footageLogic.ts (submitCheck, needsBrollWarning), footagePicker.ts, core/i18n/locales/en/creator.json (creator.ui.footage, creator.ui.footage.broll), creators/pages/CreatorBriefPage.spec.ts (test names: "PL-6.3 footage" and "PL-6X.1 audio on a slot and extra files"). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
