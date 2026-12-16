# The editor's settings

Reader: the editor · computer width (1600)

**Who uses it.** Every editor, for their own account. The agency's settings are its admins' (an editor never sees them).

**What it is for.** The editor's own settings: their name and address, the language of the screens and the look, which notifications they get, and two-step sign-in. The full list of notifications (/editor/notifications) is the same list every reader has: it opens from the bell's "View all notifications" (00-03) and is not pictured again here: newest first, each with its time, pressing one marks it read and opens its page.

**How to get there.** Editor app → Settings in the side menu, or the person's menu → Settings (00-03).

**In this picture.** Edna Editor, signed in; the screens in English, the dark look; two-step sign-in is off.

**The usual order.** Change the language once; choose which notifications you want by e-mail.

![The editor's settings](17-editor-settings-and-bells.png)

## The numbers

1. **Language**: The language of the screens (and of the e-mails Catalyst sends you). Next: A list of the languages opens under the field; the screens change at once.
2. **Theme (light or dark)**: The sun for the light look, the moon for the dark one. Next: The screens change at once.
3. **Notification settings**: Which notifications you get, and how: in the app, by e-mail. The editor's own kinds: a job given to you, an answer from the agency, changes asked, a job approved, new jobs in the pool. Next: The notification settings open (the same page the agency and the creators have, with the editor's kinds only).
4. **Turn on two-step sign-in**: A code from an app on your phone at every sign-in, beside the password. Next: The page to set it up opens. Once it is on, the line reads "Two-step sign-in is on" and leads to the page to turn it off.

## Not shown in this picture

- The notifications list (/editor/notifications): see above; the bell and its list are explained in 00-03.

Opened in the run, to check that they still open, and closed again: 1.

Read from: apps/main/src/modules/editing/pages/EditorSettingsPage.vue, notifications/pages/NotificationsPage.vue (the shared list), core/i18n/locales/en/app.json (app.editing.settings). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
