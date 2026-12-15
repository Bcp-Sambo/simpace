# SIMPace developer API

All functions are available once the plugin is active. They respect opt-outs and the queue, so nothing is sent
instantly: messages are released by the paced queue.

## `simpace_send( $phone, $text, $opts = array() )`

Queue one message. Returns the message id (int) or a `WP_Error`.

```php
$id = simpace_send( '0803 123 4567', 'Your order has shipped.' );
if ( is_wp_error( $id ) ) {
    error_log( $id->get_error_message() );
}
```

* `$phone` is normalised to E.164 using the default country code from Settings.
* Opted-out and invalid contacts are refused (`simpace_opted_out`, `simpace_invalid_phone`).
* `$opts['source']` is stored for the log (default `api`).
* M1 note: per-message `ttl` and `priority` are not supported yet; the global expiry from Settings applies.

## `simpace_send_to_group( $group_id, $text, $opts = array() )`

Create and start a campaign for every active member of a group. Returns the campaign id or a `WP_Error`.
`$opts['title']` sets the campaign name.

## Filters

| Filter | Purpose |
| --- | --- |
| `simpace_normalize_phone` | Change how a phone number is normalised. Receives `( $result, $input )`; `$result` is the array returned by `SIMPace_Phone::normalize()`. |
| `simpace_message_body` | Change the final text of a message (after the prefix). |
| `simpace_recipient_allowed` | Return `false` to stop a recipient from receiving a message. |
| `simpace_gateway_args` | Adjust the arguments sent to the gateway for one message. |

## Actions

| Action | When |
| --- | --- |
| `simpace_message_queued` | A message was handed to the gateway. `( $message_id )`. |
| `simpace_message_state_changed` | A message moved state. `( $message_id, $old_state, $new_state )`. |
| `simpace_campaign_finished` | A campaign has nothing left to send. `( $campaign_id )`. |

## REST API

Namespace `simpace/v1`. Every route requires a logged-in user with one of the capabilities
`simpace_send`, `simpace_manage_contacts` or `simpace_settings` and a valid REST nonce. The only public route is
`POST /webhook/{secret}`, which is protected by the secret in its address.
