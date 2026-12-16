# Around every agency page

Reader: the agency · computer width (1600)

**Who uses it.** Everyone of the agency: admins, managers and staff. The menu is the same for all of them; a page may still refuse a person (Team is for admins only) or show them less.

**What it is for.** The side menu, the top bar, the bell and the person's menu stand around every page of the agency app. They are explained here once; the other pictures leave them without numbers.

**How to get there.** Sign in to the agency app; the frame is on every page. In this picture the person's menu (under the name) is open.

**In this picture.** Ada Admin of the agency Catalyst is signed in, on the Dashboard. The logo and the agency's name stand at the top of the side menu ("Catalyst Catalyst": the logo, then the agency's name).

**The usual order.** Choose a page in the side menu. When the bell shows a count, open it to see what is new. Your name opens the theme, the language, your notification settings and Sign out.

![Around every agency page](01-agency-frame.png)

## The numbers

1. **The menu button**: Hides the side menu, or shows it again. It has no words, only three lines. Next: The page widens to the left edge; pressed again, the side menu comes back.
2. **The bell**: A red count beside it shows how many notifications are unread; with none, no count shows. Next: A list opens under it: "Mark all read", the eight newest notifications (pressing one marks it read and opens its page) and "View all notifications", which opens the full list.
3. **Your name**: Opens the person's menu (open in this picture: the theme, the language, the notification settings and Sign out). Next: The menu opens under the name; a click outside or Escape closes it.
4. **Theme: Light or Dark**: The look of the app: the sun for light, the moon for dark. Dark is the default, as in every picture of this guide. Next: The app changes at once; the choice is kept.
5. **Language**: The language of the screens: 24 languages, each written in its own name. Next: The screens change language at once; the choice is kept on this device and saved to your account.
6. **Notification settings**: Which notifications you get, and how: in the app, by e-mail. Next: The notification settings page opens.
7. **Sign out**: Signs you out. There is no confirm box. Next: The sign-in page opens.
8. **Dashboard**: The agency's home: a welcome line, figure cards (active campaigns, creators in the roster, creator applications waiting) and recent activity. Next: The Dashboard opens.
9. **My creators**: The creators the agency works with: its roster, prospects and outside collaborators. Next: My creators opens.
10. **Discover**: Browse and search every creator on the platform, to find new ones. Next: Discover creators opens.
11. **Talent pools**: Groups of creators, gathered for a brand or a campaign brief. Next: Talent pools opens.
12. **Brands**: The agency's brands. A brand's page holds its client people, its questionnaire, its files and its waves (stages 01 and 02). Next: The list of brands opens.
13. **Campaigns**: The campaigns, and the place to make a new one. A wave has its own campaign, with its board (stage 02). Next: The list of campaigns opens.
14. **Files**: The agency's own document library: upload, list and delete. Not the brand's files from its client (those are on the brand's page, 01-14). Next: Files opens. Who: Deleting a file: admins and managers only.
15. **Messages**: The inbox of conversations with creators, in two panes. Next: Messages opens.
16. **Team**: The agency's members and the history of invitations. Next: Team opens. Who: Shown to everyone, but only an admin is let in (with two-step sign-in, or exempt from it); anyone else is taken to Brands.
17. **Settings**: The agency's settings: the default currency and language, the brief dates (07-01) and the client portal. Next: Agency settings opens. Who: Changing them: admins only.

## Not shown in this picture

- Workspace switcher: a person who belongs to more than one agency has "Switch workspace" in the top bar, to move between them on the same page. Ada belongs to one agency, so it is not there.
- Support session: when the platform's support team looks at an account on the owner's behalf, a strip above everything says so, with the time left and "End session".
- The bell's list, open: it is opened once in the run but not photographed. With no notification it reads "You're all caught up."

Opened in the run, to check that they still open, and closed again: 2, 3, 5.

Read from: apps/main/src/modules/agency/layouts/AgencyLayout.vue, agency/components/AgencyNotificationBell.vue, notifications/components/NotificationCenter.vue, components/ThemeToggle.vue, auth/layouts/localeOptions.ts, AgencyLayout.shell.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
