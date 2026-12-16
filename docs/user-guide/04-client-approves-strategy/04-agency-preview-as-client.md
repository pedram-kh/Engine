# Preview as client

Reader: the agency · computer width (1600)

**Who uses it.** Every member of the agency's team who may open the strategy: an admin, a manager or a staff member.

**What it is for.** The wave exactly as Oatvane's people see it in the portal, inside a dashed frame: only what is shared, with the client's answers. Nothing can be answered or written here, and opening it is not counted as "opened" in the share sheet.

**How to get there.** Strategy & Scripts → "Preview as client" at the top right.

**In this picture.** The preview opens at the first shared part, the USPs: "Not approved yet", and the comments count Vera's open thread ("Open 1"). Creators and Scripts are locked: "Not shared yet".

**The usual order.** Look through the preview after switching parts on in the share sheet, before notifying the client.

![Preview as client](04-agency-preview-as-client.png)

## The numbers

1. **Back to strategy**: Back to the strategy page. Next: The strategy opens where it was.
2. **Strategy & scripts**: In the portal it goes back to Home; in the preview it goes back to the strategy page. Next: The strategy page.
3. **The six parts of the wave**: As in the portal (04-06): each part with how far it is; a part not shared has a lock and "Not shared yet". Next: That part opens in the preview.
4. **SK Slovakia**: The market whose parts are shown. Next: The preview shows that market's part.
5. **Request changes**: Shut in the preview: "Preview: nothing is saved." The client's own button is explained on 04-06. Next: Nothing.
6. **Approve section**: Shut in the preview, as Request changes. Next: Nothing.
7. **Comments**: Shows only "Preview: nothing is saved.": the comments themselves are read and answered on the strategy page (04-11). Next: The line opens under it.

## Not shown in this picture

- Nothing shared yet: the part reads "This hasn't been shared yet" and "Your agency will share it when it is ready."
- A part that has nothing in it yet: "Nothing in this section yet."

Read from: apps/main/src/modules/strategy/pages/ClientPreviewPage.vue, packages/client-view/src/components/ClientWave.vue, SectionStrip.vue, MarketSwitcher.vue, AnswerBar.vue, CommentsBox.vue, core/i18n/locales/en/app.json (app.clientShare.preview), apps/api/app/Modules/Portal/Http/Controllers/ClientPreviewController.php, ClientPreviewPage.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
