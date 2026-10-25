<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengeRequestException;

/**
 * @internal Transport düzeyi kural. Bu sınıf export edilmez — çağıran taraf
 * `instanceof ChallengeRequestException` üzerinden yakalar, `getStatus()` ile
 * HTTP durum koduna bakar.
 *
 * HTTP 4xx/5xx.
 */
final class HttpException extends ChallengeRequestException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		$message = match (true) {
			is_array($body) && is_string($body['error'] ?? null) => $body['error'],
			is_string($body) && $body !== '' => $body,
			default => 'HTTP error: ' . ($meta['status'] ?? '?'),
		};

		return new self($message, status: $meta['status'] ?? null, data: $body, service: $meta['service'] ?? null);
	}
}
