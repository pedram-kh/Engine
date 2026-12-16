# Send the onboarding questionnaire

Reader: the agency · computer width (1600)

**Who uses it.** Admins and managers of the agency send the questionnaire and save the links. Staff see the state and Open the answers only.

**What it is for.** The brand's onboarding questionnaire: 35 questions the client answers about the brand, in the portal. Here the agency sends it, follows how far the client is, and sets what the client sees with it.

**How to get there.** Brands → the brand → the Onboarding questionnaire card in the column on the right.

**In this picture.** Sent today; 21 of 35 answered. The booking link and the two contacts are saved.

**The usual order.** Add the client people first (01-01), then Send questionnaire; save the booking link for the kick-off call. Open the answers when the client has written them.

![Send the onboarding questionnaire](03-agency-send-questionnaire.png)

Above the dashed line: the page's title row, to show where this is (the page goes on between the two; its controls are under "Also on this screen"). The picture shows only the page's column with this part, so the title row is cut at the same width: its other end is not in the picture.

## The numbers

1. **Send again**: Sends the e-mail "Please answer the questionnaire for Oatvane" to every client person of the brand. Before the first sending it reads "Send questionnaire". Next: "Sent again to 3 people." The client people find the questionnaire on their Home (01-06).
2. **Open the answers**: The answers so far, question by question. Next: The answers page opens (01-11). Who: Everyone of the agency who sees the brand.
3. **Booking link for the kick-off call**: A link to book the kick-off call (it must start with https://). The client sees it on Home ("Book a time", 01-06) and after submitting; the line under the field names only the second. Next: Save link becomes pressable.
4. **Save link**: Saves the booking link. Shut until the link is changed. Next: "Saved"; a link that does not start with https:// says "Enter a link that starts with https://".
5. **Meta partner ID**: This brand's own Meta partner ID (5 to 24 digits), shown to the client in the questionnaire's Access section. Empty uses the agency's own value from its settings; where the agency has none, as here, nothing is shown (the line under the field says which). Next: Save becomes pressable.
6. **Design contact email**: The address the client is asked to share Figma files with, in the questionnaire's Access section. Empty uses the agency's value; where it has none, as here, nothing is shown. Next: Save becomes pressable.
7. **Save**: Saves the two contacts. Shut until one is changed. Next: "Saved".

## Also on this screen

- **Back to brands (the arrow)**: Back to the list of brands.
- **Edit**: Opens the brand's edit page: its name and its details.
- **Archive**: Archives the brand, after a question ("Archive brand"): it leaves the active list but can be restored later; an archived brand can be read, not changed.
- **Brand and Ad library (the tabs)**: Brand: the brand's details and its cards (this page). Ad library: the brand's finished ads (stage 09).

## Not shown in this picture

- Not sent: the card says "Not sent yet", and the button reads Send questionnaire.
- Submitted: the card says "Submitted {date}", and "Answers changed since submitting ({date})" if the client changed answers afterwards.
- Nobody to send to: "Add a client person first."

Opened in the run, to check that they still open, and closed again: "Archive" (of these, "Archive" only to the confirm box, then cancelled).

Read from: apps/main/src/modules/brands/components/BrandQuestionnairePanel.vue, apps/main/src/core/i18n/locales/en/app.json, apps/api/app/Modules/Portal/Questionnaire/Http/Controllers/AgencyQuestionnaireController.php, Services/QuestionnaireService.php, BrandQuestionnairePanel.spec.ts (test names). The labels above were read from the page when the picture was taken; what each control does was read from the code and its tests.
