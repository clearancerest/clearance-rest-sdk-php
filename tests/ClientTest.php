<?php

namespace ClearanceRest\Tests;

use ClearanceRest\Client;
use ClearanceRest\Tests\Support\Sandbox;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
	protected function tearDown(): void
	{
		putenv('CLEARANCE_REST_API_KEY');
		putenv('CLEARANCE_REST_BASE_URL');
		unset($_ENV['CLEARANCE_REST_API_KEY'], $_SERVER['CLEARANCE_REST_API_KEY'], $_ENV['CLEARANCE_REST_BASE_URL'], $_SERVER['CLEARANCE_REST_BASE_URL']);
	}

	public function testSendsApiKeyClientNameAndDefaultBaseUrl(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->account->balance();

		$request = $sandbox->request();
		$this->assertSame('GET', $request->getMethod());
		$this->assertSame('https://api.clearance.rest/account/balance', (string) $request->getUri());
		$this->assertSame('cr_live_test', $request->getHeaderLine('X-API-Key'));
		$this->assertSame('sdk-php', $request->getHeaderLine('X-Client'));
		$this->assertSame('application/json', $request->getHeaderLine('Accept'));
	}

	public function testBaseUrlOptionIsUsedWithoutTrailingSlash(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ], [ 'base_url' => 'http://localhost:3100/' ]);
		$sandbox->client->account->balance();

		$this->assertSame('http://localhost:3100/account/balance', (string) $sandbox->request()->getUri());
	}

	public function testDefaultHeadersAreSentAndXClientCannotBeOverridden(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ], [ 'headers' => [ 'X-Trace' => 'abc', 'x-client' => 'custom' ] ]);
		$sandbox->client->account->balance();

		$this->assertSame('abc', $sandbox->request()->getHeaderLine('X-Trace'));
		$this->assertSame('sdk-php', $sandbox->request()->getHeaderLine('X-Client'));
	}

	public function testAuthorizationHeaderMakesApiKeyOptional(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ], [ 'api_key' => null, 'headers' => [ 'Authorization' => 'Bearer abc' ] ]);
		$sandbox->client->account->balance();

		$this->assertSame('Bearer abc', $sandbox->request()->getHeaderLine('Authorization'));
		$this->assertFalse($sandbox->request()->hasHeader('X-API-Key'));
	}

	public function testApiKeyIsRequiredWithoutAuthorizationHeader(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('API key is required');
		new Client();
	}

	public function testReadsApiKeyAndBaseUrlFromEnvironment(): void
	{
		putenv('CLEARANCE_REST_API_KEY=cr_live_env');
		putenv('CLEARANCE_REST_BASE_URL=https://example.test');

		$handler = new \GuzzleHttp\Handler\MockHandler([ Sandbox::json() ]);
		$history = [];
		$stack = \GuzzleHttp\HandlerStack::create($handler);
		$stack->push(\GuzzleHttp\Middleware::history($history));

		(new Client([ 'http_client' => new \GuzzleHttp\Client([ 'handler' => $stack ]) ]))->account->balance();

		$this->assertSame('https://example.test/account/balance', (string) $history[0]['request']->getUri());
		$this->assertSame('cr_live_env', $history[0]['request']->getHeaderLine('X-API-Key'));
	}

	public function testExplicitOptionsWinOverEnvironment(): void
	{
		putenv('CLEARANCE_REST_API_KEY=cr_live_env');

		$sandbox = new Sandbox([ Sandbox::json() ], [ 'api_key' => 'cr_live_explicit' ]);
		$sandbox->client->account->balance();

		$this->assertSame('cr_live_explicit', $sandbox->request()->getHeaderLine('X-API-Key'));
	}

	public function testRejectsUnknownOption(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown client option(s): apiKey');
		new Client([ 'apiKey' => 'x' ]);
	}

	/** @return array<string, array{0: string, 1: mixed}> */
	public static function invalidTimeouts(): array
	{
		return [
			'timeout zero' => [ 'timeout', 0 ],
			'timeout string' => [ 'timeout', '10' ],
			'request_timeout negative' => [ 'request_timeout', -1 ],
			'grace_ms float' => [ 'grace_ms', 1.5 ],
		];
	}

	#[DataProvider('invalidTimeouts')]
	public function testRejectsInvalidTimeoutOptions(string $option, mixed $value): void
	{
		$this->expectException(\InvalidArgumentException::class);
		new Client([ 'api_key' => 'x', $option => $value ]);
	}

	public function testRejectsInspectorWithoutHooks(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('onRequest');
		new Client([ 'api_key' => 'x', 'inspector' => new \stdClass() ]);
	}

	public function testExposesAllServices(): void
	{
		$client = (new Sandbox())->client;

		$this->assertInstanceOf(\ClearanceRest\Services\Numbers::class, $client->numbers);
		$this->assertInstanceOf(\ClearanceRest\Services\Emails::class, $client->emails);
		$this->assertInstanceOf(\ClearanceRest\Services\Captchas::class, $client->captchas);
		$this->assertInstanceOf(\ClearanceRest\Services\Webhooks::class, $client->webhooks);
		$this->assertInstanceOf(\ClearanceRest\Services\Account::class, $client->account);
	}
}
