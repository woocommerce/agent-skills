# Filters and variations

## Which filters to add

Add a filter for a question that a merchant would ask, such as "which products have no color for Google?". One filter with an `enum`, such as `missing_attribute`, is better than one filter per field.

## How to write a filter

- **No value:** wp-admin often stores an empty string, and a product that was never edited has no meta. Match both:

  ```php
  'meta_query' => array(
  	array(
  		'relation' => 'OR',
  		array( 'key' => '_my_color', 'compare' => 'NOT EXISTS' ),
  		array( 'key' => '_my_color', 'value' => '' ),
  	),
  ),
  ```

- **Default values:** when no meta means "yes", a filter for "yes" also matches the products without meta.
- **Own tables:** run the query in the callback, and return the IDs in `include_ids`, or in `exclude_ids` for the opposite. An empty `include_ids` matches nothing, so return a `WP_Error` when the query fails.
- **Inherited values:** say in the description whether the filter looks only at the product's own value, or also at one that comes from a category or a setting.
- **Types:** a filter also runs on products whose type does not have the field. For a filter such as "missing", limit the types with a `tax_query` on `product_type`.

## Variations

- `products-query` leaves variations out unless the call sends `type: "variation"`. Say in the filter's description when it is about variations.
- Variations have no `product_type` term, so a `tax_query` on the type drops them.
- When the data is on variations, an agent that lists the parent does not see it. For a read-only list, such as problems found, the parent can include the entries of its variations, each with its ID.
- When variations never have their own value, exclude them with `object_types`, and say in the description that they follow the parent. When only some of them follow it, refuse the write in `validate_callback` with a message that names the parent.
- A variation that is created with its parent has no parent ID yet. Read the parent from `$context->primary()`.
