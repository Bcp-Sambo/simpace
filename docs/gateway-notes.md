# SMSGate gateway notes

What the SIMPace SMSGate driver relies on. Read on 14 Dec 2026 from the official sources below.
Anything marked **UNVERIFIED** could not be confirmed from the docs; the code is written to tolerate it.

Sources

- OpenAPI (v1.79.7): https://capcom6.github.io/android-sms-gateway/swagger.json
- API overview: https://docs.sms-gate.app/integration/api/
- Webhooks: https://docs.sms-gate.app/features/webhooks/
- Status tracking: https://docs.sms-gate.app/features/status-tracking/
- Authentication: https://docs.sms-gate.app/integration/authentication/
- Repo README: https://github.com/capcom6/android-sms-gateway

## Base URLs

| Mode | Base URL |
|---|---|
| Public cloud | `https://api.sms-gate.app/3rdparty/v1` |
| Private server | `https://your-domain.com/api/3rdparty/v1` |
| Local server (phone) | `http://<device_ip>:8080` (LAN only, not reachable from a hosted WordPress) |

Same request format in all modes.

## Authentication

- HTTP Basic (called "legacy") and JWT bearer (recommended). Both accepted on every route used here.
- **Decision:** v1 uses Basic as requested. JWT (`POST /auth/token` with scopes `messages:send`, `messages:read`, `messages:cancel`, `devices:list`, `webhooks:write`, `webhooks:list`) is a later option behind the driver.

## Send: `POST /messages`

Status **202**, `Location` header set. Query params (both optional): `skipPhoneValidation`, `deviceActiveWithin` (minutes).

Request body (`smsgateway.Message`), only `phoneNumbers` is required:

```json
{
  "id": "client-supplied, max 36 chars, optional",
  "textMessage": { "text": "Hello" },
  "phoneNumbers": ["+2348031234567"],
  "ttl": 21600,
  "priority": 0,
  "withDeliveryReport": true,
  "deviceId": "21 chars, optional",
  "simNumber": 1,
  "isEncrypted": false
}
```

- `message` (string) is deprecated; use `textMessage.text` (1 to 65535 chars).
- `ttl` is **seconds**, minimum 5. `ttl` conflicts with `validUntil` (use one).
- `priority`: -128..127, default 0; values of 100 and above **bypass the phone's limits and delays**. SIMPace never sets it.
- `deviceId`: if omitted, a random registered device is used.
- `withDeliveryReport`: delivered state needs it `true`. Its default is not stated, so SIMPace sets it explicitly.
- Recipient limit per request: **UNVERIFIED** (no limit documented). SIMPace sends one recipient per request, so it does not matter.

Response `smsgateway.GetMessageResponse`:

```json
{ "id": "...", "deviceId": "...", "state": "Pending",
  "recipients": [ { "phoneNumber": "...", "state": "Pending", "error": "..." } ],
  "states": { "Pending": "2026-..." }, "createdAt": "...", "isEncrypted": false }
```

Errors use `{ "code": int, "message": string, "data": object }`:

| HTTP | Meaning for SIMPace |
|---|---|
| 400 | Bad request. Permanent for that message. |
| 401 / 403 | Bad credentials or scope. Stop the tick, show a notice. Do not retry per message. |
| 409 | A message with this `id` already exists. Treat as "already accepted": do not send again, look it up by id. |
| 500 | Transient. Message stays `pending`, retried next tick. |
| 503 | "Queue limits exceeded; ensure device is online." Back-pressure: stop releasing this tick, message stays `pending`. |

## Idempotency

Yes: the client `id` field. A repeat with the same `id` returns 409. SIMPace sends `id = "sp" + site-hash(6) + "-" + row_id + "-" + attempt` (at most 36 chars). A timeout followed by a re-send is therefore safe. A genuine retry after a failure uses a new attempt number, so a new id.

## Message ID

Opaque string, up to 36 chars (example `PyDmBQZZXYmyxMwED8Fzy`). Store as `gateway_message_id`.

## States

`GET /messages/{id}` and webhooks: `Pending`, `Cancelling`, `Cancelled`, `Processed`, `Sent`, `Delivered`, `Failed`.

Lifecycle: Pending → Processed → Sent → Delivered; Pending/Processed/Sent → Failed; Pending → Cancelling → Cancelled|Sent|Failed. The docs also list `Delivered → Failed` (multipart: one part failed).

- **Processed** means handed to Android's SMS API. If the confirmation is lost it **stays Processed forever**: the app never resends and never marks it failed. SIMPace maps a message stuck there to `unknown` after the fallback window and never auto-retries it (matches spec section 7).
- Multipart: `sms:sent` fires once (with `partsCount`), `sms:delivered` fires **once per part**, `sms:failed` fires once if any part fails.

## Cancel: `DELETE /messages/{id}`

Only works while the message is `Pending` at the gateway. Returns the message state. Used when a campaign is cancelled.

## Webhooks

Envelope (all events):

```json
{ "deviceId": "...", "event": "sms:delivered", "id": "envelope id", "webhookId": "...",
  "payload": { "messageId": "...", "sender": "+...", "recipient": "+...", "simNumber": 1, "deliveredAt": "..." } }
```

