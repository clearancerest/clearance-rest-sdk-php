<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengeRequestException;

/**
 * @internal Transport düzeyi kural. Bu sınıf export edilmez — çağıran taraf
 * `instanceof ChallengeRequestException` üzerinden yakalar.
 *
 * HTTP 2xx ama `{ "success": false }`.
 */
final class OperationFailedException extends ChallengeRequestException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		$message = (is_array($body) && is_string($body['error'] ?? null)) ? $body['error'] : 'The operation failed';

		return new self($message, status: $meta['status'] ?? null, data: $body, service: $meta['service'] ?? null);
	}
}
