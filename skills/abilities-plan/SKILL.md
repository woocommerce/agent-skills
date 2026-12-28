---
name: abilities-plan
description: "Use when someone wants to make a WooCommerce extension ready for AI agents, or asks what an agent should be able to do with it, and there is no approved plan yet. Lists everything a merchant does with the extension, decides for each item how an agent will do it, and stops for approval. Writes no code."
compatibility: "WordPress 7.0+, WooCommerce 11.6+, PHP 7.4+"
---

# Plan the abilities of an extension

AI agents read and change a store through abilities. This skill lists everything a merchant does with the extension, and decides for each item how an agent will do it. It ends with a plan that the user approves. Code comes after that, with the skill that the plan names.

## When to use

- The whole extension should work with AI agents.
- The user wants to know what is missing, or how large the work is.

When the user already named the fields, rules or actions to build, go to the skill that builds them.

## Inputs required

- The extension's code.
- The code of WooCommerce 11.6 or newer, or a local site that runs it.
- The oldest WooCommerce version that the extension supports: `WC requires at least` in the header of its main file. When it is below 11.6, ask with the other questions of the plan: keep that support, or raise the minimum to 11.6? With that support, the plan also fills the gap on older stores with temporary abilities.

## Use the lightest option

Go down this list for each item, and stop at the first one that does the job:

