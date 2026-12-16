# Around every editor page

Reader: the editor · computer width (1600)

**Who uses it.** Every editor of the agency. An editor sees only the editor's pages: never the agency's brands, campaigns or creators.

**What it is for.** The side menu, the top bar, the bell and the person's menu stand around every page of the editor app. They are explained here once.

**How to get there.** Sign in as an editor; the frame is on every page. In this picture the person's menu is open.

**In this picture.** Edna Editor is signed in, on My jobs. No job is hers yet.

**The usual order.** My jobs for the jobs given to you; Open pool for jobs anyone may take; Revisions when the agency or the client asks for changes; Deliverables for the finished ads.

![Around every editor page](03-editor-frame.png)

## The numbers

1. **The menu button**: Hides the side menu, or shows it again. Next: The page widens; pressed again, the side menu comes back.
2. **The bell**: A red count beside it shows how many notifications are unread. Next: A list opens under it, as in the agency app; "View all notifications" opens the full list.
3. **Your name**: Opens the person's menu (open in this picture). Next: The menu opens under the name.
4. **Settings (in the menu)**: The same Settings page as in the side menu. Next: Settings opens.
5. **Sign out**: Signs you out. There is no confirm box. Next: The sign-in page opens.
6. **My jobs**: The jobs given to you, newest first (08-06). Next: My jobs opens.
7. **Open pool**: Jobs ready to edit that no editor has yet; the count beside it says how many (08-07). Next: The open pool opens.
8. **Revisions**: Jobs sent back with changes to make; a count shows when there are any (08-13). Next: Revisions opens.
9. **Deliverables**: The finished ads of your jobs (08-15). Next: Deliverables opens.
10. **Settings**: Your own settings, the language of the screens among them (08-17). Next: Settings opens.

## Not shown in this picture

- Video editing switched off for the agency: the side menu keeps only Settings, and the page says "Video editing is not switched on for your agency".
- Revisions' count: it shows only when a job has been sent back.

Opened in the run, to check that they still open, and closed again: 2, 3.

Read from: apps/main/src/modules/editing/layouts/EditorLayout.vue (the agency module's editor shell), agency/components/AgencyNotificationBell.vue, EditorLayout.spec.ts (all tests). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
