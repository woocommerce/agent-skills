# Sweep an extension

A sweep lists everything a merchant does with the extension, and decides for each item how an agent will do it. It ends with a list that the developer approves. Code comes after that.

## 1. Search every surface

Work through the whole table. For each row, note what you found, or that the extension has none. A row without a note is not done.

| Surface | Where to look |
|---|---|
| Settings | Settings pages and sections, gateway, shipping method and email settings, `register_setting()`, `update_option()` |
| Edit screens | Meta boxes, product data tabs, variation fields, order and order line fields, coupon, customer, term and review fields, and the code that saves each one |
| Lists | Columns, filters, search, row actions, bulk actions, quick edit |
| Order actions | The order actions menu, buttons in a meta box, refund buttons, status changes that start something |
| The extension's own screens | Each admin page, its tabs, wizards, reports, imports and exports |
| Requests | AJAX, `admin_post` and REST routes, WP-CLI commands |
| Storage | Own tables, meta keys, options, post types, taxonomies, product types, order types, order item types |
| Background work | Scheduled actions, cron events, webhooks received from a service, syncs |
| Emails and documents | Each email and document, when it is sent, and how a merchant sends it again |
| Rules | Checks on the cart, at checkout, in the Store API, and in the wp-admin saves |
| Existing abilities | `wp_register_ability()` and `woocommerce_ability_definition_classes`: what each one does, and whether it is on by default |
| Documentation | The readme and the user guide, also when the readme only links to it. They name the jobs that merchants do, which the code does not |

Search the code by hook and function name, not only by reading the files that look relevant. Include JavaScript that calls a route, and features that a setting or a license turns on.

## 2. Decide each item

Write each item as a job of the merchant, such as "capture an authorized payment", not as a function or a setting. Give it exactly one decision:

| Decision | When |
|---|---|
| Field | A value on an object that WooCommerce has an ability for. Say read-only or writable |
| Filter | A question that a merchant asks about a list, such as "which orders are not captured?" |
| Setting | A store-wide option on a WooCommerce settings page. The extension opts it in to `woocommerce/settings-query` and `woocommerce/settings-update` |
| Validator | A rule of the extension that a WooCommerce ability could break |
| Callback | Something that must happen when WooCommerce changes the object, such as a sync. Say after-save or after-complete. When it belongs to one field, such as a cache clear, name it in the row of that field |
| New ability | An action with an outside effect, or data that is not on a WooCommerce object. See [own-abilities.md](own-abilities.md) |
| Existing ability | The extension's ability does the job today. Say if it stays as it is, needs a change, or is replaced by a field or a filter |
| Already covered | A WooCommerce ability does the job today, without the extension's help. Name it, and call it once to check. Without a site, read its code and write "not called" |
| Left out | No agent needs it, or an agent must not do it. Give the reason |

- Compare with the abilities on the site, not from memory. List them with `mcp-adapter-discover-abilities`, or `wp_get_abilities()`.
- For each field, write down the questions that a merchant asks about a whole list, and give each one a filter. Go through every part of the value: a shipping rule has a type, a method and a destination, so "which products can't ship to Alaska?" needs a filter by destination, and a filter by type does not answer it.
- For each field that an agent could write, answer the questions of step 1 in SKILL.md first, such as whether merchants preview or approve the change today.
- The same kind of data can be on a product and also store-wide. Use a field for the product's own, and an ability of the extension for the store-wide part. Give both the same names and shape, and say in each description where the other one is.
- Settings: WooCommerce's documentation says [how to opt a setting in](https://github.com/woocommerce/woocommerce/blob/trunk/docs/extensions/settings-and-config/extend-wc-settings-page.md#opt-a-setting-into-abilities), and which settings to keep read-only or out. The settings page has to be registered on every request, not only in wp-admin. What the extension does after its settings form is saved, such as clearing a cache, has to run on `update_option_<option>` too.
- Rules matter most. A rule that runs only in wp-admin or at checkout does not run when an agent makes the same change, so each one needs a validator, a field's `validate_callback`, or a reason why not. Refuse only what a merchant cannot do in wp-admin either. A value that wp-admin changes, drops or saves with an error notice counts as one that it does not accept.
- An existing ability of the extension is not a reason to leave an item out. When a field or a filter does the same job, plan which of the two stays, so an agent finds one way to do it. When the ability does more than the field, plan to remove only the shared part.
- Extensions that do the same job, such as two payment gateways, should use the same field names, units and values. Look at what the others use before you name a field.
- Mark data that an agent must never see: API keys, payment tokens, payment method and customer IDs of the provider, full gift card or license codes, private messages, and personal data of the payer that WooCommerce does not show. Check what existing abilities return too.
- "Left out" is a normal result. A setting that a merchant sets once and never changes rarely needs a field, and each field makes the schema longer for every agent. The list has to be complete, and the integration does not have to include everything on it.

## 3. Write the list and stop

Give the developer the list, sorted by decision:

| Job | Decision | WooCommerce object or ability name | Read or write | Where it is in the code | Reason or question |
|---|---|---|---|---|---|

Under it, add:

- Two or three requests in a merchant's words that fail today and must work at the end, such as "Which orders have an open dispute?". They become the final test.
- The surfaces where you found nothing.
- The questions that only the developer can answer. Always ask about each action that moves money or cannot be undone.
- Anything that the API cannot express, with the exact call that you would need.

Then end your turn, and wait for the developer to approve or change the list. Write code only for the approved items.

When the list is long, propose an order: fields that only read first, then the rules and writable fields, then the extension's own abilities. Each part can be reviewed and released alone.
