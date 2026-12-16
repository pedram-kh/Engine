// Stage 01 of the picture user guide: its screens (BUILT) and its README's words. Format: see ../screens.mjs and PLAN.md §4.
// The portal pictures come first: "Active" and a last sign-in on the agency's Client access card (01-01) come only from a real code
// sign-in, which the portal pictures make. The two-editors picture (01-10) is last: Theo signs in there, and it answers a question.
import { ADA, VERA, NOBODY } from './people.mjs'
import { BRAND_TITLE } from './titles.mjs'

/** Theo Client of Oatvane (invented, GuideWalkSeeder::THEO): the second person in the two-editors picture (01-10). */
const THEO = 'theo@oatvane.example.test'

/** The language switch of the signed-out pages (the shared sign-in frame; the signed-in header is 00-04). */
const LANGUAGE = {
  sel: '[data-test="portal-language"]',
  label: /Language/,
  line: 1,
  name: 'Language',
  does: 'The language of the portal: 24 languages, each written in its own name.',
  next: 'The page changes language at once; the choice is kept on this device only.',
  opens: { sel: '.v-select__content', what: 'the list of languages' },
}

export const BUILT_01 = {
  '01-04': {
    title: 'The client signs in: the e-mail address',
    seed: 'onboarding',
    signIn: NOBODY,
    url: (ids) => `/b/${ids.portal_key}`,
    ready: '[data-test="signin-heading"]',
    // The card is set low on a tall empty background: the picture starts at the logo row (ruling 2, cut to content).
    parts: [{ from: '[data-test="auth-shell"] .auth-shell__header', to: 'bottom' }],
    who: "The brand's client people whom the agency gave access (01-01, 01-02), and the colleagues they added themselves (01-12). There is no password: each sign-in is a code sent by e-mail.",
    what: "The first page of the brand's portal. The client types their e-mail address and is sent a one-time code.",
    how: "The portal's address for the brand: the link in the agency's invitation e-mail, or the link the agency copied from the Client access card (01-01). Anyone signed out who opens a portal page comes here.",
    state: 'Nobody is signed in. The page does not name the brand.',
    usual:
      'Type your e-mail address, press Send me a code, then type the code from the e-mail on the next page (01-05).',
    controls: [
      LANGUAGE,
      {
        sel: '[data-test="signin-email"]',
        label: 'Email address',
        does: 'The e-mail address the agency gave access to.',
        next: 'A wrong form shows "Enter a valid email address." under the field.',
      },
      {
        sel: '[data-test="signin-send"]',
        label: 'Send me a code',
        does: 'Sends a 6-digit code to that address, if it has access to this brand. The page answers the same for any address, so it never tells who has access.',
        next: 'The code page opens (01-05). The e-mail "Your sign-in code for Oatvane" arrives with the code.',
      },
    ],
    notShown: [
      'Too many tries: more than 3 codes to one address in 10 minutes, and the page says "Too many tries just now. Wait a little and try again."',
      'Signed out: after a session ends, a blue line says "You were signed out. Sign in again to continue."',
      'An address without access: the page moves on to the code page all the same, but no e-mail is sent.',
    ],
    read: [
      'apps/portal/src/pages/SignInPage.vue',
      'components/PortalFrame.vue',
      'components/LanguageSwitch.vue',
      'router.ts',
      'i18n/locales/en.json',
      'apps/api/app/Modules/Portal/Services/PortalCodes.php',
      'config/portal.php',
      'apps/portal/tests/unit/pages.spec.ts and router.spec.ts (test names)',
    ],
  },
  '01-05': {
    title: 'The client signs in: the code',
    seed: 'onboarding',
    signIn: NOBODY,
    url: (ids) => `/b/${ids.portal_key}`,
    ready: '[data-test="signin-heading"]',
    // The card is set low on a tall empty background: the picture starts at the logo row (ruling 2, cut to content).
    parts: [{ from: '[data-test="auth-shell"] .auth-shell__header', to: 'bottom' }],
    // The code page needs the address typed on the page before (it is kept in the page's memory only).
    prepare: async (page) => {
      await page.locator('[data-test="signin-email"] input').fill(VERA.email)
      await page.locator('[data-test="signin-send"]').click()
      await page
        .locator('[data-test="code-heading"]')
        .waitFor({ state: 'visible', timeout: 15_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    who: 'The client person who has just asked for a code (01-04).',
    what: 'The client types the 6-digit code from the e-mail and is signed in to the portal.',
    how: 'Only right after Send me a code (01-04), in the same tab. Opened any other way (a reload, a saved link), the sign-in page comes back.',
    state: 'Vera Client typed her address on the page before; the code is in her e-mail.',
    usual:
      'Type the 6 digits: the sixth signs you in by itself. No e-mail? Wait a minute and ask for a new code.',
    controls: [
      LANGUAGE,
      {
        sel: '[data-test="code-input"]',
        label: '6-digit code',
        does: 'The code from the e-mail. Only digits are taken; it works for 10 minutes.',
        next: 'With the sixth digit you are signed in, and Home opens (01-06). A wrong code empties the field: "That code did not work. Check it, or ask for a new one."',
      },
      {
        sel: '[data-test="code-verify"]',
        label: 'Sign in',
        does: 'Signs in with the code typed. Shut until all 6 digits are there.',
        next: 'Home opens (01-06).',
      },
      {
        sel: '[data-test="code-resend"]',
        label: /^Send a new code( in \d+ s)?$/,
        name: 'Send a new code',
        does: 'Sends another code to the same address. It counts down from 60 seconds before it can be pressed.',
        next: 'A green line says "If this address has access, a new code is on its way."',
      },
      {
        sel: '[data-test="code-change"]',
        label: 'Use a different email address',
        does: 'Goes back to type another address.',
        next: 'The sign-in page opens (01-04).',
      },
    ],
    notShown: [
      'Too many tries: the page says "Too many tries just now. Wait a little and try again."',
      'After a minute: the button reads "Send a new code" and can be pressed.',
    ],
    read: [
      'apps/portal/src/pages/CodePage.vue',
      'components/PortalFrame.vue',
      'stores/session.ts',
      'router.ts',
      'i18n/locales/en.json',
      'apps/api/app/Modules/Portal/Services/PortalCodes.php',
      'apps/portal/tests/unit/pages.spec.ts (test names)',
    ],
  },
  '01-06': {
    title: "The client's Home",
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/home`,
    ready: '[data-test="home-needs"]',
    who: 'Every client person of the brand; Home is the same for all of them. (The header around it is explained once, in 00-04.)',
    what: 'Home lists what the agency is waiting for from the client: the questionnaire, the files it asked for, approvals; and below, what the agency has shared.',
    how: 'The portal opens on Home after the sign-in; the Home tab of the header comes back to it.',
    state:
      'Oatvane has the questionnaire open (21 of 35 answered), one file request open ("Product photos") and a booking link for the kick-off call. Nothing has been shared yet.',
    usual: 'Work through "What needs you" from the top: each card opens the work itself.',
    controls: [
      {
        sel: '[data-test="home-need-questionnaire"] [data-test="home-need-open"]',
        label: 'Continue',
        does: 'The onboarding questionnaire, with how much is answered. When every answer is in, the card reads "Check your answers and send them to your agency".',
        next: 'The questionnaire opens at its first section (01-07).',
      },
      {
        sel: '[data-test^="home-need-request-"] [data-test="home-need-open"]',
        label: 'Upload a file',
        does: 'A file the agency asked for (here "Product photos"). One card for each open request.',
        next: 'Files opens with this request marked (01-13).',
      },
      {
        sel: '[data-test="home-kickoff-open"]',
        label: 'Book a time',
        does: "The agency's booking page for the kick-off call, in a new tab. Shown only when the agency saved a booking link (01-03).",
        next: "The agency's booking page opens in a new browser tab; the portal stays open.",
      },
    ],
    notShown: [
      'Nothing to do: "Nothing needs you right now. When your agency needs something from you, it will show here."',
      'Approvals: when the agency shares a wave, a card "Approve {n} items in {wave}" with Review (stage 04), and the shared wave below with Open.',
      "Ads: when ads wait for the client's review, a card with Review (stage 09).",
      'Submitted: after the questionnaire is sent, a card "Onboarding questionnaire · Submitted" with Edit answers.',
    ],
    read: [
      'apps/portal/src/pages/HomePage.vue',
      'api/portalApi.ts',
      'i18n/locales/en.json',
      'apps/api/app/Modules/Portal/Http/Controllers/PortalHomeController.php',
      'apps/portal/tests/unit/pl6x2.screens.spec.ts (test names)',
    ],
  },
  '01-07': {
    title: 'The questionnaire: one section',
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/questionnaire/goals`,
    ready: '[data-test="section-goals"]',
    who: 'Every client person of the brand: the questionnaire is shared, so colleagues answer it together (each answer shows who gave it). The agency reads the answers (01-11) but does not write them.',
    what: 'The onboarding questionnaire tells the agency about the brand: 35 questions in 8 sections. Each answer is saved by itself as it is typed; nothing is sent to the agency until Submit (01-09).',
    how: 'Home → "Finish the onboarding questionnaire" → Continue (01-06), or the link in the agency\'s e-mail "Please answer the questionnaire for Oatvane".',
    state:
      'The Goals section. Vera has answered the goals and the cost per order; Theo Client answered the return on ad spend ("Also answered by Theo Client"); the monthly ad spend is still open. The agency has asked a question on the cost per order (the 1 on its comment icon, 01-08).',
    usual:
      'Answer the questions of a section, then press Next at the bottom; the list on the left shows how far each section is. When every section is done, press Check your answers.',
    controls: [
      {
        sel: '[data-test="q-rail-business"]',
        label: /^Your business/,
        line: 1,
        name: 'A section in the list',
        does: 'Each section of the questionnaire, with how many of its questions are answered (a tick when all are) and who else answered there.',
        next: 'That section opens on the right.',
      },
      {
        sel: '[data-test="q-rail-review"]',
        label: 'Check your answers',
        does: 'All answers on one page, to check them and submit.',
        next: 'The check page opens (01-09).',
      },
      {
        sel: '[data-test="q-shared-open"]',
        label: 'Open Team',
        does: 'The questionnaire is shared with your colleagues; Team lists them and adds one.',
        next: 'Team opens (01-12).',
      },
      {
        sel: '[data-test="q-goal_primary-opt-sales"]',
        label: /^Sales/,
        line: 1,
        name: 'A choice',
        does: 'Picks (or drops) this answer; a question that allows several says "Pick all that apply". The answer is saved at once.',
        next: 'The choice turns green with a tick; the line at the top says "Saved".',
      },
      {
        sel: '[data-test="q-cpa_target-input"]',
        label: /.*/,
        name: 'A number answer',
        does: 'The answer, typed. It is saved a moment after you stop typing, or when you leave the field.',
        next: 'The line at the top says "Saving…", then "Saved". If someone else changed the same answer meanwhile, a box asks which to keep (01-10).',
      },
      {
        sel: '[data-test="q-cpa_target-comments"] [data-test="cv-qt-toggle"]',
        label: /^(\d+|Comments on this question)$/,
        name: 'Comments on this question',
        does: 'The comments on this question, between your team and the agency. The number on the icon is how many threads are open.',
        next: 'The comments open under the question (01-08).',
      },
      {
        sel: '[data-test="q-roas_target-input"]',
        label: /.*/,
        name: 'An optional answer',
        does: 'A question marked Optional may stay empty; the questionnaire can be submitted without it.',
        next: 'Saved as you type, as the other answers.',
      },
      {
        sel: '[data-test="q-spend_range-detail-current"]',
        label: 'current',
        does: 'Says whether the amount picked above is what you spend now or what you plan to spend.',
        next: 'Saved with the answer.',
      },
      {
        sel: '[data-test="q-next"]',
        label: 'Next: Audience',
        does: 'The next section. On the last section it reads "Check your answers".',
        next: 'The next section opens; what you typed is already saved.',
      },
      {
        sel: '[data-test="q-back"]',
        label: 'Back',
        does: 'The section before.',
        next: 'The section before opens.',
      },
    ],
    also: [
      {
        sel: '[data-test^="q-rail-"]:not([data-test="q-rail-review"])',
        name: 'The other sections in the list',
        does: 'Each opens its section, as the first one does.',
      },
      {
        sel: '[data-test^="q-goal_primary-opt-"], [data-test^="q-spend_range-opt-"]',
        name: 'The other choices',
        does: 'Each is picked or dropped as the first one; a question with one answer only (Monthly ad spend) swaps to the one pressed.',
      },
      {
        sel: '[data-test="cv-qt-toggle"]',
        name: 'The comment icons of the other questions',
        does: 'Each opens the comments of its own question, as on the cost per order.',
      },
      {
        sel: '[data-test="q-spend_range-detail-planned"]',
        name: 'planned',
        does: 'The other half of "This is our": the amount is what you plan to spend.',
      },
    ],
    notShown: [
      'A file question (Brand voice, Access): an Upload button, the files sent with Remove, and an upload that was not finished, which continues when the same file is chosen again.',
      'People and rows (Your business, Product): a row for each person or product, with "Add another person" or "Add product" and a remove button on each row.',
      'After submitting: a line at the top says "You have already submitted. Changes you make now are saved and your agency is told."',
      'Not sent: when the agency has not sent the questionnaire, the page says "There is no questionnaire for you right now." with Back to Home.',
      'A save that failed: the line at the top says "Not saved yet. We will try again."',
    ],
    read: [
      'apps/portal/src/pages/QuestionnairePage.vue',
      'questionnaire/Rail.vue',
      'SectionView.vue',
      'QuestionBlock.vue',
      'SaveStatus.vue',
      'definition.ts',
      'useQuestionnaire.ts',
      'inputs/ChoiceInput.vue',
      'inputs/NumberInput.vue',
      'inputs/TextInput.vue',
      'inputs/PeopleInput.vue',
      'inputs/RowsInput.vue',
      'inputs/FilesInput.vue',
      'i18n/locales/en.json',
      'packages/client-view/src/locales/en.json',
      'apps/api/app/Modules/Portal/Questionnaire/QuestionnaireDefinition.php',
      'Services/QuestionnaireService.php',
      'apps/portal/playwright/pl6x1/pl6x1.spec.ts (test names)',
    ],
  },
  '01-08': {
    title: "The questionnaire: a question's comments",
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/questionnaire/goals`,
    ready: '[data-test="section-goals"]',
    prepare: async (page) => {
      await page.locator('[data-test="q-cpa_target-comments"] [data-test="cv-qt-toggle"]').click()
      await page
        .locator('[data-test="q-cpa_target-comments"] [data-test="cv-thread"]')
        .first()
        .waitFor({ state: 'visible', timeout: 10_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(400)
    },
    parts: [
      {
        from: '.qn-page__main',
        to: '.qn-page__main',
        title: 'The Goals section, with the comments of "Target cost per order" open',
      },
    ],
    who: 'Every client person of the brand, and the agency on its answers page (01-11). A client person may edit or delete their own comment, and resolve only a thread they started; the agency may resolve any.',
    what: 'A conversation about one question: the agency asks what an answer means, the client explains. The comments sit with the question, so the answer and the talk stay together.',
    how: 'The comment icon under a question (01-07); the number on it is how many threads are open.',
    state:
      'Ada Admin of the agency asked whether the 14 euro is for a first order or for a new subscription; Vera replied in the same thread. The rest of the page is as in 01-07; the page title above it is left out of the picture.',
    usual:
      'Read the thread and press Reply to answer in it; to ask something new about the question, write in the box below and press Send.',
    controls: [
      {
        sel: '[data-test="q-cpa_target-input"]',
        label: /.*/,
        name: 'The answer',
        does: 'The answer the comments are about; it can be changed here while reading them.',
        next: 'Saved as you type (01-07).',
      },
      {
        sel: '[data-test="q-cpa_target-comments"] [data-test="cv-qt-toggle"]',
        label: /^(\d+|Comments on this question)$/,
        name: 'Comments on this question',
        does: 'Opens or closes the comments.',
        next: 'The comments close; the number of open threads stays on the icon.',
      },
      {
        sel: '[data-test="q-cpa_target-comments"] [data-test="cv-comment-edit"]',
        label: 'Edit',
        does: 'Changes your own comment, while nobody has replied after it.',
        next: 'The comment becomes a box with Save and Cancel.',
        who: 'The writer of the comment only.',
      },
      {
        sel: '[data-test="q-cpa_target-comments"] [data-test="cv-comment-delete"]',
        label: 'Delete',
        does: 'Deletes your own comment, after a question "Delete this comment?". The thread keeps a line "This comment was deleted."',
        next: '"Yes, delete" and Cancel appear beside it.',
        who: 'The writer of the comment only.',
        opens: {
          sel: '[data-test="q-cpa_target-comments"] [data-test="cv-delete-yes"]',
          what: 'the question "Delete this comment?"',
          close: '[data-test="q-cpa_target-comments"] [data-test="cv-delete-no"]',
          destructive: true,
        },
      },
      {
        sel: '[data-test="q-cpa_target-comments"] [data-test="cv-thread-reply"]',
        label: 'Reply',
        does: 'Answers in this thread.',
        next: 'A box "Write a reply…" opens under the thread, with Send and Cancel.',
      },
      {
        sel: '[data-test="q-cpa_target-comments"] [data-test="cv-composer-input"]',
        label: /^write a comment$/i,
        name: 'Write a comment',
        does: 'A new thread on this question, for something the threads above do not cover.',
        next: 'Send becomes pressable once something is typed.',
      },
      {
        sel: '[data-test="q-cpa_target-comments"] [data-test="cv-composer-send"]',
        label: 'Send',
        does: 'Saves the new comment as a thread of its own.',
        next: 'It appears above, with your name; the agency is told (in the app, and by e-mail at most every 30 minutes).',
      },
    ],
    also: [
      {
        sel: '[data-test^="q-rail-"], [data-test="q-shared-open"]',
        name: 'The list of sections and Open Team',
        does: 'As in 01-07.',
      },
      {
        sel: '[data-test^="q-goal_primary-opt-"], [data-test^="q-spend_range-opt-"], [data-test^="q-spend_range-detail-"], [data-test="q-roas_target-input"]',
        name: 'The other answers of the section',
        does: 'As in 01-07: each is saved as it is given.',
      },
      {
        sel: '[data-test="cv-qt-toggle"]',
        name: 'The comment icons of the other questions',
        does: 'Each opens the comments of its own question, as here.',
      },
      {
        sel: '[data-test="q-back"], [data-test="q-next"]',
        name: 'Back and Next',
        does: 'As in 01-07: the section before, or the next one.',
      },
    ],
    notShown: [
      'Resolve: on a thread you started, Resolve closes it; it moves under "Resolved {count}", where Reopen brings it back.',
      'Removed by the agency: an agency admin may remove the text of a client comment; it then reads "Removed by the agency."',
      'Too many comments in a short time: "Too many comments in a short time. Wait a moment."',
    ],
    read: [
      'apps/portal/src/questionnaire/QuestionComments.vue',
      'questionnaire/comments.ts',
      'packages/client-view/src/components/QuestionThread.vue',
      'CommentThread.vue',
      'packages/client-view/src/locales/en.json',
      'apps/api/app/Modules/Portal/Questionnaire/Services/QuestionnaireComments.php',
      'QuestionnaireNotifier.php',
    ],
  },
  '01-09': {
    title: 'The questionnaire: check your answers',
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/questionnaire/review`,
    ready: '[data-test="q-review"]',
    repeats: [
      {
        sel: '.qn-review__section',
        keep: 2,
        say: 'Audience, Brand voice, Product, Ad history, Proof and rules, and Access are left out of this picture: they look the same, each with Edit, its questions and answers, and a comment icon on each question.',
      },
    ],
    parts: [
      {
        from: 'top',
        to: '[data-test="review-business"]',
        title: 'The top of the page and the first section',
      },
      {
        from: '[data-test="review-goals"]',
        to: 'bottom',
        title: 'A section that needs an answer, and Submit',
      },
    ],
    who: 'Every client person of the brand. Any of them may submit for the whole brand.',
    what: 'All answers on one page, section by section, with what is still missing; and Submit, which tells the agency the questionnaire is done.',
    how: '"Check your answers" in the list on the left (01-07), or Next on the last section.',
    state:
      'Your business is complete; Goals needs an answer (the monthly ad spend). 21 of 35 are answered, so the button reads "Submit with answers missing".',
    usual:
      'Read through; press Edit on a section to change it; then Submit. Answers can still be changed after submitting: the agency is told.',
    controls: [
      {
        sel: '[data-test="review-edit-business"]',
        label: 'Edit',
        does: 'Goes back to this section to change its answers.',
        next: 'The section opens (01-07).',
      },
      {
        sel: '[data-test="review-q-contact_primary"] [data-test="cv-qt-toggle"]',
        label: /^(\d+|Comments on this question)$/,
        name: 'Comments on this question',
        does: 'The comments of this question, as on the section page.',
        next: 'The comments open under the answer (01-08).',
      },
      {
        sel: '[data-test="q-submit"]',
        label: 'Submit with answers missing',
        does: 'Tells the agency the questionnaire is done. With answers missing, the first press only asks: "{n} required questions are still empty. Submit anyway?", with Keep editing; the second press submits. With every answer in, it reads Submit.',
        next: 'A thank-you page with "What happens next" and, where the agency saved one, a link to book the kick-off call. The agency\'s admins and managers are told in the app and by e-mail.',
      },
    ],
    also: [
      {
        sel: '[data-test^="q-rail-"], [data-test="q-shared-open"]',
        name: 'The list of sections and Open Team',
        does: 'As on the section pages (01-07); "Check your answers" in the list is this page.',
      },
      {
        sel: '[data-test^="review-edit-"]',
        name: 'Edit on the other sections',
        does: 'Each opens its own section.',
      },
      {
        sel: '[data-test="cv-qt-toggle"]',
        name: 'The comment icons of the other questions',
        does: 'Each opens the comments of its question.',
      },
    ],
    notShown: [
      'The confirm line: after the first press on "Submit with answers missing", the line above it asks "Submit anyway?" and Keep editing appears.',
      'After submitting: Thanks, with Book kick-off call (when the agency saved a booking link), Go to portal home and Edit my answers.',
      'A submit that failed: "The questionnaire could not be submitted. Try again."',
    ],
    read: [
      'apps/portal/src/questionnaire/ReviewView.vue',
      'ThanksView.vue',
      'answeredBy.ts',
      'pages/QuestionnairePage.vue',
      'i18n/locales/en.json',
      'apps/api/app/Modules/Portal/Questionnaire/Services/QuestionnaireService.php (submit)',
      'QuestionnaireNotifier.php',
    ],
  },
  '01-12': {
    title: "The client's team",
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/team`,
    ready: '[data-test="team-list"]',
    who: 'Every client person of the brand: any of them may invite a colleague (there are no roles in the portal). The agency sees who was added this way on its Client access card (01-01).',
    what: "The brand's people who can use the portal, and a form to invite one more.",
    how: 'The Team tab of the header, or "Open Team" beside the questionnaire (01-07).',
    state:
      'Vera (Active, "You"), Theo Client (added by the agency) and Una Client (added by Vera) are listed; Theo and Una have not signed in yet. Ivo Client, whose access the agency removed, is not listed.',
    usual:
      "Type the colleague's name and e-mail address and press Send invitation; they get an e-mail with the link and sign in like you (01-04).",
    controls: [
      {
        sel: '[data-test="team-name"]',
        label: 'Name',
        does: "The colleague's name, as the agency and the team will see it.",
        next: 'Nothing is sent yet.',
      },
      {
        sel: '[data-test="team-email"]',
        label: 'Email address',
        does: "The colleague's e-mail address; the invitation and the sign-in codes go there.",
        next: 'Nothing is sent yet.',
      },
      {
        sel: '[data-test="team-send"]',
        label: 'Send invitation',
        does: 'Adds the colleague to the brand and sends the e-mail "You were invited to the Oatvane portal on Catalyst".',
        next: '"Invitation sent." The colleague is listed as Invited; the agency is told in the app ("A client invited a colleague to their portal.").',
      },
    ],
    notShown: [
      'Refused: "Check the name and the email address.", "Your team is full. Ask your agency to add more people.", "You have reached today\'s limit for invitations. Try again tomorrow." or "That person cannot be added."',
      'Off: where the agency has not switched on client onboarding, Team is not in the header and its address shows 01-17.',
    ],
    read: [
      'apps/portal/src/pages/TeamPage.vue',
      'api/portalApi.ts',
      'i18n/locales/en.json',
      'apps/api/app/Modules/Portal/Services/ClientTeamService.php',
      'ClientTeamFilesNotifier.php',
    ],
  },
  '01-13': {
    title: "The client's files",
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/files`,
    ready: '[data-test="files-list"]',
    who: 'Every client person of the brand. Anyone may download every file; only the person who sent a file may remove it.',
    what: 'The files the client sends the agency: those it asked for, and any others; with a note for the agency if needed.',
    how: 'The Files tab of the header, or "Upload a file" on a request on Home (01-06).',
    state:
      'The agency asked for "Product photos" (open) and "Logo files", which Vera answered with oatvane-logo.pdf and a note. She also sent a price list on its own; the brand guidelines came with the questionnaire.',
    usual:
      'For a request: write a note if needed, press "Upload for this request" and choose the file. For anything else: "Upload files" under "Send other files". Keep the page open while it uploads.',
    controls: [
      {
        sel: '[data-test="files-note-request"]',
        label: /^Add a note for your agency/,
        name: 'Add a note for your agency',
        does: 'A note sent with the next file uploaded for a request (up to 500 characters).',
        next: 'The agency sees it beside the file (01-14).',
      },
      {
        sel: '[data-test^="files-request-upload-"]',
        label: 'Upload for this request',
        does: "Sends a file for this request. The computer's file chooser opens.",
        next: 'The file uploads with a progress bar; the request moves to Fulfilled and the agency is told in the app ("A client sent the file you asked for.").',
      },
      {
        sel: '[data-test="files-note-fulfilled"]',
        label: /^Add a note for your agency/,
        name: 'Add a note for your agency (fulfilled)',
        does: 'A note for one more file on a request already answered.',
        next: 'Sent with that file.',
      },
      {
        sel: '[data-test^="files-fulfilled-add-"]',
        label: 'Add another file',
        does: 'Sends one more file for a request that is already answered.',
        next: "The computer's file chooser opens; the file is added to the same request.",
      },
      {
        sel: '[data-test="files-note-other"]',
        label: /^Add a note for your agency/,
        name: 'Add a note for your agency (other files)',
        does: 'A note sent with the next file under "Send other files".',
        next: 'Sent with that file.',
      },
      {
        sel: '[data-test="files-upload"]',
        label: 'Upload files',
        does: 'Sends any other file: PDF, Word, Excel, images or ZIP. Several can be chosen at once.',
        next: 'Each file uploads with a progress bar and Cancel; the agency is told in the app (at most every 30 minutes).',
      },
      {
        sel: '[data-test^="files-download-"]',
        label: 'Download',
        does: 'Downloads the file.',
        next: 'The browser saves or opens it.',
      },
      {
        sel: '[data-test^="files-remove-"]',
        label: 'Remove',
        does: 'Removes your own file for everyone, after a question.',
        next: '"Remove this file for everyone?" with Remove and Cancel appears in the row.',
        who: 'The person who sent the file only.',
        opens: {
          sel: '[data-test^="files-remove-yes-"]',
          what: 'the question "Remove this file for everyone?"',
          close: '[data-test^="files-file-"] button:has-text("Cancel")',
          destructive: true,
        },
      },
    ],
    also: [
      {
        sel: '[data-test^="files-download-"]',
        name: 'Download on the other files',
        does: 'Each downloads its file.',
      },
      {
        sel: '[data-test^="files-remove-"]',
        name: 'Remove on the other files',
        does: 'Each asks first, as on the first file. Only on files you sent from this page yourself: a file sent with the questionnaire (here the brand guidelines) has Download only.',
      },
    ],
    notShown: [
      'An upload under way: a row per file with its progress and Cancel; after a failure, Try again.',
      'Refused: "This brand has reached the most files it can hold. Ask your agency.", "Finish or cancel an upload before you start another." or "That request is no longer open."',
      'A request closed while uploading: "That request was already closed, but your file was kept."',
      'No files: "No files yet."',
    ],
    read: [
      'apps/portal/src/pages/FilesPage.vue',
      'api/portalApi.ts',
      'i18n/locales/en.json',
      'apps/api/app/Modules/Portal/Services/ClientFiles.php',
      'FileRequestService.php',
      'ClientTeamFilesNotifier.php',
      'apps/portal/tests/unit/pl6x2.files.spec.ts (test names)',
    ],
  },
  '01-17': {
    title: 'A portal address that does not exist',
    seed: 'onboarding',
    signIn: NOBODY,
    url: () => '/b/not-a-portal-key',
    ready: '[data-test="unavailable-heading"]',
    // The card is set low on a tall empty background: the picture starts at the logo row (ruling 2, cut to content).
    parts: [{ from: '[data-test="auth-shell"] .auth-shell__header', to: 'bottom' }],
    who: "Anyone who opens a portal address that is not a brand's portal: a mistyped or cut-off link.",
    what: 'The portal says the page is not available and names no brand.',
    how: "Any portal address that is not a brand's portal link; Team and Files show it too where the agency has not switched on client onboarding.",
    state:
      'Nobody is signed in. The address typed was /b/not-a-portal-key; the portal shows this page and puts its own root address in the bar.',
    usual: 'Check the link in the e-mail, or ask your contact at the agency for it.',
    controls: [LANGUAGE],
    notShown: [
      'A well-formed link to a brand that does not exist opens the normal sign-in page (01-04), so the portal never tells which brands exist.',
    ],
    read: [
      'apps/portal/src/pages/UnavailablePage.vue',
      'components/PortalFrame.vue',
      'router.ts',
      'i18n/locales/en.json',
      'apps/portal/tests/unit/router.spec.ts (test names)',
    ],
  },
  '01-01': {
    title: "The brand's client people (Client access)",
    seed: 'onboarding',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="client-access-list"]',
    parts: [
      {
        from: '[data-test="client-access-panel"]',
        to: '[data-test="client-access-panel"]',
        title: 'The Client access card',
      },
    ],
    scope: '[data-test="client-access-panel"]',
    titleRow: BRAND_TITLE.titleRow,
    who: 'Admins and managers of the agency add people, send the e-mail again, remove and give back access; only an admin deletes a person. Staff see the list and Copy link only.',
    what: "The people at the brand who may open the brand's client portal, with where each stands. The portal is where the client answers the questionnaire, sends files and approves the work.",
    how: 'Brands → the brand → the Client access card in the column on the right (below Client files, Waves and Onboarding questionnaire).',
    state:
      'Vera Client has signed in (Active, with her last sign-in). Theo Client was added by Ada and has not signed in yet. Una Client was added by Vera in the portal ("Added by client · Invited by Vera Client"). Ivo Client has left Oatvane: his access is removed.',
    usual:
      'Add person for each person at the brand who should see the work; they get the e-mail with the link and sign in with a code. When someone leaves the brand, Remove access.',
    controls: [
      {
        sel: '[data-test="client-access-add-btn"]',
        label: 'Add person',
        does: 'Gives one more person at the brand access to its portal.',
        next: 'The box "Add person" opens (01-02).',
        opens: {
          sel: '[data-test="client-access-add-dialog"] .v-card',
          what: 'the box "Add person" (01-02)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="client-access-copy-btn"]',
        label: 'Copy link',
        does: "Copies the brand's portal address, to send it yourself. The link is safe to share: nobody gets in without a code sent to an address on this list.",
        next: '"Link copied." The address is ready to paste.',
        who: 'Everyone of the agency who sees the brand.',
      },
      {
        sel: '[data-test="client-access-send"]',
        label: 'Send email',
        does: 'Sends the invitation e-mail "You can now see Oatvane on Catalyst" again, with the link.',
        next: '"Email sent." Nothing else changes.',
      },
      {
        sel: '[data-test="client-access-remove"]',
        label: 'Remove access',
        does: 'Takes the person\'s access away, after a confirm box: "{name} is signed out at once and can no longer sign in. You can give access back later."',
        next: 'The row says "Access removed" and moves to the end of the list, with Give access back and Delete person.',
        opens: {
          sel: '[data-test="client-access-remove-dialog"] .v-card',
          what: 'the box "Remove access?"',
          close: '[data-test="client-access-remove-dialog"] button:has-text("Cancel")',
          destructive: true,
        },
      },
      {
        sel: '[data-test="client-access-restore"]',
        label: 'Give access back',
        does: 'Lets a removed person sign in again, at once (no confirm box), and sends them the invitation e-mail again.',
        next: '"Access given back. The email is on its way." The row says Invited.',
      },
      {
        sel: '[data-test="client-access-delete"]',
        label: 'Delete person',
        does: 'Deletes a removed person for good, after a confirm box: "{name} will be deleted. This cannot be undone." Offered only after access was removed.',
        next: '"Person deleted." The row leaves the list.',
        who: 'Agency admins only.',
        opens: {
          sel: '[data-test="client-access-delete-dialog"] .v-card',
          what: 'the box "Delete person?"',
          close: '[data-test="client-access-delete-dialog"] button:has-text("Cancel")',
          destructive: true,
        },
      },
    ],
    also: [
      {
        sel: '[data-test="client-access-send"]',
        name: 'Send email on the other rows',
        does: 'Each sends that person the invitation e-mail again.',
      },
      {
        sel: '[data-test="client-access-remove"]',
        name: 'Remove access on the other rows',
        does: 'Each asks first, as on the first row.',
      },
      ...BRAND_TITLE.also,
    ],
    notShown: [
      'Nobody yet: "No one has access yet. Add a person and they get an email with the link to the portal."',
      'No portal address on the server: a yellow line says so; Copy link is shut and no invitation can be e-mailed.',
      'Too many e-mails: "Too many emails just now. Try again later."',
      'A person added by someone who has since left: "Invited by a former client contact".',
    ],
    read: [
      'apps/main/src/modules/brands/components/BrandClientAccessPanel.vue',
      'pages/BrandDetailPage.vue',
      'apps/main/src/core/i18n/locales/en/app.json',
      'apps/api/app/Modules/Portal/Http/Controllers/ClientAccessController.php',
      'Services/ClientPeopleService.php',
      'Services/PortalCodes.php',
      'BrandClientAccessPanel.spec.ts and BrandDetailPage.portal.spec.ts (test names)',
    ],
  },
  '01-02': {
    title: 'Add a client person',
    seed: 'onboarding',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="client-access-list"]',
    prepare: async (page) => {
      // Pressed where it is, without scrolling: a dialog fixes the page at its scroll, and the numbers are laid on the page unscrolled.
      await page.locator('[data-test="client-access-add-btn"]').evaluate((e) => e.click())
      await page
        .locator('[data-test="client-access-add-dialog"] .v-card')
        .waitFor({ state: 'visible', timeout: 10_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: '[data-test="client-access-add-dialog"]',
    who: 'Agency admins and managers.',
    what: 'Gives one person at the brand access to the brand\'s portal; they are e-mailed the link at once. (The button and the box say "Add person".)',
    how: 'Brands → the brand → Client access → Add person (01-01).',
    state: 'The box is empty, as it opens.',
    usual: "Type the person's name and e-mail address and press Add and send email.",
    controls: [
      {
        sel: '[data-test="client-access-name-input"]',
        label: 'Name',
        does: "The person's name, as the portal and the agency show it.",
        next: 'Empty, Add and send email says "Enter a name."',
      },
      {
        sel: '[data-test="client-access-email-input"]',
        label: 'Email address',
        does: 'The address the invitation and the sign-in codes go to.',
        next: 'A wrong form says "Enter a valid email address."; an address already on the list says "This email address is already on this brand\'s list."',
      },
      {
        sel: '[data-test="client-access-add-dialog"] button:has-text("Cancel")',
        label: 'Cancel',
        does: 'Closes the box without adding anyone.',
        next: 'Back to the Client access card (01-01).',
      },
      {
        sel: '[data-test="client-access-add-save"]',
        label: 'Add and send email',
        does: 'Adds the person and e-mails them "You can now see Oatvane on Catalyst", with the link to the portal.',
        next: 'The box closes: "Person added. The email is on its way." The person is listed as Invited and signs in with a code (01-04).',
      },
    ],
    notShown: ['Too many e-mails: "Too many emails just now. Try again later."'],
    read: [
      'apps/main/src/modules/brands/components/BrandClientAccessPanel.vue',
      'apps/main/src/core/i18n/locales/en/app.json',
      'apps/api/app/Modules/Portal/Services/ClientPeopleService.php',
      'BrandClientAccessPanel.spec.ts (test names)',
    ],
  },
  '01-03': {
    title: 'Send the onboarding questionnaire',
    seed: 'onboarding',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="questionnaire-state"]',
    parts: [
      {
        from: '[data-test="brand-questionnaire-panel"]',
        to: '[data-test="brand-questionnaire-panel"]',
        title: 'The Onboarding questionnaire card',
      },
    ],
    scope: '[data-test="brand-questionnaire-panel"]',
    titleRow: BRAND_TITLE.titleRow,
    also: [...BRAND_TITLE.also],
    who: 'Admins and managers of the agency send the questionnaire and save the links. Staff see the state and Open the answers only.',
    what: "The brand's onboarding questionnaire: 35 questions the client answers about the brand, in the portal. Here the agency sends it, follows how far the client is, and sets what the client sees with it.",
    how: 'Brands → the brand → the Onboarding questionnaire card in the column on the right.',
    state: 'Sent today; 21 of 35 answered. The booking link and the two contacts are saved.',
    usual:
      'Add the client people first (01-01), then Send questionnaire; save the booking link for the kick-off call. Open the answers when the client has written them.',
    controls: [
      {
        sel: '[data-test="questionnaire-send"]',
        label: 'Send again',
        does: 'Sends the e-mail "Please answer the questionnaire for Oatvane" to every client person of the brand. Before the first sending it reads "Send questionnaire".',
        next: '"Sent again to 3 people." The client people find the questionnaire on their Home (01-06).',
      },
      {
        sel: '[data-test="questionnaire-open"]',
        label: 'Open the answers',
        does: 'The answers so far, question by question.',
        next: 'The answers page opens (01-11).',
        who: 'Everyone of the agency who sees the brand.',
      },
      {
        sel: '[data-test="questionnaire-booking-input"]',
        label: 'Booking link for the kick-off call',
        does: 'A link to book the kick-off call (it must start with https://). The client sees it on Home ("Book a time", 01-06) and after submitting; the line under the field names only the second.',
        next: 'Save link becomes pressable.',
      },
      {
        sel: '[data-test="questionnaire-booking-save"]',
        label: 'Save link',
        does: 'Saves the booking link. Shut until the link is changed.',
        next: '"Saved"; a link that does not start with https:// says "Enter a link that starts with https://".',
      },
      {
        sel: '[data-test="questionnaire-partner-input"]',
        label: 'Meta partner ID',
        does: "This brand's own Meta partner ID (5 to 24 digits), shown to the client in the questionnaire's Access section. Empty uses the agency's own value from its settings; where the agency has none, as here, nothing is shown (the line under the field says which).",
        next: 'Save becomes pressable.',
      },
      {
        sel: '[data-test="questionnaire-design-input"]',
        label: 'Design contact email',
        does: "The address the client is asked to share Figma files with, in the questionnaire's Access section. Empty uses the agency's value; where it has none, as here, nothing is shown.",
        next: 'Save becomes pressable.',
      },
      {
        sel: '[data-test="questionnaire-contacts-save"]',
        label: 'Save',
        does: 'Saves the two contacts. Shut until one is changed.',
        next: '"Saved".',
      },
    ],
    notShown: [
      'Not sent: the card says "Not sent yet", and the button reads Send questionnaire.',
      'Submitted: the card says "Submitted {date}", and "Answers changed since submitting ({date})" if the client changed answers afterwards.',
      'Nobody to send to: "Add a client person first."',
    ],
    read: [
      'apps/main/src/modules/brands/components/BrandQuestionnairePanel.vue',
      'apps/main/src/core/i18n/locales/en/app.json',
      'apps/api/app/Modules/Portal/Questionnaire/Http/Controllers/AgencyQuestionnaireController.php',
      'Services/QuestionnaireService.php',
      'BrandQuestionnairePanel.spec.ts (test names)',
    ],
  },
  '01-11': {
    title: "The questionnaire's answers, for the agency",
    seed: 'onboarding',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}/questionnaire`,
    ready: '[data-test="questionnaire-summary"]',
    parts: [
      {
        from: 'top',
        to: '[data-test="answers-business"]',
        title: 'The top of the page and the first section',
      },
      {
        from: '[data-test="answers-goals"]',
        to: '[data-guide-note]',
        title: 'Goals, with the open thread on the cost per order',
      },
      {
        from: '[data-test="answers-voice"]',
        to: '[data-test="answers-voice"]',
        title: 'Brand voice, with the file sent with an answer',
      },
      {
        from: '[data-test="answers-product"]',
        to: '[data-test="answers-product"]',
        title: 'Product, with the USPs to put into a wave',
      },
    ],
    repeats: [
      {
        sel: '.qa-section:not([data-test="answers-business"]):not([data-test="answers-voice"]):not([data-test="answers-product"])',
        keep: 1,
        say: 'Audience, Ad history, Proof and rules, and Access are left out of this picture: they look the same, each question with its answer, who gave it and its comment icon.',
      },
    ],
    who: 'Everyone of the agency who sees the brand reads the answers and may comment. "Use as starting USPs" is for admins and managers.',
    what: "The client's answers, question by question, with who answered each, the files sent with them, and a comment thread on each question that the client sees (01-08).",
    how: 'Brands → the brand → Onboarding questionnaire → Open the answers (01-03), or "Questionnaire answers" on the Client files card (01-14).',
    state:
      '21 of 35 answered, not submitted yet. The brand guidelines came as a PDF; the cost per order has an open thread. Oatvane has no wave yet, so the USPs cannot be used yet.',
    usual:
      'Read the answers; ask on a question where something is unclear (its comment icon); once a wave exists, put the USPs into it with "Use as starting USPs".',
    controls: [
      {
        sel: '[data-test="questionnaire-back"]',
        label: 'Back to the brand',
        does: "Back to the brand's page.",
        next: 'The brand page opens (01-01, 01-03).',
      },
      {
        sel: '[data-test="answer-contact_primary"] [data-test="cv-qt-toggle"]',
        label: /^(\d+|Comments on this question)$/,
        name: 'Comments on this question',
        does: 'The comments on this question, shared with the client. The agency may comment and resolve any thread; an admin may remove the text of a client comment.',
        next: 'The thread opens under the answer, framed "Visible to the client" (as 01-08).',
      },
      {
        sel: '[data-test="answer-guidelines_file-download"]',
        label: 'Download',
        does: 'Downloads the file the client sent with this answer.',
        next: 'The browser saves or opens it; if it fails, "The file could not be downloaded."',
      },
      {
        sel: '[data-test="questionnaire-usps-wave"]',
        label: 'Wave',
        does: 'The wave to put the client\'s USPs into. Shut while the brand has no wave: "This brand has no waves yet."',
        next: 'With a wave chosen, Use as starting USPs can be pressed.',
        opens: {
          sel: '.v-select__content',
          what: 'the list of waves',
          shut: 'Oatvane has no wave yet',
        },
      },
      {
        sel: '[data-test="questionnaire-usps-run"]',
        label: 'Use as starting USPs',
        does: "Adds the client's USPs to the chosen wave's USPs, up to the wave's limit, without replacing any (stage 03).",
        next: '"Added {n}.", or "Added {added}, not added {skipped}: {why}."',
        who: 'Agency admins and managers.',
      },
    ],
    also: [
      {
        sel: '[data-test="cv-qt-toggle"]',
        name: 'The comment icons of the other questions',
        does: 'Each opens the thread of its own question.',
      },
    ],
    notShown: [
      'Not sent: "The questionnaire has not been sent yet."',
      'Submitted: "Submitted on {date} by {name}", and "Answers changed since submitting ({date})" after later changes.',
      'An answer by someone who has left: "A former client contact".',
    ],
    read: [
      'apps/main/src/modules/brands/pages/BrandQuestionnairePage.vue',
      'packages/client-view/src/components/QuestionThread.vue',
      'CommentThread.vue',
      'apps/main/src/core/i18n/locales/en/app.json',
      'apps/api/app/Modules/Portal/Questionnaire/Http/Controllers/AgencyQuestionnaireController.php',
      'BrandQuestionnairePage.spec.ts (test names)',
    ],
  },
  '01-14': {
    title: 'Client files and file requests, for the agency',
    seed: 'onboarding',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="brand-files-table"]',
    parts: [
      {
        from: '[data-test="brand-files-panel"]',
        to: '[data-test="brand-files-panel"]',
        title: 'The Client files card',
      },
    ],
    scope: '[data-test="brand-files-panel"]',
    titleRow: BRAND_TITLE.titleRow,
    who: 'Admins and managers upload, ask for files, withdraw requests and delete files. Staff see the lists and download.',
    what: "The brand's files: the agency's own (briefs, research) and the client's (sent in the portal, 01-13), and the files the agency asked the client for.",
    how: 'Brands → the brand → the Client files card, first in the column on the right.',
    state:
      'Two requests: "Product photos" (open) and "Logo files", answered with oatvane-logo.pdf by Vera Client. The files: the agency\'s brief, Vera\'s logo (with her note), her price list and the brand guidelines from the questionnaire.',
    usual:
      "Request a file for each thing you need from the client; it appears on their Home (01-06). Upload the agency's own files with Upload files, or drop them on the card.",
    controls: [
      {
        sel: '[data-test="brand-files-upload-btn"]',
        label: 'Upload files',
        does: "Uploads the agency's own files for the brand, with a type (brief, research, guidelines, assets, other).",
        next: 'The box "Upload client files" opens (01-16).',
        opens: {
          sel: '[data-test="brand-file-upload-dialog"] .v-card',
          what: 'the box "Upload client files" (01-16)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test="brand-requests-new"]',
        label: 'Request a file',
        does: 'Asks the client for a file. (The button says "Request a file".)',
        next: 'The box "Request a file" opens (01-15).',
        opens: {
          sel: '[data-test="brand-requests-dialog"] .v-card',
          what: 'the box "Request a file" (01-15)',
          elsewhere: true,
        },
      },
      {
        sel: '[data-test^="brand-request-withdraw-"]',
        label: 'Withdraw',
        does: 'Takes an open request back at once (there is no confirm box, and a withdrawn request never opens again). The client is not told; it leaves their Home and Files.',
        next: 'The request says Withdrawn.',
      },
      {
        sel: '[data-test="brand-files-answers-link"]',
        label: 'Questionnaire answers',
        does: "The client's questionnaire answers. Shown once the questionnaire is sent.",
        next: 'The answers page opens (01-11).',
        who: 'Everyone of the agency who sees the brand.',
      },
      {
        sel: '[data-test="brand-files-dropzone"]',
        label: /^Drag files here to upload/,
        name: 'The drop place',
        does: 'Files dragged here from the computer are uploaded as with Upload files.',
        next: 'The box "Upload client files" opens with them (01-16).',
      },
      {
        sel: '[data-test^="brand-file-menu-"]',
        label: 'File actions',
        does: 'The menu of a file: Download, and Delete, which asks "Delete {name}? This cannot be undone." first.',
        next: 'The menu opens under the button.',
        opens: {
          sel: '.v-overlay--active .v-list',
          what: 'the menu of the file (Download, Delete)',
        },
      },
    ],
    also: [
      {
        sel: '[data-test^="brand-file-menu-"]',
        name: 'The menus of the other files',
        does: 'The same menu, for each file.',
      },
      ...BRAND_TITLE.also,
    ],
    notShown: [
      'Nothing yet: "No file requests yet." and "No client files yet."',
      'A withdrawn request: its pill says Withdrawn and it has no button.',
      'Delete, inside the menu: the confirm box "Delete file" with Cancel and Delete (not opened in this run).',
    ],
    read: [
      'apps/main/src/modules/brands/components/BrandClientFilesPanel.vue',
      'BrandFileRequestsPanel.vue',
      'BrandFileUploadDialog.vue',
      'apps/main/src/core/i18n/locales/en/app.json',
      'apps/api/app/Modules/Portal/Http/Controllers/AgencyFileRequestController.php',
      'Services/FileRequestService.php',
      'apps/api/app/Modules/Brands/Services/BrandFileUploadService.php',
      'BrandClientFilesPanel.spec.ts and BrandFileRequestsPanel.spec.ts (test names)',
    ],
  },
  '01-15': {
    title: 'Request a file from the client',
    seed: 'onboarding',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="brand-files-table"]',
    prepare: async (page) => {
      // Pressed where it is, without scrolling: a dialog fixes the page at its scroll, and the numbers are laid on the page unscrolled.
      await page.locator('[data-test="brand-requests-new"]').evaluate((e) => e.click())
      await page
        .locator('[data-test="brand-requests-dialog"] .v-card')
        .waitFor({ state: 'visible', timeout: 10_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: '[data-test="brand-requests-dialog"]',
    who: 'Agency admins and managers.',
    what: 'Asks the client for one file, by a short title. (The button and the box say "Request a file".)',
    how: 'Brands → the brand → Client files → Request a file (01-14).',
    state: 'The box is empty, as it opens.',
    usual: 'Say in a few words what you need ("Product photos") and press Send request.',
    controls: [
      {
        sel: '[data-test="brand-requests-title"]',
        label: 'What do you need?',
        does: 'A short title, up to 120 characters. The client sees it on their Home and Files pages.',
        next: 'Empty or too long, Send request says "Give the file a short title (up to 120 characters)."',
      },
      {
        sel: '[data-test="brand-requests-dialog"] button:has-text("Cancel")',
        label: 'Cancel',
        does: 'Closes the box without asking.',
        next: 'Back to the Client files card (01-14).',
      },
      {
        sel: '[data-test="brand-requests-send"]',
        label: 'Send request',
        does: 'Sends the request: every client person of the brand gets the e-mail "Oatvane: a file is needed".',
        next: 'The box closes; the request is listed first as Open. The client sees it on Home (01-06) and Files (01-13).',
      },
    ],
    notShown: [
      'Refused: "There are already as many open requests as this brand can have. Withdraw one first.", "Too many requests today. Try again tomorrow.", "Nobody at this brand has access yet. Add a person first." or "This brand is archived."',
    ],
    read: [
      'apps/main/src/modules/brands/components/BrandFileRequestsPanel.vue',
      'apps/main/src/core/i18n/locales/en/app.json',
      'apps/api/app/Modules/Portal/Services/FileRequestService.php',
      'BrandFileRequestsPanel.spec.ts (test names)',
    ],
  },
  '01-16': {
    title: "Upload the agency's files for the brand",
    seed: 'onboarding',
    signIn: ADA,
    url: (ids) => `/brands/${ids.brand}`,
    ready: '[data-test="brand-files-table"]',
    prepare: async (page) => {
      // Pressed where it is, without scrolling: a dialog fixes the page at its scroll, and the numbers are laid on the page unscrolled.
      await page.locator('[data-test="brand-files-upload-btn"]').evaluate((e) => e.click())
      await page
        .locator('[data-test="brand-file-upload-dialog"] .v-card')
        .waitFor({ state: 'visible', timeout: 10_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: '[data-test="brand-file-upload-dialog"]',
    who: 'Agency admins and managers.',
    what: "Uploads the agency's own files for the brand, each with a type. They are listed on the Client files card; the client does not see them.",
    how: 'Brands → the brand → Client files → Upload files, or files dropped on the card (01-14).',
    state: 'The box as it opens: the type is Other, no file chosen yet.',
    usual:
      'Pick the type first, then Choose files: each file starts uploading at once. Press Done when they say "Uploaded".',
    controls: [
      {
        sel: '[data-test="brand-file-type"]',
        label: 'File type',
        does: 'The type the files are filed under: Brief, Research, Guidelines, Assets or Other.',
        next: 'The files chosen next get this type.',
        opens: { sel: '.v-select__content', what: 'the list of file types' },
      },
      {
        sel: '[data-test="brand-file-input"]',
        label: /Choose files/,
        name: 'Choose files',
        does: "Opens the computer's file chooser; several files may be chosen. PDF, Word, Excel, text, CSV, images or ZIP, up to 300 MB each.",
        next: 'Each file uploads at once: "Uploading {name}…", then "Uploaded {name}."',
      },
      {
        sel: '[data-test="brand-file-upload-close"]',
        label: 'Done',
        does: 'Closes the box. Shut while a file is still uploading.',
        next: 'The files are on the Client files card (01-14).',
      },
    ],
    notShown: [
      'Refused files: "{name} is larger than 300 MB.", "{name} is not a supported file type." or "{name} could not be uploaded. Try again."',
      'An archived brand: "This brand is archived. Restore it to change its files."',
    ],
    read: [
      'apps/main/src/modules/brands/components/BrandFileUploadDialog.vue',
      'BrandClientFilesPanel.vue',
      'apps/main/src/core/i18n/locales/en/app.json',
      'apps/api/app/Modules/Brands/Services/BrandFileUploadService.php',
    ],
  },
  '01-10': {
    title: 'The questionnaire: two people change the same answer',
    seed: 'onboarding',
    signIn: VERA,
    url: (ids) => `/b/${ids.portal_key}/questionnaire/history`,
    ready: '[data-test="section-history"]',
    // Vera's page is open; Theo, on his own computer, answers "What has worked best?" first; then Vera types her own answer there.
    prepare: async (page, ids, tools) => {
      const theo = await tools.portalAs(THEO)
      await theo.goto(new URL(`/b/${ids.portal_key}/questionnaire/history`, theo.url()).href)
      await theo
        .locator('[data-test="q-worked_best-input"]')
        .fill('Short clips of customers making the cup at their desk, filmed on a phone.')
      await theo
        .locator('[data-test="q-status"]')
        .filter({ hasText: /^Saved/ })
        .waitFor({ state: 'visible', timeout: 15_000 })
      await page
        .locator('[data-test="q-worked_best-input"]')
        .fill('Morning routine videos by creators, filmed at home before work.')
      await page
        .locator('[data-test="q-conflict"] .v-card')
        .waitFor({ state: 'visible', timeout: 15_000 })
      await page.mouse.move(0, 0)
      await page.waitForTimeout(500)
    },
    shot: 'screen',
    scope: '[data-test="q-conflict"]',
    who: 'Any client person whose answer was changed by a colleague while they were typing it.',
    what: 'Two people of the brand answered the same question at the same time. Nothing is lost: the box shows both answers and asks which to keep.',
    how: 'It opens by itself on the questionnaire page (01-07) when the answer being typed was changed by someone else meanwhile.',
    state:
      'Theo Client answered "What has worked best?" a moment before Vera typed her own answer there.',
    usual:
      "Read both; keep the better one. To keep parts of both, press Keep mine and add Theo's words to it.",
    controls: [
      {
        sel: '[data-test="q-conflict-theirs-btn"]',
        label: 'Use theirs',
        does: "Keeps the colleague's answer and drops what you typed.",
        next: "The box closes; the question shows the colleague's answer.",
      },
      {
        sel: '[data-test="q-conflict-mine-btn"]',
        label: 'Keep mine',
        does: "Saves your answer over the colleague's.",
        next: 'The box closes; your answer is saved ("Saved").',
      },
    ],
    notShown: [
      'An empty side: where one of the two answers is empty, it reads "(empty)".',
      'Someone who has left: the name reads "Someone from your team".',
    ],
    read: [
      'apps/portal/src/questionnaire/ConflictDialog.vue',
      'useQuestionnaire.ts',
      'inputs/TextInput.vue',
      'i18n/locales/en.json',
      'apps/api/app/Modules/Portal/Questionnaire/Services/QuestionnaireService.php (answer)',
      'apps/portal/playwright/pl6x1/pl6x1.spec.ts (the conflict test)',
    ],
  },
}

export const README_01 = {
  before: [
    "Stage 00: the frames around every page, among them the client portal's header (00-04).",
    'The agency Catalyst has the brand Oatvane, with its first client person, Vera Client.',
  ],
  next: ['Stage 02: the agency makes the first wave for Oatvane and its campaign.'],
}