1. **Nothing.** WooCommerce's abilities do it already.
2. **A normal hook.** WooCommerce's abilities already read what many hooks add, such as a product type, a coupon type, an order status, a payment gateway or a shipping method. Some filters are made for the abilities, such as the one that lets `woocommerce/order-send-email` send an extension's email again. When a hook is enough, do not add a field for the same thing.
3. **An extension point,** with WooCommerce's `ExtensibleAbilities` API. The extension has its own data on an object that WooCommerce has abilities for, or a rule that a hook cannot apply to an agent's change. A subscription is an order, and a bundle is a product. The constants of `ExtensibleAbilitiesResource`, in `src/Enums/` of WooCommerce, are the list of objects. The [`extensible-abilities-implement`](https://github.com/woocommerce/agent-skills/tree/trunk/skills/extensible-abilities-implement) skill builds it.
4. **An ability of the extension.** An action with an effect outside the store, or data that WooCommerce's abilities cannot reach. The [`abilities-api-implement`](https://github.com/woocommerce/agent-skills/tree/trunk/skills/abilities-api-implement) skill builds it.

## Procedure

### 1. Search every surface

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

When you cannot open something, such as the user guide, say so in the plan, because a job may be missing.

### 2. Decide each item

Write each item as a job of the merchant, such as "capture an authorized payment", not as a function. Values that a merchant sees or changes together, such as a length and its unit, are one item. Give each item exactly one decision:

| Decision | When |
|---|---|
| Hook | A normal hook is enough. Name it |
| Field | A value of the extension on an object that WooCommerce has abilities for. Say read-only or writable |
| Filter | A question that a merchant asks about a list, such as "which orders are not captured?" |
| Setting | A store-wide option that WooCommerce's settings abilities can reach. An option on another screen, such as a screen built with React or the page of a payment gateway, is a new ability |
| Validator | A rule that a WooCommerce ability could break: one about the whole object, or about several values that have to fit together, such as a start and an end date. A rule about one value belongs in the row of its field |
| Callback | Something that must happen when WooCommerce changes the object, such as a sync, or a second copy of a price. When it belongs to one field, such as a cache clear, name it in the row of that field |
| New ability | An action with an outside effect, or data that WooCommerce's abilities cannot reach |
| Existing ability | The extension's ability does the job today. Say if it stays, changes, or is replaced by a field, a filter or an ability of WooCommerce |
| Already covered | A WooCommerce ability does the whole job today, also when a hook of the extension does a part of it on every request. Name it, and call it once to check. Without a site, read its code and write "not called" |
| Ask | You doubt that an agent needs it at all, or that an agent should do it. Say what you recommend. The user decides if it is left out |

An item with an open question keeps its decision, with the question in the last column. Buying a label is a new ability, also while you wait to hear if agents may spend money.

Compare with the abilities on the site, not from memory: `mcp-adapter-discover-abilities` or `wp_get_abilities()` lists them. Then search the installed WooCommerce for `apply_filters( 'woocommerce_ability_`. This finds the filters that open other parts of its abilities to extensions, and their docblocks say what each one is for.

**For each field,** find:

- The code that stores and saves it, and every other place that changes it. When two places differ, name the difference in the plan. Follow the edit screen, unless it does less than another place or more than the merchant wants, such as leaving old data behind. Then ask.
- Which objects have it, such as only variable products.
- Whether an agent may change it. A value that the extension calculates is read-only. When merchants or agents preview or approve the change today, a writable field skips that step, so ask.
- Whether WooCommerce already has a field for it. Then make the extension's field read-only or leave it out, and say in its description which field to write.
- The questions that a merchant asks about a whole list. For each field, also a read-only one, name its filter. When you doubt that a merchant would ask, use "Ask". That wp-admin has no such filter is not a reason to skip it. Go through every part of the value: when a rule has a type, a method and a destination, a filter by type does not answer "which products can't ship to Alaska?".

**For each value that the extension shows on an object,** check that a field returns it, or that the plan says why not. This includes values that it calculates, and values that it keeps on a related object.

**For each rule,** find where it runs. A rule that runs only in JavaScript, in wp-admin or at checkout does not run when an agent makes the same change, so it needs a validator, a field's `validate_callback`, or a reason why not. Refuse only what a merchant cannot do in wp-admin either. A value that wp-admin changes, drops or saves with an error notice counts as one that it does not accept. When wp-admin only asks for a confirmation, put the warning in a description, so the agent can ask.

**For each setting,** follow WooCommerce's documentation on [opting a setting into abilities](https://github.com/woocommerce/woocommerce/blob/trunk/docs/extensions/settings-and-config/extend-wc-settings-page.md#opt-a-setting-into-abilities). It also says which settings to keep read-only or out. The settings page has to be registered on every request, not only in wp-admin. What the extension does when its settings form is saved, such as cleaning the value or clearing a cache, has to run on every request too. The same goes for WooCommerce's own settings that the extension reacts to.

**For each new ability,** find the code that does the job today, such as the handler of the wp-admin button, and the capability that it checks. Put both in the plan. After the approval, these rows are the input for the audit that `abilities-api-implement` starts from. An action does not need a REST route: that skill says how to write the audit without one.

**When the extension keeps support for versions below 11.6,** agents on those stores do not see its fields and filters. List the temporary abilities that fill the gap until the minimum is 11.6:

- Start from the requests that merchants make most. Join the fields and filters that one request needs into one ability, instead of one ability for each field.
- When the extension already has an ability for the job, keep that one on older versions. Do not add another.
- They need WooCommerce 10.9 or newer. On older versions, nothing is registered.

**For all of them:**

- A hook of the extension that charges, sends an email or calls a service when WooCommerce saves an object also runs for an agent's change. When another extension then refuses the change, WooCommerce undoes the save, but not the charge or the email. Name each of these hooks in the plan.
- The same kind of data can be on a product and also store-wide. Use a field for the product's own, and an ability of the extension for the store-wide part. Give both the same names and shape, and say in each description where the other one is.
- Extensions that do the same job, such as two payment gateways, should use the same field names, units and values. Look at what the others use before you name a field.
- Mark data that an agent must never see: API keys, payment tokens, payment method and customer IDs of the provider, full gift card or license codes, private messages, and personal data that WooCommerce does not show. Check what existing abilities return too.
- Each field, filter and ability makes the list longer that an agent reads before it starts. When you doubt that one is worth it, use "Ask". Join new abilities that read the same screen, and settings that are changed together. `abilities-api-implement` has a budget for the size.

### 3. Write the plan and stop

Give the user the plan as a list, sorted by decision:

| Job | Decision | WooCommerce object or ability name | Read or write | Where it is in the code | Reason or question |
|---|---|---|---|---|---|

Under it, add:

- The rules of each writable field: what wp-admin does with a wrong value, and what the field will do.
- Two or three requests in a merchant's words that fail today and must work at the end, such as "Which orders have an open dispute?". They become the final test.
- The temporary abilities for versions below 11.6, each with the fields and filters that replace it. When a field or a filter has none, say that older stores go without it.
- The surfaces where you found nothing.
- The questions that only the user can answer, also the one about the WooCommerce version. Always ask about each action that moves money or cannot be undone, and about each "Ask" row.
- Anything that the API cannot express, with the exact call that you would need.

Then end your turn, and wait for the user to approve or change the plan. After that, build only the approved items:

- Fields, filters, validators and callbacks: `extensible-abilities-implement`.
- New abilities, and the temporary ones for versions below 11.6: `abilities-api-implement`.
- Hooks and settings: add them in the extension's own code. They need no other skill.
- Existing abilities that a field or a filter replaces: stop registering them on WooCommerce 11.6 and newer, in the same change that adds that field or filter.

The plan does not have to be perfect the first time. When a missing item turns up while you build, add it and ask.

When the list is long, start it with the few items that merchants need most, and propose an order: fields that only read first, then the rules and writable fields, then the new abilities. Each part can be reviewed and released alone.

## Verification

- [ ] Every row of the surface table has a note.
- [ ] Every item has one decision, and the place in the code.
- [ ] Every rule that runs only in wp-admin, at checkout or in JavaScript is in the plan.
- [ ] Every action that moves money or cannot be undone has a question.
- [ ] No code was written.

## Failure modes

| Symptom | Cause |
|---|---|
| The plan is very long | Settings that a merchant sets once, or one row for each value of a screen. Join them, or use "Ask" |
| An item is planned that WooCommerce already does | The abilities were compared from memory. Read the ones on the site |
| A merchant's daily job is missing | The search followed the files and not the surfaces. Read the user guide |

## Escalation

- No abilities on the site, or WooCommerce is older than 11.6: plan from the code, and say that nothing was called.
- The extension's rules are unclear: ask. Do not guess who may do what.
