<?php

namespace ClearanceRest\Tests;

use ClearanceRest\Exceptions\ApiException;
use ClearanceRest\Exceptions\NetworkException;
use ClearanceRest\Exceptions\RequestTimeoutException;
use ClearanceRest\Tests\Support\Sandbox;
use ClearanceRest\Transport;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class TransportTest extends TestCase
{
	public function testBuildUrlEncodesAndSkipsNulls(): void
	{
		$url = Transport::buildUrl('https://x.test/', '/a/b', [ 'number' => '+14155550100', 'skip' => null, 'flag' => true, 'off' => false, 'n' => 0 ]);

		$this->assertSame('https://x.test/a/b?number=%2B14155550100&flag=true&off=false&n=0', $url);
		$this->assertSame('https://x.test/a', Transport::buildUrl('https://x.test', 'a'));
	}

	public function testServiceTimeoutHeaderOnlyOnWaitingEndpoints(): void
	{
		$sandbox = new Sandbox([ Sandbox::json(), Sandbox::json([ 'success' => true, 'types' => [] ]), Sandbox::json() ], [ 'timeout' => 90_000 ]);

		$sandbox->client->account->balance();
		$this->assertFalse($sandbox->request()->hasHeader('X-Service-Timeout'));

		$sandbox->client->captchas->types();
		$this->assertFalse($sandbox->request()->hasHeader('X-Service-Timeout'));

		$sandbox->client->numbers->waitForSms('+14155550100');
		$this->assertSame('90000', $sandbox->request()->getHeaderLine('X-Service-Timeout'));
	}

	public function testPerCallTimeoutOverridesDefaultAndSetsClientDeadline(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ], [ 'timeout' => 90_000, 'grace_ms' => 5_000 ]);
		$sandbox->client->numbers->waitForSms('+14155550100', timeout: 30_000);

		$this->assertSame('30000', $sandbox->request()->getHeaderLine('X-Service-Timeout'));
		$this->assertEqualsWithDelta(35.0, $sandbox->options()['timeout'], 0.001);
	}

	public function testNonWaitingEndpointsUseRequestTimeoutAsDeadline(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ], [ 'request_timeout' => 8_000 ]);
		$sandbox->client->account->balance();

		$this->assertEqualsWithDelta(8.0, $sandbox->options()['timeout'], 0.001);
	}

	public function testRejectsNonPositivePerCallTimeout(): void
	{
		$sandbox = new Sandbox();

		$this->expectException(\InvalidArgumentException::class);
		$sandbox->client->numbers->waitForSms('+14155550100', timeout: 0);
	}

	public function testClientDeadlineMapsToRequestTimeoutException(): void
	{
		$sandbox = new Sandbox([ new ConnectException('cURL error 28: Operation timed out after 1000 milliseconds', new Request('GET', 'https://x.test')) ]);

		$this->expectException(RequestTimeoutException::class);
		$sandbox->client->account->balance();
	}

	public function testConnectionFailureMapsToNetworkException(): void
	{
		$sandbox = new Sandbox([ new ConnectException('cURL error 6: Could not resolve host', new Request('GET', 'https://x.test')) ]);

		try {
			$sandbox->client->account->balance();
			$this->fail('NetworkException expected.');
		} catch (NetworkException $e) {
			$this->assertNotInstanceOf(RequestTimeoutException::class, $e);
			$this->assertInstanceOf(ConnectException::class, $e->getPrevious());
		}
	}

	public function testNonJsonSuccessBodyIsAnApiException(): void
	{
		$sandbox = new Sandbox([ new Response(200, [], '<html>proxy</html>') ]);

		try {
			$sandbox->client->account->balance();
			$this->fail('ApiException expected.');
		} catch (ApiException $e) {
			$this->assertSame(200, $e->getStatus());
			$this->assertNull($e->getErrorCode());
		}
	}

	public function testNonJsonErrorBodyKeepsStatusAndText(): void
	{
		$sandbox = new Sandbox([ new Response(502, [], '<html>Bad Gateway</html>') ]);

		try {
			$sandbox->client->account->balance();
			$this->fail('ServerException expected.');
		} catch (\ClearanceRest\Exceptions\ServerException $e) {
			$this->assertSame(502, $e->getStatus());
			$this->assertStringContainsString('Bad Gateway', $e->getMessage());
			$this->assertSame('<html>Bad Gateway</html>', $e->getBody());
		}
	}
}
