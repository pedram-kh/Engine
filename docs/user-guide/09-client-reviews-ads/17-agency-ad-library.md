# The brand's ad library, agency side

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team. Play for everyone; Download for an admin or a manager, always (the batch's switch limits the brand's people only).

**What it is for.** Every ad the brand approved, by wave and creator, ready to hand to their media team. The wave with the newest approval is open; the others are folded with their count.

**How to get there.** Brands → the brand → the tab "Ad library".

**In this picture.** "Oatvane Spring" is open: Mira Novak's three approved ads. "Oatvane Summer" is folded, with its approved ads (the six of "Eva and Hana · summer ads", and the two Vera approved in each of the two batches she sent changes on).

**The usual order.** Filter by wave or creator; play an ad; download one, a creator's, or a wave's.

![The brand's ad library, agency side](17-agency-ad-library.png)

## The numbers

1. **Brand**: The brand's own page: its details, kit, client people and waves. Next: The brand's page opens (stage 01).
2. **Ad library**: This tab: the brand's approved ads. Next: This page.
3. **Wave**: Shows one wave only, or all. Next: The list shows that wave.
4. **Creator**: Shows one creator only, or all. Next: The list shows that creator.
5. **Oatvane Spring**: Folds or opens the wave. Next: The wave folds; pressed again, it opens.
6. **Download all**: Downloads every ad of the wave, one after another. Next: A line counts them. Who: An admin or a manager.
7. **An ad (Hook A · V…)**: Plays the ad. Next: The ad plays in a box over the page.
8. **Download**: Downloads this ad. Next: The browser downloads the file. Who: An admin or a manager.

## Also on this screen

- **Oatvane Summer (folded)**: Opens the wave, with its count.
- **Download all, on Oatvane Summer**: The same, for that wave.
- **Back, Edit and Archive (the brand page's header)**: As on the brand's page (stage 01): back to Brands, edit the brand, archive it.
- **Play and Download on the other ads**: The same, for each ad.

## Not shown in this picture

- Nothing approved yet: "The brand has not approved any ad yet."

Opened in the run, to check that they still open, and closed again: 3, 4.

Read from: apps/main/src/modules/editing/components/BrandAdLibrary.vue, apps/main/src/modules/brands/pages/BrandDetailPage.vue (the tabs), apps/api/app/Modules/Editing/Services/ClientAdLibrary.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
