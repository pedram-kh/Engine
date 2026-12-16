# Setting an agency's AI limit

Reader: the platform admin · computer width (1600)

**Who uses it.** The platform admin only.

**What it is for.** The box to set or change a limit: the amount in US dollars and the reason, which is kept.

**How to get there.** AI limits (10-12) → Set or Change on a row.

**In this picture.** The box for Catalyst's own amount, as it opens: the amount in force ($50.00) is filled in, no reason is typed. It is cancelled.

**The usual order.** Type the amount and the reason; Save.

![Setting an agency's AI limit](13-admin-ai-limit-set.png)

## The numbers

1. **Amount in US dollars**: The amount. 0 means that no AI run is possible. Next: A wrong amount says "Enter an amount such as 250 or 0.50."
2. **Reason**: Why, at least 10 characters. It is kept in the audit log. Next: Save opens once there are 10 characters.
3. **Cancel**: Closes the box. Nothing is saved. Next: The page is as before.
4. **Save**: Saves the amount. Next: The page shows it, and the change is listed under "Last changes".

## Not shown in this picture

- Remove: the box asks "Remove the own amount of Catalyst?" with a reason only.

Read from: apps/admin/src/modules/ai-limits/pages/AiLimitsPage.vue, apps/admin/src/core/i18n/locales/en/ai.json. The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
