# Approved ads, ready to download

Reader: the client · computer width (1600)

**Who uses it.** The brand's client people (here Vera, of Oatvane), signed in to the client portal. Every control is for any of them; a decision is the brand's, whoever makes it. (The header around the page is explained once, in 00-04.)

**What it is for.** Once the brand has approved every ad of a batch and sent it, the batch is done: each ad shows "Approved", and while the agency allows downloads, each can be downloaded, or all at once.

**How to get there.** Ads → the batch (under "Approved").

**In this picture.** Ada sent the new version of Hook A; Vera approved it and sent. Every ad of "Mira · first look" is approved. Downloads are on.

**The usual order.** Download the ads for the media team, here or from the Library (09-18).

![Approved ads, ready to download](16-client-approved-downloads.png)

## The numbers

1. **All ads and the library**: Back to every batch, and the Library. Next: Ads opens (09-06).
2. **Download 3 approved ads**: Downloads every approved ad of the batch, one after another. Next: A line counts them: "Downloading 1 of 3…", then "3 ads downloaded."
3. **The ad (Hook A)**: Opens the ad in the player, read only. Next: The player opens (as 09-09), with the decision sent.
4. **Download**: Downloads this ad. Next: The browser downloads the file.

## Also on this screen

- **The other ads**: Each opens that ad in the player.
- **Download on the other ads**: The same, for each ad.

## Not shown in this picture

- Downloads off: no Download buttons; the Library says "Downloads are off for these ads. Ask your agency for the files."

Read from: apps/portal/src/pages/AdFolderPage.vue, ads/ApprovedDownloads.vue, apps/api/app/Modules/Editing/Services/ClientAdLibrary.php (downloadItem). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
