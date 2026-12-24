# wp-forms-oss

Forms for WordPress: several steps, questions that depend on answers, calculated prices, file uploads and stored entries.
Free, without a paid tier, adverts or notices.

## What it does

- **24 kinds of fields**: text, email, phone, website, number, date, time, name, address, choices, consent, file upload, a
  table visitors add rows to, products with quantities and a total, sections, steps and text of your own.
- **Conditions**: a question, a section or a whole step can wait for an answer. So can an email.
- **Calculations** with the answers and prices, such as `{3} * 1.5`, where 3 is the number of a field.
- **Descriptions** under a question, answers filled in beforehand, and your own thanks or a page of your own afterwards,
  also depending on the answers.
- **Save and go on later**, if you allow it: visitors get an address of their own that brings their answers back for 30 days.
  Files aren't saved. The address is all it takes to read the answers.
- **Coupons** with a percentage or an amount, a last day and a number of orders. The page never contains the codes.
- **An answer of their own** instead of one of the choices.
- **Limits**: the smallest and largest number, the longest text, and when, how often and by whom a form can be sent.
- **Steps** with Back and Next. The visitor hears what is missing before the next step.
- **Payments** with Stripe, PayPal or Square, on their own pages: no card number comes near your site.
- **Emails** to you and, if you say so, to the visitor, each with its own conditions. `{3}` in the text is the
  answer to field 3, and `{3.1}` the first part of a name.
- **Entries** in a table of their own, with the files, under *Forms* in the admin.
- **Spam protection** without puzzles: a hidden field, and Cloudflare Turnstile once you enter its keys.

The server works everything out again when a form is sent. A price or a skipped question that comes from the browser is
never trusted. Forms work without JavaScript, except that visitors then see every question and no total, and that
Turnstile needs it.

## How to use it

1. Go to *Forms → Add a form*. Add as many fields as you need, save, and then fill them in.
2. Put the shortcode shown above the form on a page: `[formbuilder id=12]`.
3. Under *Forms → Settings*, choose the currency and enter the Turnstile keys.

## Coming from Gravity Forms

*Forms → Bring forms over* makes a copy of each form you choose, and then of what was sent with it, files included. Gravity
Forms doesn't have to be active, and nothing of it is changed. From another site you can bring the forms as an export file.

- The fields keep their numbers, so conditions and sums still fit.
- Whatever has no counterpart here is listed for you: signature fields, for example, or a form that takes so many a day.
- An answer to a field that doesn't exist here is kept in the entry all the same.
- A sum that can't be worked out here charges nothing: the form can't be sent until you change it.
- Pages that show a form with Gravity Forms' shortcode or block show the copy as soon as Gravity Forms is off.
- Enter the keys for payments again. Enter the codes of coupons again too. Set again how often a payment repeats. Notes about entries and unfinished forms stay behind.

**This was tested with examples written like those Gravity Forms stores, not with a live site yet.** Compare a form with
its copy before you turn Gravity Forms off.

## Payments

1. Under *Forms → Settings*, enter the keys of the company that takes your payments. Start with test keys.
   - **Stripe**: a secret key, or a restricted one that may write Checkout Sessions.
   - **PayPal**: the client ID and secret of a REST app.
   - **Square**: an access token and the ID of the location. The currency has to be the location's.
2. In the form, choose who takes the payment.

The entry is stored first, marked as not paid yet. It becomes paid once the company itself says that the whole amount
came in, and only then the emails go out. The site asks when the visitor returns, and every ten minutes for those who
don't, for two weeks. You don't have to set up a webhook, but WordPress's scheduled tasks have to run: with PayPal the
site collects the money itself after the visitor agreed.

If the company can't be reached, nothing is stored and the visitor is told so.

### Payments that repeat

With Stripe the total can be paid again every week, month or year, until it is cancelled. The page tells the visitor so
before they send the form. A coupon comes off every time, not only the first.

People cancel on a page of Stripe's, the customer portal. Turn on its login link in Stripe's dashboard, allow
cancelling there, and put the link on your site. You can also cancel for them in the dashboard. A restricted key needs
the right to write whatever a subscription consists of, not only Checkout Sessions; try it with test keys first.

Square has no button to go back without paying. An unpaid link of Square's is withdrawn after a day.

## Files visitors send

They are kept in `wp-content/uploads/formbuilder` under random names without an extension, and only administrators can
download them. A `.htaccess` file closes the folder on Apache. **nginx ignores that file**, so close it there yourself:

```nginx
location ^~ /wp-content/uploads/formbuilder/ { deny all; }
```

Or keep them outside the website:

```php
add_filter('formbuilder_files', fn() => '/srv/private/form-files');
```

The filter `formbuilder_currency` changes the currency of one form; it gets the currency and the form's id.

## What it doesn't do yet

- Take a payment again with PayPal or Square. Only Stripe does that here.
- Show the later payments of one that repeats. The entry knows about the first; the others are in Stripe's dashboard.
- Pay money back. Do that where it was paid; the entry stays marked as paid.
- Bring over forms from plugins other than Gravity Forms.

## If you delete the plugin

Your settings go, the keys included, and what visitors saved for later. Your forms, the entries and the files stay.

## Status

Not released yet. The tests run on a real WordPress; no website uses it so far. **Payments have only been tested against
stand-ins for Stripe, PayPal and Square**, never against the companies themselves. Make a payment with test keys first.

Requires WordPress 7.0 and PHP 8.3. From a copy of this repository, run `composer install --no-dev` first.

## License

AGPL-3.0-or-later.
