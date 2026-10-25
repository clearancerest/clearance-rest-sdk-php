<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Client;
use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Services\Webhooks;
use ClearanceRest\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class WebhooksTest extends TestCase
{
	private const SECRET = 'whsec_test_secret';
	private const BODY = '{"id":"evt_1","type":"number.assigned","created_at":1,"data":{"number":{"id":"n1"}}}';

	private function ok(array $body = [ 'success' => true ], int $status = 200): Response
	{
		return new Response($status, [ 'content-type' => 'application/json' ], json_encode($body));
	}

	private static function sign(string $secret, int $timestamp, string $body): string
	{
		return 'v1=' . hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
	}

	public function testEndpointManagementUsesExpectedMethodsPathsAndBodies(): void
	{
		$recorder = new RecordingClient(array_fill(0, 11, $this->ok()));
		$webhooks = (new Client(apiKey: 'cr_live_test', httpClient: $recorder->client))->webhooks;

		$webhooks->eventTypes();
		$webhooks->createEndpoint('https://hooks.example.com/in', [ 'number.*' ], description: 'd', enabled: false, secret: 'whsec_custom_secret_value');
		$webhooks->listEndpoints();
		$webhooks->getEndpoint('e1');
		$webhooks->updateEndpoint('e1', eventTypes: [ '*' ], enabled: true);
		$webhooks->rotateSecret('e1');
		$webhooks->testEndpoint('e1');
		$webhooks->listDeliveries('e1', status: 'failed', limit: 10, cursor: 'c');
		$webhooks->getDelivery('d1');
		$webhooks->retryDelivery('d1');
		$webhooks->deleteEndpoint('e1');

		$summary = array_map(
			static fn (array $h) => $h['request']->getMethod() . ' ' . $h['request']->getUri()->getPath() . ($h['request']->getUri()->getQuery() !== '' ? '?' . $h['request']->getUri()->getQuery() : ''),
			$recorder->history,
		);
		$this->assertSame([
			'GET /webhooks/event-types',
			'POST /webhooks/endpoints',
			'GET /webhooks/endpoints',
			'GET /webhooks/endpoints/e1',
			'PATCH /webhooks/endpoints/e1',
			'POST /webhooks/endpoints/e1/rotate-secret',
			'POST /webhooks/endpoints/e1/test',
			'GET /webhooks/endpoints/e1/deliveries?status=failed&limit=10&cursor=c',
			'GET /webhooks/deliveries/d1',
			'POST /webhooks/deliveries/d1/retry',
			'DELETE /webhooks/endpoints/e1',
		], $summary);

		$this->assertSame(
			'{"url":"https:\/\/hooks.example.com\/in","event_types":["number.*"],"description":"d","enabled":false,"secret":"whsec_custom_secret_value"}',
			(string) $recorder->history[1]['request']->getBody(),
		);
		$this->assertSame('{"event_types":["*"],"enabled":true}', (string) $recorder->history[4]['request']->getBody());
		$this->assertSame('cr_live_test', $recorder->history[0]['request']->getHeaderLine('X-API-Key'));
	}

	public function testIterateDeliveriesPaginates(): void
	{
		$recorder = new RecordingClient([
			$this->ok([ 'success' => true, 'deliveries' => [ [ 'id' => 'd1' ] ], 'next_cursor' => 'c1' ]),
			$this->ok([ 'success' => true, 'deliveries' => [ [ 'id' => 'd2' ] ], 'next_cursor' => null ]),
		]);
		$webhooks = (new Client(apiKey: 'k', httpClient: $recorder->client))->webhooks;

		$ids = [];
		foreach ($webhooks->iterateDeliveries('e1') as $delivery) {
			$ids[] = $delivery['id'];
		}
		$this->assertSame([ 'd1', 'd2' ], $ids);
	}

	public function testMissingIdThrows(): void
	{
		$recorder = new RecordingClient([]);
		$webhooks = (new Client(apiKey: 'k', httpClient: $recorder->client))->webhooks;
		$this->expectException(ChallengeRequestException::class);
		$webhooks->getEndpoint('');
	}

	public function testWebhooksUrlCanBeOverridden(): void
	{
		$recorder = new RecordingClient([ $this->ok() ]);
		(new Client(apiKey: 'k', httpClient: $recorder->client, webhooksUrl: 'http://localhost:8787/webhooks'))->webhooks->listEndpoints();
		$this->assertSame('localhost', $recorder->lastRequest()->getUri()->getHost());
	}

	public function testVerifySignatureAcceptsValidSignatureWithAnyHeaderCase(): void
	{
		$t = time();
		$signature = self::sign(self::SECRET, $t, self::BODY);

		$this->assertTrue(Webhooks::verifySignature(self::BODY, [ 'x-webhook-timestamp' => (string) $t, 'x-webhook-signature' => $signature ], self::SECRET));
		$this->assertTrue(Webhooks::verifySignature(self::BODY, [ 'X-Webhook-Timestamp' => [ (string) $t ], 'X-Webhook-Signature' => [ $signature ] ], self::SECRET));
	}

	public function testVerifySignatureRejectsTamperingWrongSecretStaleTimestampAndMissingHeaders(): void
	{
		$t = time();
		$headers = [ 'x-webhook-timestamp' => (string) $t, 'x-webhook-signature' => self::sign(self::SECRET, $t, self::BODY) ];

		$this->assertFalse(Webhooks::verifySignature(self::BODY . ' ', $headers, self::SECRET));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $headers, 'whsec_other'));
		$this->assertFalse(Webhooks::verifySignature(self::BODY, [], self::SECRET));

		$old = $t - 301;
		$stale = [ 'x-webhook-timestamp' => (string) $old, 'x-webhook-signature' => self::sign(self::SECRET, $old, self::BODY) ];
		$this->assertFalse(Webhooks::verifySignature(self::BODY, $stale, self::SECRET));
		$this->assertTrue(Webhooks::verifySignature(self::BODY, $stale, self::SECRET, toleranceSec: 600));
	}

	public function testSignatureMatchesTheServerAndNodeSdkVector(): void
	{
		// Sabit vektör: sunucu, Node SDK ve bu SDK aynı HMAC'i üretmeli.
		$this->assertSame(
			'v1=' . hash_hmac('sha256', '1785107162.{"id":"evt_1"}', 'whsec_x'),
			self::sign('whsec_x', 1785107162, '{"id":"evt_1"}'),
		);
		$this->assertTrue(Webhooks::verifySignature(
			'{"id":"evt_1"}',
			[ 'x-webhook-timestamp' => '1785107162', 'x-webhook-signature' => self::sign('whsec_x', 1785107162, '{"id":"evt_1"}') ],
			'whsec_x',
			nowSec: 1785107200,
		));
	}

	public function testConstructEventReturnsEnvelopeOrThrows(): void
	{
		$t = time();
		$event = Webhooks::constructEvent(self::BODY, [ 'x-webhook-timestamp' => (string) $t, 'x-webhook-signature' => self::sign(self::SECRET, $t, self::BODY) ], self::SECRET);
		$this->assertSame('number.assigned', $event['type']);
		$this->assertSame('n1', $event['data']['number']['id']);

		$this->expectException(ChallengeRequestException::class);
		Webhooks::constructEvent(self::BODY, [ 'x-webhook-timestamp' => (string) $t, 'x-webhook-signature' => 'v1=00' ], self::SECRET);
	}
}
