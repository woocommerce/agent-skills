---
name: extensible-abilities
description: "Use when a WooCommerce extension's data or rules should work with AI agents through WooCommerce's own abilities (products, orders, order lines, refunds, coupons, customers, categories, reviews, attributes, shipping), when code uses ExtensibleAbilities, register_field, register_validator, register_after_save, register_after_complete, register_query_filter or register_prime, or when an extension field is missing, ignored or refused in woocommerce/product-update, order-update or another woocommerce/* ability."
compatibility: "WordPress 7.0+, WooCommerce 11.6+, PHP 7.4+"
---

# Extensible abilities

AI agents read and change a store through WooCommerce's abilities, such as `woocommerce/product-update`. With `ExtensibleAbilities`, an extension adds its own fields, filters and rules to them. An agent then sees the extension's data next to WooCommerce's, and cannot break the extension's rules.

## When to use

- The data belongs to an object that WooCommerce has an ability for: this skill. A subscription is an order, and a bundle is a product.
- The extension has objects of its own, or an action with outside effects, such as a charge, a label or a renewal: register an ability with `wp_register_ability()`. See the `abilities-api-implement` skill.

## Inputs required

- What the extension should offer. When there is no issue or spec, make the inventory of step 1 and confirm it with the user.
- The extension's code, and how its tests run.
- How the extension supports WooCommerce versions below 11.6. This is the developer's decision, so ask when the task does not say it:
  - **Require 11.6:** raise the minimum version. The integration needs no check of its own.
  - **Keep the minimum:** register the integration only on 11.6 or newer. Stores on older versions keep the extension, without this feature.
- A local site with the extension and a WooCommerce version that has the API. [references/testing.md](references/testing.md) has the setup.
- The API reference: the docblocks of `ExtensibleAbilities`, in `src/Abilities/ExtensibleAbilities.php` of the WooCommerce plugin on that site, and of `ExtensibleAbilitiesResource`, in `src/Enums/`, and the three `*Context` classes next to the first one. Read them in full before you write code. They say what each callback receives, and what the ID, the type and the query clauses of each resource are.

## Procedure

### 1. Make an inventory of the data

For each value that a merchant sees or edits, find in the extension's code:

- Where it is stored: meta, an own table, term meta, an option.
- The code that saves it in wp-admin. It has the rules, the sanitizing, the default, and what "empty" means. That code does not run for an ability, so the integration needs all of it.
- Every other place that changes it, such as a bulk action, a REST route or a settings page, and what else happens there: caches, lookup rows, syncs with a service, emails. When two places differ, follow the edit screen, and name the difference in the report.
- Which object types it applies to, such as only variable products, or variations but not their parent.
- Whether an agent may change it. Values that the extension calculates are read-only. When the extension already makes agents or merchants preview or approve a change, a writable field would skip that step: ask the user before you make it writable.
- Whether WooCommerce already has a field for it, such as `global_unique_id` for a GTIN, or `mpn`. Make the extension's field read-only or leave it out, and say in its description which field to write.

Leave out what no agent needs. Each field and filter makes the schema longer, and an agent reads all of it.

### 2. Choose the callback for each part

| What you need | Use |
|---|---|
| Show a value | `get_callback` and `output_schema` |
| Write a property or meta of a product, order, line, coupon or customer | `stage_callback`: set it on the object, do not save |
| Write to an own table, an option, or the meta of a term or a review | `after_save_callback` |
| Check one sent value | `validate_callback` |
| Check a rule across fields, or on the whole object | `register_validator()` |
| Check a rule on a calculated value, such as an order total | `register_after_save()` |
| Write data that depends on several saved objects, or clean up after deleted ones | `register_after_save()` |
| Send an email, call a service, charge, clear a cache | `register_after_complete()` |
| Let agents search by a value | `register_query_filter()` |
| Load own-table or term data for a whole list | `register_prime()` |

### 3. Write the integration

Start from [assets/example/my-gift-options.php](assets/example/my-gift-options.php). It is a working plugin that uses every row of the table.

- Hook `woocommerce_extensible_abilities_init`, and follow the version decision:
  - **Require 11.6:** update `WC requires at least`, the readme and the extension's own version check. The header alone does not stop the extension from loading on an older version, so the extension's check has to.
  - **Keep the minimum:** return early from the callback when `version_compare( WC_VERSION, '11.6.0-dev', '<' )`, as the example does.
- Put it in one class that follows the extension's own structure and naming. Hook it where the extension loads on every request, not only in wp-admin.
- Name WooCommerce's abilities classes only inside methods that run after the version check. In a class constant or a property default, they are a fatal error on an older version.
- Reuse the extension's getters, setters, sanitizers and rules. When a rule exists only inside the wp-admin save, move it to a method that both call. When a setter also saves, split it: one method sets the value, and the old one calls it and saves.
- Choose one `namespace` for all registrations, such as the extension's slug. It cannot change later without breaking clients. It and the field names are lowercase slugs, so `ageGroup` becomes `age_group`.

