# Notify the client

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency. A staff member does not have "Tell the client" in the sheet.

**What it is for.** Sharing tells nobody. Notify client sends one e-mail to everyone of the brand with access to the portal, saying there is new work to look at: "There is new work for Oatvane to look at on Catalyst". It names nothing of the wave, so it can go to anyone at the brand. The box asks first.

**How to get there.** Share with client (04-01) → at the bottom, "Tell the client" → Notify client.

**In this picture.** Three people have access (Vera Client, Theo Client and Una Client; Ivo Client's access is removed), so the box says "people: 3". It is shown and not sent: Send is never pressed in this guide.

**The usual order.** Share everything that is ready first, then notify once; the client then finds it all at the same time.

![Notify the client](03-agency-notify-client.png)

## The numbers

1. **Cancel**: Closes the box. Nothing is sent. Next: The sheet, as before.
2. **Send**: Sends the e-mail to the three people, at once. It can be sent once every ten minutes for this wave, and twelve times a day for the brand. Next: The button in the sheet reads "Sent", with "The email was sent. People told: 3."

## Not shown in this picture

- Sent a moment ago: "The client was told a moment ago. Try again in about ten minutes."
- Nobody with access: "Nobody has access yet. Add people on the brand page." (01-01), and Notify client is shut.
- Nothing shared yet: "Share something first.", and Notify client is shut.
- It failed: "Could not send. Try again."

Read from: apps/main/src/modules/strategy/components/ClientSharePanel.vue, core/i18n/locales/en/app.json (app.clientShare.notify), apps/api/app/Modules/Portal/Services/ClientNotifyService.php, apps/api/lang/en/portal.php (the e-mail's subject), ClientSharePanel.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
