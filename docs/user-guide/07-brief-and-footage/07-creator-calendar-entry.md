# The job in the creator's calendar

Reader: the creator · phone width (390); the app shows the same screen

**Who uses it.** The creator. Agencies that look at her calendar see those days as campaign work, never which campaign or brand.

**What it is for.** When a brief is sent, the job is put into the creator's calendar by itself, as "Campaign work", from the send day to the upload date. It tells her and the agencies that she is busy then; it never stops anything. She cannot change or delete it; it goes if she declines the job or is told she was not selected.

**How to get there.** Bottom menu → More → Availability.

**In this picture.** Mira's brief for "Oatvane Spring" was sent today. Her calendar shows the month with the days of the job marked, "Campaign work" in the key, and the entry in the list under it, from today to the upload date.

**The usual order.** Look at the days the job takes; press the entry to open the brief. Mark your own days off with Add block.

![The job in the creator's calendar](07-creator-calendar-entry.png)

## The numbers

1. **Previous month**: The month before. Next: The calendar shows that month.
2. **Next month**: The month after: the job runs on into January. Next: The calendar shows that month.
3. **Add block**: Marks days she is away or busy herself, from today. Next: The box "Add availability block" opens at the bottom of the screen.
4. **The job ("Campaign work")**: The days of the job, the campaign and the brand. It is the system's entry: it cannot be changed or deleted here. Next: Her brief opens (07-05).

## Also on this screen

- **A day**: Pressing a day starts a new block on that day ("Add availability block"). The days of the job are shaded; today is circled.

## Not shown in this picture

- An old entry with no job behind it says, when pressed, that it is the system's and cannot be changed.
- With no block at all, the page says "No availability blocks yet" and "Add a block to mark when you're away or unavailable."

Opened in the run, to check that they still open, and closed again: 3.

Read from: apps/main/src/modules/creators/availability/pages/AvailabilityPage.vue, availability/components/AvailabilityCalendarNative.vue, AvailabilityBlockDialog.vue (its buttons), availability/useAvailabilityMonth.ts (barLabel, openEdit), packages/ui/src/components/CMonthGrid.vue, core/i18n/locales/en/availability.json, apps/api/app/Modules/Strategy/Handoff/CampaignWorkEntry.php. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
