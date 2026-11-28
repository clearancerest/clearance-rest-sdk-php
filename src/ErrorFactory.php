<?php

namespace ClearanceRest;

use ClearanceRest\Exceptions\ApiException;
use ClearanceRest\Exceptions\AuthenticationException;
use ClearanceRest\Exceptions\ConflictException;
use ClearanceRest\Exceptions\InsufficientBalanceException;
use ClearanceRest\Exceptions\NotFoundException;
use ClearanceRest\Exceptions\PermissionException;
use ClearanceRest\Exceptions\PriceLimitExceededException;
use ClearanceRest\Exceptions\PreconditionFailedException;
use ClearanceRest\Exceptions\ProviderUnavailableException;
use ClearanceRest\Exceptions\RateLimitException;
use ClearanceRest\Exceptions\ServerException;
use ClearanceRest\Exceptions\SpendLimitExceededException;
use ClearanceRest\Exceptions\ValidationException;
use ClearanceRest\Exceptions\WaitTimeoutException;

/**
 * Hata zarfını (`{ success: false, error: { code, message, details? } }`) ya da 2xx dışı bir
 * yanıtı tipli istisnaya çevirir. Önce `error.code`, sonra HTTP durumu belirleyicidir.
 *
 * @internal
 */
final class ErrorFactory
{
	/** @var array<string, class-string<ApiException>> */
	private const BY_CODE = [
		'insufficient_balance' => InsufficientBalanceException::class,
		'spend_limit_exceeded' => SpendLimitExceededException::class,
		'provider_unavailable' => ProviderUnavailableException::class,
		'supply_unavailable' => ProviderUnavailableException::class,
		'price_limit_exceeded' => PriceLimitExceededException::class,
		'wait_timeout' => WaitTimeoutException::class,
		'metadata_version_mismatch' => PreconditionFailedException::class,
		'validation_error' => ValidationException::class,
	];

	public static function create(int $status, mixed $body): ApiException
	{
		$error = is_array($body) && is_array($body['error'] ?? null) ? $body['error'] : null;
		$code = is_string($error['code'] ?? null) ? $error['code'] : null;
		$message = is_string($error['message'] ?? null) && $error['message'] !== ''
			? $error['message']
			: (is_string($body) && $body !== '' ? mb_substr(strip_tags($body), 0, 200) : "HTTP {$status}");
		$details = is_array($error['details'] ?? null) ? $error['details'] : [];

		$class = ($code !== null ? (self::BY_CODE[$code] ?? null) : null) ?? self::byStatus($status);

		return new $class($message, $status, $code, $details, $body);
	}

	/** @return class-string<ApiException> */
	private static function byStatus(int $status): string
	{
		return match (true) {
			$status === 400 => ValidationException::class,
			$status === 401 => AuthenticationException::class,
			$status === 403 => PermissionException::class,
			$status === 404 => NotFoundException::class,
			$status === 409 => ConflictException::class,
			$status === 412 => PreconditionFailedException::class,
			$status === 429 => RateLimitException::class,
			$status >= 500 => ServerException::class,
			default => ApiException::class,
		};
	}
}
