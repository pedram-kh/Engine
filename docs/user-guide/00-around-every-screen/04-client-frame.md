# Around every page of the client portal

Reader: the client · computer width (1600)

**Who uses it.** The brand's client people, signed in to their brand's portal. There is no bell and no person's menu in the portal: news reaches them by e-mail.

**What it is for.** The header stands on every page of the client portal: the brand, the tabs, the language and Sign out. It is explained here once.

**How to get there.** The portal's own address for the brand (from the agency's invitation e-mail), then the sign-in code from the e-mail.

**In this picture.** Vera Client of Oatvane is signed in, on Home.

**The usual order.** Home first: it lists what waits for you. The other tabs open the work itself.

![Around every page of the client portal](04-client-frame.png)

## The numbers

1. **Home**: What waits for you: the questionnaire, approvals, ads to review (01-06). Next: Home opens.
2. **Strategy & scripts**: The newest wave the agency has shared with you: its strategy, creators and scripts (stages 04 and 06). With nothing shared yet, it opens Home. Next: The wave opens.
3. **Ads**: The ads sent for your review (stage 09). Next: Ads opens.
4. **Files**: The files you send the agency, and the files it asks for (01-13). Next: Files opens.
5. **Team**: The people of your brand who use the portal; you can add a colleague (01-12). Next: Team opens.
6. **Language**: The language of the portal: 24 languages, each written in its own name. Next: The portal changes language at once; the choice is kept on this device only.
7. **Sign out**: Signs you out of the portal. There is no confirm box. Next: The brand portal's sign-in page opens (01-04).

## Not shown in this picture

- Ads: the tab shows only where the agency has switched on client ad review.
- Files and Team: only where the agency has switched on client onboarding.
- A person whose access was removed: the next tab they press takes them to the sign-in page.

Opened in the run, to check that they still open, and closed again: 6.

Read from: apps/portal/src/components/PortalShell.vue, components/LanguageSwitch.vue, stores/session.ts, i18n/locales/en.json. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
