<?php

namespace ClearanceRest\Tests;

use ClearanceRest\Exceptions\InsufficientBalanceException;
use ClearanceRest\Exceptions\NetworkException;
use ClearanceRest\Tests\Support\Sandbox;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\TestCase;

/**
 * Inspector paketi kurulu olmadan: `inspector` seçeneği yapısal bir nesne kabul eder
 * (`onRequest`, `onResponse`, `onBody`, `onError`, `onSettled`).
 */
final class InspectorTest extends TestCase
{
	public function testWorksWithoutInspector(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'balance' => 1 ]) ]);

		$this->assertSame(1, $sandbox->client->account->balance()['balance']);
	}

	public function testReportsRequestLifecycleWithServiceAndOpLabels(): void
	{
		$inspector = new RecordingInspector();
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'balance' => 1 ]) ], [ 'inspector' => $inspector, 'labels' => [ 'env' => 'test' ] ]);

		$sandbox->client->account->balance();

		$this->assertSame([ 'onRequest', 'onResponse', 'onBody', 'onSettled' ], array_column($inspector->events, 0));

		[ , $request ] = $inspector->events[0];
		$this->assertSame('GET', $request['method']);
		$this->assertSame('https://api.clearance.rest/account/balance', $request['url']);
		$this->assertSame(1, $request['attempt']);
		$this->assertSame('account', $request['labels']['service']);
		$this->assertSame('account.balance', $request['labels']['op']);
		$this->assertSame('test', $request['labels']['env']);
		$this->assertArrayNotHasKey('provider', $request['labels']);
		$this->assertSame('sdk-php', $request['headers']['X-Client']);
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $request['request_id']);

		[ , $response ] = $inspector->events[1];
		$this->assertSame(200, $response['status']);
		$this->assertSame($request['request_id'], $response['request_id']);

		[ , $body ] = $inspector->events[2];
		$this->assertTrue($body['parse_ok']);
		$this->assertSame('{"success":true,"balance":1}', $body['raw_body']);

		[ , $settled ] = $inspector->events[3];
		$this->assertSame('ok', $settled['outcome']);
	}

	public function testOpLabelNamesTheMethod(): void
	{
		$inspector = new RecordingInspector();
		$sandbox = new Sandbox([ Sandbox::json(), Sandbox::json(), Sandbox::json() ], [ 'inspector' => $inspector ]);

		$sandbox->client->numbers->waitForSms('+14155550100');
		$sandbox->client->emails->wait();
		$sandbox->client->webhooks->createEndpoint('https://x.test', [ '*' ]);

		$ops = array_values(array_map(static fn (array $e) => $e[1]['labels']['op'], array_filter($inspector->events, static fn (array $e) => $e[0] === 'onRequest')));
		$this->assertSame([ 'numbers.wait_for_sms', 'emails.wait', 'webhooks.create_endpoint' ], $ops);
	}

	public function testApiErrorsAreReportedAsDomainErrors(): void
	{
		$inspector = new RecordingInspector();
		$sandbox = new Sandbox([ Sandbox::error(402, 'insufficient_balance') ], [ 'inspector' => $inspector ]);

		try {
			$sandbox->client->numbers->rent(type: 'temporary', country: 'US', service: 'tg');
			$this->fail('InsufficientBalanceException expected.');
		} catch (InsufficientBalanceException) {
			$this->addToAssertionCount(1);
		}

		$events = array_column($inspector->events, 1, 0);
		$this->assertSame('domain', $events['onError']['phase']);
		$this->assertSame('error', $events['onSettled']['outcome']);
		$this->assertInstanceOf(InsufficientBalanceException::class, $events['onSettled']['error']);
	}

	public function testNetworkErrorsAreReportedAsNetworkErrors(): void
	{
		$inspector = new RecordingInspector();
		$sandbox = new Sandbox([ new ConnectException('cURL error 6: Could not resolve host', new Request('GET', 'https://x.test')) ], [ 'inspector' => $inspector ]);

		try {
			$sandbox->client->account->balance();
			$this->fail('NetworkException expected.');
		} catch (NetworkException) {
			$this->addToAssertionCount(1);
		}

		$events = array_column($inspector->events, 1, 0);
		$this->assertSame('network', $events['onError']['phase']);
		$this->assertSame('error', $events['onSettled']['outcome']);
	}

	public function testFailingInspectorDoesNotBreakRequests(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'balance' => 2 ]) ], [ 'inspector' => new ThrowingInspector() ]);

		$previous = ini_set('error_log', '/dev/null');
		try {
			$this->assertSame(2, $sandbox->client->account->balance()['balance']);
		} finally {
			ini_set('error_log', $previous === false ? '' : $previous);
		}
	}
}

final class RecordingInspector
{
	/** @var array<int, array{0: string, 1: array<string, mixed>}> */
	public array $events = [];

	public function onRequest(array $p): void { $this->events[] = [ 'onRequest', $p ]; }
	public function onResponse(array $p): void { $this->events[] = [ 'onResponse', $p ]; }
	public function onBody(array $p): void { $this->events[] = [ 'onBody', $p ]; }
	public function onError(array $p): void { $this->events[] = [ 'onError', $p ]; }
	public function onSettled(array $p): void { $this->events[] = [ 'onSettled', $p ]; }
}

final class ThrowingInspector
{
	public function onRequest(array $p): void { throw new \RuntimeException('boom'); }
	public function onResponse(array $p): void { throw new \RuntimeException('boom'); }
	public function onBody(array $p): void { throw new \RuntimeException('boom'); }
	public function onError(array $p): void { throw new \RuntimeException('boom'); }
	public function onSettled(array $p): void { throw new \RuntimeException('boom'); }
}
