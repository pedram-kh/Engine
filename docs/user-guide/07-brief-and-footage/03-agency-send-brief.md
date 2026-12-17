# Sending the brief to a creator

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency.

**What it is for.** The last look before the brief goes: who is told, which scripts go (each in the version the brand approved), the three dates for this creator and the notes. Sending makes the job hers: she is told, the dates go into her calendar and her card on the board moves to Filming.

**How to get there.** Strategy & Scripts → step "Creators" → "Send brief" on the creator's card (07-02).

**In this picture.** Opened for Mira Novak. One script goes, in the version Oatvane approved. The dates are the wave's (07-02) and the notes are the wave's. Nothing is sent: the box is left open.

**The usual order.** Check the scripts and the dates; change a date for this creator if needed; press Send brief.

![Sending the brief to a creator](03-agency-send-brief.png)

## The numbers

1. **Acknowledge by**: This creator's own date to press "I have read it". It starts as the wave's date; a change here is for her only. Next: A calendar opens under the field. A day in the past says "This date is in the past."
2. **Film by**: Her date for the filming. Next: As above.
3. **Upload by**: Her date for the footage. The three dates must be in order. Next: As above.
4. **Cancel**: Closes the box; nothing is sent. A click outside the box does not close it. Next: The creators step, as before.
5. **Send brief**: Sends the brief. Shut while a date is missing or out of order. Next: The box closes with "Brief sent to Mira Novak." Her card reads "Brief sent" and Mira is told: "Your brief is ready", in the app, by push on her phone and by e-mail if her settings allow it. The brand's answers on her and on these scripts are locked from now on ("Locked since the brief was sent.").

## Not shown in this picture

- Warnings: when the creator marked some of these days as busy, or another brand holds her until shortly before, a yellow box says so and the button reads "Send anyway".
- Blocked: when another brand holds her exclusively for these dates, a red box says "Another brand holds this creator exclusively for these dates, so the brief cannot be sent." and there is no send button.
- Other work: a blue line says "Working on another campaign, … – …" when she films for another campaign then. It only informs.
- Change dates (after the send): the same box titled "Change dates for …", with the dates only and "Save dates".
- A script with no Slovak text: "No Slovak text. The creator receives English only." beside it.
- A creator who applied and has not been told yet: one more line under the first, "… applied and has not been told yet. Sending the brief tells them they are confirmed."

Opened in the run, to check that they still open, and closed again: 1, 2, 3.

Read from: apps/main/src/modules/strategy/components/HandoffSendDialog.vue, HandoffDateField.vue, strategy/components/CreatorsStep.vue (the notices after a send), core/i18n/locales/en/app.json (app.strategy.handoff), apps/api/app/Modules/Strategy/Handoff/HandoffSendService.php (what a send does). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
