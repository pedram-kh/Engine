# A new wave: its markets

Reader: the agency · computer width (1600)

**Who uses it.** An admin or a manager of the agency, in the New wave window or the Edit wave window.

**What it is for.** A market is a group of countries that get the same ads, in one language: for example "Slovakia", or "UK & Ireland". Each has a short code, which starts the codes of its personas (SK1, SK2).

**How to get there.** Brand → Waves → New wave (02-02): the Markets part. The same on the wave page → Edit.

**In this picture.** Slovakia has just been picked in the first market: its name and short code filled themselves. Nothing has been sent.

**The usual order.** Add country, and pick the countries of the market; correct the name and the short code if needed; Add market for the next one.

![A new wave: its markets](03-agency-new-wave-markets.png)

## The numbers

1. **Market name**: The name of the market, up to 60 characters. With one country it is that country, until you type your own. Next: Empty, the card says "Give the market a name."; two markets cannot have the same name.
2. **Short code**: Two to six capital letters or digits. Made from the countries or the name until you type your own. The line under it says what it is for. Next: A wrong one says "Use 2 to 6 capital letters or digits."; two markets cannot have the same code.
3. **Remove market Slovakia**: Takes the market out of the window at once. On a wave that exists, it is removed when you save, with a warning if it holds notes or scripts. Next: The card of the market goes away. Nothing is saved before Create wave (or Save changes).
4. **A country**: A country of the market. Its cross takes it out of the market. Next: Its cross takes the country out at once; the name and the short code follow, unless you typed them.
5. **Add country**: Adds a country to this market. A country can be in one market of the wave only; one already in another market is shown greyed, "In {market}". Next: A list with a search box opens; it stays open while you pick several. Escape or a click outside closes it.
6. **Add market**: Adds an empty market under the last one. A wave has at most 20 markets. Next: An empty market card appears under the last one.

## Also on this screen

- **Close and Cancel**: Close the window without making a wave (02-02).
- **Wave name and Go-live date**: The name of the wave and the day its ads go live (02-02).
- **Campaign and Start from**: Whether the wave gets a campaign, and whether it starts from a previous wave's strategy (02-02).
- **Create wave**: Makes the wave (02-02).

## Not shown in this picture

- Mistakes: "Add at least one country." under a market with none, and "Fix the market details marked above." for the window.
- Edit, while Strategy & Scripts is on: changing the short code of a market that has personas offers "Also update the codes of this market's personas".
- Limits: "A market has at most 40 countries." and "A wave has at most 20 markets."

Opened in the run, to check that they still open, and closed again: 5.

Read from: apps/main/src/modules/waves/components/MarketBuilder.vue, waves/marketDrafts.ts, waves/constants.ts, waves/components/NewWaveDialog.vue, core/i18n/locales/en/app.json (app.waves.markets), MarketBuilder.spec.ts (test names). The labels above were read from the page when the picture was taken (where a control shows counts beside its name, only the name is printed); what each control does was read from the code and its tests.
