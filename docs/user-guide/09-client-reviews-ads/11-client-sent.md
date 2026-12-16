# Feedback sent

Reader: the client · computer width (1600)

**Who uses it.** The brand's client people (here Vera, of Oatvane), signed in to the client portal. Every control is for any of them; a decision is the brand's, whoever makes it. (The header around the page is explained once, in 00-04.)

**What it is for.** What the client sees after Submit: what was sent, and what happens next. The same page is reached again from the batch while the agency works.

**How to get there.** Shown after "Send feedback" (09-10).

**In this picture.** Vera sent her feedback on "Mira · first look": 2 approved, 1 change requested. Downloads are on, so the two approved ads can be downloaded.

**The usual order.** Nothing to do until the agency sends the new versions. Download the approved ads if they are needed now.

![Feedback sent](11-client-sent.png)

## The numbers

1. **View my comments**: Back to the batch, with every decision and comment as sent, and the agency's replies. Next: The batch opens (as 09-08), read only.
2. **Download 2 approved ads**: Downloads the approved ads, one after another. Shown only while the agency allows downloads. Next: A line counts them: "Downloading 1 of 2…", then "2 ads downloaded."

## Not shown in this picture

- No change requested: the step "The editor makes the changes" is left out.
- Downloads off, or nothing approved: no Download button.

Read from: apps/portal/src/pages/AdSentPage.vue, apps/portal/src/i18n/locales/en.json (ads.sent). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
