# The extension's own abilities

Some jobs are not a change to a WooCommerce object: capturing a payment, buying a shipping label, answering a dispute, sending an invoice again. The extension registers its own ability for those.

A change to an order, a product, a customer or a coupon stays in WooCommerce's ability, with the extension's fields, validators and callbacks. Every other extension then takes part in the change. Pausing a subscription, for example, is `woocommerce/order-update-status`.

## Register it

Own abilities use the WordPress Abilities API. They do not depend on extensible abilities, so they need no check for WooCommerce 11.6.

```php
add_action( 'wp_abilities_api_init', 'my_extension_register_abilities' );

function my_extension_register_abilities(): void {
	// WooCommerce registers this category. Without it, the registration fails.
	if ( ! wp_has_ability_category( 'woocommerce' ) ) {
		return;
	}
	wp_register_ability(
		'my-extension/payment-capture',
		array(
			'label'               => __( 'Capture payment', 'my-extension' ),
			'description'         => __( 'Capture the authorized payment of an order. The customer is charged, and it cannot be undone, only refunded. It does not complete the order.', 'my-extension' ),
			'category'            => 'woocommerce',
			'input_schema'        => array(
				'type'                 => 'object',
				'required'             => array( 'order_id', 'amount', 'currency' ),
				'additionalProperties' => false,
				'properties'           => array(
					'order_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'amount'   => array(
						'type'        => 'string',
						'description' => 'Amount that you expect to capture, such as "49.90". The call is refused when it is not the authorized amount.',
					),
					'currency' => array( 'type' => 'string', 'description' => 'Currency of the amount, such as "USD".' ),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => array(
					'order_id'      => array( 'type' => 'integer' ),
					'capture_state' => array( 'type' => 'string' ),
				),
			),
			'permission_callback' => array( 'My_Extension_Payments', 'can_capture' ),
			'execute_callback'    => array( 'My_Extension_Payments', 'capture_for_agent' ),
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true, 'type' => 'tool' ),
				'annotations'  => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ),
			),
		)
	);
}
```

Follow the way the extension registers abilities when it already has some. For a larger set, with one class per ability, the `abilities-api-implement` skill has the structure.

## Decide for each one

- **One job:** one ability does one thing that a merchant would ask for. An agent that only wants to capture should not have to complete the order.
- **Same code:** call the method that the wp-admin button calls. When the logic exists only inside the request handler, move it to a method that both use.
- **Permission:** the same capability as the wp-admin button, checked on the same object.
- **Money, or no way back:** require the amount and the currency as input, compare them with the current state, and refuse when they differ. The description says what happens, who pays, and that it cannot be undone. Set `destructive` to true.
- **Sent twice:** an agent repeats a call after a timeout. Read the current state first, and return the existing result when the work is already done. A second call never charges, buys or sends again.
- **The service fails:** return a `WP_Error` that says whether anything happened outside the store, so the agent knows if it may try again. When the result is not known, say that, and name the ability that checks it.
- **Changes to WooCommerce objects:** make them through WooCommerce's ability, such as `wp_get_ability( 'woocommerce/order-update-status' )->execute( ... )`, so the rules of other extensions run. Check what you can before the outside effect, because WooCommerce can refuse the change after it.
- **Same effect from elsewhere:** when a WooCommerce change starts the same action, such as completing an order that captures its payment, say it in the description of the field that shows the state. An agent reads that before it changes the order.
- **Output:** return what the agent needs for the next step. Leave out tokens, keys, the provider's customer and payment method IDs, and the payer's contact data.
- **Lists:** have a limit and pages, and return the IDs that the other abilities accept.

## Test it

- Call it as the lowest role that may press the button in wp-admin, and as one that may not.
- Call it twice with the same input, and check at the service that it happened once.
- Send a wrong amount, and check at the service that nothing happened.
- Make the service fail, such as with a wrong key or a blocked request, and read the error as an agent would.
- For payments, follow "Extensions that take payments" in [testing.md](testing.md).
