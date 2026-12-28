# Sweep an extension

A sweep lists everything a merchant does with the extension, and decides for each item how an agent will do it. It ends with a list that the user approves. Code comes after that.

## 1. Search every surface

Work through the whole table. For each row, note what you found, or that the extension has none. A row without a note is not done.

| Surface | Where to look |
|---|---|
| Settings | Settings pages and sections, gateway, shipping method and email settings, `register_setting()`, `update_option()` |
| Edit screens | Meta boxes, product data tabs, variation fields, order and order line fields, coupon, customer, term and review fields, and the code that saves each one |
| Lists | Columns, filters, search, row actions, bulk actions, quick edit |
| Actions | Buttons, action menus, and status changes that start something |
| The extension's own screens | Each admin page, its tabs, wizards, reports, imports and exports |
| Requests | AJAX, `admin_post` and REST routes, WP-CLI commands |
| Storage | Own tables, meta keys, options, post types, taxonomies, product types, order types, order item types |
| Background work | Scheduled actions, cron events, webhooks received from a service, syncs |
| Emails and documents | Each email and document, when it is sent, and how a merchant sends it again |
| Rules | Checks on the cart, at checkout, in the Store API, and in the wp-admin saves |
| Existing abilities | `wp_register_ability()` and `woocommerce_ability_definition_classes`: what each one does, and whether it is on by default |
| Documentation | The readme and the user guide, also when the readme only links to it. They name the jobs that merchants do, which the code does not |

Search the code by hook and function name, not only by reading the files that look relevant. Include features that a setting or a license turns on. Include the JavaScript too: a rule or a warning can exist only there, such as a disabled button, a hidden input or a confirmation dialog.

When you cannot open something, such as the user guide, say so in the list, because a job may be missing.

## 2. Decide each item

Write each item as a job of the merchant, such as "capture an authorized payment", not as a function. Values that a merchant sees or changes together, such as a length and its unit, are one item. Give each item exactly one decision, the lightest one that does the job:

| Decision | When |
|---|---|
| Hook | A normal WooCommerce hook is enough, because the ability already reads what it adds: a value in a list, such as an order status, or an email that can be sent again. Name the hook |
| Field | A value of the extension on an object that WooCommerce has abilities for. Say read-only or writable |
| Filter | A question that a merchant asks about a list, such as "which orders are not captured?" |
| Setting | A store-wide option that WooCommerce's settings abilities can reach. An option on another screen, such as a screen built with React or the page of a payment gateway, is a new ability |
| Validator | A rule that a WooCommerce ability could break: one about the whole object, or about several values that have to fit together, such as a start and an end date. A rule about one value belongs in the row of its field |
| Callback | Something that must happen when WooCommerce changes the object, such as a sync, or a second copy of a price. When it belongs to one field, such as a cache clear, name it in the row of that field |
| New ability | An action with an outside effect, or data that WooCommerce's abilities cannot reach. The `abilities-api-implement` skill builds it |
| Existing ability | The extension's ability does the job today. Say if it stays, changes, or is replaced by a field, a filter or an ability of WooCommerce |
| Already covered | A WooCommerce ability does the whole job today, also when a hook of the extension does a part of it on every request. Name it, and call it once to check. Without a site, read its code and write "not called" |
| Ask | You doubt that an agent needs it at all, or that an agent should do it. Say what you recommend. The user decides if it is left out |

An item with an open question keeps its decision, with the question in the last column. Buying a label is a new ability, also while you wait to hear if agents may spend money.

Compare with the abilities on the site, not from memory: `mcp-adapter-discover-abilities` or `wp_get_abilities()` lists them. Then search the installed WooCommerce for `apply_filters( 'woocommerce_ability_`. This finds the filters that open other parts of its abilities to extensions, and their docblocks say what each one is for.

**For each field,** find in the code:

