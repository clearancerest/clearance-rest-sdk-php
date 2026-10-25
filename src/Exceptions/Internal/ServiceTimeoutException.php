<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengeTimeoutException;

/**
 * @internal Transport düzeyi kural. Bu sınıf export edilmez — çağıran taraf
 * `instanceof ChallengeTimeoutException` üzerinden yakalar.
 *
 * Sunucu timeout'u: HTTP 200 + `{ "success": false, "error": "timeout" }` (emails/numbers).
 */
final class ServiceTimeoutException extends ChallengeTimeoutException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		return new self(
			'The request timed out (service timeout)',
			status: $meta['status'] ?? 200,
			data: $body,
			service: $meta['service'] ?? null,
			waitedMs: is_array($body) ? ($body['waitedMs'] ?? null) : null,
			jobId: is_array($body) ? ($body['jobId'] ?? null) : null,
		);
	}
}