Events used by SIMPace: `sms:sent` (`sentAt`, `partsCount`), `sms:delivered` (`deliveredAt`), `sms:failed` (`failedAt`, `reason`), `sms:cancelled` (`cancelledAt`), `sms:received` (`message`, `sender`, `recipient`, `receivedAt`; used by the Inbox since 0.5.0; on this event `sender` is the other person, not the phone). Others (`system:ping`, `app:started` with `simCards[]`, MMS and batch events) are accepted and ignored.

- `sender` on outbound events is the **device's own number** (can be null). SIMPace uses it to fill "Sending from the phone at ...".
- Timestamps are local time with offset, for example `2026-02-18T02:05:00.000+07:00`.
- Failure `reason` is free text (docs show `"Network error"`, `"Invalid number"`). **The exact string `RESULT_RIL_GENERIC_ERROR` is not documented anywhere I could find: UNVERIFIED.** It is the user's observed value; SIMPace treats any reason text as opaque and classifies by configurable patterns.
- Retries by the app: 10 s, 20 s, 40 s ... doubling, 14 times by default. Respond 2xx within 30 s. The envelope is reused verbatim across retries, so `deviceId + envelope id` is a safe dedupe key.
- HTTPS is required for webhook URLs (only `http://127.0.0.1` is exempt).

### Signature

HMAC-SHA256, hex, over `raw_body . X-Timestamp`, headers `X-Signature` and `X-Timestamp`. Recommended replay window ±5 minutes. The signing key is set in the phone app (Settings, Webhooks).

- **UNVERIFIED:** whether webhooks relayed in **Cloud** mode are signed. The OpenAPI settings schema says the signing key "must not be used with Cloud Server".
- **Decision:** the secret path segment is always required (constant-time compare). If the admin enters an optional signing key and the headers are present, SIMPace also verifies the HMAC and rejects a bad one. If no key is configured, the signature is not required.

### Registration: `POST /webhooks`

Body `{ "id"?: string(<=36), "url": string, "event": string, "deviceId"?: string }`, 201 on success, **one event per registration**, a repeat with the same `id` replaces it. `GET /webhooks` lists, `DELETE /webhooks/{id}` removes. Cloud/private mode may take a short while to sync to the phone. (The prose docs spell the device field `device_id`; the OpenAPI schema says `deviceId`. SIMPace omits it by default.)

SIMPace registers `sms:sent`, `sms:delivered`, `sms:failed`, `sms:cancelled` and `sms:received` with ids `simpace-<event>`.

## Device and connection test: `GET /devices`

Authenticated. Returns devices with `id`, `name`, `lastSeen`, `simCards[]`, `publicKey`, `keyVersion`. SIMPace's **Test connection** calls this: 200 means the credentials work, `lastSeen` feeds "phone last seen". `GET /health` is a readiness probe and does not prove credentials.

## Phone settings visible through the API

`GET /settings` returns `messages.send_interval_min/max`, `limit_period`, `limit_value`, `work_hours_*`. **UNVERIFIED** whether cloud mode exposes them. M1 does not depend on it: delay and limit are manual settings in SIMPace.

## Still unverified

| Item | Handling |
|---|---|
| Max recipients per request | Not needed (one per request) |
| What the gateway does with a message past `ttl` while the phone is offline | SIMPace also expires by itself: `queued` older than the TTL becomes `expired`. Needs a real-phone test |
| Cloud-mode webhook signing | Secret path always required; HMAC optional |
| `withDeliveryReport` default | Set explicitly |
| Exact `RESULT_RIL_*` reason strings | Opaque text, configurable classifier |
| Whether `Delivered` can later become `Failed` for multipart | State machine keeps `delivered` and records the event |

## Phone watch and MMS replies (0.9.0)

- **Phone watch** uses `GET /devices` (`lastSeen`) every 5 minutes plus the time of the last webhook. UNVERIFIED: how often the cloud updates `lastSeen` for an idle phone. The docs say the app pulls every 15 minutes by default and that Settings > Ping (a `system:ping` webhook) can make it faster, which is why the default "offline after" limit is 30 minutes.
- **`mms:downloaded`** (docs.sms-gate.app, webhooks page) carries `body` (aggregated text, nullable), `subject`, `attachments[]` (base64 data), `sender`, `recipient`, `receivedAt`. SIMPace stores only the text (or a placeholder when there is none) and never the attachments. Its `messageId` is a device-local counter, so SIMPace de-duplicates on `deviceId` + envelope `id`, as the docs recommend. `mms:received` carries no text and is not used. Registration of this event is optional: if the gateway app does not know it, Register with gateway still succeeds and reports a warning.
- **RCS:** the app reads the phone's SMS and MMS stores. A chat sent over RCS between two RCS-enabled phones is not an SMS and may not reach the app at all. UNVERIFIED on a real phone: whether an RCS chat that Android labels MMS produces `mms:downloaded`. Safest setup: turn RCS chats off in the SIM phone's Messages app.
