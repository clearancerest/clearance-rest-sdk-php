<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengePreconditionException;

/**
 * @internal Transport düzeyi kural. HTTP 412: `If-Match` sürümü güncel sürümle eşleşmiyor;
 * gövdedeki `current_version` taşınır. Çağıran taraf `ChallengePreconditionException`
 * üzerinden yakalar.
 */
final class PreconditionFailedException extends ChallengePreconditionException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		$message = is_array($body) && is_string($body['error'] ?? null) ? $body['error'] : 'version mismatch';
		$version = is_array($body) && isset($body['current_version']) ? (int) $body['current_version'] : null;

		return new self($message, status: 412, data: $body, service: $meta['service'] ?? null, currentVersion: $version);
	}
}
