<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Exceptions\WebhookSignatureException;
use ClearanceRest\Services\Webhooks;
use ClearanceRest\Tests\Support\Sandbox;
use PHPUnit\Framework\TestCase;

final class WebhooksTest extends TestCase
{
	private const SECRET = 'whsec_test';
	private const BODY = '{"id":"evt_1"}';
	private const TIMESTAMP = 1_700_000_000;
	// clearance-rest-core test vektörü: HMAC-SHA256("whsec_test", "1700000000.{\"id\":\"evt_1\"}")
	private const SIGNATURE = 'v1=c89214b5b5da833daed6f0b8c5bb6bd58cea9022bd80ccc78230f3942d632925';

	public function testEventTypes(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'event_types' => [ [ 'type' => 'number.rented', 'description' => 'd', 'opt_in' => false ] ] ]) ]);

		$result = $sandbox->client->webhooks->eventTypes();

		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/event-types', $sandbox->target());
		$this->assertSame('number.rented', $result['event_types'][0]['type']);
	}

	public function testEndpointsCrud(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json(),
			Sandbox::json([ 'success' => true, 'endpoint' => [ 'id' => 'we1', 'secret' => 'whsec_x' ] ], 201),
			Sandbox::json(),
			Sandbox::json(),
			Sandbox::json(),
			Sandbox::json(),
		]);

		$sandbox->client->webhooks->listEndpoints();
		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/endpoints', $sandbox->target());

		$created = $sandbox->client->webhooks->createEndpoint('https://app.example.com/hook', [ 'number.*', 'email.received' ], description: 'main', enabled: true, secret: 'whsec_custom_secret_value');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/endpoints', $sandbox->target());
		$this->assertEquals((object) [
			'url' => 'https://app.example.com/hook',
			'event_types' => [ 'number.*', 'email.received' ],
			'description' => 'main',
			'enabled' => true,
			'secret' => 'whsec_custom_secret_value',
		], $sandbox->body());
		$this->assertSame('whsec_x', $created['endpoint']['secret']);

		$sandbox->client->webhooks->getEndpoint('we1');
		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/endpoints/we1', $sandbox->target());

		$sandbox->client->webhooks->updateEndpoint('we1', eventTypes: [ '*' ], enabled: true);
		$this->assertSame('PATCH', $sandbox->request()->getMethod());
		$this->assertSame('{"event_types":["*"],"enabled":true}', (string) $sandbox->request()->getBody());

		$sandbox->client->webhooks->updateEndpoint('we1');
		$this->assertSame('{}', (string) $sandbox->request()->getBody());

		$sandbox->client->webhooks->deleteEndpoint('we1');
		$this->assertSame('DELETE', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/endpoints/we1', $sandbox->target());
	}

	public function testRotateSecretAndTestEndpoint(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'endpoint' => [ 'secret' => 'whsec_new' ] ]), Sandbox::json([ 'success' => true, 'delivery_id' => 'd1' ], 202) ]);

		$rotated = $sandbox->client->webhooks->rotateSecret('we1');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/endpoints/we1/rotate-secret', $sandbox->target());
		$this->assertSame('whsec_new', $rotated['endpoint']['secret']);

		$test = $sandbox->client->webhooks->testEndpoint('we1');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/endpoints/we1/test', $sandbox->target());
		$this->assertSame('d1', $test['delivery_id']);
	}

	public function testDeliveries(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json(),
			Sandbox::json([ 'success' => true, 'deliveries' => [ [ 'id' => 'd1' ] ], 'next_cursor' => 'c2' ]),
			Sandbox::json([ 'success' => true, 'deliveries' => [ [ 'id' => 'd2' ] ], 'next_cursor' => null ]),
			Sandbox::json([ 'success' => true, 'delivery' => [ 'id' => 'd1', 'payload' => [ 'id' => 'evt_1' ] ] ]),
			Sandbox::json(),
		]);

		$sandbox->client->webhooks->listDeliveries('we1', status: 'failed', limit: 25, cursor: 'c0');
		$this->assertSame('/webhooks/endpoints/we1/deliveries?status=failed&limit=25&cursor=c0', $sandbox->target());

		$ids = [];
		foreach ($sandbox->client->webhooks->iterateDeliveries('we1', status: 'pending') as $delivery) {
			$ids[] = $delivery['id'];
		}
		$this->assertSame([ 'd1', 'd2' ], $ids);
		$this->assertSame('/webhooks/endpoints/we1/deliveries?status=pending&cursor=c2', $sandbox->target());

		$delivery = $sandbox->client->webhooks->getDelivery('d1');
		$this->assertSame('/webhooks/deliveries/d1', $sandbox->target());
		$this->assertSame('evt_1', $delivery['delivery']['payload']['id']);

		$sandbox->client->webhooks->retryDelivery('d1');
		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/webhooks/deliveries/d1/retry', $sandbox->target());
	}

	public function testSignatureMatchesCoreTestVector(): void
	{
		$this->assertSame(self::SIGNATURE, 'v1=' . hash_hmac('sha256', self::TIMESTAMP . '.' . self::BODY, self::SECRET));
		$this->assertTrue(Webhooks::verifySignature(self::BODY, $this->headers(), self::SECRET, nowSec: self::TIMESTAMP + 10));
	}

	public function testVerifySignatureRejectsTamperedInput(): void
	{
		$now = self::TIMESTAMP;

		$this->assertFalse(Webhooks::verifySignature(self::BODY . ' ', $this->headers(), self::SECRET, nowSec: $now));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $this->headers(), 'whsec_other', nowSec: $now));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $this->headers(signature: 'v1=short'), self::SECRET, nowSec: $now));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $this->headers(signature: str_replace('v1=', '', self::SIGNATURE)), self::SECRET, nowSec: $now));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $this->headers(timestamp: 'abc'), self::SECRET, nowSec: $now));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, [ 'X-Webhook-Signature' => self::SIGNATURE ], self::SECRET, nowSec: $now));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, [ 'X-Webhook-Timestamp' => (string) self::TIMESTAMP ], self::SECRET, nowSec: $now));
	}

	public function testVerifySignatureChecksTimestampTolerance(): void
	{
		$this->assertTrue(Webhooks::verifySignature(self::BODY, $this->headers(), self::SECRET, nowSec: self::TIMESTAMP + 300));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $this->headers(), self::SECRET, nowSec: self::TIMESTAMP + 301));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $this->headers(), self::SECRET, nowSec: self::TIMESTAMP - 301));
		$this->assertTrue(Webhooks::verifySignature(self::BODY, $this->headers(), self::SECRET, toleranceSec: 1000, nowSec: self::TIMESTAMP + 900));
	}

	public function testVerifySignatureAcceptsCaseInsensitiveAndArrayHeaders(): void
	{
		$headers = [ 'x-webhook-timestamp' => [ (string) self::TIMESTAMP ], 'X-WEBHOOK-SIGNATURE' => [ self::SIGNATURE ] ];

		$this->assertTrue(Webhooks::verifySignature(self::BODY, $headers, self::SECRET, nowSec: self::TIMESTAMP));
	}

	public function testConstructEvent(): void
	{
		$body = '{"id":"evt_1","type":"number.rented","created_at":"2026-10-25T10:00:00.000Z","data":{"id":"n1"}}';
		$timestamp = 1_700_000_100;
		$headers = [
			'X-Webhook-Timestamp' => (string) $timestamp,
			'X-Webhook-Signature' => 'v1=' . hash_hmac('sha256', "{$timestamp}.{$body}", self::SECRET),
		];

		$event = Webhooks::constructEvent($body, $headers, self::SECRET, nowSec: $timestamp);

		$this->assertSame('number.rented', $event['type']);
		$this->assertSame('n1', $event['data']['id']);
	}

	public function testConstructEventThrowsOnBadSignatureOrBody(): void
	{
		try {
			Webhooks::constructEvent(self::BODY, $this->headers(signature: 'v1=bad'), self::SECRET, nowSec: self::TIMESTAMP);
			$this->fail('WebhookSignatureException expected.');
		} catch (WebhookSignatureException $e) {
			$this->assertStringContainsString('signature', $e->getMessage());
		}

		$notJson = 'not json';
		$headers = [ 'X-Webhook-Timestamp' => (string) self::TIMESTAMP, 'X-Webhook-Signature' => 'v1=' . hash_hmac('sha256', self::TIMESTAMP . ".{$notJson}", self::SECRET) ];
		$this->expectException(WebhookSignatureException::class);
		Webhooks::constructEvent($notJson, $headers, self::SECRET, nowSec: self::TIMESTAMP);
	}

	/** @return array<string, string> */
	private function headers(string $timestamp = '1700000000', string $signature = self::SIGNATURE): array
	{
		return [ 'X-Webhook-Timestamp' => $timestamp, 'X-Webhook-Signature' => $signature ];
	}
}
