# Foil PHP Library

![Preview](https://img.shields.io/badge/status-preview-111827)
![PHP 8.1+](https://img.shields.io/badge/php-%E2%89%A58.1-777BB4?logo=php&logoColor=white)
![License: MIT](https://img.shields.io/badge/license-MIT-0f766e.svg)

The Foil PHP library provides convenient access to the Foil API from applications written in PHP. It includes a framework-agnostic client for Sessions, visitor fingerprints, Organizations, Organization API key management, webhook endpoints, and sealed token verification.

The library also provides:

- a fast configuration path using `FOIL_SECRET_KEY`
- a bundled PSR-18 transport stack with support for custom PSR clients and factories
- structured API errors and built-in sealed token verification
- webhook endpoint management, test sends, event delivery history, and webhook signature verification

## Documentation

See the [Foil docs](https://usefoil.com/docs) and [API reference](https://usefoil.com/docs/api-reference/introduction).

## Installation

You don't need this source code unless you want to modify the package. If you just want to use the package, run:

```bash
composer require abxy/foil-server
```

## Requirements

- PHP 8.1+

## Usage

Use `FOIL_SECRET_KEY` or `secretKey`:

```php
<?php

use Foil\Server\Client;

$client = new Client(secretKey: getenv('FOIL_SECRET_KEY') ?: null);

$page = $client->sessions()->list(verdict: 'bot', limit: 25, clientUserId: 'user_123', clientApplicationId: 'app_123', clientSessionId: 'sess_123');
$session = $client->sessions()->get('sid_0123456789abcdefghjkmnpqrs');
$client->sessions()->attachClientUser('sid_0123456789abcdefghjkmnpqrs', 'user_123');
$client->sessions()->clearClientUser('sid_0123456789abcdefghjkmnpqrs');
$client->sessions()->attachClientApplication('sid_0123456789abcdefghjkmnpqrs', 'app_123');
$client->sessions()->clearClientApplication('sid_0123456789abcdefghjkmnpqrs');
$client->sessions()->attachClientSession('sid_0123456789abcdefghjkmnpqrs', 'sess_123');
$client->sessions()->clearClientSession('sid_0123456789abcdefghjkmnpqrs');

echo ($session->decision['automation']['verdict'] ?? '') . ' ' . ($session->highlights[0]['summary'] ?? '') . PHP_EOL;

// Automation and anomaly scores are null, or missing, when Foil has no score for the decision.
$automation = $session->decision['automation'] ?? null; // ['verdict' => 'bot', 'score' => 94]
$anomaly = $session->decision['anomaly'] ?? null; // ['level' => 'elevated', 'score' => 71, 'device' => [...], 'network' => [...]]
```

Every decision carries `automation` and `anomaly` scores: the session's `decision` and each of its `previous_decisions`, a listed session's `latest_decision`, the decisions in a fingerprint's `activity`, the sealed token's `decision`, and the `session.result.persisted` webhook's `decision`. Each is null or missing when Foil stored no score for that decision, so read them with `?? null`. The anomaly `reasons` lists appear only on the session's current `decision` and on `evaluate`.

### Evaluate a session

Call `evaluate` from your server after your page or app sends you the Foil session ID. The server waits up to `timeoutMs` milliseconds (default 5000, at most 15000) for the result. Set `waitFor: 'fingerprint'` to return as soon as the visitor fingerprint is known, or leave the default `verdict` to wait for the decision. You can save your client identifiers in the same call.

```php
<?php

$evaluation = $client->sessions()->evaluate(
    'sid_0123456789abcdefghjkmnpqrs',
    waitFor: 'verdict',
    timeoutMs: 5000,
    clientUserId: 'user_123',
);

if ($evaluation->status === 'pending') {
    // The wait ended before the result was ready. Call evaluate again to keep waiting.
} else {
    echo $evaluation->decision?->automation->verdict . ' ' . $evaluation->decision?->anomaly->level . PHP_EOL;
}
```

The SDK extends the HTTP timeout of this call to at least `timeoutMs` plus 10 seconds, so the request does not time out before the server finishes waiting. This works with the default Guzzle client and with a Guzzle client you pass in. If you pass another PSR-18 client, set its timeout above `timeoutMs` plus 10 seconds yourself. The SDK does not retry `evaluate`. When it throws a `FoilApiError` with status 429 or 503, wait `$error->retry_after` seconds before you call again, or a few seconds when it is null. A 429 means the client identifiers in that request were not saved.

### Sealed token verification

```php
<?php

use Foil\Server\SealedToken;

$result = SealedToken::safeVerify($sealedToken, getenv('FOIL_SECRET_KEY') ?: null);

if (!$result->ok) {
    error_log($result->error?->getMessage() ?? 'Foil verification failed.');
    return;
}

echo ($result->data?->decision['automation']['verdict'] ?? 'no automation score') . PHP_EOL;
echo ($result->data?->decision['anomaly']['level'] ?? 'no anomaly score') . PHP_EOL;
```

### Pagination

```php
<?php

foreach ($client->sessions()->iterate(search: 'signup') as $session) {
    echo $session->id . ' ' . ($session->latest_decision['automation']['verdict'] ?? '') . PHP_EOL;
}
```

### Visitor fingerprints

```php
<?php

$fingerprint = $client->fingerprints()->get('vid_0123456789abcdefghjkmnpqrs');
echo $fingerprint->id;
```

### Organizations

```php
<?php

$organization = $client->organizations()->get('org_0123456789abcdefghjkmnpqrs');
$updated = $client->organizations()->update('org_0123456789abcdefghjkmnpqrs', name: 'New Name');

echo $updated->name;
```

### Organization API keys

```php
<?php

$created = $client->organizations()->apiKeys()->create(
    'org_0123456789abcdefghjkmnpqrs',
    name: 'Production',
    type: 'secret',
    environment: 'live',
    scopes: ['sessions:list', 'sessions:read'],
    allowed_ips: ['203.0.113.0/24'],
    expires_at: '2027-06-30T00:00:00Z',
);

// Remove the limits: the key works from any address and doesn't expire.
$client->organizations()->apiKeys()->update('org_0123456789abcdefghjkmnpqrs', $created->id, allowed_ips: []);
$client->organizations()->apiKeys()->clearExpiresAt('org_0123456789abcdefghjkmnpqrs', $created->id);

$client->organizations()->apiKeys()->revoke('org_0123456789abcdefghjkmnpqrs', $created->id);
```

### Webhooks

```php
<?php

$endpoint = $client->webhooks()->createEndpoint(
    'org_0123456789abcdefghjkmnpqrs',
    'Production alerts',
    'https://example.com/foil/webhook',
    ['session.result.persisted'],
);

$events = $client->webhooks()->listEvents(
    'org_0123456789abcdefghjkmnpqrs',
    endpointId: $endpoint->id,
    type: 'session.result.persisted',
);

echo $events->items[0]->webhook_deliveries[0]->status;
```

#### Verifying webhook deliveries

Every webhook delivery is signed with your endpoint's signing secret. Verify the `X-Foil-Timestamp` and `X-Foil-Signature` headers against the raw request body before trusting the payload:

```php
<?php

use Foil\Server\Webhooks;

$rawBody = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_FOIL_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_X_FOIL_SIGNATURE'] ?? '';
$secret = getenv('FOIL_WEBHOOK_SECRET');

$valid = Webhooks::verifyWebhookSignature($secret, $timestamp, $rawBody, $signature);

// Verify and parse in one step. Throws InvalidArgumentException if the signature is invalid or expired.
$event = Webhooks::verifyAndParseWebhookEvent($secret, $timestamp, $rawBody, $signature);

if ($event['type'] === 'session.result.persisted') {
    var_dump($event['data']);
}

// Parse a payload you have already verified.
$parsed = Webhooks::parseWebhookEvent($rawBody);
```

Signatures older than five minutes are rejected by default. Pass `maxAgeSeconds:` to change the tolerance.

### Error handling

```php
<?php

use Foil\Server\Exception\FoilApiError;

try {
    $client->sessions()->list(limit: 999);
} catch (FoilApiError $error) {
    error_log($error->status . ' ' . $error->code . ' ' . $error->getMessage());
    $retryAfterSeconds = $error->retry_after; // null when the response had no Retry-After header
}
```

`retry_after` holds the response's `Retry-After` header in seconds. It is null when the response has no such header or the header is not a whole number of seconds.

## Support

If you need help integrating Foil, start with [usefoil.com/docs](https://usefoil.com/docs).

### Feedback

Use a secret key with `feedback:write` to submit and retract feedback or `feedback:read` to list and retrieve it.

```php
$item = ['target' => ['session_id' => $sessionId], 'label' => ['name' => 'reviewed'], 'external_id' => 'review-42'];
$feedback = $client->feedback()->create($item);
$page = $client->feedback()->list(sessionId: $sessionId);
$client->feedback()->retract($feedback->id);
```

Use `$client->feedback()->batches()` to create, append to, list, get, or retract a batch. Each create or append accepts up to 10,000 items and 4 MiB. Supply an external ID per item when an append may be retried.
