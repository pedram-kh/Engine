# Around every creator page, on a phone

Reader: the creator · phone width (390); the app shows the same screen

**Who uses it.** Every creator, in the app on a phone. The app shows the same screen. On a wide screen the bottom menu moves into the top bar.

**What it is for.** The top bar and the bottom menu stand around every page of the creator's app. They are explained here once; the other pictures leave them without numbers.

**How to get there.** Sign in as a creator; the frame is on every page. In this picture the creator is on Availability (from More), so the Back arrow shows, and the person's menu is open.

**In this picture.** Mira Novak is signed in. She is on the agency's roster; she has no job yet.

**The usual order.** Move between your dashboard, job posts, invitations and messages with the bottom menu; Profile and Availability are under More. The bell opens your notifications; your initial opens the theme, the language and Sign out.

![Around every creator page, on a phone](02-creator-frame.png)

## The numbers

1. **Back**: Back to the page before, or to the dashboard. Next: The page before opens.
2. **The bell**: A red count beside it shows how many notifications are unread. Next: On a phone the notifications page opens (on a wide screen, a list under the bell, as in the agency app).
3. **Your initial**: Opens the person's menu (open in this picture). Next: The menu opens; a tap outside closes it.
4. **Theme: Light or Dark**: The look of the app: the sun for light, the moon for dark. Dark is the default, as in every picture of this guide. Next: The app changes at once; the choice is kept.
5. **Language**: The language of the screens: 24 languages, each written in its own name. Next: The screens change language at once; the choice is kept and saved to the account.
6. **Notification settings**: Which notifications you get, and how. Next: The notification settings page opens.
7. **Privacy Policy**: The privacy policy, on the public website. Next: It opens in a new tab.
8. **Sign out**: Signs you out. There is no confirm box. Next: The sign-in page opens.
9. **Dashboard**: Your home: what needs you now, and your jobs. Next: The dashboard opens.
10. **Job Posts**: Jobs that agencies have posted, to apply for. Next: Job posts opens. Who: Approved creators only.
11. **Invitations**: The jobs agencies have invited you to, and the ones you have accepted. A job's brief is reached from here (07-05). Next: Invitations opens.
12. **Messages**: Your conversations with agencies. A red count shows unread messages. Next: Messages opens.
13. **More**: Opens a short list above the bar: Profile ("Photo, bio and socials") and Availability ("Block out dates"). Next: The list opens; a tap outside or on an item closes it.

## Not shown in this picture

- Back: it is not there on the four pages of the bottom menu, nor on a job post, an invitation or a conversation (they have their own way back).
- Profile under More: it shows only once the creator has sent her application.
- Security in the person's menu: only where deleting one's own account is switched on.
- The phone app (iPhone and Android) has Settings, Security and Privacy in More as well; the web app on a phone has them in the person's menu.
- Note: at this width the page is 3 pixels wider than the screen.

Opened in the run, to check that they still open, and closed again: 3, 5, 13.

Read from: apps/main/src/modules/creators/layouts/CreatorDashboardLayout.vue, notifications/components/NotificationBell.vue, composables/useMobileShell.ts, useShellBack.ts, CreatorDashboardLayout.spec.ts and NotificationBell.look.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
