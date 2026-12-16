# A market's script languages

Reader: the agency · computer width (1600)

**Who uses it.** The agency's team: an admin, a manager or a staff member. Every control on this page is for all three, unless its line says otherwise. An editor cannot use the strategy.

**What it is for.** The languages the scripts of one market are written in. English is always there; a market adds up to three more. Each script then has a box for every language, side by side if wished.

**How to get there.** The script editor (05-06) → Languages, beside "Script languages: English + Slovak".

**In this picture.** Slovakia writes its scripts in English and Slovak; Mira Novak's Script 1 has nine Slovak texts ("Texts: 9"). The list is as saved: nothing is changed yet, so Save is shut.

**The usual order.** Add the language the creators speak; Save. Removing a language hides its texts; it does not delete them.

![A market's script languages](08-agency-script-languages.png)

## The numbers

1. **Remove (Slovak)**: Takes Slovak off the list (until Save). Its texts are hidden, not deleted: a line below says how many. Next: Slovak leaves the list; Save can be pressed.
2. **Add a language**: Picks one more language for this market. Next: A list of languages opens; the chosen one joins the list above.
3. **Cancel**: Closes the box; nothing changes. Next: The editor, as before.
4. **Save**: Saves the list. Shut until something changed. What the editor holds is saved first. Next: Every script of the market shows a box for each language.

## Not shown in this picture

- Full: with three languages besides English, the list says "This market has 3 languages besides English. Remove one to add another." and has no Add.
- Removing a language with texts: "These languages will be hidden (texts: n). The text is kept and comes back if you add them again."

Opened in the run, to check that they still open, and closed again: 2.

Read from: apps/main/src/modules/strategy/components/ScriptLanguagesDialog.vue, strategy/components/ScriptsStep.vue (the languages bar), strategy/scriptsLogic.ts (SCRIPT_LANGUAGE_OPTIONS), core/i18n/locales/en/app.json (app.strategy.scripts.lang). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
