<?php

namespace ClearanceRest\Tests\Services;

use ClearanceRest\Exceptions\InsufficientBalanceException;
use ClearanceRest\Exceptions\PriceLimitExceededException;
use ClearanceRest\Exceptions\ProviderUnavailableException;
use ClearanceRest\Exceptions\ValidationException;
use ClearanceRest\Tests\Support\Sandbox;
use PHPUnit\Framework\TestCase;

final class CaptchasTest extends TestCase
{
	public function testResolveSendsTypeAndFieldsAndServiceTimeout(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([
			'success' => true,
			'job_id' => 'j1',
			'type' => 'turnstile',
			'mode' => null,
			'status' => 'solved',
			'solution' => [ 'token' => '0.abc' ],
			'waited_ms' => 1200,
			'price' => 0.003,
			'balance' => 9.997,
		]) ]);

		$result = $sandbox->client->captchas->resolve('turnstile', [ 'website_url' => 'https://example.com', 'website_key' => '0x4AAA' ], timeout: 30_000);

		$this->assertSame('POST', $sandbox->request()->getMethod());
		$this->assertSame('/captchas/resolve', $sandbox->target());
		$this->assertSame('30000', $sandbox->request()->getHeaderLine('X-Service-Timeout'));
		$this->assertSame('{"type":"turnstile","website_url":"https:\/\/example.com","website_key":"0x4AAA"}', (string) $sandbox->request()->getBody());
		$this->assertSame('solved', $result['status']);
		$this->assertSame('0.abc', $result['solution']['token']);
	}

	public function testResolveModeBrowser(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->captchas->resolve('hcaptcha', [ 'website_url' => 'https://example.com', 'website_key' => 'k' ], mode: 'browser');

		$this->assertEquals((object) [ 'type' => 'hcaptcha', 'website_url' => 'https://example.com', 'website_key' => 'k', 'mode' => 'browser' ], $sandbox->body());
	}

	public function testTypeArgumentWinsOverTypeInFields(): void
	{
		$sandbox = new Sandbox([ Sandbox::json() ]);
		$sandbox->client->captchas->resolve('turnstile', [ 'type' => 'other' ]);

		$this->assertSame('turnstile', $sandbox->body()->type);
	}

	public function testFailedAndTimeoutStatusesAreReturnedNotThrown(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json([ 'success' => true, 'job_id' => 'j1', 'status' => 'failed', 'error' => [ 'code' => 'unsolvable', 'message' => 'Could not solve.' ], 'price' => 0 ]),
			Sandbox::json([ 'success' => true, 'job_id' => 'j2', 'status' => 'timeout', 'price' => 0 ]),
		]);

		$failed = $sandbox->client->captchas->resolve('turnstile', [ 'website_url' => 'https://example.com', 'website_key' => 'k' ]);
		$this->assertSame('failed', $failed['status']);
		$this->assertSame('unsolvable', $failed['error']['code']);

		$timeout = $sandbox->client->captchas->resolve('turnstile', [ 'website_url' => 'https://example.com', 'website_key' => 'k' ]);
		$this->assertSame('timeout', $timeout['status']);
	}

	public function testInvalidSolutionIsAFreeFailedResponse(): void
	{
		$sandbox = new Sandbox([
			Sandbox::json([ 'success' => true, 'job_id' => 'j3', 'status' => 'failed', 'error' => [ 'code' => 'invalid_solution', 'message' => 'the solver returned an incomplete solution' ], 'price' => 0 ]),
		]);

		$result = $sandbox->client->captchas->resolve('turnstile', [ 'website_url' => 'https://example.com', 'website_key' => 'k' ]);
		$this->assertSame('failed', $result['status']);
		$this->assertSame('invalid_solution', $result['error']['code']);
		$this->assertSame(0, $result['price']);
	}

	public function testProviderUnavailableAndValidationErrorsAreThrown(): void
	{
		$sandbox = new Sandbox([ Sandbox::error(503, 'provider_unavailable'), Sandbox::error(400, 'validation_error') ]);

		try {
			$sandbox->client->captchas->resolve('hcaptcha', [], mode: 'browser');
			$this->fail('ProviderUnavailableException expected.');
		} catch (ProviderUnavailableException) {
			$this->addToAssertionCount(1);
		}

		$this->expectException(ValidationException::class);
		$sandbox->client->captchas->resolve('turnstile', [ 'provider' => 'x' ]);
	}

	public function testPriceLimitExceededMinimumTimeoutAndHoldErrorsAreThrown(): void
	{
		$sandbox = new Sandbox([
			Sandbox::error(503, 'price_limit_exceeded'),
			Sandbox::error(400, 'invalid_service_timeout', 'Too short.', [ 'min_ms' => 10000 ]),
			Sandbox::error(402, 'insufficient_balance', 'Low.', [ 'balance' => 0.001, 'required' => 0.003 ]),
		]);

		try {
			$sandbox->client->captchas->resolve('funcaptcha', [ 'website_url' => 'https://example.com', 'website_key' => 'k' ]);
			$this->fail('PriceLimitExceededException expected.');
		} catch (PriceLimitExceededException $e) {
			$this->assertSame(503, $e->getStatus());
			$this->assertSame('price_limit_exceeded', $e->getErrorCode());
		}

		try {
			$sandbox->client->captchas->resolve('turnstile', [ 'website_url' => 'https://example.com', 'website_key' => 'k' ], timeout: 5000);
			$this->fail('ValidationException expected.');
		} catch (ValidationException $e) {
			$this->assertSame('invalid_service_timeout', $e->getErrorCode());
			$this->assertSame([ 'min_ms' => 10000 ], $e->getDetails());
		}

		try {
			$sandbox->client->captchas->resolve('turnstile', [ 'website_url' => 'https://example.com', 'website_key' => 'k' ]);
			$this->fail('InsufficientBalanceException expected.');
		} catch (InsufficientBalanceException $e) {
			$this->assertSame(0.003, $e->getDetails()['required']);
		}
	}

	public function testTypes(): void
	{
		$sandbox = new Sandbox([ Sandbox::json([ 'success' => true, 'types' => [
			[ 'type' => 'turnstile', 'price' => [ 'min_per_1000' => 2.4, 'max_per_1000' => 3 ] ],
			[ 'type' => 'datadome', 'price' => null ],
		] ]) ]);

		$types = $sandbox->client->captchas->types();

		$this->assertSame('GET', $sandbox->request()->getMethod());
		$this->assertSame('/captchas/types', $sandbox->target());
		$this->assertFalse($sandbox->request()->hasHeader('X-Service-Timeout'));
		$this->assertSame('turnstile', $types['types'][0]['type']);
		$this->assertSame([ 'min_per_1000' => 2.4, 'max_per_1000' => 3 ], $types['types'][0]['price']);
		$this->assertNull($types['types'][1]['price']);
	}
}
