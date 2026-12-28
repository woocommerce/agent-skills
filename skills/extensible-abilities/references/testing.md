# Test the integration

## Contents

- Set up a local site
- PHPUnit tests
- Connect your agent over MCP
- Calls to make
- Extensions that take payments

## Set up a local site

Use any local WordPress site with the extension active, such as wp-env, WordPress Studio or Local. Use test data only: the calls really create, change and delete.

1. Install WooCommerce 11.6 or newer. Until 11.6 is released, use the nightly build:

   ```bash
   wp plugin install https://github.com/woocommerce/woocommerce/releases/download/nightly/woocommerce-trunk-nightly.zip --force --activate
   ```

2. Check the version. On a version below `11.6.0-dev`, the integration registers nothing:

   ```bash
   wp eval 'echo WC_VERSION;'
   ```

3. Install the MCP Adapter, the plugin that lets agents call the abilities:

   ```bash
   wp plugin install mcp-adapter --activate
   ```

4. Under Settings > Permalinks, choose any structure other than "Plain".

## PHPUnit tests

A test runs the ability, and reads the value back from the extension's storage:

```php
public function test_refused_value_changes_nothing(): void {
	wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	$product = new WC_Product_Simple();
	$product->set_name( 'Original' );
	$product->update_meta_data( '_my_gift_message', 'Hi' );
	$product->save();

	$result = wp_get_ability( 'woocommerce/product-update' )->execute(
		array(
			'id'         => $product->get_id(),
			'name'       => 'Changed',
			'extensions' => array( 'my-gift-options' => array( 'gift_message' => ' ' ) ),
		)
	);

	$this->assertWPError( $result );
	$this->assertSame( 'my-gift-options:empty_gift_message', $result->get_error_code() );
	$stored = wc_get_product( $product->get_id() );
	$this->assertSame( 'Hi', $stored->get_meta( '_my_gift_message' ) );
	$this->assertSame( 'Original', $stored->get_name() );
}
```

**In each test**

- Check the code of the error, not only that there is one. Without it, the test above also passes when the user has no permission, or when the input is wrong. The code is the namespace, a colon, and the code that the callback returned.
- Cover the lines of "Verification" in SKILL.md that the extension's code decides. WooCommerce has its own tests.
- When a test needs a callback that behaves differently, register it once and switch it with a static property. Callbacks cannot be registered again in the next test.

**In the test bootstrap**

- After WooCommerce loads, call `wc_transaction_query( 'start' )` once. The test case undoes the data of each test with a transaction. An ability has a transaction of its own, and its commit would also commit the data of the test, which the next tests then find.
- Create the extension's own tables. Activation hooks do not run there.

**With both ways of storing orders**

WooCommerce stores orders in its own tables (High-Performance Order Storage) or as posts. Switch before you create test orders, because the switch is refused while orders are not in both places:

```bash
wp wc hpos enable
wp wc hpos disable
```

**On more than one version**

- When the extension supports versions below 11.6, skip these tests there. Check in the output that they run on 11.6.
- On the oldest version that it supports, activate the extension and save a product. This finds a class name that is used before the version check.

Static analysis can report the abilities classes as unknown until the WooCommerce stubs have them. Limit the exception to the file of the integration.

## Connect your agent over MCP

First create an application password for a user of the local site:

```bash
wp user application-password create admin agent-test --porcelain
```

**Claude Code plugin.** When this skill was installed as the plugin, the server is already there. Enter the site URL, the user and the password in the plugin's settings (`/plugin`), then run `/mcp` and reconnect.

**Any other client.** Add this server to the client's MCP configuration. Do not commit it, because it has a password.

```json
{
  "mcpServers": {
    "woocommerce-local": {
      "command": "npx",
      "args": [ "-y", "@automattic/mcp-wordpress-remote@latest" ],
      "env": {
        "WP_API_URL": "http://localhost:8888/wp-json/mcp/mcp-adapter-default-server",
        "WP_API_USERNAME": "admin",
        "WP_API_PASSWORD": "the application password"
      }
    }
  }
}
```

Application passwords need HTTPS, or a site whose `WP_ENVIRONMENT_TYPE` is `local`.

**From the command line.** Use this when your client has no connection to the site, or in a script. It makes one MCP call, and exits with an error when the ability returns one. Put the password in `APP_PASSWORD` first:

```bash
npx -y @modelcontextprotocol/inspector --cli \
  -e WP_API_URL=http://localhost:8888/wp-json/mcp/mcp-adapter-default-server \
  -e WP_API_USERNAME=admin -e WP_API_PASSWORD="$APP_PASSWORD" \
  npx -y @automattic/mcp-wordpress-remote@latest \
  --method tools/call --tool-name mcp-adapter-execute-ability \
  --tool-arg ability_name=woocommerce/products-query \
  --tool-arg 'parameters={"search":"hoodie"}'
```

## Calls to make

The server has three tools. Pass the ability name as `ability_name`:

1. `mcp-adapter-get-ability-info`: read the schema of each ability that has your fields. Check that the descriptions are clear to someone who does not know the extension.
2. `mcp-adapter-execute-ability`, with the input in `parameters`:
   - Write each field, and read it back with the query ability.
   - Send a value that must be refused. The message must say what to send instead.
   - Send `null` to each field that can be cleared.
   - Send one call that changes a WooCommerce field and one of yours.
   - Use each filter.

After each write, read the value from the extension's storage too, with WP-CLI or in wp-admin. A response can be right while the storage is wrong.

## Extensions that take payments

`woocommerce/order-refund-create` sends the money back through the extension's gateway. A PHPUnit test with a fake gateway does not show what the provider receives, so test it with the provider's test mode and test keys. Pay for three orders through the checkout of the local site.

1. **A normal refund.** Call the ability for the first order. `amount` is a text, and without `refund_payment` the gateway is not called:

   ```json
   { "id": 123, "amount": "4.00", "refund_payment": true }
   ```

   The provider's dashboard shows one refund, with the same amount as the order.

2. **A refund that another extension refuses.** Add this file to `wp-content/mu-plugins`, and call the ability for the second order:

   ```php
   <?php
   use Automattic\WooCommerce\Abilities\ExtensibleAbilities;
   use Automattic\WooCommerce\Enums\ExtensibleAbilitiesResource;

   add_action(
   	'woocommerce_extensible_abilities_init',
   	static function () {
   		ExtensibleAbilities::register_validator(
   			array(
   				'resource'  => ExtensibleAbilitiesResource::ORDER_REFUND,
   				'namespace' => 'refuse-refunds-test',
   				'callback'  => static fn() => new WP_Error( 'refused', 'Refused for a test.' ),
   			)
   		);
   	}
   );
   ```

   The call fails with "Refused for a test.", the order has no refund, and the provider's dashboard shows none. When the provider does show one, the extension sends the refund from a hook that runs before WooCommerce asks the gateway. Remove the file after this test.

3. **A refund that the provider refuses.** Refund the third order in the provider's dashboard, and then call the ability for it. The call fails with a message that says why, and the order has no new refund.

Read the responses once more, and look for tokens, payment method IDs and the payer's contact data.
