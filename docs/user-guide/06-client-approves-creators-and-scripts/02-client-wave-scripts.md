# The scripts in the portal

Reader: the client · computer width (1600) · 2 pictures (a, b), the numbers continuing

**Who uses it.** Every client person of the brand with access to the portal. An answer is the brand's answer: whoever gives it, everyone sees it, with the name of who gave it. (The header around the page is explained once, in 00-04.)

**What it is for.** A creator's script exactly as the agency sent it: the brief line (the persona, the USPs to lead with, the length), the version and the day it was sent, the angle and the setting, then every hook and every line, the spoken words and the text on the screen, in English and in the market's language side by side. On the right, the creators of the market, each with their scripts beneath. The client approves the script or asks for changes; any hook or line can be commented on.

**How to get there.** The wave (04-06) → Scripts in the row of parts; or Review on the wave's task on Home (04-05).

**In this picture.** Mira Novak's Script 1, version 1, sent by Ada today: "Awaiting your answer". It is shown in English and Slovak ("Showing English + Slovak" beside the market). On the right, Mira's Script 1 is open; Lena Varga has "No script sent yet". No comment yet ("Open 0").

**The usual order.** Read the script hook by hook and line by line; comment on a hook or a line with its bubble; then Approve script, or Request changes and say what should change.

## Picture a: The script's head and its answer, the scripts of the market, the angle and the setting

![The scripts in the portal, picture a](02a-client-wave-scripts.png)

1. **Strategy & scripts**: Back to Home, where everything shared with you is listed. Next: Home opens (04-05).
2. **The six parts of the wave**: USPs, Personas, Messaging matrix, Concepts, Creators and Scripts, each with how far it is ("1 of 2 approved", "2 in total"). Creators and Scripts open the two pages of this stage. Next: That part opens on this page.
3. **SK Slovakia**: The market whose creators and scripts are shown. A wave with several markets has a button for each. Next: The page shows that market's creators and scripts.
4. **Request changes**: Asks for changes on this version of the script. A box opens under the buttons: "What should change? (required)", at most 1000 characters, with Cancel and Send (shut until something is typed). Next: After Send: "You requested changes" with the date, and "Catalyst is revising."; what you wrote opens the comments of the script. The agency is told; it changes the script and sends a new version, which waits for your answer again.
5. **The comment bubble of the script**: Comments on the whole script; the number in it is how many are open. Next: The script's comments open, at a new comment on the whole script.
6. **Approve script**: Approves this version of the script, at once, with no box to confirm. Next: "Approved by you" with the date, Undo and Request changes. The agency is told; it can then send the creator her brief (stage 07).
7. **A script under its creator (here Mira Novak's Script 1)**: Opens that script on this page; the one open is marked. Each creator of the market is listed with the scripts sent so far; one with none says "No script sent yet". Next: The script is shown on the left.

## Picture b: The hooks, the lines and the comments

![The scripts in the portal, picture b](02b-client-wave-scripts.png)

8. **The comment bubble of a hook**: Comments on this hook only. Next: The script's comments open, at a new comment on Hook A.
9. **The comment bubble of a line**: Comments on this line only. Next: The script's comments open, at a new comment on line 2.
10. **Comments**: The comments on the script, grouped by part: the whole script, each hook, each line, each picture. "Open" counts the threads still open, "Resolved" those settled. Here none yet. Next: The comments open under the script, with a box for a new comment; the same button closes them.

## Also on this screen

- **The comment bubbles of Hook B and line 3**: The same, for that hook and that line.

## Not shown in these pictures

- Hook C is left out of this picture: it is drawn as Hooks A and B, with its own comment bubble.
- Lines 4 and 5 are left out of this picture: they are drawn as lines 2 and 3, each with its own comment bubble; line 5 is marked "Call to action".
- Approved: "Approved by you" (or by a colleague's name) with the date, Undo and Request changes. Changes asked for: "You requested changes", "Catalyst is revising.", Undo and Approve script.
- Recorded by the agency for the client: "Approved · recorded by", the name of the agency's person and "(Catalyst) on your behalf", with the date (06-04).
- A newer version sent while the page was open: "A newer version was sent while you were reading. It is shown now; what you typed is kept."
- After the brief is sent to the creator (stage 07), the answer can no longer change: "This answer was locked when the agency sent the brief to the creator. It can no longer be changed."
- Reference pictures under a hook or a line: tiles under "Reference" ("Click an image to view full size"), each with its own comment bubble, as on the concepts (04-09). A line's B-roll: its codes and descriptions.
- A creator with no script sent yet, opened: "No script has been sent yet."
- Scripts not shared (Creators alone): "This hasn't been shared yet" and "Your agency will share it when it is ready."

Read from: apps/portal/src/pages/WavePage.vue, packages/client-view/src/components/ClientWave.vue, MarketSwitcher.vue, CreatorsView.vue, ScriptView.vue, AnswerBar.vue, CommentBadge.vue, CommentsBox.vue, packages/client-view/src/locales/en.json (script, creators, answer, comments), apps/api/app/Modules/Strategy/Services/ClientAnswerService.php (script), apps/api/app/Modules/Portal/Services/SharedWaveView.php, packages/client-view/tests/unit/views.spec.ts ("creators and scripts") and states.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
