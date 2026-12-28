---
name: extensible-abilities-implement
description: "Use when a WooCommerce extension should add its own data, filters or rules to the abilities that WooCommerce already registers, when code uses ExtensibleAbilities, or when an extension's field is missing, ignored or refused in a WooCommerce ability. To decide what the whole extension needs first, use abilities-plan. For an action or an object that only the extension has, use abilities-api-implement."
compatibility: "WordPress 7.0+, WooCommerce 11.6+, PHP 7.4+"
---

# Extensible abilities

AI agents read and change a store through WooCommerce's abilities, such as `woocommerce/product-update`. With `ExtensibleAbilities`, an extension adds its own fields, filters and rules to them. An agent then sees the extension's data next to WooCommerce's.

## When to use

- An approved plan has fields, filters, validators or callbacks to build.
- The user named the data or the rule to add. It belongs to an object that WooCommerce already has abilities for: the constants of `ExtensibleAbilitiesResource`, in `src/Enums/` of the installed WooCommerce, are the list.

## When not to use

- Nobody has decided yet what the extension needs. Use [`abilities-plan`](https://github.com/woocommerce/agent-skills/tree/trunk/skills/abilities-plan) first.
- A normal WooCommerce hook is enough, such as for a new order status or product type. WooCommerce's abilities read those already.
- An action with an effect outside the store, an object that only the extension has, or something that has to work on WooCommerce versions below 11.6. Use [`abilities-api-implement`](https://github.com/woocommerce/agent-skills/tree/trunk/skills/abilities-api-implement).

## Inputs required

Find these yourself:

- The extension's code, and how its tests run.
- The oldest WooCommerce version that the extension supports: `WC requires at least` in the header of its main file.
- The API reference: the docblocks of `ExtensibleAbilities`, in `src/Abilities/` of the installed WooCommerce, of the three `*Context` classes next to it, and of `ExtensibleAbilitiesResource`. Read them in full before you write code. They say what each callback receives, and what the ID, the type and the query clauses of each resource are.
- A local site with the extension and WooCommerce 11.6 or newer. [references/testing.md](references/testing.md) has the setup.

When the extension supports versions below 11.6, ask the user: keep that support, or raise the minimum to 11.6? Skip this when the plan answers it.

## WooCommerce version support

**The extension keeps support for versions below 11.6:** check the version first in the callback. Stores on older versions keep the extension, without these fields. Step 4 says how to fill that gap.

```php
add_action( 'woocommerce_extensible_abilities_init', array( 'My_Extension_Abilities', 'register' ) );

class My_Extension_Abilities {
	public static function register(): void {
		// Any 11.6 version. Without "-dev", the check refuses the betas and release candidates of 11.6.
		if ( version_compare( WC_VERSION, '11.6.0-dev', '<' ) ) {
			return;
		}
		// Register the fields, filters, validators and callbacks here.
	}
}
```

Name WooCommerce's abilities classes only inside methods that run after the check. In a class constant or a property default, they are a fatal error on an older version. A `use` line is safe.

**The extension requires 11.6 or newer:** leave the check out. Update `WC requires at least`, the readme and the extension's own version check. The header alone does not stop the extension from loading on an older version, so the extension's check has to.

## Procedure

### 1. Study each item

Find in the extension's code:

- Where the value is stored: meta, an own table, term meta, an option.
- The code that saves it in wp-admin. It has the rules, the sanitizing, the default, and what "empty" means. That code does not run for an ability, so the integration needs all of it.
- Every other place that changes it, and what else happens there: caches, lookup rows, syncs with a service, emails.

When the item does not come from a plan, also check that WooCommerce does not have a field for it already, and ask the user if an agent may change it when merchants preview or approve the change today.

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
| Keep a second copy of a WooCommerce value in step, when the call sends no field of yours | WooCommerce's hook that runs before the object is saved |
| Let agents search by a value | `register_query_filter()` |
| Load own-table or term data for a whole list | `register_prime()` |

### 3. Write the integration

Use [assets/example/my-gift-options.php](assets/example/my-gift-options.php) as a reference. It is a working plugin that uses every row of the table except the last one.

- Hook `woocommerce_extensible_abilities_init`, with the pattern from "WooCommerce version support".
- Put it in one class that follows the extension's own structure and naming. Hook it where the extension loads on every request, not only in wp-admin.
- Reuse the extension's getters, setters, sanitizers and rules. When a rule exists only inside the wp-admin save, move it to a method that both call. When a setter also saves, split it: one method sets the value, and the old one calls it and saves. When a getter loads the object by its ID, split it too: it returns the old data during a write, and runs a query for each object of a list.
- Choose one `namespace` for all registrations, such as the extension's slug. The namespace and the field names are lowercase slugs, so `ageGroup` becomes `age_group`.

For each writable field, decide:

- **How is it cleared?** When the value can be removed, accept `null` with an `anyOf`, and make `null` do what an empty form field does. Check it for each kind of value: a cast can turn `null` into `0` or `no`.
- **Which objects have it?** A field applies to every object of its resource, such as every product. When only some have the value, such as only variable products, list them in `object_types`. WooCommerce then leaves the field out of the others, and refuses a write to them.
- **What happens when it is not sent?** Nothing changes. Never write a default for a field that the call did not send.
- **What does a sent list do?** Follow what the extension does today, and say in the description whether the list replaces the stored one or adds to it. When it adds, an agent also needs a way to remove one entry, such as a second field with the IDs to delete. When reading hides part of an entry, such as an email address, make sure that an agent can send the entry back without losing the hidden part.
- **What does wp-admin do with a value that does not fit?** It often corrects the value and shows a notice. An agent does not see that notice, so it would report a value that was never stored. Refuse the value instead, and name one that would be accepted.

For each callback that runs on a write, remember:

- **One call can save several objects.** `product-update` can save a product and its variations. A field's own callbacks run for each object, but `register_after_save()` and `register_after_complete()` run once per call. In those two, loop over `$context->saved()`, and read what was sent for each object with `$context->sent( $object )`.
- **A call can be refused after your callback ran.** Another extension's validator can still refuse it, and WooCommerce then saves nothing. A value that you kept in a static property, to write later, would stay there and could end up in the next call. Write it in `stage_callback` or `after_save_callback`, which receive it.
- **A deleted object leaves rows behind.** WooCommerce removes the object and its meta, but does not know the extension's tables. Remove those rows in `register_after_save()`, for each object in `$context->deleted()`. An object in `$context->trashed()` can be restored, and then the merchant expects its data to be there, so keep its rows.
- **A validator runs on every write, not only when your field is sent.** Say that the extension adds the rule "a virtual product has no gift message", and the store already has a product that breaks it. If the validator always refuses that product, an agent cannot even change its price. Refuse only when the call changes something that the rule is about.

For each filter, decide:

- **Which question does it answer?** Add a filter for a question that a merchant asks, such as "which products have no gift message?". One filter with an `enum` is better than one filter per field.
- **What does "no value" look like in storage?** An edited object often has an empty string, and one that was never edited has no meta. A list can also be stored as an empty array. Match each form that the extension's code can store:

  ```php
  'meta_query' => array(
  	array(
  		'relation' => 'OR',
  		array( 'key' => '_my_gift_message', 'compare' => 'NOT EXISTS' ),
  		array( 'key' => '_my_gift_message', 'value' => '' ),
  	),
  ),
  ```

- **Is there a default?** When no meta means "yes", a filter for "yes" also matches the objects without meta.
- **Can WooCommerce query it?** For an own table, run the query in the callback, and return the IDs in `include_ids`, or in `exclude_ids` for the opposite. An empty `include_ids` matches nothing, so return a `WP_Error` when the query fails.
- **Is the value inherited?** Say in the description whether the filter looks only at the object's own value, or also at one that comes from a category or a setting.

Write the descriptions and errors for an agent that knows nothing about the extension:

- A description says what the value means, its unit, and what a missing value means.
- An error names the field, what is wrong, and what to send instead.
- Prefer a schema that is the same on every store. A client can keep the schema that it loaded, so an `enum` with values that a merchant defines can be out of date. Accept a text there, check it in `validate_callback`, and name the accepted values in the error.
- In `input_schema`, a list has `maxItems` and a text has `maxLength`. Use the limit of the service or the column that receives the value.
- `output_schema` accepts every value that can be stored. One old value outside it fails the whole list, so leave out `enum` and limits there, and return `null` for a value that cannot be read.

### 4. Give each version one way to do the job

Below 11.6, only an ability of the extension can read or write this data. From 11.6 on, the new fields do it, and with both an agent has two ways to do one job.

- **WooCommerce 11.6 or newer:** do not register the old ability. First compare what both return, and search the extension for code that calls the old one by name or by class. When it also does something that the new fields do not, keep it, and remove only the part that they replace.
- **Older versions:** register it as before, because the new fields do not exist there. When the extension has no such ability, add the temporary ones that the plan names, with [`abilities-api-implement`](https://github.com/woocommerce/agent-skills/tree/trunk/skills/abilities-api-implement). Use the same names, units and values as the new fields. Put the version check where the extension registers its abilities:

```php
if ( version_compare( WC_VERSION, '11.6.0-dev', '<' ) ) {
	// Register the abilities that the new fields replace here.
}
```

- **When `WC requires at least` becomes 11.6:** delete these abilities and both version checks. Say so in a comment next to the check, so that the next developer finds it.

### 5. Test it

Follow [references/testing.md](references/testing.md):

1. PHPUnit tests in the extension's own suite. When it has none, ask the user if you should add one.
2. Calls over MCP to a local site, as an agent makes them. This is the only step that shows whether a real client accepts the schemas.

## Verification

Report each line with the evidence, or say that it was not checked.

- [ ] Every item of the task or the plan is done, or has a reason why not.
- [ ] Each request that the plan names as a final test works over MCP, asked in a merchant's words.
- [ ] Each written value was read back from the extension's own storage, not only from the response.
- [ ] A refused value changes nothing, also not the WooCommerce fields of the same call.
- [ ] `null` clears, and a call without the field changes nothing.
- [ ] When one call saves several objects, each keeps its own value.
- [ ] A list makes one query for own-table and term data, whatever its length. Compare the number of queries for 2 and for 10 objects.
- [ ] An after-complete callback runs once for a kept change, and not for a refused one.
- [ ] wp-admin saves the same values as before.
- [ ] On a WooCommerce version below 11.6, the extension does what the developer decided. The abilities that fill the gap are there, and they are gone on 11.6.
- [ ] Orders: the tests pass with High-Performance Order Storage on and off. `references/testing.md` says how to switch it.
- [ ] Payments: a refused refund never reaches the gateway.

## Failure modes

| Symptom | Cause |
|---|---|
| No field appears | WooCommerce is older than 11.6, or the class loads only in wp-admin |
| One field is missing | `wc_doing_it_wrong()` refused it. Read `debug.log`: it says which argument |
| The value is missing in the response only | `get_callback` relies on `$entry`, which is `null` after a write |
| Unrelated updates are refused | A validator refuses data that was already stored. Check only when the call changes what the rule depends on |
| A whole list fails | A `get_callback` threw, or one stored value does not match `output_schema` |
| A fatal error on an older version | A WooCommerce abilities class is named in a constant or a property default |
| A validator sees an old price or total | The save calculates it. Move the rule to `register_after_save()` |
| An email or a charge went out for a refused change | It runs on a save or status hook, before the change is final. What only an ability starts belongs in `register_after_complete()` |
| A client lists no tools at all | One schema is not valid JSON Schema. Check it with a strict client |
| An order hook reads the old lines | `woocommerce_update_order` runs before the lines are saved. Use the order that the hook passes |

## Escalation

- The API cannot express something: leave that item out, and report the exact call, what happens and what you need. Do not work around it in the extension. Continue with the items that do not depend on it.
- The extension's rules are unclear: ask. When nobody can answer, follow the edit screen, and list the decision in the report.
- Never use anything in `Automattic\WooCommerce\Internal`. It can change in any release.
