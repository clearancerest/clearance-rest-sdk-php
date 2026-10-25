<?php

namespace ClearanceRest\Tests;

use ClearanceRest\Client;
use ClearanceRest\Exceptions\ChallengeException;
use ClearanceRest\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use InspectorRest\Inspector;
use InspectorRest\Labels;

final class InspectorTest extends TestCase
{
	private RecordingClient $ingest;

	private function inspector(): Inspector
	{
		$this->ingest = new RecordingClient([ new Response(200, [], '{"ok":true}') ]);

		return new Inspector([
			'server_url' => 'http://inspector.test',
			'service' => 'clearance-rest-sdk',
			'batch_size' => 1000,
			'http_client' => $this->ingest->client,
		]);
	}

	/** @return array<int, array<string, mixed>> */
	private function events(Inspector $inspector): array
	{
		$inspector->flush();
		$events = [];
		foreach ($this->ingest->history as $entry) {
			$events = array_merge($events, json_decode((string) $entry['request']->getBody(), true)['events']);
		}

		return $events;
	}

	public function testSuccessfulRequestEmitsLifecycleEventsWithLabels(): void
	{
		$inspector = $this->inspector();
		$api = new RecordingClient([ new Response(200, [ 'content-type' => 'application/json' ], json_encode([ 'success' => true, 'countries' => [] ])) ]);
		$client = new Client(apiKey: 'cr_live_test', httpClient: $api->client, inspector: $inspector, labels: [ 'env' => 'test' ]);

		Labels::with([ 'account_id' => '7' ], fn () => $client->numbers->countries(numberProvider: 'herosms'));

		$events = $this->events($inspector);
		$this->assertSame([ 'request', 'response', 'body', 'settled' ], array_column($events, 'type'));
		$this->assertCount(1, array_unique(array_column($events, 'request_id')));
		$this->assertSame('GET', $events[0]['method']);
		$this->assertStringContainsString('/numbers/', $events[0]['url']);
		$this->assertSame('cr_live_test', $events[0]['headers']['X-API-Key']);
		$this->assertSame(200, $events[1]['status']);
		$this->assertSame('ok', $events[3]['outcome']);

		foreach ($events as $event) {
			$this->assertSame('numbers', $event['labels']['service']);
			$this->assertSame('numbers.countries', $event['labels']['op']);
			$this->assertSame('herosms', $event['labels']['number_provider']);
			$this->assertSame('test', $event['labels']['env']);
			$this->assertSame('7', $event['labels']['account_id']);
		}
	}

	public function testDomainErrorIsReportedAndSettlesAsError(): void
	{
		$inspector = $this->inspector();
		$api = new RecordingClient([ new Response(200, [ 'content-type' => 'application/json' ], json_encode([ 'success' => false, 'error' => 'boom' ])) ]);
		$client = new Client(httpClient: $api->client, inspector: $inspector);

		try {
			$client->numbers->countries(numberProvider: 'herosms');
			$this->fail('exception bekleniyordu');
		} catch (ChallengeException) {
		}

		$events = $this->events($inspector);
		$this->assertSame([ 'request', 'response', 'body', 'error', 'settled' ], array_column($events, 'type'));
		$this->assertSame('domain', $events[3]['phase']);
		$this->assertSame('error', $events[4]['outcome']);
	}

	public function testNetworkErrorIsReported(): void
	{
		$inspector = $this->inspector();
		$api = new RecordingClient([ new \GuzzleHttp\Exception\ConnectException('down', new \GuzzleHttp\Psr7\Request('GET', 'http://x.test')) ]);
		$client = new Client(httpClient: $api->client, inspector: $inspector);

		try {
			$client->emails->accounts('gmail');
			$this->fail('exception bekleniyordu');
		} catch (ChallengeException) {
		}

		$events = $this->events($inspector);
		$this->assertSame([ 'request', 'error', 'settled' ], array_column($events, 'type'));
		$this->assertSame('network', $events[1]['phase']);
		$this->assertSame('emails.accounts', $events[0]['labels']['op']);
		$this->assertSame('gmail', $events[0]['labels']['email_provider']);
	}

	public function testNoEventsWithoutInspector(): void
	{
		$api = new RecordingClient([ new Response(200, [ 'content-type' => 'application/json' ], json_encode([ 'success' => true ])) ]);
		$client = new Client(httpClient: $api->client);

		$client->numbers->countries(numberProvider: 'herosms');

		$this->assertCount(1, $api->history);
	}
}
