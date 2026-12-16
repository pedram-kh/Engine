# The client's ad library

Reader: the client · computer width (1600)

**Who uses it.** The brand's client people (here Vera, of Oatvane), signed in to the client portal. Every control is for any of them; a decision is the brand's, whoever makes it. (The header around the page is explained once, in 00-04.)

**What it is for.** Every ad the brand approved, by wave and creator, ready for its media team. The wave with the newest approval is open, the others folded with their count. Download shows only where the agency allows downloads.

**How to get there.** Ads → the tab "Library".

**In this picture.** "Oatvane Spring" is open, with Mira Novak's three approved ads; "Oatvane Summer" is folded with its count.

**The usual order.** Download all, or one ad at a time, and pass them to the media team.

![The client's ad library](18-client-ad-library.png)

## The numbers

1. **Batches**: Back to the batches (09-06). Next: The batches.
2. **Library**: This Library. Next: This page.
3. **Wave**: Shows one wave only, or all. Next: The list shows that wave.
4. **Creator**: Shows one creator only, or all. Next: The list shows that creator.
5. **Oatvane Spring**: Folds or opens the wave. Next: The wave folds; pressed again, it opens.
6. **Download all**: Downloads every ad of the wave that may be downloaded, one after another. Next: A line counts them.
7. **An ad (Hook A · V…)**: Plays the ad. Next: The ad plays in a box over the page.
8. **Download**: Downloads this ad. Next: The browser downloads the file.

## Also on this screen

- **Oatvane Summer (folded)**: Opens the wave, with its count.
- **Download all, on Oatvane Summer**: The same, for that wave.
- **Play and Download on the other ads**: The same, for each ad.

## Not shown in this picture

- Nothing approved yet: "Ads you approve appear here."
- Downloads off for a wave: "Downloads are off for these ads. Ask your agency for the files." and no Download.

Opened in the run, to check that they still open, and closed again: 3, 4.

Read from: apps/portal/src/ads/AdLibrarySection.vue, apps/portal/src/pages/AdsPage.vue, apps/portal/src/i18n/locales/en.json (ads.library). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