Each writable field needs an answer to each of these:

- **Clear:** can the value be removed? Then accept `null` with an `anyOf`, and make `null` do what an empty form field does. Check it for each type of value: a cast can turn `null` into `0` or `no`.
- **Other types:** set `object_types` when the field does not apply to every type. Use the slugs that `get_type()` returns, such as `variable-subscription`. `variation` also matches the variations of other extensions, unless you add `'exact' => true`.
- **Not sent:** nothing changes. Never write a default for a field the call did not send.
- **Several objects:** a call can save a product and its variations. Loop over `$context->saved()`, and read what was sent with `$context->sent( $object )`.
- **Does not fit:** wp-admin often corrects a value and shows a notice, which an agent does not see. Refuse it instead, and name the value that would be accepted.
- **Refused:** nothing is kept. Do not hold pending values in a static property or a map.
- **Deleted:** remove own rows for `$context->deleted()`. Keep them for `$context->trashed()`, because it can be restored.

A validator also runs for calls that send none of the extension's fields. When stored data can already break the rule, check it only when the call changes something that the rule depends on. For a variation, read the parent from `$context->primary()`: the stored parent does not have the changes of the call.

For filters and variations, read [references/filters-and-variations.md](references/filters-and-variations.md).

Write the descriptions and errors for an agent that knows nothing about the extension:

- A description says what the value means, its unit, and what a missing value means.
- An error names the field, what is wrong, and what to send instead.
- A schema does not depend on settings or store data, because clients cache the tool list. For values that a merchant defines, use a list of `{ key, value }` entries.
- In `input_schema`, a list has `maxItems` and a text has `maxLength`. Use the limit of the service or the column that receives the value.
- `output_schema` accepts every value that can be stored. One old value outside it fails the whole list, so leave out `enum` and limits there, and return `null` for a value that cannot be read.

### 4. Remove the abilities that this replaces

When the extension has an ability that reads or writes the same data, stop registering it where WooCommerce now covers it. Keep it where the integration is not registered: with the feature off, and on versions below 11.6 when the extension still supports them. Removing it from inside the `woocommerce_extensible_abilities_init` callback covers both. Update the existing tests that call it, and run them once with the feature off.

Keep the abilities that WooCommerce does not cover.

### 5. Test it

Follow [references/testing.md](references/testing.md):

1. PHPUnit tests in the extension's own suite.
2. Calls over MCP to a local site, as an agent makes them. This is the only step that shows whether a real client accepts the schemas.

## Verification

Report each line with the evidence, or say that it was not checked.

- [ ] Every item of the inventory or the issue is registered, or has a reason why not.
- [ ] Each written value was read back from the extension's own storage, not only from the response.
- [ ] A refused value changes nothing, also not the WooCommerce fields of the same call.
- [ ] `null` clears, and a call without the field changes nothing.
- [ ] Variations, or order lines, each keep their own value.
- [ ] A list makes one query for own-table and term data, whatever its length. Compare the number of queries for 2 and for 10 products.
- [ ] An after-complete callback runs once for a kept change, and not for a refused one.
- [ ] wp-admin saves the same values as before.
- [ ] With the feature off, nothing is registered and nothing fails. On a WooCommerce version below 11.6, the extension does what the developer decided.
- [ ] Orders: the tests pass with High-Performance Order Storage on and off.

## Failure modes

| Symptom | Cause |
|---|---|
| No field appears | The feature is off, WooCommerce is older than 11.6, or the class loads only in wp-admin |
| One field is missing | `wc_doing_it_wrong()` refused it. Read `debug.log`: it says which argument |
| The value is missing in the response only | `get_callback` relies on `$entry`, which is `null` after a write |
| Unrelated updates are refused | A validator refuses data that was already stored. Check only when the call changes what the rule depends on |
| A whole list fails | A `get_callback` threw, or one stored value does not match `output_schema` |
| A fatal error on an older version | A WooCommerce abilities class is named in a constant or a property default |
| A validator sees an old price or total | The save calculates it. Move the rule to `register_after_save()` |
| An email went out for a refused change | It is sent from a save or status hook. Move it to `register_after_complete()` |
| A client lists no tools at all | One schema is not valid JSON Schema. Check it with a strict client |
| An order hook reads the old lines | `woocommerce_update_order` runs before the lines are saved. Use the order that the hook passes |

## Escalation

- The API cannot express something: stop, and report the exact call, what happens and what you need. Do not work around it in the extension.
- The extension's rules are unclear: ask. When nobody can answer, follow the edit screen, and list the decision in the report.
- Never use anything in `Automattic\WooCommerce\Internal`. It can change in any release.