- Where it is stored: meta, an own table, term meta, an option.
- The code that saves it in wp-admin. It has the rules, the sanitizing, the default, and what "empty" means. That code does not run for an ability, so the integration needs all of it.
- Every other place that changes it, and what else happens there: caches, lookup rows, syncs with a service, emails. When two places differ, name the difference in the list. Follow the edit screen, unless it does less than another place or more than the merchant wants, such as leaving old data behind. Then ask.
- Which objects have it, such as only variable products.
- Whether an agent may change it. A value that the extension calculates is read-only. When merchants or agents preview or approve the change today, a writable field skips that step, so ask.
- Whether WooCommerce already has a field for it. Then make the extension's field read-only or leave it out, and say in its description which field to write.
- The questions that a merchant asks about a whole list. For each field, also a read-only one, name its filter. When you doubt that a merchant would ask, use "Ask". That wp-admin has no such filter is not a reason to skip it. Go through every part of the value: when a rule has a type, a method and a destination, a filter by type does not answer "which products can't ship to Alaska?".

**For each value that the extension shows on an object,** check that a field returns it, or that the list says why not. This includes values that it calculates, and values that it keeps on a related object.

**For each rule,** find where it runs. A rule that runs only in JavaScript, in wp-admin or at checkout does not run when an agent makes the same change, so it needs a validator, a field's `validate_callback`, or a reason why not. Refuse only what a merchant cannot do in wp-admin either. A value that wp-admin changes, drops or saves with an error notice counts as one that it does not accept. When wp-admin only asks for a confirmation, put the warning in a description, so the agent can ask.

**For each setting,** follow WooCommerce's documentation on [opting a setting into abilities](https://github.com/woocommerce/woocommerce/blob/trunk/docs/extensions/settings-and-config/extend-wc-settings-page.md#opt-a-setting-into-abilities). It also says which settings to keep read-only or out. The settings page has to be registered on every request, not only in wp-admin. What the extension does when its settings form is saved, such as cleaning the value or clearing a cache, has to run on every request too. The same goes for WooCommerce's own settings that the extension reacts to.

**For each new ability,** find the code that does the job today, such as the handler of the wp-admin button, and the capability that it checks. Put both in the list. After the approval, these rows are the input for the audit that `abilities-api-implement` starts from. An action does not need a REST route: that skill says how to write the audit without one.

**For all of them:**

- A hook of the extension that charges, sends an email or calls a service when WooCommerce saves an object also runs for an agent's change. When another extension then refuses the change, WooCommerce undoes the save, but not the charge or the email. Name each of these hooks in the list.
- The same kind of data can be on a product and also store-wide. Use a field for the product's own, and an ability of the extension for the store-wide part. Give both the same names and shape, and say in each description where the other one is.
- Extensions that do the same job, such as two payment gateways, should use the same field names, units and values. Look at what the others use before you name a field.
- Mark data that an agent must never see: API keys, payment tokens, payment method and customer IDs of the provider, full gift card or license codes, private messages, and personal data that WooCommerce does not show. Check what existing abilities return too.
- Each field, filter and ability makes the list longer that an agent reads before it starts. When you doubt that one is worth it, use "Ask". Join new abilities that read the same screen, and settings that are changed together. `abilities-api-implement` has a budget for the size.

## 3. Write the list and stop

Give the user the list, sorted by decision:

| Job | Decision | WooCommerce object or ability name | Read or write | Where it is in the code | Reason or question |
|---|---|---|---|---|---|

Under it, add:

- The rules of each writable field: what wp-admin does with a wrong value, and what the field will do.
- Two or three requests in a merchant's words that fail today and must work at the end, such as "Which orders have an open dispute?". They become the final test.
- The surfaces where you found nothing.
- The questions that only the user can answer, also the one about the WooCommerce version from SKILL.md. Always ask about each action that moves money or cannot be undone, and about each "Ask" row.
- Anything that the API cannot express, with the exact call that you would need.

Then end your turn, and wait for the user to approve or change the list. Write code only for the approved items.

The list does not have to be perfect the first time. When you find a missing item while you build, add it and ask.

When the list is long, start it with the few items that merchants need most, and propose an order: fields that only read first, then the rules and writable fields, then the new abilities. Each part can be reviewed and released alone.
