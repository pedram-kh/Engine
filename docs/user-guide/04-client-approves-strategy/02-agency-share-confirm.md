# Who has opened what

Reader: the agency · computer width (1600)

**Who uses it.** Every member of the agency's team who may open the strategy (an admin, a manager or a staff member).

**What it is for.** There is no box to confirm a share: each switch counts the moment it is pressed. What the sheet tells instead is whether the client has looked: under every shared part, how many of the brand's people have opened it, and, under "Who opened it", each of them with the first and the last time.

**How to get there.** Share with client (04-01) → "Who opened it" under a part.

**In this picture.** Vera Client opened the four shared parts after Ada shared them: each line reads "Opened by 1 of 3 people" with the date, and "Who opened it" lists "Vera Client: first …, last …". Theo Client and Una Client have not opened anything yet. Creators, not shared, says "Not opened yet"; Scripts is shut while Creators is off ("Scripts can be shared only while Creators is shared.", at the bottom edge).

**The usual order.** Before chasing the client for an answer, look here whether they have opened the part at all.

![Who has opened what](02-agency-share-confirm.png)

## The numbers

1. **Who opened it**: Opens or closes the list of the people who opened this part. Only the brand's own people are counted: the agency's preview (04-04) is never counted. Next: The list: each person with the first and the last time they opened the part.

## Also on this screen

- **Who opened it, under Personas, Messaging matrix and Concepts**: The same list for each part.
- **Close, the switches and the ticks**: As on 04-01.
- **Notify client (at the bottom of the sheet, below the picture)**: Sends one e-mail to everyone with access, after a box asks first (04-03).

## Not shown in this picture

- Several people: "Opened by 2 of 3 people, last on …", and one line each under "Who opened it".
- A person whose access was removed: the name stays in the list, as it was when they opened it.

Read from: apps/main/src/modules/strategy/components/ClientSharePanel.vue, strategy/clientShareLogic.ts (seenSummary), core/i18n/locales/en/app.json (app.clientShare.seen), apps/api/app/Modules/Portal/Services/SeenRecorder.php, Portal/Http/Controllers/ClientPreviewController.php, ClientSharePanel.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
