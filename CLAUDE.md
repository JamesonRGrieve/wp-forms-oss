# wp-forms — Agent Operating Guide

AGPL-3.0-or-later WordPress plugin for forms, meant to replace Gravity Forms and the freemium form plugins. `wp-forms` is
a working name (operator question #750): no public repo before it is settled. PHP rules: SOP *Stack Standards → PHP*.

## Layout

- `src/` outside `Wp/` — logic without WordPress, all unit-tested. `src/Wp/` — asks WordPress and prints; no decisions.
- `Form::read()` turns a stored form into `Field`, `Choice`, `Conditions` and `Rule`. What it can't read it leaves out.
- `Visibility` says which fields count with these answers; a hidden page or section hides what is in it.
- `Checker` finds what is wrong with the answers, as a `Problem`; WordPress supplies the words.
- `Formula` works out calculated amounts. It never runs a form's text as code.
- `Order` works out what the answers cost. A price it can't work out is null: nothing may be charged then.
- `Entry` is what one visitor sent, with the labels of that moment. `src/Wp/Entries` keeps them in a table of their own.
- `src/Wp/Sending` takes in what was sent and shows the form (`[formbuilder id=…]`); `Markup` prints it and works without
  any script.
- `Email` is part of a form, `src/Wp/Emails` sends it after the entry is stored. Answers never go to an address a visitor
  typed unless the form says so. `src/Wp/EntriesPage` is the screen where the owner reads the entries.
- `src/Wp/EditorPage` is where the owner makes forms; `Draft` puts what it sent into the stored form and keeps whatever
  the editor didn't show. `EditorMarkup` prints it, without any script.
- `Opening` says when and for whom a form can be sent. Two people at the same moment can both take the last place.
- `Every` repeats a payment, with Stripe only: `Form::read()` drops it for the others, so that no page promises it.
- `Coupon` takes something off in `Order::total()`, which doesn't ask whether it can still be used: `Sending` does that
  first. The browser never gets the codes, so the total it shows is the one before the coupon.
- `Wp/Saved` keeps unfinished answers in a table of their own, by the hash of a key that only the visitor's address has.
  Sending the form deletes them, except when a payment follows: whoever comes back unpaid finds them again.
- `Thanks` is what a visitor sees after sending; the first whose conditions fit. `Placeholders` puts answers into emails.
  To an address a visitor typed, only what can't be a link gets through, or anybody could mail anything to anybody.
- `src/calculation` is what the browser needs of `Conditions`, `Visibility`, `Formula` and `Order`, in TypeScript;
  `src/admin/forms.ts` uses it on the page. Change both sides together: `tests/fixtures/forms.json` tests them with the
  same forms. `assets/js` is built and committed.
- `src/Wp/Uploads` takes in files, checks what is in them and keeps them under names nobody can guess, in
  `uploads/formbuilder` or where the filter `formbuilder_files` says. Only `EntriesPage` hands them out.
- `src/Wp/Turnstile` asks Cloudflare whether a visitor is a person; `src/admin/human.ts` loads its script only when
  somebody touches a form, and holds a form that is sent sooner. Test an instant submission after every change to it.
- `src/Wp/Payments` sends a visitor to a `Provider`'s own page and asks it later what came of it; an address to return to
  proves nothing. `Entries::settle()` lets one of two simultaneous checks through, so emails go out once.
- `StripeSession`, `PayPalOrder` and `SquareLink` know what each company wants to hear and what its answers mean; `Stripe`,
  `PayPal` and `Square` in `src/Wp` ask them. PayPal's money has to be collected, and Square's links never expire.
- `src/Import` turns forms and entries of Gravity Forms into ours. What has no counterpart becomes a `Loss`, never silence,
  and a sum we can't work out gets a `?` in front so that it charges nothing. `src/Wp/GravityTables` only ever reads.
  `GravityStandIn` answers its shortcode and block once it's off.
- `src/Secret` encrypts the keys in the settings. They are never printed.
- `src/admin/editor.ts` moves fields in the editor; all it changes is the number in each field's box. Everything there
  works without it too.
- `src/admin/steps.ts` shows a form with pages one step at a time. The server doesn't know about steps.
- `uninstall.php` removes the settings with the secret key; forms, entries and files stay.
- `Stored` gives every value that comes from WordPress its type, once, where it comes in.
- `tests/bootstrap.php` starts a real WordPress on a temporary SQLite database.
- `tools/ci.sh` — the gate, on a build runner lane or GitHub Actions, never on the desktop. `tools/ratchet.py` and
  `tools/test_ratchet.py` are shared, byte-identical; change them in opnsense-alloy first.

## Rules

- The namespace is `FormBuilder`, never `WpForms`: PHP ignores capitals in names, and the plugin WPForms uses `WPForms`.
- The server decides. Conditions, required fields and prices are worked out again from the stored form when a form is
  sent; nothing the browser says about them is trusted.
- Prices are whole numbers in the currency's smallest unit.
- Field types and operators are stored in forms: add to them, never rename.
- How Gravity Forms stores checkboxes, prices, consent and time isn't in its documentation. It was read from the test data
  of the open-source plugin Gravity PDF; its licence is unclear, so none of it is copied here. A real site is still to come.
- Version stays 0.0.1 until a public release.
