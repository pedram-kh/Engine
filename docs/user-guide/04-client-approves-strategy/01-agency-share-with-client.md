# Sharing the strategy with the client

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency changes what is shared. A staff member sees the same sheet, with everything shut and the line "Only an admin or a manager can change what is shared. You can see what is shared and who has opened it." An editor cannot open the strategy.

**What it is for.** The client sees nothing of the strategy until it is shared here. The sheet says, part by part, what Oatvane's people can open in the portal: the USPs for the whole wave, then per market the personas, the matrix, the concepts (each concept ticked one by one), the creators and the scripts. Under each part: who has opened it.

**How to get there.** Strategy & Scripts → "Share with client" at the top right (on every step). The sheet opens at the side; Close, Escape or a click on the page closes it.

**In this picture.** Ada has shared the USPs, and Slovakia's personas, matrix and concepts, with both concepts ticked ("2 of 2 concepts shown to the client"). Creators is off, so Scripts is shut ("Scripts can be shared only while Creators is shared."). Vera Client has opened the four shared parts: each says "Opened by 1 of 3 people" with the date; Creators and Scripts, not shared, say "Not opened yet". Nobody has been notified yet. At the bottom, "Tell the client" and "People with access: 3"; Notify client (04-03) is just below the screen.

**The usual order.** Switch on each part when it is ready for the client, tick the concepts to show, then press Notify client (04-03), so the client knows there is something to look at.

![Sharing the strategy with the client](01-agency-share-with-client.png)

## The numbers

1. **Close**: Closes the sheet. Every switch is saved the moment it is pressed, so there is nothing to save. Next: The strategy page, as before.
2. **USPs**: Shares the wave's USPs (03-01) with the client, for all markets. Off again, the client no longer sees them, from their next click. Next: The switch is saved at once; the client sees the USPs in the portal (04-06). Nobody is told: use Notify client.
3. **Personas**: Shares Slovakia's personas (03-05). Each market has its own switches. Next: Saved at once; the client sees them (04-07).
4. **Messaging matrix**: Shares Slovakia's messaging matrix (03-08), without the internal notes. Next: Saved at once; the client sees it (04-08).
5. **Concepts**: Shares Slovakia's concepts: the client sees the ones ticked below, not the others. Next: Saved at once; the client sees the ticked concepts (04-09).
6. **A concept's tick**: Shows this concept to the client, as it is now: ticking it sends this copy for a decision ("Copy 1 sent on …" on the concept's card). A concept changed later is sent again with "Send new version" on its card. Next: The count above says how many of the concepts are shown ("2 of 2 concepts shown to the client").
7. **2. The machine in the corridor**: The same for the second concept. Next: As for concept 1.
8. **Creators**: Shares Slovakia's creators, each ticked one by one (stage 06). Switching it off while Scripts is on asks first, as Scripts goes off with it. Next: Saved at once (stage 06).
9. **Scripts**: Shares the scripts of the creators shown to the client (stage 06). Shut while Creators is off. Next: Saved at once (stage 06).

## Also on this screen

- **Who opened it (under each part)**: Lists who of the client has opened that part, with the first and the last time (04-02).
- **Notify client (at the bottom of the sheet, under "Tell the client")**: Sends one e-mail to everyone with access, after a box asks first (04-03). Above it: "People with access: 3".

## Not shown in this picture

- A switch that could not be saved: "That change was not saved. Try again." It goes back to where it was.
- The sheet could not load: "Could not load what is shared."
- Creators switched off while Scripts is on: the box "Switch Creators off?" ("Scripts hang under their creator, so Scripts for Slovakia switch off too.") with Cancel and Switch off (stage 06).
- A wave with more markets: a block like Slovakia for each market.

Read from: apps/main/src/modules/strategy/components/ClientSharePanel.vue, strategy/clientShareLogic.ts, strategy/api/clientShare.api.ts, strategy/pages/StrategyPage.vue, core/i18n/locales/en/app.json (app.clientShare), apps/api/app/Modules/Portal/Http/Controllers/ClientSharingController.php, Portal/Services/ClientSharingService.php, ClientSharePanel.spec.ts and StrategyPage.share.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
