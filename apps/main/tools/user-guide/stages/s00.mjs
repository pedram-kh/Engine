// Stage 00 of the picture user guide: the frame around every page, explained once per reader (ruling 3 of 2026-12-15), so that no
// other picture numbers the side menu, the top bar, the bell or the person's menu again. The page's own content is dimmed.
// Format: see ../screens.mjs and PLAN.md §4. Read from the layouts and their specs (the files are named in `read`).
import { ADA, MIRA, EDNA, VERA } from './people.mjs'

/** The person's menu stays open in the picture, so its contents are numbered with the bars. */
const openMenu = (button, menu) => async (page) => {
  await page.locator(button).first().click()
  await page.locator(menu).first().waitFor({ state: 'visible', timeout: 5_000 })
  await page.mouse.move(0, 0)
  await page.waitForTimeout(400)
}

const BELL = {
  sel: '[data-test="notification-bell-btn"]',
  label: /unread notifications$/,
  name: 'The bell',
}

export const BUILT_00 = {
  '00-01': {
    title: 'Around every agency page',
    seed: 'onboarding',
    signIn: ADA,
    url: () => '/',
    ready: '[data-test="agency-sidebar"]',
    shot: 'screen',
    frame: true,
    frameAlso: ['[data-test="user-menu"]'],
    // Ruling 4, read one bar at a time: the top bar, the person's menu open under it, then the side menu.
    groups: [
      '[data-test="agency-topbar"]',
      '[data-test="user-menu"]',
      '[data-test="agency-sidebar"]',
    ],
    prepare: openMenu('[data-test="user-menu-btn"]', '[data-test="user-menu"]'),
    who: 'Everyone of the agency: admins, managers and staff. The menu is the same for all of them; a page may still refuse a person (Team is for admins only) or show them less.',
    what: "The side menu, the top bar, the bell and the person's menu stand around every page of the agency app. They are explained here once; the other pictures leave them without numbers.",
    how: "Sign in to the agency app; the frame is on every page. In this picture the person's menu (under the name) is open.",
    state:
      'Ada Admin of the agency Catalyst is signed in, on the Dashboard. The logo and the agency\'s name stand at the top of the side menu ("Catalyst Catalyst": the logo, then the agency\'s name).',
    usual:
      'Choose a page in the side menu. When the bell shows a count, open it to see what is new. Your name opens the theme, the language, your notification settings and Sign out.',
    controls: [
      {
        sel: '[data-test="agency-topbar"] .v-app-bar-nav-icon',
        label: /.*/,
        name: 'The menu button',
        does: 'Hides the side menu, or shows it again. It has no words, only three lines.',
        next: 'The page widens to the left edge; pressed again, the side menu comes back.',
      },
      {
        sel: '[data-test="nav-dashboard"]',
        label: 'Dashboard',
        does: "The agency's home: a welcome line, figure cards (active campaigns, creators in the roster, creator applications waiting) and recent activity.",
        next: 'The Dashboard opens.',
      },
      {
        sel: '[data-test="nav-roster"]',
        label: 'My creators',
        does: 'The creators the agency works with: its roster, prospects and outside collaborators.',
        next: 'My creators opens.',
      },
      {
        sel: '[data-test="nav-discover"]',
        label: 'Discover',
        does: 'Browse and search every creator on the platform, to find new ones.',
        next: 'Discover creators opens.',
      },
      {
        sel: '[data-test="nav-pools"]',
        label: 'Talent pools',
        does: 'Groups of creators, gathered for a brand or a campaign brief.',
        next: 'Talent pools opens.',
      },
      {
        sel: '[data-test="nav-brands"]',
        label: 'Brands',
        does: "The agency's brands. A brand's page holds its client people, its questionnaire, its files and its waves (stages 01 and 02).",
        next: 'The list of brands opens.',
      },
      {
        sel: '[data-test="nav-campaigns"]',
        label: 'Campaigns',
        does: 'The campaigns, and the place to make a new one. A wave has its own campaign, with its board (stage 02).',
        next: 'The list of campaigns opens.',
      },
      {
        sel: '[data-test="nav-files"]',
        label: 'Files',
        does: "The agency's own document library: upload, list and delete. Not the brand's files from its client (those are on the brand's page, 01-14).",
        next: 'Files opens.',
        who: 'Deleting a file: admins and managers only.',
      },
      {
        sel: '[data-test="nav-messages"]',
        label: 'Messages',
        does: 'The inbox of conversations with creators, in two panes.',
        next: 'Messages opens.',
      },
      {
        sel: '[data-test="nav-agencyUsers"]',
        label: 'Team',
        does: "The agency's members and the history of invitations.",
        next: 'Team opens.',
        who: 'Shown to everyone, but only an admin is let in (with two-step sign-in, or exempt from it); anyone else is taken to Brands.',
      },
      {
        sel: '[data-test="nav-settings"]',
        label: 'Settings',
        does: "The agency's settings: the default currency and language, the brief dates (07-01) and the client portal.",
        next: 'Agency settings opens.',
        who: 'Changing them: admins only.',
      },
      {
        ...BELL,
        does: 'A red count beside it shows how many notifications are unread; with none, no count shows.',
        next: 'A list opens under it: "Mark all read", the eight newest notifications (pressing one marks it read and opens its page) and "View all notifications", which opens the full list.',
        opens: {
          sel: '[data-test="notification-dropdown-card"]',
          what: 'the list of notifications',
        },
      },
      {
        sel: '[data-test="user-menu-btn"]',
        label: /Ada Admin/,
        name: 'Your name',
        does: "Opens the person's menu (open in this picture: the theme, the language, the notification settings and Sign out).",
        next: 'The menu opens under the name; a click outside or Escape closes it.',
        opens: { sel: '[data-test="user-menu"]', what: "the person's menu" },
      },
      {
        sel: '[data-test="theme-toggle"]',
        label: 'Theme',
        own: true,
        name: 'Theme: Light or Dark',
        does: 'The look of the app: the sun for light, the moon for dark. Dark is the default, as in every picture of this guide.',
        next: 'The app changes at once; the choice is kept.',
      },
      {
        sel: '[data-test="user-menu-locale-switcher"]',
        label: /Language/,
        line: 1,
        name: 'Language',
        does: 'The language of the screens: 24 languages, each written in its own name.',
        next: 'The screens change language at once; the choice is kept on this device and saved to your account.',
        opens: {
          sel: '.v-select__content',
          what: 'the list of languages',
          via: '[data-test="user-menu-btn"]',
        },
      },
      {
        sel: '[data-test="notification-settings-link"]',
        label: 'Notification settings',
        does: 'Which notifications you get, and how: in the app, by e-mail.',
        next: 'The notification settings page opens.',
      },
      {
        sel: '[data-test="sign-out-btn"]',
        label: 'Sign out',
        does: 'Signs you out. There is no confirm box.',
        next: 'The sign-in page opens.',
      },
    ],
    notShown: [
      'Workspace switcher: a person who belongs to more than one agency has "Switch workspace" in the top bar, to move between them on the same page. Ada belongs to one agency, so it is not there.',
      'Support session: when the platform\'s support team looks at an account on the owner\'s behalf, a strip above everything says so, with the time left and "End session".',
      'The bell\'s list, open: it is opened once in the run but not photographed. With no notification it reads "You\'re all caught up."',
    ],
    read: [
      'apps/main/src/modules/agency/layouts/AgencyLayout.vue',
      'agency/components/AgencyNotificationBell.vue',
      'notifications/components/NotificationCenter.vue',
      'components/ThemeToggle.vue',
      'auth/layouts/localeOptions.ts',
      'AgencyLayout.shell.spec.ts (test names)',
    ],
  },

  '00-02': {
    title: 'Around every creator page, on a phone',
    seed: 'onboarding',
    signIn: MIRA,
    url: () => '/creator/availability',
    ready: '[data-test="creator-bottom-nav"]',
    shot: 'screen',
    frame: true,
    frameAlso: ['[data-test="user-menu"]'],
    // Ruling 4, read one bar at a time: the top bar, the person's menu open under it, then the bottom menu.
    groups: [
      '[data-test="creator-topbar"]',
      '[data-test="user-menu"]',
      '[data-test="creator-bottom-nav"]',
    ],
    prepare: openMenu('[data-test="user-menu-btn"]', '[data-test="user-menu"]'),
    who: 'Every creator, in the app on a phone. The app shows the same screen. On a wide screen the bottom menu moves into the top bar.',
    what: "The top bar and the bottom menu stand around every page of the creator's app. They are explained here once; the other pictures leave them without numbers.",
    how: "Sign in as a creator; the frame is on every page. In this picture the creator is on Availability (from More), so the Back arrow shows, and the person's menu is open.",
    state: "Mira Novak is signed in. She is on the agency's roster; she has no job yet.",
    usual:
      'Move between your dashboard, job posts, invitations and messages with the bottom menu; Profile and Availability are under More. The bell opens your notifications; your initial opens the theme, the language and Sign out.',
    controls: [
      {
        sel: '[data-test="creator-shell-back"]',
        label: 'Back',
        does: 'Back to the page before, or to the dashboard.',
        next: 'The page before opens.',
      },
      {
        ...BELL,
        does: 'A red count beside it shows how many notifications are unread.',
        next: 'On a phone the notifications page opens (on a wide screen, a list under the bell, as in the agency app).',
      },
      {
        sel: '[data-test="user-menu-btn"]',
        label: /.*/,
        name: 'Your initial',
        does: "Opens the person's menu (open in this picture).",
        next: 'The menu opens; a tap outside closes it.',
        opens: { sel: '[data-test="user-menu"]', what: "the person's menu" },
      },
      {
        sel: '[data-test="theme-toggle"]',
        label: 'Theme',
        own: true,
        name: 'Theme: Light or Dark',
        does: 'The look of the app: the sun for light, the moon for dark. Dark is the default, as in every picture of this guide.',
        next: 'The app changes at once; the choice is kept.',
      },
      {
        sel: '[data-test="user-menu-locale-switcher"]',
        label: /Language/,
        line: 1,
        name: 'Language',
        does: 'The language of the screens: 24 languages, each written in its own name.',
        next: 'The screens change language at once; the choice is kept and saved to the account.',
        opens: {
          sel: '.v-select__content',
          what: 'the list of languages',
          via: '[data-test="user-menu-btn"]',
        },
      },
      {
        sel: '[data-test="notification-settings-link"]',
        label: 'Notification settings',
        does: 'Which notifications you get, and how.',
        next: 'The notification settings page opens.',
      },
      {
        sel: '[data-test="privacy-link"]',
        label: 'Privacy Policy',
        does: 'The privacy policy, on the public website.',
        next: 'It opens in a new tab.',
      },
      {
        sel: '[data-test="sign-out-btn"]',
        label: 'Sign out',
        does: 'Signs you out. There is no confirm box.',
        next: 'The sign-in page opens.',
      },
      {
        sel: '[data-test="creator-bottom-nav-dashboard"]',
        label: 'Dashboard',
        does: 'Your home: what needs you now, and your jobs.',
        next: 'The dashboard opens.',
      },
      {
        sel: '[data-test="creator-bottom-nav-jobs"]',
        label: 'Job Posts',
        does: 'Jobs that agencies have posted, to apply for.',
        next: 'Job posts opens.',
        who: 'Approved creators only.',
      },
      {
        sel: '[data-test="creator-bottom-nav-assignments"]',
        label: 'Invitations',
        does: "The jobs agencies have invited you to, and the ones you have accepted. A job's brief is reached from here (07-05).",
        next: 'Invitations opens.',
      },
      {
        sel: '[data-test="creator-bottom-nav-messages"]',
        label: /^Messages/,
        line: 1,
        does: 'Your conversations with agencies. A red count shows unread messages.',
        next: 'Messages opens.',
      },
      {
        sel: '[data-test="creator-bottom-nav-more"]',
        label: 'More',
        does: 'Opens a short list above the bar: Profile ("Photo, bio and socials") and Availability ("Block out dates").',
        next: 'The list opens; a tap outside or on an item closes it.',
        opens: { sel: '[data-test="creator-bottom-nav-more-list"]', what: 'the More list' },
      },
    ],
    notShown: [
      'Back: it is not there on the four pages of the bottom menu, nor on a job post, an invitation or a conversation (they have their own way back).',
      'Profile under More: it shows only once the creator has sent her application.',
      "Security in the person's menu: only where deleting one's own account is switched on.",
      "The phone app (iPhone and Android) has Settings, Security and Privacy in More as well; the web app on a phone has them in the person's menu.",
    ],
    read: [
      'apps/main/src/modules/creators/layouts/CreatorDashboardLayout.vue',
      'notifications/components/NotificationBell.vue',
      'composables/useMobileShell.ts, useShellBack.ts',
      'CreatorDashboardLayout.spec.ts and NotificationBell.look.spec.ts (test names)',
    ],
  },

  '00-03': {
    title: 'Around every editor page',
    seed: 'onboarding',
    signIn: EDNA,
    url: () => '/editor/jobs',
    ready: '[data-test="editor-sidebar"]',
    shot: 'screen',
    frame: true,
    frameAlso: ['[data-test="editor-user-menu"]'],
    // Ruling 4, read one bar at a time: the top bar, the person's menu open under it, then the side menu.
    groups: [
      '[data-test="editor-topbar"]',
      '[data-test="editor-user-menu"]',
      '[data-test="editor-sidebar"]',
    ],
    prepare: openMenu('[data-test="editor-user-menu-btn"]', '[data-test="editor-user-menu"]'),
    who: "Every editor of the agency. An editor sees only the editor's pages: never the agency's brands, campaigns or creators.",
    what: "The side menu, the top bar, the bell and the person's menu stand around every page of the editor app. They are explained here once.",
    how: "Sign in as an editor; the frame is on every page. In this picture the person's menu is open.",
    state: 'Edna Editor is signed in, on My jobs. No job is hers yet.',
    usual:
      'My jobs for the jobs given to you; Open pool for jobs anyone may take; Revisions when the agency or the client asks for changes; Deliverables for the finished ads.',
    controls: [
      {
        sel: '[data-test="editor-topbar"] button[aria-label="Menu"]',
        label: 'Menu',
        name: 'The menu button',
        does: 'Hides the side menu, or shows it again.',
        next: 'The page widens; pressed again, the side menu comes back.',
      },
      {
        sel: '[data-test="editor-nav-jobs"]',
        label: 'My jobs',
        does: 'The jobs given to you, newest first (08-06).',
        next: 'My jobs opens.',
      },
      {
        sel: '[data-test="editor-nav-pool"]',
        label: /^Open pool/,
        line: 1,
        does: 'Jobs ready to edit that no editor has yet; the count beside it says how many (08-07).',
        next: 'The open pool opens.',
      },
      {
        sel: '[data-test="editor-nav-revisions"]',
        label: /^Revisions/,
        line: 1,
        does: 'Jobs sent back with changes to make; a count shows when there are any (08-13).',
        next: 'Revisions opens.',
      },
      {
        sel: '[data-test="editor-nav-deliverables"]',
        label: 'Deliverables',
        does: 'The finished ads of your jobs (08-15).',
        next: 'Deliverables opens.',
      },
      {
        sel: '[data-test="editor-nav-settings"]',
        label: 'Settings',
        does: 'Your own settings, the language of the screens among them (08-17).',
        next: 'Settings opens.',
      },
      {
        ...BELL,
        does: 'A red count beside it shows how many notifications are unread.',
        next: 'A list opens under it, as in the agency app; "View all notifications" opens the full list.',
        opens: {
          sel: '[data-test="notification-dropdown-card"]',
          what: 'the list of notifications',
        },
      },
      {
        sel: '[data-test="editor-user-menu-btn"]',
        label: /Edna Editor/,
        name: 'Your name',
        does: "Opens the person's menu (open in this picture).",
        next: 'The menu opens under the name.',
        opens: { sel: '[data-test="editor-user-menu"]', what: "the person's menu" },
      },
      {
        sel: '[data-test="editor-user-menu"] a, [data-test="editor-user-menu"] [role="menuitem"]:not([data-test="editor-sign-out"])',
        label: 'Settings',
        name: 'Settings (in the menu)',
        does: 'The same Settings page as in the side menu.',
        next: 'Settings opens.',
      },
      {
        sel: '[data-test="editor-sign-out"]',
        label: 'Sign out',
        does: 'Signs you out. There is no confirm box.',
        next: 'The sign-in page opens.',
      },
    ],
    notShown: [
      'Video editing switched off for the agency: the side menu keeps only Settings, and the page says "Video editing is not switched on for your agency".',
      "Revisions' count: it shows only when a job has been sent back.",
    ],
    read: [
      "apps/main/src/modules/editing/layouts/EditorLayout.vue (the agency module's editor shell)",
      'agency/components/AgencyNotificationBell.vue',
      'EditorLayout.spec.ts (all tests)',
    ],
  },

  '00-04': {
    title: 'Around every page of the client portal',
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/home`,
    ready: '[data-test="portal-header"]',
    shot: 'screen',
    frame: true,
    who: "The brand's client people, signed in to their brand's portal. There is no bell and no person's menu in the portal: news reaches them by e-mail.",
    what: 'The header stands on every page of the client portal: the brand, the tabs, the language and Sign out. It is explained here once.',
    how: "The portal's own address for the brand (from the agency's invitation e-mail), then the sign-in code from the e-mail.",
    state: 'Vera Client of Oatvane is signed in, on Home.',
    usual: 'Home first: it lists what waits for you. The other tabs open the work itself.',
    controls: [
      {
        sel: '[data-test="portal-nav-home"]',
        label: 'Home',
        does: 'What waits for you: the questionnaire, approvals, ads to review (01-06).',
        next: 'Home opens.',
      },
      {
        sel: '[data-test="portal-nav-strategy"]',
        label: 'Strategy & scripts',
        does: 'The newest wave the agency has shared with you: its strategy, creators and scripts (stages 04 and 06). With nothing shared yet, it opens Home.',
        next: 'The wave opens.',
      },
      {
        sel: '[data-test="portal-nav-ads"]',
        label: 'Ads',
        does: 'The ads sent for your review (stage 09).',
        next: 'Ads opens.',
      },
      {
        sel: '[data-test="portal-nav-files"]',
        label: 'Files',
        does: 'The files you send the agency, and the files it asks for (01-13).',
        next: 'Files opens.',
      },
      {
        sel: '[data-test="portal-nav-team"]',
        label: 'Team',
        does: 'The people of your brand who use the portal; you can add a colleague (01-12).',
        next: 'Team opens.',
      },
      {
        sel: '[data-test="portal-language"]',
        label: /Language/,
        line: 1,
        name: 'Language',
        does: 'The language of the portal: 24 languages, each written in its own name.',
        next: 'The portal changes language at once; the choice is kept on this device only.',
        opens: { sel: '.v-select__content', what: 'the list of languages' },
      },
      {
        sel: '[data-test="portal-signout"]',
        label: 'Sign out',
        does: 'Signs you out of the portal. There is no confirm box.',
        next: "The brand portal's sign-in page opens (01-04).",
      },
    ],
    notShown: [
      'Ads: the tab shows only where the agency has switched on client ad review.',
      'Files and Team: only where the agency has switched on client onboarding.',
      'A person whose access was removed: the next tab they press takes them to the sign-in page.',
    ],
    read: [
      'apps/portal/src/components/PortalShell.vue',
      'components/LanguageSwitch.vue',
      'stores/session.ts',
      'i18n/locales/en.json',
    ],
  },
}

export const README_00 = {
  before: [
    "Each reader signs in to their own app: the agency and the editor to the agency app, the creator to the same app on a phone, the client people to their brand's portal.",
    "Every page of an app has the same frame around it. The four pictures here explain each frame once; the pictures of the stages that follow number only the page's own content.",
  ],
  next: [
    "Stage 01: the agency gives the brand's client people access to the portal and sends them the onboarding questionnaire.",
  ],
}
