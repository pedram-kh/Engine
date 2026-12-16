// Who signs in for a picture, and at which width (the prompt: 1600 for agency, editor, admin and portal; 390 for the creator).
// The e-mail is the part before the guide's domain for the main app (the run adds it), the whole invented address for the portal.
export const ADA = { app: 'main', email: 'ada', width: 1600 }
export const MAX = { app: 'main', email: 'max', width: 1600 }
export const SAM = { app: 'main', email: 'sam', width: 1600 }
export const MIRA = { app: 'main', email: 'mira', width: 390 }
/** The wave's second creator, told she was not selected (07-10); invented, as Mira. */
export const LENA = { app: 'main', email: 'lena', width: 390 }
export const EDNA = { app: 'main', email: 'edna', width: 1600 }
/** The platform admin (the admin app: 08-20, 10-12, 10-13). */
export const PAT = { app: 'admin', email: 'pat', width: 1600 }
/** Fred Former, the staff member Pat removes (08-19, 08-20): invented. */
export const FRED = { app: 'main', email: 'fred', width: 1600 }
/** Nobody signed in, in the main app (08-02: the page of an invitation's link). */
export const GUEST = { app: 'main', email: null, width: 1600 }
export const VERA = { app: 'portal', email: 'vera@oatvane.example.test', width: 1600 }
/** Nobody signed in, on the portal (its sign-in page, an address that does not exist). */
export const NOBODY = { app: 'portal', email: null, width: 1600 }
