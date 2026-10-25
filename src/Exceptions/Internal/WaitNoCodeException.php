<?php

namespace ClearanceRest\Exceptions\Internal;

use ClearanceRest\Exceptions\ChallengeNoResultException;

/**
 * @internal `Numbers::wait()` / `Emails::wait()`'e özgü kural. Bu sınıf export
 * edilmez — çağıran taraf `instanceof ChallengeNoResultException` üzerinden
 * yakalar.
 *
 * Eşleşen e-posta/SMS bulundu ama `codeRegex` bir kod çıkaramadı
 * (`requireCode: true` iken).
 */
final class WaitNoCodeException extends ChallengeNoResultException
{
	public static function fromBody(mixed $body, array $meta): self
	{
		$kind = ($meta['service'] ?? null) === 'numbers' ? 'SMS' : 'email';

		return new self("a matching {$kind} was found but codeRegex could not extract a code", service: $meta['service'] ?? null, data: $body);
	}
}
