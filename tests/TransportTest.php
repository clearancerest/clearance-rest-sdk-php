<?php

namespace ClearanceRest\Tests;

use ClearanceRest\Exceptions\ChallengeRequestException;
use ClearanceRest\Exceptions\ChallengeTimeoutException;
use ClearanceRest\Tests\Support\RecordingClient;
use ClearanceRest\Transport;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class TransportTest extends TestCase
{
	public function testBuildUrlDropsNullParamsAndKeepsOthers(): void
	{
		$url = Transport::buildUrl('https://api.clearance.rest/numbers/', '/list', [ 'sync' => 'true', 'skip' => null ]);

		$this->assertSame('https://api.clearance.rest/numbers/list?sync=true', $url);
	}

	public function testBuildUrlEncodesPlusInPhoneNumbers(): void
	{
		$url = Transport::buildUrl('https://api.clearance.rest/numbers', '/sms/wait', [ 'number' => '+14155550100' ]);

		$this->assertSame('https://api.clearance.rest/numbers/sms/wait?number=%2B14155550100', $url);
	}

	public function testSendsServiceTimeoutAndApiKeyHeaders(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => true ])) ]);
		$transport = new Transport($recorder->client, 'cr_live_test');

		$transport->send('https://api.clearance.rest/numbers/list', [ 'timeout' => 5000, 'service' => 'numbers' ]);

		$request = $recorder->lastRequest();
		$this->assertSame('5000', $request->getHeaderLine('X-Service-Timeout'));
		$this->assertSame('cr_live_test', $request->getHeaderLine('X-API-Key'));
	}

	public function testApiKeyOmittedWhenNull(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => true ])) ]);
		$transport = new Transport($recorder->client, null);

		$transport->send('https://api.clearance.rest/numbers/list');

		$this->assertFalse($recorder->lastRequest()->hasHeader('X-API-Key'));
	}

	public function testDefaultTimeoutAppliedWhenNoneGiven(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => true ])) ]);
		$transport = new Transport($recorder->client, null, defaultTimeoutMs: 42_000);

		$transport->send('https://api.clearance.rest/numbers/list');

		$this->assertSame('42000', $recorder->lastRequest()->getHeaderLine('X-Service-Timeout'));
	}

	public function testPostSendsJsonBody(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => true ])) ]);
		$transport = new Transport($recorder->client, null);

		$transport->send('https://api.clearance.rest/numbers/release', [
			'method' => 'POST',
			'body' => [ 'sid' => 'uuid-1' ],
		]);

		$request = $recorder->lastRequest();
		$this->assertSame('POST', $request->getMethod());
		$this->assertSame('application/json', $request->getHeaderLine('content-type'));
		$this->assertSame([ 'sid' => 'uuid-1' ], json_decode((string) $request->getBody(), true));
	}

	public function testServiceTimeoutBodyThrowsChallengeTimeoutException(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => false, 'error' => 'timeout' ])) ]);
		$transport = new Transport($recorder->client, null);

		$this->expectException(ChallengeTimeoutException::class);
		$transport->send('https://api.clearance.rest/numbers/sms/wait');
	}

	public function testHttpErrorStatusThrowsChallengeRequestExceptionWithStatus(): void
	{
		$recorder = new RecordingClient([ new Response(404, [], json_encode([ 'error' => 'account not found' ])) ]);
		$transport = new Transport($recorder->client, null);

		try {
			$transport->send('https://api.clearance.rest/emails/gmail/accounts/disconnect');
			$this->fail('exception bekleniyordu');
		} catch (ChallengeRequestException $e) {
			$this->assertSame(404, $e->getStatus());
			$this->assertSame('account not found', $e->getMessage());
		}
	}

	public function testOperationFailedThrowsChallengeRequestException(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => false, 'error' => 'boom' ])) ]);
		$transport = new Transport($recorder->client, null);

		try {
			$transport->send('https://api.clearance.rest/numbers/release');
			$this->fail('exception bekleniyordu');
		} catch (ChallengeRequestException $e) {
			$this->assertSame('boom', $e->getMessage());
		}
	}

	public function testConnectExceptionMapsToChallengeTimeoutException(): void
	{
		$request = new Request('GET', 'https://api.clearance.rest/numbers/list');
		$recorder = new RecordingClient([ new ConnectException('could not connect', $request) ]);
		$transport = new Transport($recorder->client, null);

		$this->expectException(ChallengeTimeoutException::class);
		$transport->send('https://api.clearance.rest/numbers/list');
	}

	public function testSuccessfulResponseReturnsDecodedBody(): void
	{
		$recorder = new RecordingClient([ new Response(200, [], json_encode([ 'success' => true, 'numbers' => [] ])) ]);
		$transport = new Transport($recorder->client, null);

		$out = $transport->send('https://api.clearance.rest/numbers/list');

		$this->assertSame([ 'success' => true, 'numbers' => [] ], $out);
	}
}
