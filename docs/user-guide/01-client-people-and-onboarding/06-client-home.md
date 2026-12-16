# The client's Home

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand; Home is the same for all of them. (The header around it is explained once, in 00-04.)

**What it is for.** Home lists what the agency is waiting for from the client: the questionnaire, the files it asked for, approvals; and below, what the agency has shared.

**How to get there.** The portal opens on Home after the sign-in; the Home tab of the header comes back to it.

**In this picture.** Oatvane has the questionnaire open (21 of 35 answered), one file request open ("Product photos") and a booking link for the kick-off call. Nothing has been shared yet.

**The usual order.** Work through "What needs you" from the top: each card opens the work itself.

![The client's Home](06-client-home.png)

## The numbers

1. **Continue**: The onboarding questionnaire, with how much is answered. When every answer is in, the card reads "Check your answers and send them to your agency". Next: The questionnaire opens at its first section (01-07).
2. **Upload a file**: A file the agency asked for (here "Product photos"). One card for each open request. Next: Files opens with this request marked (01-13).
3. **Book a time**: The agency's booking page for the kick-off call, in a new tab. Shown only when the agency saved a booking link (01-03). Next: The agency's booking page opens in a new browser tab; the portal stays open.

## Not shown in this picture

- Nothing to do: "Nothing needs you right now. When your agency needs something from you, it will show here."
- Approvals: when the agency shares a wave, a card "Approve {n} items in {wave}" with Review (stage 04), and the shared wave below with Open.
- Ads: when ads wait for the client's review, a card with Review (stage 09).
- Submitted: after the questionnaire is sent, a card "Onboarding questionnaire · Submitted" with Edit answers.

Read from: apps/portal/src/pages/HomePage.vue, api/portalApi.ts, i18n/locales/en.json, apps/api/app/Modules/Portal/Http/Controllers/PortalHomeController.php, apps/portal/tests/unit/pl6x2.screens.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
