# AI limits

Reader: the platform admin · computer width (1600)

**Who uses it.** The platform admin only.

**What it is for.** How much AI drafts may cost: for the whole platform per month, for each agency per month, and for one draft. Until each is set, no draft can be asked for anywhere.

**How to get there.** Admin app → AI limits in the side menu.

**In this picture.** Pat set the three limits: $250.00 for the platform, $50.00 per agency, $0.50 per draft. Catalyst has used a few cents on its drafts and follows the default.

**The usual order.** Set the three limits once; change them with a reason when needed.

![AI limits](12-admin-ai-limits.png)

## The numbers

1. **Change**: Changes the platform's monthly limit, with a reason that is kept. Next: A box asks for the amount and the reason (10-13).
2. **Change**: Changes the default per agency. Next: The same box.
3. **Change**: Changes the most one draft may cost. Next: The same box.
4. **Set an amount for one agency**: Gives one agency an amount of its own, instead of the default. Next: The same box, with a field to find the agency.
5. **Set**: Sets this agency's own amount. Next: The box opens with the agency named (10-13).

## Not shown in this picture

- Nothing set: "No AI run is possible until a limit is set."
- An agency with its own amount: Change and Remove on its row.

Read from: apps/admin/src/modules/ai-limits/pages/AiLimitsPage.vue, apps/admin/src/core/i18n/locales/en/ai.json, apps/api/app/Modules/Ai/Http/Controllers/AdminAiLimitController.php, apps/api/app/Modules/Ai/Services/AiLimits.php. The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
