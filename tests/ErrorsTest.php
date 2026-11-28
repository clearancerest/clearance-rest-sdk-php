<?php

namespace ClearanceRest\Tests;

use ClearanceRest\Exceptions\ApiException;
use ClearanceRest\Exceptions\AuthenticationException;
use ClearanceRest\Exceptions\ClearanceRestException;
use ClearanceRest\Exceptions\ConflictException;
use ClearanceRest\Exceptions\InsufficientBalanceException;
use ClearanceRest\Exceptions\NotFoundException;
use ClearanceRest\Exceptions\PermissionException;
use ClearanceRest\Exceptions\PreconditionFailedException;
use ClearanceRest\Exceptions\PriceLimitExceededException;
use ClearanceRest\Exceptions\ProviderUnavailableException;
use ClearanceRest\Exceptions\RateLimitException;
use ClearanceRest\Exceptions\ServerException;
use ClearanceRest\Exceptions\SpendLimitExceededException;
use ClearanceRest\Exceptions\ValidationException;
use ClearanceRest\Exceptions\WaitTimeoutException;
use ClearanceRest\Tests\Support\Sandbox;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ErrorsTest extends TestCase
{
	/** @return array<string, array{0: int, 1: string, 2: class-string<ApiException>}> */
	public static function mapping(): array
	{
		return [
			'validation_error' => [ 400, 'validation_error', ValidationException::class ],
			'other 400 code' => [ 400, 'invalid_cursor', ValidationException::class ],
			'missing_api_key' => [ 401, 'missing_api_key', AuthenticationException::class ],
			'invalid_api_key' => [ 401, 'invalid_api_key', AuthenticationException::class ],
			'insufficient_balance' => [ 402, 'insufficient_balance', InsufficientBalanceException::class ],
			'spend_limit_exceeded' => [ 402, 'spend_limit_exceeded', SpendLimitExceededException::class ],
			'team_suspended' => [ 403, 'team_suspended', PermissionException::class ],
			'number_not_found' => [ 404, 'number_not_found', NotFoundException::class ],
			'no_numbers_available' => [ 409, 'no_numbers_available', ConflictException::class ],
			'metadata_version_mismatch' => [ 412, 'metadata_version_mismatch', PreconditionFailedException::class ],
			'rate_limited' => [ 429, 'rate_limited', RateLimitException::class ],
			'upstream_error' => [ 502, 'upstream_error', ServerException::class ],
			'provider_unavailable' => [ 503, 'provider_unavailable', ProviderUnavailableException::class ],
			'supply_unavailable' => [ 503, 'supply_unavailable', ProviderUnavailableException::class ],
			'price_limit_exceeded' => [ 503, 'price_limit_exceeded', PriceLimitExceededException::class ],
			'other 503 code' => [ 503, 'email_not_configured', ServerException::class ],
			'internal_error' => [ 500, 'internal_error', ServerException::class ],
			'unmapped 413' => [ 413, 'payload_too_large', ApiException::class ],
			'unmapped 410' => [ 410, 'auth_link_expired', ApiException::class ],
			'wait_timeout on 200' => [ 200, 'wait_timeout', WaitTimeoutException::class ],
		];
	}

	/** @param class-string<ApiException> $class */
	#[DataProvider('mapping')]
	public function testMapsErrorCodeToTypedException(int $status, string $code, string $class): void
	{
		$sandbox = new Sandbox([ Sandbox::error($status, $code, 'Nope.', [ 'field' => 'x' ]) ]);

		try {
			$sandbox->client->account->balance();
			$this->fail("{$class} expected.");
		} catch (ApiException $e) {
			$this->assertSame($class, $e::class);
			$this->assertSame($status, $e->getStatus());
			$this->assertSame($code, $e->getErrorCode());
			$this->assertSame('Nope.', $e->getMessage());
			$this->assertSame([ 'field' => 'x' ], $e->getDetails());
			$this->assertSame($code, $e->getBody()['error']['code']);
			$this->assertInstanceOf(ClearanceRestException::class, $e);
		}
	}

	public function testPreconditionFailedExposesCurrentVersion(): void
	{
		$sandbox = new Sandbox([ Sandbox::error(412, 'metadata_version_mismatch', 'Stale.', [ 'current_version' => 7 ]) ]);

		try {
			$sandbox->client->numbers->updateItemMetadata('n1', [ 'a' => 1 ], ifMatch: 6);
			$this->fail('PreconditionFailedException expected.');
		} catch (PreconditionFailedException $e) {
			$this->assertSame(7, $e->getCurrentVersion());
		}
	}

	public function testErrorWithoutEnvelopeFallsBackToStatus(): void
	{
		$sandbox = new Sandbox([ new \GuzzleHttp\Psr7\Response(404, [ 'Content-Type' => 'application/json' ], '{}') ]);

		try {
			$sandbox->client->account->balance();
			$this->fail('NotFoundException expected.');
		} catch (NotFoundException $e) {
			$this->assertNull($e->getErrorCode());
			$this->assertSame('HTTP 404', $e->getMessage());
		}
	}
}
