# The client's team

Reader: the client · computer width (1600)

**Who uses it.** Every client person of the brand: any of them may invite a colleague (there are no roles in the portal). The agency sees who was added this way on its Client access card (01-01).

**What it is for.** The brand's people who can use the portal, and a form to invite one more.

**How to get there.** The Team tab of the header, or "Open Team" beside the questionnaire (01-07).

**In this picture.** Vera (Active, "You"), Theo Client (added by the agency) and Una Client (added by Vera) are listed; Theo and Una have not signed in yet. Ivo Client, whose access the agency removed, is not listed.

**The usual order.** Type the colleague's name and e-mail address and press Send invitation; they get an e-mail with the link and sign in like you (01-04).

![The client's team](12-client-team.png)

## The numbers

1. **Name**: The colleague's name, as the agency and the team will see it. Next: Nothing is sent yet.
2. **Email address**: The colleague's e-mail address; the invitation and the sign-in codes go there. Next: Nothing is sent yet.
3. **Send invitation**: Adds the colleague to the brand and sends the e-mail "You were invited to the Oatvane portal on Catalyst". Next: "Invitation sent." The colleague is listed as Invited; the agency is told in the app ("A client invited a colleague to their portal.").

## Not shown in this picture

- Refused: "Check the name and the email address.", "Your team is full. Ask your agency to add more people.", "You have reached today's limit for invitations. Try again tomorrow." or "That person cannot be added."
- Off: where the agency has not switched on client onboarding, Team is not in the header and its address shows 01-17.

Read from: apps/portal/src/pages/TeamPage.vue, api/portalApi.ts, i18n/locales/en.json, apps/api/app/Modules/Portal/Services/ClientTeamService.php, ClientTeamFilesNotifier.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
