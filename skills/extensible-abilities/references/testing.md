# Test the integration

## Contents

- Set up a local site
- PHPUnit tests
- Connect your agent over MCP
- Calls to make
- Extensions that take payments

## Set up a local site

Use any local WordPress site with the extension active, such as wp-env, WordPress Studio or Local. It does not need the WooCommerce repository.

1. Install a WooCommerce version that has the API. Until 11.6 is released, use the nightly build:

   ```bash
   wp plugin install https://github.com/woocommerce/woocommerce/releases/download/nightly/woocommerce-trunk-nightly.zip --force --activate
   ```

   Check that `wp plugin get woocommerce --field=version` prints `11.6.0-dev` or newer.

2. Install the MCP Adapter:

   ```bash
   wp plugin install mcp-adapter --activate
   ```

Use a site with test data only. The calls really create, change and delete.

## PHPUnit tests

Run the ability, and read the value back from the extension's storage:

```php
public function test_refused_value_changes_nothing(): void {
	$product = WC_Helper_Product::create_simple_product();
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
	$stored = wc_get_product( $product->get_id() );
	$this->assertSame( 'Hi', $stored->get_meta( '_my_gift_message' ) );
	$this->assertNotSame( 'Changed', $stored->get_name() );
}
```

- Set the current user to one who may make the change, such as an administrator.
- At the end of the bootstrap, call `wp_get_abilities()` once. It registers the abilities before the first test. `WP_UnitTestCase` restores the action counts after each test, so without this call a later test can register everything again, and fails with "already registered".
- Create the extension's own tables in the bootstrap. Activation hooks do not run there.
- Skip these tests when the installed WooCommerce does not have the API, and check in the output that they really ran where it does.
- Call `wc_transaction_query( 'start' )` once in the bootstrap, after WooCommerce loads. Without it, an ability call commits the data of the test, which then leaks into later tests.
- When a test needs a callback that behaves differently, register it once and switch it with a static property.

Cover the lines of "Verification" in SKILL.md that the extension's code decides. Do not test WooCommerce itself.

When the extension keeps its minimum WooCommerce version, also load it on a real older release, and save a product there. A check of the version number alone does not find a class that is missing.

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

The site needs permalinks other than "Plain". Application passwords need HTTPS, or a site whose `WP_ENVIRONMENT_TYPE` is `local`.

**From the command line.** Use this when your client has no connection to the site. It makes one real MCP call and needs no setup. It fails when the tool returns an error, so it also works in scripts:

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

A PHPUnit test with a fake gateway does not show what the provider receives. Use the provider's test mode, with test keys only, and real test payments made through the checkout of the local site.

1. **A normal refund.** Call `woocommerce/order-refund-create` with `id`, `amount` and `refund_payment: true`. Check that the provider's dashboard shows one refund, and that the order has the same amount.
2. **A refund that another extension refuses.** Add this as a file in `wp-content/mu-plugins`, and send a refund for another test order:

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

   The call must fail, the order must have no new refund, and the provider's dashboard must show none. A refund at the provider means that the extension sends it from a hook that runs too early. Remove the file after the test.

3. **A refund that the provider refuses**, such as one for a payment that was already refunded in its dashboard. The call must fail with a message that an agent understands, and the order must have no new refund.
4. **Capture and release,** when the gateway supports them: do each once with the extension's own ability, and once through the order status that starts it. The payment must be captured once.

Read the responses of all these calls once more, and look for tokens, payment method IDs and the payer's contact data.
